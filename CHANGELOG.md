# Changelog – ChurchBook HTR Plugin (Webtrees)

## [0.5.3] - 2027-01-01

### Bugfixes & Layout-Erweiterungen

- **Trainingsdaten-Export (`TrainingDatasetExporter.php`):** `saveCrop()` übergibt jetzt `'width'` und `'height'` statt `'w'`/`'h'` an `imagecrop()` (PHP-8-`ValueError` behoben).
- **Datums-Erkennung (`EntityExtractor.php`, `EntityExtractorTest.php`):** Optionaler Punkt **oder** Komma (oder gar kein Satzzeichen) nach der Tageszahl (`[.,]?`) in Geburt, Taufe und Begräbnis — z. B. `d 30, dito.` und `d 30 dito.` werden jetzt zuverlässig erkannt (`15 passed, 0 failed, 59 assertions`).
- **Eintragsnummer-Auto-Zählung repariert (`editor-meta.js`, `editor.js`):** Durch die JS-Aufteilung in `0.5.2` fehlten `bookPageStorageKey`, `yearStorageKey` und `entryNoStorageKey` im Scope von `editor.js` (lautlos in `try/catch` geschluckt). Neue Methode `metaCtrl.advanceStickyDefaults()` stellt das automatische Hochzählen von `Eintrag Nr. + 1` sowie `Buchseite` und `Jahr` nach jedem Import wieder her; unimportierte Blöcke mit leerem Cache erben den aktuellen Zähler ebenfalls.
- **Reihenfolge & Trennstrich bei nachträglichen Blöcken (`module.php`, `Repository.php`, `editor.js`, `editor.phtml`, `lang/de.php`, `lang/en.php`):** `LayoutConfirm` übergibt beim Speichern neuer Blöcke jetzt `column_index` und `sort_order`, sodass neu gezeichnete Blöcke auf der rechten Seite exakt am Ende erscheinen (nicht mehr zwischen linker und rechter Seite). `Repository::listBlocks()` sortiert explizit `left` → `right` → `full`/nicht zugeordnet immer ganz am Ende; in der Editor-Blockleiste trennt ein gestrichelter Querstrich (*„Nachträglich / nicht zugeordnet“*) solche Blöcke sauber ab (`323/323` Keys DE/EN).
- **Layout-Limit erhöht (`layout_confirm.phtml`, `module.php`):** Maximale Anzahl der Abschnitte in den Zahlenfeldern und im Raster-Generator von `30` auf **`50` je Seite** (bis zu `100` auf einer Doppelseite) angehoben.

## [0.5.2] - 2027-01-01

### Editor-Undo (`Strg+Z`), JS-Aufteilung & chronologische Anleitung (DE/EN)

- **Undo-Verlauf (`editor-undo.js`, `editor.js`, `editor.phtml`):** Neuer In-Memory-Undo-Stack (`MAX_UNDO = 10`) für Block-/Linien-Aktionen (`Block verschieben/Größe ändern`, `Ankerpunkt setzen`, `Linie ziehen`, `Zeile hinzufügen/löschen`, `Eintragsart ändern`). `Strg+Z` greift nur außerhalb von Textfeldern, sodass das native Browser-Undo beim Tippen erhalten bleibt.
- **Modularisierung (`editor-utils.js`, `editor-undo.js`, `editor-canvas.js`, `editor-text.js`, `editor-meta.js`, `editor-bars.js`, `editor-baselines.js`, `editor-ocr.js`, `editor.js`, `module.php`):** `editor.js` in **9 eigenständige Module** ohne Build-Step aufgeteilt (`2.060` → `1.321` Zeilen, sauber in fester Ladereihenfolge in `module.php` zusammengeführt inkl. Asset-Whitelist). JS-Geschlechtserkennung ist jetzt 100 % synchron mit `EntityExtractor.php` (inkl. Kirchenbuch-Latein). `renderZoomBaselines` unterstützt jetzt ebenfalls `Strg+Z`-Undo im Block-Zoom.
- **Chronologische Benutzeranleitung & volle i18n-Parität (`help.phtml`, `lang/de.php`, `lang/en.php`):** Neue 8-Schritte-Anleitung (Upload → Layout → Übernehmen → Erkennen → Korrigieren → Pflichtfeld Geschlecht → Import → Nachbearbeitung), eigener Abschnitt *Teamarbeit* sowie Tastaturkürzel-Tabelle – komplett über DE/EN-Sprachkataloge ohne festcodierte Texte (`322/322` Keys, `diff = 0/0`).

### Kirchenbuch-Latein (`eodem die`, `ejusd.`, Abkürzungen & Kürzungszeichen)

- **Entity-Extraktion (`EntityExtractor.php`, `EntityExtractorTest.php`):**
  - Neue `SAME_DAY_REGEX`: `eodem die`, `eod. die`, `dicto die`, `d. d.` übernehmen bei Taufe und Begräbnis jetzt **Tag, Monat und Jahr** des Primärdatums (z. B. `d 1. Febr. zu Bantzkau Maria Iden, getaufft eodem die.` → `birth` & `baptism` = `1 FEB <Jahr>`).
  - `SAME_MONTH_REGEX` ergänzt um `ejusd.`, `ejd.`, `hj.`, `dtto`, `ditto`.
  - Alte deutsche Monatsnamen ergänzt (`Hartung`/`Eismond`, `Hornung`, `Lenzing`, `Launing`, `Winnemond`, `Brachet`, `Heuet`/`Heumond`, `Ernting`, `Scheiding`, `Gilbhart`, `Nebelung`, `Julmond`/`Christmond`).
  - Lateinische Eintragsart-Marker (`natus`/`nata`/`bapt.`/`renatus`, `cop.`/`despons.`/`procl.`, `defunctus`/`demortus`/`obiit`/`mort.`/`sep.`/`sepultus`), Berufe (`edituus`, `ludimoderator`, `praeceptor`, `famulus`, `obstetrix`, `tutor`, `nuntius`, `magister`), Paten/Zeugen (`patrini`, `compater`, `testis`) sowie Geschlechtsbegriffe (`relicta`/`rel.vid.`, `materna`, `spuria`, `virgo`, `relictus`, `paternus`, `spurius`, `stuprator` u. a.) ergänzt.
- **Vision-LLM-Prompts (`OllamaVisionProvider.php`, `GeminiVisionProvider.php`):** Hinweise auf typische Kirchenbuch-Kürzungszeichen (`9` = `-us`, `l:`-Kürzung, Überstrich bei 3-stelligen Jahreszahlen), Standardformeln (`eodem die`, `domi`, `ob mortis periculum`, `posthumus/a`, `N.N.`, `vacat`, `rel.vid.`) und genealogische Symbole (`* ~ † *† (*)`) ergänzt.
- **Repository-Hygiene (`.gitignore`):** `/docs/` für lokale Referenz-PDFs ausgeschlossen.

### Geschlecht als Pflichtfeld & automatische Erkennung

- **Pflichtfeld (`EntryTypes.php`, `editor.js`, `BaptismImporter.php`):** Das Feld **`Geschlecht *`** ist für neue Tauf-Personen jetzt Pflicht (`M`, `F` oder `U`). Ohne Auswahl wird es rot markiert und der Import sowohl client- als auch serverseitig mit Hinweis blockiert (Verknüpfungen mit bestehendem `person_xref` bleiben unberührt).
- **Auto-Erkennung (`EntityExtractor.php`, `editor.js`, `EntityExtractorTest.php`):** Neue Methode `detectSex()` erkennt u. a. `Tochter`/`Töchterlein`/`Enkelin`/`Mädchen`/`filia` (`F`) und `Sohn`/`Söhnlein`/`Enkel`/`Knabe`/`filius` (`M`). Bei `taufe` wird strikt **vor** Paten-/Zeugen-Markern gesucht, sodass Geschlecht von Eltern/Paten nie auf das Kind überspringt. Bei `beerdigung`/`konfirmation` werden zusätzlich Titel und Berufe (`Frau`/`Herr`, `Pächter`/`Pächterin`, `Kolonist`/`Kolonistin`, `Witwe`/`Witwer` usw.) ausgewertet. PHP und JS nutzen identische Earliest-Match-Logik.

### Keine fremden Few-Shot-Texte mehr bei Block-Erkennung

- **Halluzinations-Schutz (`module.php`):** Bei der zugeschnittenen Einzel- und Batch-Block-Erkennung (`layoutType === 'single'`) werden keine fremden Few-Shot-Transkriptionen aus anderen Scans mehr in den Prompt gegeben (`listFewShotExamples()` entfernt). Nur der eigene Teilkontext desselben Blocks (`is_partial_context`) bleibt erhalten, wenn `[?]`-Stellen gezielt aufgelöst werden.

### Taufdatum-Erkennung mit Doppelpunkt (`get:`)

- **Entity-Extraktion (`EntityExtractor.php`, `EntityExtractorTest.php`):** Kurzformen mit Doppelpunkt statt Punkt (z. B. `get: d 11. dito.`, `getauff:`, `sepult:`) werden jetzt zuverlässig als Eintragsart-/Datumsmarker erkannt, sodass auch Tauf- und Beerdigungsdaten mit `dito` korrekt aufgelöst werden. Regressionstest für `d 6. Juli zu Plate Joham Mißfeldt, get: d 11. dito.` ergänzt (`13 passed, 0 failed, 43 assertions`).

### Geschlecht bei Taufen (`1 SEX`)

- **Taufe-Schema & Editor (`EntryTypes.php`, `editor.js`):** Neues Auswahlfeld **`Geschlecht`** (`— nicht angegeben —`, `Männlich (M)`, `Weiblich (F)`, `Unbekannt (U)`) direkt unter `Täufling`. `collectFieldsFromUI()` erfasst jetzt auch `select[data-key]`, und die JS-Vorauswahl nutzt dasselbe DE/EN/Latein-Mapping wie das PHP-Backend (`M`/`W`/`F`/`U`, `Sohn`/`Tochter`, `filius`/`filia`, `unbekannt`).
- **GEDCOM-Import (`BaptismImporter.php`, `BaptismImporterTest.php`):** Neue Hilfsmethode `normalizeSex()` und automatische Ausgabe von `1 SEX M|F|U` beim Anlegen neuer Tauf-Personen (inkl. Unit-Test).

## [0.5.1] - 2026-12-30

### Bugfixes, Editor-Ergonomie, Team-Pagination & Duplikat-Schutz

- **Zeilenerkennung — Rand-Anschnitte gefiltert (`module.php`):** `postDetectLinesAction()` erhöht die Mindesthöhe auf `6 %` (min. `8 px`) und verwirft bei mehreren erkannten Bändern angeschnittene Nachbarzeilen-Fragmente am oberen/unteren Bildrand (`<= 3 %`), wenn sie deutlich niedriger, blasser oder schmaler als die Hauptzeile sind.
- **Block-Zoom standardmäßig offen & volle Breite (`editor.js`):** `zoomOpen` startet jetzt auf `true` (inkl. `scanImg.load`-Trigger ohne doppelten Listener) und zeigt den Block direkt bei `100 %` auf voller Textlänge (`scrollLeft = 0`, `height: auto`).
- **Bereits-importiert-Banner & XREF-Vorbelegung (`module.php`, `editor.js`):** `getEditorAction()` liefert für jeden Eintrag in `block.imports` die direkte Webtrees-`url` mit. Der Editor zeigt bei bereits importierten Blöcken ein Hinweis-Banner inkl. Direktlink (`Person öffnen ↗` / `Familie öffnen ↗`) und füllt `Person XREF` bzw. `Familie XREF` automatisch vor, um Duplikate beim erneuten Import zu verhindern.
- **Team-Seite — Pagination & Seiten-Freigabe (`team.phtml`, `module.php`):** *„Letzte Aktivitäten (Import-Protokoll)“* ist jetzt seitenweise aufgeteilt (`1..n`, Standard `10`, wählbar `10 / 20 / 50 / 100`; Abfrage-Limit auf `200` erhöht). Übernommene Scans lassen sich direkt über **„Freigeben“** auf der Team-Seite freigeben (`return_to=team` bleibt auf der Team-Seite).
- **Layout-Bestätigung — Zoom & Seitenschutz (`layout_confirm.phtml`):** `Abschnitte links/rechts` löschen die jeweils andere Seite nicht mehr; neue Toolbar mit `Links 200%`, `Rechts 200%`, Mausrad-Zoom (`100–400 %`), `+ Schnell zeichnen` und `Entf`.
- **Rust-Test-Fix (`rust_engine/src/inference.rs`):** `test_inference()` nutzt `transcribe_batch()` statt des entfernten `transcribe_line()`.

## [2.0.0-alpha.12] - 2026-12-29

### Projekt-Teams & Bearbeiter-Markierung (Dokument & Block)

- **Projekt-Teams (`Migrations.php`, `Repository.php`, `module.php`, `project_detail.phtml`, `projects.phtml`, `lang/de.php`, `lang/en.php`):** Neue Tabelle `htr_project_members`. Administratoren und Stammbaum-Manager können Webtrees-Benutzer mit Rechten auf dem Projekt-Stammbaum einem Projekt-Team hinzufügen oder entfernen (Benutzer ohne Stammbaum-Rechte werden ausgefiltert und serverseitig abgewiesen). Team-Mitglieder sehen alle Scans und Einträge des Projekts; Projekte ohne eigenes Team behalten das bisherige Rollen-Verhalten.
- **Bearbeiter-Markierung pro Scan & Block (`Migrations.php`, `Repository.php`, `module.php`, `project_detail.phtml`, `editor.phtml`, `editor.js`):** Neue Spalten `assigned_user_id`, `assigned_user_name`, `assigned_at` auf `htr_pages` und `htr_blocks`. In der Seiten-Tabelle (`Bearbeiter/in`) sowie direkt im Editor über jedem Block (`#htr-claim-bar` + Initialen-Kürzel `[M]` im Block-Tab) lässt sich per Klick **Übernehmen** / **Freigeben** setzen — inkl. Warnung, wenn ein anderes Team-Mitglied den Block gerade bearbeitet.
- **Eigene Team-Übersichtsseite (`team.phtml`, `module.php`, `lang/de.php`, `lang/en.php`):** Neue Topbar-Seite **Team** (`getTeamAction`) mit KPI-Karten (Benutzer, Projekte mit Team, Scans/Blöcke in Bearbeitung), zentraler Team-Verwaltung pro Projekt, Benutzer- & Statistik-Tabelle inkl. Projekt-Badges sowie Live-Liste aller aktuell übernommenen Scans und Blöcke mit Direktlink zum Editor.
- **Benutzer-Audit bei Webtrees-Imports (`Migrations.php`, `Repository.php`, `module.php`, `team.phtml`):** `htr_imports` speichert jetzt `user_id` und `user_name` für jeden über das HTR-Modul neu angelegten (`created`) oder aktualisierten (`appended`/`linked`) Webtrees-Eintrag. Die Team-Statistik zeigt **Neu angelegt** und **Aktualisiert** direkt pro Benutzer an (SQL `GROUP BY`).
- **Mausrad-Zoom auf dem Kirchenbuchblatt (`editor.js`, `htr-v2.css`):** Die linke Scan-Ansicht im Editor lässt sich jetzt per **Mausrad (`100 % – 500 %`, cursor-zentriert)** und kompakter `− / 100% / +`-Leiste zoomen; alle Block-Rahmen und Linien skalieren pixelgenau mit, sodass sich Blöcke auch auf dichten Doppelseiten präzise verschieben, anpassen und zeichnen lassen.
- **Fix abgeschnittene schiefe Zeilen bei `↻` Einzelzeilen-OCR (`editor.js`, `module.php`):** `syncLineBoxFromBaseline()` hat `ln.h` bei schiefen Linien nicht an `max(ys) - min(ys)` angepasst, sodass bei aufsteigenden/abfallenden Zeilen eine Hälfte abgeschnitten wurde. Sowohl `editor.js` als auch `postRecognizeLineAction()` berechnen den Crop jetzt exakt über die volle Spannweite der gesetzten Baseline (`min(y) - 0.019` bis `max(y) + 0.008`), inkl. verbessertem `maskCropToBaseline()`.
- **Auto-Markierung beim Öffnen im Editor (`module.php`, `team.phtml`):** Ein freier Scan wird beim Öffnen im Editor automatisch als in Bearbeitung markiert; fehlende Team-DB-Spalten (inkl. `htr_imports.user_id`) werden mit Direktlink zur Modul-Einrichtung gemeldet.
- **SQL-Präfix-Fix für Team-Import-Statistiken (`Repository.php`):** `listImportStatsForProject()` nutzt `select([...])` + `DB::raw('COUNT(*) AS cnt')` statt `selectRaw()`, damit das Webtrees-Tabellenpräfix (`wt_`) korrekt angewendet wird.
- **Historisches `ij` → `ÿ` in der Texterkennung (`OllamaVisionProvider.php`, `GeminiVisionProvider.php`, `EntityExtractor.php`):** Wortend-`ij` (z. B. `Martij` → `Martÿ`, `Maij` → `Maÿ`, `Junij` → `Junÿ`, `Julij` → `Julÿ`) wird in neu erkannten Zeilen automatisch zu `ÿ` normalisiert; `MONTH_REGEX` und `resolveGedcomMonth()` unterstützen `ÿ` nativ.
- **Misch-Sprachprofile & Abkürzungs-Glossare (`Languages.php`, `TrainingDatasetExporter.php`, `OllamaVisionProvider.php`, `GeminiVisionProvider.php`):** Neue Extra-Sprachen `de_kurrent_la` (*Deutsch (Kurrent) + Latein*), `de_suetterlin_la` (*Deutsch (Sütterlin) + Latein*) und `pl_la` (*Polnisch + Latein*), sauber auf die bestehenden Trainings-Datasets gemappt. Erweiterte Prompt-Hinweise für polnische Diakritika (`ą ć ę ł ń ó ś ź ż`) sowie historische Abkürzungen aller Eintragsarten (`cop.`, `despons.`, `spons.`, `obiit`, `def.`, `sep.`, `sepult.`, `aet.`, `ann.`, `inf.`, `ux.`, `fil.`, `nat.`, `bapt.`, `patr.`, `compatr.`, `test.`).
- **4-Spalten- & vertikale Spaltentrennung (`BlockSegmenter.php`):** `two_col` trennt Doppelseiten jetzt in **4 Spalten** (je 2 pro Buchseite); `blocks` erkennt vertikale Spalten-Lücken per Tinten-Projektion (`detectVerticalColumns()`, inkl. Schutz vor dunklen Scan-Rändern) für tabellarische Vordrucke und freie Kästchen.
- **Liste unsicherer / nicht lesbarer Einträge je Projekt (`Repository.php`, `module.php`, `project_detail.phtml`, `editor.phtml`, `editor.js`, `lang/de.php`, `lang/en.php`):** Neue Karte auf der Projektseite listet alle gespeicherten Blöcke mit `[?]`, `[??]`, `...` oder `Wort?` (inkl. orangen Token-Badges, Textauszug & klickbarem **`X... ↗`**-Link zur importierten Person/Familie im Stammbaum). **„Editor öffnen“** springt über `&block_id=...` direkt zum jeweiligen Block. Mit clientseitiger **Seitenaufteilung** (`1..n`, Standard **`10`**, wählbar **`10` / `20` / `50` / `100`**, kompakte `…`-Fensterung ab 10 Seiten). SQL-Vorfilter in `listBlocksForProject()` & deterministische Sortierung (`sort_order, id`).
- **Aufgeräumter Editor — Zeilen als einziger Bearbeitungsbereich (`editor.phtml`, `editor.js`):** Das doppelte Textfeld **„Erkannter Text (bearbeitbar)“** ist ausgeblendet (läuft nur noch intern als Sync-Puffer). Änderungen in `Z1`, `Z2`, … sowie `↻`-Zeilen-OCR und `KI-Vorschlag übernehmen` aktualisieren die Markierungen-Vorschau und den gespeicherten Block-Text live. Die Platzhalter-Buttons stehen jetzt direkt über den Zeilen.
- **Sofortiger Upload-Workflow ohne langsamen LLM-Block (`module.php`):** `finalizeUploadedScan()` startet beim Upload **keine** langsame KI-Layout- oder Vollseiten-Texterkennung mehr, sondern segmentiert die Blöcke sofort per **`PHP-GD`** (~`200 ms`) und leitet **immer direkt zur Layout-/Block-Prüfung (`LayoutConfirm`)** weiter, damit alle Blöcke vor der Texterkennung angepasst werden können.
- **Vollständige i18n-Verdrahtung (`layout_confirm.phtml`, `editor.phtml`, `install.phtml`):** Alle 8 Views nutzen durchgängig die Sprachkataloge `de.php` / `en.php` (`274/274` Keys, `diff=0/0`).

## [2.0.0-alpha.11] - 2026-12-27

### Anleitungsseite, freie Modellwahl, Quellen-Bildanhang & Kurrent-/Taufdatum-Fixes

- **Eigene Anleitungsseite & freie Modellwahl (`help.phtml`, `module.php`, `settings.phtml`, `projects.phtml`, `project_detail.phtml`, `lang/de.php`, `lang/en.php`):** Neue Route `Help` (`getHelpAction`) mit vollständiger, komplett übersetzter Einrichtung (PowerShell, Tailscale, Firewall, Nginx `413`, Linux-`storage/`- & SFTP-Rechte, Editor-Workflow) sowie Modellvergleich für 8 GB VRAM (`gemma4`/`gemma4:e4b`, `qwen3.5:4b`, `qwen3.5:9b`, `qwen2.5vl:7b`, `frob/unlimited-ocr`, `inclusionAI/ArmorOCR-GGUF`, `gemma4:31b` + Hinweis zu `Muse Glimmer 1.5`). In den Einstellungen ermöglichen `<datalist>` und Schnellwahl-Buttons (mit aktiver blauer Hervorhebung) die freie Modellwahl; Sprachkataloge `de.php`/`en.php` geprüft (**`228/228`** Keys, **`0`** fehlend/leer/Platzhalter-Fehler).
- **Kompakter Bildausschnitt als Quellen-Bildanhang (`BlockMediaAttachment.php`, `BaptismImporter.php`, `EntryImporter.php`, `module.php`):** Beim Import nach Webtrees wird der Block-Ausschnitt (ohne Overlay-Linien) automatisch auf max. **`1400 px`** Breite skaliert, auf weißer JPEG-Fläche gerendert (keine schwarzen Hintergründe bei transparenten PNG/WEBP-Ausschnitten), als kompaktes JPEG (`Qualität 78`, Fallback `65` ab `250 KB`) unter `htr_crops/htr_<projekt>_<jahr>_s<seite>_b<block>.jpg` im Stammbaum-Medienordner abgelegt und als `0 @@ OBJE` direkt im Quellen-Zitat (`3 OBJE @M...@` bzw. `2 OBJE @M...@`) verlinkt. Vorab-Prüfung verhindert verwaiste `OBJE`-Einträge bei fehlerhaften Importen.
- **Kurrent- & Taufdatum-Fixes (`OllamaVisionProvider.php`, `GeminiVisionProvider.php`, `EntityExtractor.php`, `BaptismImporter.php`):** Prompt-Leakage (`Hans [oder: Hanns]`) entfernt; Regeln für Geminations-/Nasalstrich (`m̄` = `mm`, `n̄` = `nn`), strikte Trennung `gebohren`/`geb.` vs. `getauft`/`getaufft`/`get.` sowie Verbot von Halluzinationen bei kurzen Zeilen ergänzt; `get.`/`getauff.` und `zu <Ort> <Name>, getauft/get.` in `EntityExtractor`; automatischer `bapt_date`-Fallback in `BaptismImporter`, falls das Feld leer blieb.
- **Settings-Fixes (`settings.phtml`, `module.php`):** `$tr`-Fallback vor die Topbar verschoben, `<html lang="<?= $e($langCode ?? 'de') ?>">` gesetzt, 7 vorhandene i18n-Keys verdrahtet (`status.saved`, `settings.updates_title`, `settings.check_update`, `settings.run_update`, `settings.log_title`, `settings.clear_log`, `settings.log_empty`), lokaler Preset-Button überschreibt keine gewählte Modellauswahl mehr, Seitentitel über `LocaleHelper::tr('settings.title')`.
- **Dichte Doppelseiten & Block-Zeichnen (`BlockSegmenter.php`, `layout_confirm.phtml`, `editor.js`, `htr-v2.css`, `module.php`):** Feinere Erkennung blasser Kurrent-Zeilen (`threshold=p25+0.16*spread`, `minBlockH=0.014`), Mittelwert-geklemmtes `$padY` (keine unnötigen Block-Überlappungen), Höhen-Kalibrierung über manuelle Blöcke (`target_block_h` + `splitTallBlockByInkValley()`), steigert Erkennung auf dichtem Testscan von **`16` → `44` Blöcke (`22/22`)**. Manuelle/bestehende Blöcke werden in `LayoutConfirm` vorgeladen, beim automatischen Erkennen gemischt statt gelöscht und bei Rand-Änderungen geschützt (`applyMargins`). Durchgehendes Schnell-Zeichnen (`Esc` beendet), überlappendes Zeichnen (`pointer-events: none`), dünne Einzeiler (`h>=0.012`) und kompakte Labels.
- **Ollama Thinking-Schutz (`OllamaVisionProvider.php`):** `'think' => false` gegen leere Antworten bei `qwen3.5`/`gemma4`, Fallback auf `transcription`/`lines` und klare Fehlermeldung bei leerem `message.content`.
- **Silbentrennung, Jahreswechsel & Jahr-Übernahme (`EntityExtractor.php`, `BaptismImporter.php`, `module.php`, `editor.js`):** Getrennte Wörter über Zeilenumbrüche (`-`, `–`, `=`, `¬`, soft-hyphen, z. B. `ge-\ntauft` → `getauft`) werden für die Feld-Erkennung wieder zusammengefügt (Originaltext im Editor bleibt unverändert). Das Feld **`Jahr`** unten wird beim Erkennen (`Felder aus Text erkennen` / `Block speichern`) direkt in Geburts- und Tauffelder übernommen. Bei Jahreswechsel (**`NOV`/`DEC` → `JAN`/`FEB`** ohne explizites Jahr) erhöht `EntityExtractor::applyYearRollover()` das Tauf-/Begräbnisjahr automatisch um **`+1`**.
- **Intelligentes „Alle Blöcke erkennen“ mit Kontext (`editor.js`, `module.php`, `OllamaVisionProvider.php`, `GeminiVisionProvider.php`):** Fertige Blöcke (`imported` oder `edited` **ohne** `[?]`, `[??]`, `...`, `Wort?`) werden komplett übersprungen. Unfertige Blöcke werden normal erkannt; fertige Blöcke **mit** unleserlichen Markern übergeben ihren bereits gelesenen Text als `is_partial_context`, sodass die KI gezielt nur die unleserlichen Wörter prüft und ergänzt.
- **Orange Markierung für Vorschläge in fertigen Blöcken (`editor.js`):** Wird in einem bereits fertigen Block ein unleserliches Wort vorgeschlagen, färbt sich der Block-Tab oben **orange (`!`)** mit Tooltip der Änderungen und es erscheint eine kompakte Hinweis-Leiste mit **„Speichern“** / **„Verwerfen“**. Beim Verwerfen werden Text **und** Entitäten wiederhergestellt (bei Speicherfehler bleibt die orange Markierung erhalten). Nach erfolgreichem Speichern oder Verwerfen springt die Tab-Farbe sofort wieder auf normal zurück.
- **Prompt-Budget-Optimierung (`OllamaVisionProvider.php`):** Bei aktiver Teil-Kontext-Prüfung (`is_partial_context`) wird der Kontext auf `600` Zeichen begrenzt und Few-Shot-Beispiele auf `1` reduziert, um `num_ctx=4096` bei lokalen 7B-Modellen schlank zu halten.
- **Lokales Ollama ohne API-Key vereinfacht (`setup/start_ollama.ps1`, `setup/start_ollama.sh`, `module.php`, `settings.phtml`, `help.phtml`, `lang/de.php`, `lang/en.php`):** 1-Klick-Startskripte für **Windows** und **Linux** (starten `ollama serve` auf `0.0.0.0:11434`, laden das Modell, geben die Tailscale-URL aus) sowie Button **„Modell auf Server laden“** (`/api/pull`) direkt in den Einstellungen.

## [2.0.0-alpha.10] - 2026-12-27

### i18n-Katalog (`de` / `en`), frei skalierbarer Zoom, Einzelzeilen-OCR & GEDCOM-Fixes

- **Vollständige i18n-Grundlage (`resources/lang/de.php`, `resources/lang/en.php`, `LocaleHelper.php`):** Deutsche (`de` DACH) und englische (`en` Fallback für alle anderen Webtrees-Sprachen) Sprachkataloge inkl. `LocaleHelper::tr($key, $params)` in `module.php`, `projects.phtml`, `project_detail.phtml` und `editor.phtml` eingebunden.
- **Zoom-Fenster & Anfasser:** Komplett **angedockt über die volle Breite** direkt über dem Split-Editor (überdeckt weder Menü noch Eingabefelder), Höhe frei nach unten ziehbar (`resize: vertical`), Zoom per Mausrad (`50 % – 400 %`), Höhe & Zoomstufe gemerkt; dynamische SVG-`viewBox` für runde **`18 px`/`16 px`** Anfasser; 5-Abschnitte gebogene Grundlinien.
- **Schiefe Zeilen & `dito`-Filter (`module.php`, `editor.js`, `EntityExtractor.php`):** `postRecognizeLineAction()` maskiert bei schrägen/gebogenen Grundlinien (`baseline`) per PHP-GD alle Pixel außerhalb eines schmalen Bands entlang der Linie weiß aus, damit Nachbarzeilen über/unter der Linie nicht mitgelesen werden. `dito`, `dtto`, `ditto`, `eodem`, `eod`, `ejusdem`, `hujus`, `idem`, `ibidem` werden nie mehr als Personenname (z. B. `Täufling`) gewertet.
- **Trainingsstatus-Auswertung in den Einstellungen (`settings.phtml`, `module.php`, `lang/de.php`, `lang/en.php`):** Neue komplett übersetzte Karte zeigt exportierte Zeilen (TrOCR), Blöcke (VLM-JSONL), offene Entwürfe, Ø CER, Fortschrittsbalken bis 100 saubere Zeilen, Status-Badge (`Bereit zum Training` / `Noch Daten sammeln`) sowie den **Live-Datenbankstand aller Projekte** (mit Export-Hinweis, falls noch nicht exportiert). `maskCropToBaseline()` um `imagecolorclosest`-Fallback ergänzt.
- **Settings-Layout & Speichern-Leiste (`settings.phtml`):** Oberen Bereich in klar getrennte Sektionsboxen (**Allgemein**, **Gemini Vision API**, **Ollama Vision**) mit exaktem 2-Spalten-Raster (`align-items: start`, keine versetzten Dropdowns mehr) gegliedert; prominente sticky Speichern-Leiste mit grünem Primary-Button; sämtliche Sektions-Labels über `$tr(...)` angebunden.
- **Einzelzeilen-Texterkennung `↻` (`postRecognizeLineAction`):** Liest gezielt den Text einer manuell gesetzten Zeile aus, ohne Linien/Ankerpunkte zu überschreiben.
- **Editor-Persistenz & Komfort:** Alle 7 Quellen-/XREF-Felder pro Block (`#1`, `#2`, …) gespeichert; Auto-Zähler `Eintrag Nr. +1` nach Import; Import-Prüfdialog; `✓`-Haken bleibt nach erneutem Speichern erhalten (`•` für bearbeitet); doppelte Leerzeichen beim Speichern entfernt; `OFB-Plate-Platzhalter` folgen aktivem Cursor; Webtrees-Ortsvorschläge (`SearchService::searchPlaces()`); getrennter `Geburtsort` & gemerkter `Taufort`.
- **GEDCOM- & Ollama-Fixes:** `BAPM` („Taufe“) statt `CHR` („Kindstaufe“); Namen ohne Nachnamen als `Vorname //`; `repeat_penalty: 1.18` + UTF-8-sichere JSON-Rettung gegen `[??]`-Endlosschleifen; `d 2. Martij.` ohne Punkt erkannt; `zu Plate` aus Personennamen entfernt.

## [2.0.0-alpha.9] - 2026-12-26

### Alle Eintragsarten, Datencheck-Vorprüfung, `CAL`-Geburtsjahr & Nicht-Überschreib-Schutz

- **Erweiterte Eintragsarten & Vision-Prompts:** Spezifische Fokus-Hinweise für alle 5 Eintragsarten (`taufe`, `heirat`, `beerdigung`, `konfirmation`, `allegata`) sowie neue optionale Felder für `heirat` (`groom_birth`, `groom_parents`, `bride_birth`, `bride_parents`, `witnesses`) und `beerdigung` (`age`, `origin`, `parents`, `spouse`, `witnesses`).
- **Pre-Import-Plausibilitätsprüfung (`PlausibilityChecker.php`):** Prüft vor dem Import biologische/zeitliche Plausibilität (`FUTURE_DATE`, `BAPTISM_BEFORE_BIRTH`, `BURIAL_BEFORE_DEATH`, Eltern-Alter/-Tod, `LIFESPAN_TOO_HIGH`, `MARRIAGE_TOO_YOUNG`/`AFTER_DEATH`, `CONF_TOO_YOUNG`, `MISSING_SURNAME`) inkl. deutscher und ISO-Datumsformate.
- **`CAL`-Geburtsjahr & Nicht-Überschreib-Schutz (`EntryImporter.php`, `BaptismImporter.php`, `editor.phtml`, `editor.js`):** Errechnet `CAL <Jahr>` aus dem Sterbealter nur wenn kein besseres `BIRT`/`CHR`-Datum vorliegt; bestehende Personen/Familien (`person_xref`/`family_xref`) werden niemals überschrieben, sondern nur um eine weitere `SOUR`-Quelle ergänzt.
- **DuplicateChecker- & Review-Fixes:** Korrektes Konfirmationsalter-Matching (11–18 Jahre), Braut-Fallback bei `heirat`/`allegata`, `person_xref` ohne Namensfeld, fehlendes `1 BURI` ergänzen und präzisiertes `parseAgeYears()`.
- **Fix aktiver Stammbaum (`module.php`, `projects.phtml`):** Webtrees 2.2 übergibt den Stammbaum als Route-Attribut (`$request->getAttribute('tree')`), nicht nur als Query-Parameter (`?tree=...`). Neues `resolveTreeName($request)` an allen 9 Stellen sowie Bevorzugung des gespeicherten `$project->tree_name` auf Detail-, Layout- und Projektkarten verhindern den Rücksprung auf den ersten Stammbaum in der Liste.
- **Mouseover-Hilfen & Projektkarten (`projects.phtml`, `project_detail.phtml`, `editor.phtml`, `settings.phtml`, `htr-v2.css`):** `?`-Tooltips für `Quelle XREF`, `Person XREF`, `Familie XREF`, `Eintrag Nr.` (optional, manuell nach Seite/Jahr), Provider/API-Felder, `Ø CER` und `ff-only`-Updates; gespeichertes `tree_name`- und `Quelle: S...`-Badge direkt auf jeder Projektkarte.
- **Chunked Upload (512 KB) & Copy/Paste (`Strg+V`) (`module.php`, `project_detail.phtml`):** Große Scans werden automatisch verlustfrei in 512-KB-Teilen über `UploadPageChunk` hochgeladen (Fortschrittsbalken, max. 60 MB, umgeht strikte `1 MB`-Nginx-Reverse-Proxy-Limits). Bildausschnitte (z. B. `Win+Shift+S`) können direkt per `Strg+V` mit Vorschau und editierbarem Dateinamen in das Projekt eingefügt werden.
  - **Review-Fixes:** Projekt-Prefix für Chunk-Dateien (`p{id}_{uploadId}`), Streaming-Assembly per `stream_copy_to_stream()`, Aufräumen veralteter Chunks (> 1 Std.) sowie bei Fehlern, `1 MB`-Chunk-Größenlimit, explizite JPG/PNG/WEBP-Prüfung client- & serverseitig, expliziter Schreibrechts-Check (`is_dir`/`is_writable`) mit `try/catch`-JSON-Fehlerausgabe und Race-Condition-Guard in `pasteImg.onload`.
- **Doku (`README.md`, `settings.phtml`):** Schritt-für-Schritt-Anleitung für lokale Ollama-GPU über Tailscale inkl. PowerShell-Befehlen, Avast-Firewall-Check, Nginx-`413`-Tipp und `storage/`-Schreibrechten für Linux-Server (`chown www-data:www-data`).
- **Verbesserte Block-Trennung dichter Kirchenbuchseiten (`BlockSegmenter.php`, `module.php`):** Automatischer Schutz, wenn Ollama/Gemini nur ≤ 2 Blöcke mit ≥ 60 % Halbseitenhöhe zurückgibt (automatisches Nach-Segmentieren per PHP-GD in Einzel-Einträge). Verfeinerte Schwellen (`gapSplitThreshold` `1.25/0.45`, `outdentThreshold` `2.5 %`) erhöhen die Trennung auf echten 48-MP-Scans auf **`16 / 15 / 14` Einzel-Blöcke** (~200 ms).
- **Fix FK-Constraint-Fehler `1452` (`Repository.php`):** `updateBlockRecognition()`, `replaceBlockLines()` und `replaceBlockEntities()` prüfen jetzt vor dem Schreiben in `wt_htr_lines`/`wt_htr_entities`, ob der Block noch existiert — verhindert Abstürze, wenn ein Block während eines laufenden Erkennungslaufs gelöscht wurde.
- **Fix `504 Gateway Time-out` bei „Alle Blöcke erkennen“ (`resources/js/editor.js`):** Erkennung läuft jetzt **sequenziell pro Block** (ein kurzer HTTP-Request statt einem langen Batch > 60 s Nginx-Timeout) mit Live-Fortschritt (`Erkenne Block X / Y…`), direkter UI-Aktualisierung je Block und deaktivierten Buttons während des Laufs.
- **Taufpaten vs. Zeugen & Rollen-Schlüsselwörter (`EntityExtractor.php`, `OllamaVisionProvider.php`, `GeminiVisionProvider.php`):** `Paten`, `Pathen`, `Gefattern`, `Gevattern`, `Taufpaten`, `Zeugen`, `Trauzeugen`, `Testes` & `Compatres` werden strikt als Marker erkannt (nie als Personennamen). Bei `taufe` werden Taufpaten (`godparent`) und Zeugen (`witness`) getrennt extrahiert; bei `heirat`, `allegata`, `beerdigung` und `konfirmation` werden `witness` und passende Berufs-Rollen (`groom`/`deceased`) verwendet.
- **Klickbarer Link nach Import (`module.php`, `resources/js/editor.js`):** Die neue/aktualisierte XREF (z. B. `X18349`) in der Import-Erfolgsmeldung ist jetzt direkt als Link verknüpft und öffnet die Person/Familie in einem neuen Tab (`target="_blank"`).
- **Getrennter Geburts- & Taufort (`EntryTypes.php`, `BaptismImporter.php`, `resources/js/editor.js`):** Neues Feld **`Taufort (bleibt gemerkt)`** (`bapt_place`, `1 CHR\n2 PLAC`), getrennt vom **`Geburtsort`** (`place`, `1 BIRT\n2 PLAC`). Der zuletzt gewählte Taufort bleibt pro Stammbaum in `localStorage` vorgemerkt, bis ein anderer gewählt wird; bei leerem Taufort fragt der Import nach, ob der Geburtsort übernommen werden soll.
- **Review-Fixes & Optimierungen (`EntityExtractor.php`, `module.php`, `BaptismImporter.php`, `resources/js/editor.js`):** Orts-Stoppwörter (`zu`/`in`/`ex`) in `taufe` und `heirat`/`allegata` verhindern `zu Plate` im Personennamen; `$gdBlocksCache` verhindert doppeltes Dekodieren von 48-MP-Scans beim Halbseiten-Fallback; Wortgrenzen-Regex beim Verlinken der importierten XREF; redundantes `$chrPlace` in `BaptismImporter` entfernt.
- **Fix `CHR` → `BAPM` (`BaptismImporter.php`, `EntryTypes.php`, `EntryImporter.php`):** Webtrees übersetzt `1 CHR` im Deutschen als **„Kindstaufe“** und `1 BAPM` als **„Taufe“**. Neue Taufen werden jetzt korrekt als `1 BAPM` angelegt; beim `CAL`-Check werden `BIRT`, `BAPM` und `CHR` berücksichtigt.
- **Platzhalter-Buttons folgen aktivem Cursor (`resources/js/editor.js`):** Die `OFB-Plate-Platzhalter` (`Wort?`, `[?]`, `[??]`, `...`, `...?`, `[Auflösung]`) fügen sich jetzt genau an der Cursor-/Markierungsposition im zuletzt fokussierten Textfeld ein — egal ob **Erkannter Text** oder eine einzelne Zeile **`Z1`, `Z2`, …** (ohne Fokus-Verlust beim Klick).
- **Webtrees-Ortsvorschläge (Autocomplete) (`module.php`, `editor.phtml`, `resources/js/editor.js`):** Alle Ortsfelder (`Geburtsort`, `Taufort`, `Heiratsort`, `Herkunft`, `Sterbe-/Beerdigungsort`) schlagen ab 2 Zeichen direkt die vorhandenen Schreibweisen aus dem Webtrees-Stammbaum vor (`SearchService::searchPlaces()`, gedrosselt mit Cache via `<datalist>`).
- **Gebogene Zeilen-Baselines, größerer Zoom & farbige Anfasser (`module.php`, `htr-v2.css`, `resources/js/editor.js`):** `postDetectLinesAction()` tastet jede erkannte Zeile jetzt in **5 horizontalen Abschnitten** (78.-Perzentil der Tinte) ab, um schiefe/gebogene Handschrift automatisch nachzuzeichnen. Zoom-Viewport auf `min-height: 220px; max-height: 68vh` vergrößert. **Endpunkte** vorne/hinten sind groß & **orange** (`#f97316`, echte `18 px` Ø), per **Doppelklick** gesetzte mittlere Ankerpunkte sind **blau** (`#0ea5e9`, echte `16 px` Ø) — Fix der dynamischen SVG-`viewBox` verhindert flachgedrückte 1-Pixel-Anfasser bei breiten Blöcken.
- **Einzelzeilen-Texterkennung `↻` (`module.php`, `editor.phtml`, `resources/js/editor.js`):** Neuer `↻`-Button direkt an jeder Zeile (`Z1`, `Z2`, …) ruft `postRecognizeLineAction` auf — schneidet **nur den Ausschnitt der gesetzten Linie** zu und liest deren Text mit dem gewählten Provider neu aus, **ohne** die gesetzten Linien/Ankerpunkte zu löschen oder neu zu berechnen. Warnhinweis im Bestätigungsdialog von „Zeilen erkennen“ ergänzt.
- **Fix verlorener `✓`-Haken an Blöcken (`module.php`, `resources/js/editor.js`):** `postSaveBlockAction()` überschrieb `status = 'imported'` bisher zurück auf `'edited'`, sobald man nach dem Import nochmals speicherte. `'imported'` bleibt jetzt dauerhaft erhalten (`✓`); gespeicherte, noch nicht importierte Blöcke zeigen **`•`** (inkl. Tooltip).
- **Gemerktes Jahr & Buchseite, Auto-Zähler `Eintrag Nr.` & Import-Prüfdialog (`resources/js/editor.js`):** Alle 7 Quellen-/Verknüpfungsfelder (`Buchseite`, `Jahr`, `Eintrag Nr.`, `Qualität`, `Quelle XREF`, `Person XREF`, `Familie XREF`) werden **je Block (`#1`, `#2`, …)** in `localStorage` gespeichert und beim erneuten Auswählen exakt wiederhergestellt. Noch unbearbeitete Blöcke erben `Buchseite`, `Jahr` und die nach erfolgreichem Import automatisch um `+1` hochgezählte `Eintrag Nr.`. Vor dem Schreiben in Webtrees zeigt ein kompakter Bestätigungsdialog alle Angaben zur Kontrolle.
- **Fix Ollama `[??]`-Endlosschleife (`OllamaVisionProvider.php`):** `repeat_penalty: 1.18`, `repeat_last_n: 64` und `num_predict: 768` stoppen Wiederholungsschleifen bei kleinen Zeilenausschnitten. Zusätzlich rettet ein Fallback abgeschnittenes `{"text":"...`-JSON (UTF-8-sicher via `json_decode`) und fasst wiederholte `[??] [??] [??]`-Folgen zu `[??]` zusammen.
- **Doppelte Leerzeichen beim Speichern bereinigen (`module.php`, `resources/js/editor.js`):** Fasst mehrfache Leerzeichen/Tabs pro Zeile beim Speichern von Block-Text und `Z1`/`Z2`-Zeilen automatisch zu einem einzelnen Leerzeichen zusammen (Zeilenumbrüche bleiben erhalten).
- **Zoom-Fenster frei skalierbar, Mausrad-Zoom & gemerkte Größe (`htr-v2.css`, `resources/js/editor.js`):** Zoom-Ansicht per **Mausrad** zoombar (`50 % – 400 %`), an den Kanten frei **nach unten und rechts** (auch über die komplette Seitenbreite) ziehbar (`resize: both`), Größe & Zoomstufe bleiben via `localStorage` für nachfolgende Einträge erhalten.
- **Fix GEDCOM-Namen ohne Nachnamen (`BaptismImporter.php`, `EntryImporter.php`):** Personen ohne Nachnamen werden jetzt GEDCOM-konform mit **` //`** gespeichert (z. B. `Peter //` statt nur `Peter`).
- **Sprach-Helper mit Englisch-Fallback (`src/Helpers/LocaleHelper.php`, `module.php`):** DACH-Sprachen (`de`, `de-DE`, `de-AT`, `de-CH`, `de-LU`, `de-LI`) bleiben Deutsch; alle anderen Webtrees-Sprachen fallen sauber auf Englisch zurück (`LocaleHelper::t($de, $en)`), direkt in `title()` / `description()` eingebunden.
- **Fix Datumspräfix ohne Punkt (`EntityExtractor.php`):** `(?:d\.?|den)` erkennt jetzt auch `d 2. Martij.` / `d 27. Febr.` ohne Punkt nach `d`.

## [2.0.0-alpha.8] - 2026-12-25

### PHP-GD-Zeilenerkennung, skalierbarer Zoom, Trainingsdaten-Export & alle 5 Eintragsarten

- **PHP-GD-Zeilenerkennung & Zoom (`module.php`, `editor.phtml`, `editor.js`, `htr-v2.css`, Commit `521fb4c`):**
  - Automatische Zeilenerkennung per PHP-GD Tinten-Dichte-Analyse direkt im Block.
  - Skalierbares Block-Zoom-Panel mit interaktiven SVG-Baselines und Bestätigungsdialog vor dem Überschreiben.
- **Trainingsdaten-Export & CER-Tracking (`src/Services/TrainingDatasetExporter.php`, `module.php`, `resources/views/project_detail.phtml`):**
  - Zeigt in der Projektübersicht geprüfte Blöcke, saubere Blöcke (ohne `[?]`/`...`), Zeilen, offene KI-Entwürfe und die durchschnittliche **CER** (KI-Rohtext vs. manuelle Korrektur).
  - Exportiert per Button in beide Formate:
    - **Zeilen-Level (TrOCR):** `training/datasets/<script>/{images,labels}/` (kompatibel mit `training/train_script_model.py`).
    - **Block-Level (VLM / Ollama-LoRA):** `training/datasets/<script>/block_dataset.jsonl` inkl. Block-Crop und Entitäten.
    - Optional separat: ungeprüfte KI-Entwürfe nach `draft_blocks.jsonl` (strikt getrennt von geprüften Trainingsdaten).
- **Alle 5 Eintragsarten End-to-End (`src/Services/EntryImporter.php`, `src/Domain/EntryTypes.php`, `module.php`):**
  - Webtrees-Import zusätzlich für **`heirat`** (`FAM` + `MARR`), **`beerdigung`** (`INDI` + `DEAT`/`BURI`), **`konfirmation`** (`INDI` + `CONF`) und **`allegata`** (`FAM` + `NOTE`/`SOUR`). `taufe` wird weiterhin an `BaptismImporter` delegiert.
- **Review-Fixes & Optimierungen:**
  - `TrainingDatasetExporter::hasUncertainMarkers()` erkennt `Wort?` auch unmittelbar vor Satzzeichen (`Sophir?,`, `Wort?.`).
  - N+1-Abfrage in `TrainingDatasetExporter::statsForProject()` durch gebündelte `whereIn`-Zeilenzählung ersetzt.
  - `EntryImporter::importBurial()` erzeugt `1 BURI` nur noch bei tatsächlich vorhandenem Beerdigungsdatum.
- **Einheitliches Modell & Active-Learning-Training (`training/train_script_model.py`):**
  - Neues sprachunabhängiges Namensschema **`webtrees-htr-base-v1`** (und **`webtrees-htr-<projekt>-v1`** als spezialisiertes Fine-Tune, das automatisch vom neuesten `webtrees-htr-base-*`-Checkpoint erbt).
  - Lädt standardmäßig alle Schriftordner kombiniert (`--script all`), gewichtet Korrekturen/Teacher-Fehler (`CER > 0` aus `block_dataset.jsonl`) per `WeightedRandomSampler` (`--error-weight 2.5`) und hält bestätigte Erfolge bei Gewicht `1.0`.
  - Deterministischer 90/10 Train/Eval-Split mit Holdout-CER-Gate (`checkpoint-best` wird nur bei Verbesserung überschrieben), `training_meta.json`, `--dry-run`-Modus und `torch.optim.AdamW`-Fallback.
- **Halbseiten-Block-Erkennung (`src/Services/BlockSegmenter.php`, `module.php`, `resources/views/layout_confirm.phtml`):**
  - Neuer deterministischer Standard-Modus **`Schnell (PHP-GD, Halbseiten)`**: zerlegt Doppelseiten (`double_lr` / `two_col`) am Buchfalz (`split_ratio`) in linke und rechte Halbseite und trennt Taufeinträge anhand von Trennstrichen, vertikalen Lücken und Einzügen/Ausrückungen am linken Rand.
  - Bei Wahl eines Vision-LLM (`ollama`/`gemini`) werden Doppelseiten jetzt ebenfalls vorher in Halbseiten zugeschnitten und auf die Gesamtseite zurückprojiziert (mit automatischem PHP-GD-Fallback).
  - **Optimierung an echten 8300×5800-Scans:** Adaptive Papier-Hintergrundschwelle (75.-Perzentil), Ausblenden schwarzer Scanner-Ränder (`ink > 0.72`), robuste `p25`/`p90`-Zeilenschwelle statt `max()`, straffes horizontales Text-Trimming und PHP-8.5-sauberes `unset($im)` statt veraltetem `imagedestroy()`. Ergebnis auf den 3 Projekt-Scans: von `3 / 4 / 11` (inkl. Rändern) auf **`15 / 13 / 12` saubere Blöcke** in jeweils **~200 ms**.
- **Benutzerlevel für Webtrees-Menü (`module.php`, `resources/views/settings.phtml`):**
  - Konfigurierbare Mindest-Rolle **`menu_min_role`** (`admin`, `manager`, `moderator`, `editor`, `member`; Standard: `manager`) in den Provider-Einstellungen.
  - Steuert die Sichtbarkeit in `getMenu()` sowie den Zugriff auf die HTR-Arbeitsseiten; Einstellungen/API-Keys und Webtrees-Import bleiben sicherheitsbewusst auf `Manager`/`Admin` beschränkt.
- **Fix `Erkennen`-Button in der Seitenübersicht (`module.php`):**
  - `postRerunPageAction` überspringt nicht mehr pauschal jeden Block mit `corrected_text !== ''` (auch unbearbeitete `detected`-Blöcke), sondern schützt gezielt `imported`, `edited` und manuell geänderte Texte (`corrected_text !== raw_text`).
  - Aussagekräftige Rückmeldung, wenn nichts aktualisiert wurde (zeigt genau an, wie viele Blöcke bereits importiert, manuell bearbeitet oder ohne Text-Antwort waren).
- **HTR-Logdatei & Log-Viewer (`src/Services/HtrLogger.php`, `module.php`, `resources/views/settings.phtml`):**
  - Rotierendes Logfile `storage/logs/htr.log` (max. 2 MB, automatisches Maskieren von `AIza...` / `Bearer ...` Keys).
  - Protokolliert `RerunPage`, `ExportTraining` und `Import`; die letzten 120 Zeilen sind direkt unter **Provider & API** einsehbar und per Button leerbar (nur Manager/Admin).
- **Strikter Schutz von Benutzertexten (`src/Services/TextMerge.php`, `module.php`, `resources/js/editor.js`):**
  - Das Modell überschreibt Benutzertext (`corrected_text`) **nie** mehr komplett.
  - Bei erneutem Lauf werden gezielt **nur fragliche Wörter** (`Wort?`, `[?]`, `[??]`, `...`, `...?`) anhand von Nachbar-Ankern ergänzt (Satzzeichen bleiben erhalten; die KI-Gesamtausgabe wird zum Vergleich in `raw_text` gespeichert).
- **Zeilenerkennung & interaktive Baseline-Ankerpunkte (`module.php`, `resources/js/editor.js`, `resources/css/htr-v2.css`):**
  - `postDetectLinesAction` auf adaptive 75.-Perzentil-Hintergrundschwelle, robuste `p25`/`p90`-Zeilenschwelle, Rand-Unterdrückung, horizontales Text-Trimming und PHP-8.5-sauberes `unset($im)` umgestellt.
  - Breite unsichtbare Klickfläche (`.htr-baseline-hit`, `stroke-width: 22`) entlang jeder Linie: **Klick** setzt sofort einen neuen Ankerpunkt und **zieht ihn direkt mit**, **Rechtsklick auf Punkt** löscht den Punkt, **Rechtsklick auf Linie** (oder `×` in der Liste) löscht die ganze Zeile; `Z1`/`Z2`-Labels direkt im Zoom-Overlay.
- **Review-Fixes & eigene lokale Modelle mit Statistiken (`src/Services/LocalModelRegistry.php`, `LocalRustPythonProvider.php`, `ProviderChain.php`, `module.php`, `settings.phtml`, `editor.js`):**
  - `postRerunPageAction` schützt vorhandene Texte ebenfalls über `TextMerge::mergeUncertainWords()`.
  - Sofortiges `renderZoomBaselines()` nach dem Setzen eines Ankerpunkts im Hauptbild.
  - Neue `LocalModelRegistry`: liest alle trainierten Checkpoints unter `models/` inkl. `training_meta.json` (Samples, Hard-Examples, Holdout-CER, Loss, Epochen, Größe, Device, Datum) und sammelt Dataset-Statistiken pro Sprache (`Zeilen`, `Blöcke`, `Entwürfe`, `Ø CER`).
  - Unterstützung für **mehrere lokale Modelle**: Standard-Modell (`local_model_default`, Vorgabe `webtrees-htr-base-v1`) plus optionale Zuordnung pro Sprache (`local_model_<lang>`) direkt in **Provider & API**; `LocalRustPythonProvider` nutzt diese Auswahl automatisch.
- **Menü-Icon, Cleanup, Performance, `EntityExtractor` & Git-Updater (`resources/images/htr-icon.png`, `module.php`, `TrainingDatasetExporter.php`, `BaptismImporter.php`, `EntityExtractor.php`, `Repository.php`, `GitUpdater.php`, `project_detail.phtml`, `editor.phtml`, `settings.phtml`):**
  - Neues transparentes 512×512 Webtrees-Menü-Icon (`CB` über `HTR` vor Kirchenbuchseite) via `ModuleGlobalInterface::headContent()` eingebunden.
  - `customModuleVersion()` auf `2.0.0-alpha.8` angeglichen; veraltete `imagedestroy()`-Aufrufe in `module.php` und `TrainingDatasetExporter.php` sowie ungenutztes `BaptismImporter::normalizeGedcomDate()` entfernt.
  - Request-weiter GD-Bild-Cache in `cropBlockToTemp()` plus Downscaling (`max. 1800 px`, JPEG Q92) für schnelle Mehrfach-Blockerkennung auf 48-MP-Scans.
  - Seite löschen (`postDeletePageAction`, inkl. Scan-Datei) in der Projektübersicht; Manager-Hinweis am Import-Button im Editor für Nicht-Manager.
  - `EntityExtractor` um Muster für `heirat`, `beerdigung`, `konfirmation` und `allegata` erweitert.
  - Neuer `GitUpdater` (`src/Services/GitUpdater.php`): Versionsabgleich gegen `origin` (`postCheckUpdateAction`) und sicheres `git pull --ff-only` (`postRunUpdateAction`, nur Manager/Admin, blockiert bei uncommitteten Änderungen).
  - **Review-Fixes (`GitUpdater.php`, `module.php`):** `GIT_TERMINAL_PROMPT=0` gegen Hängen bei Git-Passwortabfragen, Schutz gegen Detached `HEAD`, `realpath()`-Pfadgrenze beim Löschen von Scan-Dateien und 1-Bild-RAM-Limit im `$gdCache` (verhindert OOM bei Mehrfach-Seitenläufen).
- **Glyphenweise Transkription, Kontext-Zusammenfassung & Duplikat-/Elternprüfung (`OllamaVisionProvider.php`, `GeminiVisionProvider.php`, `src/Services/DuplicateChecker.php`, `module.php`, `editor.phtml`, `editor.js`):**
  - Vision-Prompts verlangen jetzt **streng glyphenweises Transkribieren Buchstabe für Buchstabe** ohne Plausibilitätsraten (`[?]` / alternative Lesarten), warnen explizit vor **Mischschrift (Kurrent + Latein/Antiqua)**, nutzen bis zu 3 geprüfte Few-Shot-Einträge inkl. Entitäten und liefern getrennt im Feld `summary` eine **kontextbasierte Zusammenfassung** (im Editor in eigener Box angezeigt).
  - Neuer `DuplicateChecker` + Button **`Personen / Eltern prüfen`** im Editor: prüft vor der Personenanlage in Webtrees (über `SearchService`) auf **ähnliche Personen** (inkl. ±3 Jahre Abgleich) und **bestehende Eltern-Familien (`FAM`)** und bietet einen konkreten Vorschlag inkl. Ein-Klick-Übernahme der Familien-XREF.
- **Eintragsart-spezifische Vision-Prompts & Datencheck-Vorprüfung (`OllamaVisionProvider.php`, `GeminiVisionProvider.php`, `src/Services/PlausibilityChecker.php`, `module.php`, `resources/js/editor.js`):**
  - Alle 5 Eintragsarten (`taufe`, `heirat`, `beerdigung`, `konfirmation`, `allegata`) erhalten in `OllamaVisionProvider` (Single- & Multi-Block-Prompt) und `GeminiVisionProvider` gezielte Transkriptions-Fokushinweise für Felder, Daten und Rollen.
  - Neuer `PlausibilityChecker` (adaptiert aus `webtrees-datencheck-plugin`) prüft vor dem Import biologische und zeitliche Plausibilität (`FUTURE_DATE`, `BAPTISM_BEFORE_BIRTH`, `MOTHER_TOO_YOUNG`/`OLD`, `FATHER_TOO_YOUNG`/`OLD`, `BIRTH_AFTER_MOTHER_DEATH`/`FATHER_DEATH`, `BURIAL_BEFORE_DEATH`, `BIRTH_AFTER_DEATH`, `LIFESPAN_TOO_HIGH`, `MARRIAGE_TOO_YOUNG`/`AFTER_DEATH`, `FACT_BEFORE_BIRTH`/`CONF_TOO_YOUNG`, `MISSING_SURNAME`).
  - Parst neben GEDCOM-Daten auch deutsche (`DD.MM.YYYY`) und ISO-Daten (`YYYY-MM-DD`).
  - Ergebnis wird in `postCheckDuplicatesAction` zurückgegeben (inkl. `family_xref`-Auflösung) und im Editor unter **`Datencheck-Vorprüfung`** mit `Fehler`/`Hinweis`-Badges angezeigt.
- **Erweiterte Felder für Heirat & Beerdigung, `CAL`-Geburtsjahr & strikter Nicht-Überschreib-Schutz (`EntryTypes.php`, `OllamaVisionProvider.php`, `GeminiVisionProvider.php`, `EntryImporter.php`, `BaptismImporter.php`, `editor.phtml`, `editor.js`, `module.php`):**
  - **`heirat`:** Optionale Felder für `groom_birth`, `groom_parents`, `bride_birth`, `bride_parents` (inkl. Herkunft/Alter/Datum) sowie `witnesses` (Alter, Beruf, Herkunft).
  - **`beerdigung`:** Optionale Felder für `age` (z. B. `88 Jahre`), `origin` (Herkunft/Geburtsort), `parents`, `spouse` (Ehepartner/Witwe(r)) und `witnesses` (Alter, Beruf, Herkunft).
  - **Berechnetes Geburtsjahr (`CAL <Jahr>`):** Wird aus dem angegebenen Sterbealter berechnet (`Sterbejahr - Alter`, Säuglingsalter in Monaten/Wochen/Tagen ignoriert) — **nur** bei Neuanlage oder wenn bei einer bestehenden Person noch **kein** `BIRT`/`CHR`-Datum vorhanden ist.
  - **Globaler Nicht-Überschreib-Schutz (`person_xref` / `family_xref`):** Neues Feld `#htr-person-xref` plus `Übernehmen`-Buttons an Personentreffern in der Duplikatprüfung. Vorhandene `BIRT`/`CHR`/`DEAT`/`CONF`/`MARR`-Einträge bestehender Personen/Familien werden **niemals überschrieben** — es wird lediglich eine weitere `SOUR`-Quelle (inkl. Transkription, Metadaten, ggf. `_TODO` und Zusatznotizen) angehängt.
  - **Review-Fixes (`EntryImporter.php`, `BaptismImporter.php`):** Bei gesetzter `person_xref` ist das Namensfeld nicht mehr unnötig Pflicht; `1 BURI` wird bei bestehenden Personen nur ergänzt, falls noch keines vorhanden ist; `parseAgeYears()` behandelt jetzt auch `ca. 6 Monate`, `1/2 Jahr` / `½ Jahr` und `88 J. 3 Monate` korrekt.
  - **Review-Fixes (`DuplicateChecker.php`, `OllamaVisionProvider.php`):** Jahres-Abgleich nutzt jetzt gezielt `getBirthYear()` (Taufe/Konfirmation) bzw. `getDeathYear()` (Beerdigung) statt pauschal `lifespan()`; Eltern-Suche mit Fallback auf Vater/Mutter einzeln und case-insensitiver Deduplizierung; kompakterer Few-Shot-Kontext in Ollama zum Schutz von `num_ctx: 4096`.
- **Übernahmen aus `webtrees-datencheck-plugin` (`src/Helpers/PhoneticHelper.php`, `DuplicateChecker.php`, `module.php`, `editor.js`):**
  - **Theme-sicheres Menü-Icon:** Inline-Base64-`<img>` (`class="wt-icon-menu"`, `46×46 px`) direkt im `Menu`-Label statt `::before`-Pseudo-Element — funktioniert zuverlässig in allen Webtrees-Themes ohne URL-Rewrite-Probleme.
  - **Kölner Phonetik (`PhoneticHelper`):** Erweitert `DuplicateChecker` um phonetisches Ranking historischer Namensvarianten (z. B. `Schmidt`/`Schmitt`/`Schmid`, `Meyer`/`Meier`/`Maier`) inkl. Nachnamen-Fallback und `Phonetisch`-Badge im Editor.
- **Einmalige Datenbank-Einrichtung (`ModuleConfigInterface`, `src/Database/Migrations.php`, `resources/views/install.phtml`, `module.php`):**
  - Schraubenschlüssel-Einstellungen direkt in Webtrees (*Verwaltung → Module → Alle Module → ChurchBook HTR*) mit Statusübersicht aller 7 `htr_*`-Tabellen und Button **`Datenbank-Tabellen jetzt einmalig anlegen`**.
  - Behebt `SQLSTATE[42S02] Table 'wt_htr_projects' doesn't exist` bei Erstinstallation auf Live-Servern (`Migrations::runForced()` startet die Webtrees-PDO-Transaktion nach MySQLs implizitem DDL-Commit sauber neu); `getProjectsAction()` leitet bei fehlenden Tabellen automatisch zur Einrichtungsseite weiter.
  - **Theme-spezifische Menü-Icons (`module.php`, übernommen aus `webtrees-datencheck-plugin`):**
  - Exakte Darstellung für **`Webtrees`/`Modern`** (`57,2×56,2 px`), **`Xenea`** (`28×28 px` Kachel), **`Clouds`** (`22×22 px` Kachel), **`Colors`** (`40×40 px` Kachel) sowie **Mobile** (`1,25 rem` inline).
  - Text-only-/Drittanbieter-Themes (`JustLight`, `Minimal`, `FAB`, `Paper`) bleiben sauber ohne Icon (`getMenu()` gibt reinen Text zurück).
  - `customModuleImage()` ergänzt (Base64-PNG).
- **Einheitliches Quellen-, Metadaten- & `_TODO`-Format (`src/Services/CitationFormatter.php`, `BaptismImporter.php`, `EntryImporter.php`):**
  - Zentrale `CitationFormatter::build()` für alle 5 Eintragsarten (`Tauf-Eintrag`, `Heirats-Eintrag`, `Sterbe-Eintrag`, `Konfirmations-Eintrag`, `Allegata-Eintrag`).
  - Schreibt `Quellenangabe:`, `Fundstelle:`, `=== TRANSKRIPTION ===` (`Zeile 1: …`), `=== METADATEN ===` (`Bild:`, `links|rechts, Seite:`, `<Art>-Eintrag Nr. X, YYYY` — beides streng optional!, `Qualität:`).
  - Erzeugt automatisch **`1 _TODO Nicht lesbare/unsichere Wörter prüfen: …`**, sobald Platzhalter (`[?]`, `[??]`, `...`, `Wort?`) in der Transkription vorkommen.

## [2.0.0-alpha.7] - 2026-12-24

### Stream-HTTP-Fallback, `orderByRaw`-Fix, kompakter Ollama-Modus & vollständige GEDCOM-Datumsnormalisierung

- **HTTP ohne `ext-curl` (`src/Services/HttpClient.php`, `OllamaVisionProvider.php`, `GeminiVisionProvider.php`, `module.php`):**
  - Automatischer PHP-Stream-Fallback (`file_get_contents` + `stream_context_create`), wenn `ext-curl` in Apache nicht geladen ist; `http_get_last_response_headers()` statt veraltetem `$http_response_header` (PHP-8.5-clean).
- **Stabilität & Fehleranzeige (`Repository.php`, `module.php`, `OllamaVisionProvider.php`, `editor.js`):**
  - Unpräfixiertes `orderByRaw` in `listFewShotExamples()` durch präfix-sicheres PHP-`usort` ersetzt (behob HTTP 500 `Unknown column 'htr_blocks.status'`).
  - `@set_time_limit(300)` für Erkennungs-Actions, `try/catch` mit JSON-Fehlerrückgabe in `postRecognizeBlockAction` und echte HTTP-Fehleranzeige in `editor.js`.
  - **`keep_alive: 30m`**, **`num_predict: 2048`**, **`num_ctx: 4096`** und kompakter Einzelblock-Prompt (`{"text":"Zeile 1\nZeile 2"}`) für schnelles, zuverlässiges lokales `qwen2.5vl:7b`.
  - Prompt-Regel für Datumsanfänge als Block-Trenner ergänzt.
- **Vollständige GEDCOM-Datumsnormalisierung (`EntityExtractor.php`, `BaptismImporter.php`, `editor.js`):**
  - Alle deutschen, lateinischen und altrömischen Monatsformen (`Jan.`/`Ian.`, `Febr.`, `Mart.`, `Iun.`/`Juny`, `Iul.`/`Julij`, `7ber`/`VIIbris`..`10ber`/`Xbris`/`Xbr.`), Ordinalzahlen (`3tia 9bris`) und Rückbezüge (`dito`, `eod.`, `ej.`, `huj.`) werden auf die 12 Webtrees-GEDCOM-Codes (`JAN`..`DEC`) normalisiert.
  - **Doppelte julianisch/gregorianische Daten** (10–13 Tage Abstand, z. B. `14/25 Jan 1700` aus polnischen/russischen Kirchenbüchern) werden automatisch als **`@#DJULIAN@ 14 JAN 1700`** gespeichert.
  - Strukturierte Datumsfelder im Editor zeigen das normalisierte GEDCOM-Datum, während die grüne Markierung im Text auf dem Original verbleibt.

## [2.0.0-alpha.6] - 2026-12-24

### DB-only Keys, Few-Shot-Projektlernen, Halbautomatik & kurvige Baselines

- **Webtrees-Menüfix (`module.php`):**
  - `'request' => $request` an `view('layouts/default', ...)` übergeben, damit das native Webtrees-Menü zuverlässig über allen HTR-Seiten angezeigt wird; Layout-Fehler werden per `error_log` protokolliert statt still geschluckt.
- **API-Keys ausschließlich in der Datenbank (`ProviderChain.php`, `module.php`, `settings.phtml`):**
  - `.env`-Abhängigkeit vollständig entfernt (`.env`, `.env.example`, `src/Services/Env.php` gelöscht).
  - Gemini- und Ollama-Keys werden direkt in `wt_htr_settings` gespeichert, in den Einstellungen maskiert angezeigt und per Checkbox löschbar gemacht.
- **Few-Shot-Projektlernen (`Repository.php`, `OllamaVisionProvider.php`, `GeminiVisionProvider.php`, `ProviderChain.php`, `HtrProviderInterface.php`, `module.php`):**
  - Bis zu 3 saubere, bereits geprüfte Einträge (`imported` vor `edited`, ohne `[?]`, `[??]`, `...`) desselben Projekts & derselben Eintragsart werden automatisch als Stil-Beispiele an Vision-Prompts übergeben.
- **Nachträglicher Provider-Lauf in der Projektübersicht (`project_detail.phtml`, `module.php`):**
  - Inline-Dropdown (`Ollama` / `Gemini` / `Rust`) + **`Erkennen`** direkt pro Seite; verarbeitet nur offene/leere Blöcke und schützt bestehende manuelle/importierte Texte.
- **Halbautomatische Block-Erkennung (`layout_confirm.phtml`, `module.php`):**
  - Button **`Blöcke automatisch erkennen`** schlägt Layout, Trennlinie und Block-Rahmen über den gewählten Provider vor; der Benutzer kann anschließend alles frei verschieben, skalieren, löschen oder ergänzen.
- **Kurvige SVG-Baselines (`editor.js`, `htr-v2.css`, `module.php`):**
  - Interaktive Polylinien für Zeilen im aktiven Block: Punkte ziehen, **Klick auf Linie setzt neuen Biegepunkt**, **Rechtsklick löscht Punkt** (mind. 2 Punkte). Wandern beim Verschieben des Blocks mit und werden dauerhaft in `htr_lines.baseline_json` gespeichert.

## [2.0.0-alpha.5] - 2026-12-24

### Ollama (Lokal & Cloud via `.env`), Einrichtungsassistent, Provider-Wechsel & Webtrees-Layout

- **Ollama-Integration & `.env`-Konfiguration (`src/Services/Env.php`, `src/Providers/OllamaVisionProvider.php`, `src/Providers/ProviderChain.php`, `.env.example`, `.gitignore`):**
  - Zero-Dependency `.env`-Loader für `OLLAMA_API_KEY`, `OLLAMA_BASE_URL` und `OLLAMA_MODEL` (`.env` / `.env.local` in `.gitignore`).
  - Unterstützung für **lokales Ollama (`http://localhost:11434`, `qwen2.5vl:7b`)** und **Ollama Cloud (`https://ollama.com`, `/api/chat`, ohne `format: "json"`)**.
  - **Windows-TLS-Fix (`OllamaVisionProvider.php`, `GeminiVisionProvider.php`):** `CURLSSLOPT_NATIVE_CA` aktiviert (nutzt den Windows-Zertifikatsspeicher mit voller TLS-Prüfung); veraltetes `curl_close()` für PHP 8.5 entfernt.
  - `Authorization: Bearer` wird sicherheitsbewusst nur bei Cloud-URLs (`ollama.com` / `:cloud`) mitgesendet.
  - Automatischer `EntityExtractor`-Fallback in `postRecognizeBlockAction`, wenn ein Provider Text ohne `entities` liefert.
- **Ollama-Einrichtungsassistent (`resources/views/settings.phtml`, `module.php`):**
  - Live-Verbindungstest (`postTestOllamaAction` gegen `<url>/api/tags`) mit klickbarer Liste aller installierten Modelle.
  - Schnell-Vorlagen (`Lokal` / `Ollama Cloud`), kopierbare PowerShell-Befehle sowie Anleitung für Online-Server-Anbindung der lokalen GPU via Tailscale/WireGuard oder Cloudflare Tunnel.
- **Provider-Wahl & Schutz manueller Texte im Editor (`editor.phtml`, `editor.js`, `Repository.php`, `ProviderChain.php`):**
  - Provider-Dropdown direkt an **`Block erkennen`** / **`Alle Blöcke erkennen`**.
  - Checkbox **`Manuellen Text behalten`** (Standard: an) bewahrt `corrected_text` und speichert KI-Ausgaben in `raw_text` inkl. Vergleichsbox (`KI-Vorschlag` → `Vorschlag übernehmen`).
- **Native Webtrees-Integration (`module.php`, `resources/css/htr-v2.css`):**
  - Alle HTR-Seiten laufen direkt im Webtrees-Layout (`layouts/default`) mit dem Webtrees-Menü darüber, **`← Webtrees`**-Backlink via `$treeObj->url()` und isolierten `.htr-v2-shell`-Styles.
  - `z-index` von `.htr-modal-backdrop` auf `2000` erhöht, damit das `? Hilfe`-Overlay immer über der Webtrees-Navigation liegt.

## [2.0.0-alpha.4] - 2026-12-22

### Lokale Feld-Extraktion, GEDCOM-Normalisierung & Webtrees-Transaktionsfix

- **Regelbasierter `EntityExtractor` (`src/Services/EntityExtractor.php`, `module.php`, `editor.phtml`, `editor.js`):**
  - Automatische Erkennung aus historischen deutschen Kirchenbuch-Texten (inkl. `Xbr`/`9br`/`7br`, `dito`, zeilenübergreifender Namen, Orten nach `zu`/`in`/`ex`, Berufen und Paten nach `Gefattern`/`Gevattern`/`Paten`/`Testes`).
  - Neuer Button **`Felder aus Text erkennen`** im Editor sowie automatische Extraktion beim Speichern/Übernehmen leerer Entitäten.
  - Zeilenübergreifendes 3-Farben-Highlighting (`\s+`-Matching).
- **Webtrees-Import- & GEDCOM-Fixes (`src/Services/BaptismImporter.php`, `module.php`, `editor.phtml`, `editor.js`):**
  - Namensfelder werden exakt wie in Webtrees geschrieben: `1 NAME Vorname /Nachname/`, `2 TYPE birth`, `2 GIVN`, `2 SURN`.
  - Historische Daten (`d. 23 Xbr (Dezember)`, `d. 26. dito`, `7br`/`8br`/`9br`/`10br`/`eod.`) werden zu gültigen GEDCOM-Daten normalisiert (`23 DEC 1676`, `26 DEC 1676`); `dito` erbt Monat und Jahr vom Geburtsdatum.
  - Neues kompaktes **`Jahr`**-Feld neben `Buchseite` und `Eintrag Nr.` für Einträge ohne Jahreszahl im Block-Text.
  - Ziel-Stammbaum wird bevorzugt vom Projekt (`tree_name`) übernommen und direkt neben **„In Webtrees einfügen“** angezeigt.
  - Eigene Inline-Statuszeile direkt unter dem Import-Button inkl. Scroll-to-Error bei Validierungs-/HTTP-Fehlern.
- **Datenbank-Transaktionsfix (`module.php`, `src/Database/Migrations.php`):**
  - `Migrations::run()` wird jetzt in `boot()` aufgerufen und überspringt DDL innerhalb aktiver Webtrees-PDO-Transaktionen (`There is no active transaction`-Fix für MySQL/MariaDB).

## [2.0.0-alpha.3] - 2026-12-22

### Webtrees-Quellenformat (OFB Plate), `htr-engine`-Fix & Sync-Schutz

- **Webtrees-Quellen- & Tauf-GEDCOM (`src/Database/Migrations.php`, `src/Services/Repository.php`, `src/Services/BaptismImporter.php`, `module.php`, `projects.phtml`, `project_detail.phtml`, `editor.phtml`):**
  - Feste Webtrees-Quellen-XREF am Projekt (`htr_projects.source_xref`), direkt anleg- und änderbar.
  - Exakte Ausgabe nach bestehendem Webtrees-Stil: `1 BIRT` mit `2 SOUR @S...@`, `3 PAGE Seite {nr} / {jahr} Nr. {eintrag}`, `3 DATA` / `4 TEXT === TRANSKRIPTION ===` (`Zeile 1: …`) + `=== METADATEN ===` (`Bild`, `links|rechts, Seite`, `Eintrag Nr.`, `Qualität`). Leerzeile sauber als `5 CONT` (ohne überflüssiges Leerzeichen).
  - `1 CHR` mit `2 NOTE Paten: …` und `2 SOUR @S...@` / `3 PAGE …`.
  - **Kein automatisches `1 DEAT Y`**, damit fehlende Sterbeeinträge später aus den Sterbefällen ergänzt werden können.
  - Neue Editor-Felder: `Buchseite`, `Eintrag Nr.`, `Qualität`, `Quelle XREF`.
- **OFB-Plate-Transkriptionsrichtlinien (`editor.phtml`, `editor.js`):**
  - Schnell-Buttons und `? Hilfe`-Overlay exakt an `_legacy/docs/TRANSKRIPTIONS_RICHTLINIEN.md` angepasst (`Wort?`, `Wo[?]t`, `W[??]t`, `...`, `...?`, `[Auflösung]` z. B. `Xbr [Dezember]`).
- **Bugfixes (`LocalRustPythonProvider.php`, `editor.js`):**
  - `htr-engine.exe process` ohne ungültiges `--output`-Flag via `proc_open` aufgerufen; JSON strikt von `STDOUT` gelesen und Pixel-`bbox` sauber auf `0.0–1.0` normalisiert.
  - `Text übernehmen` überschreibt den Block-Text bei leeren Zeilen nicht mehr und speichert übernommene Zeilentexte direkt automatisch.

## [2.0.0-alpha.2] - 2026-12-22

### Doppelseiten-Layout, Block-Crop-Erkennung, Zoom & Hilfe-Overlay

- **Webtrees-Kompatibilität (`module.php`):**
  - Undefinierten `app()`-Helper durch `Registry::container()->get(TreeService::class)` ersetzt (`treeService()`-Helper).
  - CSS & JS werden direkt eingebettet (`$inlineCss` / `$inlineJs`), sodass die Oberfläche unabhängig vom Webtrees-Asset-Routing sauber stylt und funktioniert.
- **Layout-Bestätigung & Doppelseiten (`resources/views/layout_confirm.phtml`, `src/Providers/ProviderChain.php`, `module.php`):**
  - Querformat-Fallback (`w / h >= 1.28` → `double_lr` mit `0.72` Konfidenz).
  - Interaktive orangefarbene Trennlinie (Buchfalz) direkt auf dem Bild verschiebbar, Rand-Korrektur links/rechts (%).
  - **`0` Abschnitte pro Seite erlaubt** (z. B. reine Pastoren-Seite links überspringen).
  - Alle Vorschau-Abschnitte frei **verschiebbar**, **an allen 4 Kanten & Ecke skalierbar**, einzeln **hinzufüg- und löschbar** (`+ Abschnitt links/rechts`, `Raster neu erzeugen`, `×`).
  - Exakte Übernahme der manuell gesetzten Blöcke via `custom_blocks_json`.
- **Editor-Erweiterungen (`module.php`, `Repository.php`, `editor.phtml`, `editor.js`, `htr-v2.css`):**
  - **`Block erkennen` & `Alle Blöcke erkennen`:** Jeder Block wird per PHP-GD scharf zugeschnitten (`cropBlockToTemp`) und an den konfigurierten Provider gesendet; Zeilenkoordinaten werden auf die Gesamtseite zurückprojiziert. Bereits importierte Blöcke werden beim Sammellauf geschützt; leere Fallback-Antworten werden nicht fälschlich als erkannt gespeichert.
  - **Schnell-Platzhalter-Buttons** unter dem Textfeld: `[?]`, `[Wort?]`, `[...]`, `[Lücke]` (inkl. Klammern von markiertem Text bei `[Wort?]`).
  - **`🔍 Block-Zoom`:** Vergrößerte Live-Canvas-Ansicht des aktiven Blocks (sticky oben links, leert sich sauber wenn kein Block aktiv ist).
  - **`? Hilfe`-Overlay:** Übersicht aller Transkriptions-Platzhalter inkl. Beispielen (schließbar per `×`, Klick auf Hintergrund oder `Esc`).

## [2.0.0-alpha.1] - 2026-12-22

### Neuaufbau (v2) – Projektorientierte, layoutbewusste HTR-Architektur

- **Archivierung des Altbestands (`_legacy/`):**
  - Bisheriges Plugin (`module.php`, `Http/`, `Services/`, `resources/`, `docs/`, `tests/`, `test_data/`, `README.md`, Testskripte) sicher nach `_legacy/` verschoben.
  - `rust_engine/`, `training/` und `gedcom/` bleiben direkt nutzbar erhalten.
- **Datenbankschema (`src/Database/Migrations.php`, `src/Services/Repository.php`):**
  - Umstellung von dateibasiertem JSON auf eigene SQL-Tabellen in der Webtrees-Datenbank (`htr_projects`, `htr_pages`, `htr_blocks`, `htr_lines`, `htr_entities`, `htr_imports`, `htr_settings`), idempotent angelegt.
- **Domänenmodell (`src/Domain/`):**
  - **Sprachen / Schriften (`Languages.php`):** Deutsch (Kurrent), Deutsch (Sütterlin), Polnisch, Latein, Russisch (Kyrillisch).
  - **Eintragsarten (`EntryTypes.php`):** `taufe` (MVP vollständig), `allegata`, `heirat`, `beerdigung`, `konfirmation` (strukturiertes Schema für alle 5 Arten).
  - **Seitenlayouts (`LayoutTypes.php`):** `auto`, `single`, `double_lr` (Doppelseite links/rechts), `two_col`, `blocks`, `free`.
- **Austauschbare Provider-Kette (`src/Providers/`):**
  - `HtrProviderInterface` & `ProviderChain`: primär kostenlose Vision-LLMs (`GeminiVisionProvider` Free Tier inkl. Markdown-Fence-Bereinigung, `OllamaVisionProvider` lokal), Fallback auf `LocalRustPythonProvider` (`rust_engine/target/release/htr-engine`).
- **Views, Split-View-Editor & Block-/Zeilen-Bearbeitung (`resources/`):**
  - `projects.phtml`, `project_detail.phtml`, `layout_confirm.phtml` (inkl. verschiebbarer Trennlinie Links/Rechts), `editor.phtml`, `settings.phtml`.
  - Split-View (`htr-v2.css`, `editor.js`): Links Dokumentbild mit Blöcken (zeichnen, verschieben inkl. mitwandernder Zeilen, skalieren, löschen) und Zeilen; Rechts Text mit **3-Farben-Highlighting** (Person, Datum, Eintragsart) sowie strukturierten Zusatzfeldern (Ort, Beruf, Paten/Zeugen).
  - Zeilen-Editor im Block (`+ Zeile`, Löschen, `Text übernehmen`) mit dauerhafter Speicherung in `htr_lines`.
- **Webtrees-Übernahme MVP Taufe (`src/Services/BaptismImporter.php`):**
  - Legt neue Personen (`INDI` mit `BIRT`/`CHR`/`NOTE`) an oder fügt sie optional einer bestehenden Familie (`FAM` → `CHIL`) hinzu; explizite Manager-Berechtigungsprüfung (`Auth::isManager`) auf dem Ziel-Stammbaum.
- **Validierung & Sicherheit:**
  - Upload-Prüfung per `getimagesize()`, Einschränkung auf browserfähige Formate (`JPG`, `PNG`, `WEBP`).
  - CSRF-Schutz via `X-CSRF-TOKEN`-Header und `_csrf`-Body-Feld.
  - Schutz gegen `NULL`-Überschreiben der Block-Koordinaten und Fehler-/Erfolgs-Banner in den Views.
