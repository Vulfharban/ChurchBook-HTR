<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Exports verified HTR blocks and lines from the Webtrees database into:
 * 1. TrOCR line-level dataset format: training/datasets/<script>/{images,labels}/
 *    (directly compatible with training/train_script_model.py)
 * 2. Block-level JSONL format: training/datasets/<script>/block_dataset.jsonl
 *    (for future VLM / Ollama LoRA fine-tuning, e.g. qwen2.5vl)
 * 3. Optional separate draft export: training/datasets/<script>/draft_blocks.jsonl
 *    (unverified raw_text kept strictly isolated so it never pollutes verified training)
 */
final class TrainingDatasetExporter
{
    public const SCRIPT_MAP = [
        'de_kurrent'       => 'kurrent',
        'de_kurrent_la'    => 'kurrent',
        'de_suetterlin'    => 'suetterlin',
        'de_suetterlin_la' => 'suetterlin',
        'pl'               => 'polish',
        'pl_la'            => 'polish',
        'la'               => 'latin',
        'ru'               => 'cyrillic',
    ];

    public function __construct(
        private readonly string $pluginRoot,
        private readonly Repository $repo
    ) {
    }

    public static function scriptDirName(string $language): string
    {
        return self::SCRIPT_MAP[$language] ?? 'kurrent';
    }

    /**
     * Checks whether a transcription contains OFB placeholder markers for uncertain/missing text.
     */
    public static function hasUncertainMarkers(string $text): bool
    {
        return str_contains($text, '[?]')
            || str_contains($text, '[??]')
            || str_contains($text, '...')
            || (bool) preg_match('/\S+\?(?=\s|[.,;:!\)\]]|$)/u', $text);
    }

    /**
     * Computes Character Error Rate (CER) between hypothesis (Ollama/Gemini raw) and reference (human corrected).
     */
    public static function computeCer(string $reference, string $hypothesis): ?float
    {
        $ref = trim((string) preg_replace('/\s+/u', ' ', $reference));
        $hyp = trim((string) preg_replace('/\s+/u', ' ', $hypothesis));
        if ($ref === '') {
            return null;
        }
        $refLen = mb_strlen($ref, 'UTF-8');
        if ($refLen === 0) {
            return null;
        }
        $dist = self::mbLevenshtein($ref, $hyp);
        return round($dist / $refLen, 4);
    }

    /**
     * Multibyte-safe Levenshtein distance (capped to avoid excessive memory on very long blocks).
     */
    private static function mbLevenshtein(string $a, string $b): int
    {
        $lenA = mb_strlen($a, 'UTF-8');
        $lenB = mb_strlen($b, 'UTF-8');
        if ($lenA === 0) {
            return $lenB;
        }
        if ($lenB === 0) {
            return $lenA;
        }
        // Cap length for safety in PHP memory/runtime
        if ($lenA > 1200) {
            $a = mb_substr($a, 0, 1200, 'UTF-8');
            $lenA = 1200;
        }
        if ($lenB > 1200) {
            $b = mb_substr($b, 0, 1200, 'UTF-8');
            $lenB = 1200;
        }

        $charsA = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $charsB = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $prev = range(0, $lenB);
        for ($i = 1; $i <= $lenA; $i++) {
            $curr = [$i];
            $ca = $charsA[$i - 1];
            for ($j = 1; $j <= $lenB; $j++) {
                $cost = ($ca === $charsB[$j - 1]) ? 0 : 1;
                $curr[$j] = min(
                    $curr[$j - 1] + 1,
                    $prev[$j] + 1,
                    $prev[$j - 1] + $cost
                );
            }
            $prev = $curr;
        }
        return $prev[$lenB];
    }

    /**
     * Returns dataset readiness metrics for a project.
     *
     * @return array<string, mixed>
     */
    public function statsForProject(int $projectId): array
    {
        $rows = DB::table('htr_blocks')
            ->join('htr_pages', 'htr_pages.id', '=', 'htr_blocks.page_id')
            ->where('htr_pages.project_id', $projectId)
            ->select([
                'htr_blocks.id',
                'htr_blocks.status',
                'htr_blocks.raw_text',
                'htr_blocks.corrected_text',
                'htr_pages.language',
            ])
            ->get()
            ->all();

        $totalBlocks = count($rows);
        $verifiedBlocks = 0;
        $cleanBlocks = 0;
        $draftBlocks = 0;
        $verifiedLines = 0;
        $byScript = [];
        $cerSum = 0.0;
        $cerCount = 0;

        // Collect verified block IDs first to count non-empty lines in a single query (avoids N+1)
        $verifiedBlockIds = [];
        foreach ($rows as $row) {
            if (in_array((string) $row->status, ['imported', 'edited'], true) && trim((string) ($row->corrected_text ?? '')) !== '') {
                $verifiedBlockIds[] = (int) $row->id;
            }
        }
        $lineCountsByBlock = [];
        if ($verifiedBlockIds !== []) {
            $lineRows = DB::table('htr_lines')
                ->whereIn('block_id', $verifiedBlockIds)
                ->whereNotNull('text')
                ->where('text', '!=', '')
                ->select(['block_id', 'text'])
                ->get()
                ->all();
            foreach ($lineRows as $lr) {
                if (trim((string) $lr->text) !== '') {
                    $bid = (int) $lr->block_id;
                    $lineCountsByBlock[$bid] = ($lineCountsByBlock[$bid] ?? 0) + 1;
                }
            }
        }

        foreach ($rows as $row) {
            $script = self::scriptDirName((string) $row->language);
            if (!isset($byScript[$script])) {
                $byScript[$script] = ['blocks' => 0, 'clean' => 0, 'lines' => 0, 'drafts' => 0];
            }
            $status = (string) $row->status;
            $raw = trim((string) ($row->raw_text ?? ''));
            $corr = trim((string) ($row->corrected_text ?? ''));

            if (in_array($status, ['imported', 'edited'], true) && $corr !== '') {
                $verifiedBlocks++;
                $byScript[$script]['blocks']++;
                if (!self::hasUncertainMarkers($corr)) {
                    $cleanBlocks++;
                    $byScript[$script]['clean']++;
                }

                $cnt = $lineCountsByBlock[(int) $row->id] ?? 0;
                $verifiedLines += $cnt;
                $byScript[$script]['lines'] += $cnt;

                if ($raw !== '') {
                    $cer = self::computeCer($corr, $raw);
                    if ($cer !== null) {
                        $cerSum += $cer;
                        $cerCount++;
                    }
                }
            } elseif ($raw !== '') {
                $draftBlocks++;
                $byScript[$script]['drafts']++;
            }
        }

        return [
            'total_blocks'    => $totalBlocks,
            'verified_blocks' => $verifiedBlocks,
            'clean_blocks'    => $cleanBlocks,
            'verified_lines'  => $verifiedLines,
            'draft_blocks'    => $draftBlocks,
            'avg_cer'         => $cerCount > 0 ? round(($cerSum / $cerCount) * 100, 1) : null,
            'cer_samples'     => $cerCount,
            'by_script'       => $byScript,
        ];
    }

    /**
     * Exports verified blocks & lines for a project.
     *
     * @return array{
     *   success:bool,
     *   lines_exported:int,
     *   blocks_exported:int,
     *   drafts_exported:int,
     *   skipped_uncertain:int,
     *   skipped_missing_img:int,
     *   avg_cer:float|null,
     *   scripts:array<int,string>,
     *   output_root:string,
     *   error?:string
     * }
     */
    public function exportProject(
        int $projectId,
        bool $includeDrafts = false,
        bool $includeUncertain = false
    ): array {
        $preferredRoot = $this->pluginRoot . DIRECTORY_SEPARATOR . 'training' . DIRECTORY_SEPARATOR . 'datasets';
        if (is_dir($preferredRoot) && is_writable($preferredRoot)) {
            $datasetsRoot = $preferredRoot;
        } elseif (is_dir($this->pluginRoot . DIRECTORY_SEPARATOR . 'training') && is_writable($this->pluginRoot . DIRECTORY_SEPARATOR . 'training')) {
            $datasetsRoot = $preferredRoot;
        } else {
            // On Linux servers, usually only storage/ is writable by www-data.
            $datasetsRoot = $this->pluginRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'training' . DIRECTORY_SEPARATOR . 'datasets';
        }

        $rows = DB::table('htr_blocks')
            ->join('htr_pages', 'htr_pages.id', '=', 'htr_blocks.page_id')
            ->where('htr_pages.project_id', $projectId)
            ->orderBy('htr_pages.id')
            ->orderBy('htr_blocks.sort_order')
            ->orderBy('htr_blocks.id')
            ->select([
                'htr_blocks.*',
                'htr_pages.storage_path',
                'htr_pages.filename',
                'htr_pages.language',
                'htr_pages.provider_used',
            ])
            ->get()
            ->all();

        $linesExported = 0;
        $blocksExported = 0;
        $draftsExported = 0;
        $skippedUncertain = 0;
        $skippedMissingImg = 0;
        $scriptsTouched = [];
        $blockJsonl = [];
        $draftJsonl = [];
        $cerSum = 0.0;
        $cerCount = 0;

        $imageCache = [];

        try {
            foreach ($rows as $row) {
                $status = (string) $row->status;
                $isVerified = in_array($status, ['imported', 'edited'], true);
                $rawText = trim((string) ($row->raw_text ?? ''));
                $corrText = trim((string) ($row->corrected_text ?? ''));
                $srcPath = (string) $row->storage_path;
                $script = self::scriptDirName((string) $row->language);

                if (!$isVerified) {
                    if ($includeDrafts && $rawText !== '' && is_file($srcPath)) {
                        $scriptsTouched[$script] = true;
                        $draftJsonl[$script][] = [
                            'id'            => sprintf('draft_p%d_b%d', (int) $row->page_id, (int) $row->id),
                            'script_type'   => $script,
                            'language'      => (string) $row->language,
                            'entry_type'    => (string) $row->entry_type,
                            'status'        => 'unverified_draft',
                            'text'          => $rawText,
                            'provider_used' => (string) ($row->provider_used ?? ''),
                            'bbox_norm'     => [
                                'x' => round((float) $row->x, 4),
                                'y' => round((float) $row->y, 4),
                                'w' => round((float) $row->w, 4),
                                'h' => round((float) $row->h, 4),
                            ],
                            'source_file'   => (string) $row->filename,
                            'updated_at'    => $this->isoDate((string) ($row->updated_at ?? '')),
                        ];
                        $draftsExported++;
                    }
                    continue;
                }

                if ($corrText === '') {
                    continue;
                }
                if (!$includeUncertain && self::hasUncertainMarkers($corrText)) {
                    $skippedUncertain++;
                    continue;
                }
                if (!is_file($srcPath)) {
                    $skippedMissingImg++;
                    continue;
                }

                $im = $this->loadGdImage($srcPath, $imageCache);
                if ($im === null) {
                    $skippedMissingImg++;
                    continue;
                }

                $iw = imagesx($im);
                $ih = imagesy($im);
                $scriptsTouched[$script] = true;

                $scriptDir = $datasetsRoot . DIRECTORY_SEPARATOR . $script;
                $lineImgDir = $scriptDir . DIRECTORY_SEPARATOR . 'images';
                $lineLblDir = $scriptDir . DIRECTORY_SEPARATOR . 'labels';
                $blkImgDir = $scriptDir . DIRECTORY_SEPARATOR . 'blocks' . DIRECTORY_SEPARATOR . 'images';
                $this->ensureDirs([$lineImgDir, $lineLblDir, $blkImgDir]);

                $labelStatus = $status === 'imported' ? 'verified' : 'corrected';
                $createdIso = $this->isoDate((string) ($row->created_at ?? ''));
                $updatedIso = $this->isoDate((string) ($row->updated_at ?? ''));

                // 1) Block-level export (for VLM / Ollama LoRA fine-tuning)
                $blkId = sprintf('v2_p%d_b%d', (int) $row->page_id, (int) $row->id);
                $blkCropPath = $blkImgDir . DIRECTORY_SEPARATOR . $blkId . '.png';
                $blkBbox = $this->normToPixelRect((float) $row->x, (float) $row->y, (float) $row->w, (float) $row->h, $iw, $ih);
                if ($this->saveCrop($im, $blkBbox, $blkCropPath)) {
                    $entities = [];
                    foreach ($this->repo->listEntities((int) $row->id) as $ent) {
                        $entities[] = [
                            'entity_type'      => (string) $ent->entity_type,
                            'role'             => (string) $ent->role,
                            'value'            => (string) $ent->value,
                            'normalized_value' => $ent->normalized_value !== null ? (string) $ent->normalized_value : null,
                        ];
                    }

                    $cer = $rawText !== '' ? self::computeCer($corrText, $rawText) : null;
                    if ($cer !== null) {
                        $cerSum += $cer;
                        $cerCount++;
                    }

                    $blockJsonl[$script][] = [
                        'id'            => $blkId,
                        'image_path'    => 'blocks/images/' . $blkId . '.png',
                        'script_type'   => $script,
                        'language'      => (string) $row->language,
                        'entry_type'    => (string) $row->entry_type,
                        'status'        => $labelStatus,
                        'text'          => $corrText,
                        'raw_text'      => $rawText,
                        'provider_used' => (string) ($row->provider_used ?? ''),
                        'cer'           => $cer,
                        'entities'      => $entities,
                        'metadata'      => [
                            'source_hash' => hash('sha256', sprintf('%d:%.4f:%.4f:%.4f:%.4f', (int) $row->page_id, (float) $row->x, (float) $row->y, (float) $row->w, (float) $row->h)),
                            'bbox'        => $blkBbox,
                            'project_id'  => $projectId,
                            'page_id'     => (int) $row->page_id,
                            'block_id'    => (int) $row->id,
                            'source_file' => (string) $row->filename,
                        ],
                        'created_at'    => $createdIso,
                        'updated_at'    => $updatedIso,
                    ];
                    $blocksExported++;
                }

                // 2) Line-level export (for TrOCR training/train_script_model.py)
                $lines = $this->repo->listLines((int) $row->id);
                foreach ($lines as $ln) {
                    $lineText = trim((string) ($ln->text ?? ''));
                    if ($lineText === '') {
                        continue;
                    }
                    if (!$includeUncertain && self::hasUncertainMarkers($lineText)) {
                        continue;
                    }

                    $lnId = sprintf('v2_p%d_b%d_l%d', (int) $row->page_id, (int) $row->id, (int) $ln->id);
                    $lnBbox = $this->normToPixelRect((float) $ln->x, (float) $ln->y, (float) $ln->w, (float) $ln->h, $iw, $ih);
                    $lnImgPath = $lineImgDir . DIRECTORY_SEPARATOR . $lnId . '.png';
                    if (!$this->saveCrop($im, $lnBbox, $lnImgPath)) {
                        continue;
                    }

                    $baseline = null;
                    if (!empty($ln->baseline_json)) {
                        $dec = json_decode((string) $ln->baseline_json, true);
                        if (is_array($dec) && count($dec) >= 2) {
                            $baseline = $dec;
                        }
                    }

                    $label = [
                        'id'          => $lnId,
                        'script_type' => $script,
                        'text'        => $lineText,
                        'status'      => $labelStatus,
                        'created_at'  => $createdIso,
                        'updated_at'  => $updatedIso,
                        'metadata'    => [
                            'source_hash'   => hash('sha256', sprintf('%d:line:%.4f:%.4f:%.4f:%.4f', (int) $row->page_id, (float) $ln->x, (float) $ln->y, (float) $ln->w, (float) $ln->h)),
                            'bbox'          => $lnBbox,
                            'project_id'    => $projectId,
                            'page_id'       => (int) $row->page_id,
                            'block_id'      => (int) $row->id,
                            'line_id'       => (int) $ln->id,
                            'entry_type'    => (string) $row->entry_type,
                            'provider_used' => (string) ($row->provider_used ?? ''),
                            'baseline'      => $baseline,
                        ],
                    ];
                    $lblPath = $lineLblDir . DIRECTORY_SEPARATOR . $lnId . '.json';
                    file_put_contents($lblPath, json_encode($label, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                    $linesExported++;
                }
            }
        } finally {
            $imageCache = [];
        }

        // Write JSONL manifests (deduplicated/merged by id per script)
        foreach ($blockJsonl as $script => $records) {
            $scriptDir = $datasetsRoot . DIRECTORY_SEPARATOR . $script;
            $this->ensureDirs([$scriptDir]);
            $this->mergeWriteJsonl($scriptDir . DIRECTORY_SEPARATOR . 'block_dataset.jsonl', $records);
        }
        foreach ($draftJsonl as $script => $records) {
            $scriptDir = $datasetsRoot . DIRECTORY_SEPARATOR . $script;
            $this->ensureDirs([$scriptDir]);
            $this->mergeWriteJsonl($scriptDir . DIRECTORY_SEPARATOR . 'draft_blocks.jsonl', $records);
        }

        return [
            'success'             => true,
            'lines_exported'      => $linesExported,
            'blocks_exported'     => $blocksExported,
            'drafts_exported'     => $draftsExported,
            'skipped_uncertain'   => $skippedUncertain,
            'skipped_missing_img' => $skippedMissingImg,
            'avg_cer'             => $cerCount > 0 ? round(($cerSum / $cerCount) * 100, 1) : null,
            'scripts'             => array_keys($scriptsTouched),
            'output_root'         => $datasetsRoot,
        ];
    }

    /**
     * Merges new records into an existing JSONL file keyed by `id` (newest overwrite).
     *
     * @param array<int, array<string, mixed>> $newRecords
     */
    private function mergeWriteJsonl(string $path, array $newRecords): void
    {
        $byId = [];
        if (is_file($path)) {
            $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $line) {
                $dec = json_decode($line, true);
                if (is_array($dec) && !empty($dec['id'])) {
                    $byId[(string) $dec['id']] = $dec;
                }
            }
        }
        foreach ($newRecords as $rec) {
            $byId[(string) $rec['id']] = $rec;
        }
        $out = '';
        foreach ($byId as $rec) {
            $out .= json_encode($rec, JSON_UNESCAPED_UNICODE) . "\n";
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Trainingsdaten-Ordner konnte nicht angelegt werden: ' . $dir);
        }
        if (@file_put_contents($path, $out) === false) {
            throw new \RuntimeException('Trainingsdaten-Datei konnte nicht geschrieben werden: ' . $path);
        }
    }

    /**
     * @param array<string, \GdImage|null> $cache
     */
    private function loadGdImage(string $path, array &$cache): ?\GdImage
    {
        if (array_key_exists($path, $cache)) {
            return $cache[$path];
        }
        if (!function_exists('imagecreatefromstring')) {
            $cache[$path] = null;
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            $cache[$path] = null;
            return null;
        }
        $im = @imagecreatefromstring($raw);
        $cache[$path] = ($im instanceof \GdImage) ? $im : null;
        return $cache[$path];
    }

    /**
     * @return array{x:int, y:int, w:int, h:int}
     */
    private function normToPixelRect(float $x, float $y, float $w, float $h, int $iw, int $ih): array
    {
        $cx = max(0, min($iw - 4, (int) floor($x * $iw)));
        $cy = max(0, min($ih - 4, (int) floor($y * $ih)));
        $cw = max(4, min($iw - $cx, (int) ceil($w * $iw)));
        $ch = max(4, min($ih - $cy, (int) ceil($h * $ih)));
        return ['x' => $cx, 'y' => $cy, 'w' => $cw, 'h' => $ch];
    }

    /**
     * @param array{x:int, y:int, w:int, h:int} $bbox
     */
    private function saveCrop(\GdImage $im, array $bbox, string $targetPath): bool
    {
        if (!function_exists('imagecrop')) {
            return false;
        }
        $cropped = @imagecrop($im, [
            'x'      => (int) ($bbox['x'] ?? 0),
            'y'      => (int) ($bbox['y'] ?? 0),
            'width'  => (int) ($bbox['w'] ?? 0),
            'height' => (int) ($bbox['h'] ?? 0),
        ]);
        if (!$cropped instanceof \GdImage) {
            return false;
        }
        $ok = @imagepng($cropped, $targetPath);
        unset($cropped);
        return $ok && is_file($targetPath);
    }

    /**
     * @param array<int, string> $dirs
     */
    private function ensureDirs(array $dirs): void
    {
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
        }
    }

    private function isoDate(string $dbStamp): string
    {
        $ts = $dbStamp !== '' ? strtotime($dbStamp) : false;
        return date('c', $ts !== false ? $ts : time());
    }
}
