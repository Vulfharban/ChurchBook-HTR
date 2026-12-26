<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Tree;

/**
 * Pre-import biological & temporal plausibility checker adapted from
 * `webtrees-datencheck-plugin` (BiologicalValidator & TemporalValidator).
 *
 * Catches typical HTR / OCR mistakes (e.g. "2678" instead of "1678",
 * baptism before birth, burial before death, implausible parent age)
 * BEFORE writing records into Webtrees.
 */
final class PlausibilityChecker
{
    public const MIN_MOTHER_AGE = 14;
    public const MAX_MOTHER_AGE = 50;
    public const MIN_FATHER_AGE = 14;
    public const MAX_FATHER_AGE = 80;
    public const MAX_LIFESPAN   = 120;

    /**
     * @param array<string, string> $fields
     * @return array<int, array{code:string, severity:string, message:string}>
     */
    public function check(
        string $entryType,
        array $fields,
        string $yearHint = '',
        ?Family $linkedFamily = null,
        ?Individual $candidatePerson = null,
        ?Tree $tree = null
    ): array {
        $issues = [];
        $currentYear = (int) date('Y');

        $extractYear = static function (string $raw, string $fallback = ''): int {
            if ($raw === '') {
                return 0;
            }
            $norm = EntityExtractor::normalizeDate($raw, $fallback, '');
            if (preg_match('/\b(1[4-9]\d{2}|20\d{2}|2[1-9]\d{2})\b/', $norm['gedcom'] . ' ' . $raw, $m)) {
                return (int) $m[1];
            }
            return 0;
        };

        $birthYear = $extractYear((string) ($fields['birth_date'] ?? ''), $yearHint);
        $baptYear  = $extractYear((string) ($fields['bapt_date'] ?? ''), $birthYear > 0 ? (string) $birthYear : $yearHint);
        $deathYear = $extractYear((string) ($fields['death_date'] ?? ''), $yearHint);
        $burYear   = $extractYear((string) ($fields['bur_date'] ?? ''), $deathYear > 0 ? (string) $deathYear : $yearHint);
        $marrYear  = $extractYear((string) ($fields['marr_date'] ?? ''), $yearHint);
        $confYear  = $extractYear((string) ($fields['conf_date'] ?? ''), $yearHint);

        // 1) Future date check (catches OCR digit swaps like 2678 vs 1678)
        $dateMap = [
            'Geburtsdatum'       => $birthYear,
            'Taufdatum'          => $baptYear,
            'Sterbedatum'        => $deathYear,
            'Beerdigungsdatum'   => $burYear,
            'Heiratsdatum'       => $marrYear,
            'Konfirmationsdatum' => $confYear,
        ];
        foreach ($dateMap as $label => $yr) {
            if ($yr > $currentYear) {
                $issues[] = [
                    'code'     => 'FUTURE_DATE',
                    'severity' => 'error',
                    'message'  => "{$label} ({$yr}) liegt in der Zukunft — vermutlich ein OCR-/Zahlendreher.",
                ];
            }
        }

        // 2) Taufe: baptism before birth + parent age/death plausibility
        if ($entryType === 'taufe') {
            if ($birthYear > 0 && $baptYear > 0) {
                $bNorm = EntityExtractor::normalizeDate((string) ($fields['birth_date'] ?? ''), (string) $birthYear, '')['gedcom'];
                $tNorm = EntityExtractor::normalizeDate((string) ($fields['bapt_date'] ?? ''), (string) $baptYear, '')['gedcom'];
                $bTs = $this->parseSimpleGedcomTimestamp($bNorm);
                $tTs = $this->parseSimpleGedcomTimestamp($tNorm);
                if ($bTs !== null && $tTs !== null && $tTs < $bTs) {
                    $issues[] = [
                        'code'     => 'BAPTISM_BEFORE_BIRTH',
                        'severity' => 'error',
                        'message'  => "Taufdatum ({$tNorm}) liegt vor dem Geburtsdatum ({$bNorm}).",
                    ];
                } elseif ($baptYear < $birthYear) {
                    $issues[] = [
                        'code'     => 'BAPTISM_BEFORE_BIRTH',
                        'severity' => 'error',
                        'message'  => "Taufjahr ({$baptYear}) liegt vor dem Geburtsjahr ({$birthYear}).",
                    ];
                }
            }

            $refBirthYear = $birthYear > 0 ? $birthYear : $baptYear;
            if ($linkedFamily instanceof Family && $refBirthYear > 0) {
                $mother = $linkedFamily->wife();
                if ($mother instanceof Individual) {
                    $mBirth = (int) $mother->getBirthYear();
                    $mDeath = (int) $mother->getDeathYear();
                    if ($mBirth > 0) {
                        $age = $refBirthYear - $mBirth;
                        if ($age < self::MIN_MOTHER_AGE) {
                            $issues[] = [
                                'code'     => 'MOTHER_TOO_YOUNG',
                                'severity' => 'error',
                                'message'  => 'Mutter (' . strip_tags($mother->fullName()) . ") wäre bei Geburt/Taufe nur {$age} Jahre alt (geb. {$mBirth}).",
                            ];
                        } elseif ($age > self::MAX_MOTHER_AGE) {
                            $issues[] = [
                                'code'     => 'MOTHER_TOO_OLD',
                                'severity' => 'warning',
                                'message'  => 'Mutter (' . strip_tags($mother->fullName()) . ") wäre bei Geburt/Taufe {$age} Jahre alt (geb. {$mBirth}).",
                            ];
                        }
                    }
                    if ($mDeath > 0 && ($refBirthYear - $mDeath) > 1) {
                        $issues[] = [
                            'code'     => 'BIRTH_AFTER_MOTHER_DEATH',
                            'severity' => 'error',
                            'message'  => "Geburt/Taufe ({$refBirthYear}) liegt nach dem Tod der Mutter (" . strip_tags($mother->fullName()) . ", gest. {$mDeath}).",
                        ];
                    }
                }

                $father = $linkedFamily->husband();
                if ($father instanceof Individual) {
                    $fBirth = (int) $father->getBirthYear();
                    $fDeath = (int) $father->getDeathYear();
                    if ($fBirth > 0) {
                        $age = $refBirthYear - $fBirth;
                        if ($age < self::MIN_FATHER_AGE) {
                            $issues[] = [
                                'code'     => 'FATHER_TOO_YOUNG',
                                'severity' => 'error',
                                'message'  => 'Vater (' . strip_tags($father->fullName()) . ") wäre bei Geburt/Taufe nur {$age} Jahre alt (geb. {$fBirth}).",
                            ];
                        } elseif ($age > self::MAX_FATHER_AGE) {
                            $issues[] = [
                                'code'     => 'FATHER_TOO_OLD',
                                'severity' => 'warning',
                                'message'  => 'Vater (' . strip_tags($father->fullName()) . ") wäre bei Geburt/Taufe {$age} Jahre alt (geb. {$fBirth}).",
                            ];
                        }
                    }
                    if ($fDeath > 0 && ($refBirthYear - $fDeath) > 1) {
                        $issues[] = [
                            'code'     => 'BIRTH_AFTER_FATHER_DEATH',
                            'severity' => 'error',
                            'message'  => "Geburt/Taufe ({$refBirthYear}) liegt über 1 Jahr nach Tod des Vaters (" . strip_tags($father->fullName()) . ", gest. {$fDeath}).",
                        ];
                    }
                }
            }
        }

        // 3) Beerdigung: burial before death + lifespan against candidate person
        if ($entryType === 'beerdigung') {
            if ($deathYear > 0 && $burYear > 0) {
                $dNorm = EntityExtractor::normalizeDate((string) ($fields['death_date'] ?? ''), (string) $deathYear, '')['gedcom'];
                $bNorm = EntityExtractor::normalizeDate((string) ($fields['bur_date'] ?? ''), (string) $burYear, '')['gedcom'];
                $dTs = $this->parseSimpleGedcomTimestamp($dNorm);
                $bTs = $this->parseSimpleGedcomTimestamp($bNorm);
                if (($dTs !== null && $bTs !== null && $bTs < $dTs) || $burYear < $deathYear) {
                    $issues[] = [
                        'code'     => 'BURIAL_BEFORE_DEATH',
                        'severity' => 'error',
                        'message'  => "Beerdigungsdatum ({$bNorm}) liegt vor dem Sterbedatum ({$dNorm}).",
                    ];
                }
            }
            $refDeathYear = $deathYear > 0 ? $deathYear : $burYear;
            if ($candidatePerson instanceof Individual && $refDeathYear > 0) {
                $cBirth = (int) $candidatePerson->getBirthYear();
                if ($cBirth > 0) {
                    if ($refDeathYear < $cBirth) {
                        $issues[] = [
                            'code'     => 'BIRTH_AFTER_DEATH',
                            'severity' => 'error',
                            'message'  => "Sterbe-/Beerdigungsjahr ({$refDeathYear}) liegt vor Geburtsjahr ({$cBirth}) von " . strip_tags($candidatePerson->fullName()) . '.',
                        ];
                    } elseif (($refDeathYear - $cBirth) > self::MAX_LIFESPAN) {
                        $issues[] = [
                            'code'     => 'LIFESPAN_TOO_HIGH',
                            'severity' => 'warning',
                            'message'  => 'Ungewöhnlich hohes Alter (' . ($refDeathYear - $cBirth) . ' Jahre) für ' . strip_tags($candidatePerson->fullName()) . '.',
                        ];
                    }
                }
            }
        }

        // 4) Heirat: spouse age/lifespan check when linked family exists
        if ($entryType === 'heirat' && $linkedFamily instanceof Family && $marrYear > 0) {
            foreach (['Bräutigam' => $linkedFamily->husband(), 'Braut' => $linkedFamily->wife()] as $role => $sp) {
                if (!$sp instanceof Individual) {
                    continue;
                }
                $spBirth = (int) $sp->getBirthYear();
                $spDeath = (int) $sp->getDeathYear();
                if ($spBirth > 0 && ($marrYear - $spBirth) < 14) {
                    $issues[] = [
                        'code'     => 'MARRIAGE_TOO_YOUNG',
                        'severity' => 'error',
                        'message'  => "{$role} (" . strip_tags($sp->fullName()) . ") wäre bei Heirat ({$marrYear}) nur " . ($marrYear - $spBirth) . ' Jahre alt.',
                    ];
                }
                if ($spDeath > 0 && $marrYear > $spDeath) {
                    $issues[] = [
                        'code'     => 'MARRIAGE_AFTER_DEATH',
                        'severity' => 'error',
                        'message'  => "Heirat ({$marrYear}) liegt nach dem Tod von {$role} (" . strip_tags($sp->fullName()) . ", gest. {$spDeath}).",
                    ];
                }
            }
        }

        // 5) Konfirmation: plausible age relative to birth
        if ($entryType === 'konfirmation' && $candidatePerson instanceof Individual && $confYear > 0) {
            $cBirth = (int) $candidatePerson->getBirthYear();
            if ($cBirth > 0) {
                if ($confYear < $cBirth) {
                    $issues[] = [
                        'code'     => 'FACT_BEFORE_BIRTH',
                        'severity' => 'error',
                        'message'  => "Konfirmationsjahr ({$confYear}) liegt vor Geburtsjahr ({$cBirth}).",
                    ];
                } elseif (($confYear - $cBirth) < 10) {
                    $issues[] = [
                        'code'     => 'CONF_TOO_YOUNG',
                        'severity' => 'warning',
                        'message'  => 'Konfirmand (' . strip_tags($candidatePerson->fullName()) . ') wäre erst ' . ($confYear - $cBirth) . ' Jahre alt.',
                    ];
                }
            }
        }

        // 6) Basic name completeness check (matches Datencheck MISSING_GIVEN_NAME / MISSING_SURNAME)
        $primaryNameKey = match ($entryType) {
            'beerdigung'   => 'deceased',
            'konfirmation' => 'confirmand',
            'heirat', 'allegata' => 'groom',
            default        => 'child',
        };
        $primaryName = trim((string) ($fields[$primaryNameKey] ?? ''));
        if ($primaryName !== '' && !str_contains($primaryName, '/') && !str_contains($primaryName, ' ')) {
            $issues[] = [
                'code'     => 'MISSING_SURNAME',
                'severity' => 'warning',
                'message'  => "Name „{$primaryName}“ enthält nur einen Namensteil — Nachname bitte prüfen.",
            ];
        }

        return $issues;
    }

    private function parseSimpleGedcomTimestamp(string $gedcom): ?int
    {
        $val = trim($gedcom);
        if (preg_match('/^(?:@#DJULIAN@\s+)?(\d{1,2})\s+(JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)\s+(\d{4})$/i', $val, $m)) {
            $monthMap = [
                'JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6,
                'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12,
            ];
            $mon = $monthMap[strtoupper($m[2])] ?? 0;
            return $mon > 0 ? (int) sprintf('%04d%02d%02d', (int) $m[3], $mon, (int) $m[1]) : null;
        }
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $val, $m)) {
            return (int) sprintf('%04d%02d%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $val, $m)) {
            return (int) sprintf('%04d%02d%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
        }
        return null;
    }
}
