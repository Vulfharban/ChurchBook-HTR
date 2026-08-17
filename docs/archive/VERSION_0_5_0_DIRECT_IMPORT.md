# Version 0.5.0 - Direct Import Feature

**Datum:** 15. Januar 2026  
**Status:** ✅ **Implementiert**

---

## 🎯 Zusammenfassung

Version 0.5.0 führt den **Direct Import mit Step-by-Step Review** ein!

### Was ist neu

✅ **Import-Review-Seite**  

- Schritt-für-Schritt-Bestätigung jedes Datensatzes
- Vorschau von Name, Datum, Ort, Ereignis
- Confidence-Anzeige
- Importieren / Überspringen / Abbrechen

✅ **Webtrees-Import-Service**  

- Direktes Anlegen von Personen in Webtrees-Datenbank
- Automatische GEDCOM-Generierung pro Entry
- Fehlerbehandlung

✅ **Verbesserter Workflow**  

- Kein Download/Upload mehr nötig
- Direkte Integration in den Stammbaum
- Sofortiges Feedback

---

## 🔄 Neuer Workflow

```
HTR-Ergebnisse im Editor
    ↓
Klick: "In Stammbaum übernehmen"
    ↓
Import-Review-Seite lädt
    ↓
Für jeden Eintrag:
    ├─ Vorschau anzeigen
    ├─ Benutzer entscheidet
    │  ├─ Importieren → Person wird angelegt
    │  ├─ Überspringen → Nächster Eintrag
    │  └─ Abbrechen → Zurück
    └─ Fortschritt wird angezeigt
    ↓
Completion-Screen:
    - Statistiken (Gesamt / Importiert / Übersprungen)
    - Links: Dashboard, Stammbaum
```

---

## 📂 Neue Dateien

| Datei | Zeilen | Beschreibung |
|-------|--------|-------------|
| `Services/WebtreesImportService.php` | ~180 | Import-Service für direktes Anlegen |
| `resources/views/import_review.phtml` | ~400 | Review-Seite mit UI |
| `module.php` (erweitert) | +117 | Import-Actions |

---

## 🚨 Wichtiger Hinweis

**ACHTUNG:** Die aktuelle Implementierung hat eine **Einschränkung**:

Webtrees' interne API für direktes Anlegen von Personen ist **komplexer** als gedacht. Die `GedcomImportService` erwartet spezielle Formate und Berechtigungen.

### Empfohlener nächster Schritt

Statt `GedcomImportService::importRecord()` sollte verwendet werden:

- `Tree::createIndividual()` - Direktes Anlegen von Personen
- Oder: `Tree::createRecord()` - GEDCOM-String direkt einfügen

Dies erfordert:

1. Webtrees-Datenbank-Zugriff
2. Transaktions-Handling
3. Sequence-Number-Generierung (für XREFs)

---

## ✅ Was funktioniert

- ✅ Import-Review-UI ist vollständig
- ✅ Schritt-für-Schritt-Workflow
- ✅ AJAX-Kommunikation
- ✅ Fortschrittsanzeige
- ✅ Statistiken

## ⏳ Was noch zu testen ist

- ⏳ Webtrees-API-Integration
- ⏳ Direktes Anlegen von Personen
- ⏳ Fehlerbehandlung bei DB-Fehlern

---

## 🎓 Verwendung (Konzept)

1. Editor öffnen
2. HTR-Results überprüfen
3. Klick: "In Stammbaum übernehmen"
4. Review-Seite öffnet sich
5. Für jeden Eintrag:
   - Vorschau prüfen
   - "Importieren" klicken
6. Fertig! Personen sind im Stammbaum

---

## 📖 Nächste Schritte für vollständige Funktionalität

1. Webtrees Tree API studieren
2. `Tree::createIndividual()` verwenden
3. Transaction-Handling implementieren
4. End-to-End-Test

---

**Status:** UI & Workflow fertig, DB-Integration benötigt Webtrees-API-Research.
