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

        [$sourValue, $pageCitation, $year, $textLines] = $this->buildSourceContext($rawText, $sourceLabel, $sourceXref, $meta, (string) ($fields['marr_date'] ?? ''));
        $marrDate = EntityExtractor::normalizeDate(trim((string) ($fields['marr_date'] ?? '')), $year, '')['gedcom'];
        $place = trim((string) ($fields['place'] ?? ''));
        $occupation = trim((string) ($fields['occupation'] ?? ''));
        $witnesses = trim((string) ($fields['witnesses'] ?? ''));

        $eventLines = ['1 MARR'];
        if ($marrDate !== '') {
            $eventLines[] = '2 DATE ' . $marrDate;
        }
        if ($place !== '') {
            $eventLines[] = '2 PLAC ' . $place;
        }
        if ($witnesses !== '') {
            $eventLines[] = '2 NOTE Trauzeugen: ' . $witnesses;
        }
        $this->appendSourceCitation($eventLines, $sourValue, $pageCitation, $textLines);

        try {
            if ($familyXref !== '') {
                $family = Registry::familyFactory()->make($familyXref, $tree);
                if ($family === null) {
                    return ['success' => false, 'error' => 'Familie @' . $familyXref . '@ wurde im Stammbaum nicht gefunden.'];
                }
                $family->updateRecord(trim($family->gedcom()) . "\n" . implode("\n", $eventLines), false);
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
        $deceased = trim((string) ($fields['deceased'] ?? ''));
        if ($deceased === '') {
            return ['success' => false, 'error' => 'Bitte den Namen der verstorbenen Person angeben.'];
        }

        $deathDateRaw = trim((string) ($fields['death_date'] ?? ''));
        $burDateRaw = trim((string) ($fields['bur_date'] ?? ''));
        [$sourValue, $pageCitation, $year, $textLines] = $this->buildSourceContext($rawText, $sourceLabel, $sourceXref, $meta, $deathDateRaw . ' ' . $burDateRaw);

        $deathParsed = EntityExtractor::normalizeDate($deathDateRaw, $year, '');
        $burParsed = EntityExtractor::normalizeDate($burDateRaw, $year !== '' ? $year : $deathParsed['year'], $deathParsed['month']);
        $place = trim((string) ($fields['place'] ?? ''));
        $occupation = trim((string) ($fields['occupation'] ?? ''));

        $lines = $this->buildPersonHeader($deceased);
        if ($occupation !== '') {
            $lines[] = '1 OCCU ' . $occupation;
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
        if ($confirmand === '') {
            return ['success' => false, 'error' => 'Bitte den Namen des Konfirmanden / der Konfirmandin angeben.'];
        }

        $confDateRaw = trim((string) ($fields['conf_date'] ?? ''));
        [$sourValue, $pageCitation, $year, $textLines] = $this->buildSourceContext($rawText, $sourceLabel, $sourceXref, $meta, $confDateRaw);
        $confDate = EntityExtractor::normalizeDate($confDateRaw, $year, '')['gedcom'];
        $place = trim((string) ($fields['place'] ?? ''));

        $lines = $this->buildPersonHeader($confirmand);
        $lines[] = '1 CONF';
        if ($confDate !== '') {
            $lines[] = '2 DATE ' . $confDate;
        }
        if ($place !== '') {
            $lines[] = '2 PLAC ' . $place;
        }
        $this->appendSourceCitation($lines, $sourValue, $pageCitation, $textLines);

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

        [$sourValue, $pageCitation, $year, $textLines] = $this->buildSourceContext($rawText, $sourceLabel, $sourceXref, $meta, (string) ($fields['date'] ?? ''));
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
     * @return array{0:string, 1:string, 2:string, 3:array<int,string>}
     */
    private function buildSourceContext(
        string $rawText,
        string $sourceLabel,
        string $sourceXref,
        array $meta,
        string $dateHint
    ): array {
        $bookPage  = trim((string) ($meta['book_page'] ?? ''));
        $entryNo   = trim((string) ($meta['entry_no'] ?? ''));
        $quality   = trim((string) ($meta['quality'] ?? 'mäßig lesbar'));
        $imageName = trim((string) ($meta['image_name'] ?? ''));
        $sideRaw   = (string) ($meta['side'] ?? '');
        $sideLabel = $sideRaw === 'right' ? 'rechts' : ($sideRaw === 'left' ? 'links' : 'ganze Seite');

        $year = trim((string) ($meta['year'] ?? ''));
        if ($year === '' && preg_match('/\b(1[5-9]\d{2}|20\d{2})\b/', $dateHint . ' ' . $rawText, $ym)) {
            $year = $ym[1];
        }

        $pageParts = [];
        if ($bookPage !== '') {
            $pageParts[] = 'Seite ' . $bookPage;
        }
        $subRef = trim(($year !== '' ? $year . ' ' : '') . ($entryNo !== '' ? 'Nr. ' . $entryNo : ''));
        if ($subRef !== '') {
            $pageParts[] = $subRef;
        }
        $pageCitation = implode(' / ', $pageParts);
        $sourValue = $sourceXref !== '' ? '@' . $sourceXref . '@' : ($sourceLabel !== '' ? $sourceLabel : 'Kirchenbuch');

        $textLines = ['=== TRANSKRIPTION ==='];
        $rawLines = preg_split('/\r\n|\r|\n/', trim($rawText)) ?: [];
        $lineIdx = 1;
        foreach ($rawLines as $rl) {
            $rl = trim($rl);
            if ($rl === '') {
                continue;
            }
            $textLines[] = preg_match('/^Zeile\s+\d+:/i', $rl) ? $rl : ('Zeile ' . $lineIdx . ': ' . $rl);
            $lineIdx++;
        }
        $textLines[] = '';
        $textLines[] = '=== METADATEN ===';
        if ($imageName !== '') {
            $textLines[] = 'Bild: ' . $imageName;
        }
        $textLines[] = $sideLabel . ($bookPage !== '' ? ', Seite: ' . $bookPage : '');
        if ($entryNo !== '' || $year !== '') {
            $textLines[] = trim(($entryNo !== '' ? 'Eintrag Nr. ' . $entryNo : '') . ($entryNo !== '' && $year !== '' ? ', ' : '') . $year);
        }
        if ($quality !== '') {
            $textLines[] = 'Qualität: ' . $quality;
        }

        return [$sourValue, $pageCitation, $year, $textLines];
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
            'full'    => $clean,
            'given'   => $clean,
            'surname' => '',
        ];
    }
}
