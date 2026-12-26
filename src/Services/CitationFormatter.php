<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * Unified citation, transcription, metadata and _TODO formatter shared by
 * BaptismImporter and EntryImporter for all 5 church book entry types.
 *
 * Output format inside GEDCOM `DATA/TEXT`:
 *   Quellenangabe: <sourceLabel>           (when no @S...@ XREF is linked)
 *   Fundstelle: Seite 299 / 1683 Nr. 4     (when any page/year/no is present)
 *
 *   === TRANSKRIPTION ===
 *   Zeile 1: ...
 *
 *   === METADATEN ===
 *   Bild: <image_name>
 *   rechts, Seite: 299
 *   Sterbe-Eintrag Nr. 4, 1683             (optional: entry_no and year are NOT required)
 *   Qualität: mäßig lesbar
 */
final class CitationFormatter
{
    public const ENTRY_LABELS = [
        'taufe'        => 'Tauf-Eintrag',
        'heirat'       => 'Heirats-Eintrag',
        'beerdigung'   => 'Sterbe-Eintrag',
        'konfirmation' => 'Konfirmations-Eintrag',
        'allegata'     => 'Allegata-Eintrag',
    ];

    /**
     * Extracts all uncertain/unreadable tokens from a transcription for `_TODO` creation.
     *
     * @return array<int, string>
     */
    public static function findUncertainTokens(string $text): array
    {
        $tokens = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $found = [];
        $seen = [];
        foreach ($tokens as $tok) {
            if (TextMerge::isUncertainToken($tok)) {
                $clean = trim($tok, ",;:");
                if ($clean !== '' && !isset($seen[$clean])) {
                    $seen[$clean] = true;
                    $found[] = $clean;
                }
            }
        }
        return $found;
    }

    /**
     * Builds the unified source citation, transcription block, metadata block
     * and optional `_TODO` GEDCOM line for unreadable/uncertain words.
     *
     * @param array<string, mixed> $meta
     * @return array{
     *   sour_value:string,
     *   page_citation:string,
     *   year:string,
     *   text_lines:array<int,string>,
     *   todo_line:?string,
     *   uncertain_tokens:array<int,string>
     * }
     */
    public static function build(
        string $entryType,
        string $rawText,
        string $sourceLabel,
        string $sourceXref,
        array $meta,
        string $dateHint = ''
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

        // Optional Fundstelle / PAGE citation (neither entry_no nor year is mandatory)
        $pageParts = [];
        if ($bookPage !== '') {
            $pageParts[] = 'Seite ' . $bookPage;
        }
        $subRef = trim(($year !== '' ? $year . ' ' : '') . ($entryNo !== '' ? 'Nr. ' . $entryNo : ''));
        if ($subRef !== '') {
            $pageParts[] = $subRef;
        }
        $pageCitation = implode(' / ', $pageParts);
        $cleanXref = strtoupper(trim($sourceXref, " @\t\n\r"));
        $sourValue = $cleanXref !== '' ? '@' . $cleanXref . '@' : ($sourceLabel !== '' ? $sourceLabel : 'Kirchenbuch');

        $textLines = [];
        if ($sourceLabel !== '') {
            $textLines[] = 'Quellenangabe: ' . $sourceLabel;
        }
        if ($pageCitation !== '') {
            $textLines[] = 'Fundstelle: ' . $pageCitation;
        }
        if ($textLines !== []) {
            $textLines[] = '';
        }

        $textLines[] = '=== TRANSKRIPTION ===';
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

        $entryLabel = self::ENTRY_LABELS[$entryType] ?? 'Eintrag';
        if ($entryNo !== '' || $year !== '') {
            $refLine = $entryNo !== ''
                ? $entryLabel . ' Nr. ' . $entryNo . ($year !== '' ? ', ' . $year : '')
                : $entryLabel . ', ' . $year;
            $textLines[] = $refLine;
        }
        if ($quality !== '') {
            $textLines[] = 'Qualität: ' . $quality;
        }

        // Automatic _TODO task if unreadable/uncertain words exist
        $uncertain = self::findUncertainTokens($rawText);
        $todoLine = null;
        if ($uncertain !== []) {
            $preview = implode(', ', array_slice($uncertain, 0, 12));
            if (count($uncertain) > 12) {
                $preview .= ' …';
            }
            $todoLine = '1 _TODO Nicht lesbare/unsichere Wörter prüfen: ' . $preview;
        }

        return [
            'sour_value'       => $sourValue,
            'page_citation'    => $pageCitation,
            'year'             => $year,
            'text_lines'       => $textLines,
            'todo_line'        => $todoLine,
            'uncertain_tokens' => $uncertain,
        ];
    }
}
