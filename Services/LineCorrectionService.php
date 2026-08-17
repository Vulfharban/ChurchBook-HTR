<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * LineCorrectionService - closes the Active-Learning loop.
 *
 * Takes a corrected/verified line from the editor, crops + deskews the
 * line from the ORIGINAL scan on the server (identical pipeline to the
 * Rust engine: bbox crop -> baseline-angle deskew -> ink auto-crop),
 * stores it in the training dataset with dedupe (source_hash), and
 * reports whether the fine-tuning threshold has been reached.
 *
 * Deskew parameters MUST stay in sync with rust_engine/src/deskew.rs:
 *   - DESKEW_THRESHOLD_DEG = 0.3
 *   - rotation center: top-left corner of the crop
 *   - margin = max(|cos|*h + |sin|*w, 4)
 *   - bilinear sampling, white (255,255,255) outside bounds
 *   - ink threshold: any channel < 245
 */
class LineCorrectionService
{
    public const DESKEW_THRESHOLD_DEG = 0.3;

    public const STATUS_UNVERIFIED = 'unverified';
    public const STATUS_VERIFIED   = 'verified';
    public const STATUS_CORRECTED  = 'corrected';
    public const STATUS_REJECTED   = 'rejected';

    private DatasetCollectorService $collector;
    private string $datasetBaseDir;

    public function __construct(
        ?DatasetCollectorService $collector = null,
        ?string $datasetBaseDir = null,
    ) {
        $this->collector = $collector ?? new DatasetCollectorService();
        $this->datasetBaseDir = $datasetBaseDir
            ?? dirname(__DIR__) . '/training/datasets';
    }

    /**
     * Persist one corrected line into the training dataset.
     *
     * @param array{
     *   x:float, y:float, w:float, h:float
     * } $bbox
     * @param list<array{0:float,1:float}> $baseline
     * @param list<array{index?:int, from?:string, to?:string}> $wordCorrections
     */
    public function saveLineCorrection(
        string $scriptType,
        string $originalImage,
        array $bbox,
        array $baseline,
        string $originalText,
        string $correctedText,
        string $status,
        array $wordCorrections = [],
        string $sourceFilename = '',
    ): array {
        if (!in_array($status, [
            self::STATUS_UNVERIFIED,
            self::STATUS_VERIFIED,
            self::STATUS_CORRECTED,
            self::STATUS_REJECTED,
        ], true)) {
            return ['success' => false, 'error' => 'Ungültiger Status: ' . $status];
        }
        if (!function_exists('imagecreatetruecolor')) {
            return ['success' => false, 'error' => 'GD-Erweiterung fehlt (imagecreatetruecolor).'];
        }

        $this->pixelCache = [];
        $this->colorIndexCache = [];

        $imagePath = ScanPaths::imageFile($originalImage);
        if ($imagePath === null) {
            return ['success' => false, 'error' => 'Original-Scan nicht gefunden: ' . $originalImage];
        }

        // 1. Crop from the original scan (with 2px safety padding)
        $crop = $this->cropFromScan($imagePath, $bbox);
        if ($crop === null) {
            return ['success' => false, 'error' => 'Crop fehlgeschlagen (_bbox außerhalb des Bildes).'];
        }

        // 2. Deskew by the baseline angle (identical to Rust engine)
        $angle = $this->baselineAngle($baseline);
        $crop = $this->deskewImage($crop, $angle);

        $sourceHash = $this->computeSourceHash($imagePath, $bbox);

        // 3. Dedupe: same line already collected?
        $existing = $this->findSampleByHash($scriptType, $sourceHash);
        $action = 'created';
        $sampleId = 'linecor_' . date('Ymd_His') . '_' . substr(md5($sourceHash), 0, 10);

        if ($existing !== null) {
            [$action, $sampleId] = $this->resolveConflict(
                $scriptType,
                $existing,
                $status,
                $correctedText,
                $sourceHash,
            );
        }

        // 4. Persist (or update) the sample
        if ($action === 'skipped') {
            return [
                'success' => true,
                'sample_id' => $sampleId,
                'action' => 'skipped',
                'message' => 'Zeile ist bereits im Datensatz (bestehende Korrektur bleibt erhalten).',
                'deskew_angle' => round($angle, 3),
                'script_type' => $this->collector->normalizeScriptType($scriptType),
            ];
        }

        $meta = [
            'source_image' => basename($imagePath),
            'bbox' => $bbox,
            'deskew_angle' => round($angle, 3),
            'original_text' => $originalText,
            'word_corrections' => $wordCorrections,
            'source_hash' => $sourceHash,
            'action' => $action,
            'source_filename' => $sourceFilename,
        ];

        // Rejected lines: keep label only (no image -> excluded from training)
        $result = $this->storeSample(
            $scriptType,
            $sampleId,
            $crop,
            $correctedText,
            $status,
            $meta,
        );

        $result['success'] = true;
        $result['sample_id'] = $sampleId;
        $result['action'] = $action;
        $result['deskew_angle'] = round($angle, 3);
        $result['script_type'] = $this->collector->normalizeScriptType($scriptType);

        // 5. Check fine-tuning threshold
        // NOTE: getDatasetStats() returns 'scripts' as a LIST of
        // ['script' => ..., 'sample_count' => ..., ...] entries.
        $stats = $this->collector->getDatasetStats();
        $scriptName = $this->collector->normalizeScriptType($scriptType);
        $scriptStats = null;
        foreach ((array) ($stats['scripts'] ?? []) as $entry) {
            if (($entry['script'] ?? null) === $scriptName) {
                $scriptStats = $entry;
                break;
            }
        }
        $result['total_samples'] = $scriptStats['sample_count'] ?? 0;
        $result['trigger_threshold'] = $stats['trigger_threshold'] ?? 50;
        $result['should_trigger_fine_tuning'] = $scriptStats !== null
            && ($scriptStats['sample_count'] > 0)
            && ($scriptStats['sample_count'] % $result['trigger_threshold'] === 0);

        return $result;
    }

    /**
     * Crop the line bbox out of the original scan (2px safety padding).
     * Returns a GD image or null if the bbox is outside the image.
     */
    private function cropFromScan(string $imagePath, array $bbox): ?\GdImage
    {
        $info = @getimagesize($imagePath);
        if ($info === false) {
            return null;
        }
        [$imgW, $imgH] = $info;
        $src = $this->loadGdImage($imagePath);
        if ($src === null) {
            return null;
        }

        $x = max(0, (int) floor($bbox['x'] - 2));
        $y = max(0, (int) floor($bbox['y'] - 2));
        $w = (int) ceil($bbox['w'] + 4);
        $h = (int) ceil($bbox['h'] + 4);

        // Clamp to image bounds
        $w = min($w, $imgW - $x);
        $h = min($h, $imgH - $y);
        if ($w < 1 || $h < 1) {
            return null;
        }

        $crop = imagecreatetruecolor($w, $h);
        imagecopy($crop, $src, 0, 0, $x, $y, $w, $h);
        return $crop;
    }

    /**
     * Load an image into a GD object (jpg/png/djvu-fallback via png).
     */
    private function loadGdImage(string $path): ?\GdImage
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $img = match ($ext) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($path),
            'png' => @imagecreatefrompng($path),
            'gif' => @imagecreatefromgif($path),
            'webp' => @imagecreatefromwebp($path),
            default => @imagecreatefromstring((string) @file_get_contents($path)),
        };
        return $img;
    }

    /**
     * Least-squares angle of the baseline (degrees).
     * Negative = line rises to the right (image Y grows downwards).
     */
    private function baselineAngle(array $baseline): float
    {
        if (count($baseline) < 2) {
            return 0.0;
        }
        $n = count($baseline);
        $sumX = $sumY = $sumXX = $sumXY = 0.0;
        foreach ($baseline as $p) {
            $x = (float) $p[0];
            $y = (float) $p[1];
            $sumX += $x;
            $sumY += $y;
            $sumXX += $x * $x;
            $sumXY += $x * $y;
        }
        $denom = $n * $sumXX - $sumX * $sumX;
        if (abs($denom) < 1e-9) {
            return 0.0;
        }
        $slope = ($n * $sumXY - $sumX * $sumY) / $denom;
        return rad2deg(atan($slope));
    }

    /**
     * Rotate an image by -angle around the top-left corner with an expanded
     * canvas, bilinear sampling, white background; then auto-crop to the
     * ink bounding box. Mirrors rust_engine/src/deskew.rs exactly.
     */
    private function deskewImage(\GdImage $src, float $angle): \GdImage
    {
        // Pixel caches are keyed by coordinate only -> they are only valid
        // for ONE GD image. Reset on every image boundary.
        $this->pixelCache = [];
        $this->colorIndexCache = [];

        if (abs($angle) < self::DESKEW_THRESHOLD_DEG) {
            return $src;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w === 0 || $h === 0) {
            return $src;
        }

        // Rotate by the NEGATED baseline angle so the line becomes horizontal
        // (must stay in sync with rust_engine/src/deskew.rs).
        $rad = deg2rad(-$angle);
        $cos = cos($rad);
        $sin = sin($rad);

        $margin = (int) ceil(max(abs($cos) * $h + abs($sin) * $w, 4.0));
        $w2 = $w + 2 * $margin;
        $h2 = $h + 2 * $margin;

        $out = imagecreatetruecolor($w2, $h2);
        $white = imagecolorallocate($out, 255, 255, 255);
        imagefilledrectangle($out, 0, 0, $w2 - 1, $h2 - 1, $white);

        for ($dy = 0; $dy < $h2; $dy++) {
            $py = $dy - $margin;
            for ($dx = 0; $dx < $w2; $dx++) {
                $px = $dx - $margin;
                // Rotate back by +angle to find the source coordinate
                $sx = $px * $cos + $py * $sin;
                $sy = -$px * $sin + $py * $cos;
                $rgb = $this->sampleBilinear($src, $sx, $sy);
                imagesetpixel($out, $dx, $dy, $this->colorIndex($out, $rgb[0], $rgb[1], $rgb[2]));
            }
        }
        // Auto-crop to ink bounding box
        return $this->autoCropToInk($out);
    }


    /**
     * Bilinear sample of the source at (x, y). White if out of bounds.
     * Returns [r, g, b].
     */
    private function sampleBilinear(\GdImage $src, float $x, float $y): array
    {
        $w = imagesx($src);
        $h = imagesy($src);
        if ($x < -0.5 || $y < -0.5 || $x >= $w - 0.5 || $y >= $h - 0.5) {
            return [255, 255, 255];
        }
        // Rust parity: float->int saturates (values in (-0.5, 0) clamp to 0)
        $x0 = max(0, (int) floor($x));
        $y0 = max(0, (int) floor($y));
        $x1 = min($x0 + 1, $w - 1);
        $y1 = min($y0 + 1, $h - 1);
        $fx = max(0.0, min(1.0, $x - $x0));
        $fy = max(0.0, min(1.0, $y - $y0));

        $p00 = $this->rgbAt($src, $x0, $y0);
        $p10 = $this->rgbAt($src, $x1, $y0);
        $p01 = $this->rgbAt($src, $x0, $y1);
        $p11 = $this->rgbAt($src, $x1, $y1);

        $out = [0, 0, 0];
        for ($c = 0; $c < 3; $c++) {
            $top = $p00[$c] * (1 - $fx) + $p10[$c] * $fx;
            $bot = $p01[$c] * (1 - $fx) + $p11[$c] * $fx;
            $out[$c] = (int) round($top * (1 - $fy) + $bot * $fy);
        }
        return $out;
    }

    /**
     * Cached pixel color lookup (avoids imagecolorat overhead per call).
     */
    private function rgbAt(\GdImage $src, int $x, int $y): array
    {
        $key = $y . ',' . $x;
        if (isset($this->pixelCache[$key])) {
            return $this->pixelCache[$key];
        }
        $color = imagecolorat($src, $x, $y);
        $rgb = [
            ($color >> 16) & 0xFF,
            ($color >> 8) & 0xFF,
            $color & 0xFF,
        ];
        $this->pixelCache[$key] = $rgb;
        return $rgb;
    }

    private array $pixelCache = [];

    /**
     * Get (or allocate + cache) a color index for an RGB triple.
     */
    private function colorIndex(\GdImage $img, int $r, int $g, int $b): int
    {
        $key = $r . ',' . $g . ',' . $b;
        if (isset($this->colorIndexCache[$key])) {
            return $this->colorIndexCache[$key];
        }
        $idx = imagecolorallocate($img, $r, $g, $b);
        $this->colorIndexCache[$key] = $idx;
        return $idx;
    }

    private array $colorIndexCache = [];

    /**
     * Crop to the ink bounding box (any channel < 245 = ink),
     * identical threshold to rust_engine/src/deskew.rs.
     */
    private function autoCropToInk(\GdImage $img): \GdImage
    {
        // Different image than the one sampled during rotation
        $this->pixelCache = [];
        $w = imagesx($img);
        $h = imagesy($img);
        $minX = $w;
        $maxX = 0;
        $minY = $h;
        $maxY = 0;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgb = $this->rgbAt($img, $x, $y);
                if ($rgb[0] < 245 || $rgb[1] < 245 || $rgb[2] < 245) {
                    if ($x < $minX) $minX = $x;
                    if ($x > $maxX) $maxX = $x;
                    if ($y < $minY) $minY = $y;
                    if ($y > $maxY) $maxY = $y;
                }
            }
        }

        if ($minX >= $w || $minY >= $h) {
            // No ink: return a 1x1 white pixel
            $blank = imagecreatetruecolor(1, 1);
            $white = imagecolorallocate($blank, 255, 255, 255);
            imagesetpixel($blank, 0, 0, $white);
            return $blank;
        }

        $cropW = min($maxX - $minX + 1, $w);
        $cropH = min($maxY - $minY + 1, $h);
        $out = imagecreatetruecolor($cropW, $cropH);
        imagecopy($out, $img, 0, 0, $minX, $minY, $cropW, $cropH);
        $this->pixelCache = [];
        $this->colorIndexCache = [];
        return $out;
    }

    /**
     * Stable hash identifying a line crop: source image + bbox on a 4px
     * grid. Used for dedupe so the same line is never collected twice.
     * Identical bboxes always hash equal; small re-segmentation drift
     * (< 4px) usually does as well unless it crosses a grid boundary.
     */
    private function computeSourceHash(string $imagePath, array $bbox): string
    {
        $norm = [
            'img' => basename($imagePath) . '|' . filesize($imagePath),
            'x' => intdiv((int) round($bbox['x']), 4),
            'y' => intdiv((int) round($bbox['y']), 4),
            'w' => intdiv((int) round($bbox['w']), 4),
            'h' => intdiv((int) round($bbox['h']), 4),
        ];
        return hash('sha256', json_encode($norm));
    }

    /**
     * Persist image + label. Reuses DatasetCollectorService for the image,
     * then writes the enriched label JSON (status, hashes, diffing data).
     */
    private function storeSample(
        string $scriptType,
        string $sampleId,
        \GdImage $crop,
        string $text,
        string $status,
        array $meta,
    ): array {
        $script = $this->collector->normalizeScriptType($scriptType);
        $baseDir = $this->datasetBaseDir;
        $imgDir = $baseDir . '/' . $script . '/images';
        $lblDir = $baseDir . '/' . $script . '/labels';
        if (!is_dir($imgDir)) @mkdir($imgDir, 0755, true);
        if (!is_dir($lblDir)) @mkdir($lblDir, 0755, true);

        $imgPath = $imgDir . '/' . $sampleId . '.png';
        $lblPath = $lblDir . '/' . $sampleId . '.json';

        // Rejected lines: keep label only (no image -> excluded from training)
        if ($status !== self::STATUS_REJECTED) {
            imagepng($crop, $imgPath);
        }

        $label = [
            'id' => $sampleId,
            'script_type' => $script,
            'text' => trim($text),
            'status' => $status,
            'created_at' => date('c'),
            'updated_at' => date('c'),
            'metadata' => $meta,
        ];
        file_put_contents($lblPath, json_encode($label, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return ['success' => true, 'sample_id' => $sampleId, 'label_path' => $lblPath];
    }

    /**
     * Find an existing sample (by id or source_hash) for the script.
     * Returns [sampleId, labelArray] or null.
     */
    private function findSampleByHash(string $scriptType, string $sourceHash): ?array
    {
        $lblDir = $this->labelsDir($scriptType);
        if (!is_dir($lblDir)) {
            return null;
        }
        foreach (glob($lblDir . '/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && ($data['metadata']['source_hash'] ?? '') === $sourceHash) {
                return [basename($file, '.json'), $data];
            }
        }
        return null;
    }

    private const RANK = [
        self::STATUS_UNVERIFIED => 0,
        self::STATUS_VERIFIED => 1,
        self::STATUS_CORRECTED => 2,
        self::STATUS_REJECTED => -1,
    ];

    /**
     * Dedupe conflict resolution (rank-based, newest wins):
     *  - rejected + verified/corrected        -> re-create (un-reject)
     *  - new rank >= existing rank (accepted) -> update in place
     *      (unverified->verified, verified->corrected, corrected->corrected)
     *  - otherwise                            -> skip (weaker status, no churn)
     */
    private function resolveConflict(
        string $scriptType,
        array $existing,
        string $newStatus,
        string $newText,
        string $sourceHash,
    ): array {
        $existingStatus = $existing[1]['status'] ?? self::STATUS_UNVERIFIED;
        $existingId = $existing[0];
        if (!isset(self::RANK[$newStatus])) {
            return ['skipped', $existingId];
        }

        $isAccepting = in_array($newStatus, [self::STATUS_VERIFIED, self::STATUS_CORRECTED], true);

        if ($existingStatus === self::STATUS_REJECTED && $isAccepting) {
            // Un-reject: overwrite with fresh id (old label removed)
            $this->removeSample($scriptType, $existingId);
            return ['created', 'linecor_' . date('Ymd_His') . '_' . substr(md5($sourceHash), 0, 10)];
        }

        if ($isAccepting
            && (self::RANK[$newStatus] ?? 0) >= (self::RANK[$existingStatus] ?? 0)) {
            // New status is equal or stronger -> latest information wins
            return ['updated', $existingId];
        }

        return ['skipped', $existingId];
    }

    private function removeSample(string $scriptType, string $sampleId): void
    {
        $script = $this->collector->normalizeScriptType($scriptType);
        $base = $this->datasetBaseDir . '/' . $script;
        @unlink($base . '/labels/' . $sampleId . '.json');
        @unlink($base . '/images/' . $sampleId . '.png');
        @unlink($base . '/images/' . $sampleId . '.jpg');
    }

    /**
     * Labels directory for a script type (normalized).
     */
    private function labelsDir(string $scriptType): string
    {
        $script = $this->collector->normalizeScriptType($scriptType);
        return $this->datasetBaseDir . '/' . $script . '/labels';
    }
}
