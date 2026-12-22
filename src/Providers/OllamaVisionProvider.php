<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Providers;

use Genea\ChurchBookHtr\Domain\EntryTypes;
use Genea\ChurchBookHtr\Domain\Languages;
use Genea\ChurchBookHtr\Domain\LayoutTypes;

/**
 * Local Ollama Vision LLM provider (free, offline, e.g. qwen2.5vl / llama3.2-vision).
 */
final class OllamaVisionProvider implements HtrProviderInterface
{
    private string $baseUrl;
    private string $model;

    public function __construct(string $baseUrl = 'http://localhost:11434', string $model = 'qwen2.5vl')
    {
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->model   = trim($model);
    }

    public function id(): string
    {
        return 'ollama';
    }

    public function label(): string
    {
        return 'Ollama Vision (lokal & kostenlos)';
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->model !== '';
    }

    public function analyzeLayout(string $imagePath, string $language, string $entryType): array
    {
        $prompt = sprintf(
            'Analysiere das Seitenlayout (Sprache: %s, Eintragsart: %s). '
            . 'Antworte nur als JSON: {"layout_type":"single|double_lr|two_col|blocks|free","confidence":0.0,"split_ratio":0.5}.',
            Languages::label($language),
            EntryTypes::label($entryType)
        );
        $decoded = $this->callJson($imagePath, $prompt);
        $type = (string) ($decoded['layout_type'] ?? 'single');
        if (!LayoutTypes::isValid($type) || $type === 'auto') {
            $type = 'single';
        }
        return [
            'layout_type' => $type,
            'confidence'  => max(0.0, min(1.0, (float) ($decoded['confidence'] ?? 0.5))),
            'split_ratio' => max(0.2, min(0.8, (float) ($decoded['split_ratio'] ?? 0.5))),
        ];
    }

    public function recognizePage(
        string $imagePath,
        string $language,
        string $entryType,
        string $layoutType,
        float $splitRatio = 0.5
    ): array {
        $prompt = sprintf(
            'Transkribiere diesen Kirchenbuch-Scan (Sprache: %s, Eintragsart: %s, Layout: %s, split=%.2f). '
            . 'Antworte nur als JSON mit {"blocks":[{"side":"full|left|right","column_index":0,"sort_order":0,"entry_type":"%s","x":0,"y":0,"w":1,"h":0.2,"text":"...","confidence":0.7,"lines":[],"entities":[{"entity_type":"person|date|entry_type|place|occupation|godparent|witness","role":"...","value":"..."}]}]}.',
            Languages::label($language),
            EntryTypes::label($entryType),
            LayoutTypes::label($layoutType),
            $splitRatio,
            $entryType
        );
        $decoded = $this->callJson($imagePath, $prompt);
        return ['blocks' => is_array($decoded['blocks'] ?? null) ? $decoded['blocks'] : []];
    }

    /**
     * @return array<string, mixed>
     */
    private function callJson(string $imagePath, string $prompt): array
    {
        if (!is_file($imagePath)) {
            throw new \RuntimeException('Bilddatei nicht gefunden: ' . $imagePath);
        }
        $payload = [
            'model'  => $this->model,
            'prompt' => $prompt,
            'images' => [base64_encode((string) file_get_contents($imagePath))],
            'format' => 'json',
            'stream' => false,
        ];

        $ch = curl_init($this->baseUrl . '/api/generate');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 120,
        ]);
        $raw  = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $err !== '') {
            throw new \RuntimeException('Ollama nicht erreichbar: ' . $err);
        }
        if ($code >= 400) {
            throw new \RuntimeException('Ollama HTTP ' . $code . ': ' . mb_substr((string) $raw, 0, 200));
        }

        $resp = json_decode((string) $raw, true);
        $decoded = json_decode((string) ($resp['response'] ?? ''), true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Ollama lieferte kein gültiges JSON zurück.');
        }
        return $decoded;
    }
}
