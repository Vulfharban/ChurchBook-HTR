<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Tree;
use Genea\ChurchBookHtr\Helpers\PhoneticHelper;

/**
 * Checks a Webtrees tree BEFORE creating a new person/family from an HTR entry:
 * 1. Searches for existing identical/similar individuals (name + optional year ±3).
 * 2. Searches for existing parent families (father + mother) so children can be
 *    linked via FAMC/CHIL instead of creating duplicates.
 * Returns ranked matches plus a clear recommendation.
 */
final class DuplicateChecker
{
    /**
     * @param array<string, string> $fields
     * @return array{
     *   persons:array<int, array<string, mixed>>,
     *   families:array<int, array<string, mixed>>,
     *   recommendation:string,
     *   summary:string
     * }
     */
    public function check(Tree $tree, array $fields, string $entryType = 'taufe', string $yearHint = ''): array
    {
        /** @var SearchService $search */
        $search = Registry::container()->get(SearchService::class);

        $targetYear = 0;
        $dateBlob = implode(' ', [
            $yearHint,
            (string) ($fields['birth_date'] ?? ''),
            (string) ($fields['bapt_date'] ?? ''),
            (string) ($fields['death_date'] ?? ''),
            (string) ($fields['bur_date'] ?? ''),
            (string) ($fields['marr_date'] ?? ''),
            (string) ($fields['conf_date'] ?? ''),
        ]);
        if (preg_match('/\b(1[5-9]\d{2}|20\d{2})\b/', $dateBlob, $ym)) {
            $targetYear = (int) $ym[1];
        }

        // Primary person candidate(s) depending on entry type
        $personQuery = match ($entryType) {
            'beerdigung'   => trim((string) ($fields['deceased'] ?? '')),
            'konfirmation' => trim((string) ($fields['confirmand'] ?? '')),
            'heirat', 'allegata' => trim((string) ($fields['groom'] ?? '')) !== ''
                ? trim((string) ($fields['groom'] ?? ''))
                : trim((string) ($fields['bride'] ?? '')),
            default        => trim((string) ($fields['child'] ?? '')),
        };

        $persons = [];
        $seenPersonXrefs = [];
        if ($personQuery !== '') {
            $terms = $this->nameTerms($personQuery);
            $queryPhonetics = array_values(array_filter(array_map([PhoneticHelper::class, 'cologneEncode'], $terms)));
            $personQueries = [];
            if ($terms !== []) {
                $personQueries[] = $terms;
                // Fallback: search by last name only (catches spelling drift in first name like Johann/Johan)
                if (count($terms) >= 2) {
                    $personQueries[] = [$terms[count($terms) - 1]];
                }
            }
            foreach ($personQueries as $qTerms) {
                if (count($persons) >= 12) {
                    break;
                }
                try {
                    $hits = $search->searchIndividualNames([$tree], $qTerms, 0, 12);
                    foreach ($hits as $indi) {
                        if (!$indi instanceof Individual || isset($seenPersonXrefs[$indi->xref()])) {
                            continue;
                        }
                        $seenPersonXrefs[$indi->xref()] = true;
                        $fullName = strip_tags($indi->fullName());
                        $lifespan = trim($indi->lifespan());
                        $yearMatch = false;
                        if ($targetYear > 0) {
                            if ($entryType === 'konfirmation') {
                                // Confirmation typically takes place ~13-16 years after birth
                                $bYear = (int) $indi->getBirthYear();
                                if ($bYear > 0) {
                                    $ageAtConf = $targetYear - $bYear;
                                    $yearMatch = $ageAtConf >= 11 && $ageAtConf <= 18;
                                }
                            } else {
                                $eventYear = match ($entryType) {
                                    'beerdigung' => (int) $indi->getDeathYear(),
                                    'taufe'      => (int) $indi->getBirthYear(),
                                    default      => 0,
                                };
                                if ($eventYear > 0) {
                                    $yearMatch = abs($eventYear - $targetYear) <= 3;
                                } elseif (preg_match_all('/\b(1[5-9]\d{2}|20\d{2})\b/', $lifespan, $lm)) {
                                    foreach ($lm[1] as $yr) {
                                        if (abs(((int) $yr) - $targetYear) <= 3) {
                                            $yearMatch = true;
                                            break;
                                        }
                                    }
                                }
                            }
                        }

                        // Kölner Phonetik match (catches Schmidt/Schmitt, Meyer/Meier/Maier)
                        $candPhonetics = array_values(array_filter(array_map(
                            [PhoneticHelper::class, 'cologneEncode'],
                            $this->nameTerms($fullName)
                        )));
                        $phoneticHits = count(array_intersect($queryPhonetics, $candPhonetics));
                        $score = ($yearMatch ? 50 : 0) + ($phoneticHits * 20);
                        $reason = $yearMatch
                            ? 'Jahr passt'
                            : ($phoneticHits > 0 ? 'Phonetisch ähnlich' : 'Namens-Treffer');

                        $persons[] = [
                            'xref'         => $indi->xref(),
                            'name'         => $fullName,
                            'lifespan'     => $lifespan,
                            'year_match'   => $yearMatch,
                            'phonetic'     => $phoneticHits > 0,
                            'score'        => $score,
                            'match_reason' => $reason,
                        ];
                    }
                } catch (\Throwable $e) {
                    error_log('[ChurchBookHTR] DuplicateChecker person search failed: ' . $e->getMessage());
                }
            }
        }
        usort($persons, static fn(array $a, array $b): int => ($b['score'] <=> $a['score']));
        $persons = array_slice($persons, 0, 5);

        // Parent / spouse family candidate search
        $parentA = ($entryType === 'heirat' || $entryType === 'allegata')
            ? trim((string) ($fields['groom'] ?? ''))
            : trim((string) ($fields['father'] ?? ''));
        $parentB = ($entryType === 'heirat' || $entryType === 'allegata')
            ? trim((string) ($fields['bride'] ?? ''))
            : trim((string) ($fields['mother'] ?? ''));

        $families = [];
        $termsA = $this->nameTerms($parentA);
        $termsB = $this->nameTerms($parentB);
        $famQueries = [];
        if ($termsA !== [] && $termsB !== []) {
            $famQueries[] = array_slice(array_values(array_unique(array_merge($termsA, $termsB))), 0, 4);
        }
        if ($termsA !== []) {
            $famQueries[] = array_slice($termsA, 0, 2);
        }
        if ($termsB !== []) {
            $famQueries[] = array_slice($termsB, 0, 2);
        }
        $seenFamXrefs = [];
        foreach ($famQueries as $qTerms) {
            if (count($families) >= 5) {
                break;
            }
            try {
                $hits = $search->searchFamilyNames([$tree], $qTerms, 0, 10);
                foreach ($hits as $fam) {
                    if (!$fam instanceof Family || isset($seenFamXrefs[$fam->xref()])) {
                        continue;
                    }
                    $seenFamXrefs[$fam->xref()] = true;
                    $husb = $fam->husband();
                    $wife = $fam->wife();
                    $families[] = [
                        'xref'     => $fam->xref(),
                        'husband'  => $husb ? strip_tags($husb->fullName()) : '-',
                        'wife'     => $wife ? strip_tags($wife->fullName()) : '-',
                        'children' => $fam->children()->count(),
                    ];
                    if (count($families) >= 5) {
                        break;
                    }
                }
            } catch (\Throwable $e) {
                error_log('[ChurchBookHTR] DuplicateChecker family search failed: ' . $e->getMessage());
            }
        }

        if ($persons !== [] && $persons[0]['year_match']) {
            $recommendation = 'review_person';
            $summary = 'Mögliche Dublette gefunden: @' . $persons[0]['xref'] . '@ ' . $persons[0]['name'] . ' (' . $persons[0]['lifespan'] . '). Bitte vor Neuanlage prüfen!';
        } elseif ($families !== []) {
            $recommendation = 'link_family';
            $summary = 'Passende Familie/Eltern gefunden: @' . $families[0]['xref'] . '@ (' . $families[0]['husband'] . ' & ' . $families[0]['wife'] . '). Vorschlag: als Kind/Eintrag verknüpfen.';
        } elseif ($persons !== []) {
            $recommendation = 'review_person';
            $summary = 'Ähnliche Person(en) gefunden — bitte prüfen, ob identisch, sonst neu anlegen.';
        } else {
            $recommendation = 'create_new';
            $summary = 'Keine bestehenden Personen oder Eltern-Familien gefunden. Vorschlag: Neue Person anlegen.';
        }

        return [
            'persons'        => $persons,
            'families'       => $families,
            'recommendation' => $recommendation,
            'summary'        => $summary,
        ];
    }

    /**
     * Splits a name (removing GEDCOM slashes & uncertainty markers) into clean search tokens.
     *
     * @return array<int, string>
     */
    private function nameTerms(string $raw): array
    {
        $clean = str_replace(['/', '[?]', '[??]', '...'], ' ', $raw);
        $clean = (string) preg_replace('/[^\p{L}\p{N}\s\-]/u', ' ', $clean);
        $parts = preg_split('/\s+/u', trim($clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $terms = [];
        $seen = [];
        foreach ($parts as $p) {
            if (mb_strlen($p, 'UTF-8') >= 2) {
                $lk = mb_strtolower($p, 'UTF-8');
                if (!isset($seen[$lk])) {
                    $seen[$lk] = true;
                    $terms[] = $p;
                }
            }
        }
        return array_slice($terms, 0, 3);
    }
}
