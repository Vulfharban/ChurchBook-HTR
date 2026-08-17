<?php

require_once __DIR__ . '/Services/GedcomEntryExtractor.php';

use Wolfrum\WebtreesModules\htr\Services\GedcomEntryExtractor;

$extractor = new GedcomEntryExtractor();

// 1. Check path resolving
// echo "Project Path Resolver Test:\n";
$gedcomPath = $extractor->findGedcomForProject('ofbPlate');
// echo "Found GEDCOM Path: " . ($gedcomPath ?? 'NULL') . "\n";

if (!$gedcomPath) {
    echo "ERROR: GEDCOM file not found\n";
    exit;
}

// 2. Extractor Test
$filename = '0069412-00022.jpg';
// echo "Extracting entries for: $filename\n";

$entries = $extractor->extractEntriesForImage($gedcomPath, $filename);

echo "Found " . count($entries) . " entries.\n";

// Test JSON Encoding
$json = json_encode($entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

if ($json === false) {
    echo "JSON Encode Error: " . json_last_error_msg() . "\n";
} else {
    echo "JSON Output Sample (First Entry):\n";
    $data = json_decode($json, true);
    if (!empty($data)) {
        print_r($data[0]);
    }
}
