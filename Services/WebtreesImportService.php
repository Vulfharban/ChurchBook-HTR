<?php

declare(strict_types=1);

namespace Wolfrum\WebtreesModules\htr\Services;

use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Services\GedcomImportService;
use Fisharebest\Webtrees\Gedcom;

/**
 * Webtrees Import Service
 * Directly imports HTR-recognized entries into Webtrees database
 */
class WebtreesImportService
{
    /**
     * Import a single entry directly into a Webtrees tree
     *
     * @param Tree $tree The target tree
     * @param array $entryData Parsed entry data from HTR
     * @param string $sourceImage Source image filename
     * @return array Result with success status and created individual XREF
     */
    public function importSingleEntry(Tree $tree, array $entryData, string $sourceImage): array
    {
        try {
            // Generate GEDCOM for this single entry
            require_once __DIR__ . '/GedcomGenerator.php';
            $generator = new GedcomGenerator();
            
            // Create a temporary single-entry array
            $singleEntry = [$entryData];
            $gedcomContent = $generator->generateFromEntries($singleEntry, $sourceImage);
            
            // Parse GEDCOM to extract the individual record
            $gedcomLines = explode("\n", $gedcomContent);
            $individualGedcom = $this->extractIndividualRecord($gedcomLines);
            
            if (empty($individualGedcom)) {
                return [
                    'success' => false,
                    'error' => 'Konnte keinen gültigen GEDCOM-Record generieren'
                ];
            }
            
            // Use Webtrees' native createRecord() method
            // This directly inserts the GEDCOM into the database
            $record = $tree->createRecord($individualGedcom);
            
            if (!$record) {
                return [
                    'success' => false,
                    'error' => 'Fehler beim Anlegen des Datensatzes'
                ];
            }
            
            return [
                'success' => true,
                'xref' => $record->xref(),
                'message' => 'Person erfolgreich angelegt: ' . $record->fullName()
            ];
            
        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => 'Fehler beim Import: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Extract the INDI record from GEDCOM lines
     */
    private function extractIndividualRecord(array $gedcomLines): string
    {
        $recording = false;
        $individualLines = [];
        
        foreach ($gedcomLines as $line) {
            // Start recording at INDI line
            if (preg_match('/^0\s+@I\d+@\s+INDI/', $line)) {
                $recording = true;
                $individualLines[] = $line;
                continue;
            }
            
            // Stop at next level 0 record
            if ($recording && preg_match('/^0\s+/', $line) && !preg_match('/^0\s+@I\d+@\s+INDI/', $line)) {
                break;
            }
            
            if ($recording) {
                $individualLines[] = $line;
            }
        }
        
        return implode("\n", $individualLines);
    }
    
    /**
     * Get preview data for an entry before import
     *
     * @param array $entryData Entry with text and metadata
     * @return array Parsed preview data
     */
    public function getEntryPreview(array $entryData): array
    {
        require_once __DIR__ . '/GedcomGenerator.php';
        $generator = new GedcomGenerator();
        
        // Use the parseEntryText method via reflection (it's private, but we need it)
        $reflection = new \ReflectionClass($generator);
        $method = $reflection->getMethod('parseEntryText');
        $method->setAccessible(true);
        
        $parsedData = $method->invoke($generator, $entryData['text'] ?? '');
        
        return [
            'original_text' => $entryData['text'] ?? '',
            'confidence' => round(($entryData['confidence'] ?? 0) * 100),
            'parsed' => $parsedData,
            'entry_id' => $entryData['orig_entry_id'] ?? null
        ];
    }
}
