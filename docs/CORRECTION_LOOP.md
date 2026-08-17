# Zeilen-/Wort-Korrektur-Loop (Active Learning)

Stand: 16.08.2026

Der HTR-Editor liefert nicht nur Transkripte für GEDCOM, sondern füttert
gleichzeitig das **Skriptspezifische Fine-Tuning** des HTR-Modells. Jede
Zeile, die ein Nutzer im Editor prüft, wird (opt-in) als Trainingsbeispiel
gespeichert – aus dem **Original-Scan** ausgeschnitten und **deskewed**,
identisch zur Pipeline der Rust-Engine.

## Datenfluss

```
Scan (Original)                        Editor                        Training
─────────────                          ──────                        ────────
htr-engine.exe                         Zeile korrigieren/            train_script_model.py
  │  bbox + baseline +                  bestätigen/ablehnen             │  load_dataset()
  │  words + original_text              Wort per Doppelklick            │  Filter: status
  ▼  (JSON)                             markieren/korrigieren           │    verified/corrected
training/datasets/<skript>/             │                               │  Dedupe: source_hash
  images/*.png   ◄── Server-Crop ───────┘  └── POST SaveLineCorrections  │  (neuestes Label)
  labels/*.json  ◄── (crop+deskew+
                        Label+Status)   (LineCorrectionService)         ▼
                                                              checkpoints/<skript>/best/
```

## Zeilen-Status (Qualitätsstufen)

| Status       | Bedeutung                                      | Training  |
|--------------|------------------------------------------------|-----------|
| `unverified` | Noch nicht geprüft (Default)                   | nicht     |
| `verified`   | HTR-Ergebnis übernommen, korrekt               | ja        |
| `corrected`  | Text wurde manuell korrigiert                  | ja        |
| `rejected`   | Falsche Zeilensegmentierung / Rauschen         | nein      |

Regeln:

* Textabweichung vom rohen HTR-Output ⇒ Zeile wird automatisch `corrected`.
* `rejected` gewinnt über allem (Label ohne Bild → fällt aus dem Training).
* `verified` auf eine geänderte Zeile wird automatisch zu `corrected`
  (man kann keine *geänderte* Zeile als "HTR war korrekt" markieren).

## Wort-Korrektur

* `words[]` im JSON: **deterministische** Spaltenprojektion (Rust),
  Koordinaten **zeilenlokal** im deskewed Crop (nicht im Original!).
* Index-Bindung: `words[i]` ↔ Token `i` des Zeilentextes.
* Einzelwort-Korrektur (Doppelklick auf Chip) ändert nur dieses Token und
  speichert den Diff `{index, from, to}` relativ zum **rohen** HTR-Output.

## Deskew-Parameter (MÜSSEN synchron bleiben)

`rust_engine/src/deskew.rs` ⇄ `Services/LineCorrectionService.php`:

* Schwellwert: `|winkel| < 0.3°` → keine Rotation
* Winkel: Kleinstquadrate über Baseline-Punkte, positiv = fallend (Y nach unten)
* Rotation mit **negiertem Winkel** (θ = −angle): die Zeilenneigung muss
  sich aufheben, nicht addieren. Regressions-Tests:
  `deskew::tests::deskew_levels_a_falling_line` (Rust) +
  `tests/smoke_line_correction.php` (PHP)
* Drehung um **linke obere Ecke** des Crops, Canvas-Ausdehnung
  `margin = max(|cos|·h + |sin|·w, 4)`, bilinear, Weiß (255,255,255)
* Pixel-Cache in PHP: nur pro GD-Image gültig → wird an jeder
  Bild-Grenze geleert (sonst falsche Pixel durch Koordinatenkollision)
* Ink-Auto-Crop: Kanal < 245 = Tinte

## Dedupe & Konflikte

* `source_hash = sha256(basename|filesize, bbox auf 4px-Gitter gerundet)`
* Gleiche Zeile erneut gesendet (Rank-Modell, neuestes gewinnt):
  * `rejected` + neu `verified/corrected` → neu anlegen (Un-Reject)
  * neuer Rank ≥ bestehender Rank → Label aktualisieren
    (`unverified→verified`, `verified→corrected`, `corrected→corrected`)
  * sonst → überspringen (schwächerer Status, kein Churn)

## Pfade (serverabhängig, in den Modul-Einstellungen)

| Preference        | Default                                              |
|-------------------|------------------------------------------------------|
| `scan_base_dir`   | `C:/webtrees_scans`                                  |
| `scan_input_dir`  | `{base}/input`                                       |
| `scan_output_dir` | `{base}/output`                                      |
| `rust_engine_bin` | `C:/Dev/rust/webtrees_htr_plugin/rust_engine/target/debug/htr-engine.exe` |

## API

`POST /module/htr/SaveLineCorrections` (JSON):

```json
{
  "filename": "scan_123.jpg",
  "script_type": "kurrent",
  "lines": [
    {
      "bbox": {"x": 10.0, "y": 20.0, "w": 500.0, "h": 25.0},
      "baseline": [[10, 32], [510, 30]],
      "original_text": "N´┐¢ werde",
      "corrected_text": "Nächste werde",
      "status": "corrected",
      "word_corrections": [{"index": 0, "from": "N´┐¢", "to": "Nächste"}]
    }
  ]
}
```

Antwort: `summary {created, updated, skipped, rejected, errors}` +
`results[]` + `dataset_stats` (inkl. Trigger-Schwelle für Fine-Tuning).

## Editor-UI (Training-Modus)

* Pro Zeile: `✔` bestätigen / `✖` ablehnen / `🗄`-Badge wenn bereits im Datensatz
* Wort-Chips unter der Zeile: Klick = Markierung (Box auf dem Scan),
  Doppelklick = Wort korrigieren
* Toolbar: `✅ Alle bestätigen` (Bulk) + `🗄 Zum Training` (Batch-Upload)
* Stats-Leiste: offen / bestätigt / korrigiert / abgelehnt / im Datensatz

## Training

`load_dataset()` akzeptiert nur `verified`/`corrected` (Legacy-Labels ohne
`status` werden akzeptiert), dedupliziert per `source_hash` (neuestes Label
gewinnt) und loggt die Ausfall-Statistik.
