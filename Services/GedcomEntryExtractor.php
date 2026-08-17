<?php

namespace Wolfrum\WebtreesModules\htr\Services;

/**
 * Extrahiert Entry-Metadaten aus GEDCOM-Dateien
 * für die Verwendung im Entry-Annotator
 */
class GedcomEntryExtractor
{
    /**
     * Extrahiert alle Einträge für ein bestimmtes Bild aus einer GEDCOM-Datei
     *
     * @param string $gedcomPath Pfad zur GEDCOM-Datei
     * @param string $imageFilename Dateiname des Bildes (z.B. "0069412-00022.jpg")
     * @return array Array von Entry-Metadaten
     */
    public function extractEntriesForImage(string $gedcomPath, string $imageFilename): array
    {
        if (!file_exists($gedcomPath)) {
            return [];
        }

        $gedcomContent = file_get_contents($gedcomPath);
        $entries = [];
        
        // Parse GEDCOM und finde alle INDIs mit diesem Bild
        $individuals = $this->parseIndividuals($gedcomContent);
        
        foreach ($individuals as $indi) {
            $metadata = $this->extractMetadataFromIndividual($indi, $imageFilename);
            if ($metadata !== null) {
                $entries[] = $metadata;
            }
        }
        
        // Sortiere nach Eintragsnummer
        usort($entries, function($a, $b) {
            return $a['entryNumber'] <=> $b['entryNumber'];
        });
        
        return $entries;
    }

    /**
     * Parst GEDCOM und gibt Array von Individuals zurück
     */
    private function parseIndividuals(string $gedcomContent): array
    {
        $lines = explode("\n", $gedcomContent);
        $individuals = [];
        $currentIndi = null;
        $currentLevel = 0;
        
        foreach ($lines as $line) {
            $line = rtrim($line, "\r\n");
            if (empty($line)) continue;
            
            // Parse GEDCOM line: "LEVEL TAG VALUE"
            if (!preg_match('/^(\d+)\s+(@\w+@\s+)?(\w+)(\s+(.*))?$/', $line, $matches)) {
                continue;
            }
            
            $level = (int)$matches[1];
            $tag = $matches[3];
            $value = $matches[5] ?? '';
            
            // Neuer Individual?
            if ($level === 0 && $tag === 'INDI') {
                if ($currentIndi !== null) {
                    $individuals[] = $currentIndi;
                }
                $currentIndi = [
                    'id' => $matches[2] ?? '',
                    'lines' => [$line],
                    'level' => $level
                ];
            } elseif ($currentIndi !== null) {
                $currentIndi['lines'][] = $line;
            }
        }
        
        // Letzten Individual hinzufügen
        if ($currentIndi !== null) {
            $individuals[] = $currentIndi;
        }
        
        return $individuals;
    }

    /**
     * Extrahiert Metadaten aus einem Individual für ein bestimmtes Bild
     */
    private function extractMetadataFromIndividual(array $individual, string $targetImage): ?array
    {
        $lines = $individual['lines'];
        $inMetadataBlock = false;
        $transcriptionLines = [];
        $metadata = null;
        
        foreach ($lines as $line) {
            // Block Headers
            if (strpos($line, '=== METADATEN ===') !== false) {
                $inMetadataBlock = true;
                continue;
            }
            if (strpos($line, '=== TRANSKRIPTION ===') !== false) {
                continue;
            }
            
            // Content Lines (CONT)
            if (preg_match('/^\d+\s+CONT\s+(.*)$/', $line, $matches)) {
                $content = $matches[1];
                
                if (!$inMetadataBlock) {
                    // Transkriptions-Zeile
                    $transcriptionLines[] = $content;
                } else {
                    // Metadaten-Parsing
                    
                    // Bild-Check
                    if (strpos($content, 'Bild:') !== false) {
                        // Robuster Check
                        if (strpos($content, $targetImage) !== false) {
                            $imagePath = trim(str_replace('Bild:', '', $content));
                            
                            $metadata = [
                                'imagePath' => $imagePath,
                                'pageNumber' => '',
                                'pageSide' => 'rechts',
                                'entryNumber' => 1,
                                'year' => '',
                                'quality' => 'mäßig lesbar'
                            ];
                        } else {
                            // Falsches Bild für diesen Eintrag
                            return null;
                        }
                    }
                    
                    // Weitere Metadaten Parsen (nur wenn wir im richtigen Bild sind)
                    if ($metadata) {
                        // Seite
                        if (preg_match('/^(links|rechts),\s+Seite:\s+(\d+)$/', $content, $pageMatch)) {
                            $metadata['pageSide'] = $pageMatch[1];
                            $metadata['pageNumber'] = $pageMatch[2];
                        }
                        // Eintrag Nr.
                        if (preg_match('/^Eintrag\s+Nr\.\s+(\d+)(?:,\s+(\d+))?/', $content, $entryMatch) || preg_match('/^Eintrag Nr\.\s+(\d+),\s+(\d+)$/', $content, $entryMatch)) {
                            $metadata['entryNumber'] = intval($entryMatch[1]);
                            if (isset($entryMatch[2])) $metadata['year'] = (int)$entryMatch[2];
                        }
                        // Qualität
                        if (strpos($content, 'Qualität:') !== false) {
                            $metadata['quality'] = trim(str_replace('Qualität:', '', $content));
                        }
                    }
                }
            }
        }
        
        if ($metadata) {
            $transcriptionText = implode("\n", $transcriptionLines);
            $metadata['transcription'] = $transcriptionText;
            
            // Detect event type from transcription keywords
            $eventType = 'BIRT';
            if (preg_match('/(getauft|taufe|bapm|natus|baptizatus)/i', $transcriptionText)) {
                $eventType = 'BAPM';
            } elseif (preg_match('/(geboren|geburt|birt|natus)/i', $transcriptionText)) {
                $eventType = 'BIRT';
            } elseif (preg_match('/(getraut|heirat|ehe|marr|copulatus|verheiratet)/i', $transcriptionText)) {
                $eventType = 'MARR';
            } elseif (preg_match('/(gestorben|tot|tod|deat|mortuus)/i', $transcriptionText)) {
                $eventType = 'DEAT';
            } elseif (preg_match('/(begraben|bestattet|buri|sepultus)/i', $transcriptionText)) {
                $eventType = 'BURI';
            }
            $metadata['eventType'] = $eventType;

            return $metadata;
        }
        
        return null;
    }

    /**
     * Extrahiert Transkription aus einem Individual
     * (kann später für Vergleich im Editor verwendet werden)
     */
    public function extractTranscription(array $individual): array
    {
        $lines = $individual['lines'];
        $inTextBlock = false;
        $transcriptionLines = [];
        
        foreach ($lines as $line) {
            if (strpos($line, '=== TRANSKRIPTION ===') !== false) {
                $inTextBlock = true;
                continue;
            }
            
            if (strpos($line, '=== METADATEN ===') !== false) {
                $inTextBlock = false;
                continue;
            }
            
            if ($inTextBlock) {
                if (preg_match('/^\d+\s+CONT\s+(.*)$/', $line, $matches)) {
                    $content = $matches[1];
                    
                    // Zeilen-Format: "Zeile 1: d. 23 Xbr..."
                    if (preg_match('/^Zeile (\d+):\s+(.*)$/', $content, $lineMatch)) {
                        $transcriptionLines[] = [
                            'lineNumber' => (int)$lineMatch[1],
                            'text' => $lineMatch[2]
                        ];
                    }
                }
            }
        }
        
        return $transcriptionLines;
    }

    /**
     * Lädt GEDCOM-Datei aus dem gedcom/ Verzeichnis
     */
    public function findGedcomForProject(string $projectName = 'ofbPlate'): ?string
    {
        $gedcomDir = __DIR__ . '/../gedcom/';
        $possibleFiles = [
            $gedcomDir . $projectName . '.ged',
            $gedcomDir . 'ofbPlate.ged', // Fallback
        ];
        
        foreach ($possibleFiles as $file) {
            if (file_exists($file)) {
                return $file;
            }
        }
        
        return null;
    }

    /**
     * Prüft ob für ein Bild bereits GEDCOM-Daten existieren
     */
    public function hasGedcomDataForImage(string $imageFilename): bool
    {
        $gedcomPath = $this->findGedcomForProject();
        if ($gedcomPath === null) {
            return false;
        }
        
        $entries = $this->extractEntriesForImage($gedcomPath, $imageFilename);
        return count($entries) > 0;
    }
}
