<?php

declare(strict_types=1);

namespace Wolfrum\WebtreesModules\htr\Services;

/**
 * GEDCOM Generator Service
 * Converts HTR results to GEDCOM format for import into Webtrees
 */
class GedcomGenerator
{
    /**
     * Generate GEDCOM file from HTR result entries
     *
     * @param array $entries Array of HTR entries with text and metadata
     * @param string $sourceImage Source image filename
     * @return string GEDCOM content
     */
    public function generateFromEntries(array $entries, string $sourceImage): string
    {
        $gedcom = "0 HEAD\n";
        $gedcom .= "1 SOUR ChurchBook HTR Plugin\n";
        $gedcom .= "2 VERS 0.3.0\n";
        $gedcom .= "2 NAME Webtrees ChurchBook HTR\n";
        $gedcom .= "1 DEST Webtrees\n";
        $gedcom .= "1 DATE " . date('d M Y') . "\n";
        $gedcom .= "2 TIME " . date('H:i:s') . "\n";
        $gedcom .= "1 GEDC\n";
        $gedcom .= "2 VERS 5.5.1\n";
        $gedcom .= "2 FORM LINEAGE-LINKED\n";
        $gedcom .= "1 CHAR UTF-8\n";
        $gedcom .= "1 FILE " . basename($sourceImage) . "\n\n";
        
        // Generate individuals
        foreach ($entries as $index => $entry) {
            $individualId = '@I' . str_pad((string)($index + 1), 4, '0', STR_PAD_LEFT) . '@';
            
            // Parse entry text to extract name components
            $parsedData = $this->parseEntryText($entry['text'] ?? '');
            
            $gedcom .= "0 {$individualId} INDI\n";
            
            // Name
            if (!empty($parsedData['name'])) {
                $gedcom .= "1 NAME {$parsedData['name']}\n";
                if (!empty($parsedData['given'])) {
                    $gedcom .= "2 GIVN {$parsedData['given']}\n";
                }
                if (!empty($parsedData['surname'])) {
                    $gedcom .= "2 SURN {$parsedData['surname']}\n";
                }
            } else {
                // Fallback name from entry number
                $gedcom .= "1 NAME Eintrag #" . ($entry['orig_entry_id'] ?? ($index + 1)) . "\n";
            }
            
            // Birth event (if detected)
            if (!empty($parsedData['birth'])) {
                $gedcom .= "1 BIRT\n";
                if (!empty($parsedData['birth']['date'])) {
                    $gedcom .= "2 DATE {$parsedData['birth']['date']}\n";
                }
                if (!empty($parsedData['birth']['place'])) {
                    $gedcom .= "2 PLAC {$parsedData['birth']['place']}\n";
                }
                // Add source reference
                $gedcom .= "2 SOUR @S1@\n";
                $gedcom .= "3 PAGE " . $this->formatSourcePage($entry, $sourceImage) . "\n";
                $gedcom .= "3 DATA\n";
                $gedcom .= "4 TEXT " . addcslashes($entry['text'], "\n\r") . "\n";
            }
            
            // Baptism event (if detected)
            if (!empty($parsedData['baptism'])) {
                $gedcom .= "1 BAPM\n";
                if (!empty($parsedData['baptism']['date'])) {
                    $gedcom .= "2 DATE {$parsedData['baptism']['date']}\n";
                }
                if (!empty($parsedData['baptism']['place'])) {
                    $gedcom .= "2 PLAC {$parsedData['baptism']['place']}\n";
                }
                $gedcom .= "2 SOUR @S1@\n";
                $gedcom .= "3 PAGE " . $this->formatSourcePage($entry, $sourceImage) . "\n";
            }
            
            // Death/Burial event (if detected)
            if (!empty($parsedData['death'])) {
                $gedcom .= "1 DEAT\n";
                if (!empty($parsedData['death']['date'])) {
                    $gedcom .= "2 DATE {$parsedData['death']['date']}\n";
                }
                if (!empty($parsedData['death']['place'])) {
                    $gedcom .= "2 PLAC {$parsedData['death']['place']}\n";
                }
                $gedcom .= "2 SOUR @S1@\n";
                $gedcom .= "3 PAGE " . $this->formatSourcePage($entry, $sourceImage) . "\n";
            }
            
            // Add note with full HTR text
            $gedcom .= "1 NOTE HTR automatisch erkannt (Confidence: " . 
                       round(($entry['confidence'] ?? 0) * 100) . "%)\n";
            $gedcom .= "2 CONT " . addcslashes($entry['text'], "\n\r") . "\n";
            
            // Add source citation
            $gedcom .= "1 SOUR @S1@\n";
            
            $gedcom .= "\n";
        }
        
        // Add source record
        $gedcom .= "0 @S1@ SOUR\n";
        $gedcom .= "1 TITL Kirchenbuch - " . basename($sourceImage) . "\n";
        $gedcom .= "1 ABBR KB HTR\n";
        $gedcom .= "1 NOTE Automatisch erkannt mit ChurchBook HTR Plugin\n";
        $gedcom .= "1 OBJE\n";
        $gedcom .= "2 FILE " . $sourceImage . "\n";
        $gedcom .= "2 FORM jpeg\n";
        $gedcom .= "\n";
        
        // Trailer
        $gedcom .= "0 TRLR\n";
        
        return $gedcom;
    }

    /**
     * Expands historical German/Latin abbreviations according to TRANSKRIPTIONS_RICHTLINIEN.md
     */
    public function expandAbbreviations(string $text): string
    {
        $replacements = [
            '/\b7br\.?\b/i' => 'September',
            '/\b8br\.?\b/i' => 'Oktober',
            '/\b9br\.?\b/i' => 'November',
            '/\b(10br|xbr)\.?\b/i' => 'Dezember',
            '/\b7ber\b/i' => 'September',
            '/\b8ber\b/i' => 'Oktober',
            '/\b9ber\b/i' => 'November',
            '/\b(10ber|xber)\b/i' => 'Dezember',
            '/\bd\.\s+/i' => 'den ',
            '/\beod\.?\b/i' => 'am selben Tag',
        ];

        return preg_replace(array_keys($replacements), array_values($replacements), $text);
    }
    
    /**
     * Parse entry text to extract name, dates, places
     * Simple heuristic-based parser for German church book entries
     *
     * @param string $text Entry text
     * @return array Parsed data
     */
    private function parseEntryText(string $text): array
    {
        $text = $this->expandAbbreviations($text);

        $result = [
            'name' => '',
            'given' => '',
            'surname' => '',
            'birth' => null,
            'baptism' => null,
            'death' => null,
            'burial' => null,
            'marriage' => null,
            'godparents' => [],
            'parents' => [],
            'spouse' => null,
        ];
        
        // Extract date patterns (German format) - improved pattern
        $datePattern = '/(\d{1,2})\.?\s*(Januar?|Februar?|März|Maerz|April|Mai|Juni|Juli|August|September?|Oktober?|November?|Dezember?|Jan|Feb|M[aä]r|Apr|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s*(\d{4}|\d{2})/i';
        
        // Extract ALL dates in text
        $allDates = [];
        if (preg_match_all($datePattern, $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $day = str_pad($match[1], 2, '0', STR_PAD_LEFT);
                $month = $this->monthNameToNumber($match[2]);
                $year = strlen($match[3]) == 2 ? '16' . $match[3] : $match[3];
                $allDates[] = "$day $month $year";
            }
        }
        
        $primaryDate = $allDates[0] ?? null;
        
        // Determine event type from keywords (IMPROVED)
        if ($primaryDate) {
            // Marriage / Trauung
            if (preg_match('/\b(getraut|copuliert|copulirt|verheiratet|matrimonio|heirat)\b/i', $text)) {
                $result['marriage'] = ['date' => $primaryDate];
                // Extract spouse name (after "mit" or "cum")
                if (preg_match('/\b(mit|cum)\s+([A-ZÄÖÜ][a-zäöüß]+(?:\s+[A-ZÄÖÜ][a-zäöüß]+)?)/u', $text, $spouseMatch)) {
                    $result['spouse'] = trim($spouseMatch[2]);
                }
            }
            // Birth
            elseif (preg_match('/\b(geboren|geb\.|natus|nata)\b/i', $text)) {
                $result['birth'] = ['date' => $primaryDate];
            }
            // Baptism
            elseif (preg_match('/\b(getauft|getauft\.|baptizat|baptizata|getrauft)\b/i', $text)) {
                $result['baptism'] = ['date' => $primaryDate];
            }
            // Death
            elseif (preg_match('/\b(gestorben|gest\.|†|✝|obiit|obita|mortuus|defunctus)\b/i', $text)) {
                $result['death'] = ['date' => $primaryDate];
            }
            // Burial
            elseif (preg_match('/\b(beerdigt|begraben|sepult|sepultus)\b/i', $text)) {
                $result['burial'] = ['date' => $primaryDate];
                // If burial is mentioned, also add death without date
                if (!$result['death']) {
                    $result['death'] = [];
                }
            }
            else {
                // Default to birth if unclear
                $result['birth'] = ['date' => $primaryDate];
            }
        }
        
        // Extract place names (IMPROVED - multiple patterns)
        $placePatterns = [
            '/\b(zu|in|von|aus|de)\s+([A-ZÄÖÜ][a-zäöüß]+(?:\s+[A-ZÄÖÜ][a-zäöüß]+)?)/u',
            '/\(([A-ZÄÖÜ][a-zäöüß]+)\)/u', // Places in parentheses
        ];
        
        foreach ($placePatterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                $place = isset($matches[2]) ? $matches[2] : $matches[1];
                $place = trim($place);
                
                // Assign to appropriate event
                if (!empty($result['birth']) && empty($result['birth']['place'])) {
                    $result['birth']['place'] = $place;
                } elseif (!empty($result['baptism']) && empty($result['baptism']['place'])) {
                    $result['baptism']['place'] = $place;
                } elseif (!empty($result['death']) && empty($result['death']['place'])) {
                    $result['death']['place'] = $place;
                } elseif (!empty($result['marriage']) && empty($result['marriage']['place'])) {
                    $result['marriage']['place'] = $place;
                }
                break;
            }
        }
        
        // Extract godparents / witnesses (Paten)
        if (preg_match('/\b(Paten?|Gevatter|Testor|Testes|Zeuge)\b:?\s*([A-ZÄÖÜ][\w\s,]+)/ui', $text, $godMatch)) {
            $godparentsText = $godMatch[2];
            // Split by comma or "und"
            $godparentsList = preg_split('/\s*(?:,|und|\u0026)\s*/u', $godparentsText);
            foreach ($godparentsList as $gp) {
                $gp = trim($gp, '., ');
                if (preg_match('/^[A-ZÄÖÜ][\w\s]+$/u', $gp)) {
                    $result['godparents'][] = $gp;
                }
            }
        }
        
        // Extract parents (Vater/Mutter, Pater/Mater)
        $parentPatterns = [
            '/\b(Vater|Pater|des)\s+([A-ZÄÖÜ][a-zäöüß]+(?:\s+[A-ZÄÖÜ][a-zäöüß]+)?)/u',
            '/\b(Mutter|Mater|der)\s+([A-ZÄÖÜ][a-zäöüß]+(?:\s+[A-ZÄÖÜ][a-zäöüß]+)?)/u',
            '/\b(Eltern|Parentum)\s*:?\s*([A-ZÄÖÜ][\w\s]+)/u',
        ];
        
        foreach ($parentPatterns as $pattern) {
            if (preg_match($pattern, $text, $parentMatch)) {
                $parentName = trim($parentMatch[2] ?? $parentMatch[1]);
                if (strlen($parentName) > 2 && !in_array($parentName, ['Eintrag', 'Januar', 'Februar'])) {
                    $result['parents'][] = $parentName;
                }
            }
        }
        
        // Extract names (IMPROVED - better heuristic)
        $words = preg_split('/\s+/', $text);
        $nameWords = [];
        $skip = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember',
                 'geboren', 'getauft', 'gestorben', 'getraut', 'Eintrag', 'Nr', 'Seite', 'Paten', 'Vater', 'Mutter', 'Sohn', 'Tochter',
                 'Jahr', 'Monat', 'Tag', 'wurde', 'waren', 'ist', 'sind', 'den', 'der', 'die', 'das'];
        
        // First pass: find candidates
        $candidates = [];
        foreach ($words as $i => $word) {
            $clean = trim($word, '.,;:()');
            // Must be capitalized and not in skip list
            if (preg_match('/^[A-ZÄÖÜ][a-zäöüß]+$/u', $clean) && !in_array($clean, $skip)) {
                // Extra check: avoid keywords
                if (!preg_match('/\b(geboren|getauft|gestorben|copuliert)\b/i', $clean)) {
                    $candidates[] = ['word' => $clean, 'pos' => $i];
                }
            }
        }
        
        // Heuristic: Names usually appear early or after specific keywords
        $nameKeywords = ['ist', 'wurde', 'den', 'der', 'die'];
        $likelyNames = [];
        
        foreach ($candidates as $cand) {
            $pos = $cand['pos'];
            // Check if preceded by name-indicating keyword
            if ($pos > 0 && in_array(strtolower($words[$pos-1] ?? ''), $nameKeywords)) {
                $likelyNames[] = $cand['word'];
            }
            // Or if it's in the first 5 words (likely subject)
            elseif ($pos < 5) {
                $likelyNames[] = $cand['word'];
            }
        }
        
        // If we found likely names, use them; otherwise use all candidates
        $nameWords = !empty($likelyNames) ? $likelyNames : array_column($candidates, 'word');
        
        // Limit to first 3 reasonable name words
        $nameWords = array_slice($nameWords, 0, 3);
        
        if (count($nameWords) >= 1) {
            // Assume: First name = given name, Last name = surname
            $result['given'] = $nameWords[0];
            if (count($nameWords) > 1) {
                $result['surname'] = end($nameWords);
                $result['name'] = $result['given'] . ' /' . $result['surname'] . '/';
            } else {
                $result['name'] = $result['given'];
            }
        }
        
        return $result;
    }
    
    /**
     * Convert month name to number
     */
    private function monthNameToNumber(string $month): string
    {
        $months = [
            'januar' => 'JAN', 'jan' => 'JAN',
            'februar' => 'FEB', 'feb' => 'FEB',
            'märz' => 'MAR', 'mar' => 'MAR', 'maerz' => 'MAR',
            'april' => 'APR', 'apr' => 'APR',
            'mai' => 'MAY',
            'juni' => 'JUN', 'jun' => 'JUN',
            'juli' => 'JUL', 'jul' => 'JUL',
            'august' => 'AUG', 'aug' => 'AUG',
            'september' => 'SEP', 'sep' => 'SEP', 'sept' => 'SEP',
            'oktober' => 'OCT', 'oct' => 'OCT', 'okt' => 'OCT',
            'november' => 'NOV', 'nov' => 'NOV',
            'dezember' => 'DEC', 'dec' => 'DEC', 'dez' => 'DEC',
        ];
        
        $lower = strtolower($month);
        return $months[$lower] ?? 'JAN';
    }
    
    /**
     * Format source page reference
     */
    private function formatSourcePage(array $entry, string $sourceImage): string
    {
        $page = "Bild: " . basename($sourceImage);
        if (isset($entry['orig_entry_id'])) {
            $page .= ", Eintrag Nr. " . $entry['orig_entry_id'];
        }
        if (isset($entry['bbox']) && is_array($entry['bbox'])) {
            $page .= " (Position: x=" . round($entry['bbox'][0]) . ", y=" . round($entry['bbox'][1]) . ")";
        }
        return $page;
    }
}
