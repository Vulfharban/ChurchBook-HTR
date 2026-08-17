<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Family;

/**
 * WebtreesFormBridge - Bridge to native Webtrees 2.1 database operations.
 */
class WebtreesFormBridge
{
    /**
     * Create a new individual and associated family/events in Webtrees.
     */
    public function createPersonFromEntry(Tree $tree, array $entryData, ?string $mediaFilename = null): array
    {
        try {
            $givenName = trim($entryData['given_name'] ?? '');
            $surname = trim($entryData['surname'] ?? '');
            $sex = strtoupper(trim($entryData['sex'] ?? 'U'));
            if (!in_array($sex, ['M', 'F', 'U'])) {
                $sex = 'U';
            }

            $eventType = strtoupper(trim($entryData['event_type'] ?? 'BIRT')); // BIRT, BAPM, MARR, DEAT, BURI
            $date = trim($entryData['date'] ?? '');
            $place = trim($entryData['place'] ?? '');
            $notes = trim($entryData['notes'] ?? '');

            // Build Individual GEDCOM string
            $gedcom = "0 @I0@ INDI\n";
            if (!empty($givenName) || !empty($surname)) {
                $gedcom .= "1 NAME {$givenName} /{$surname}/\n";
                if (!empty($givenName)) {
                    $gedcom .= "2 GIVN {$givenName}\n";
                }
                if (!empty($surname)) {
                    $gedcom .= "2 SURN {$surname}\n";
                }
            } else {
                $gedcom .= "1 NAME N.N. /N.N./\n";
            }

            $gedcom .= "1 SEX {$sex}\n";

            // Add Event Block
            $validEvents = ['BIRT', 'BAPM', 'MARR', 'DEAT', 'BURI'];
            if (!in_array($eventType, $validEvents)) {
                $eventType = 'BIRT';
            }

            $gedcom .= "1 {$eventType}\n";
            if (!empty($date)) {
                $gedcom .= "2 DATE {$date}\n";
            }
            if (!empty($place)) {
                $gedcom .= "2 PLAC {$place}\n";
            }
            if (!empty($notes)) {
                $gedcom .= "2 NOTE {$notes}\n";
            }

            // Link Source Media image if provided
            if (!empty($mediaFilename)) {
                $gedcom .= "1 SOUR Kirchenbuch Scan: {$mediaFilename}\n";
            }

            // Insert into Webtrees DB using native createRecord
            $record = $tree->createRecord($gedcom);
            if (!$record) {
                return ['success' => false, 'error' => 'Fehler beim Erstellen des Datensatzes in Webtrees'];
            }

            $xref = $record->xref();

            // Create parents family if parents provided
            $fatherName = trim($entryData['father_name'] ?? '');
            $motherName = trim($entryData['mother_name'] ?? '');
            if (!empty($fatherName) || !empty($motherName)) {
                $this->createParentsFamily($tree, $record, $fatherName, $motherName);
            }

            return [
                'success' => true,
                'xref' => $xref,
                'name' => $record->fullName(),
                'message' => "Person erfolgreich in Webtrees angelegt ({$xref}: " . $record->fullName() . ")"
            ];

        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Webtrees Bridge Fehler: ' . $e->getMessage()];
        }
    }

    /**
     * Attach a new event/fact to an existing tree person.
     */
    public function linkEventToExistingPerson(Tree $tree, string $personXref, array $entryData, ?string $mediaFilename = null): array
    {
        try {
            $individual = Individual::getInstance($personXref, $tree);
            if (!$individual) {
                return ['success' => false, 'error' => "Person {$personXref} im Stammbaum nicht gefunden"];
            }

            $eventType = strtoupper(trim($entryData['event_type'] ?? 'BIRT'));
            $date = trim($entryData['date'] ?? '');
            $place = trim($entryData['place'] ?? '');
            $notes = trim($entryData['notes'] ?? '');

            $eventBlock = "\n1 {$eventType}\n";
            if (!empty($date)) {
                $eventBlock .= "2 DATE {$date}\n";
            }
            if (!empty($place)) {
                $eventBlock .= "2 PLAC {$place}\n";
            }
            if (!empty($notes)) {
                $eventBlock .= "2 NOTE {$notes}\n";
            }
            if (!empty($mediaFilename)) {
                $eventBlock .= "2 SOUR Kirchenbuch Scan: {$mediaFilename}\n";
            }

            $currentGedcom = $individual->gedcom();
            $updatedGedcom = rtrim($currentGedcom) . $eventBlock;

            $individual->saveRecord($updatedGedcom);

            return [
                'success' => true,
                'xref' => $personXref,
                'name' => $individual->fullName(),
                'message' => "Ereignis {$eventType} erfolgreich zu {$personXref} ({$individual->fullName()}) hinzugefügt"
            ];

        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Fehler beim Verknüpfen: ' . $e->getMessage()];
        }
    }

    /**
     * Helper to create parents family record and attach to child.
     */
    private function createParentsFamily(Tree $tree, Individual $child, string $fatherName, string $motherName): void
    {
        try {
            $fatherXref = null;
            $motherXref = null;

            if (!empty($fatherName)) {
                $fGedcom = "0 @I0@ INDI\n1 NAME {$fatherName}\n1 SEX M\n";
                $fatherRec = $tree->createRecord($fGedcom);
                if ($fatherRec) {
                    $fatherXref = $fatherRec->xref();
                }
            }

            if (!empty($motherName)) {
                $mGedcom = "0 @I0@ INDI\n1 NAME {$motherName}\n1 SEX F\n";
                $motherRec = $tree->createRecord($mGedcom);
                if ($motherRec) {
                    $motherXref = $motherRec->xref();
                }
            }

            $famGedcom = "0 @F0@ FAM\n";
            if ($fatherXref) {
                $famGedcom .= "1 HUSB @{$fatherXref}@\n";
            }
            if ($motherXref) {
                $famGedcom .= "1 WIFE @{$motherXref}@\n";
            }
            $famGedcom .= "1 CHIL @{$child->xref()}@\n";

            $famRec = $tree->createRecord($famGedcom);
            if ($famRec) {
                $famXref = $famRec->xref();
                $childGedcom = $child->gedcom() . "\n1 FAMC @{$famXref}@\n";
                $child->saveRecord($childGedcom);
            }
        } catch (\Throwable $e) {
            // Log or ignore minor family creation errors
        }
    }
}
