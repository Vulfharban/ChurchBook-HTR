# ChurchBook HTR Plugin - Status & Roadmap

**Aktuelle Version:** 0.4.0 (Stand: 15.01.2026)

## 🎯 Zusammenfassung

Das Plugin bietet eine geschlossene Pipeline zur Handschriftenerkennung (HTR) für Kirchenbücher in Webtrees.
Es integriert GEDCOM-Daten als "Ground Truth" für effizientes Annotieren und Trainieren.
**NEU:** Echte HTR-Erkennung mit TrOCR-Kurrent Modell ist jetzt funktionsfähig!
**NEU:** Webtrees-Export exportiert HTR-Ergebnisse als GEDCOM zum direkten Import!

## ✅ Funktionierender Workflow (Version 0.4.0)

1. **Bild-Upload (Manuell):**
    * Bilder liegen in `c:/webtrees_scans/input/`.

2. **Annotation (Annotator UI):**
    * Nutzer öffnet "Einträge markieren".
    * **Automatische Erkennung von GEDCOM-Metadaten** (`gedcom/*.ged`).
    * Metadaten (Transkription, Jahr, Seite) werden vorgeladen.
    * Nutzer markiert nur noch die Bounding-Boxes.
    * Ergebnis wird gespeichert in `training/[bildname]_entries.json`.

3. **Verarbeitung (Rust Engine):**
    * Beim Klick auf "Speichern & Verarbeiten" wird `htr-engine.exe` aufgerufen.
    * Befehl: `regions`
    * Engine schneidet die markierten Bereiche aus dem Originalbild aus.
    * **Intelligente Text-Erkennung:**
      * **Wenn GEDCOM-Transkription vorhanden:** Nutze diese (100% Confidence)
      * **Wenn KEINE Transkription:** 🚀 **Führe echte HTR-Erkennung aus!**
        * Verwendet TrOCR-Kurrent Modell (speziell für deutsche Kurrentschrift)
        * Gibt Text + Confidence-Score zurück
    * Speichert Ergebnis in `output/[bildname].json`.

4. **Korrektur (Editor UI):**
    * Nutzer wird automatisch zum Editor weitergeleitet.
    * Zeigt das Bild und die erkannten Texte zeilenweise an (Zoom: Fit-to-Screen).
    * Erlaubt Korrektur.
    * **NEU:** "In Webtrees übernehmen" Button für GEDCOM-Export!

5. **Webtrees-Import:**
    * GEDCOM-Datei wird heruntergeladen
    * Import-Anleitung wird angezeigt
    * Nutzer importiert in Webtrees → Personen werden angelegt ✅

## 🆕 Version 0.4.0 - Webtrees-Export

### Was ist neu

✅ **GEDCOM-Generator Service**

* Automatische Generierung von GEDCOM 5.5.1 aus HTR-Ergebnissen
* Heuristische Text-Analyse für deutsche Kirchenbucheinträge
* Extraktion von: Namen, Daten, Orten, Ereignistypen

✅ **Text-Parsing Features**

* Datumserkennung (z.B. "9. Januar 1677" → "09 JAN 1677")
* Ereignistyp-Erkennung (geboren → BIRT, getauft → BAPM, gestorben → DEAT)
* Ortserkennung (z.B. "zu Plate" → PLAC: Plate)
* Namenserkennung (Vorname/Nachname-Extraktion)

✅ **Editor-Integration**

* "In Webtrees übernehmen" Button
* Download-Funktion für GEDCOM-Datei
* Modal mit Import-Anleitung

✅ **Dokumentation**

* `docs/WEBTREES_EXPORT.md` - Vollständige Dokumentation
* Parsing-Regeln, Beispiele, Troubleshooting

## 🆕 Version 0.3.0 - HTR-Modell Integration

### Was ist neu

✅ **TrOCR-Kurrent Modell** integriert

* Modell: `dh-unibe/trocr-kurrent` (University of Bern)
* Speziell trainiert für 19. Jahrhundert deutsche Kurrentschrift
* Workaround für Tokenizer-Problem implementiert

✅ **Python Inference Pipeline**

* `training/htr_inference.py` - Produktives Skript
* Gibt JSON mit `{text, confidence, success}` zurück

✅ **Rust-Integration**

* Neues Modul: `rust_engine/src/inference.rs`
* Subprocess-Wrapper für Python-Modell
* Automatisches Temp-File-Management

✅ **Intelligentes Fallback-System**

* Priorität 1: GEDCOM-Transkription (falls vorhanden)
* Priorität 2: HTR-Modell (automatisch)

### Technische Details

📂 **Neue Dateien:**

* `rust_engine/src/inference.rs`
* `training/htr_inference.py` (verbessert)
* `training/test_workaround.py`
* `docs/HTR_INTEGRATION_COMPLETE.md`
* `Services/GedcomGenerator.php`
* `docs/WEBTREES_EXPORT.md`

⚙️ **Dependencies:**

* Python 3.10+ mit transformers, torch, PIL
* Virtual Environment: `.venv` (bereits eingerichtet)
* Modell wird automatisch von HuggingFace geladen (~330MB)

## 💾 Backup-Strategie

Um den Entwicklungsstand und die Daten zu sichern, sollten folgende Verzeichnisse regelmäßig gesichert werden:

1. **Plugin-Code (Repository):**
    * Pfad: `c:\Dev\rust\webtrees_htr_plugin` (inkl. `rust_engine` Source).
    * Enthält die gesamte Logik (PHP, JS, Rust).

2. **Daten (Bilder & Annotationen):**
    * Pfad: `c:\webtrees_scans`
        * `input/`: Scan-Dateien JPG.
        * `training/`: Annotations-JSONs (Ground Truth).
        * `output/`: HTR-Ergebnisse JSON.

3. **Webtrees Datenbank:**
    * Regulärer MySQL-Dump via Webtrees-Admin oder phpMyAdmin (wichtig für Stammbaum-Daten).

## 🚀 Roadmap

### ✅ Version 0.4.0 - ABGESCHLOSSEN (15.01.2026)

* [x] **HTR-Modell Integration:** TrOCR-Kurrent Modell erfolgreich integriert ✅
* [x] **Python Inference Pipeline:** Funktioniert mit Confidence-Scores ✅
* [x] **Rust-Integration:** Subprocess-Wrapper implementiert ✅
* [x] **Webtrees-Export:** GEDCOM-Generator + Editor-Button ✅

### Nächste Schritte (Version 0.5.0)

* [ ] **End-to-End-Test:** Kompletten Workflow mit echten Kirchenbuch-Scans testen
* [ ] **Verbessertes Parsing:** Erweiterte Regeln für komplexe Einträge
* [ ] **Familien-Beziehungen:** Automatische Erkennung von Eltern, Kindern, Paten
* [ ] **Heiratseinträge:** Verarbeitung von Trauungen (MARR)
* [ ] **Performance-Optimierung:** GPU-Support für schnellere Inferenz
* [ ] **Batch-Processing:** Verarbeitung ganzer Ordner im Hintergrund

### Version 0.6.0 (Zukünftig)

* [ ] **Fine-Tuning:** Modell mit eigenen Kirchenbuch-Daten nachtrainieren
* [ ] **Multi-Language Support:** Unterstützung für lateinische Schrift
* [ ] **Direct Import API:** Ohne Download/Upload direkt in Webtrees importieren
* [ ] **Duplikat-Erkennung:** Vor Import Duplikate erkennen
