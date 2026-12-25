<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Providers;

/**
 * Fallback provider wrapping the local Rust engine (rust_engine/target/release/htr-engine).
 * Note: `htr-engine process` writes JSON to STDOUT and diagnostic logs to STDERR.
 */
final class LocalRustPythonProvider implements HtrProviderInterface
{
    private string $binaryPath;
    private string $defaultModel;
    /** @var array<string, string> */
    private array $modelOverrides;

    /**
     * @param array<string, string> $modelOverrides Optional per-language model names
     */
    public function __construct(
        string $pluginRoot,
        string $defaultModel = 'webtrees-htr-base-v1',
        array $modelOverrides = []
    ) {
        $exe = DIRECTORY_SEPARATOR === '\\' ? 'htr-engine.exe' : 'htr-engine';
        $this->binaryPath = $pluginRoot . '/rust_engine/target/release/' . $exe;
        $this->defaultModel = trim($defaultModel) !== '' ? trim($defaultModel) : 'webtrees-htr-base-v1';
        $this->modelOverrides = $modelOverrides;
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
        float $splitRatio = 0.5,
        array $examples = []
    ): array {
        $modelName = $this->modelOverrides[$language] ?? $this->defaultModel;

        if (!$this->isConfigured()) {
            throw new \RuntimeException('Lokale Rust-Engine nicht gefunden: ' . $this->binaryPath);
        }

        $imgSize = @getimagesize($imagePath);
        $imgW = ($imgSize && ($imgSize[0] ?? 0) > 0) ? (float) $imgSize[0] : 1.0;
        $imgH = ($imgSize && ($imgSize[1] ?? 0) > 0) ? (float) $imgSize[1] : 1.0;

        $cmd = escapeshellarg($this->binaryPath)
            . ' process --image ' . escapeshellarg($imagePath)
            . ' --model-name ' . escapeshellarg($modelName)
            . ' --format json';

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'], // stdout: JSON
            2 => ['pipe', 'w'], // stderr: logs
        ];
        $proc = @proc_open($cmd, $descriptors, $pipes, dirname($this->binaryPath));
        if (!is_resource($proc)) {
            throw new \RuntimeException('htr-engine konnte nicht gestartet werden.');
        }
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        if ($code !== 0) {
            throw new \RuntimeException('htr-engine Fehler (Exit ' . $code . '): ' . mb_substr(trim($stderr ?: $stdout), 0, 260));
        }

        // Parse JSON strictly from stdout (fall back to first '{' if anything preceded it)
        $jsonStr = trim($stdout);
        $bracePos = strpos($jsonStr, '{');
        if ($bracePos !== false && $bracePos > 0) {
            $jsonStr = substr($jsonStr, $bracePos);
        }
        $json = json_decode($jsonStr, true);
        if (!is_array($json)) {
            throw new \RuntimeException('htr-engine lieferte kein gültiges JSON: ' . mb_substr($stdout, 0, 200));
        }

        $rawLines = $json['lines'] ?? [];
        if (!is_array($rawLines) || $rawLines === []) {
            return ['blocks' => []];
        }

        $lines = [];
        $texts = [];
        foreach ($rawLines as $i => $l) {
            if (!is_array($l)) {
                continue;
            }
            $bbox = $l['bbox'] ?? null;
            if (is_array($bbox) && count($bbox) === 4) {
                $x = max(0.0, min(1.0, ((float) $bbox[0]) / $imgW));
                $y = max(0.0, min(1.0, ((float) $bbox[1]) / $imgH));
                $w = max(0.01, min(1.0 - $x, ((float) $bbox[2]) / $imgW));
                $h = max(0.01, min(1.0 - $y, ((float) $bbox[3]) / $imgH));
            } else {
                $x = max(0.0, min(1.0, (float) ($l['x'] ?? 0.02)));
                $y = max(0.0, min(1.0, (float) ($l['y'] ?? (0.04 + $i * 0.08))));
                $w = max(0.01, min(1.0, (float) ($l['w'] ?? 0.96)));
                $h = max(0.01, min(1.0, (float) ($l['h'] ?? 0.06)));
            }
            $lineText = trim((string) ($l['text'] ?? ''));
            if ($lineText !== '') {
                $texts[] = $lineText;
            }
            $lines[] = [
                'sort_order' => $i,
                'x'          => $x,
                'y'          => $y,
                'w'          => $w,
                'h'          => $h,
                'text'       => $lineText,
                'confidence' => (float) ($l['confidence'] ?? 0.5),
            ];
        }

        return [
            'blocks' => [[
                'side'         => 'full',
                'column_index' => 0,
                'sort_order'   => 0,
                'entry_type'   => $entryType,
                'x'            => 0.0,
                'y'            => 0.0,
                'w'            => 1.0,
                'h'            => 1.0,
                'text'         => implode("\n", $texts),
                'confidence'   => 0.5,
                'lines'        => $lines,
                'entities'     => [],
            ]],
        ];
    }
}
