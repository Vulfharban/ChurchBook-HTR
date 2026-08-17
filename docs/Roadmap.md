# Webtrees HTR Plugin - Strategische Gesamt-Roadmap (v2.0)

**Projekt:** Webtrees HTR Plugin (Handschriftenerkennung & KI-gestützte Genealogie)  
**Autor:** GeneaWeb / Wolfrum  
**Status:** In aktiver Weiterentwicklung  
**Speicherort:** `docs/Roadmap.md`  

---

## 📖 Vision & Zielsetzung

Das **Webtrees HTR Plugin** ermöglicht die automatische Transkription, Annotation und den strukturierten Import von handgeschriebenen Kirchenbüchern und Personenstandsregistern direkt in **Webtrees 2.1+**. 

Die **v2.0 Architektur** erweitert das System zu einem **selbstlernenden Active-Learning-System**, das eigenständig unterschiedliche historische Schreibschriften erlernt, Kirchenbuch-Einträge Datensatz für Datensatz zur Benutzer-Kontrolle aufbereitet und nahtlos in Webtrees-Formulare und bestehende Stammbaum-Strukturen integriert.

---

## ✅ Status Quo (Erreichte Phasen v1.0 & v1.1)

Das System basiert auf einer performanten, dreistufigen Architektur (**PHP Module ←→ Rust Engine ←→ Python PyTorch/TrOCR**):

| Phase | Bereich | Status | Details |
| :--- | :--- | :---: | :--- |
| **Phase 0** | **Zeilenerkennung & Baselines** | ✅ | Horizontal Projection Profile, Polygon-Visualisierung, Transkribus-kompatibel |
| **Phase 1** | **HTR Inferenz** | ✅ | TrOCR Integration (>90% Genauigkeit), CUDA GPU-Beschleunigung (~0.2s/Zeile) |
| **Phase 2** | **Entry Grouping** | ✅ | Gruppierung von Zeilen zu Einträgen (`z1, z2, z3`), automatisches Eintrags-Parsing |
| **Phase 3** | **Transkribus Editor** | ✅ | Split-View (Bild & Text), SVG Baseline Drag & Drop, Keyboard Shortcuts |
| **Phase 4** | **Confidence Filter & Sort** | ✅ | Filtern (<60%, 60-80%, >80%), Sortieren nach Position / Confidence |
| **Phase 5** | **Duplikat-Prüfung** | ✅ | Fuzzy Matching (Levenshtein + Soundex) mit gewichtetem Score (Name 40%, Datum 30%, Ort 15%) |
| **Phase 6** | **Multi-Language Support** | ✅ | Modellauswahl für Kurrent, Sütterlin, Polnisch, Latein & Kyrillisch |
| **Phase 7** | **Advanced Layout Analysis** | ✅ | Gekrümmte Baselines (`detect_curved_baseline` Centroid Segmenting in Rust) |
| **Phase 10** | **Advanced Parsing** | ✅ | Regex-Datums- & Namens-Heuristiken im Editor-Header |

---

## 🎯 Neue Meilensteine v2.0 (Active Learning & Webtrees Formular-Integration)

```text
┌─────────────────────────────────────────────────────────────────────────┐
│                      WORKFLOW & ACTIVE LEARNING LOOP                    │
├─────────────┐      ┌─────────────┐      ┌──────────────┐      ┌─────────┤
│ 1. Upload   │ ───► │ 2. HTR      │ ───► │ 3. Datensatz │ ───► │ 4. Save │
│    Kirchen- │      │    Segment- │      │    Review &  │      │    in   │
│    buch     │      │    ierung   │      │    Kontrolle │      │ Webtrees│
└─────────────┘      └─────────────┘      └──────┬───────┘      └─────────┘
                                                 │
                                                 ▼ (User Korrektur / Akzeptanz)
                                          ┌──────────────┐
                                          │ 5. Active    │
                                          │    Learning  │ ───► Model Fine-Tuning
                                          │    Dataset   │      (Sütterlin/Kurrent/Polnisch)
                                          └──────────────┘
```

---

### 🟢 Meilenstein 1: Active Learning & Eigenständiges HTR Fine-Tuning (Multi-Script)

Das Plugin lernt eigenständig aus Benutzerinteraktionen, um die Texterkennungs-Genauigkeit kontinuierlich zu steigern.

* **1.1 Automated Dataset Collector (`Services/DatasetCollectorService.php`):**
  * Jede Benutzerkorrektur sowie jede unkorrigierte Bestätigung eines Eintrags speichert automatisch:
    * Den Bild-Crop der Zeile/des Eintrags (`training/datasets/{script}/images/{id}.png`).
    * Das Ground-Truth Text-Label (`training/datasets/{script}/labels/{id}.json`).
  * Unterscheidung nach Schriftart: `kurrent`, `suetterlin`, `polish`.

* **1.2 Multi-Script Fine-Tuning Pipeline (`training/train_script_model.py`):**
  * Training von **Sütterlin Schreibschrift** (ab 1911).
  * Training von **Kurrent Schreibschrift** (1800-1911, OFB Plate & Krojanke Standards).
  * Training von **polnischer Schreibschrift** (Kanzlei- & Zivilschriften).
  * Inkrementelles Nachschulen (Fine-Tuning) auf Basis von HuggingFace `VisionEncoderDecoderModel` / PyTorch.
  * Automatische Ablage der trainierten Modellgewichte unter `models/{script_type}/checkpoint-best/`.

* **1.3 Automated Training Triggers (`Services/FineTuningJob.php`):**
  * Manuelles Auslösen des Trainings im Admin-Panel ("HTR-Modell jetzt nachschulen").
  * Automatischer Trigger nach N neu gesammelten verifizierten Trainingszeilen.

---

### 🟢 Meilenstein 2: Kirchenbuch-Auslesung & Datensatz-für-Datensatz Kontrolle

Statt eines unübersichtlichen Massenimports bietet das Plugin eine strukturierte Einzelkontrolle pro Kirchenbuch-Eintrag.

* **2.1 Automatische Eintrags- & Ereignistyp-Segmentierung (`GedcomEntryExtractor.php`):**
  * Analyse des Eintrags-Kontexts zur Erkennung von:
    * 👶 **Geburts- / Taufbucheinträgen** (`BIRT` / `BAPM`).
    * 💍 **Trauungen / Heiraten** (`MARR`).
    * ✝️ **Sterbe- / Begräbnisbucheinträgen** (`DEAT` / `BURI`).
  * Extraktion von Hauptpersonen, Eltern (`FAMC`), Ehepartnern (`FAMS`) und Taufzeugen/Trauzeugen.

* **2.2 Interaktives Kontroll-Panel (`resources/views/import_review.phtml`):**
  * **Split-Screen Ansicht:**
    * Links: Hochauflösender Bildausschnitt des konkreten Kirchenbuch-Eintrags.
    * Rechts: Erkannte Transkription & strukturierte Felder (Name, Geburtsdatum, Ort, Eltern, Zeugen).
  * **Aktions-Buttons pro Datensatz:**
    * `[In Webtrees speichern]`: Direktes Anlegen des Datensatzes.
    * `[Mit Stammbaum verknüpfen]`: Zuweisen zu einer bestehenden Person.
    * `[Korrektur speichern & lernen]`: Aktualisiert den Text und speichert das Trainings-Paar.
    * `[Überspringen]`: Eintrag ignorieren.

---

### 🟢 Meilenstein 3: Native Webtrees Formular- & Stammbaum-Integration

Direkte Anbindung an die Webtrees-Kernfunktionen ohne Umwege über externe Dateien.

* **3.1 Webtrees Native Form Bridge (`Services/WebtreesFormBridge.php`):**
  * Nutzung der nativen Webtrees 2.1 Methoden (`$tree->createRecord(...)`).
  * Generierung aller relevanter GEDCOM-Tags (`NAME`, `SEX`, `BIRT`, `BAPM`, `MARR`, `DEAT`, `PLAC`, `SOUR`).
  * Verknüpfung der erstellten Datensätze mit der Bildquelle (`SOUR` Tag verweist auf das hochgeladene Kirchenbuch-Scanbild in Webtrees Media).

* **3.2 Erweiterter Stammbaum-Abgleich (`Services/DuplicateDetector.php`):**
  * Live-Suche im Stammbaum während der Kontrolle.
  * Erkennung bestehender Personen via Name (Levenshtein + Soundex) und Datumsfenster.
  * Zuweisung von Familienbeziehungen: Neues Ereignis oder relatives Familienmitglied (Eltern/Ehepartner/Kinder) direkt im Stammbaum verknüpfen.

---

### 🟢 Meilenstein 4: Transkriptions-Richtlinien & Standard-Konventionen

Integration der Richtlinien aus `TRANSKRIPTIONS_RICHTLINIEN.md` in HTR-Training und Editor:

* Unsicherheitscodes (`Wort?`, `Wo[?]t`, `...`) im Editor unterstützen.
* Auflösung historischer Abbreviaturen (`9br [November]`, `d. [den]`).
* Historische Ortsnamen-Formate im `PLAC`-Tag: `Moderne Schreibweise (Historische Schreibweise)`.

---

## 🛠️ Technische Dateistruktur (v2.0 Übersicht)

```text
webtrees_htr_plugin/
├── module.php                            # Haupt-Modul (Webtrees Integration & Routing)
├── Services/
│   ├── DuplicateDetector.php             # Fuzzy Matching & Live Stammbaum-Abgleich
│   ├── GedcomEntryExtractor.php          # Ereignis- & Eintrags-Parsing
│   ├── GedcomGenerator.php               # GEDCOM String Generierung
│   ├── WebtreesImportService.php         # Native Webtrees Datensatz-Erstellung
│   ├── WebtreesFormBridge.php            # [NEW] Anbindung an Webtrees 2.1 Formulare
│   ├── DatasetCollectorService.php       # [NEW] Active Learning Dataset Extractor
│   └── FineTuningJob.php                 # [NEW] HTR Fine-Tuning Manager
├── models/                               # [NEW] Speicherort für trainierte Modellgewichte
│   ├── kurrent/                          # Kurrent Modellgewichte
│   ├── suetterlin/                       # Sütterlin Modellgewichte
│   └── polish/                           # Polnisch Modellgewichte
├── resources/views/
│   ├── admin.phtml                       # Admin Dashboard & Training Trigger
│   ├── editor.phtml                      # Transkribus-Style Editor
│   └── import_review.phtml               # Datensatz-für-Datensatz Kontroll-Panel
├── rust_engine/
│   ├── src/
│   │   ├── main.rs                       # CLI Entry Point
│   │   ├── preprocessor.rs               # Zeilenerkennung & gekrümmte Baselines
│   │   ├── parsing.rs                    # Advanced Regex & Namensheuristik
│   │   └── entry_grouping.rs             # Eintrags-Gruppierung
├── training/
│   ├── htr_inference.py                  # Multi-Model Inferenz (TrOCR / PyTorch)
│   ├── train_script_model.py             # [NEW] Fine-Tuning Skript (Sütterlin, Kurrent, Polnisch)
│   └── datasets/                         # [NEW] Vom Benutzer verifizierte Trainingsdaten
│       ├── kurrent/
│       ├── suetterlin/
│       └── polish/
└── docs/
    ├── Roadmap.md                        # [NEW] Diese strategische Gesamt-Roadmap
    ├── MASTER_PLAN.md                    # Historischer Entwicklungsplan
    ├── TRANSKRIPTIONS_RICHTLINIEN.md     # Transkriptions- & Ground-Truth Konventionen
    └── DEPLOYMENT_GUIDE.md               # Produktions- & GPU-Einrichtung
```

---

## 🗓️ Entwicklungs-Phasen & Zeitplan (v2.0)

| Phase | Paket | Beschreibung | Ziel-Status |
| :--- | :--- | :--- | :---: |
| **Meilenstein 1** | Active Learning & Fine-Tuning | Dataset-Collector, `train_script_model.py` (Sütterlin, Kurrent, Polnisch) | ✅ Fertig |
| **Meilenstein 2** | Einzelkontroll-UI | Eintrags-Segmentierung, Datensatz-für-Datensatz Review in `import_review.phtml` | ✅ Fertig |
| **Meilenstein 3** | Webtrees Formular-Bridge | Direct Native Save in Webtrees DB, Stammbaum-Verknüpfung (`WebtreesFormBridge`) | ✅ Fertig |
| **Meilenstein 4** | Richtlinien-Integration | Transkriptions-Konventionen (`[?]`, Abbreviaturen: `9br` -> `November`) in HTR-Engine & Parser | ✅ Fertig |
| **Meilenstein 5** | E2E Testing & Benchmarks | E2E Tests, Syntax-Validierung & GPU/CPU Performance-Validation | ✅ Fertig |

---

**Made with ❤️ for genealogists worldwide** 🌍📖
