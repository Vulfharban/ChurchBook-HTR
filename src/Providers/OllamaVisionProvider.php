<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Providers;

use Genea\ChurchBookHtr\Domain\EntryTypes;
use Genea\ChurchBookHtr\Domain\Languages;
use Genea\ChurchBookHtr\Domain\LayoutTypes;
use Genea\ChurchBookHtr\Services\HttpClient;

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
        $exampleSection = '';
        if ($examples !== []) {
            $lines = ["\nStil-Beispiele aus demselben Projekt (NICHT den Inhalt abschreiben, nur Schreibweise/Stil!):"];
            foreach (array_slice($examples, 0, 2) as $i => $ex) {
                $lines[] = 'Beispiel ' . ($i + 1) . ': ' . json_encode($ex['text'], JSON_UNESCAPED_UNICODE);
            }
            $exampleSection = "\n" . implode("\n", $lines) . "\n";
        }

        // Fast, compact mode for cropped single blocks (avoids JSON truncation on 7B local models).
        // Line splits and structured entities are extracted cleanly from the returned text.
        if ($layoutType === 'single') {
            $prompt = sprintf(
                'Transkribiere NUR die Handschrift in diesem Kirchenbuch-Ausschnitt zeilengetreu (Sprache/Schrift: %s, Eintragsart: %s). '
                . 'Behalte historische Schreibweisen bei (z. B. Xbr, dito, Gefattern, gebohren). '
                . 'Unleserliches Zeichen: [?], unsicheres Wort: Wort?, unleserliches Wort: ... . '
                . '%s'
                . 'Antworte AUSSCHLIESSLICH als JSON: {"text":"Zeile 1\\nZeile 2"}',
                Languages::label($language),
                EntryTypes::label($entryType),
                $exampleSection
            );
            $decoded = $this->callJson($imagePath, $prompt);
            $text = trim((string) ($decoded['text'] ?? ''));
            if ($text === '' && !empty($decoded['blocks'][0]['text'])) {
                $text = trim((string) $decoded['blocks'][0]['text']);
            }
            if ($text === '') {
                return ['blocks' => []];
            }
            $rawLines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $text) ?: [])));
            $n = max(1, count($rawLines));
            $step = 0.90 / $n;
            $linesOut = [];
            foreach ($rawLines as $i => $ln) {
                $linesOut[] = [
                    'sort_order' => $i,
                    'x'          => 0.02,
                    'y'          => 0.04 + $i * $step,
                    'w'          => 0.96,
                    'h'          => max(0.03, $step * 0.85),
                    'text'       => $ln,
                    'confidence' => 0.78,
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
                    'text'         => implode("\n", $rawLines),
                    'confidence'   => 0.78,
                    'lines'        => $linesOut,
                    'entities'     => [],
                ]],
            ];
        }

        $fieldHints = array_map(
            static fn(array $f): string => "{$f['entity_type']}(role={$f['role']}): {$f['label']}",
            EntryTypes::fieldsFor($entryType)
        );

        $prompt = sprintf(
            'Transkribiere dieses historische Kirchenbuch-Bild (Sprache/Schrift: %s, Eintragsart: %s, Layout: %s, split=%.2f). '
            . 'WICHTIG: Jeder Eintrag, der mit einem neuen Datum beginnt (z. B. "d. 7. Xbr", "d. 8. dito", "d. 4. Febr.", "Anno 1677"), ist ein EIGENER Block/Eintrag. '
            . 'Behalte historische Schreibweisen bei; markiere unleserliche Zeichen mit [?], unsichere Wörter mit Wort?, unleserliche Wörter mit ... . '
            . 'Antworte AUSSCHLIESSLICH als kompaktes JSON ohne Markdown: '
            . '{"blocks":[{"side":"full|left|right","x":0.0,"y":0.0,"w":0.45,"h":0.12,"text":"Zeile 1\\nZeile 2"}]}.',
            Languages::label($language),
            EntryTypes::label($entryType),
            LayoutTypes::label($layoutType),
            $splitRatio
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
            'stream'     => false,
            'keep_alive' => '30m',
            'options'    => ['temperature' => 0.1, 'num_predict' => 2048, 'num_ctx' => 4096],
        ];

        // Cloud models currently do not support structured outputs (format: "json")
        if (!$this->isCloud()) {
            $payload['format'] = 'json';
        }

        $headers = [];
        if ($this->isCloud() && $this->apiKey !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->apiKey;
        }

        $res = HttpClient::postJson(
            $this->baseUrl . '/api/chat',
            (string) json_encode($payload, JSON_UNESCAPED_UNICODE),
            $headers,
            120
        );
        if ($res['error'] !== '') {
            throw new \RuntimeException('Ollama nicht erreichbar: ' . $res['error']);
        }
        if ($res['status'] >= 400) {
            throw new \RuntimeException('Ollama HTTP ' . $res['status'] . ': ' . mb_substr($res['body'], 0, 260));
        }

        $resp = json_decode($res['body'], true);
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
