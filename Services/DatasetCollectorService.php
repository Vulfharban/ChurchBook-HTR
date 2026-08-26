<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * DatasetCollectorService - Active Learning Dataset Collector
 * Collects verified line crops & text labels for automated HTR fine-tuning.
 */
class DatasetCollectorService
{
    public const TRIGGER_THRESHOLD = 50;

    private string $baseDir;

    public function __construct(?string $baseDir = null)
    {
        $this->baseDir = $baseDir ?? dirname(__DIR__) . '/training/datasets';
        $this->ensureDirectoriesExist();
    }

    /**
     * Normalize script type to standard subfolder names.
     */
    public function normalizeScriptType(string $scriptType): string
    {
        $script = strtolower(trim($scriptType));
        return match ($script) {
            'suetterlin', 'sütterlin', 'sutterlin' => 'suetterlin',
            'polish', 'polnisch', 'polski' => 'polish',
            default => 'kurrent',
        };
    }

    /**
     * Ensure dataset directories exist for script types.
     */
    public function ensureDirectoriesExist(): void
    {
        $scripts = ['kurrent', 'suetterlin', 'polish'];
        foreach ($scripts as $script) {
            $imgDir = $this->baseDir . '/' . $script . '/images';
            $lblDir = $this->baseDir . '/' . $script . '/labels';
            if (!is_dir($imgDir)) {
                @mkdir($imgDir, 0755, true);
            }
            if (!is_dir($lblDir)) {
                @mkdir($lblDir, 0755, true);
            }
        }
    }

    /**
     * Save a verified line crop and text label into the active learning dataset.
     */
    public function saveSample(
        string $scriptType,
        string $imageDataOrPath,
        string $textLabel,
        array $metadata = []
    ): array {
        $script = $this->normalizeScriptType($scriptType);
        $sampleId = 'sample_' . date('Ymd_His') . '_' . uniqid();

        $imgPath = $this->baseDir . '/' . $script . '/images/' . $sampleId . '.png';
        $lblPath = $this->baseDir . '/' . $script . '/labels/' . $sampleId . '.json';

        // 1. Save Image
        if (str_starts_with($imageDataOrPath, 'data:image')) {
            // Base64 data URL
            $parts = explode(',', $imageDataOrPath, 2);
            $decoded = base64_decode($parts[1] ?? '');
            file_put_contents($imgPath, $decoded);
        } elseif (file_exists($imageDataOrPath)) {
            // Existing file path -> copy
            copy($imageDataOrPath, $imgPath);
        } else {
            // Assume raw base64 string
            $decoded = base64_decode($imageDataOrPath);
            file_put_contents($imgPath, $decoded);
        }

        // 2. Save JSON Label
        $labelData = [
            'id' => $sampleId,
            'script_type' => $script,
            'text' => trim($textLabel),
            'created_at' => date('c'),
            'metadata' => $metadata,
        ];
        file_put_contents($lblPath, json_encode($labelData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        // 3. Count dataset statistics
        $stats = $this->getDatasetStats($script);
        $shouldTrigger = ($stats['total_samples'] > 0 && ($stats['total_samples'] % self::TRIGGER_THRESHOLD === 0));

        return [
            'success' => true,
            'sample_id' => $sampleId,
            'script_type' => $script,
            'total_samples' => $stats['total_samples'],
            'trigger_threshold' => self::TRIGGER_THRESHOLD,
            'should_trigger_fine_tuning' => $shouldTrigger,
        ];
    }

    /**
     * Save a multi-line or cross-page record (full text + structured extracted data) into the records training dataset.
     */
    public function saveRecordSample(
        string $scriptType,
        string $recordId,
        string $fullText,
        array $linesMetadata = [],
        array $extractedData = []
    ): array {
        $script = $this->normalizeScriptType($scriptType);
        $recDir = $this->baseDir . '/' . $script . '/records';
        if (!is_dir($recDir)) {
            @mkdir($recDir, 0755, true);
        }

        $sampleId = 'record_' . date('Ymd_His') . '_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $recordId);
        $lblPath = $recDir . '/' . $sampleId . '.json';

        $recordData = [
            'id' => $sampleId,
            'record_id' => $recordId,
            'script_type' => $script,
            'full_text' => trim($fullText),
            'line_count' => count($linesMetadata),
            'lines' => $linesMetadata,
            'extracted_data' => $extractedData,
            'created_at' => date('c'),
        ];

        file_put_contents($lblPath, json_encode($recordData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return [
            'success' => true,
            'sample_id' => $sampleId,
            'script_type' => $script,
            'line_count' => count($linesMetadata),
        ];
    }

    /**
     * Get dataset statistics per script type.
     */
    public function getDatasetStats(?string $scriptType = null): array
    {
        $scripts = $scriptType ? [$this->normalizeScriptType($scriptType)] : ['kurrent', 'suetterlin', 'polish'];
        $result = [];
        $grandTotal = 0;

        foreach ($scripts as $script) {
            $lblDir = $this->baseDir . '/' . $script . '/labels';
            $count = 0;
            if (is_dir($lblDir)) {
                $files = glob($lblDir . '/*.json');
                $count = is_array($files) ? count($files) : 0;
            }
            $result[$script] = [
                'script' => $script,
                'sample_count' => $count,
                'next_trigger_at' => (int)(ceil(($count + 1) / self::TRIGGER_THRESHOLD) * self::TRIGGER_THRESHOLD),
            ];
            $grandTotal += $count;
        }

        return [
            'scripts' => $result,
            'total_samples' => $grandTotal,
            'trigger_threshold' => self::TRIGGER_THRESHOLD,
        ];
    }
}
