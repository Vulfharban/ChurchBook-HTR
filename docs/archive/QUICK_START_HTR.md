# Quick Start: HTR Plugin testen

## ✅ Voraussetzungen (bereits erfüllt)

- [x] Python Virtual Environment eingerichtet (`.venv`)
- [x] Dependencies installiert (`requirements.txt`)
- [x] TrOCR-Kurrent Modell heruntergeladen (~330MB)
- [x] Rust-Engine kompiliert (`target/release/htr-engine.exe`)

---

## 🚀 So testest du das HTR-Plugin

### Option 1: Schnelltest mit Python-Skript

**Test ob das Modell funktioniert:**

```powershell
# Virtual Environment aktivieren
.venv\Scripts\Activate.ps1

# Modell-Test (sollte "✓ TEST SUCCESSFUL!" anzeigen)
python training/test_workaround.py

# Mit einem echten Bild testen
python training/htr_inference.py "c:\webtrees_scans\input\0069412-00022.jpg"
```

**Erwartete Ausgabe:**

```json
{
  "results": [
    {
      "text": "d. 9. January ist zu Plate geboren...",
      "confidence": 0.85,
      "success": true
    }
  ]
}
```

---

### Option 2: End-to-End-Test mit Webtrees

**1. Annotation erstellen (via Webtrees UI)**

1. Öffne Webtrees: `http://localhost/webtrees`
2. Gehe zu Admin → ChurchBook HTR → Einträge markieren
3. Wähle ein Bild aus: `0069412-00022.jpg`
4. GEDCOM-Daten werden automatisch geladen (falls vorhanden)
5. Zeichne Bounding Boxes um die Einträge
6. Klicke "Speichern & Verarbeiten"

**Was passiert:**

- JSON wird gespeichert: `c:\webtrees_scans\training\0069412-00022_entries.json`
- Rust-Engine wird aufgerufen
- Für Einträge **mit** GEDCOM: Transkription wird verwendet
- Für Einträge **ohne** GEDCOM: HTR-Modell wird ausgeführt
- Ergebnis: `c:\webtrees_scans\output\0069412-00022.json`

---

### Option 3: Manueller Rust-Engine-Test

**Bereite ein Test-JSON vor:**

```json
{
  "entries": [
    {
      "x": 100,
      "y": 200,
      "width": 600,
      "height": 80,
      "entryNumber": 1
    }
  ]
}
```

Speichere als: `c:\webtrees_scans\training\test_entries.json`

**Rust-Engine aufrufen:**

```powershell
cd rust_engine
.\target\release\htr-engine.exe regions `
  -i "c:\webtrees_scans\input\0069412-00022.jpg" `
  -j "c:\webtrees_scans\training\test_entries.json" `
  -o "c:\webtrees_scans\output\test_result.json"
```

**Was du sehen solltest:**

```
Processing regions from JSON...
  Entry #1: Running HTR inference...
  ✓ HTR Result: d. 9. January ist zu Plate geboren (confidence: 0.87)
Saved region results to "c:\webtrees_scans\output\test_result.json"
```

**Ergebnis-JSON:**

```json
{
  "lines": [
    {
      "bbox": [100, 200, 600, 80],
      "text": "d. 9. January ist zu Plate geboren",
      "confidence": 0.87,
      "orig_entry_id": 1
    }
  ]
}
```

---

## 🔍 Troubleshooting

### Problem: "Python virtual environment not found"

**Lösung:**

```powershell
cd c:\Dev\rust\webtrees_htr_plugin
python -m venv .venv
.venv\Scripts\Activate.ps1
pip install -r training/requirements.txt
```

### Problem: "Inference script not found"

**Prüfe:**

```powershell
Test-Path "c:\Dev\rust\webtrees_htr_plugin\training\htr_inference.py"
```

Sollte `True` zurückgeben.

### Problem: Modell lädt langsam / Download-Fehler

**Prüfe Cache:**

```powershell
# Modell wird hier gespeichert:
$env:USERPROFILE\.cache\huggingface\hub
```

**Manueller Download:**

```powershell
python training/export_model_to_onnx.py
```

---

## 📊 Performance-Erwartungen

| Schritt | Dauer | Anmerkung |
|---------|-------|-----------|
| Erstes Modell-Laden | 5-15s | Nur beim ersten Mal |
| Nachfolgende Inferenz | 0.5-2s/Zeile | CPU-abhängig |
| GEDCOM-Modus (ohne HTR) | <0.1s | Sehr schnell |

---

## ✅ Nächste Schritte

1. **Test mit echten Daten:** Verarbeite 5-10 Kirchenbuch-Seiten
2. **Qualität prüfen:** Vergleiche HTR-Ergebnisse mit Originalen
3. **Feedback sammeln:** Notiere Probleme/Verbesserungsideen
4. **Webtrees-Integration:** Editor-Funktion nutzen um Korrekturen zu machen

---

**Viel Erfolg beim Testen! 🚀**

Bei Fragen: Siehe `docs/HTR_INTEGRATION_COMPLETE.md` für Details.
