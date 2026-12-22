<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * Deterministic rule-based entity extractor for historical German church books
 * (tuned for 17th/18th century Mecklenburg / OFB Plate baptism entries, Kurrent & Latin abbreviations).
 *
 * Returns entities for both:
 * - 3-color inline highlighting: 'person', 'date', 'entry_type'
 * - structured fields: 'place', 'occupation', 'godparent'
 */
final class EntityExtractor
{
    /**
     * @return array<int, array{entity_type:string, role:string, value:string, normalized_value?:string}>
     */
    public function extract(string $text, string $entryType = 'taufe'): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        // Collapse newlines into single spaces for cross-line pattern matching while preserving original words
        $flat = (string) preg_replace('/\s+/', ' ', $text);
        $entities = [];

        // Extract year if present anywhere in entry
        $year = '';
        if (preg_match('/\b(1[5-9]\d{2}|20\d{2})\b/', $flat, $ym)) {
            $year = $ym[1];
        }

        // 1) Entry type keywords (highlighted orange)
        if (preg_match_all('/\b(gebohren|geboren|geb\.|getauft|getaufft|taufe|copulirt|copuliert|getraut|heirat|beerdigt|begraben|gestorben|konfirmiert)\b/iu', $flat, $tm)) {
            $seen = [];
            foreach ($tm[1] as $kw) {
                $lk = mb_strtolower($kw);
                if (isset($seen[$lk])) {
                    continue;
                }
                $seen[$lk] = true;
                $entities[] = [
                    'entity_type' => 'entry_type',
                    'role'        => $entryType,
                    'value'       => $kw,
                ];
            }
        }

        // 2) Dates (highlighted green) — supports Xbr/10br/9br/8br/7br, optional (Dezember)/[Dezember], and "d. 26. dito"
        $monthPattern = '(?:Januar(?:y|ii|ij)?|Februar(?:y|ii|ij)?|M[aä]rz|Mart(?:y|ii|ij)?|April(?:is)?|Ma[iy]|Jun(?:i|y|ii)?|Jul(?:i|y|ii)?|August(?:i)?|Sept(?:ember|embr(?:is)?)?|Oct(?:ober|obr(?:is)?)?|Nov(?:ember|embr(?:is)?)?|Dez(?:ember)?|Dec(?:ember|embr(?:is)?)?|(?:7|8|9|10|X)b(?:e)?r\.?)';
        $birthDateRaw = '';
        $birthMonth   = '';

        // Birth date (before "getauft" or first date)
        if (preg_match('/((?:d\.|den)\s*)?(\d{1,2})\.?\s*(' . $monthPattern . ')(?:\s*[\(\[]\s*([A-Za-zÄÖÜäöüß]+)\s*[\)\]])?(?:\s+(\d{4}))?/iu', $flat, $dm)) {
            $birthDateRaw = trim($dm[0]);
            $birthMonth = !empty($dm[4]) ? $dm[4] : $dm[3];
            $dYear = !empty($dm[5]) ? $dm[5] : $year;
            $norm = $this->normalizeGedcomDate($dm[2], $birthMonth, $dYear);
            $entities[] = [
                'entity_type'      => 'date',
                'role'             => 'birth',
                'value'            => $birthDateRaw,
                'normalized_value' => $norm,
            ];
        }

        // Baptism date ("getauft d. 26. dito" OR "getauft d. 2. February")
        if (preg_match('/(?:getaufft|getauft)\s+((?:d\.|den)\s*)?(\d{1,2})\.?\s*(dito|eod\.?|' . $monthPattern . ')(?:\s*[\(\[]\s*([A-Za-zÄÖÜäöüß]+)\s*[\)\]])?(?:\s+(\d{4}))?/iu', $flat, $bm)) {
            $baptRaw = trim(($bm[1] ?? '') . $bm[2] . '. ' . $bm[3] . (!empty($bm[4]) ? ' (' . $bm[4] . ')' : '') . (!empty($bm[5]) ? ' ' . $bm[5] : ''));
            // Match exact substring from $flat so inline highlighting matches verbatim
            if (preg_match('/(?:getaufft|getauft)\s+((?:(?:d\.|den)\s*)?\d{1,2}\.?\s*(?:dito|eod\.?|' . $monthPattern . ')(?:\s*[\(\[]\s*[A-Za-zÄÖÜäöüß]+\s*[\)\]])?(?:\s+\d{4})?)/iu', $flat, $bExact)) {
                $baptRaw = trim($bExact[1]);
            }
            $mToken = strtolower($bm[3]) === 'dito' || str_starts_with(strtolower($bm[3]), 'eod')
                ? $birthMonth
                : (!empty($bm[4]) ? $bm[4] : $bm[3]);
            $bYear = !empty($bm[5]) ? $bm[5] : $year;
            $norm = $this->normalizeGedcomDate($bm[2], $mToken, $bYear);
            $entities[] = [
                'entity_type'      => 'date',
                'role'             => 'baptism',
                'value'            => $baptRaw,
                'normalized_value' => $norm,
            ];
        }

        // 3) Child name (for Taufe) — cross-line after "ist gebohren/geboren" up to comma / getauft / Gefattern
        if ($entryType === 'taufe') {
            if (preg_match('/\b(?:ist\s+)?(?:gebohren|geboren)\s+(?:ein\s+(?:Söhnlein|Töchterlein|Kind)\s*,?\s*)?([A-ZÄÖÜ][A-Za-zÄÖÜäöüß\-\.\[\]\?\s]{2,80}?)(?=\s*(?:,|;|\bgetaufft\b|\bgetauft\b|\bGefattern\b|\bGevattern\b|\bPaten\b|\bTestes\b|$))/iu', $flat, $cm)) {
                $child = trim($cm[1], " ,.;:");
                if ($child !== '') {
                    $entities[] = [
                        'entity_type' => 'person',
                        'role'        => 'child',
                        'value'       => $child,
                    ];
                }
            }
        }

        // 4) Place ("zu Plate", "in Banzkow", "ex Peccatel")
        if (preg_match('/\b(?:zu|in|ex)\s+([A-ZÄÖÜ][A-Za-zÄÖÜäöüß\-]{2,40})/u', $flat, $pm)) {
            $placeCandidate = trim($pm[1]);
            $stopWords = ['Dezember', 'January', 'Februar', 'February', 'Marty', 'April', 'Mayo', 'Juny', 'July', 'August', 'September', 'October', 'November', 'Anno'];
            if (!in_array($placeCandidate, $stopWords, true)) {
                $entities[] = [
                    'entity_type' => 'place',
                    'role'        => 'event',
                    'value'       => $placeCandidate,
                ];
            }
        }

        // 5) Occupation (common historical church book professions)
        if (preg_match('/\b(Pastor|Prediger|Küster|Schulmeister|Schneider|Schuster|Schmied|Müller|Müllers|Bauer|Hausmann|Büdner|Einlieger|Tagelöhner|Schäfer|Krüger|Weber|Zimmermann|Tischler|Knecht|Magdt|Magd|Soldat|Reiter)\b/iu', $flat, $om)) {
            $entities[] = [
                'entity_type' => 'occupation',
                'role'        => 'father',
                'value'       => trim($om[1]),
            ];
        }

        // 6) Godparents / Witnesses (everything after Gefattern / Gevattern / Paten / Testes)
        if (preg_match('/\b(?:Gefattern|Gevattern|Gevatter|Paten?|Testes|Zeugen?)\b\s*(?:sind|waren|seynd)?\s*:?\s*(.+)$/iu', $flat, $gm)) {
            $rawList = trim($gm[1], " .,;");
            if ($rawList !== '') {
                $entities[] = [
                    'entity_type' => 'godparent',
                    'role'        => 'godparent',
                    'value'       => $rawList,
                ];
            }
        }

        return $entities;
    }

    private function normalizeGedcomDate(string $day, string $monthRaw, string $year): string
    {
        $map = [
            'jan' => 'JAN', 'feb' => 'FEB', 'mär' => 'MAR', 'mar' => 'MAR',
            'apr' => 'APR', 'mai' => 'MAY', 'may' => 'MAY', 'jun' => 'JUN',
            'jul' => 'JUL', 'aug' => 'AUG',
            'sep' => 'SEP', '7br' => 'SEP', '7ber' => 'SEP',
            'oct' => 'OCT', 'okt' => 'OCT', '8br' => 'OCT', '8ber' => 'OCT',
            'nov' => 'NOV', '9br' => 'NOV', '9ber' => 'NOV',
            'dez' => 'DEC', 'dec' => 'DEC', '10br' => 'DEC', '10ber' => 'DEC',
            'xbr' => 'DEC', 'xber' => 'DEC',
        ];
        $m = strtolower(trim($monthRaw, '. '));
        $gedMonth = '';
        foreach ($map as $prefix => $code) {
            if (str_starts_with($m, $prefix)) {
                $gedMonth = $code;
                break;
            }
        }
        if ($gedMonth === '') {
            return '';
        }
        return trim(ltrim($day, '0') . ' ' . $gedMonth . ($year !== '' ? ' ' . $year : ''));
    }
}
