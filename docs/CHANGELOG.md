# Changelog - Webtrees HTR Plugin

Alle relevanten Änderungen am **Webtrees HTR Plugin** (Handschriftenerkennung & KI-gestützte Genealogie).

## [v2.3.1] - 2026-08-26

### 🚀 High-Speed PyTorch Tensor Batching & Inference Optimization

- **5x–8x Schnellere Handschriftenerkennung (`training/htr_inference.py` & `rust_engine`):**
  - **PyTorch Paralleles Tensor Batching (`batch_size=8`):** Zusammenfassen aller Bildzeilen-Crops einer Kirchenbuchseite in parallele Tensor-Batches anstelle einzelner sequenzieller Modell-Aufrufe. Reduziert die Erkennungszeit pro Seite von ~30s auf **~2–4s**.
  - **Fast Beam Decoding (`num_beams=1` & `torch.inference_mode()`):** Umstellung auf hochgeschwindigkeits Greedy-Decoding und autograd-freie Inference für minimale Latenz und Speicherverbrauch.
  - **Prozess-Bereinigung:** Beseitigung mehrfach verwaister Hintergrund-Prozesse.

## [v2.3.0] - 2026-08-26

### 🚩 Mehrzeilige Datensatz-Abgrenzung & 4-Phasen-Erweiterungspaket

#### 🚩 Datensatz-Abgrenzung & Upload-Fixes
- **Upload-Button Event Fix (`resources/views/admin.phtml`):** Expliziter `type="button"` Typ und Robuste Event-Handler (`e.preventDefault()`), erweiterte CSRF-Token-Erkennung (`input[name="csrf_token"]` / `meta[name="csrf"]`) sowie präzise Fehler-Rückmeldung im UI.
- **Zeilen-Flags `🚩 START` & `🏁 ENDE` (`resources/views/editor/rendering.js` & `events.js`):** Manuelle Markierung von Datensatzgrenzen direkt in den Editorzeilen inklusive Tastatur-Shortcuts `S` (Start) und `E` (Ende).
- **Dual-Level Dataset Extractor (`Services/DatasetCollectorService.php`):** Sammeln von zeilenweisen Bildausschnitten (`saveSample`) sowie vollständigen Mehrzeilen- / Record-Samples (`saveRecordSample`) unter `training/datasets/<script>/records/`.
- **Rust Engine Entry Grouping (`rust_engine/src/entry_grouping.rs`):** Erweiterung von `EntryLine` um `is_start_flag` und `is_end_flag`.

#### ⚡ Stammdaten Live-Vorschau (Pre-Parsing im Editor)
- **Live-Pre-Parser (`resources/views/editor/utils.js`):** Erstellung von `window.extractEntryMetadata(fullText)`. Extrahiert reguläre Ausdrücke für Personennamen (`👤`), Geburts-/Taufdatum (`🎂`), Tod (`✝️`) und Ort (`📍`).
- **Header-Integration (`resources/views/editor/rendering.js`):** Rendert die extrahierten Stammdaten sofort live beim Tippen oder Verschieben von Flags im Datensatz-Header.

#### 🎯 Active Learning Dashboard (Fortschrittsanzeige & Fine-Tuning)
- **Visual Progress Bars (`resources/views/admin.phtml`):** Animierte 50-Sample Fortschrittsbalken pro Schriftart (Kurrent, Sütterlin, Polnisch) im Admin-Panel.
- **Fine-Tuning Trigger:** 1-Klick PyTorch / HuggingFace TrOCR Fine-Tuning Trigger für gesammelte Trainingsbeispiele.

#### 🧹 Live-Duplikat-Prüfung gegen Webtrees
- **Fuzzy Duplicate Detector (`Services/DuplicateDetector.php` & `module.php`):** Levenshtein & Soundex Abgleich erfasster Personen gegen die bestehende Webtrees-Datenbank.

---

## [v2.2.0] - 2026-08-19

### 📁 Interaktiver Archiv-Browser & Webtrees 2.2.6 Theme-Icon Integration

#### 🎨 Theme-Kompatibles Menü-Icon (Webtrees 2.2.6)

- **Native Theme-Vererbung (`resources/css/module.css`):** Entfernen invasiver 50px-Pixelhacks. Das HTR-Icon (`content: "\f573"`) erbt nun Schriftgröße, Layout (z. B. zentriert über dem Text in Minimal-Themes) und Schriftfarbe (`currentColor`) zu 100 % aus dem aktiv gewählten Webtrees-Thema.
- **FontAwesome JS-Fix (`module.php`):** Umstellung der `Menu`-Klasse auf `menu-htr` ohne direkte `fas fa-...` Klassen auf dem `<li>`-Element, um das versehentliche Ersetzen/Löschen des Menüeintrags durch FontAwesome-JavaScript (`<g class="missing">`) zu verhindern.

#### 📁 Interaktiver Archiv-Browser (Admin-UI)

- **Vollständiger Archiv-Tab (`resources/views/admin.phtml`):**
  - **4 Live-Statistikkarten:** Gesamtanzahl archivierter Scans, verbrauchter Speicherplatz, Datumsordner-Zähler & Fehler-Counter.
  - **Datums-Akkordeon & Live-Suche:** Gruppierte Ansicht aller Scans nach Datum (`YYYY-MM-DD`) mit ausklappbaren Ordnern und Echtzeit-Suchfilter nach Dateinamen/Datum.
  - **Aktionen pro Scan:** 🔍 Vollbild-Vorschau-Modal, 📝 HTR-Editor-Direktlink, 🔄 Re-Import / Wiederherstellung zurück in den `input/`-Ordner sowie 🗑️ sicheres Löschen.
- **Backend-Endpoints (`module.php` & `Services/FileManager.php`):** Neue AJAX-Actions `getArchivePreviewAction`, `postArchiveRestoreAction` und `postArchiveDeleteAction`.

#### ⚙️ Pfad-Konfiguration & Usability

- **Laufwerksbuchstaben-Erhaltung (`admin.phtml`):** Behebung von `setPickedPath()` JS: Benutzerdefinierte Laufwerksbuchstaben (`H:/`, `F:/`) bleiben bei der Ordner-Auswahl über den Browser-Picker erhalten anstelle eines Reset auf `C:/`.
- **Dynamische Pfadanzeige:** Der Upload-Tab zeigt nun dynamisch den tatsächlich konfigurierten Input-Pfad via `ScanPaths::inputDir()`.
- **Pfad-Auto-Detection (`Services/ScanPaths.php`):** `archiveDir()`, `failedDir()` und `rustBinary()` wurden um intelligente Auto-Detection relativ zum Plugin-Verzeichnis erweitert.

#### 🦀 Rust-Engine & CLI Fixes

- **CLI Batch-Fix (`module.php`):** Entfernen des inkompatiblen `--model-name` Parameters beim `batch`-Befehl und Hinzufügen von `2>&1` zur Fehlererfassung in PHP.
- **Large Image Binarization Fix (`rust_engine/src/preprocessor.rs`):** Automatisches Skalieren riesiger Scans (>2500px) vor `adaptive_threshold`, um Integer-Overflows (`imageproc::integral_image` panic) zu verhindern.
- **Python Execution Fallback (`rust_engine/src/inference.rs`):** Automatischer Fallback auf System-Python, falls `.venv` unvollständig ist.

---

## [v2.1.0] - 2026-08-16

### 📝 Zeilen-/Wort-Korrektur-Loop (Active Learning, Meilenstein 5)

Der Editor füttert jetzt das HTR-Fine-Tuning direkt: geprüfte Zeilen werden
serverseitig aus dem **Original-Scan** gecroppt + deskewed und mit
Qualitätsstatus in den Trainingsdatensatz übernommen.
Dokumentation: [`docs/CORRECTION_LOOP.md`](CORRECTION_LOOP.md)

#### Rust-Engine

- **Wort-Segmentierung (`word_segmentation.rs`):** Deterministische Spaltenprojektion
  auf dem deskewed Zeilen-Crop. `words[]` (Index ↔ Text-Token, zeilenlokale
  Koordinaten) wird ins JSON-Output geschrieben – Basis für Wort-Markierung im Editor.
- **Deskew (`deskew.rs`):** Baseline-Winkel (Kleinstquadrate, Schwellwert 0.3°),
  Rotation um linke obere Ecke mit Canvas-Ausdehnung, bilinear, Auto-Crop auf Tinte.
  Einheitlicher Deskew für HTR-Erkennung und Trainings-Crops.
  **Bug-Fix:** Rotationszeichen korrigiert (θ = −angle) – zuvor wurde die
  Zeilenneigung verdoppelt statt aufgehoben. Dazu neuer Regressions-Test
  (`deskew_levels_a_falling_line`); dieselbe Korrektur + Cache-Fix in PHP.
- **`EntryLine` erweitert** um `original_text` (roher HTR-Output für Diffing)
  und `words[]`; `Output` zusätzlich um `image_width`/`image_height`.
- Build + 11 Unit-Tests (Wort-Segmentierung, Baseline-Winkel, Deskew,
  Entry-Nummern-Erkennung) – `cargo test` grün.

#### PHP

- **`Services/ScanPaths.php`:** Zentrale, **konfigurierbare Pfade**
  (Preferences `scan_base_dir`, `scan_input_dir`, `scan_output_dir`,
  `rust_engine_bin`) – ersetzt 14× hartkodierte `C:/webtrees_scans`/`c:\Dev\rust`.
- **`Services/LineCorrectionService.php`:** Server-seitiger Zeilen-Crop + Deskew
  (1:1 zur Rust-Engine, Pixel-Cache wird an jeder Bild-Grenze geleert),
  Qualitätsstatus (`unverified`/`verified`/`corrected`/`rejected`),
  Dedupe per `source_hash` (4px-Gitter) mit **Rank-Konfliktmodell**
  (neuestes Signal gewinnt; Un-Reject löst Re-Creation aus),
  Fine-Tuning-Trigger-Check.
- **`module.php`:** Neuer Endpunkt `postSaveLineCorrectionsAction` (Batch, JSON,
  CSRF) mit Summary + Dataset-Stats im Response, Config-Preferences für Pfade,
  Editor-View erhält `script_type`.
- **Admin-UI:** Pfad-Konfiguration (Input/Output/Binary) im Konfigurations-Tab.

#### Testing

- **`tests/smoke_line_correction.php`:** End-to-End-Smoke-Test
  (synthetischer Scan → Crop → Deskew → Dedupe → Label/Speicherung →
  Konflikt-Logik) mit 23 Assertions; läuft isoliert in einem Temp-Verzeichnis
  und berührt nicht den echten Trainingsdatensatz.

#### Editor (Frontend)

- **Zeilen-Status:** ✔ bestätigen / ✖ ablehnen pro Zeile, farbcodierte
  Linien-Ränder, Stats-Leiste (offen/bestätigt/korrigiert/abgelehnt/im Datensatz).
- **Wort-Chips:** Klick = Wort auf dem Scan markieren (SVG-Box),
  Doppelklick = Einzelwort-Korrektur mit Diff-Speicherung (`{index, from, to}`).
- **Bulk:** „Alle bestätigen“ für unmarkierte Zeilen; „🗄 Zum Training“
  überträgt alle markierten Zeilen (Server-Crop) und zeigt eine Zusammenfassung.
- Textkorrekturen markieren die Zeile automatisch als `corrected`.

#### Training

- **Bug-Fix `train_script_model.py`:** `.trim()` (JavaScript) → `.strip()` (Python)
  – zuvor brach das Training auf jedem Label.
- **`load_dataset()`:** Nur `verified`/`corrected` Labels (Legacy ohne Status
  wird akzeptiert), Dedupe per `source_hash` (neuestes Label gewinnt),
  Log-Ausgabe der Ausfall-Statistik.

#### Dokumentation

- **`docs/CORRECTION_LOOP.md`:** Kompletter Datenfluss, Status-Regeln,
  Deskew-Parameter (Synchronitätsverpflichtung Rust ⇄ PHP), Dedupe-Regeln,
  API-Vertrag.

---

## [v2.0.0] - 2026-08-11

### 🧠 Active Learning & HTR Fine-Tuning (Meilenstein 1)

- **Automated Dataset Collector (`Services/DatasetCollectorService.php`):** Speichert automatisch Bild-Crops (`training/datasets/{script}/images/{id}.png`) und JSON-Labels (`training/datasets/{script}/labels/{id}.json`) bei Benutzer-Korrekturen/Bestätigungen.
- **Multi-Script Fine-Tuning Pipeline (`training/train_script_model.py`):** Inkrementelles Nachschulen von Kurrent, Sütterlin und polnischer Schreibschrift auf Basis von HuggingFace `VisionEncoderDecoderModel` / PyTorch mit automatischer Speicherung unter `models/{script}/checkpoint-best/`.
- **Fine-Tuning Job Manager (`Services/FineTuningJob.php`):** Automatische Trainings-Auslösung alle $N=50$ verifizierten Datensätze sowie manueller Trigger über das Admin-Panel.
- **Admin UI Erweiterung (`resources/views/admin.phtml`):** Neuer Tab *"🧠 Fine-Tuning"* mit Live-Zählern pro Schriftart und Button *"🚀 HTR-Modell jetzt nachschulen"* inkl. Echtzeit-Log-Ausgabe.

### 🔍 Einzelkontroll-UI & Datensatz-für-Datensatz Review (Meilenstein 2)

- **Erweiterte Eintrags- & Ereignistyp-Erkennung (`Services/GedcomEntryExtractor.php`):** Automatische Erkennung von Geburten/Taufen (`BIRT`/`BAPM`), Heiraten (`MARR`) und Sterbefällen (`DEAT`/`BURI`).
- **Interaktives Kontroll-Panel (`resources/views/import_review.phtml`):** Split-Screen Ansicht (Links: Kirchenbuch-Bildausschnitt; Rechts: Ausgelesenes Formular mit Vornamen, Nachnamen, Geschlecht, Datum, Ort, Eltern).

### 🌳 Native Webtrees Formular- & Stammbaum-Bridge (Meilenstein 3)

- **Webtrees Native Form Bridge (`Services/WebtreesFormBridge.php`):** Direktes Anlegen von `INDI`, `FAM` und `SOUR` Records in der Webtrees-Datenbank mittels `$tree->createRecord(...)`.
- **Nachträgliche Stammbaum-Verknüpfung:** Methode `linkEventToExistingPerson()` hängt neu ausgelesene Ereignisse direkt an gewählte Stammbaum-Personen (`@I123@`) an.
- **Fuzzy Duplicate Search Integration (`Services/DuplicateDetector.php`):** Live-Suche nach potenziellen Duplikaten direkt im Kontroll-Panel.

### 📜 Transkriptions-Richtlinien & Abbreviaturen (Meilenstein 4)

- **Historische Abbreviaturen-Erweiterung (`Services/GedcomGenerator.php`):** Automatische Auflösung historischer Monats- & Tagesabkürzungen (`9br` / `9ber` → `November`, `8br` → `Oktober`, `7br` → `September`, `Xbr` / `10br` → `Dezember`, `d.` → `den`, `eod.` → `am selben Tag`).

---

**Made with ❤️ for genealogists worldwide** 🌍📖
