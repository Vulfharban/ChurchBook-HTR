# Test-Plan: Baseline Features

## Datum: 2026-01-16

## Features zum Testen

### ✅ Phase 1: Baseline-Visualisierung

- [x] Implementiert
- [x] Code-Review
- [ ] Manuelle Tests
- [ ] User-Acceptance

### ✅ Phase 2: Interaktive Bearbeitung  

- [x] Implementiert
- [x] Code-Review
- [ ] Manuelle Tests
- [ ] User-Acceptance

### ✅ Phase 3: Undo/Redo

- [x] Implementiert
- [x] Code-Review
- [ ] Manuelle Tests
- [ ] Keyboard-Shortcuts testen

### ✅ Backend Integration

- [x] Analysiert (bereits vorhanden!)
- [ ] Save-Funktion testen
- [ ] JSON-Validierung

## Test-Szenarien

### 1. Baseline-Visualisierung anzeigen

**Schritte:**

1. Webtrees öffnen → ChurchBook HTR
2. Bild hochladen ODER existierendes Bild öffnen
3. Im Editor: Button "📏 Baselines" klicken

**Erwartetes Ergebnis:**

- Blaue Linien unter Textzeilen sichtbar
- Transparente Polygone um Regionen
- Bounding Boxes werden ausgeblendet

**Status:** ⏳ **Zu testen**

---

### 2. Edit-Mode aktivieren

**Schritte:**

1. Baseline-Modus aktiv (siehe oben)
2. Button "✏️ Bearbeiten" klicken

**Erwartetes Ergebnis:**

- Kleine blaue Kreise auf Baseline erscheinen
- Button-Text ändert sich zu "✏️ Fertig"
- Cursor ändert sich zu "move" beim Hover über Kreise

**Status:** ⏳ **Zu testen**

---

### 3. Punkt verschieben (Drag & Drop)

**Schritte:**

1. Edit-Mode aktiv
2. Linke Maustaste auf Kreis drücken
3. Maus bewegen (gedrückt halten)
4. Loslassen

**Erwartetes Ergebnis:**

- Kreis folgt der Maus
- Baseline-Linie passt sich an (Live-Update)
- Nach Release: Neue Position fixiert

**Status:** ⏳ **Zu testen**

### 3a. Punkt verschieben mit Zoom

**Schritte:**

1. Bild einzoomen (150%+)
2. Punkt verschieben (siehe oben)

**Erwartetes Ergebnis:**

- Koordinaten sind präzise (trotz Zoom)
- Punkt verschiebt sich an korrekte Position

**Status:** ⏳ **Zu testen** (kritisch!)

---

### 4. Neuen Punkt hinzufügen

**Schritte:**

1. Edit-Mode aktiv
2. Auf blaue Baseline-Linie klicken (NICHT auf existierenden Punkt!)

**Erwartetes Ergebnis:**

- Neuer Kreis erscheint an Klick-Position
- Punkt wird zwischen zwei existierenden Punkten eingefügt
- Baseline-Form bleibt erhalten

**Status:** ⏳ **Zu testen**

---

### 5. Punkt löschen

**Schritte:**

1. Edit-Mode aktiv
2. Rechtsklick auf Kreis

**Erwartetes Ergebnis:**

- Punkt verschwindet
- Baseline passt sich an
- Falls nur 2 Punkte übrig: Alert "Mindestens 2 Punkte nötig!"

**Status:** ⏳ **Zu testen**

---

### 6. Undo (Ctrl+Z)

**Schritte:**

1. Punkt verschieben ODER hinzufügen ODER löschen
2. `Ctrl+Z` drücken

**Erwartetes Ergebnis:**

- Letzte Änderung wird rückgängig gemacht
- Baseline springt zurück zur vorherigen Position
- Console-Log: "Undo performed"

**Status:** ⏳ **Zu testen**

---

### 7. Redo (Ctrl+Y)

**Schritte:**

1. Undo durchführen (siehe oben)
2. `Ctrl+Y` drücken

**Erwartetes Ergebnis:**

- Änderung wird wiederhergestellt
- Baseline springt wieder zur neuen Position
- Console-Log: "Redo performed"

**Status:** ⏳ **Zu testen**

---

### 8. ESC zum Abbrechen

**Schritte:**

1. Edit-Mode aktiv
2. `ESC` drücken

**Erwartetes Ergebnis:**

- Edit-Mode wird deaktiviert
- Kreise verschwinden
- Baselines bleiben sichtbar

**Status:** ⏳ **Zu testen**

---

### 9. Speichern der Änderungen

**Schritte:**

1. Baseline bearbeitet (Punkte verschoben/hinzugefügt/gelöscht)
2. Button "💾 Speichern" klicken

**Erwartetes Ergebnis:**

- Alert: "Gespeichert!"
- JSON-Datei in `C:/webtrees_scans/output/` wird aktualisiert
- Baseline-Daten sind im JSON enthalten

**Status:** ⏳ **Zu testen**

### 9a. JSON-Datei verifizieren

**Schritte:**

1. Nach Speichern (siehe oben)
2. JSON-Datei öffnen: `C:/webtrees_scans/output/[filename].json`
3. Baseline-Daten prüfen

**Erwartetes Format:**

```json
{
  "pages": [{
    "lines": [{
      "bbox": [x, y, w, h],
      "text": "...",
      "confidence": 0.85,
      "baseline": [[x1,y1], [x2,y2], [x3,y3]],
      "polygon": [[x1,y1], ...]
    }]
  }]
}
```

**Status:** ⏳ **Zu testen**

---

### 10. Änderungen neuladen

**Schritte:**

1. Baseline bearbeiten + Speichern
2. Seite neu laden (F5)
3. Baseline-Modus aktivieren

**Erwartetes Ergebnis:**

- Geänderte Baselines werden korrekt geladen
- Punkte sind an den gespeicherten Positionen
- Keine Datenverluste

**Status:** ⏳ **Zu testen**

---

## Edge Cases & Error Handling

### E1: Versuch nur 2 Punkte zu haben und einen zu löschen

**Test:**

- Baseline mit 2 Punkten
- Rechtsklick auf einen Punkt

**Erwartung:**

- Alert: "Baseline muss mindestens 2 Punkte haben!"
- Punkt wird NICHT gelöscht

**Status:** ⏳ **Zu testen**

---

### E2: Mehrfach-Undo bis Stack leer

**Test:**

- 5x Änderungen machen
- 6x `Ctrl+Z` drücken

**Erwartung:**

- Erste 5x: Undo funktioniert
- 1. Mal: Console-Log "Nothing to undo"
- Keine Fehler

**Status:** ⏳ **Zu testen**

---

### E3: Pan während Edit-Mode

**Test:**

- Edit-Mode aktiv
- Versuchen Bild zu verschieben (Pan)

**Erwartung:**

- Pan funktioniert NORMAL
- Keine Punkte werden versehentlich verschoben
- Konfliktfreie Nutzung

**Status:** ⏳ **Zu testen**

---

## Performance Tests

### P1: Viele Punkte (10+) per Line

**Test:**

- Baseline mit 15 Punkten erstellen
- Punkte verschieben

**Erwartung:**

- Kein Lag beim Drag
- Smooth Rendering
- Keine Browser-Verlangsamung

**Status:** ⏳ **Zu testen**

---

### P2: Viele Lines (50+)

**Test:**

- Dokument mit 50+ Textzeilen
- Baseline-Modus aktivieren
- Edit-Mode aktivieren

**Erwartung:**

- Rendering < 1 Sekunde
- Edit-Mode < 1 Sekunde
- Responsive UI

**Status:** ⏳ **Zu testen**

---

## Browser-Kompatibilität

### B1: Chrome/Edge (Chromium)

- [ ] Baseline-Visualisierung
- [ ] Drag & Drop
- [ ] Keyboard Shortcuts

### B2: Firefox

- [ ] Baseline-Visualisierung
- [ ] Drag & Drop
- [ ] Keyboard Shortcuts

### B3: Safari (falls verfügbar)

- [ ] Baseline-Visualisierung
- [ ] Drag & Drop  
- [ ] Keyboard Shortcuts

**Status:** ⏳ **Zu testen**

---

## Bugs gefunden

*Leere Liste - während Tests ausfüllen*

### Bug #1: [Titel]

- **Beschreibung:**
- **Schritte zum Reproduzieren:**
- **Erwartetes Verhalten:**
- **Tatsächliches Verhalten:**
- **Schweregrad:** Hoch / Mittel / Niedrig
- **Status:** Offen / In Arbeit / Behoben

---

## Test-Ergebnis

**Datum:** __________

**Tester:** __________

**Overall Status:**

- [ ] Alle Tests bestanden
- [ ] Tests mit kleineren Issues bestanden
- [ ] Kritische Bugs gefunden (nicht production-ready)

**Notizen:**

---

## Checkliste vor Production Release

- [ ] Alle manuellen Tests durchgeführt
- [ ] Performance akzeptabel (< 1s Renderzeit)
- [ ] Keine kritischen Bugs
- [ ] Dokumentation vollständig
- [ ] Code-Review abgeschlossen
- [ ] Browser-Kompatibilität geprüft
- [ ] Backup-Strategie für JSON-Dateien
- [ ] User-Training-Material erstellt

---

## Quick-Start für Testing

```bash
# 1. Webtrees starten/öffnen
http://localhost/webtrees

# 2. Login als Admin

# 3. ChurchBook HTR Menü öffnen

# 4. Testbild hochladen (optional)
# ODER: Existierendes Bild auswählen

# 5. Editor öffnen

# 6. Tests durchführen (siehe oben)
```

## Console Commands (für Debugging)

```javascript
// Check state
console.log(state);

// Check undo/redo stacks
console.log('Undo Stack:', state.undoStack.length);
console.log('Redo Stack:', state.redoStack.length);

// Manual undo/redo
undo();
redo();

// Check baseline data
console.log('Line 0 baseline:', state.lines[0].baseline);
```

---

**Letztes Update:** 2026-01-16, 22:40
