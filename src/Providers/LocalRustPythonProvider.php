<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Providers;

/**
 * Fallback provider wrapping the local Rust engine (rust_engine/target/release/htr-engine).
 */
final class LocalRustPythonProvider implements HtrProviderInterface
{
    private string $binaryPath;

    public function __construct(string $pluginRoot)
    {
        $exe = DIRECTORY_SEPARATOR === '\\' ? 'htr-engine.exe' : 'htr-engine';
        $this->binaryPath = $pluginRoot . '/rust_engine/target/release/' . $exe;
    }

    public function id(): string
    {
        return 'local_rust';
    }

    public function label(): string
    {
        return 'Lokal (Rust / Python Fallback)';
    }

    public function isConfigured(): bool
    {
        return is_file($this->binaryPath);
    }

    public function analyzeLayout(string $imagePath, string $language, string $entryType): array
    {
        $info = @getimagesize($imagePath);
        if (!$info || $info[1] <= 0) {
            return ['layout_type' => 'single', 'confidence' => 0.3, 'split_ratio' => 0.5];
        }
        $ratio = $info[0] / $info[1];
        if ($ratio >= 1.28) {
            return [
                'layout_type' => 'double_lr',
                'confidence'  => 0.72,
                'split_ratio' => 0.5,
                'reasoning'   => 'Querformat-Seitenverhältnis (' . round($ratio, 2) . ') deutet auf Doppelseite hin.',
            ];
        }
        return [
            'layout_type' => 'single',
            'confidence'  => 0.55,
            'split_ratio' => 0.5,
            'reasoning'   => 'Hochformat-Seitenverhältnis (' . round($ratio, 2) . ').',
        ];
    }

    public function recognizePage(
        string $imagePath,
        string $language,
        string $entryType,
        string $layoutType,
        float $splitRatio = 0.5
    ): array {
        $modelMap = [
            'de_kurrent'    => 'kurrent',
            'de_suetterlin' => 'suetterlin',
            'pl'            => 'polish',
            'la'            => 'latin',
            'ru'            => 'cyrillic',
        ];
        $modelName = $modelMap[$language] ?? 'kurrent';

        if (!$this->isConfigured()) {
            return ['blocks' => $this->emptyPlaceholderBlocks($entryType, $layoutType, $splitRatio)];
        }

        $tmpOut = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'htr_v2_' . uniqid('', true) . '.json';
        $cmd = escapeshellarg($this->binaryPath)
            . ' process --image ' . escapeshellarg($imagePath)
            . ' --output ' . escapeshellarg($tmpOut)
            . ' --model-name ' . escapeshellarg($modelName)
            . ' 2>&1';
        @exec($cmd, $output, $code);

        if ($code === 0 && is_file($tmpOut)) {
            $json = json_decode((string) file_get_contents($tmpOut), true);
            @unlink($tmpOut);
            if (is_array($json) && !empty($json['lines'])) {
                $text = implode("\n", array_filter(array_map(
                    static fn($l) => trim((string) ($l['text'] ?? '')),
                    $json['lines']
                )));
                $lines = [];
                foreach ($json['lines'] as $i => $l) {
                    $lines[] = [
                        'sort_order' => $i,
                        'x'          => (float) ($l['x'] ?? 0.05),
                        'y'          => (float) ($l['y'] ?? (0.05 + $i * 0.05)),
                        'w'          => (float) ($l['w'] ?? 0.9),
                        'h'          => (float) ($l['h'] ?? 0.04),
                        'text'       => (string) ($l['text'] ?? ''),
                        'confidence' => (float) ($l['confidence'] ?? 0.5),
                    ];
                }
                return [
                    'blocks' => [[
                        'side'         => 'full',
                        'column_index' => 0,
                        'sort_order'   => 0,
                        'entry_type'   => $entryType,
                        'x'            => 0.03,
                        'y'            => 0.03,
                        'w'            => 0.94,
                        'h'            => 0.94,
                        'text'         => $text,
                        'confidence'   => 0.5,
                        'lines'        => $lines,
                        'entities'     => [],
                    ]],
                ];
            }
        }
        @unlink($tmpOut);

        return ['blocks' => $this->emptyPlaceholderBlocks($entryType, $layoutType, $splitRatio)];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function emptyPlaceholderBlocks(string $entryType, string $layoutType, float $splitRatio): array
    {
        if ($layoutType === 'double_lr') {
            return [
                [
                    'side' => 'left', 'column_index' => 0, 'sort_order' => 0, 'entry_type' => $entryType,
                    'x' => 0.02, 'y' => 0.05, 'w' => max(0.2, $splitRatio - 0.04), 'h' => 0.90,
                    'text' => '', 'confidence' => 0.0, 'lines' => [], 'entities' => [],
                ],
                [
                    'side' => 'right', 'column_index' => 1, 'sort_order' => 1, 'entry_type' => $entryType,
                    'x' => $splitRatio + 0.02, 'y' => 0.05, 'w' => max(0.2, 1.0 - $splitRatio - 0.04), 'h' => 0.90,
                    'text' => '', 'confidence' => 0.0, 'lines' => [], 'entities' => [],
                ],
            ];
        }
        return [[
            'side' => 'full', 'column_index' => 0, 'sort_order' => 0, 'entry_type' => $entryType,
            'x' => 0.03, 'y' => 0.05, 'w' => 0.94, 'h' => 0.90,
            'text' => '', 'confidence' => 0.0, 'lines' => [], 'entities' => [],
        ]];
    }
}
