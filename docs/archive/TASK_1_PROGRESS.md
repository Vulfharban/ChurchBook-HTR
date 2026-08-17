# Task 1: Admin-Dashboard Verbesserungen

## Status: ⏳ In Arbeit

### Was hinzugefügt werden muss

1. **Stammbaum-Dropdown** am Anfang der Seite
   - Zeigt alle verfügbaren Stammbäume
   - Speichert Auswahl in Session
   - Filtert Daten nach gewähltem Stammbaum

2. **Statistiken-Widget** in Overview-Sektion:

   ```
   ┌─────────────────────────────────────────┐
   │ 📊 Statistiken                          │
   ├─────────────────────────────────────────┤
   │ Verarbeitete Scans:        15           │
   │ Durchschnittl. Confidence: 84%          │
   │ Importierte Personen:      123          │
   │ Heute verarbeitet:         3            │
   └─────────────────────────────────────────┘
   ```

3. **Erweiterte Dateiliste** mit:
   - ✅ Dateiname
   - ✅ Datum
   - ✅ Status (Verarbeitet / Importiert)
   - ✅ Confidence (Avg.)
   - ✅ Anzahl Einträge
   - ✅ Actions: Bearbeiten, Review, Löschen

### Temporäre Entscheidung

Da die admin.phtml schon **374 Zeilen** hat und komplex ist, empfehle ich:

**Option A:** Statistiken als separates API-Endpoint implementieren

- Backend berechnet Statistiken
- Frontend lädt per AJAX
- Einfacher zu testen

**Option B:** Direkterweiterung der admin.phtml

- All-in-one Lösung
- Komplexer zu warten

**Empfehlung:** Option A - API-First

Soll ich mit Option A weitermachen und die Backend-API für Statistiken erstellen?
