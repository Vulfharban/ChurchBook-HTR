# Implementierungsprotokoll: Phase 7 & 10 (Advanced Layout & Parsing)

**Datum:** 19. Januar 2026
**Fokus:** Gekrümmte Baselines (Layout Analysis) und Daten-Extraktion (Parsing)

---

## 1. Phase 7: Advanced Layout Analysis (Gekrümmte Baselines)

Bisher wurden Textzeilen als einfache Rechtecke mit einer geraden Linie als Baseline betrachtet. Bei gescannten Kirchenbüchern ist dies oft ungenau, da sich die Seiten zur Buchmitte hin wölben.

### Implementierung

**Datei:** `rust_engine/src/preprocessor.rs`
**Funktion:** `detect_curved_baseline`

#### Algorithmus (Centroid-Based Segment Approach)

1. **Segmentierung:** Die Bounding Box einer Zeile wird vertikal in 10 gleich große Segmente unterteilt.
2. **Schwerpunkt-Berechnung (Centroid):**
    * Für jedes Segment werden alle schwarzen Pixel (Text) analysiert.
    * Der vertikale Durchschnitt (`avg_y`) dieser Pixel wird berechnet.
    * Dieser Punkt repräsentiert die "optische Mitte" des Textes in diesem Abschnitt.
3. **Baseline-Approximation:**
    * Die Baseline liegt typischerweise unterhalb der optischen Mitte.
    * Wir addieren `height * 0.25` zum Centroid, um die Baseline zu schätzen.
    * Der Wert wird auf die Bounding-Box-Grenzen geclampt.
4. **Glättung:**
    * Die resultierenden Punkte werden mittels "Moving Average" (Gleitender Durchschnitt) geglättet, um Zick-Zack-Linien durch Rauschen zu verhindern.
5. **Extrapolation:**
    * Der erste und letzte Punkt werden horizontal an den linken bzw. rechten Rand der Box verlängert, um die volle Breite abzudecken.

**Ergebnis:** Eine Liste von `[x, y]` Koordinaten, die dem Textverlauf flexibel folgt und Krümmungen abbildet.

---

## 2. Phase 10: Advanced Parsing (Daten-Extraktion)

Das System soll nicht nur "stummen" Text liefern, sondern strukturierte Informationen (Name, Datum) erkennen, um den Import zu beschleunigen.

### Implementierung

**Datei:** `rust_engine/src/parsing.rs` (neu erstellt)
**Integration:** `rust_engine/src/entry_grouping.rs`

#### Methode 1: Regex-Pattern Matching (Daten)

Es wird nach spezifischen Mustern für Geburts- und Sterbedaten gesucht:

* **Geburt:** `* 12.05.1880`, `born 12.05.1880`, `geb. 12.05.1880`
* **Tod:** `+ 14.06.1890`, `died ...`, `gest. ...`
* **Format:** Unterstützt `DD.MM.YYYY` und `DD.MM.YY`, tolerant gegenüber Leerzeichen (`12. 10. 90`).

#### Methode 2: Namens-Heuristik

Da Named Entity Recognition (NER) Modelle sehr schwer sind, nutzen wir eine effiziente Heuristik für Kirchenbücher:

* Namen stehen meist am Anfang des Eintrags (nach der Nummer).
* Sie sind großgeschrieben.
* Wir sammeln aufeinanderfolgende großgeschriebene Wörter.
* **Stop-Words Filter:** Wörter wie "Geb", "Im", "Jahr", "Sohn", "Tochter" werden ignoriert, um Fehlalarme zu vermeiden.

#### Datenstruktur

```rust
pub struct ExtractedData {
    pub name: Option<String>,
    pub birth_date: Option<String>,
    pub death_date: Option<String>,
    pub location: Option<String>,
}
```

Diese Daten werden dem `Entry` Objekt hinzugefügt und im JSON ausgegeben.

---

## 3. Frontend Integration (Editor UI)

Damit der Nutzer die gewonnenen Daten auch sieht, wurde der Editor überarbeitet.

**Datei:** `resources/views/editor/rendering.js`

### Änderungen

* **Visuelle Gruppierung:** Einträge (`Entries`) werden nun als visuelle Blöcke mit eigenem Header gerendert, nicht mehr nur als flache Liste von Zeilen.
* **Info-Header:**
  * Zeigt die Eintragsnummer (`#3`).
  * Zeigt extrahierte Daten direkt an: `👤 Name | 🎂 Geburtsdatum | ✝️ Sterbedatum`.
* **Benefit:** Der Nutzer sieht auf einen Blick, ob das System die wichtigsten Daten korrekt erkannt hat, bevor er in den Detail-Review geht.

---

## Nächste Schritte

1. **Validierung:** Testen der gekrümmten Baselines mit stark gewölbten Beispielbildern.
2. **Erweiterung Parsing:**
    * Orts-Erkennung verbessern (nach "in", "aus", "zu").
    * Beziehungen (Vater/Mutter) erkennen.
3. **UI Interaktion:** Extrahierten Text anklickbar machen, um ihn direkt in Felder zu übernehmen (falls wir ein Formular statt nur Textfeld nutzen wollen).
