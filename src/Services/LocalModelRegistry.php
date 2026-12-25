<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

use Genea\ChurchBookHtr\Domain\Languages;

/**
 * Discovers local trained HTR models under `models/` and collects training/dataset
 * statistics across all languages/scripts so multiple models can be configured
 * (one shared base model like `webtrees-htr-base-v1` or specialized per-language/project models).
 */
final class LocalModelRegistry
{
    public const DEFAULT_MODEL = 'webtrees-htr-base-v1';

    public function __construct(private readonly string $pluginRoot)
    {
    }

    /**
     * Scans `models/` for trained checkpoints (`<name>/checkpoint-best` or `<name>/training_meta.json`)
     * and returns their metadata & disk size.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listModels(): array
    {
        $modelsDir = rtrim($this->pluginRoot, "/\\") . DIRECTORY_SEPARATOR . 'models';
        if (!is_dir($modelsDir)) {
            return [];
        }

        $models = [];
        $entries = @scandir($modelsDir) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $dir = $modelsDir . DIRECTORY_SEPARATOR . $entry;
            if (!is_dir($dir)) {
                continue;
            }
            $ckptDir = $dir . DIRECTORY_SEPARATOR . 'checkpoint-best';
            $metaFile = is_file($ckptDir . DIRECTORY_SEPARATOR . 'training_meta.json')
                ? $ckptDir . DIRECTORY_SEPARATOR . 'training_meta.json'
                : (is_file($dir . DIRECTORY_SEPARATOR . 'training_meta.json') ? $dir . DIRECTORY_SEPARATOR . 'training_meta.json' : null);

            $hasCheckpoint = is_file($ckptDir . DIRECTORY_SEPARATOR . 'config.json')
                || is_file($dir . DIRECTORY_SEPARATOR . 'config.json')
                || $metaFile !== null;

            if (!$hasCheckpoint) {
                continue;
            }

            $meta = [];
            if ($metaFile !== null) {
                $dec = json_decode((string) @file_get_contents($metaFile), true);
                if (is_array($dec)) {
                    $meta = $dec;
                }
            }

            $models[] = [
                'name'          => (string) ($meta['model_name'] ?? $entry),
                'dir'           => $entry,
                'has_config'    => is_file($ckptDir . DIRECTORY_SEPARATOR . 'config.json') || is_file($dir . DIRECTORY_SEPARATOR . 'config.json'),
                'init_model'    => (string) ($meta['init_model'] ?? '-'),
                'script_filter' => (string) ($meta['script_filter'] ?? 'all'),
                'samples_total' => isset($meta['samples_total']) ? (int) $meta['samples_total'] : null,
                'train_samples' => isset($meta['train_samples']) ? (int) $meta['train_samples'] : null,
                'eval_samples'  => isset($meta['eval_samples']) ? (int) $meta['eval_samples'] : null,
                'hard_examples' => isset($meta['hard_examples']) ? (int) $meta['hard_examples'] : null,
                'epochs'        => isset($meta['epochs']) ? (int) $meta['epochs'] : null,
                'final_loss'    => isset($meta['final_loss']) ? (float) $meta['final_loss'] : null,
                'eval_cer'      => isset($meta['eval_cer']) ? (float) $meta['eval_cer'] : null,
                'prev_eval_cer' => isset($meta['prev_eval_cer']) ? (float) $meta['prev_eval_cer'] : null,
                'device'        => (string) ($meta['device'] ?? '-'),
                'trained_at'    => (string) ($meta['trained_at'] ?? ''),
                'size_mb'       => $this->dirSizeMb(is_dir($ckptDir) ? $ckptDir : $dir),
            ];
        }

        usort($models, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
        return $models;
    }

    /**
     * Collects dataset statistics per supported language from `training/datasets/<script>/`.
     *
     * @return array<string, array{label:string, script:string, lines:int, blocks:int, drafts:int, avg_cer:float|null}>
     */
    public function datasetStatsByLanguage(): array
    {
        $root = rtrim($this->pluginRoot, "/\\") . DIRECTORY_SEPARATOR . 'training' . DIRECTORY_SEPARATOR . 'datasets';
        $out = [];

        foreach (Languages::ALL as $langCode => $meta) {
            $script = TrainingDatasetExporter::scriptDirName($langCode);
            $dir = $root . DIRECTORY_SEPARATOR . $script;
            $labelsDir = $dir . DIRECTORY_SEPARATOR . 'labels';
            $linesCount = 0;
            if (is_dir($labelsDir)) {
                $files = @scandir($labelsDir) ?: [];
                foreach ($files as $f) {
                    if (str_ends_with(strtolower($f), '.json')) {
                        $linesCount++;
                    }
                }
            }

            $blocksCount = 0;
            $cerSum = 0.0;
            $cerCnt = 0;
            $blockFile = $dir . DIRECTORY_SEPARATOR . 'block_dataset.jsonl';
            if (is_file($blockFile)) {
                $rows = @file($blockFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                $blocksCount = count($rows);
                foreach ($rows as $row) {
                    $dec = json_decode($row, true);
                    if (is_array($dec) && isset($dec['cer']) && is_numeric($dec['cer'])) {
                        $cerSum += (float) $dec['cer'];
                        $cerCnt++;
                    }
                }
            }

            $draftsCount = 0;
            $draftFile = $dir . DIRECTORY_SEPARATOR . 'draft_blocks.jsonl';
            if (is_file($draftFile)) {
                $dRows = @file($draftFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                $draftsCount = count($dRows);
            }

            $out[$langCode] = [
                'label'   => (string) ($meta['label'] ?? $langCode),
                'script'  => $script,
                'lines'   => $linesCount,
                'blocks'  => $blocksCount,
                'drafts'  => $draftsCount,
                'avg_cer' => $cerCnt > 0 ? round(($cerSum / $cerCnt) * 100, 1) : null,
            ];
        }

        return $out;
    }

    /**
     * Reads saved local model configuration (default + per-language overrides) from htr_settings.
     *
     * @return array{default:string, by_language:array<string,string>}
     */
    public static function loadConfiguredModels(Repository $repo): array
    {
        $default = trim($repo->getSetting('local_model_default', self::DEFAULT_MODEL)) ?: self::DEFAULT_MODEL;
        $byLang = [];
        foreach (array_keys(Languages::ALL) as $langCode) {
            $val = trim($repo->getSetting('local_model_' . $langCode, ''));
            if ($val !== '') {
                $byLang[$langCode] = $val;
            }
        }
        return [
            'default'     => $default,
            'by_language' => $byLang,
        ];
    }

    /**
     * Resolves which local model name should be used for a given language.
     */
    public static function resolveModelForLanguage(Repository $repo, string $language): string
    {
        $cfg = self::loadConfiguredModels($repo);
        return $cfg['by_language'][$language] ?? $cfg['default'];
    }

    private function dirSizeMb(string $dir): float
    {
        $bytes = 0;
        $it = @new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile()) {
                $bytes += $file->getSize();
            }
        }
        return round($bytes / (1024 * 1024), 1);
    }
}
