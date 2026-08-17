# Baseline Feature - Quick Start

## Was ist das Baseline Feature?

Das Baseline-Feature ermöglicht eine **Transkribus-ähnliche Visualisierung** von Textzeilen im HTR Editor. Statt nur einfacher Bounding Boxes können Sie nun:

- **Baselines** (Grundlinien) der Textzeilen sehen
- **Polygone** um Textregionen visualisieren
- Schräge und gebogene Textzeilen besser erkennen
- (Zukünftig) Baselines manuell bearbeiten

## Screenshots

### Normale Ansicht (Bounding Boxes)

```text
┌────────────────────────────┐
│ Anno 1677 geboren          │ <- Gelbes Rechteck
└────────────────────────────┘
```

### Baseline-Ansicht

```text
┌─────────────────────────────┐
│░Anno░1677░geboren░░░░░░░░░░░│ <- Transparentes Polygon
└─────────────────────────────┘
  ════════════════════════════   <- Blaue Baseline
```

## Verwendung

### 1. Editor öffnen

Navigieren Sie zu einem verarbeiteten Dokument im HTR Plugin und öffnen Sie den Editor.

### 2. Baseline-Modus aktivieren

Klicken Sie auf den Button **"📏 Baselines"** in der Toolbar.

### 3. Ansicht

Sie sehen nun:

- **Blaue Linien** unter jeder Textzeile (Baseline)
- **Transparente blaue Polygone** um die Textregionen (optional)
- Beim Klick auf eine Linie wird die entsprechende Zeile im Editor hervorgehoben

### 4. Zurück zur normalen Ansicht

Klicken Sie erneut auf **"📏 Baselines"** um zur Bounding-Box-Ansicht zurückzukehren.

### 5. Baselines bearbeiten (NEU!)

**Schritt 1**: Baseline-Modus aktivieren (siehe oben)

**Schritt 2**: Button **"✏️ Bearbeiten"** klicken

- Baseline-Punkte erscheinen als **kleine Kreise**
- Button ändert sich zu **"✏️ Fertig"**

**Schritt 3**: Punkte bearbeiten

- **Verschieben**: Kreis anklicken und mit gedrückter Maustaste ziehen
- **Hinzufügen**: Auf die blaue Linie klicken (nicht auf Punkt)
- **Löschen**: Rechtsklick auf Kreis

**Schritt 4**: Fertig

- Button **"✏️ Fertig"** klicken
- Kreise verschwinden, Linien bleiben

**Schritt 5**: Speichern

- Button **"💾 Speichern"** klicken
- Änderungen werden gespeichert

## Technische Details

### Datenformat

Das JSON-Format wurde erweitert:

```json
{
  "lines": [
    {
      "bbox": [100, 150, 400, 50],
      "text": "Anno 1677 geboren",
      "confidence": 0.85,
      "baseline": [               // NEU
        [100, 200],               // Punkt 1 (x, y)
        [500, 200]                // Punkt 2 (x, y)
      ],
      "polygon": [                // NEU (optional)
        [100, 150],               // Punkt 1
        [500, 150],               // Punkt 2
        [500, 200],               // Punkt 3
        [100, 200]                // Punkt 4
      ]
    }
  ]
}
```

### Automatische Generierung

Wenn keine Baseline-Daten vorhanden sind, werden sie automatisch aus der Bounding Box generiert:

- **Baseline**: Unterkante der Bounding Box (2 Punkte)
- **Polygon**: Rechteck der Bounding Box (4 Punkte)

### Farben

- **Baseline**: `#2196F3` (Blau)
- **Aktive Baseline**: `#4CAF50` (Grün)
- **Hover**: `#FF9800` (Orange)
- **Polygon Fill**: Transparentes Blau (8% Deckkraft)

## Tastenkombinationen (geplant)

| Taste | Funktion |
| ----- | -------- |
| `B` | Baseline-Modus umschalten |
| `E` | Edit-Modus aktivieren |
| `P` | Polygone ein/ausblenden |
| `A` | Auto-Detect Baselines |

## Roadmap

### ✅ Phase 1: Visualisierung (FERTIG)

- [x] Baseline-Rendering im SVG
- [x] Polygon-Rendering
- [x] Toggle-Button in Toolbar
- [x] Highlight-Integration
- [x] Automatische Baseline-Generierung

### ✅ Phase 2: Interaktive Bearbeitung (FERTIG)

- [x] Drag & Drop für Baseline-Punkte
- [x] Punkte hinzufügen (Klick auf Linie)
- [x] Punkte löschen (Rechtsklick)
- [x] Visual Feedback (Hover, Active States)
- [x] Edit-Mode Toggle-Button
- [x] Koordinaten-Transformation für Zoom/Pan

### ⏳ Phase 3: Backend-Integration (IN PLANUNG)

- [ ] Rust: Baseline-Detection-Algorithmus
- [ ] Python: OpenCV-basierte Baseline-Erkennung
- [ ] Automatische Erkennung bei Upload
- [ ] Speichern der bearbeiteten Baselines

### ⏳ Phase 4: Advanced Features (ZUKUNFT)

- [ ] Curved Baselines (Bézier-Kurven)
- [ ] Multi-Line-Selection
- [ ] Baseline-basierte Text-Extraktion
- [ ] Export nach PAGE XML

## Bekannte Einschränkungen

1. **Nur Visualisierung**: Aktuell können Baselines nur angezeigt, aber nicht bearbeitet werden
2. **Einfache Linien**: Nur geradlinige Baselines (2 Punkte), keine Kurven
3. **Auto-Detection**: Baselines werden aus Bounding Boxes generiert, nicht aus Bildanalyse

## Troubleshooting

### Problem: Baseline-Button zeigt nichts an

**Lösung**: Stellen Sie sicher, dass das Dokument bereits verarbeitet wurde und Textzeilen enthält.

### Problem: Baselines sind verschoben

**Lösung**: Prüfen Sie den Zoom-Level. Baselines sollten pixel-genau passen.

### Problem: Keine Polygone sichtbar

**Lösung**: Polygone sind sehr transparent. Überprüfen Sie `state.showPolygons` in der Konsole.

## Support

Bei Fragen oder Problemen:

1. Öffnen Sie die Browser-Konsole (F12)
2. Prüfen Sie auf JavaScript-Fehler
3. Erstellen Sie einen Issue im Git-Repository

## Weiterführende Dokumentation

- [`BASELINE_FEATURE.md`](./BASELINE_FEATURE.md) - Vollständige technische Dokumentation
- [`SESSION_2026_01_15.md`](./SESSION_2026_01_15.md) - Entwicklungs-Session-Notes
- [Transkribus Documentation](https://readcoop.eu/transkribus/) - Referenz-Implementierung
