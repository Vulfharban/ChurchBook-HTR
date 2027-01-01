<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Providers;

use Genea\ChurchBookHtr\Domain\EntryTypes;
use Genea\ChurchBookHtr\Domain\Languages;
use Genea\ChurchBookHtr\Domain\LayoutTypes;
use Genea\ChurchBookHtr\Services\HttpClient;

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
                . json_encode(mb_substr($contextText, 0, 800), JSON_UNESCAPED_UNICODE) . "\n";
        }
        if ($fewShots !== []) {
            $lines = ["\nBEISPIELE vorangegangener geprüfter Transkriptionen desselben Projekts (Lerne Stil, Abbreviaturen & Schreibweisen — KEINE fremden Namen/Daten übernehmen!):"];
            foreach (array_slice($fewShots, 0, 3) as $i => $ex) {
                $lines[] = 'Beispiel ' . ($i + 1) . ': ' . json_encode($ex['text'], JSON_UNESCAPED_UNICODE);
                if (!empty($ex['entities'])) {
                    $lines[] = 'Entitäten ' . ($i + 1) . ': ' . json_encode($ex['entities'], JSON_UNESCAPED_UNICODE);
                }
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

        $prompt = sprintf(
            'Transkribiere dieses historische Kirchenbuch-Bild (Sprache/Schrift: %s, Eintragsart: %s, Layout: %s, Trennlinie bei x=%.2f). '
            . '%s %s '
            . 'Teile die Seite in einzelne Eintrags-Blöcke (je 1 Eintrag = 1 Block) und Zeilen mit normalisierten Koordinaten (0.0..1.0). '
            . 'Erkenne für jeden Block neben dem Volltext und der Zusammenfassung auch Entitäten (%s) sowie das Wort für die Eintragsart (entity_type="entry_type"). %s'
            . 'Antworte AUSSCHLIESSLICH als JSON: '
            . '{"blocks":[{"side":"full|left|right","column_index":0,"sort_order":0,"entry_type":"%s","x":0.0,"y":0.0,"w":1.0,"h":0.2,"text":"...","summary":"Kurze kontextbasierte Zusammenfassung","confidence":0.85,'
            . '"lines":[{"sort_order":0,"x":0.0,"y":0.0,"w":1.0,"h":0.04,"text":"...","confidence":0.85}],'
            . '"entities":[{"entity_type":"person|date|entry_type|place|occupation|godparent|witness|note","role":"child|father|mother|birth|baptism|godparent|...","value":"...","normalized_value":""}]}]}.',
            Languages::label($language),
            EntryTypes::label($entryType),
            LayoutTypes::label($layoutType),
            $splitRatio,
            $glyphRules,
            $entryHint,
            implode(', ', $fieldHints),
            $exampleSection,
            $entryType
        );

        $decoded = $this->callJson($imagePath, $prompt);
        $blocks = is_array($decoded['blocks'] ?? null) ? $decoded['blocks'] : [];
        foreach ($blocks as &$blk) {
            if (isset($blk['text']) && is_string($blk['text'])) {
                $blk['text'] = (string) preg_replace('/ij\b/u', 'ÿ', $blk['text']);
            }
            if (isset($blk['lines']) && is_array($blk['lines'])) {
                foreach ($blk['lines'] as &$ln) {
                    if (isset($ln['text']) && is_string($ln['text'])) {
                        $ln['text'] = (string) preg_replace('/ij\b/u', 'ÿ', $ln['text']);
                    }
                }
                unset($ln);
            }
        }
        unset($blk);
        return ['blocks' => $blocks];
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

        $res = HttpClient::postJson($url, (string) json_encode($payload, JSON_UNESCAPED_UNICODE), [], 90);
        if ($res['error'] !== '') {
            throw new \RuntimeException('Gemini Netzwerkfehler: ' . $res['error']);
        }
        if ($res['status'] >= 400) {
            throw new \RuntimeException('Gemini API-Fehler HTTP ' . $res['status'] . ': ' . mb_substr($res['body'], 0, 300));
        }

        $resp = json_decode($res['body'], true);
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
