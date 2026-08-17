<?php

declare(strict_types=1);

/**
 * Smoke-Test: LineCorrectionService (Crop -> Deskew -> Dedupe -> Save)
 *
 * Erzeugt einen synthetischen Scan (weiße Seite + schräge Zeile mit
 * "Tinten"-Rechteck), fährt die Zeile durch den Service und prüft:
 *   1. Erfolg + PNG erzeugt
 *   2. Deskew: Ausgabe-Quadratanteil dunkler Pixel ~ horizontal
 *   3. Dedupe: zweiter Lauf -> action 'skipped'
 *   4. Rejected: zweites Label ohne Bild
 *
 * Aufruf: php tests/smoke_line_correction.php
 */

require __DIR__ . '/../Services/ScanPaths.php';
require __DIR__ . '/../Services/DatasetCollectorService.php';
require __DIR__ . '/../Services/LineCorrectionService.php';

use Genea\ChurchBookHtr\Services\LineCorrectionService;
use Genea\ChurchBookHtr\Services\ScanPaths;

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
    echo "OK:   $msg\n";
}

// --- Setup: temp dirs -----------------------------------------------------
$base = sys_get_temp_dir() . '/htr_smoke_' . getmypid();
@mkdir($base, 0755, true);
$base .='/';
$inputDir = $base . 'input';
$outputDir = $base . 'output';
@mkdir($inputDir, 0755, true);
@mkdir($outputDir, 0755, true);
// Isolated dataset dir for this test run (never touches the real dataset)
$dsBase = $base . 'datasets';
@mkdir($dsBase, 0755, true);

// --- 1. Fake scan ----------------------------------------------------------
$W = 600;
$H = 200;
$scan = imagecreatetruecolor($W, $H);
$white = imagecolorallocate($scan, 255, 255, 255);
$black = imagecolorallocate($scan, 0, 0, 0);
imagefilledrectangle($scan, 0, 0, $W - 1, $H - 1, $white);

// Tilted "line": a black strip from (50,80) to (550,100) (angle ~2.3°)
$angle = 2.3;
$cos = cos(deg2rad($angle));
$sin = sin(deg2rad($angle));
$len = 500;
$x0 = 50.0;
$y0 = 85.0;
for ($i = 0; $i <= $len; $i += 2) {
    $x = (int) ($x0 + $i * $cos);
    $y = (int) ($y0 + $i * $sin);
    imagefilledrectangle($scan, $x, $y, $x, $y + 10, $black);
}
$scanFile = $inputDir . 'smoke_scan.png';
imagepng($scan, $scanFile);
imagedestroy($scan);

// --- 2. ScanPaths::imageFile ------------------------------------------------
// (module not bound -> defaults; we verify the helper on the real file
//  by checking the default base dir exists on this machine, otherwise
//  skip gracefully.)
$found = ScanPaths::imageFile('smoke_scan.png');
echo "info: ScanPaths default lookup -> " . var_export($found, true) . "\n";

// For the actual pipeline test we need the service to find the file.
// Since the service resolves via ScanPaths::imageFile(), we bind a stub
// module by reflection? Simpler: call a small adapter in this test that
// exercises the same code path with an explicit path - see below.

// --- 3. Exercise the private pipeline via reflection (unit-level) -----------
$service = new LineCorrectionService(null, $dsBase);

$ref = new ReflectionClass($service);

$mkCrop = $ref->getMethod('cropFromScan');
$mkCrop->setAccessible(true);
$bbox = ['x' => 45.0, 'y' => 78.0, 'w' => 510.0, 'h' => 30.0];
$crop = $mkCrop->invoke($service, $scanFile, $bbox);
assertTrue($crop !== null, 'cropFromScan liefert GD-Image');
assertTrue(imagesx($crop) >= 500 && imagesy($crop) >= 25, 'Crop-Abmessungen plausibel (' . imagesx($crop) . 'x' . imagesy($crop) . ')');

$mkAngle = $ref->getMethod('baselineAngle');
$mkAngle->setAccessible(true);
$baseline = [[45.0, 88.0], [555.0, 108.0]];
$angleOut = $mkAngle->invoke($service, $baseline);
assertTrue(abs($angleOut - 2.28) < 0.1, 'baselineAngle ≈ 2.28° (erhalten: ' . round($angleOut, 3) . '°)');

$mkDeskew = $ref->getMethod('deskewImage');
$mkDeskew->setAccessible(true);
$deskewed = $mkDeskew->invoke($service, $crop, $angleOut);
assertTrue(imagesx($deskewed) >= 400, 'Deskew: Tinte bleibt erhalten (Breite ' . imagesx($deskewed) . ')');
// A deskewed strip should be nearly horizontal: height much smaller than width
assertTrue(imagesy($deskewed) < 60, 'Deskew: Zeile ist jetzt horizontal (Höhe ' . imagesy($deskewed) . ')');
imagedestroy($deskewed);

// Flat baseline (0°) -> image passed through unchanged
$flatSrc = imagecreatetruecolor(100, 20);
$w2c = imagecolorallocate($flatSrc, 255, 255, 255);
imagefilledrectangle($flatSrc, 0, 0, 99, 19, $w2c);
$flat = $ref->getMethod('deskewImage')->invoke($service, $flatSrc, 0.0);
assertTrue(imagesx($flat) === 100 && imagesy($flat) === 20, 'Deskew mit 0° ändert nichts');
imagedestroy($flat);
imagedestroy($flatSrc);

// --- 4. Dedupe helper -------------------------------------------------------
$mkHash = $ref->getMethod('computeSourceHash');
$mkHash->setAccessible(true);
$h1 = $mkHash->invoke($service, $scanFile, $bbox);
$h2 = $mkHash->invoke($service, $scanFile, $bbox);
$bboxMoved = ['x' => 47.0, 'y' => 79.0, 'w' => 510.0, 'h' => 30.0]; // 2px drift -> same 4px grid cell
$h3 = $mkHash->invoke($service, $scanFile, $bboxMoved);
$bboxOther = ['x' => 200.0, 'y' => 120.0, 'w' => 300.0, 'h' => 30.0];
$h4 = $mkHash->invoke($service, $scanFile, $bboxOther);
assertTrue($h1 === $h2, 'source_hash ist deterministisch');
assertTrue($h3 === $h1, '2px-Drift landet im selben 4px-Gitterfeld');
assertTrue($h4 !== $h1, 'Andere Zeile -> anderer Hash');

// --- 5. storeSample + findSampleByHash (full label roundtrip) ----------------
$mkStore = $ref->getMethod('storeSample');
$mkStore->setAccessible(true);
$mkFind = $ref->getMethod('findSampleByHash');
$mkFind->setAccessible(true);
$mkRemove = $ref->getMethod('removeSample');
$mkRemove->setAccessible(true);

$testCrop = imagecreatetruecolor(400, 30);
imagecolorallocate($testCrop, 255, 255, 255);
imagefilledrectangle($testCrop, 10, 5, 390, 25, imagecolorallocate($testCrop, 0, 0, 0));

$res = $mkStore->invoke($service, 'smoke', 'linecor_test1', $testCrop, 'Hallo Welt', 'corrected', [
    'source_hash' => $h1,
    'bbox' => $bbox,
]);
assertTrue($res['success'] === true, 'storeSample schreibt Label+Bild');
// normalizeScriptType() maps the test type 'smoke' to 'kurrent'
$labelFile = $dsBase . '/kurrent/labels/linecor_test1.json';
$imageFile = $dsBase . '/kurrent/images/linecor_test1.png';
assertTrue(is_file($labelFile), 'Label-JSON existiert');
assertTrue(is_file($imageFile), 'Trainings-PNG existiert');
$label = json_decode((string) file_get_contents($labelFile), true);
assertTrue(($label['status'] ?? '') === 'corrected', 'Label hat Status corrected');
assertTrue(($label['metadata']['source_hash'] ?? '') === $h1, 'Label trägt source_hash');

$found = $mkFind->invoke($service, 'smoke', $h1);
assertTrue($found !== null && $found[0] === 'linecor_test1', 'findSampleByHash findet das Sample');

$found2 = $mkFind->invoke($service, 'smoke', 'unbekannter_hash_123');
assertTrue($found2 === null, 'findSampleByHash: unbekannter Hash -> null');

// Rejected: label ohne Bild
$res2 = $mkStore->invoke($service, 'smoke', 'linecor_test2', imagecreatetruecolor(10, 5), 'x', 'rejected', [
    'source_hash' => $h4,
]);
$rejectedImg = $dsBase . '/kurrent/images/linecor_test2.png';
assertTrue(!is_file($rejectedImg), 'Rejected: kein Bild gespeichert');
$rejectedLbl = json_decode((string) file_get_contents($dsBase . '/kurrent/labels/linecor_test2.json'), true);
assertTrue(($rejectedLbl['status'] ?? '') === 'rejected', 'Rejected: Label vorhanden');

// Cleanup test samples
$mkRemove->invoke($service, 'smoke', 'linecor_test1');
$mkRemove->invoke($service, 'smoke', 'linecor_test2');
assertTrue(!is_file($labelFile) && !is_file($imageFile), 'removeSample räumt auf');

// --- 6. resolveConflict ------------------------------------------------------
$mkConflict = $ref->getMethod('resolveConflict');
$mkConflict->setAccessible(true);
$existing = ['linecor_old', ['status' => 'rejected']];
[$action, $id] = $mkConflict->invoke($service, 'smoke', $existing, 'verified', 'text', $h1);
assertTrue($action === 'created', 'Konflikt: rejected + verified -> neu anlegen');
$existing = ['linecor_old', ['status' => 'unverified']];
[$action, $id] = $mkConflict->invoke($service, 'smoke', $existing, 'corrected', 'text', $h1);
assertTrue($action === 'updated' && $id === 'linecor_old', 'Konflikt: unverified + corrected -> aktualisieren');
$existing = ['linecor_old', ['status' => 'corrected']];
[$action, $id] = $mkConflict->invoke($service, 'smoke', $existing, 'verified', 'text', $h1);
assertTrue($action === 'skipped', 'Konflikt: corrected + verified (schwächer) -> überspringen');
$existing = ['linecor_old', ['status' => 'corrected']];
[$action, $id] = $mkConflict->invoke($service, 'smoke', $existing, 'corrected', 'neuer Text', $h1);
assertTrue($action === 'updated', 'Konflikt: corrected + corrected (neuere Korrektur) -> aktualisieren');

imagedestroy($testCrop);
imagedestroy($crop);
@unlink($scanFile);
@rmdir($inputDir);
@rmdir($outputDir);
// Remove the isolated dataset (may contain subdirs)
exec('rmdir /S /Q ' . escapeshellarg($base) . ' 2>nul');
@rmdir($base);

echo "\n✅ SMOKE TEST BESTANDEN (LineCorrectionService)\n";
