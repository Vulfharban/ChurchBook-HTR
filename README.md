# ChurchBook HTR v2 (Webtrees Plugin)

Projektorientierte Handschriftenerkennung und Transkription historischer Kirchenbücher direkt in Webtrees — sauber neu aufgebaut (`2.0.0-alpha.1`). Der bisherige Altbestand liegt unverändert unter `_legacy/`.

## Kernkonzept

1. **Projekte** (z. B. *KB Plate*, *OFB Plate*) mit Standardwerten für:
   - **Sprache / Schrift:** `de_kurrent`, `de_suetterlin`, `pl`, `la`, `ru`
   - **Eintragsart:** `taufe` (MVP fertig), `allegata`, `heirat`, `beerdigung`, `konfirmation`
   - **Seitenlayout:** `auto`, `single`, `double_lr` (Doppelseite links/rechts), `two_col`, `blocks`, `free`
2. **Import & Layout-Analyse:** Automatische Erkennung; bei niedriger Konfidenz manuelle Auswahl inkl. verschiebbarer Trennlinie (Links/Rechts).
3. **Split-View-Editor:**
   - **Links:** Dokumentbild mit Block-Rahmen und Zeilen-Markierungen.
   - **Rechts:** Erkannter Text mit 3-Farben-Highlighting (**Person**, **Datum**, **Eintragsart**) sowie strukturierten Feldern (inkl. Ort, Beruf, Paten/Zeugen).
4. **Webtrees-Übernahme (MVP: Taufe):** Neue Person (`INDI`) anlegen oder direkt einer bestehenden Familie (`FAM`) als Kind (`CHIL`) hinzufügen.

## Datenbank (`htr_*` in der Webtrees-DB)

Alle Tabellen werden beim ersten Aufruf automatisch und idempotent über `src/Database/Migrations.php` angelegt:
- `htr_projects`, `htr_pages`, `htr_blocks`, `htr_lines`, `htr_entities`, `htr_imports`, `htr_settings`

## Provider-Kette

Konfigurierbar unter **Provider & API**:
1. **Gemini Vision API (Free Tier)** — stark bei schwierigen/chaotischen Seiten & Mehrsprachigkeit
2. **Ollama Vision (lokal & kostenlos)** — offline nutzbar (z. B. `qwen2.5vl`)
3. **Lokal (Rust / Python Fallback)** — nutzt `rust_engine/target/release/htr-engine`

## Eigenes Modell (`webtrees-htr-base-v1`)

Ein gemeinsames, sprachunabhängiges Modell für alle lateinischen Schriften (Kurrent, Sütterlin, Latein, Polnisch):
- **Basismodell:** `webtrees-htr-base-v1` → `models/webtrees-htr-base-v1/checkpoint-best`
- **Projekt-Fine-Tune (optional):** `webtrees-htr-<projekt>-v1` (erbt automatisch vom neuesten `webtrees-htr-base-*`-Checkpoint; ideal für einzelne Pfarrer-Handschriften)
- *(Hinweis: Für Kyrillisch/Russisch ist ein eigener Tokenizer oder ein VLM wie `qwen2.5vl` besser geeignet.)*

### Trainings-Kreislauf
1. **Human-in-the-Loop:** Ollama/Gemini schreibt den Vorschlag in `htr_blocks.raw_text`; deine Korrektur landet in `corrected_text` (`status` = `edited` oder `imported`).
2. **Export (Projektübersicht → „Trainingsdaten exportieren“):**
   - Zeilen-Crops + Labels → `training/datasets/<script>/{images,labels}/` (TrOCR)
   - Block-Crops + `raw_text` + `text` + `cer` + `entities` → `training/datasets/<script>/block_dataset.jsonl` (VLM/LoRA)
   - Ungeprüfte KI-Entwürfe bleiben strikt getrennt (`draft_blocks.jsonl`).
3. **Lernen aus Fehlern & Erfolgen:** `training/train_script_model.py` gewichtet korrigierte Teacher-Fehler (`CER > 0`) per `WeightedRandomSampler` stärker (`--error-weight 2.5`) und hält bestätigte Erfolge (`CER == 0`) bei Gewicht `1.0` gegen Vergessen.
4. **Qualitäts-Gate:** 90/10 Train/Eval-Split (`--eval-ratio 0.1`) — ein vorhandener `checkpoint-best` wird nur bei besserer (oder gleicher) Holdout-CER überschrieben; Metriken stehen in `training_meta.json`.

### Befehle (ab ca. 100–200 sauberen Zeilen)

```powershell
# Vorschau ohne GPU/PyTorch (Daten, Gewichtung, Split & Modellname prüfen)
python training/train_script_model.py --dry-run

# Gemeinsames Basismodell trainieren (webtrees-htr-base-v1)
python training/train_script_model.py --epochs 5

# Projekt-/Handschrift-Spezialisierung (webtrees-htr-kb-plate-v1, erbt von base)
python training/train_script_model.py --project "KB Plate" --epochs 5
```
