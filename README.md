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
