<?php

/**
 * Test-Script für GedcomEntryExtractor
 * 
 * Dieses Script testet den GEDCOM-Parser und zeigt die extrahierten
 * Entry-Metadaten für ein Beispiel-Bild an.
 * 
 * Aufruf: php test_gedcom_parser.php
 */

declare(strict_types=1);

// Lade den GedcomEntryExtractor
require_once __DIR__ . '/Services/GedcomEntryExtractor.php';

use Wolfrum\WebtreesModules\htr\Services\GedcomEntryExtractor;

echo "=================================================\n";
echo "  GEDCOM Entry Extractor - Test Script\n";
echo "=================================================\n\n";

$extractor = new GedcomEntryExtractor();

// 1. Finde GEDCOM-Datei
echo "1. Suche GEDCOM-Datei...\n";
$gedcomPath = $extractor->findGedcomForProject('ofbPlate');

if ($gedcomPath === null) {
    echo "   ❌ FEHLER: Keine GEDCOM-Datei gefunden!\n";
    echo "   Bitte stelle sicher, dass gedcom/ofbPlate.ged existiert.\n";
    exit(1);
}

echo "   ✓ GEDCOM gefunden: " . $gedcomPath . "\n";
echo "   Dateigröße: " . number_format(filesize($gedcomPath)) . " Bytes\n\n";

// 2. Test mit Beispiel-Bild
$testImages = [
    '0069412-00022.jpg',  // Seite 69, rechts (aus dem GEDCOM)
    '0069412-00023.jpg',  // Seite 70 (falls vorhanden)
    'nonexistent.jpg'     // Test für nicht vorhandenes Bild
];

foreach ($testImages as $imageFilename) {
    echo "2. Teste Bild: " . $imageFilename . "\n";
    echo str_repeat("-", 60) . "\n";
    
    $entries = $extractor->extractEntriesForImage($gedcomPath, $imageFilename);
    
    if (empty($entries)) {
        echo "   ⚠ Keine Einträge für dieses Bild gefunden.\n\n";
        continue;
    }
    
    echo "   ✓ " . count($entries) . " Einträge gefunden!\n\n";
    
    foreach ($entries as $i => $entry) {
        echo "   Eintrag #" . ($i + 1) . ":\n";
        echo "      Eintragsnummer: " . $entry['entryNumber'] . "\n";
        echo "      Jahr:           " . $entry['year'] . "\n";
        echo "      Seite:          " . $entry['pageNumber'] . " (" . $entry['pageSide'] . ")\n";
        echo "      Qualität:       " . $entry['quality'] . "\n";
        echo "      Bildpfad:       " . $entry['imagePath'] . "\n";
        echo "\n";
    }
}

// 3. Test: hasGedcomDataForImage
echo "3. Teste hasGedcomDataForImage()...\n";
echo str_repeat("-", 60) . "\n";

foreach ($testImages as $imageFilename) {
    $hasData = $extractor->hasGedcomDataForImage($imageFilename);
    $status = $hasData ? "✓ JA" : "✗ NEIN";
    echo "   $imageFilename: $status\n";
}

echo "\n";

// 4. Statistik: Zähle alle Einträge im GEDCOM
echo "4. GEDCOM Statistik...\n";
echo str_repeat("-", 60) . "\n";

$gedcomContent = file_get_contents($gedcomPath);
$lines = explode("\n", $gedcomContent);
$individualCount = 0;
$imageFiles = [];

foreach ($lines as $line) {
    if (preg_match('/^0\s+@\w+@\s+INDI/', $line)) {
        $individualCount++;
    }
    
    if (preg_match('/Bild:\s+(.+\.jpg)/i', $line, $matches)) {
        $filename = basename(trim($matches[1]));
        if (!in_array($filename, $imageFiles)) {
            $imageFiles[] = $filename;
        }
    }
}

echo "   Anzahl Personen (INDI):  " . $individualCount . "\n";
echo "   Anzahl verschiedene Bilder: " . count($imageFiles) . "\n\n";

if (!empty($imageFiles)) {
    echo "   Bilder im GEDCOM:\n";
    foreach (array_slice($imageFiles, 0, 10) as $img) {
        echo "      - " . $img . "\n";
    }
    if (count($imageFiles) > 10) {
        echo "      ... und " . (count($imageFiles) - 10) . " weitere\n";
    }
}

echo "\n";
echo "=================================================\n";
echo "  Test abgeschlossen!\n";
echo "=================================================\n";

// 5. JSON-Export Beispiel
echo "\n5. JSON-Export Beispiel für erstes Bild...\n";
echo str_repeat("-", 60) . "\n";

$firstImageWithData = null;
foreach ($testImages as $img) {
    if ($extractor->hasGedcomDataForImage($img)) {
        $firstImageWithData = $img;
        break;
    }
}

if ($firstImageWithData !== null) {
    $entries = $extractor->extractEntriesForImage($gedcomPath, $firstImageWithData);
    $jsonData = [
        'filename' => $firstImageWithData,
        'gedcomSource' => basename($gedcomPath),
        'entryCount' => count($entries),
        'entries' => $entries
    ];
    
    echo json_encode($jsonData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
} else {
    echo "   Kein Bild mit Daten gefunden zum Exportieren.\n";
}

echo "\n✓ Test erfolgreich abgeschlossen!\n";
