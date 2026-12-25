<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Tree;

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
        if (preg_match('/\b(1[5-9]\d{2}|20\d{2})\b/', $yearHint . ' ' . ($fields['birth_date'] ?? '') . ' ' . ($fields['bapt_date'] ?? '') . ' ' . ($fields['death_date'] ?? '') . ' ' . ($fields['marr_date'] ?? ''), $ym)) {
            $targetYear = (int) $ym[1];
        }

        // Primary person candidate(s) depending on entry type
        $personQuery = match ($entryType) {
            'beerdigung'   => trim((string) ($fields['deceased'] ?? '')),
            'konfirmation' => trim((string) ($fields['confirmand'] ?? '')),
            'heirat'       => trim((string) ($fields['groom'] ?? '')),
            'allegata'     => trim((string) ($fields['groom'] ?? '')),
            default        => trim((string) ($fields['child'] ?? '')),
        };

        $persons = [];
        if ($personQuery !== '') {
            $terms = $this->nameTerms($personQuery);
            if ($terms !== []) {
                try {
                    $hits = $search->searchIndividualNames([$tree], $terms, 0, 12);
                    foreach ($hits as $indi) {
                        if (!$indi instanceof Individual) {
                            continue;
                        }
                        $lifespan = trim($indi->lifespan());
                        $yearMatch = false;
                        if ($targetYear > 0 && preg_match_all('/\b(1[5-9]\d{2}|20\d{2})\b/', $lifespan, $lm)) {
                            foreach ($lm[1] as $yr) {
                                if (abs(((int) $yr) - $targetYear) <= 3) {
                                    $yearMatch = true;
                                    break;
                                }
                            }
                        }
                        $persons[] = [
                            'xref'       => $indi->xref(),
                            'name'       => strip_tags($indi->fullName()),
                            'lifespan'   => $lifespan,
                            'year_match' => $yearMatch,
                        ];
                    }
                } catch (\Throwable) {
                    // Graceful fallback if search throws on malformed query
                }
            }
        }
        usort($persons, static fn(array $a, array $b): int => ($b['year_match'] <=> $a['year_match']));
        $persons = array_slice($persons, 0, 5);

        // Parent / spouse family candidate search
        $parentA = ($entryType === 'heirat' || $entryType === 'allegata')
            ? trim((string) ($fields['groom'] ?? ''))
            : trim((string) ($fields['father'] ?? ''));
        $parentB = ($entryType === 'heirat' || $entryType === 'allegata')
            ? trim((string) ($fields['bride'] ?? ''))
            : trim((string) ($fields['mother'] ?? ''));

        $families = [];
        $famTerms = array_values(array_unique(array_merge($this->nameTerms($parentA), $this->nameTerms($parentB))));
        if ($famTerms !== []) {
            try {
                // Limit terms so surname/given matches stay fast & relevant
                $hits = $search->searchFamilyNames([$tree], array_slice($famTerms, 0, 4), 0, 12);
                foreach ($hits as $fam) {
                    if (!$fam instanceof Family) {
                        continue;
                    }
                    $husb = $fam->husband();
                    $wife = $fam->wife();
                    $families[] = [
                        'xref'     => $fam->xref(),
                        'husband'  => $husb ? strip_tags($husb->fullName()) : '-',
                        'wife'     => $wife ? strip_tags($wife->fullName()) : '-',
                        'children' => $fam->children()->count(),
                    ];
                }
            } catch (\Throwable) {
                // Graceful fallback
            }
        }
        $families = array_slice($families, 0, 5);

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
        foreach ($parts as $p) {
            if (mb_strlen($p, 'UTF-8') >= 2) {
                $terms[] = $p;
            }
        }
        return array_slice(array_values(array_unique($terms)), 0, 3);
    }
}
