# Roadmap & Feature-Liste – Version 0.5.0

**Author:** Vulfharban

[Deutsch](#-deutsch) | [English](#-english)

---

## 🇩🇪 Deutsch

Ziel von **Version `0.5.0`** ist der Wechsel von der frühen Alpha-Phase in ein stabiles, alltagstaugliches Open-Source-Release für Kirchenbuch-Projekte und Teams.

### Geplante Features für `0.5.0`
- [ ] **Feintuning weiterer Eintragsarten (reale Testscans):**
  - Erweiterte deterministische Regex-Muster in `EntityExtractor` für **Heirat**, **Beerdigung**, **Konfirmation** und **Allegata** (inkl. variabler Satzstrukturen und historischer Abkürzungen).
- [ ] **Sprachmix- & Auslands-Kirchenbücher:**
  - Praxis-Abstimmung für **`de_kurrent_la`**, **`de_suetterlin_la`** und **`pl_la`** anhand echter Seiten (inkl. polnischer Diakritika und Ortsnamen).
- [ ] **Eigenes lokales HTR-Basismodell (`webtrees-htr-base-v1`):**
  - Erstes trainiertes TrOCR-Basismodell aus exportierten, geprüften Zeilen (ohne externen Cloud-Dienst nutzbar).
  - Projekt-Fine-Tuning (`webtrees-htr-<projekt>-v1`) für einzelne Pfarrer-Handschriften.
- [x] **Editor & Ergonomie:**
  - [x] Optionale Tastaturkürzel im Editor (`Strg+S` Block speichern, `Alt+↑/↓` Nächster/Vorheriger Block, `Alt+R` aktive Zeile `↻` erkennen).
  - [x] Live-Anzeige von `Verbindungsstatus` des Ollama-Servers direkt in der Editor-Topbar.
- [x] **Team- & Projektverwaltung:**
  - [x] Aktivitätsprotokoll pro Projekt (wer hat welchen Block/Scan wann importiert).
  - [x] Filter auf der Team-Seite (nach Projekt / Zeitraum / Benutzer).
- [x] **Qualitätssicherung & Paketierung:**
  - [x] Automatisierte Tests für `EntityExtractor`, `PlausibilityChecker`, `TextMerge` und `CitationFormatter` (`php tests/run.php` + `phpunit.xml.dist`).
  - [x] GitHub-Release-Workflow (automatisches Erstellen der Installations-ZIP pro Tag).
  - [x] Saubere Trennung & Entfernung von Legacy-/Test-Dateien vor dem stabilen Release.

### Bereits umgesetzt (Stand Basis vor `0.5.0`)
- Projekte, Teams (mit Stammbaum-Rechteprüfung), zentrale Team-Übersichtsseite & Import-Audit (`created`/`updated`).
- Verlustfreier `512 KB`-Chunked-Upload, `Strg+V`-Ausschnitte & sofortige `PHP-GD`-Vorsegmentierung (`LayoutConfirm` immer zuerst).
- `BlockSegmenter` inkl. `double_lr`, `two_col` (4 Spalten), `blocks` (vertikale Spaltenerkennung) & manueller Höhen-Kalibrierung.
- Editor mit Mausrad-Zoom (`100–500 %`), Block-Zoom, schiefen 5-Abschnitte-Baselines, `↻`-Einzelzeilen-OCR, Zeilen als einzigem Bearbeitungsbereich & oranger Vorschlag-Markierung.
- Misch-Sprachprofile (`de_kurrent_la`, `de_suetterlin_la`, `pl_la`), Kurrent-Regeln (`m̄`=`mm`, `n̄`=`nn`, `ij`=`ÿ`, `get.`), Jahreswechsel `NOV/DEC → JAN/FEB` und kompakter Quellen-Bildanhang (`OBJE`).
- Liste unsicherer Einträge mit Pagination (`10 / 20 / 50 / 100`), Direktsprung zum Block & Webtrees-Link.
- Vollständige DE/EN-Übersetzung (`281/281` Keys, `diff=0/0`), Windows/Linux 1-Klick-Ollama-Skripte & In-App-Anleitung.

---

## 🇬🇧 English

The goal of **version `0.5.0`** is moving from early alpha to a stable, daily-driver open-source release for church-book transcription projects and teams.

### Planned Features for `0.5.0`
- [ ] **Fine-tuning additional entry types (real scans):**
  - Expanded deterministic patterns in `EntityExtractor` for **marriage**, **burial**, **confirmation**, and **allegata** (variable sentence structures & historical abbreviations).
- [ ] **Mixed-language & international church books:**
  - Real-world tuning for **`de_kurrent_la`**, **`de_suetterlin_la`**, and **`pl_la`** (incl. Polish diacritics and place names).
- [ ] **Custom local HTR baseline model (`webtrees-htr-base-v1`):**
  - First trained TrOCR baseline model built from verified exported lines (runs locally without cloud APIs).
  - Per-project fine-tuning (`webtrees-htr-<project>-v1`) for individual handwriting styles.
- [x] **Editor ergonomics:**
  - [x] Optional keyboard shortcuts (`Ctrl+S` save block, `Alt+↑/↓` next/previous block, `Alt+R` active line `↻` OCR).
  - [x] Compact Ollama connectivity indicator in the editor topbar.
- [x] **Team & project management:**
  - [x] Per-project activity feed (who imported which scan or block and when).
  - [x] Filters on the Team page (by project / time range / user).
- [x] **Quality assurance & packaging:**
  - [x] Automated unit tests for `EntityExtractor`, `PlausibilityChecker`, `TextMerge`, and `CitationFormatter` (`php tests/run.php` + `phpunit.xml.dist`).
  - [x] GitHub Release workflow (auto-built install ZIP on tags).
  - [x] Cleanup of legacy/scratch files prior to the stable release.
