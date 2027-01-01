<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * Deterministic rule-based entity extractor for historical German/Latin church books
 * (tuned for 17th/18th century Mecklenburg / OFB Plate baptism entries, Kurrent & Latin abbreviations).
 *
 * Returns entities for both:
 * - 3-color inline highlighting: 'person', 'date', 'entry_type' (uses original `value` verbatim)
 * - structured fields: 'place', 'occupation', 'godparent' (dates show clean Webtrees/GEDCOM `normalized_value`)
 */
final class EntityExtractor
{
    public const MONTH_REGEX = '(?:(?:I|J)an(?:uar(?:y|ÿ|ius|ii|ij)?)?\.?|Hartung|Eismond|Febr?(?:uar(?:y|ÿ|ius|ii|ij)?)?\.?|Hornung|M[aä]r(?:z|t(?:y|ÿ|ius|ii|ij)?)?\.?|Lenzing|Lenzmond|Apr(?:il(?:is)?)?\.?|Launing|Ostermond|Ma[ijyÿ](?:us|i)?\.?|Winnemond|Blumenmond|(?:I|J)un(?:ius|ii|ij|y|ÿ|i)?\.?|Brachet|Brachmond|(?:I|J)ul(?:ius|ii|ij|y|ÿ|i)?\.?|Heuet|Heuert|Heumond|Aug(?:ust(?:us|i)?)?\.?|Ernting|Erntemond|Sept?(?:ember|embris|embri)?\.?|Scheiding|Herbstmond|O[ck]t(?:ober|obris|obri)?\.?|Gilbhart|Weinmond|Nov(?:ember|embris|embri)?\.?|Nebelung|Windmond|Wintermond|De[cz](?:ember|embris|embri)?\.?|Julmond|Heilmond|Christmond|(?:VII|7)b(?:e)?r(?:is|i)?\.?|(?:VIII|8)b(?:e)?r(?:is|i)?\.?|(?:IX|9)b(?:e)?r(?:is|i)?\.?|(?:X|10)b(?:e)?r(?:is|i)?\.?)';

    public const SAME_MONTH_REGEX = '(?:dito|dtto|ditto|eod\.?\s*mens\.?|eod\.?|ejusdem|ejusd\.?|ejd\.?|ej\.|hujus|huj\.|hj\.)';

    public const SAME_DAY_REGEX = '(?:eodem\s*die|eod\.?\s*die|dicto\s*die|d\.?\s*d\.)';

    /**
     * Resolves a German/Latin/altrömisch month token to 3-letter GEDCOM code (JAN..DEC).
     */
    public static function resolveGedcomMonth(string $monthRaw): string
    {
        $m = mb_strtolower(trim($monthRaw, ". \t\n\r()[]"));
        $m = str_replace('ÿ', 'y', $m);
        if ($m === '') {
            return '';
        }

        // Exact/prefix Roman & numeric months first (order matters: VIII before VII, 10 before 1, IX before I)
        $exactMap = [
            'viiber' => 'SEP', 'viibris' => 'SEP', 'viibri' => 'SEP', 'viibr' => 'SEP',
            '7ber' => 'SEP', '7bris' => 'SEP', '7bri' => 'SEP', '7br' => 'SEP',
            'viiiber' => 'OCT', 'viiibris' => 'OCT', 'viiibri' => 'OCT', 'viiibr' => 'OCT',
            '8ber' => 'OCT', '8bris' => 'OCT', '8bri' => 'OCT', '8br' => 'OCT',
            'ixber' => 'NOV', 'ixbris' => 'NOV', 'ixbri' => 'NOV', 'ixbr' => 'NOV',
            '9ber' => 'NOV', '9bris' => 'NOV', '9bri' => 'NOV', '9br' => 'NOV',
            'xber' => 'DEC', 'xbris' => 'DEC', 'xbri' => 'DEC', 'xbr' => 'DEC',
            '10ber' => 'DEC', '10bris' => 'DEC', '10bri' => 'DEC', '10br' => 'DEC',
        ];
        if (isset($exactMap[$m])) {
            return $exactMap[$m];
        }

        $prefixMap = [
            'jan' => 'JAN', 'ian' => 'JAN', 'hartung' => 'JAN', 'eismond' => 'JAN',
            'feb' => 'FEB', 'hornung' => 'FEB',
            'mär' => 'MAR', 'mar' => 'MAR', 'maer' => 'MAR', 'lenzing' => 'MAR', 'lenzmond' => 'MAR',
            'apr' => 'APR', 'launing' => 'APR', 'ostermond' => 'APR',
            'mai' => 'MAY', 'maj' => 'MAY', 'may' => 'MAY', 'winnemond' => 'MAY', 'blumenmond' => 'MAY',
            'jun' => 'JUN', 'iun' => 'JUN', 'brachet' => 'JUN', 'brachmond' => 'JUN',
            'jul' => 'JUL', 'iul' => 'JUL', 'heuet' => 'JUL', 'heuert' => 'JUL', 'heumond' => 'JUL',
            'aug' => 'AUG', 'ernting' => 'AUG', 'erntemond' => 'AUG',
            'sep' => 'SEP', 'scheiding' => 'SEP', 'herbstmond' => 'SEP',
            'oct' => 'OCT', 'okt' => 'OCT', 'gilbhart' => 'OCT', 'weinmond' => 'OCT',
            'nov' => 'NOV', 'nebelung' => 'NOV', 'windmond' => 'NOV', 'wintermond' => 'NOV',
            'dez' => 'DEC', 'dec' => 'DEC', 'julmond' => 'DEC', 'heilmond' => 'DEC', 'christmond' => 'DEC',
        ];
        foreach ($prefixMap as $prefix => $code) {
            if (str_starts_with($m, $prefix)) {
                return $code;
            }
        }
        return '';
    }

    /**
     * Converts a raw church book date (e.g. "d. 23 Xbr (Dezember)", "3tia 9bris", "d. 26. dito")
     * into GEDCOM format (e.g. "23 DEC 1676", "3 NOV 1676", "26 DEC 1676").
     *
     * @return array{gedcom:string, month:string, year:string}
     */
    public static function normalizeDate(string $raw, string $fallbackYear = '', string $fallbackMonth = ''): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return ['gedcom' => '', 'month' => '', 'year' => $fallbackYear];
        }

        // Preserve already normalized GEDCOM Julian or Gregorian date
        if (preg_match('/^(@#DJULIAN@\s+)?(\d{1,2})\s+(JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)(?:\s+(\d{4}))?$/i', $raw, $m)) {
            $prefix = !empty($m[1]) ? '@#DJULIAN@ ' : '';
            $day    = ltrim($m[2], '0') ?: $m[2];
            $month  = strtoupper($m[3]);
            $year   = !empty($m[4]) ? $m[4] : $fallbackYear;
            return [
                'gedcom' => trim($prefix . $day . ' ' . $month . ($year !== '' ? ' ' . $year : '')),
                'month'  => $month,
                'year'   => $year,
            ];
        }

        // Dual Julian/Gregorian date (e.g. "14/25 Jan 1700", "14 / 25. Januar 1700")
        // When the two days differ by 10..13 days, store as GEDCOM "@#DJULIAN@ <julian_day> <MON> <YEAR>".
        $year = $fallbackYear;
        if (preg_match('/\b(1[5-9]\d{2}|20\d{2})\b/', $raw, $ym)) {
            $year = $ym[1];
        }
        if (preg_match('/\b(\d{1,2})\.?\s*\/\s*(\d{1,2})\.?\s*(' . self::MONTH_REGEX . ')(?:\s+(\d{4}))?/iu', $raw, $jm)) {
            $d1 = (int) $jm[1];
            $d2 = (int) $jm[2];
            $diff = abs($d2 - $d1);
            $month = self::resolveGedcomMonth($jm[3]);
            $jYear = !empty($jm[4]) ? $jm[4] : $year;
            if ($month !== '' && $diff >= 10 && $diff <= 13) {
                $julianDay = min($d1, $d2);
                return [
                    'gedcom' => trim('@#DJULIAN@ ' . $julianDay . ' ' . $month . ($jYear !== '' ? ' ' . $jYear : '')),
                    'month'  => $month,
                    'year'   => $jYear,
                ];
            }
        }

        $day = '';
        if (preg_match('/\b(\d{1,2})(?:st|nd|rd|th|ma|da|tia|ta)?\.?\b/iu', $raw, $dm)) {
            $day = ltrim($dm[1], '0') ?: $dm[1];
        }

        $month = '';
        // Prefer explicit month in parentheses/brackets like "Xbr (Dezember)"
        if (preg_match('/[\(\[]\s*([A-Za-zÄÖÜäöüß0-9\.]+)\s*[\)\]]/u', $raw, $pm)) {
            $month = self::resolveGedcomMonth($pm[1]);
        }
        if ($month === '') {
            if (preg_match('/\b' . self::SAME_MONTH_REGEX . '/iu', $raw) && $fallbackMonth !== '') {
                $month = $fallbackMonth;
            } elseif (preg_match('/\b(' . self::MONTH_REGEX . ')/iu', $raw, $mm)) {
                $month = self::resolveGedcomMonth($mm[1]);
            }
        }

        if ($day !== '' && $month !== '') {
            return [
                'gedcom' => trim($day . ' ' . $month . ($year !== '' ? ' ' . $year : '')),
                'month'  => $month,
                'year'   => $year,
            ];
        }

        return ['gedcom' => $raw, 'month' => $fallbackMonth, 'year' => $year];
    }

    /**
     * Rolls the secondary event year forward by +1 when crossing New Year
     * (e.g. birth in NOV/DEC 1679 and baptism in JAN/FEB with no explicit year -> 1680).
     */
    public static function applyYearRollover(
        string $primaryMonth,
        string $primaryYear,
        string $secondaryRaw,
        string $secondaryMonth,
        string $secondaryYear
    ): string {
        $hasExplicitYear = (bool) preg_match('/\b(1[5-9]\d{2}|20\d{2})\b/', $secondaryRaw);
        if (!$hasExplicitYear && $primaryYear !== '' && ctype_digit($primaryYear)) {
            if (in_array($primaryMonth, ['NOV', 'DEC'], true) && in_array($secondaryMonth, ['JAN', 'FEB'], true)) {
                return (string) ((int) $primaryYear + 1);
            }
        }
        return $secondaryYear;
    }

    /**
     * Automatically detects grammatical sex ('M', 'F', or '') from German/Latin church book text.
     *
     * For 'taufe' entries, ONLY explicit child-related indicators BEFORE any godparent/witness
     * marker are checked so that a parent's or godparent's role/occupation never overrides the child's sex.
     */
    public static function detectSex(string $text, string $entryType = 'taufe'): string
    {
        $flat = trim((string) preg_replace('/\s+/', ' ', $text));
        if ($flat === '') {
            return '';
        }

        $scanText = $flat;
        if ($entryType === 'taufe') {
            $cut = preg_split('/\b(?:Taufpat(?:h)?en?|Gefattern?|Gevattern?|Pat(?:h)?en?|Compatres|Taufzeugen?|Trauzeugen?|Zeugen?|Testes)\b/iu', $flat, 2);
            if (is_array($cut) && isset($cut[0])) {
                $scanText = trim($cut[0]);
            }
        }

        // Priority 1: Child / grandchild kinship terms (safe for both taufe and beerdigung/konfirmation)
        $childFemale = '/\b(?:Töchterlein|Toechterlein|Tochter|Mägdlein|Maegdlein|Mädchen|Maedchen|Mägdchen|Enkelin|Urenkelin|filia|puella|geborene)\b/iu';
        $childMale   = '/\b(?:Söhnlein|Soehnlein|Sohn|Knabe|Junge|Enkel|Urenkel|filius|puer|geborener)\b/iu';
        $hit = self::matchEarliestGender($scanText, $childFemale, $childMale);
        if ($hit !== '' || $entryType === 'taufe') {
            return $hit;
        }

        // Priority 2 (non-baptism single-person entries): titles, marital status & gendered occupations
        $personFemale = '/\b(?:Frau|Ehefrau|Hausfrau|Witwe|Wittwe|relicta|rel\.?\s*vid\.?|Mutter|Schwester|Braut|Jungfrau|Jgfr\.?|virgo|Magd|Magdt|Dienstmagd|Pächterin|Paechterin|Kolonistin|Bäuerin|Baeuerin|Büdnerin|Buednerin|Einliegerin|Tagelöhnerin|Tageloehnerin|Schäferin|Schaeferin|Müllerin|Muellerin|Schusterin|Schneiderin|Schmiedin|Krügerin|Kruegerin|Weberin|Wirtin|materna|spuria|impraegnata|impraeg\.?|stuprata|stupr\.?|deflorata|puerpera|uxor|ux\.|vidua|vid\.|mater|soror|sponsa)\b/iu';
        $personMale   = '/\b(?:Herr|Ehemann|Witwer|Wittwer|relictus|Vater|Bruder|Bräutigam|Braeutigam|Junggesell|Knecht|famulus|Pächter|Paechter|Kolonist|Bauer|Büdner|Buedner|Einlieger|Tagelöhner|Tageloehner|Schäfer|Schaefer|Müller|Mueller|Schuster|Schneider|Schmied|Krüger|Krueger|Weber|Zimmermann|Tischler|Wirt|Pastor|Prediger|Küster|Kuester|edituus|Schulmeister|ludimoderator|ludimod\.?|praeceptor|magister|Soldat|Reiter|Hausmann|paternus|spurius|stuprator|maritus|viduus|pater|frater|sponsus|juvenis)\b/iu';

        return self::matchEarliestGender($scanText, $personFemale, $personMale);
    }

    /**
     * Returns 'F' or 'M' depending on which pattern matches earliest in $text (or '' if neither).
     */
    private static function matchEarliestGender(string $text, string $femalePattern, string $malePattern): string
    {
        $mf = [];
        $mm = [];
        $hasF = preg_match($femalePattern, $text, $mf, PREG_OFFSET_CAPTURE) === 1;
        $hasM = preg_match($malePattern, $text, $mm, PREG_OFFSET_CAPTURE) === 1;
        if ($hasF && !$hasM) {
            return 'F';
        }
        if ($hasM && !$hasF) {
            return 'M';
        }
        if ($hasF && $hasM) {
            return ($mf[0][1] ?? PHP_INT_MAX) < ($mm[0][1] ?? PHP_INT_MAX) ? 'F' : 'M';
        }
        return '';
    }

    /**
     * @return array<int, array{entity_type:string, role:string, value:string, normalized_value?:string}>
     */
    public function extract(string $text, string $entryType = 'taufe', string $fallbackYear = ''): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        // Rejoin words hyphenated across line breaks (e.g. "ge-\ntauft" -> "getauft", "Mar-\ngaretha" -> "Margaretha")
        // without altering the original text stored in the editor.
        $dehyphen = (string) preg_replace('/(\p{L})[\-–=¬\x{00AD}]\s*\r?\n\s*(\p{L})/u', '$1$2', $text);
        $flat = (string) preg_replace('/\s+/', ' ', $dehyphen);
        $entities = [];

        $year = trim($fallbackYear);
        if (!preg_match('/^(1[5-9]\d{2}|20\d{2})$/', $year)) {
            $year = '';
        }
        if (preg_match('/\b(1[5-9]\d{2}|20\d{2})\b/', $flat, $ym)) {
            $year = $ym[1];
        }

        // 1) Entry type keywords (highlighted orange)
        if (preg_match_all('/\b(gebohren|geboren|geb\.|natus|nata|nat\.|getauft|getaufft|getauff[\.:]|get[\.:]|baptizatus|bapt\.|renatus|renat\.|taufe|copulirt|copuliert|copulation|cop\.|despons\.|getraut|heirat|proclamiert|procl\.|beerdigt|begraben|sepultus|sepultura|sepult[\.:]|sep\.|gestorben|defunctus|demortus|def\.|obiit|mort\.|konfirmiert|confirmirt)(?=\s|$|[.,;:])/iu', $flat, $tm)) {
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

        // 2) Primary date (birth / marriage / death / confirmation / document)
        $birthMonth = '';
        $birthYear = $year;
        $birthNormalized = '';
        $dateRole = match ($entryType) {
            'heirat'       => 'marriage',
            'beerdigung'   => 'death',
            'konfirmation' => 'confirmation',
            'allegata'     => 'document',
            default        => 'birth',
        };
        $birthPattern = '/((?:d\.?|den)\s*)?(\d{1,2})(?:st|nd|rd|th|ma|da|tia|ta)?[.,]?\s*(' . self::MONTH_REGEX . ')(?:\s*[\(\[]\s*([A-Za-zÄÖÜäöüß]+)\s*[\)\]])?(?:\s+(\d{4}))?/iu';
        if (preg_match($birthPattern, $flat, $dm)) {
            $birthRaw = trim($dm[0]);
            $norm = self::normalizeDate($birthRaw, $year, '');
            $birthMonth = $norm['month'];
            $birthYear = $norm['year'] !== '' ? $norm['year'] : $year;
            $birthNormalized = $norm['gedcom'];
            $entities[] = [
                'entity_type'      => 'date',
                'role'             => $dateRole,
                'value'            => $birthRaw,
                'normalized_value' => $birthNormalized,
            ];
        }

        // 3) Secondary event date (baptism for taufe, burial for beerdigung)
        if ($entryType === 'taufe') {
            $baptPattern = '/(?:\bgetaufft\b|\bgetauft\b|\bgetauff[\.:]|\bget[\.:]|\bbaptizatus\b|\bbapt[\.:]|\brenatus\b|\brenat[\.:])\s*:?\s*((?:(?:d\.?|den)\s*)?\d{1,2}(?:st|nd|rd|th|ma|da|tia|ta)?[.,]?\s*(?:' . self::SAME_MONTH_REGEX . '|' . self::MONTH_REGEX . ')(?:\s*[\(\[]\s*[A-Za-zÄÖÜäöüß]+\s*[\)\]])?(?:\s+\d{4})?)/iu';
            $baptSameDayPattern = '/(?:\bgetaufft\b|\bgetauft\b|\bgetauff[\.:]|\bget[\.:]|\bbaptizatus\b|\bbapt[\.:]|\brenatus\b|\brenat[\.:])\s*:?\s*(' . self::SAME_DAY_REGEX . ')/iu';
            if (preg_match($baptPattern, $flat, $bm)) {
                $baptRaw = trim($bm[1]);
                $norm = self::normalizeDate($baptRaw, $birthYear, $birthMonth);
                $rollYear = self::applyYearRollover($birthMonth, $birthYear, $baptRaw, $norm['month'], $norm['year']);
                if ($rollYear !== $norm['year']) {
                    $norm = self::normalizeDate($baptRaw, $rollYear, $birthMonth);
                }
                $entities[] = [
                    'entity_type'      => 'date',
                    'role'             => 'baptism',
                    'value'            => $baptRaw,
                    'normalized_value' => $norm['gedcom'],
                ];
            } elseif ($birthNormalized !== '' && preg_match($baptSameDayPattern, $flat, $bm)) {
                $entities[] = [
                    'entity_type'      => 'date',
                    'role'             => 'baptism',
                    'value'            => trim($bm[1]),
                    'normalized_value' => $birthNormalized,
                ];
            }
        } elseif ($entryType === 'beerdigung') {
            $burPattern = '/(?:begraben|beerdigt|sepultus|sepultura|sepult[\.:]?|sep\.)\s*:?\s*((?:(?:d\.?|den)\s*)?\d{1,2}(?:st|nd|rd|th|ma|da|tia|ta)?[.,]?\s*(?:' . self::SAME_MONTH_REGEX . '|' . self::MONTH_REGEX . ')(?:\s*[\(\[]\s*[A-Za-zÄÖÜäöüß]+\s*[\)\]])?(?:\s+\d{4})?)/iu';
            $burSameDayPattern = '/(?:begraben|beerdigt|sepultus|sepultura|sepult[\.:]?|sep\.)\s*:?\s*(' . self::SAME_DAY_REGEX . ')/iu';
            if (preg_match($burPattern, $flat, $bm)) {
                $burRaw = trim($bm[1]);
                $norm = self::normalizeDate($burRaw, $birthYear, $birthMonth);
                $rollYear = self::applyYearRollover($birthMonth, $birthYear, $burRaw, $norm['month'], $norm['year']);
                if ($rollYear !== $norm['year']) {
                    $norm = self::normalizeDate($burRaw, $rollYear, $birthMonth);
                }
                $entities[] = [
                    'entity_type'      => 'date',
                    'role'             => 'burial',
                    'value'            => $burRaw,
                    'normalized_value' => $norm['gedcom'],
                ];
            } elseif ($birthNormalized !== '' && preg_match($burSameDayPattern, $flat, $bm)) {
                $entities[] = [
                    'entity_type'      => 'date',
                    'role'             => 'burial',
                    'value'            => trim($bm[1]),
                    'normalized_value' => $birthNormalized,
                ];
            }
        }

        // 4) Entry-type-specific person extraction (never treat role marker words as person names)
        $markerStop = '(?:\bgetaufft\b|\bgetauft\b|\bgetauff[\.:]|\bget[\.:]|\bGefattern?\b|\bGevattern?\b|\bTaufpat(?:h)?en?\b|\bPat(?:h)?en?\b|\bTaufzeugen?\b|\bTrauzeugen?\b|\bZeugen?\b|\bTestes\b|\bCompatres\b|\bEltern\b)';
        if ($entryType === 'taufe') {
            if (preg_match('/\b(?:ist\s+)?(?:gebohren|geboren)\s+(?:ein\s+(?:Söhnlein|Töchterlein|Kind)\s*,?\s*)?([A-ZÄÖÜ][A-Za-zÄÖÜäöüß\-\.\[\]\?\s]{2,80}?)(?=\s*(?:,|;|\bzu\b|\bin\b|\bex\b|' . $markerStop . '|$))/iu', $flat, $cm)) {
                $child = self::cleanPersonName($cm[1]);
                if ($child !== '') {
                    $entities[] = [
                        'entity_type' => 'person',
                        'role'        => 'child',
                        'value'       => $child,
                    ];
                }
            } elseif (preg_match('/\b(?:zu|in)\s+[A-ZÄÖÜ][A-Za-zÄÖÜäöüß\-]{2,40}\s+([A-ZÄÖÜ][A-Za-zÄÖÜäöüß\-\.\[\]\?\s]{2,80}?)(?=\s*(?:,|;|\bgetaufft\b|\bgetauft\b|\bgetauff[\.:]|\bget[\.:]|' . $markerStop . '|$))/iu', $flat, $cm)) {
                $child = self::cleanPersonName($cm[1]);
                if ($child !== '') {
                    $entities[] = [
                        'entity_type' => 'person',
                        'role'        => 'child',
                        'value'       => $child,
                    ];
                }
            }
        } elseif ($entryType === 'heirat' || $entryType === 'allegata') {
            if (preg_match('/([A-ZÄÖÜ][A-Za-zÄÖÜäöüß\-\.\s]{2,55}?)\s+(?:mit|und|cum)\s+([A-ZÄÖÜ][A-Za-zÄÖÜäöüß\-\.\s]{2,55}?)(?=\s*(?:,|;|\bzu\b|\bin\b|\bex\b|\bcopul|\bgetraut|' . $markerStop . '|$))/iu', $flat, $hm)) {
                $groom = self::cleanPersonName($hm[1]);
                $bride = self::cleanPersonName($hm[2]);
                if ($groom !== '') {
                    $entities[] = ['entity_type' => 'person', 'role' => 'groom', 'value' => $groom];
                }
                if ($bride !== '') {
                    $entities[] = ['entity_type' => 'person', 'role' => 'bride', 'value' => $bride];
                }
            }
        } elseif ($entryType === 'beerdigung') {
            if (preg_match('/\b(?:gestorben|begraben|beerdigt|verstorben)\s+(?:ist\s+)?([A-ZÄÖÜ][A-Za-zÄÖÜäöüß\-\.\s]{2,60}?)(?=\s*(?:,|;|\bzu\b|\bin\b|\bex\b|\balt\b|\bbegraben\b|\bbeerdigt\b|' . $markerStop . '|$))/iu', $flat, $dm2)) {
                $dec = self::cleanPersonName($dm2[1]);
                if ($dec !== '') {
                    $entities[] = ['entity_type' => 'person', 'role' => 'deceased', 'value' => $dec];
                }
            }
        } elseif ($entryType === 'konfirmation') {
            if (preg_match('/\b(?:konfirmiert|confirmirt)\s+(?:ist\s+)?([A-ZÄÖÜ][A-Za-zÄÖÜäöüß\-\.\s]{2,60}?)(?=\s*(?:,|;|\bSohn\b|\bTochter\b|\bzu\b|\bin\b|' . $markerStop . '|$))/iu', $flat, $km)) {
                $conf = self::cleanPersonName($km[1]);
                if ($conf !== '') {
                    $entities[] = ['entity_type' => 'person', 'role' => 'confirmand', 'value' => $conf];
                }
            }
        }

        // 4b) Automatic sex detection (child/deceased/confirmand)
        if (in_array($entryType, ['taufe', 'beerdigung', 'konfirmation'], true)) {
            $detectedSex = self::detectSex($flat, $entryType);
            if ($detectedSex !== '') {
                $sexRole = match ($entryType) {
                    'beerdigung'   => 'deceased',
                    'konfirmation' => 'confirmand',
                    default        => 'child',
                };
                $entities[] = [
                    'entity_type' => 'sex',
                    'role'        => $sexRole,
                    'value'       => $detectedSex,
                ];
            }
        }

        // 5) Place ("zu Plate", "in Banzkow", "ex Peccatel")
        if (preg_match('/\b(?:zu|in|ex)\s+([A-ZÄÖÜ][A-Za-zÄÖÜäöüß\-]{2,40})/u', $flat, $pm)) {
            $placeCandidate = trim($pm[1]);
            $stopWords = ['Dezember', 'January', 'Januar', 'Februar', 'February', 'Marty', 'März', 'April', 'Mayo', 'Mai', 'Juny', 'Juni', 'July', 'Juli', 'August', 'September', 'October', 'Oktober', 'November', 'Anno'];
            if (!in_array($placeCandidate, $stopWords, true)) {
                $entities[] = [
                    'entity_type' => 'place',
                    'role'        => 'event',
                    'value'       => $placeCandidate,
                ];
            }
        }

        // 6) Occupation (role depends on entry type)
        if (preg_match('/\b(Pastor|Prediger|Magister|Küster|Edituus|Schulmeister|Ludimoderator|Praeceptor|Obstetrix|Hebamme|Tutor|Vormund|Nuntius|Bote|Schneider|Schuster|Schmied|Müller|Müllers|Bauer|Hausmann|Büdner|Einlieger|Tagelöhner|Schäfer|Krüger|Weber|Zimmermann|Tischler|Knecht|Famulus|Magdt|Magd|Soldat|Reiter)\b/iu', $flat, $om)) {
            $occRole = match ($entryType) {
                'beerdigung'         => 'deceased',
                'heirat', 'allegata' => 'groom',
                default              => 'father',
            };
            $entities[] = [
                'entity_type' => 'occupation',
                'role'        => $occRole,
                'value'       => trim($om[1]),
            ];
        }

        // 7) Godparents (Taufpaten) & Witnesses (Zeugen) — keywords are markers, NEVER person names!
        $gpMarker  = '(?:Taufpat(?:h)?en?|Patrini|Gefattern?|Gevattern?|Pat(?:h)?en?|Compater|Compatres)';
        $witMarker = '(?:Trauzeugen?|Taufzeugen?|Zeugen?|Testes|Testis)';

        if ($entryType === 'taufe') {
            if (preg_match('/\b' . $gpMarker . '\b\s*(?:sind|waren|seynd|seyn)?\s*:?\s*(.+?)(?=\s*(?:\b' . $witMarker . '\b|$))/iu', $flat, $gm)) {
                $rawList = self::cleanRoleList($gm[1]);
                if ($rawList !== '') {
                    $entities[] = [
                        'entity_type' => 'godparent',
                        'role'        => 'godparent',
                        'value'       => $rawList,
                    ];
                }
            }
            if (preg_match('/\b' . $witMarker . '\b\s*(?:sind|waren|seynd|seyn)?\s*:?\s*(.+)$/iu', $flat, $wm)) {
                $rawList = self::cleanRoleList($wm[1]);
                if ($rawList !== '') {
                    $entities[] = [
                        'entity_type' => 'witness',
                        'role'        => 'witness',
                        'value'       => $rawList,
                    ];
                }
            }
        } else {
            // Heirat, Allegata, Beerdigung, Konfirmation: witnesses (Zeugen / Trauzeugen / Testes)
            if (preg_match('/\b(?:' . $witMarker . '|' . $gpMarker . ')\b\s*(?:sind|waren|seynd|seyn)?\s*:?\s*(.+)$/iu', $flat, $wm)) {
                $rawList = self::cleanRoleList($wm[1]);
                if ($rawList !== '') {
                    $entities[] = [
                        'entity_type' => 'witness',
                        'role'        => 'witness',
                        'value'       => $rawList,
                    ];
                }
            }
        }

        return $entities;
    }

    /**
     * Trims a person name candidate and rejects pure role marker keywords
     * ("Paten", "Pathen", "Gefattern", "Gevattern", "Zeugen", "Testes", ...).
     */
    private static function cleanPersonName(string $raw): string
    {
        $clean = trim($raw, " ,.;:");
        if ($clean === '') {
            return '';
        }
        $lower = mb_strtolower($clean, 'UTF-8');
        $markers = [
            'pate', 'paten', 'pathe', 'pathen', 'taufpate', 'taufpaten', 'taufpathe', 'taufpathen',
            'gefatter', 'gefattern', 'gevatter', 'gevattern', 'compatres',
            'zeuge', 'zeugen', 'taufzeuge', 'taufzeugen', 'trauzeuge', 'trauzeugen', 'testes', 'testis',
            // Repeat/reference words (never person names — refer to previous date, month or place)
            'dito', 'dtto', 'ditto', 'eodem', 'eod', 'ejusdem', 'ej', 'hujus', 'huj', 'idem', 'ibidem', 'ibid',
        ];
        return in_array($lower, $markers, true) ? '' : $clean;
    }

    /**
     * Strips leading/trailing punctuation and lone marker tokens from a godparent/witness list.
     */
    private static function cleanRoleList(string $raw): string
    {
        $clean = trim($raw, " .,;:");
        $clean = (string) preg_replace('/^(?:(?:Taufpat(?:h)?en?|Pat(?:h)?en?|Gefattern?|Gevattern?|Taufzeugen?|Trauzeugen?|Zeugen?|Testes|Compatres|sind|waren|seynd|seyn)\b[\s,:;]*)+/iu', '', $clean);
        return trim($clean, " .,;:");
    }
}
