<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Providers;

use Genea\ChurchBookHtr\Domain\EntryTypes;
use Genea\ChurchBookHtr\Domain\Languages;
use Genea\ChurchBookHtr\Domain\LayoutTypes;

/**
 * Google Gemini Vision API provider (supports free-tier API key).
 */
final class GeminiVisionProvider implements HtrProviderInterface
{
    private string $apiKey;
    private string $model;

    public function __construct(string $apiKey, string $model = 'gemini-2.0-flash')
    {
        $this->apiKey = trim($apiKey);
        $this->model  = trim($model) !== '' ? trim($model) : 'gemini-2.0-flash';
    }

    public function id(): string
    {
        return 'gemini';
    }

    public function label(): string
    {
        return 'Gemini Vision API (Free Tier)';
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    public function analyzeLayout(string $imagePath, string $language, string $entryType): array
    {
        $prompt = sprintf(
            'Analysiere das Seitenlayout dieses historischen Kirchenbuch-Scans (Sprache: %s, Eintragsart: %s). '
            . 'Antworte AUSSCHLIESSLICH als JSON: '
            . '{"layout_type":"single|double_lr|two_col|blocks|free","confidence":0.0,"split_ratio":0.5,"reasoning":"kurz"}. '
            . 'double_lr = Doppelseite (linke & rechte Buchseite). two_col = 2 Spalten je Seite. blocks = nebeneinanderliegende Blöcke. free = unstrukturiert/chaotisch.',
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
            $lines = ["\nBEISPIELE bereits korrigierter Einträge aus demselben Projekt (nur Stil & Schreibweisen übernehmen, KEINE fremden Namen/Daten!):"];
            foreach ($examples as $i => $ex) {
                $lines[] = 'Beispiel ' . ($i + 1) . ': ' . json_encode($ex['text'], JSON_UNESCAPED_UNICODE);
                if (!empty($ex['entities'])) {
                    $lines[] = 'Entitäten ' . ($i + 1) . ': ' . json_encode($ex['entities'], JSON_UNESCAPED_UNICODE);
                }
            }
            $exampleSection = "\n" . implode("\n", $lines) . "\n";
        }

        $prompt = sprintf(
            'Transkribiere dieses historische Kirchenbuch-Bild (Sprache/Schrift: %s, Eintragsart: %s, Layout: %s, Trennlinie bei x=%.2f). '
            . 'Teile die Seite in einzelne Eintrags-Blöcke (je 1 Eintrag = 1 Block) und Zeilen mit normalisierten Koordinaten (0.0..1.0). '
            . 'Erkenne für jeden Block neben dem Volltext auch Entitäten (%s) sowie das Wort für die Eintragsart (entity_type="entry_type"). %s'
            . 'Antworte AUSSCHLIESSLICH als JSON: '
            . '{"blocks":[{"side":"full|left|right","column_index":0,"sort_order":0,"entry_type":"%s","x":0.0,"y":0.0,"w":1.0,"h":0.2,"text":"...","confidence":0.85,'
            . '"lines":[{"sort_order":0,"x":0.0,"y":0.0,"w":1.0,"h":0.04,"text":"...","confidence":0.85}],'
            . '"entities":[{"entity_type":"person|date|entry_type|place|occupation|godparent|witness|note","role":"child|father|mother|birth|baptism|godparent|...","value":"...","normalized_value":""}]}]}.',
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
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Gemini API-Key ist nicht konfiguriert.');
        }
        if (!is_file($imagePath)) {
            throw new \RuntimeException('Bilddatei nicht gefunden: ' . $imagePath);
        }

        $mime = mime_content_type($imagePath) ?: 'image/jpeg';
        $b64  = base64_encode((string) file_get_contents($imagePath));
        $url  = 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($this->model)
            . ':generateContent?key='
            . rawurlencode($this->apiKey);

        $payload = [
            'contents' => [[
                'parts' => [
                    ['text' => $prompt],
                    ['inline_data' => ['mime_type' => $mime, 'data' => $b64]],
                ],
            ]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'temperature'      => 0.1,
            ],
        ];

        $opts = [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 90,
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

        $ch = curl_init($url);
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($raw === false || $err !== '') {
            throw new \RuntimeException('Gemini Netzwerkfehler: ' . $err);
        }
        if ($code >= 400) {
            throw new \RuntimeException('Gemini API-Fehler HTTP ' . $code . ': ' . mb_substr((string) $raw, 0, 300));
        }

        $resp = json_decode((string) $raw, true);
        $text = trim((string) ($resp['candidates'][0]['content']['parts'][0]['text'] ?? ''));
        if (str_starts_with($text, '```')) {
            $text = (string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text);
        }
        $decoded = json_decode($text, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Gemini lieferte kein gültiges JSON zurück.');
        }
        return $decoded;
    }
}
