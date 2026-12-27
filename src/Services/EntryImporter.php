<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;

/**
 * Dispatcher & Webtrees GEDCOM importer for all supported church book entry types:
 * - taufe        -> delegated to BaptismImporter (INDI + BIRT + CHR)
 * - heirat       -> FAM (+ HUSB/WIFE if created) with MARR, SOUR/PAGE, DATA/TEXT
 * - beerdigung   -> INDI with DEAT (+ optional BURI), SOUR/PAGE, DATA/TEXT
 * - konfirmation -> INDI with CONF, SOUR/PAGE, DATA/TEXT
 * - allegata     -> NOTE + SOUR/PAGE on existing FAM (or new FAM with HUSB/WIFE)
 */
final class EntryImporter
{
    private string $currentMediaXref = '';

    /**
     * @param array<string, string> $fields
     * @param array<string, mixed>  $meta
     * @return array{success:bool, xref?:string, target_type?:string, action?:string, message?:string, error?:string}
     */
    public function import(
        string $entryType,
        Tree $tree,
        array $fields,
        string $rawText,
        string $sourceLabel,
        string $familyXref = '',
        array $meta = []
    ): array {
        if ($entryType === 'taufe' || $entryType === '') {
            return (new BaptismImporter())->import($tree, $fields, $rawText, $sourceLabel, $familyXref, $meta);
        }

        $sourceXref = strtoupper(trim((string) ($meta['source_xref'] ?? ''), " @\t\n\r"));
        if ($sourceXref !== '' && Registry::sourceFactory()->make($sourceXref, $tree) === null) {
            return ['success' => false, 'error' => 'Quelle @' . $sourceXref . '@ wurde im Stammbaum nicht gefunden.'];
        }

        $this->currentMediaXref = strtoupper(trim((string) ($meta['media_xref'] ?? ''), " @\t\n\r"));

        return match ($entryType) {
            'heirat'       => $this->importMarriage($tree, $fields, $rawText, $sourceLabel, $familyXref, $meta, $sourceXref),
            'beerdigung'   => $this->importBurial($tree, $fields, $rawText, $sourceLabel, $meta, $sourceXref),
            'konfirmation' => $this->importConfirmation($tree, $fields, $rawText, $sourceLabel, $familyXref, $meta, $sourceXref),
            'allegata'     => $this->importAllegata($tree, $fields, $rawText, $sourceLabel, $familyXref, $meta, $sourceXref),
            default        => ['success' => false, 'error' => 'Unbekannte Eintragsart: ' . $entryType],
        };
    }

    private function importMarriage(
        Tree $tree,
        array $fields,
        string $rawText,
        string $sourceLabel,
        string $familyXref,
        array $meta,
        string $sourceXref
    ): array {
        $groomName = trim((string) ($fields['groom'] ?? ''));
        $brideName = trim((string) ($fields['bride'] ?? ''));
        $familyXref = strtoupper(trim($familyXref, " @\t\n\r"));

        if ($familyXref === '' && $groomName === '' && $brideName === '') {
            return ['success' => false, 'error' => 'Bitte Bräutigam/Braut oder eine bestehende Familien-XREF angeben.'];
        }

        [$sourValue, $pageCitation, $year, $textLines, $todoLine] = $this->buildSourceContext('heirat', $rawText, $sourceLabel, $sourceXref, $meta, (string) ($fields['marr_date'] ?? ''));
        $marrDate = EntityExtractor::normalizeDate(trim((string) ($fields['marr_date'] ?? '')), $year, '')['gedcom'];
        $place = trim((string) ($fields['place'] ?? ''));
        $occupation = trim((string) ($fields['occupation'] ?? ''));
        $witnesses = trim((string) ($fields['witnesses'] ?? ''));
        $groomBirth = trim((string) ($fields['groom_birth'] ?? ''));
        $brideBirth = trim((string) ($fields['bride_birth'] ?? ''));
        $groomParents = trim((string) ($fields['groom_parents'] ?? ''));
        $brideParents = trim((string) ($fields['bride_parents'] ?? ''));

        $extraParts = [];
        if ($groomBirth !== '') {
            $extraParts[] = 'Geburt/Ort Bräutigam: ' . $groomBirth;
        }
        if ($groomParents !== '') {
            $extraParts[] = 'Eltern Bräutigam: ' . $groomParents;
        }
        if ($brideBirth !== '') {
            $extraParts[] = 'Geburt/Ort Braut: ' . $brideBirth;
        }
        if ($brideParents !== '') {
            $extraParts[] = 'Eltern Braut: ' . $brideParents;
        }
        if ($witnesses !== '') {
            $extraParts[] = 'Trauzeugen: ' . $witnesses;
        }

        $eventLines = ['1 MARR'];
        if ($marrDate !== '') {
            $eventLines[] = '2 DATE ' . $marrDate;
        }
        if ($place !== '') {
            $eventLines[] = '2 PLAC ' . $place;
        }
        foreach ($extraParts as $ep) {
            $eventLines[] = '2 NOTE ' . $ep;
        }
        $this->appendSourceCitation($eventLines, $sourValue, $pageCitation, $textLines);

        try {
            if ($familyXref !== '') {
                $family = Registry::familyFactory()->make($familyXref, $tree);
                if ($family === null) {
                    return ['success' => false, 'error' => 'Familie @' . $familyXref . '@ wurde im Stammbaum nicht gefunden.'];
                }
                $existingGedcom = trim($family->gedcom());
                if ($this->hasGedcomTag($existingGedcom, 'MARR')) {
                    // Non-overwrite rule: existing MARR is preserved verbatim; only append a new SOUR citation + optional notes
                    $appendLines = [];
                    $this->appendTopLevelSource($appendLines, $sourValue, $pageCitation, $textLines);
                    foreach ($extraParts as $ep) {
                        $appendLines[] = '1 NOTE ' . $ep;
                    }
                    if ($todoLine !== null) {
                        $appendLines[] = $todoLine;
                    }
                    $family->updateRecord($existingGedcom . "\n" . implode("\n", $appendLines), false);
                    return [
                        'success'     => true,
                        'xref'        => $familyXref,
                        'target_type' => 'family',
                        'action'      => 'appended',
                        'message'     => "Bestehender Heiratseintrag von {$familyXref} nicht überschrieben — weitere Quelle angehängt.",
                    ];
                }
                if ($todoLine !== null) {
                    $eventLines[] = $todoLine;
                }
                $family->updateRecord($existingGedcom . "\n" . implode("\n", $eventLines), false);
                return [
                    'success'     => true,
                    'xref'        => $familyXref,
                    'target_type' => 'family',
                    'action'      => 'appended',
                    'message'     => "Heiratseintrag an bestehende Familie {$familyXref} angehängt.",
                ];
            }

            $famLines = ['0 @@ FAM'];
            $createdIndis = [];
            if ($groomName !== '') {
                $husb = $this->createPerson($tree, $groomName, 'M', $occupation);
                $famLines[] = '1 HUSB @' . $husb . '@';
                $createdIndis[] = $husb;
            }
            if ($brideName !== '') {
                $wife = $this->createPerson($tree, $brideName, 'F', '');
                $famLines[] = '1 WIFE @' . $wife . '@';
                $createdIndis[] = $wife;
            }
            $famLines = array_merge($famLines, $eventLines);

            if ($todoLine !== null) {
                $famLines[] = $todoLine;
            }
            $family = $tree->createRecord(implode("\n", $famLines));
            $famXref = $family->xref();

            // Back-link FAMS on newly created spouses
            foreach ($createdIndis as $ix) {
                $indi = Registry::individualFactory()->make($ix, $tree);
                if ($indi !== null) {
                    $indi->updateRecord(trim($indi->gedcom()) . "\n1 FAMS @" . $famXref . '@', false);
                }
            }

            return [
                'success'     => true,
                'xref'        => $famXref,
                'target_type' => 'family',
                'action'      => 'created',
                'message'     => "Neue Familie {$famXref} (Heirat) inkl. Quelle & Transkription angelegt.",
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Heirats-Import fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    private function importBurial(
        Tree $tree,
        array $fields,
        string $rawText,
        string $sourceLabel,
        array $meta,
        string $sourceXref
    ): array {
        $deceased   = trim((string) ($fields['deceased'] ?? ''));
        $personXref = strtoupper(trim((string) ($meta['person_xref'] ?? ''), " @\t\n\r"));
        if ($personXref === '' && $deceased === '') {
            return ['success' => false, 'error' => 'Bitte den Namen der verstorbenen Person oder eine bestehende Person (XREF) angeben.'];
        }

        $deathDateRaw = trim((string) ($fields['death_date'] ?? ''));
        $burDateRaw = trim((string) ($fields['bur_date'] ?? ''));
        [$sourValue, $pageCitation, $year, $textLines, $todoLine] = $this->buildSourceContext('beerdigung', $rawText, $sourceLabel, $sourceXref, $meta, $deathDateRaw . ' ' . $burDateRaw);

        $deathParsed = EntityExtractor::normalizeDate($deathDateRaw, $year, '');
        $burParsed = EntityExtractor::normalizeDate($burDateRaw, $year !== '' ? $year : $deathParsed['year'], $deathParsed['month']);
        $place = trim((string) ($fields['place'] ?? ''));
        $occupation = trim((string) ($fields['occupation'] ?? ''));
        $ageRaw = trim((string) ($fields['age'] ?? ''));
        $origin = trim((string) ($fields['origin'] ?? ''));
        $parents = trim((string) ($fields['parents'] ?? ''));
        $spouse = trim((string) ($fields['spouse'] ?? ''));
        $witnesses = trim((string) ($fields['witnesses'] ?? ''));

        $extraParts = [];
        if ($ageRaw !== '') {
            $extraParts[] = 'Angegebenes Sterbealter: ' . $ageRaw;
        }
        if ($origin !== '') {
            $extraParts[] = 'Herkunft/Geburtsort: ' . $origin;
        }
        if ($parents !== '') {
            $extraParts[] = 'Eltern: ' . $parents;
        }
        if ($spouse !== '') {
            $extraParts[] = 'Ehepartner/Witwe(r): ' . $spouse;
        }
        if ($witnesses !== '') {
            $extraParts[] = 'Zeugen: ' . $witnesses;
        }

        // Calculate estimated birth year (CAL <YYYY>) from stated age at death
        $refDeathYear = 0;
        if (preg_match('/\b(1[4-9]\d{2}|20\d{2})\b/', $deathParsed['gedcom'] . ' ' . $burParsed['gedcom'] . ' ' . $year, $ym)) {
            $refDeathYear = (int) $ym[1];
        }
        $ageYears = $this->parseAgeYears($ageRaw);
        $calBirthYear = ($refDeathYear > 0 && $ageYears > 0 && $ageYears <= 125) ? ($refDeathYear - $ageYears) : 0;

        // Non-overwrite rule: when linking to an existing person (person_xref),
        // NEVER overwrite existing BIRT/CHR/DEAT/BURI/NAME — only append source & truly missing facts.
        if ($personXref !== '') {
            $existing = Registry::individualFactory()->make($personXref, $tree);
            if ($existing === null) {
                return ['success' => false, 'error' => 'Person @' . $personXref . '@ wurde im Stammbaum nicht gefunden.'];
            }
            $existingGedcom = trim($existing->gedcom());
            $append = [];
            $hasBirthOrChrDate = $this->hasGedcomFactDate($existingGedcom, ['BIRT', 'BAPM', 'CHR']) || (int) $existing->getBirthYear() > 0;
            $hasDeat = $this->hasGedcomTag($existingGedcom, 'DEAT');
            $hasBuri = $this->hasGedcomTag($existingGedcom, 'BURI');

            if (!$hasDeat) {
                $append[] = '1 DEAT';
                if ($deathParsed['gedcom'] !== '') {
                    $append[] = '2 DATE ' . $deathParsed['gedcom'];
                }
                if ($place !== '') {
                    $append[] = '2 PLAC ' . $place;
                }
                $this->appendSourceCitation($append, $sourValue, $pageCitation, $textLines);
            } else {
                // DEAT already exists -> do NOT overwrite it; attach new source citation directly
                $this->appendTopLevelSource($append, $sourValue, $pageCitation, $textLines);
            }

            if (!$hasBuri && $burParsed['gedcom'] !== '') {
                $append[] = '1 BURI';
                $append[] = '2 DATE ' . $burParsed['gedcom'];
                if ($place !== '') {
                    $append[] = '2 PLAC ' . $place;
                }
                $append[] = '2 SOUR ' . $sourValue;
                if ($pageCitation !== '') {
                    $append[] = '3 PAGE ' . $pageCitation;
                }
            }

            if ($calBirthYear > 0 && !$hasBirthOrChrDate) {
                // Only add CAL birth year when NO better birth/baptism date exists
                $append[] = '1 BIRT';
                $append[] = '2 DATE CAL ' . $calBirthYear;
                if ($origin !== '') {
                    $append[] = '2 PLAC ' . $origin;
                }
                $append[] = '2 NOTE Errechnet aus Sterbealter (' . $ageRaw . ') — Schätzwert.';
                $append[] = '2 SOUR ' . $sourValue;
                if ($pageCitation !== '') {
                    $append[] = '3 PAGE ' . $pageCitation;
                }
            }

            foreach ($extraParts as $ep) {
                $append[] = '1 NOTE ' . $ep;
            }
            if ($todoLine !== null) {
                $append[] = $todoLine;
            }

            try {
                $existing->updateRecord($existingGedcom . "\n" . implode("\n", $append), false);
                $calInfo = ($calBirthYear > 0 && !$hasBirthOrChrDate)
                    ? " (inkl. CAL {$calBirthYear})"
                    : ($hasBirthOrChrDate && $calBirthYear > 0 ? ' (besseres Geburts-/Taufdatum erhalten, kein CAL gesetzt)' : '');
                return [
                    'success'     => true,
                    'xref'        => $personXref,
                    'target_type' => 'individual',
                    'action'      => 'appended',
                    'message'     => "Bestehende Person {$personXref} nicht überschrieben — Sterbequelle ergänzt{$calInfo}.",
                ];
            } catch (\Throwable $e) {
                return ['success' => false, 'error' => 'Quelle konnte nicht an ' . $personXref . ' angehängt werden: ' . $e->getMessage()];
            }
        }

        $lines = $this->buildPersonHeader($deceased);
        if ($occupation !== '') {
            $lines[] = '1 OCCU ' . $occupation;
        }

        if ($calBirthYear > 0) {
            $lines[] = '1 BIRT';
            $lines[] = '2 DATE CAL ' . $calBirthYear;
            if ($origin !== '') {
                $lines[] = '2 PLAC ' . $origin;
            }
            $lines[] = '2 NOTE Errechnet aus Sterbealter (' . $ageRaw . ') — Schätzwert.';
            $lines[] = '2 SOUR ' . $sourValue;
            if ($pageCitation !== '') {
                $lines[] = '3 PAGE ' . $pageCitation;
            }
        }

        $lines[] = '1 DEAT';
        if ($deathParsed['gedcom'] !== '') {
            $lines[] = '2 DATE ' . $deathParsed['gedcom'];
        }
        if ($place !== '') {
            $lines[] = '2 PLAC ' . $place;
        }
        $this->appendSourceCitation($lines, $sourValue, $pageCitation, $textLines);

        if ($burParsed['gedcom'] !== '') {
            $lines[] = '1 BURI';
            $lines[] = '2 DATE ' . $burParsed['gedcom'];
            if ($place !== '') {
                $lines[] = '2 PLAC ' . $place;
            }
            $lines[] = '2 SOUR ' . $sourValue;
            if ($pageCitation !== '') {
                $lines[] = '3 PAGE ' . $pageCitation;
            }
        }

        foreach ($extraParts as $ep) {
            $lines[] = '1 NOTE ' . $ep;
        }
        if ($todoLine !== null) {
            $lines[] = $todoLine;
        }
        try {
            $indi = $tree->createRecord(implode("\n", $lines));
            $xref = $indi->xref();
            return [
                'success'     => true,
                'xref'        => $xref,
                'target_type' => 'individual',
                'action'      => 'created',
                'message'     => "Beerdigungseintrag als Person {$xref} (inkl. Quelle & Transkription) angelegt.",
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Beerdigungs-Import fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    private function importConfirmation(
        Tree $tree,
        array $fields,
        string $rawText,
        string $sourceLabel,
        string $familyXref,
        array $meta,
        string $sourceXref
    ): array {
        $confirmand = trim((string) ($fields['confirmand'] ?? ''));
        $personXref = strtoupper(trim((string) ($meta['person_xref'] ?? ''), " @\t\n\r"));
        if ($personXref === '' && $confirmand === '') {
            return ['success' => false, 'error' => 'Bitte den Namen des Konfirmanden / der Konfirmandin oder eine bestehende Person (XREF) angeben.'];
        }

        $confDateRaw = trim((string) ($fields['conf_date'] ?? ''));
        [$sourValue, $pageCitation, $year, $textLines, $todoLine] = $this->buildSourceContext('konfirmation', $rawText, $sourceLabel, $sourceXref, $meta, $confDateRaw);
        $confDate = EntityExtractor::normalizeDate($confDateRaw, $year, '')['gedcom'];
        $place = trim((string) ($fields['place'] ?? ''));

        // Non-overwrite rule: when linking to an existing person (person_xref),
        // NEVER overwrite existing data — only append a new SOUR citation (+ CONF only if missing).
        if ($personXref !== '') {
            $existing = Registry::individualFactory()->make($personXref, $tree);
            if ($existing === null) {
                return ['success' => false, 'error' => 'Person @' . $personXref . '@ wurde im Stammbaum nicht gefunden.'];
            }
            $existingGedcom = trim($existing->gedcom());
            $append = [];
            if (!$this->hasGedcomTag($existingGedcom, 'CONF')) {
                $append[] = '1 CONF';
                if ($confDate !== '') {
                    $append[] = '2 DATE ' . $confDate;
                }
                if ($place !== '') {
                    $append[] = '2 PLAC ' . $place;
                }
                $this->appendSourceCitation($append, $sourValue, $pageCitation, $textLines);
            } else {
                $this->appendTopLevelSource($append, $sourValue, $pageCitation, $textLines);
            }
            if ($todoLine !== null) {
                $append[] = $todoLine;
            }
            try {
                $existing->updateRecord($existingGedcom . "\n" . implode("\n", $append), false);
                return [
                    'success'     => true,
                    'xref'        => $personXref,
                    'target_type' => 'individual',
                    'action'      => 'appended',
                    'message'     => "Bestehende Person {$personXref} nicht überschrieben — Konfirmations-Quelle angehängt.",
                ];
            } catch (\Throwable $e) {
                return ['success' => false, 'error' => 'Quelle konnte nicht an ' . $personXref . ' angehängt werden: ' . $e->getMessage()];
            }
        }

        $lines = $this->buildPersonHeader($confirmand);
        $lines[] = '1 CONF';
        if ($confDate !== '') {
            $lines[] = '2 DATE ' . $confDate;
        }
        if ($place !== '') {
            $lines[] = '2 PLAC ' . $place;
        }
        $this->appendSourceCitation($lines, $sourValue, $pageCitation, $textLines);

        if ($todoLine !== null) {
            $lines[] = $todoLine;
        }
        if (!empty($fields['father'])) {
            $lines[] = '1 NOTE Vater: ' . trim((string) $fields['father']);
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
            $indi = $tree->createRecord(implode("\n", $lines));
            $xref = $indi->xref();
            if ($family !== null) {
                $family->updateRecord(trim($family->gedcom()) . "\n1 CHIL @" . $xref . '@', false);
                return [
                    'success'     => true,
                    'xref'        => $xref,
                    'target_type' => 'family',
                    'action'      => 'appended',
                    'message'     => "Konfirmand {$xref} angelegt und Familie {$familyXref} hinzugefügt.",
                ];
            }
            return [
                'success'     => true,
                'xref'        => $xref,
                'target_type' => 'individual',
                'action'      => 'created',
                'message'     => "Konfirmationseintrag als Person {$xref} (inkl. Quelle & Transkription) angelegt.",
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Konfirmations-Import fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    private function importAllegata(
        Tree $tree,
        array $fields,
        string $rawText,
        string $sourceLabel,
        string $familyXref,
        array $meta,
        string $sourceXref
    ): array {
        $familyXref = strtoupper(trim($familyXref, " @\t\n\r"));
        $groomName = trim((string) ($fields['groom'] ?? ''));
        $brideName = trim((string) ($fields['bride'] ?? ''));
        if ($familyXref === '' && $groomName === '' && $brideName === '') {
            return ['success' => false, 'error' => 'Bitte eine bestehende Familien-XREF oder Bräutigam/Braut angeben.'];
        }

        [$sourValue, $pageCitation, $year, $textLines, $todoLine] = $this->buildSourceContext('allegata', $rawText, $sourceLabel, $sourceXref, $meta, (string) ($fields['date'] ?? ''));
        $docDate = EntityExtractor::normalizeDate(trim((string) ($fields['date'] ?? '')), $year, '')['gedcom'];
        $place = trim((string) ($fields['place'] ?? ''));
        $witnesses = trim((string) ($fields['witnesses'] ?? ''));

        $header = 'Allegata' . ($docDate !== '' ? ' (' . $docDate . ')' : '') . ($place !== '' ? ', ' . $place : '');
        if ($witnesses !== '') {
            $header .= ' – Zeugen: ' . $witnesses;
        }
        $noteLines = ['1 NOTE ' . $header];
        foreach ($textLines as $tl) {
            $noteLines[] = $tl === '' ? '2 CONT' : ('2 CONT ' . $tl);
        }
        $noteLines[] = '1 SOUR ' . $sourValue;
        if ($pageCitation !== '') {
            $noteLines[] = '2 PAGE ' . $pageCitation;
        }

        try {
            if ($familyXref !== '') {
                $family = Registry::familyFactory()->make($familyXref, $tree);
                if ($family === null) {
                    return ['success' => false, 'error' => 'Familie @' . $familyXref . '@ wurde im Stammbaum nicht gefunden.'];
                }
                $family->updateRecord(trim($family->gedcom()) . "\n" . implode("\n", $noteLines), false);
                return [
                    'success'     => true,
                    'xref'        => $familyXref,
                    'target_type' => 'family',
                    'action'      => 'appended',
                    'message'     => "Allegata-Beilage an Familie {$familyXref} angehängt.",
                ];
            }

            $famLines = ['0 @@ FAM'];
            $createdIndis = [];
            if ($groomName !== '') {
                $husb = $this->createPerson($tree, $groomName, 'M', '');
                $famLines[] = '1 HUSB @' . $husb . '@';
                $createdIndis[] = $husb;
            }
            if ($brideName !== '') {
                $wife = $this->createPerson($tree, $brideName, 'F', '');
                $famLines[] = '1 WIFE @' . $wife . '@';
                $createdIndis[] = $wife;
            }
            $famLines = array_merge($famLines, $noteLines);

            if ($todoLine !== null) {
                $famLines[] = $todoLine;
            }
            $family = $tree->createRecord(implode("\n", $famLines));
            $famXref = $family->xref();
            foreach ($createdIndis as $ix) {
                $indi = Registry::individualFactory()->make($ix, $tree);
                if ($indi !== null) {
                    $indi->updateRecord(trim($indi->gedcom()) . "\n1 FAMS @" . $famXref . '@', false);
                }
            }
            return [
                'success'     => true,
                'xref'        => $famXref,
                'target_type' => 'family',
                'action'      => 'created',
                'message'     => "Neue Familie {$famXref} mit Allegata-Beilage angelegt.",
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Allegata-Import fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    private function createPerson(Tree $tree, string $fullName, string $sex, string $occupation): string
    {
        $lines = $this->buildPersonHeader($fullName);
        if ($sex !== '') {
            $lines[] = '1 SEX ' . $sex;
        }
        if ($occupation !== '') {
            $lines[] = '1 OCCU ' . $occupation;
        }
        return $tree->createRecord(implode("\n", $lines))->xref();
    }

    /**
     * @return array<int, string>
     */
    private function buildPersonHeader(string $fullName): array
    {
        $parts = $this->splitGedcomName($fullName);
        $lines = [
            '0 @@ INDI',
            '1 NAME ' . $parts['full'],
            '2 TYPE birth',
        ];
        if ($parts['given'] !== '') {
            $lines[] = '2 GIVN ' . $parts['given'];
        }
        if ($parts['surname'] !== '') {
            $lines[] = '2 SURN ' . $parts['surname'];
        }
        return $lines;
    }

    /**
     * @param array<string, mixed> $meta
     * @return array{0:string, 1:string, 2:string, 3:array<int,string>, 4:?string}
     */
    private function buildSourceContext(
        string $entryType,
        string $rawText,
        string $sourceLabel,
        string $sourceXref,
        array $meta,
        string $dateHint
    ): array {
        $ctx = CitationFormatter::build($entryType, $rawText, $sourceLabel, $sourceXref, $meta, $dateHint);
        return [$ctx['sour_value'], $ctx['page_citation'], $ctx['year'], $ctx['text_lines'], $ctx['todo_line']];
    }

    /**
     * @param array<int, string> $lines
     * @param array<int, string> $textLines
     */
    private function appendSourceCitation(array &$lines, string $sourValue, string $pageCitation, array $textLines): void
    {
        $lines[] = '2 SOUR ' . $sourValue;
        if ($pageCitation !== '') {
            $lines[] = '3 PAGE ' . $pageCitation;
        }
        if ($textLines !== []) {
            $lines[] = '3 DATA';
            $lines[] = '4 TEXT ' . array_shift($textLines);
            foreach ($textLines as $tl) {
                $lines[] = $tl === '' ? '5 CONT' : ('5 CONT ' . $tl);
            }
        }
        if ($this->currentMediaXref !== '') {
            $lines[] = '3 OBJE @' . $this->currentMediaXref . '@';
        }
    }

    /**
     * @param array<int, string> $lines
     * @param array<int, string> $textLines
     */
    private function appendTopLevelSource(array &$lines, string $sourValue, string $pageCitation, array $textLines): void
    {
        $lines[] = '1 SOUR ' . $sourValue;
        if ($pageCitation !== '') {
            $lines[] = '2 PAGE ' . $pageCitation;
        }
        if ($textLines !== []) {
            $lines[] = '2 DATA';
            $lines[] = '3 TEXT ' . array_shift($textLines);
            foreach ($textLines as $tl) {
                $lines[] = $tl === '' ? '4 CONT' : ('4 CONT ' . $tl);
            }
        }
        if ($this->currentMediaXref !== '') {
            $lines[] = '2 OBJE @' . $this->currentMediaXref . '@';
        }
    }

    private function hasGedcomTag(string $gedcom, string $tag): bool
    {
        return (bool) preg_match('/^1 ' . preg_quote($tag, '/') . '(?:\s|$)/m', $gedcom);
    }

    /**
     * @param array<int, string> $tags
     */
    private function hasGedcomFactDate(string $gedcom, array $tags): bool
    {
        $tagAlt = implode('|', array_map(static fn(string $t): string => preg_quote($t, '/'), $tags));
        return (bool) preg_match('/^1 (?:' . $tagAlt . ')\b(?:\r?\n[2-9].*)*?\r?\n2 DATE\s+\S/m', $gedcom);
    }

    private function parseAgeYears(string $raw): int
    {
        $raw = trim($raw);
        if ($raw === '') {
            return 0;
        }
        // Ignore pure fractional infant ages (e.g. "1/2 Jahr", "½ Jahr")
        if (preg_match('/(?:1\/2|½)\s*(?:jahr|j\.?)/iu', $raw)) {
            return 0;
        }
        // Prefer explicit year unit (handles "88 Jahre", "ca. 88 J.", "88 J. 3 Monate")
        if (preg_match('/(\d{1,3})\s*(?:jahr|jahre|j\.|a\b|ann)/iu', $raw, $m)) {
            return (int) $m[1];
        }
        // Ignore pure infant ages in months/weeks/days (e.g. "6 Monate", "ca. 4 Wochen")
        if (preg_match('/\b(?:monat|woche|tag|m\.|w\.|t\.)/iu', $raw)) {
            return 0;
        }
        return preg_match('/^\s*(?:ca\.?\s*)?(\d{1,3})\s*$/iu', $raw, $m) ? (int) $m[1] : 0;
    }

    /**
     * @return array{full:string, given:string, surname:string}
     */
    private function splitGedcomName(string $fullName): array
    {
        $clean = trim($fullName);
        if (preg_match('/^(.*?)\s*\/([^\/]*)\/(.*)$/', $clean, $m)) {
            $given = trim($m[1]);
            $surname = trim($m[2]);
            return [
                'full'    => trim($given . ' /' . $surname . '/' . ($m[3] !== '' ? ' ' . trim($m[3]) : '')),
                'given'   => $given,
                'surname' => $surname,
            ];
        }
        $parts = preg_split('/\s+/', $clean) ?: [];
        if (count($parts) >= 2) {
            $surname = (string) array_pop($parts);
            $given = implode(' ', $parts);
            return [
                'full'    => $given . ' /' . $surname . '/',
                'given'   => $given,
                'surname' => $surname,
            ];
        }
        return [
            'full'    => $clean !== '' ? ($clean . ' //') : '',
            'given'   => $clean,
            'surname' => '',
        ];
    }
}
