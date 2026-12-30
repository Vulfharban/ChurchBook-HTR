# ChurchBook HTR (Webtrees Plugin)

**Author:** Vulfharban · **License:** [GPL-3.0](LICENSE) · **Webtrees:** 2.2+

[Deutsch](#-deutsch) | [English](#-english)

---

## 🇩🇪 Deutsch

Projektorientierte Handschriftenerkennung (HTR) und Transkription historischer Kirchenbücher direkt in **Webtrees**.

### Aktuelle Funktionen
- **Projekte & Teams:** Eigene Projekte mit Stammbaum-Bindung, optionaler Standard-Quellen-XREF (`S1`), Team-Verwaltung mit strenger Stammbaum-Rechteprüfung (`htr_project_members`), zentraler **Team-Übersichtsseite** inkl. Statistiken (`Neu angelegt`, `Aktualisiert`) und **Bearbeiter-Markierung** pro Scan und Block.
- **Schneller Upload & Layouts:** Verlustfreier `512 KB`-Chunked-Upload (umgeht `1 MB`-Reverse-Proxy-Limits), **`Strg+V`**-Bildausschnitte, sofortige **`PHP-GD`**-Vorsegmentierung (`double_lr`, `single`, `two_col` mit 4 Spalten, `blocks` mit automatischer vertikaler Spaltenerkennung) und Höhen-Kalibrierung über manuelle Blöcke.
- **Split-View-Editor:**
  - Links: Kirchenbuchblatt mit **cursor-zentriertem Mausrad-Zoom (`100–500 %`)**, durchgehendem Schnell-Zeichnen (`Esc` beendet) und überlappenden Blöcken.
  - Block-Zoom (angedockt, volle Breite, Mausrad-Zoom) mit gebogenen 5-Abschnitte-Grundlinien, großen orangen/blauen Anfassern und **`↻`**-Einzelzeilen-OCR (mit voller Spannweite bei schiefen Linien).
  - Rechts: Live-Markierungen (**Person**, **Datum**, **Eintragsart**), Platzhalter-Buttons direkt über den Zeilen (`Z1`, `Z2`, …), Webtrees-Ortsvorschläge und orange Vorschlag-Markierung bei nachgeprüften `[?]`/`...`-Stellen.
- **Historische Schriften & Misch-Sprachen:** `de_kurrent`, `de_kurrent_la`, `de_suetterlin`, `de_suetterlin_la`, `pl`, `pl_la`, `la`, `ru`; Regeln für Geminationsstrich (`m̄`=`mm`, `n̄`=`nn`), `gebohren`/`geb.` vs. `getauft`/`get.`, Silbentrennung über Zeilenumbrüche, Jahreswechsel `NOV/DEC → JAN/FEB` und `ij` → `ÿ` (`Martÿ`, `Maÿ`, `Junÿ`, `Julÿ`).
- **Alle 5 Eintragsarten & Webtrees-Import:** `taufe` (`BAPM`), `heirat` (`MARR`), `beerdigung` (`DEAT`/`BURI` + `CAL`-Geburtsjahr), `konfirmation` (`CONF`), `allegata` (`NOTE`) — inkl. **Nicht-Überschreib-Schutz**, Plausibilitätsprüfung, Duplikat-Suche und automatischem, kompaktem **Quellen-Bildanhang** (`htr_crops/`, `<= 1400 px`, `OBJE`).
- **Qualitätssicherung & i18n:** Liste aller Einträge mit unsicheren/nicht lesbaren Zeichen (`[?]`, `[??]`, `...`, `Wort?`) inkl. Pagination (`10 / 20 / 50 / 100`), Direktsprung in den Editor und Webtrees-`X...`-Link. Vollständig zweisprachig (**Deutsch DACH** / **Englisch Fallback**).

### Voraussetzungen
- Webtrees `2.2+`
- PHP `8.1+` mit **`ext-gd`**, **`ext-json`**, **`ext-mbstring`**
- Optional: **Ollama** (lokal oder via Tailscale, **kein API-Key nötig!**) oder **Gemini Vision API**

### Installation
1. Das Release-Archiv entpacken und den Ordner `webtrees_htr_plugin` nach `modules_v4/` kopieren.
2. Auf Linux Schreibrechte setzen:
   ```bash
   sudo find /var/www/webtrees/modules_v4/webtrees_htr_plugin -type d -exec chmod 755 {} +
   sudo find /var/www/webtrees_htr_plugin -type f -exec chmod 644 {} +
   sudo mkdir -p /var/www/webtrees/modules_v4/webtrees_htr_plugin/storage/scans/.chunks \
                 /var/www/webtrees/modules_v4/webtrees_htr_plugin/storage/logs
   sudo chown -R www-data:www-data /var/www/webtrees/modules_v4/webtrees_htr_plugin/storage
   sudo chmod -R 775 /var/www/webtrees/modules_v4/webtrees_htr_plugin/storage
   ```
3. In Webtrees unter **Steuerung → Module → ChurchBook HTR → Einrichtung** auf **„Fehlende Tabellen jetzt anlegen“** klicken.

### Lokales Ollama starten (ohne API-Key)
- **Windows:** `.\setup\start_ollama.ps1 -Model gemma4`
- **Linux:** `chmod +x setup/start_ollama.sh && ./setup/start_ollama.sh gemma4`

Ausführliche Einrichtung (Tailscale, Firewall, Modellvergleich, Nginx `413`): direkt im Plugin unter **Anleitung** (`Help`).

### Weitere Dokumente
- [ROADMAP.md](ROADMAP.md) — Feature-Liste & Planung für Version **0.5.0**
- [CHANGELOG.md](CHANGELOG.md) — Änderungsprotokoll

---

## 🇬🇧 English

Project-based Handwritten Text Recognition (HTR) and transcription for historical church books inside **Webtrees**.

### Key Features
- **Projects & Teams:** Tree-bound projects with optional default source XREF (`S1`), team management enforcing Webtrees tree access (`htr_project_members`), dedicated **Team overview** with per-user stats (`Created`, `Updated`), and **assignee claiming** per scan and block.
- **Fast Upload & Layouts:** Lossless `512 KB` chunked upload (bypasses `1 MB` reverse-proxy limits), **`Ctrl+V`** image snippet paste, instant **`PHP-GD`** pre-segmentation (`double_lr`, `single`, `two_col` with 4 columns, `blocks` with vertical column detection), and manual-height calibration.
- **Split-View Editor:**
  - Left pane: full-page scan with **cursor-anchored mouse-wheel zoom (`100–500%`)**, continuous rapid block drawing (`Esc` exits), and overlapping block support.
  - Docked full-width Block Zoom (mouse-wheel zoom) with curved 5-segment baselines, large orange/blue handles, and **`↻`** single-line OCR using the full slanted baseline span.
  - Right pane: 3-color live highlighting (**Person**, **Date**, **Entry type**), placeholder markers above the `Z1`/`Z2` line inputs, Webtrees place autocomplete, and orange pending-suggestion highlights.
- **Historical & Mixed Scripts:** `de_kurrent`, `de_kurrent_la`, `de_suetterlin`, `de_suetterlin_la`, `pl`, `pl_la`, `la`, `ru`; rules for gemination bars (`m̄`=`mm`, `n̄`=`nn`), `gebohren`/`geb.` vs. `getauft`/`get.`, line-break de-hyphenation, `NOV/DEC → JAN/FEB` year rollover, and `ij` → `ÿ` (`Martÿ`, `Maÿ`, `Junÿ`, `Julÿ`).
- **All 5 Entry Types & Webtrees Import:** `taufe` (`BAPM`), `heirat` (`MARR`), `beerdigung` (`DEAT`/`BURI` + `CAL` birth year), `konfirmation` (`CONF`), `allegata` (`NOTE`) — with **strict non-overwrite protection**, plausibility checks, duplicate detection, and automatic compact **source image attachments** (`htr_crops/`, `<= 1400 px`, `OBJE`).
- **Quality Control & i18n:** Project-wide list of entries containing uncertain/unreadable tokens (`[?]`, `[??]`, `...`, `Word?`) with pagination (`10 / 20 / 50 / 100`), direct jump into the editor block, and Webtrees `X...` links. Bilingual UI (**DACH German** / **English fallback**).

### Requirements
- Webtrees `2.2+`
- PHP `8.1+` with **`ext-gd`**, **`ext-json`**, **`ext-mbstring`**
- Optional: **Ollama** (local or over Tailscale, **no API key needed!**) or **Gemini Vision API**

### Quick Setup
1. Extract the release ZIP and place `webtrees_htr_plugin` into `modules_v4/`.
2. Set directory/file permissions on Linux (`755`/`644`, `775` owned by `www-data` on `storage/`).
3. Open **Control Panel → Modules → ChurchBook HTR → Setup** and create the database tables once.
4. Optionally start local Ollama without an API key:
   - **Windows:** `.\setup\start_ollama.ps1 -Model gemma4`
   - **Linux:** `chmod +x setup/start_ollama.sh && ./setup/start_ollama.sh gemma4`

### More Documentation
- [ROADMAP.md](ROADMAP.md) — Feature list & plan for **0.5.0**
- [CHANGELOG.md](CHANGELOG.md) — Release history

---

**Author / Maintainer:** [Vulfharban](https://github.com/Vulfharban)
