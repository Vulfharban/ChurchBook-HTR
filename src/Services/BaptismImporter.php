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
        $childName  = trim((string) ($fields['child'] ?? ''));
        $personXref = strtoupper(trim((string) ($meta['person_xref'] ?? ''), " @\t\n\r"));
        if ($personXref === '' && $childName === '') {
            return ['success' => false, 'error' => 'Bitte mindestens den Namen des Täuflings oder eine bestehende Person (XREF) angeben.'];
        }

        $sourceXref = strtoupper(trim((string) ($meta['source_xref'] ?? ''), " @\t\n\r"));
        if ($sourceXref !== '' && Registry::sourceFactory()->make($sourceXref, $tree) === null) {
            return ['success' => false, 'error' => 'Quelle @' . $sourceXref . '@ wurde im Stammbaum nicht gefunden.'];
        }

        $birthDateRaw = trim((string) ($fields['birth_date'] ?? ''));
        $baptDateRaw  = trim((string) ($fields['bapt_date'] ?? ''));
        $place        = trim((string) ($fields['place'] ?? ''));
        $baptPlace    = trim((string) ($fields['bapt_place'] ?? ''));
        $godparents   = trim((string) ($fields['godparents'] ?? ''));

        // Fallback: if the Taufdatum input field is empty, still extract it from the transcription text
        // (e.g. when the user edited the line text without re-clicking "Felder aus Text erkennen").
        if ($baptDateRaw === '' && trim($rawText) !== '') {
            foreach ((new EntityExtractor())->extract($rawText, 'taufe') as $ent) {
                if (($ent['entity_type'] ?? '') === 'date' && ($ent['role'] ?? '') === 'baptism') {
                    $baptDateRaw = trim((string) ($ent['normalized_value'] ?? ($ent['value'] ?? '')));
                    if ($baptDateRaw !== '') {
                        break;
                    }
                }
            }
        }

        $ctx = CitationFormatter::build('taufe', $rawText, $sourceLabel, $sourceXref, $meta, $birthDateRaw . ' ' . $baptDateRaw);
        $year         = $ctx['year'];
        $sourValue    = $ctx['sour_value'];
        $pageCitation = $ctx['page_citation'];
        $textLines    = $ctx['text_lines'];
        $mediaXref    = strtoupper(trim((string) ($meta['media_xref'] ?? ''), " @\t\n\r"));

        $birthParsed = EntityExtractor::normalizeDate($birthDateRaw, $year, '');
        $birthDate   = $birthParsed['gedcom'];
        $baptBaseYear = $year !== '' ? $year : $birthParsed['year'];
        $baptParsed  = EntityExtractor::normalizeDate($baptDateRaw, $baptBaseYear, $birthParsed['month']);
        $baptRollYear = EntityExtractor::applyYearRollover(
            $birthParsed['month'],
            $birthParsed['year'] !== '' ? $birthParsed['year'] : $year,
            $baptDateRaw,
            $baptParsed['month'],
            $baptParsed['year']
        );
        if ($baptRollYear !== $baptParsed['year']) {
            $baptParsed = EntityExtractor::normalizeDate($baptDateRaw, $baptRollYear, $birthParsed['month']);
        }
        $baptDate    = $baptParsed['gedcom'];

        // Non-overwrite rule: when linking to an existing person (person_xref),
        // NEVER overwrite existing BIRT/CHR/NAME data — only append a new SOUR citation.
        if ($personXref !== '') {
            $existing = Registry::individualFactory()->make($personXref, $tree);
            if ($existing === null) {
                return ['success' => false, 'error' => 'Person @' . $personXref . '@ wurde im Stammbaum nicht gefunden.'];
            }
            $append = ['1 SOUR ' . $sourValue];
            if ($pageCitation !== '') {
                $append[] = '2 PAGE ' . $pageCitation;
            }
            $append[] = '2 DATA';
            $tlCopy = $textLines;
            $append[] = '3 TEXT ' . (array_shift($tlCopy) ?? '');
            foreach ($tlCopy as $tl) {
                $append[] = $tl === '' ? '4 CONT' : ('4 CONT ' . $tl);
            }
            if ($mediaXref !== '') {
                $append[] = '2 OBJE @' . $mediaXref . '@';
            }
            if ($ctx['todo_line'] !== null) {
                $append[] = $ctx['todo_line'];
            }
            try {
                $existing->updateRecord(trim($existing->gedcom()) . "\n" . implode("\n", $append), false);
                return [
                    'success'     => true,
                    'xref'        => $personXref,
                    'target_type' => 'individual',
                    'action'      => 'appended',
                    'message'     => "Bestehende Person {$personXref} nicht überschrieben — Tauf-Quelle & Transkription angehängt.",
                ];
            } catch (\Throwable $e) {
                return ['success' => false, 'error' => 'Quelle konnte nicht an ' . $personXref . ' angehängt werden: ' . $e->getMessage()];
            }
        }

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
        $sex = self::normalizeSex((string) ($fields['sex'] ?? ''));
        if ($sex === '' && trim($rawText) !== '') {
            $sex = EntityExtractor::detectSex($rawText, 'taufe');
        }
        if ($sex === '') {
            return [
                'success' => false,
                'error'   => 'Bitte das Pflichtfeld „Geschlecht“ auswählen (Männlich, Weiblich oder Unbekannt).',
            ];
        }
        $lines[] = '1 SEX ' . $sex;

        // 1 BIRT with full source citation + TRANSKRIPTION + METADATEN
        $lines[] = '1 BIRT';
        if ($birthDate !== '') {
            $lines[] = '2 DATE ' . $birthDate;
        }
        if ($place !== '') {
            $lines[] = '2 PLAC ' . $place;
        }

        $lines[] = '2 SOUR ' . $sourValue;
        if ($pageCitation !== '') {
            $lines[] = '3 PAGE ' . $pageCitation;
        }

        $lines[] = '3 DATA';
        $lines[] = '4 TEXT ' . array_shift($textLines);
        foreach ($textLines as $tl) {
            $lines[] = $tl === '' ? '5 CONT' : ('5 CONT ' . $tl);
        }
        if ($mediaXref !== '') {
            $lines[] = '3 OBJE @' . $mediaXref . '@';
        }

        // 1 BAPM (Taufe in German Webtrees; CHR would display as "Kindstaufe")
        $lines[] = '1 BAPM';
        if ($baptDate !== '') {
            $lines[] = '2 DATE ' . $baptDate;
        }
        if ($baptPlace !== '') {
            $lines[] = '2 PLAC ' . $baptPlace;
        }
        if ($godparents !== '') {
            $lines[] = '2 NOTE Paten: ' . $godparents;
        }
        $lines[] = '2 SOUR ' . $sourValue;
        if ($pageCitation !== '') {
            $lines[] = '3 PAGE ' . $pageCitation;
        }
        if ($mediaXref !== '') {
            $lines[] = '3 OBJE @' . $mediaXref . '@';
        }

        // Automatic _TODO task when transcription has unreadable/uncertain words
        if ($ctx['todo_line'] !== null) {
            $lines[] = $ctx['todo_line'];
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
     * Normalizes user or AI sex values to valid GEDCOM SEX codes (`M`, `F`, `U`, or empty).
     */
    public static function normalizeSex(string $raw): string
    {
        $v = mb_strtoupper(trim($raw), 'UTF-8');
        return match ($v) {
            'M', 'MÄNNLICH', 'MAENNLICH', 'MALE', 'SOHN', 'JUNGE', 'KNABE', 'FILIUS' => 'M',
            'F', 'W', 'WEIBLICH', 'FEMALE', 'TOCHTER', 'MÄDCHEN', 'MAEDCHEN', 'FILIA' => 'F',
            'U', 'UNBEKANNT', 'UNKNOWN' => 'U',
            default => '',
        };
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
