<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;

/**
 * MVP Webtrees importer for baptism (Taufe) entries.
 * Supports creating a new Individual (INDI) and optionally attaching as child (CHIL) to an existing Family (FAM).
 */
final class BaptismImporter
{
    /**
     * @param array<string, string> $fields Keys: child, birth_date, bapt_date, father, mother, place, occupation, godparents
     * @return array{success:bool, xref?:string, target_type?:string, action?:string, message?:string, error?:string}
     */
    public function import(Tree $tree, array $fields, string $rawText, string $sourceLabel, string $familyXref = ''): array
    {
        $childName = trim((string) ($fields['child'] ?? ''));
        if ($childName === '') {
            return ['success' => false, 'error' => 'Bitte mindestens den Namen des Täuflings angeben.'];
        }

        $gedName = $this->formatGedcomName($childName);
        $lines = [
            '0 @@ INDI',
            '1 NAME ' . $gedName,
        ];

        $birthDate = trim((string) ($fields['birth_date'] ?? ''));
        $baptDate  = trim((string) ($fields['bapt_date'] ?? ''));
        $place     = trim((string) ($fields['place'] ?? ''));

        if ($birthDate !== '') {
            $lines[] = '1 BIRT';
            $lines[] = '2 DATE ' . $birthDate;
            if ($place !== '') {
                $lines[] = '2 PLAC ' . $place;
            }
        }

        $lines[] = '1 CHR';
        if ($baptDate !== '') {
            $lines[] = '2 DATE ' . $baptDate;
        }
        if ($place !== '') {
            $lines[] = '2 PLAC ' . $place;
        }

        $noteParts = [];
        if (!empty($fields['father'])) {
            $noteParts[] = 'Vater: ' . trim($fields['father']);
        }
        if (!empty($fields['mother'])) {
            $noteParts[] = 'Mutter: ' . trim($fields['mother']);
        }
        if (!empty($fields['occupation'])) {
            $noteParts[] = 'Beruf: ' . trim($fields['occupation']);
        }
        if (!empty($fields['godparents'])) {
            $noteParts[] = 'Paten: ' . trim($fields['godparents']);
        }
        if ($sourceLabel !== '') {
            $noteParts[] = 'Quelle: ' . $sourceLabel;
        }
        if ($rawText !== '') {
            $noteParts[] = 'Transkription: ' . preg_replace('/\s+/', ' ', trim($rawText));
        }

        if ($noteParts !== []) {
            $lines[] = '1 NOTE ' . implode(' | ', $noteParts);
        }

        $familyXref = strtoupper(trim($familyXref, " @\t\n\r"));
        $family = null;
        if ($familyXref !== '') {
            $family = Registry::familyFactory()->make($familyXref, $tree);
            if ($family === null) {
                return ['success' => false, 'error' => 'Familie @' . $familyXref . '@ wurde im Stammbaum nicht gefunden.'];
            }
            $lines[] = '1 FAMC @' . $familyXref . '@';
        }

        try {
            $individual = $tree->createRecord(implode("\n", $lines));
            $xref = $individual->xref();

            if ($family !== null) {
                $famGedcom = trim($family->gedcom()) . "\n1 CHIL @" . $xref . '@';
                $family->updateRecord($famGedcom, false);
                return [
                    'success'     => true,
                    'xref'        => $xref,
                    'target_type' => 'family',
                    'action'      => 'appended',
                    'message'     => "Person {$xref} angelegt und Familie {$familyXref} als Kind hinzugefügt.",
                ];
            }

            return [
                'success'     => true,
                'xref'        => $xref,
                'target_type' => 'individual',
                'action'      => 'created',
                'message'     => "Neue Person {$xref} erfolgreich angelegt.",
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Webtrees-Import fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    private function formatGedcomName(string $fullName): string
    {
        if (str_contains($fullName, '/')) {
            return $fullName;
        }
        $parts = preg_split('/\s+/', trim($fullName)) ?: [];
        if (count($parts) >= 2) {
            $surname = array_pop($parts);
            return implode(' ', $parts) . ' /' . $surname . '/';
        }
        return $fullName;
    }
}
