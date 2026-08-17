# Webtrees-Export-Funktion - Dokumentation

**Version:** 0.4.0  
**Datum:** 15. Januar 2026  
**Status:** ✅ Implementiert

---

## 🎯 Übersicht

Die Webtrees-Export-Funktion ermöglicht es, HTR-erkannte Kirchenbucheinträge direkt in Webtrees zu übernehmen. Dies erfolgt durch:

1. **Automatische GEDCOM-Generierung** aus HTR-Ergebnissen
2. **Heuristische Text-Analyse** zur Extraktion von Namen, Daten und Orten
3. **Download-Funktion** im Editor
4. **Import-Anleitung** für Webtrees

---

## 🔄 Workflow

```
HTR-Ergebnisse (JSON)
    ↓
Editor: "In Webtrees übernehmen" klicken
    ↓
GedcomGenerator Service
    ├─ Parse HTR-Text
    ├─ Extrahiere Namen (Vorname, Nachname)
    ├─ Extrahiere Daten (geboren, getauft, gestorben)
    ├─ Extrahiere Orte (zu ..., in ...)
    └─ Generiere GEDCOM 5.5.1
    ↓
Download: {filename}_htr_export.ged
    ↓
Modal: Import-Anweisungen
    ↓
Benutzer importiert in Webtrees
    ↓
Personen/Ereignisse in Stammbaum ✅
```

---

## 📝 GEDCOM-Struktur

### Generierte Records pro Eintrag

```gedcom
0 @I0001@ INDI
1 NAME Johann /Schmidt/
2 GIVN Johann
2 SURN Schmidt
1 BIRT
2 DATE 09 JAN 1677
2 PLAC Plate
2 SOUR @S1@
3 PAGE Bild: 0069412-00022.jpg, Eintrag Nr. 2
3 DATA
4 TEXT d. 9. January ist zu Plate geboren Claus...
1 NOTE HTR automatisch erkannt (Confidence: 87%)
2 CONT d. 9. January ist zu Plate geboren...
1 SOUR @S1@
```

### Quelle (Source)

```gedcom
0 @S1@ SOUR
1 TITL Kirchenbuch - 0069412-00022.jpg
1 ABBR KB HTR
1 NOTE Automatisch erkannt mit ChurchBook HTR Plugin
1 OBJE
2 FILE 0069412-00022.jpg
2 FORM jpeg
```

---

## 🧠 Text-Parsing (Heuristik)

Der `GedcomGenerator` parst deutsche Kirchenbucheinträge mit folgenden Regeln:

### 1. **Datumserkennung**

Pattern: `\d{1,2}\.?\s*(Monat)\s*(\d{4}|\d{2})`

Beispiele:

- `9. Januar 1677` → `09 JAN 1677`
- `15. Feb 1680` → `15 FEB 1680`
- `1. März 77` → `01 MAR 1677` (1600s angenommen)

### 2. **Ereignistyp-Erkennung**

| Keywords | Ereignistyp |
|----------|-------------|
| geboren, geb., natus | BIRT (Geburt) |
| getauft, baptizat | BAPM (Taufe) |
| gestorben, †, obiit | DEAT (Tod) |

### 3. **Ortserkennung**

Pattern: `\b(zu|in|von|aus)\s+([A-ZÄÖÜ][a-zäöüß]+...)`

Beispiele:

- `zu Plate` → PLAC: Plate
- `in Hamburg` → PLAC: Hamburg
- `von Rostock` → PLAC: Rostock

### 4. **Namenserkennung**

- Kapitalisierte Wörter werden als Namen identifiziert
- Ausschluss: Monatsnamen, Keywords (geboren, etc.)
- **Annahme:** Erstes Wort = Vorname, Letztes Wort = Nachname

Beispiel:

- `Johann Schmidt` → GIVN: Johann, SURN: Schmidt
- `Maria Elisabeth Müller` → GIVN: Maria, SURN: Müller

---

## 💡 Verwendung

### Im Editor

1. HTR-Ergebnisse überprüfen/korrigieren
2. Klick auf **"In Webtrees übernehmen"**
3. GEDCOM-Datei wird heruntergeladen
4. Modal zeigt Import-Anleitung

### In Webtrees

1. **Verwaltung** → **Stammbaum verwalten** → **Daten importieren**
2. GEDCOM-Datei auswählen: `{filename}_htr_export.ged`
3. **"Datei importieren"** klicken
4. Importierte Personen überprüfen

---

## ⚠️ Wichtige Hinweise

### Automatische Erkennung

Die Text-Analyse ist **heuristisch** und funktioniert am besten mit:

- ✅ Klaren deutschen Kirchenbucheinträgen
- ✅ Strukturiertem Format: "d. [Datum] [Ereignis] zu [Ort] [Name]"
- ⚠️ Komplexe oder unleserliche Einträge können fehlerhaft geparst werden

### Empfehlung

1. **Vor dem Export:** Texte im Editor korrigieren
2. **Nach dem Import:** Alle Daten in Webtrees überprüfen
3. **Bei Fehlern:** Manuelle Nachkorrektur in Webtrees

---

## 🔧 Technische Details

### Dateien

| Datei | Beschreibung |
|-------|-------------|
| `Services/GedcomGenerator.php` | GEDCOM-Generator mit Parsing-Logik |
| `module.php` → `getExportGedcomAction()` | Backend-API für Export |
| `resources/views/editor.phtml` | UI mit Export-Button + Modal |

### API Endpoint

```
GET /module?module=genea-churchbook-htr&action=ExportGedcom&filename={image}.jpg
```

**Response:**

- Content-Type: `text/plain; charset=UTF-8`
- Content-Disposition: `attachment; filename="{image}_htr_export.ged"`

---

## 📊 Beispiel

### HTR-Input (JSON)

```json
{
  "lines": [
    {
      "bbox": [100, 200, 600, 80],
      "text": "d. 9. Januar 1677 ist zu Plate geboren Johann Schmidt",
      "confidence": 0.87,
      "orig_entry_id": 2
    }
  ]
}
```

### GEDCOM-Output

```gedcom
0 HEAD
1 SOUR ChurchBook HTR Plugin
...
0 @I0001@ INDI
1 NAME Johann /Schmidt/
2 GIVN Johann
2 SURN Schmidt
1 BIRT
2 DATE 09 JAN 1677
2 PLAC Plate
2 SOUR @S1@
3 PAGE Bild: 0069412-00022.jpg, Eintrag Nr. 2 (Position: x=100, y=200)
3 DATA
4 TEXT d. 9. Januar 1677 ist zu Plate geboren Johann Schmidt
1 NOTE HTR automatisch erkannt (Confidence: 87%)
...
```

---

## 🚀 Erweiterungsmöglichkeiten

### Version 0.5.0

- [ ] **Verbesserte Parsing-Regeln** für lateinische Einträge
- [ ] **Familien-Beziehungen** automatisch erkennen (Eltern, Kinder)
- [ ] **Paten/Zeugen** extrahieren
- [ ] **Heiratseinträge** verarbeiten (MARR)
- [ ] **Multi-Language Support** (Deutsch, Latein)

### Version 0.6.0

- [ ] **Direct Import API** (ohne Download/Upload)
- [ ] **Machine Learning** für besseres Name-Parsing
- [ ] **Duplikat-Erkennung** vor Import
- [ ] **Batch-Export** mehrerer Seiten zu einem GEDCOM

---

## ✅ Checkliste für Benutzer

Vor dem Export:

- [ ] HTR-Texte im Editor überprüft
- [ ] Offensichtliche Fehler korrigiert
- [ ] Alle wichtigen Einträge haben Confidence > 70%

Nach dem Import:

- [ ] Importierte Personen in Webtrees geprüft
- [ ] Namen korrekt?
- [ ] Daten plausibel?
- [ ] Orte korrekt?
- [ ] Quellenverweis vorhanden?

---

**Bei Problemen:** Siehe `docs/QUICK_START_HTR.md` oder kontaktieren Sie den Support.
