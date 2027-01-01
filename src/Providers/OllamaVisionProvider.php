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
        $contextText = '';
        $fewShots = [];
        foreach ($examples as $ex) {
            if (!empty($ex['is_partial_context']) && trim((string) ($ex['text'] ?? '')) !== '') {
                $contextText = trim((string) $ex['text']);
            } else {
                $fewShots[] = $ex;
            }
        }

        $exampleSection = '';
        if ($contextText !== '') {
            $exampleSection .= "\nBEREITS ERKANNTER KONTEXT DIESES BLOCKS (nur unleserlich markierte Stellen wie [?], [??], ..., Wort? prüfen & ergänzen — alle bereits lesbaren Wörter exakt beibehalten!):\n"
                . json_encode(mb_substr($contextText, 0, 600), JSON_UNESCAPED_UNICODE) . "\n";
        }
        if ($fewShots !== []) {
            // Keep compact for local 7B models (num_ctx=4096 holds ~1500-2200 vision tokens)
            $maxEx = $contextText !== '' ? 1 : ($layoutType === 'single' ? 2 : 3);
            $lines = ["\nBEISPIELE vorangegangener geprüfter Transkriptionen desselben Projekts (Stil, Abbreviaturen & Schreibweisen lernen — KEINE fremden Namen/Daten übernehmen!):"];
            foreach (array_slice($fewShots, 0, $maxEx) as $i => $ex) {
                $lines[] = 'Beispiel ' . ($i + 1) . ': ' . json_encode(mb_substr((string) ($ex['text'] ?? ''), 0, 320), JSON_UNESCAPED_UNICODE);
            }
            $exampleSection .= "\n" . implode("\n", $lines) . "\n";
        }

        $glyphRules = 'STRENGE VORGEHENSWEISE: '
            . '1) Transkribiere ZUERST streng glyphenweise, Buchstabe für Buchstabe! '
            . '2) Wenn ein Name oder Wort unklar ist, NICHT nach Plausibilität raten, sondern unsichere Zeichen mit [?] (mehrere: [??]) markieren oder alternative Lesarten in eckigen Klammern als [oder: ...] angeben. '
            . '3) Wenn eine Zeile nur sehr kurz ist (z. B. nur ein Datum wie "d 29. dito."), gib AUSSCHLIESSLICH diesen kurzen Text zurück — erfinde NIEMALS Namen oder weitere Wörter hinzu! '
            . '4) ACHTUNG: Es kann lateinische Schrift (Antiqua, oft bei Monatsnamen, Formeln oder Eigennamen) direkt mit deutscher Kurrentschrift vermischt sein! '
            . '5) GEMINATIONSSTRICH / NASALSTRICH: Ein horizontaler Querstrich über dem Buchstaben m oder n bedeutet, dass der Buchstabe DOPPELT geschrieben ist (m̄ = mm, n̄ = nn, z. B. Pom̄erenings → Pommerenings). '
            . '6) GEBOHREN vs. GETAUFT: Verwechsle NIEMALS "gebohren"/"geb." (Geburt) mit "getauft"/"getaufft"/"get." (Taufe)! Die Abkürzung "get." steht in Kirchenbüchern immer für "getauft". '
            . '7) HISTORISCHES ÿ: Die Schreibweise "ij" am Wortende (z. B. in Martij, Maij, Junij, Julij) steht für das y mit zwei Punkten (ÿ) — gib es direkt als ÿ aus (z. B. Martÿ, Maÿ, Junÿ, Julÿ). '
            . '8) KIRCHENBUCH-LATEIN & KÜRZUNGSZEICHEN: Eine "9"-ähnliche Endung bedeutet "-us" (Georg9 = Georgius, huj9 = hujus, 17ej9d. = 17. ejusdem). "l:" ist ein Abkürzungszeichen (9brl: = 9br. = November). Ein Überstrich über 3-stelligen Jahreszahlen ersetzt die Tausenderstelle (758 = 1758). Typische Wendungen: eodem die (selber Tag), ejusd./ejd./huj. (selber Monat), domi (Haustaufe), ob mortis periculum (Nottaufe), posthumus/a, N.N., vacat, rel.vid. Symbole: * (geb.), ~ (get.), †/+ (gest.), *†/†* (Totgeburt / am Geburtstag gest.), (*) (unehelich). '
            . '9) Erstelle erst IM ANSCHLUSS im Feld "summary" eine kurze kontextbasierte Zusammenfassung des Eintrags (Wer, Wann, Eltern, Ort, Paten — getrennt von der strengen Transkription!). ';

        $scriptHint = match ($language) {
            'de_kurrent_la'    => 'SPRACHMIX DEUTSCH (KURRENT) + LATEIN: Fließtext in deutscher Kurrent, Monatsnamen/Formeln/Vornamen oft in lateinischer Antiqua. Lateinische Abkürzungen exakt beibehalten. ',
            'de_suetterlin_la' => 'SPRACHMIX DEUTSCH (SÜTTERLIN) + LATEIN: Fließtext in Sütterlin, Monatsnamen/Formeln/Eigennamen oft in lateinischer Antiqua. Lateinische Abkürzungen exakt beibehalten. ',
            'pl_la'            => 'SPRACHMIX POLNISCH + LATEIN: Polnische Diakritika (ą ć ę ł ń ó ś ź ż) exakt erhalten — nicht eindeutschen! Lateinische Formeln/Abkürzungen exakt beibehalten. ',
            'pl'               => 'POLNISCH: Diakritika (ą ć ę ł ń ó ś ź ż) exakt erhalten — nicht eindeutschen! ',
            default            => '',
        };

        $entryHint = match ($entryType) {
            'heirat'       => 'Fokus Heirat (nicht alle Angaben sind immer vorhanden; variable Reihenfolge): Heiratsdatum (copulirt/cop./getraut/despons.), Heiratsort, Bräutigam & Braut (sponsus/sponsa, ggf. Geburtsdatum/-ort), Beruf/Stand, Eltern der Brautleute (fil./filia, rel./viduus/vidua, Herkunft, Alter, Datum), Trauzeugen/Testes (test., Alter, Beruf, Herkunft). WICHTIG: "Zeugen"/"Testes"/"Trauzeugen" sind Rollen-Schlüsselwörter (KEINE Personennamen).',
            'beerdigung'   => 'Fokus Beerdigung (je nach Alter sehr unterschiedlich; variable Reihenfolge): Sterbe- & Begräbnisdatum (gestorben/obiit/def./begraben/sep./sepult.), Verstorbene/r, angegebenes Alter (alt/aet./ann./inf.), Beruf/Stand, Herkunft/Geburtsort, Eltern mit Herkunft (fil./filia/prol.), Ehepartner/Witwe(r) (ux./mar./vid./vidua/viduus/rel.), Zeugen (test.). WICHTIG: "Zeugen"/"Testes" sind Rollen-Schlüsselwörter (KEINE Personennamen).',
            'konfirmation' => 'Fokus Konfirmation: Konfirmationsdatum (konfirmiert/confirmirt/conf.), Konfirmand/in, Vater (fil./filia), Alter (aet./ann.), Ort.',
            'allegata'     => 'Fokus Allegata (Ehe-Beilagen): Dokumentdatum, Bräutigam & Braut, Herkunft, Zeugen (test.), amtliche Vermerke (oft Kurrent + Latein gemischt).',
            default        => 'Fokus Taufe: Geburts- & Taufdatum (gebohren/geb./nat. vs. getaufft/getauft/get./bapt./dito — NICHT vertauschen!), Täufling, Eltern (pat./mat./fil./filia), Beruf, Ort, Taufpaten (patr./compatr.) und ggf. Zeugen (test.). WICHTIG: "Paten", "Pathen", "Gefattern", "Gevattern", "Zeugen", "Testes" sind Rollen-Schlüsselwörter (KEINE Personennamen!) — die tatsächlichen Namen folgen erst danach.',
        };
        $entryHint = $scriptHint . $entryHint;

        // Fast, compact mode for cropped single blocks (avoids JSON truncation on 7B local models).
        // Line splits and structured entities are extracted cleanly from the returned text.
        if ($layoutType === 'single') {
            $prompt = sprintf(
                'Transkribiere die Handschrift in diesem Kirchenbuch-Ausschnitt (Sprache/Schrift: %s, Eintragsart: %s). '
                . '%s %s '
                . 'Behalte historische Schreibweisen bei (z. B. Xbr, dito, Gefattern, gebohren). '
                . '%s'
                . 'Antworte AUSSCHLIESSLICH als JSON: {"text":"Zeile 1\\nZeile 2","summary":"Kurze kontextbasierte Zusammenfassung"}',
                Languages::label($language),
                EntryTypes::label($entryType),
                $glyphRules,
                $entryHint,
                $exampleSection
            );
            $decoded = $this->callJson($imagePath, $prompt);
            $text = trim((string) ($decoded['text'] ?? ''));
            if ($text === '' && !empty($decoded['blocks'][0]['text'])) {
                $text = trim((string) $decoded['blocks'][0]['text']);
            }
            if ($text === '' && !empty($decoded['transcription']) && is_string($decoded['transcription'])) {
                $text = trim($decoded['transcription']);
            }
            if ($text === '' && !empty($decoded['lines']) && is_array($decoded['lines'])) {
                $tmpLines = [];
                foreach ($decoded['lines'] as $lv) {
                    if (is_string($lv) && trim($lv) !== '') {
                        $tmpLines[] = trim($lv);
                    } elseif (is_array($lv) && !empty($lv['text'])) {
                        $tmpLines[] = trim((string) $lv['text']);
                    }
                }
                $text = implode("\n", $tmpLines);
            }
            $summary = trim((string) ($decoded['summary'] ?? ($decoded['blocks'][0]['summary'] ?? '')));
            if ($text === '') {
                return ['blocks' => []];
            }
            // Normalize historical Latin word-final "ij" ligature to "ÿ" in recognized text (e.g. Martij -> Martÿ, Maij -> Maiÿ)
            $text = (string) preg_replace('/ij\b/u', 'ÿ', $text);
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
                    'summary'      => $summary,
                    'confidence'   => 0.78,
                    'lines'        => $linesOut,
                    'entities'     => [],
                ]],
            ];
        }

        $prompt = sprintf(
            'Transkribiere dieses historische Kirchenbuch-Bild (Sprache/Schrift: %s, Eintragsart: %s, Layout: %s, split=%.2f). '
            . '%s %s '
            . 'WICHTIG: Jeder Eintrag, der mit einem neuen Datum beginnt (z. B. "d. 7. Xbr", "d. 8. dito", "d. 4. Febr.", "Anno 1677"), ist ein EIGENER Block/Eintrag. '
            . '%s'
            . 'Antworte AUSSCHLIESSLICH als kompaktes JSON ohne Markdown: '
            . '{"blocks":[{"side":"full|left|right","x":0.0,"y":0.0,"w":0.45,"h":0.12,"text":"Zeile 1\\nZeile 2","summary":"Kurze Zusammenfassung"}]}.',
            Languages::label($language),
            EntryTypes::label($entryType),
            LayoutTypes::label($layoutType),
            $splitRatio,
            $glyphRules,
            $entryHint,
            $exampleSection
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
            'think'      => false,
            'keep_alive' => '30m',
            'options'    => [
                'temperature'    => 0.1,
                'num_predict'    => 768,
                'num_ctx'        => 4096,
                'repeat_penalty' => 1.18,
                'repeat_last_n'  => 64,
            ],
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
        if ($content === '' && !empty($resp['message']['thinking'])) {
            throw new \RuntimeException('Ollama (' . $this->model . ') hat alle Tokens im Thinking-Modus verbraucht und keinen Text ausgegeben (done_reason=' . (string) ($resp['done_reason'] ?? '-') . ').');
        }
        if ($content === '') {
            throw new \RuntimeException('Ollama (' . $this->model . ') lieferte eine leere Antwort (done_reason=' . (string) ($resp['done_reason'] ?? '-') . ').');
        }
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
            // Recover from truncated single-text JSON caused by token repetition loops (e.g. "[??] [??] ...")
            if (preg_match('/"text"\s*:\s*"((?:[^"\\\\]|\\\\.)*)/s', $content, $tm)) {
                $rawJsonStr = json_decode('"' . $tm[1] . '"', true);
                $recovered = is_string($rawJsonStr) ? $rawJsonStr : stripcslashes($tm[1]);
                $recovered = (string) preg_replace('/(?:\[\?{1,2}\]\s*){3,}/', '[??] ', $recovered);
                $decoded = ['text' => trim($recovered), 'summary' => ''];
            }
        }
        if (!is_array($decoded)) {
            throw new \RuntimeException('Ollama lieferte kein gültiges JSON zurück: ' . mb_substr($content, 0, 200));
        }
        // Collapse excessive [??] repetition even inside valid JSON responses
        if (isset($decoded['text']) && is_string($decoded['text'])) {
            $decoded['text'] = trim((string) preg_replace('/(?:\[\?{1,2}\]\s*){3,}/', '[??] ', $decoded['text']));
        }
        return $decoded;
    }
}
