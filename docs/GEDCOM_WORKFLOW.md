# HTR-Plugin Workflow: GEDCOM-Integration

**Version:** 1.0  
**Datum:** 11. Januar 2026

---

## 🔄 Übersicht: Zwei Workflow-Varianten

Das HTR-Plugin unterstützt zwei Workflows, abhängig davon, ob für ein Bild bereits GEDCOM-Daten vorhanden sind:

### **Workflow A: Seite bereits in GEDCOM** (Optimiert!)

```
Upload Bild → GEDCOM-Metadaten laden → Bounding Boxes zeichnen → HTR → Editor
```

### **Workflow B: Neue Seite** (Vollständig manuell)

```
Upload Bild → Manuell Einträge markieren + Metadaten → HTR → Editor → Export GEDCOM
```

---

## 📋 Workflow A: Seite bereits in GEDCOM (Empfohlen)

### **Schritt 1: Bild hochladen**

1. Navigiere zu **ChurchBook HTR → Upload**
2. Wähle Kirchenbuch-Scan aus (z.B. `0069412-00022.jpg`)
3. Upload abschließen

### **Schritt 2: Entry-Annotator**

Das System erkennt automatisch GEDCOM-Daten:

```
┌─────────────────────────────────────────────┐
│ GEDCOM-Daten gefunden für dieses Bild!     │
│                                             │
│ 3 Einträge gefunden                         │
│                                             │
│ Möchten Sie die Metadaten automatisch      │
│ laden?                                      │
│ (Sie müssen dann nur noch die Bounding     │
│ Boxes zeichnen)                             │
│                                             │
│         [Ja]              [Nein]            │
└─────────────────────────────────────────────┘
```

**Bei "Ja":**

- Metadaten werden automatisch geladen:
  - Eintragsnummer (z.B. #1, #2, #3)
  - Jahr (z.B. 1677)
  - Seitennummer (z.B. 69)
  - Position (links/rechts)
  - Qualität (gut/mäßig/schwer lesbar)
- Einträge erscheinen in der rechten Liste
- **Status:** ⚠️ Box fehlt!

### **Schritt 3: Bounding Boxes zeichnen**

Für jeden Eintrag in der Liste:

1. **Zeichne Rechteck** um den Eintrag im Bild
   - Von links oben nach rechts unten ziehen
   - Box wird **automatisch dem ersten Eintrag ohne Box zugewiesen**

2. **Status ändert sich:**
   - ⚠️ Box fehlt! → ✅ Box OK

3. **Fortschritt:**
   - Nach jeder Box: Automatische Auswahl des nächsten Eintrags
   - Am Ende: Bestätigungsmeldung

```
✓ Alle GEDCOM-Einträge haben nun Bounding Boxes!

  Sie können jetzt speichern und die HTR-Verarbeitung
  starten.
```

### **Schritt 4: Speichern & HTR starten**

1. Klicke **"Speichern & HTR starten"**
2. System verarbeitet nur die markierten Bereiche
3. Weiterleitung zum Editor

### **Schritt 5: Editor - Korrektur mit GEDCOM-Referenz**

Im Editor:

- HTR-erkannter Text links
- **GEDCOM-Transkription rechts als Referenz** (geplant!)
- Korrekturen eintragen
- Speichern

---

## 📋 Workflow B: Neue Seite (Kein GEDCOM)

### **Schritt 1: Bild hochladen**

Wie Workflow A.

### **Schritt 2: Entry-Annotator**

Keine GEDCOM-Daten gefunden:

- Liste ist leer
- Manueller Modus

### **Schritt 3: Einträge manuell markieren**

**Für jeden Eintrag:**

1. **Rechteck zeichnen** um den Eintrag
2. **Metadaten eingeben:**
   - Jahr: `1677`
   - Seite: `69`
   - Position: `rechts`
   - Qualität: `mäßig lesbar`
3. Nächsten Eintrag markieren

**Hinweis:** Eintragsnummern werden automatisch vergeben (#1, #2, #3...)

### **Schritt 4-5: Wie Workflow A**

HTR-Verarbeitung und Editor-Korrektur.

### **Schritt 6: GEDCOM Export**

Nach der Korrektur:

- Export als GEDCOM
- Für zukünftige Nutzung (Workflow A!)

---

## 🎯 Vorteile der GEDCOM-Integration

| Feature | Ohne GEDCOM | Mit GEDCOM |
|---------|-------------|------------|
| **Metadaten eingeben** | Manuell für jeden Eintrag | Automatisch geladen ✅ |
| **Zeit pro Seite** | ~5-10 Minuten | ~2-3 Minuten ✅ |
| **Fehlerquote** | Höher (Tippfehler) | Niedriger ✅ |
| **Reihenfolge** | Muss beachtet werden | Vorgegeben ✅ |
| **Referenz im Editor** | Keine | GEDCOM-Text ✅ |

---

## 📊 GEDCOM-Format für Metadaten

### **Was wird aus GEDCOM extrahiert?**

Aus dem `TEXT` Feld der Quelle (`SOUR`):

```gedcom
2 SOUR @X16366@
3 PAGE Seite 69 / 1677 Nr. 1
3 DATA
4 TEXT === TRANSKRIPTION ===
5 CONT Zeile 1: d. 9. January ist zu Plate geboren Claus
5 CONT Zeile 2: Pommerening, getauft d. 12. dito; Gevattern
5 CONT ...
5 CONT
5 CONT === METADATEN ===
5 CONT Bild: H:\Kirchenbücher\...\0069412-00022.jpg  ← Bild-Dateiname
5 CONT rechts, Seite: 69                              ← Position & Seite
5 CONT Eintrag Nr. 2, 1677                            ← Nummer & Jahr
5 CONT Qualität: mäßig lesbar                         ← Qualität
```

**Extrahierte Felder:**

- `imagePath` → Dateiname: `0069412-00022.jpg`
- `pageSide` → Position: `rechts`
- `pageNumber` → Seite: `69`
- `entryNumber` → Nummer: `2`
- `year` → Jahr: `1677`
- `quality` → Qualität: `mäßig lesbar`

---

## 🔧 Backend-Komponenten

### **1. GedcomEntryExtractor Service**

**Datei:** `Services/GedcomEntryExtractor.php`

**Methoden:**

```php
// Extrahiere alle Einträge für ein Bild
extractEntriesForImage(string $gedcomPath, string $imageFilename): array

// Finde GEDCOM-Datei im Projekt
findGedcomForProject(string $projectName = 'ofbPlate'): ?string

// Prüfe ob GEDCOM-Daten für Bild existieren
hasGedcomDataForImage(string $imageFilename): bool

// Extrahiere Transkription (für Editor-Referenz)
extractTranscription(array $individual): array
```

### **2. Controller-Route: GetGedcomEntries**

**Request:**

```
GET /module?module=htr&action=GetGedcomEntries&filename=0069412-00022.jpg
```

**Response (Erfolg):**

```json
{
  "success": true,
  "entries": [
    {
      "entryNumber": 1,
      "year": 1677,
      "pageNumber": "69",
      "pageSide": "rechts",
      "quality": "mäßig lesbar"
    },
    {
      "entryNumber": 2,
      "year": 1677,
      "pageNumber": "69",
      "pageSide": "rechts",
      "quality": "mäßig lesbar"
    }
  ]
}
```

**Response (Kein GEDCOM):**

```json
{
  "success": false,
  "message": "No GEDCOM data found for this image"
}
```

### **3. Controller-Route: SaveEntries**

**Request:**

```json
{
  "filename": "0069412-00022.jpg",
  "imageWidth": 3000,
  "imageHeight": 4000,
  "entries": [
    {
      "entryNumber": 1,
      "year": 1677,
      "pageNumber": "69",
      "pageSide": "rechts",
      "quality": "mäßig lesbar",
      "x": 150,
      "y": 200,
      "width": 800,
      "height": 120,
      "fromGedcom": true
    }
  ]
}
```

**Gespeichert als:** `training/{filename}_entries.json`

---

## 📈 HTR-Training Vorbereitung

### **Datenqualität durch GEDCOM**

Vorteile für HTR-Training:

1. **Metadaten vorhanden:**
   - Qualitätsstufen → Stratifiziertes Training
   - Jahr → Historischer Kontext
   - Eintragsnummer → Sortierung

2. **Ground Truth verknüpft:**
   - Transkription aus GEDCOM
   - Bounding Box aus Annotator
   - → Perfektes Training Set!

3. **Batch-Verarbeitung:**
   - Alle Seiten mit GEDCOM schnell annotieren
   - Konsistente Datenqualität

### **Export-Format für Training**

```json
{
  "training_set": "OFB_Plate_1676-1771",
  "entries": [
    {
      "image_file": "0069412-00022.jpg",
      "entry_id": "1677_002",
      "bbox": [150, 200, 800, 120],
      "metadata": {
        "year": 1677,
        "page": 69,
        "quality": "mäßig lesbar"
      },
      "ground_truth": [
        "Anno 1677. d. 9. January ist zu Plate geboren Claus",
        "Pommerening, getauft d. 12. dito; Gefattern",
        "sind 1) Jochim Rathsack 2) Claus Misfeldt",
        "3) Trien Dähnen ex peccatel."
      ]
    }
  ]
}
```

---

## 🚀 Nächste Schritte (Roadmap)

### **Phase 1: GEDCOM-Integration** ✅

- [x] GedcomEntryExtractor Service
- [x] Entry-Annotator UI mit GEDCOM-Support
- [ ] Backend-Routes implementieren (GetGedcomEntries, SaveEntries)
- [ ] Testing mit ofbPlate.ged

### **Phase 2: HTR-Integration**

- [ ] HTR nur auf Bounding Boxes anwenden
- [ ] Zeilen-Segmentierung innerhalb der Boxes
- [ ] Metadaten in HTR-Output speichern

### **Phase 3: Editor-Verbesserungen**

- [ ] GEDCOM-Transkription als Referenz anzeigen
- [ ] Diff-View: HTR vs. GEDCOM
- [ ] Konfidenz-basierte Hervorhebung

### **Phase 4: Training-Export**

- [ ] Export zu HTR-Training-Format
- [ ] Qualitäts-basierte Filterung
- [ ] Batch-Export für alle Seiten

---

## 💡 Best Practices

### **Für Benutzer**

✅ **Do's:**

- GEDCOM zuerst erstellen/importieren wenn möglich
- Boxes präzise zeichnen (Rand um Text lassen)
- Bei Doppelseiten Checkbox aktivieren
- Metadaten vor dem Speichern prüfen

❌ **Don'ts:**

- Nicht mehrere Einträge in eine Box
- Nicht zu enge Boxes (Text könnte abgeschnitten sein)
- Nicht vergessen zu speichern!

### **Für Entwickler**

- GEDCOM-Parser ist robust gegen verschiedene Formate
- Bounding Boxes werden in Pixel-Koordinaten gespeichert
- `fromGedcom` Flag ermöglicht spätere Unterscheidung
- Training-Export sollte `fromGedcom=true` bevorzugen

---

**Letzte Aktualisierung:** 11. Januar 2026
