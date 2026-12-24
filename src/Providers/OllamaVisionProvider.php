<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Providers;

use Genea\ChurchBookHtr\Domain\EntryTypes;
use Genea\ChurchBookHtr\Domain\Languages;
use Genea\ChurchBookHtr\Domain\LayoutTypes;

/**
 * Ollama Vision LLM provider.
 * Supports both:
 * - Local Ollama server (http://localhost:11434, no API key needed)
 * - Ollama Cloud API (https://ollama.com, Bearer API key required)
 */
final class OllamaVisionProvider implements HtrProviderInterface
{
    private string $baseUrl;
    private string $model;
    private string $apiKey;

    public function __construct(string $baseUrl = 'http://localhost:11434', string $model = 'gemma4:31b', string $apiKey = '')
    {
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->model   = trim($model);
        $this->apiKey  = trim($apiKey);
    }

    public function id(): string
    {
        return 'ollama';
    }

    public function label(): string
    {
        return $this->isCloud() ? 'Ollama Cloud Vision (' . $this->model . ')' : 'Ollama Vision (lokal)';
    }

    public function isCloud(): bool
    {
        return str_contains(strtolower($this->baseUrl), 'ollama.com') || str_ends_with(strtolower($this->model), ':cloud');
    }

    public function isConfigured(): bool
    {
        if ($this->baseUrl === '' || $this->model === '') {
            return false;
        }
        if (str_contains(strtolower($this->baseUrl), 'ollama.com') && $this->apiKey === '') {
            return false;
        }
        return true;
    }

    public function analyzeLayout(string $imagePath, string $language, string $entryType): array
    {
        $prompt = sprintf(
            'Analysiere das Seitenlayout dieses historischen Kirchenbuch-Scans (Sprache: %s, Eintragsart: %s). '
            . 'Antworte AUSSCHLIESSLICH als gültiges JSON ohne Markdown: '
            . '{"layout_type":"single|double_lr|two_col|blocks|free","confidence":0.0,"split_ratio":0.5,"reasoning":"kurz"}. '
            . 'double_lr = Doppelseite (linke & rechte Buchseite). two_col = 2 Spalten je Seite. blocks = Blöcke nebeneinander. free = unstrukturiert.',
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
            'reasoning'   => (string) ($decoded['reasoning'] ?? ''),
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
        $fieldHints = array_map(
            static fn(array $f): string => "{$f['entity_type']}(role={$f['role']}): {$f['label']}",
            EntryTypes::fieldsFor($entryType)
        );

        $exampleSection = '';
        if ($examples !== []) {
            $lines = ["\nBEISPIELE bereits korrigierter Einträge aus demselben Projekt (nutze diesen Stil & Schreibweisen als Orientierung, übernimm KEINE fremden Namen/Daten aus den Beispielen!):"];
            foreach ($examples as $i => $ex) {
                $lines[] = 'Beispiel ' . ($i + 1) . ': ' . json_encode($ex['text'], JSON_UNESCAPED_UNICODE);
                if (!empty($ex['entities'])) {
                    $lines[] = 'Entitäten ' . ($i + 1) . ': ' . json_encode($ex['entities'], JSON_UNESCAPED_UNICODE);
                }
            }
            $exampleSection = "\n" . implode("\n", $lines) . "\n";
        }

        $prompt = sprintf(
            'Transkribiere dieses historische Kirchenbuch-Bild (Sprache/Schrift: %s, Eintragsart: %s, Layout: %s, split=%.2f). '
            . 'Behalte historische Schreibweisen bei; markiere unleserliche Zeichen mit [?], unsichere Wörter mit Wort?, unleserliche Wörter mit ... . '
            . 'Erkenne für jeden Block neben dem zeilenweisen Volltext auch strukturierte Entitäten (%s) sowie das Wort für die Eintragsart (entity_type="entry_type"). %s'
            . 'Antworte AUSSCHLIESSLICH als gültiges JSON ohne Markdown: '
            . '{"blocks":[{"side":"full|left|right","column_index":0,"sort_order":0,"entry_type":"%s","x":0.0,"y":0.0,"w":1.0,"h":1.0,"text":"Zeile 1\\nZeile 2","confidence":0.85,'
            . '"lines":[{"sort_order":0,"x":0.02,"y":0.05,"w":0.96,"h":0.15,"text":"...","confidence":0.85}],'
            . '"entities":[{"entity_type":"person|date|entry_type|place|occupation|godparent|witness|note","role":"child|father|mother|birth|baptism|godparent|event|...","value":"...","normalized_value":""}]}]}.',
            Languages::label($language),
            EntryTypes::label($entryType),
            LayoutTypes::label($layoutType),
            $splitRatio,
            implode(', ', $fieldHints),
            $exampleSection,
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
            'model'    => $this->model,
            'messages' => [[
                'role'    => 'user',
                'content' => $prompt,
                'images'  => [base64_encode((string) file_get_contents($imagePath))],
            ]],
            'stream'   => false,
            'options'  => ['temperature' => 0.1],
        ];

        // Cloud models currently do not support structured outputs (format: "json")
        if (!$this->isCloud()) {
            $payload['format'] = 'json';
        }

        $headers = ['Content-Type: application/json'];
        if ($this->isCloud() && $this->apiKey !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->apiKey;
        }

        $opts = [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 120,
        ];
        if (defined('CURLSSLOPT_NATIVE_CA')) {
            $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        } elseif (!ini_get('curl.cainfo') && !ini_get('openssl.cafile')) {
            foreach ([
                'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
                'C:\\xampp\\php\\extras\\ssl\\cacert.pem',
                '/etc/ssl/certs/ca-certificates.crt',
            ] as $ca) {
                if (is_file($ca)) {
                    $opts[CURLOPT_CAINFO] = $ca;
                    break;
                }
            }
        }

        $ch = curl_init($this->baseUrl . '/api/chat');
        curl_setopt_array($ch, $opts);
        $raw  = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($raw === false || $err !== '') {
            throw new \RuntimeException('Ollama nicht erreichbar: ' . $err);
        }
        if ($code >= 400) {
            throw new \RuntimeException('Ollama HTTP ' . $code . ': ' . mb_substr((string) $raw, 0, 260));
        }

        $resp = json_decode((string) $raw, true);
        $content = trim((string) ($resp['message']['content'] ?? ($resp['response'] ?? '')));
        if (str_starts_with($content, '```')) {
            $content = (string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $content);
        }
        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            $start = strpos($content, '{');
            $end = strrpos($content, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($content, $start, $end - $start + 1), true);
            }
        }
        if (!is_array($decoded)) {
            throw new \RuntimeException('Ollama lieferte kein gültiges JSON zurück: ' . mb_substr($content, 0, 200));
        }
        return $decoded;
    }
}
