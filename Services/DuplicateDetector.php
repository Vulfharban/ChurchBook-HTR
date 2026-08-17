<?php

declare(strict_types=1);

namespace Wolfrum\WebtreesModules\htr\Services;

use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Individual;
use Illuminate\Support\Collection;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Duplicate Detection Service
 * Finds potential duplicate individuals in a Webtrees tree using fuzzy matching
 */
class DuplicateDetector
{
    /**
     * Search for potential duplicates of a person
     *
     * @param Tree $tree The tree to search in
     * @param array $personData Person data (name, birth_date, etc.)
     * @param int $maxResults Maximum number of results to return
     * @return Collection Collection of potential matches with similarity scores
     */
    public function findDuplicates(Tree $tree, array $personData, int $maxResults = 5): Collection
    {
        $candidates = $this->searchByName($tree, $personData['name'] ?? '');
        
        if ($candidates->isEmpty()) {
            return collect();
        }
        
        // Calculate similarity scores for each candidate
        $scoredCandidates = $candidates->map(function ($individual) use ($personData) {
            $score = $this->calculateSimilarityScore($individual, $personData);
            
            return [
                'individual' => $individual,
                'score' => $score,
                'name' => $individual->fullName(),
                'xref' => $individual->xref(),
                'birth_date' => $individual->getBirthDate()->display(),
                'death_date' => $individual->getDeathDate()->display(),
                'url' => $individual->url(),
            ];
        });
        
        // Sort by similarity score (highest first)
        $scoredCandidates = $scoredCandidates->sortByDesc('score');
        
        // Filter out low-similarity matches (< 60%)
        $scoredCandidates = $scoredCandidates->filter(function ($candidate) {
            return $candidate['score'] >= 60;
        });
        
        return $scoredCandidates->take($maxResults);
    }
    
    /**
     * Search for individuals by name
     *
     * @param Tree $tree
     * @param string $name
     * @return Collection
     */
    protected function searchByName(Tree $tree, string $name): Collection
    {
        if (empty($name)) {
            return collect();
        }
        
        // Normalize name for searching
        $normalizedName = $this->normalizeName($name);
        $searchTerms = explode(' ', $normalizedName);
        
        // Get all individuals in tree
        $individuals = DB::table('individuals')
            ->where('i_file', '=', $tree->id())
            ->get();
        
        $matches = collect();
        
        foreach ($individuals as $record) {
            $individual = Individual::getInstance($record->i_id, $tree);
            
            if ($individual === null) {
                continue;
            }
            
            $fullName = $individual->fullName();
            $normalizedFullName = $this->normalizeName($fullName);
            
            // Check if any search term matches
            foreach ($searchTerms as $term) {
                if (empty($term)) {
                    continue;
                }
                
                if (stripos($normalizedFullName, $term) !== false) {
                    $matches->push($individual);
                    break;
                }
            }
        }
        
        return $matches->take(50); // Limit to 50 candidates for performance
    }
    
    /**
     * Calculate similarity score between an individual and person data
     *
     * @param Individual $individual
     * @param array $personData
     * @return int Similarity score (0-100)
     */
    protected function calculateSimilarityScore(Individual $individual, array $personData): int
    {
        $scores = [];
        
        // 1. Name similarity (40% weight)
        $individualName = $individual->getAllNames()[0]['full'] ?? '';
        $searchName = $personData['name'] ?? '';
        
        if (!empty($individualName) && !empty($searchName)) {
            $nameScore = $this->compareNames($individualName, $searchName);
            $scores[] = ['value' => $nameScore, 'weight' => 0.4];
        }
        
        // 2. Birth date similarity (30% weight)
        if (!empty($personData['birth_date'])) {
            $birthScore = $this->compareDates(
                $individual->getBirthDate()->display(),
                $personData['birth_date']
            );
            $scores[] = ['value' => $birthScore, 'weight' => 0.3];
        }
        
        // 3. Death date similarity (15% weight)
        if (!empty($personData['death_date'])) {
            $deathScore = $this->compareDates(
                $individual->getDeathDate()->display(),
                $personData['death_date']
            );
            $scores[] = ['value' => $deathScore, 'weight' => 0.15];
        }
        
        // 4. Place similarity (15% weight)
        if (!empty($personData['birth_place'])) {
            $birthPlace = $individual->getBirthPlace()->gedcomName();
            $placeScore = $this->comparePlaces($birthPlace, $personData['birth_place']);
            $scores[] = ['value' => $placeScore, 'weight' => 0.15];
        }
        
        // Calculate weighted average
        if (empty($scores)) {
            return 0;
        }
        
        $totalWeight = array_sum(array_column($scores, 'weight'));
        $weightedSum = 0;
        
        foreach ($scores as $score) {
            $weightedSum += $score['value'] * $score['weight'];
        }
        
        return (int) round($weightedSum / $totalWeight);
    }
    
    /**
     * Compare two names and return similarity percentage
     *
     * @param string $name1
     * @param string $name2
     * @return int Similarity (0-100)
     */
    protected function compareNames(string $name1, string $name2): int
    {
        $norm1 = $this->normalizeName($name1);
        $norm2 = $this->normalizeName($name2);
        
        if ($norm1 === $norm2) {
            return 100;
        }
        
        // Levenshtein distance
        $distance = levenshtein($norm1, $norm2);
        $maxLength = max(strlen($norm1), strlen($norm2));
        
        if ($maxLength === 0) {
            return 0;
        }
        
        $similarity = (1 - ($distance / $maxLength)) * 100;
        
        // Bonus for Soundex match (phonetic similarity)
        if (soundex($norm1) === soundex($norm2)) {
            $similarity = min(100, $similarity + 15);
        }
        
        return (int) round($similarity);
    }
    
    /**
     * Compare two dates with tolerance
     *
     * @param string $date1
     * @param string $date2
     * @return int Similarity (0-100)
     */
    protected function compareDates(string $date1, string $date2): int
    {
        if (empty($date1) || empty($date2)) {
            return 0;
        }
        
        // Extract year from dates
        preg_match('/\b(1[0-9]{3}|20[0-9]{2})\b/', $date1, $matches1);
        preg_match('/\b(1[0-9]{3}|20[0-9]{2})\b/', $date2, $matches2);
        
        if (empty($matches1) || empty($matches2)) {
            // Fallback to string comparison
            return $date1 === $date2 ? 100 : 0;
        }
        
        $year1 = (int) $matches1[0];
        $year2 = (int) $matches2[0];
        
        $diff = abs($year1 - $year2);
        
        if ($diff === 0) {
            return 100; // Exact match
        } elseif ($diff === 1) {
            return 85; // ±1 year tolerance
        } elseif ($diff === 2) {
            return 70; // ±2 years
        } elseif ($diff <= 5) {
            return 50; // ±5 years (possible)
        } else {
            return 0; // Too far apart
        }
    }
    
    /**
     * Compare two place names
     *
     * @param string $place1
     * @param string $place2
     * @return int Similarity (0-100)
     */
    protected function comparePlaces(string $place1, string $place2): int
    {
        if (empty($place1) || empty($place2)) {
            return 0;
        }
        
        $norm1 = strtolower(trim($place1));
        $norm2 = strtolower(trim($place2));
        
        if ($norm1 === $norm2) {
            return 100;
        }
        
        // Check if one contains the other
        if (stripos($norm1, $norm2) !== false || stripos($norm2, $norm1) !== false) {
            return 80;
        }
        
        // Fuzzy match
        $distance = levenshtein($norm1, $norm2);
        $maxLength = max(strlen($norm1), strlen($norm2));
        
        if ($maxLength === 0) {
            return 0;
        }
        
        return (int) round((1 - ($distance / $maxLength)) * 100);
    }
    
    /**
     * Normalize a name for comparison
     *
     * @param string $name
     * @return string
     */
    protected function normalizeName(string $name): string
    {
        // Remove slashes (GEDCOM surname notation)
        $name = str_replace(['/', '@'], '', $name);
        
        // German umlauts to base letters
        $replacements = [
            'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue',
            'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue',
            'ß' => 'ss',
        ];
        $name = str_replace(array_keys($replacements), array_values($replacements), $name);
        
        // Remove extra whitespace and convert to lowercase
        $name = preg_replace('/\s+/', ' ', $name);
        $name = strtolower(trim($name));
        
        return $name;
    }
}
