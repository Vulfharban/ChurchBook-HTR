<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;

/**
 * MVP Webtrees importer for baptism (Taufe) entries.
 * Generates the exact Webtrees GEDCOM layout:
 * - BIRT with DATE, PLAC, SOUR (@S...@ or text), PAGE, DATA/TEXT (TRANSKRIPTION + METADATEN)
 * - CHR with DATE, PLAC, NOTE Paten: ..., SOUR/PAGE
 * - NO automatic DEAT Y (left open so burial records can be linked later)
 * - Optional FAMC/CHIL attachment to an existing family
 */
final class BaptismImporter
{
    /**
     * @param array<string, string> $fields Keys: child, birth_date, bapt_date, father, mother, place, occupation, godparents
     * @param array<string, mixed>  $meta   Keys: source_xref, source_label, image_name, side, book_page, entry_no, quality, year
     * @return array{success:bool, xref?:string, target_type?:string, action?:string, message?:string, error?:string}
     */
    public function import(
        Tree $tree,
        array $fields,
        string $rawText,
        string $sourceLabel,
        string $familyXref = '',
        array $meta = []
    ): array {
        $childName = trim((string) ($fields['child'] ?? ''));
        if ($childName === '') {
            return ['success' => false, 'error' => 'Bitte mindestens den Namen des Täuflings angeben.'];
        }

        $sourceXref = strtoupper(trim((string) ($meta['source_xref'] ?? ''), " @\t\n\r"));
        if ($sourceXref !== '' && Registry::sourceFactory()->make($sourceXref, $tree) === null) {
            return ['success' => false, 'error' => 'Quelle @' . $sourceXref . '@ wurde im Stammbaum nicht gefunden.'];
        }

        $birthDateRaw = trim((string) ($fields['birth_date'] ?? ''));
        $baptDateRaw  = trim((string) ($fields['bapt_date'] ?? ''));
        $place        = trim((string) ($fields['place'] ?? ''));
        $godparents   = trim((string) ($fields['godparents'] ?? ''));
        $bookPage     = trim((string) ($meta['book_page'] ?? ''));
        $entryNo      = trim((string) ($meta['entry_no'] ?? ''));
        $quality      = trim((string) ($meta['quality'] ?? 'mäßig lesbar'));
        $imageName    = trim((string) ($meta['image_name'] ?? ''));
        $sideRaw      = (string) ($meta['side'] ?? '');
        $sideLabel    = $sideRaw === 'right' ? 'rechts' : ($sideRaw === 'left' ? 'links' : 'ganze Seite');

        $year = trim((string) ($meta['year'] ?? ''));
        if ($year === '' && preg_match('/\b(1[5-9]\d{2}|20\d{2})\b/', $birthDateRaw . ' ' . $baptDateRaw . ' ' . $rawText, $ym)) {
            $year = $ym[1];
        }

        $birthParsed = EntityExtractor::normalizeDate($birthDateRaw, $year, '');
        $birthDate   = $birthParsed['gedcom'];
        $baptParsed  = EntityExtractor::normalizeDate($baptDateRaw, $year !== '' ? $year : $birthParsed['year'], $birthParsed['month']);
        $baptDate    = $baptParsed['gedcom'];

        $pageParts = [];
        if ($bookPage !== '') {
            $pageParts[] = 'Seite ' . $bookPage;
        }
        $subRef = trim(($year !== '' ? $year . ' ' : '') . ($entryNo !== '' ? 'Nr. ' . $entryNo : ''));
        if ($subRef !== '') {
            $pageParts[] = $subRef;
        }
        $pageCitation = implode(' / ', $pageParts);

        $nameParts = $this->splitGedcomName($childName);
        $lines = [
            '0 @@ INDI',
            '1 NAME ' . $nameParts['full'],
            '2 TYPE birth',
        ];
        if ($nameParts['given'] !== '') {
            $lines[] = '2 GIVN ' . $nameParts['given'];
        }
        if ($nameParts['surname'] !== '') {
            $lines[] = '2 SURN ' . $nameParts['surname'];
        }

        // 1 BIRT with full source citation + TRANSKRIPTION + METADATEN
        $lines[] = '1 BIRT';
        if ($birthDate !== '') {
            $lines[] = '2 DATE ' . $birthDate;
        }
        if ($place !== '') {
            $lines[] = '2 PLAC ' . $place;
        }

        $sourValue = $sourceXref !== '' ? '@' . $sourceXref . '@' : ($sourceLabel !== '' ? $sourceLabel : 'Kirchenbuch');
        $lines[] = '2 SOUR ' . $sourValue;
        if ($pageCitation !== '') {
            $lines[] = '3 PAGE ' . $pageCitation;
        }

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

        $lines[] = '3 DATA';
        $lines[] = '4 TEXT ' . array_shift($textLines);
        foreach ($textLines as $tl) {
            $lines[] = $tl === '' ? '5 CONT' : ('5 CONT ' . $tl);
        }

        // 1 CHR (Taufe) with godparents NOTE and source/page citation
        $lines[] = '1 CHR';
        if ($baptDate !== '') {
            $lines[] = '2 DATE ' . $baptDate;
        }
        if ($place !== '') {
            $lines[] = '2 PLAC ' . $place;
        }
        if ($godparents !== '') {
            $lines[] = '2 NOTE Paten: ' . $godparents;
        }
        $lines[] = '2 SOUR ' . $sourValue;
        if ($pageCitation !== '') {
            $lines[] = '3 PAGE ' . $pageCitation;
        }

        // Extra parent / occupation note (when not linked to a family yet)
        $extraNotes = [];
        if (!empty($fields['father'])) {
            $extraNotes[] = 'Vater: ' . trim($fields['father']);
        }
        if (!empty($fields['mother'])) {
            $extraNotes[] = 'Mutter: ' . trim($fields['mother']);
        }
        if (!empty($fields['occupation'])) {
            $extraNotes[] = 'Beruf: ' . trim($fields['occupation']);
        }
        if ($extraNotes !== []) {
            $lines[] = '1 NOTE ' . implode(' | ', $extraNotes);
        }

        // Optional existing family link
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
                    'message'     => "Person {$xref} angelegt (ohne Tod-Flag) und Familie {$familyXref} als Kind hinzugefügt.",
                ];
            }

            return [
                'success'     => true,
                'xref'        => $xref,
                'target_type' => 'individual',
                'action'      => 'created',
                'message'     => "Neue Person {$xref} erfolgreich angelegt (inkl. Quelle & Transkription, ohne Tod-Flag).",
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Webtrees-Import fehlgeschlagen: ' . $e->getMessage()];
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
