# Changelog – ChurchBook HTR Plugin (Webtrees)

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
