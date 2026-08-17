# End-to-End Test Plan - Webtrees HTR Plugin

**Version:** 1.0.0  
**Datum:** 18. Januar 2026  
**Ziel:** Vollständige Validierung des Workflows

---

## 🎯 Test-Ziel

**Hypothese:** Ein User kann einen Kirchenbuch-Scan hochladen und automatisch in Webtrees importieren, mit über 80% Genauigkeit und weniger als 5 Minuten manuellem Aufwand pro Seite.

---

## 📋 Vorbereitung (30 Min)

### **1. Test-Umgebung prüfen**

```powershell
# PowerShell - Alle Services prüfen

# 1. Webtrees erreichbar?
Start-Process "http://localhost/webtrees"

# 2. Rust Engine kompiliert?
cd C:\Dev\rust\webtrees_htr_plugin\rust_engine
.\target\debug\htr-engine.exe --version
# Erwartete Ausgabe: "htr-engine 0.1.0"

# 3. Python Environment aktiv?
cd C:\Dev\rust\webtrees_htr_plugin
.\.venv\Scripts\activate
python training/htr_inference.py --list-models
# Erwartete Ausgabe: Liste der 5 Modelle

# 4. Verzeichnisse existieren?
Test-Path C:\webtrees_scans\input
Test-Path C:\webtrees_scans\output
# Beide sollten: True
```

### **2. Test-Daten vorbereiten**

**Option A: Krojanke Register verwenden** (empfohlen)

```text
Datei: krojanke_page_X.jpg
Quelle: Dein bestehendes Test-Set
Erwartung: ~20 Zeilen, Deutsche Kurrent
```

### Anforderungen

```text
- Format: JPG oder PNG
- Auflösung: >300 DPI
- Dateigröße: <200 MB
- Inhalt: Klare Handschrift, 10-30 Zeilen
```

### **3. Baseline-Messung (Ground Truth)**

**Wichtig:** Vor dem Test manuell transkribieren!

```text
Beispiel (erste 3 Einträge):

1. Johann Schmidt, geb. 15. März 1845 in Krojanke
2. Maria Müller, geb. 1. April 1846 in Schneidemühl
3. Peter Wagner, gest. 10. Mai 1847 in Krojanke

→ Speichern als: test_ground_truth.txt
```

**Zweck:** Später Accuracy-Vergleich

---

## 🧪 TEST-DURCHFÜHRUNG

### **Phase 1: Upload & Verarbeitung** (5 Min)

#### **Schritt 1.1: Admin-Panel öffnen**

```text
1. Browser: http://localhost/webtrees
2. Anmelden als Admin
3. Menü → ChurchBook HTR
4. Tab → "Upload"
```

**Screenshot:** `test_01_admin_panel.png`

---

#### **Schritt 1.2: HTR-Modell wählen**

```text
1. Tab → "Konfiguration"
2. HTR-Modell: "Deutsche Kurrent (1800-1911)" auswählen
3. "Modell speichern" klicken
4. Erfolg-Meldung prüfen
```

**Erwartung:** ✅ "Einstellungen gespeichert"  
**Screenshot:** `test_02_model_selection.png`

---

#### **Schritt 1.3: Scan hochladen**

```text
1. Zurück zu Tab "Upload"
2. Drag & Drop: krojanke_page_1.jpg
3. "Jetzt hochladen (1 Dateien)" klicken
4. Warten...
```

**Erwartete Dauer:**

- CPU: ~30-60 Sekunden
- GPU: ~5-10 Sekunden

**Erwartete Ausgabe:**

```text
✓ 1 Dateien erfolgreich hochgeladen und verarbeitet.

[Button] ✏️ Einträge markieren: krojanke_page_1.jpg
```

**Screenshot:** `test_03_upload_success.png`

**⚠️ FEHLERFALL:**

```text
Fehler bei der HTR-Verarbeitung (Code 1)
Engine Output: ...
```

→ **Checkliste:**

- [ ] Rust Binary existiert?
- [ ] Python Environment aktiv?
- [ ] Modell heruntergeladen?
- [ ] CUDA-Fehler (GPU)? → CPU probieren

---

### **Phase 2: Editor - Text überprüfen** (10 Min)

#### **Schritt 2.1: Editor öffnen**

```text
1. Klick auf "Einträge markieren: krojanke_page_1.jpg"
   ODER
2. Dashboard → "Übersicht" → "Korrigieren" bei der Datei
```

**Erwartung:** Editor lädt mit Bild + erkannten Zeilen

**Screenshot:** `test_04_editor_opened.png`

---

#### **Schritt 2.2: Zeilenerkennung evaluieren**

**Prüfen:**

- [ ] Werden alle Zeilen erkannt? (Visuelle Inspektion)
- [ ] Baselines liegen auf den Zeilen? (SVG Overlay)
- [ ] Entry-Nummern korrekt erkannt? (1., 2., 3., ...)

**Erwartung:**

```text
Detected: 20/22 Zeilen (>90%)
Baselines: Visuell korrekt positioniert
Entry Numbers: 15/17 erkannt (>85%)
```

**Metriken notieren:**

```text
Zeilen erkannt: __ / __  (___%)
Entry-Nummern: __ / __  (___%)
```

**Screenshot:** `test_05_lines_detected.png`

---

#### **Schritt 2.3: HTR-Accuracy evaluieren**

**Ersten Eintrag vergleichen:**

**Ground Truth:**

```
1. Johann Schmidt, geb. 15. März 1845 in Krojanke
```

**HTR Output:**

```
1. Johann Schmidt, geb. 15. März 1845 in Krojanke
```

**Character Error Rate (CER) manuell berechnen:**

```text
Fehler = Levenshtein Distance
CER = Fehler / Länge(Ground Truth) * 100

Beispiel:
Ground: "Johann Schmidt"  (14 chars)
Output: "Johann Schm1dt"  (14 chars, 1 Fehler: 'i'→'1')
CER = 1/14 * 100 = 7.1%
```

**Alle Einträge testen:**

```text
Entry 1: CER = ___% 
Entry 2: CER = ___%
Entry 3: CER = ___%
...
Durchschnitt: ___% (Ziel: <10%)
```

---

#### **Schritt 2.4: Confidence-Score prüfen**

**Im Editor:**

```text
1. Durchschnitts-Confidence ansehen (oben rechts)
2. Filter "Niedrig" aktivieren
3. Zeilen mit niedriger Confidence manuell prüfen
```

**Erwartung:**

```text
Durchschnitt: >80%
Niedrige (<60%): <10% der Zeilen
```

**Metriken:**

```
Avg Confidence: ___%
High (>80%):    __ / __ Zeilen
Medium (60-80%): __ / __ Zeilen
Low (<60%):      __ / __ Zeilen
```

---

#### **Schritt 2.5: Text korrigieren**

**Fehler finden und korrigieren:**

```
Beispiel:
Falsch: "Johann Schm1dt" 
Richtig: "Johann Schmidt"

→ Im Editor Text inline editieren
→ "Speichern" klicken
```

**Zeit messen:**

```
Start: __:__
Ende:  __:__
Dauer: __ Minuten

Ziel: <5 Minuten pro Seite
```

**Screenshot:** `test_06_corrections_made.png`

---

### **Phase 3: Import Review - Duplikate** (5 Min)

#### **Schritt 3.1: Import Review öffnen**

```
1. Menü → ChurchBook HTR
2. Tab → "Import"
3. Klick auf krojanke_page_1.json
```

**Erwartung:** Liste der Einträge mit Parsed Data

**Screenshot:** `test_07_import_review.png`

---

#### **Schritt 3.2: Duplikat-Prüfung testen**

**Test-Szenario:** Person bereits im Stammbaum

**Vorbereitung:**

```
1. Webtrees: Manuell "Johann Schmidt" anlegen
   - Vorname: Johann
   - Nachname: Schmidt
   - Geburt: 15 MAR 1845
   - Ort: Krojanke
2. Speichern
```

**Import Review neu laden:**

```
3. Zurück zu Import Review
4. Eintrag #1 ansehen
```

**Erwartung:**

```
[!] Mögliche Duplikate gefunden:

┌─────────────────────────────────────┐
│ 95% Übereinstimmung                │
│ Johann Schmidt                      │
│ * 15 MAR 1845 in Krojanke          │
│                                     │
│ [Verknüpfen] [Ignorieren]          │
└─────────────────────────────────────┘
```

**Aktionen testen:**

```
A) "Mit dieser Person verknüpfen" → Zähler "Übersprungen" erhöht sich
B) "Ignorieren" → Warnung verschwindet
```

**Screenshot:** `test_08_duplicate_detected.png`

---

#### **Schritt 3.3: False-Negative testen**

**Neuen Eintrag importieren (ohne Duplikat):**

```
Entry #2: "Maria Müller"
Erwartung: [✓] Keine Duplikate gefunden
```

**Screenshot:** `test_09_no_duplicates.png`

---

### **Phase 4: Final Import** (2 Min)

#### **Schritt 4.1: Import durchführen**

```
1. Entry #2 auswählen (Maria Müller)
2. "Importieren" klicken
3. Erfolgs-Meldung warten
```

**Erwartung:**

```
✓ Person erfolgreich angelegt: Maria Müller
```

**Screenshot:** `test_10_import_success.png`

---

#### **Schritt 4.2: Webtrees validieren**

```
1. Webtrees → Stammbaum öffnen
2. Suche: "Maria Müller"
3. Person-Seite öffnen
```

**Prüfen:**

- [ ] Name korrekt: "Maria Müller"
- [ ] Geburtsdatum: "1 APR 1846"
- [ ] Geburtsort: "Schneidemühl"
- [ ] Quelle: "HTR Import: krojanke_page_1.jpg" (optional)

**Screenshot:** `test_11_webtrees_person.png`

---

## 📊 ERFOLGS-METRIKEN

### **✅ Success Criteria**

| Metrik | Ziel | Tatsächlich | Status |
|--------|------|-------------|--------|
| **Upload erfolgreich** | 100% | ___% | ☐ |
| **Zeilen erkannt** | >90% | ___% | ☐ |
| **HTR Accuracy (CER)** | <10% | ___% | ☐ |
| **Avg Confidence** | >80% | ___% | ☐ |
| **Entry-Nummern erkannt** | >85% | ___% | ☐ |
| **Duplikat erkannt** | 100% | ___% | ☐ |
| **Import erfolgreich** | 100% | ___% | ☐ |
| **Manuelle Korrekturzeit** | <5min | ___min | ☐ |
| **Gesamt-Workflow-Zeit** | <10min | ___min | ☐ |

---

### **📈 Performance-Messung**

```
System-Specs:
- CPU: _______________
- RAM: _______________
- GPU: _______________ (CUDA: Ja/Nein)

Timing:
- Upload → Verarbeitung: ___ Sekunden
- Editor laden: ___ Sekunden
- Import Review laden: ___ Sekunden
- Final Import: ___ Sekunden

Gesamt: ___ Minuten
```

---

## 🐛 FEHLER-PROTOKOLL

**Format:**

```
Fehler #1:
- Schritt: _______
- Symptom: _______
- Fehlermeldung: _______
- Lösung: _______
- Status: [Behoben/Offen]

Screenshot: test_error_01.png
```

---

## 🎯 ERWARTETE ISSUES

### **Bekannte Schwachstellen:**

| Issue | Wahrscheinlichkeit | Workaround |
|-------|-------------------|------------|
| Sehr gekrümmte Zeilen nicht erkannt | Medium | Baseline manuell anpassen |
| "1." nicht als Entry-Nummer erkannt | Low | Editor: Manuell als z1 markieren |
| Sonderzeichen (ä, ö, ü) falsch | Low | Im Editor korrigieren |
| Confidence <60% bei unleserlich | High | Normal, manuelle Korrektur |

---

## ✅ POST-TEST CHECKLIST

Nach erfolgreichem Test:

- [ ] **Screenshots** alle erstellt (test_01.png - test_11.png)
- [ ] **Metriken** dokumentiert (Tabelle ausgefüllt)
- [ ] **Fehler-Protokoll** geschrieben
- [ ] **Test-Report** erstellen (siehe unten)
- [ ] **GitHub Issue** erstellen für gefundene Bugs
- [ ] **Performance-Daten** in Tabelle eintragen

---

## 📝 TEST-REPORT TEMPLATE

Erstellen als: `TEST_REPORT_2026_01_XX.md`

```markdown
# End-to-End Test Report

**Datum:** __.__. 2026
**Tester:** ______
**Version:** 1.0.0
**Scan:** krojanke_page_1.jpg

## Zusammenfassung

✅ **PASS** / ❌ **FAIL**

Overall Score: __ / 9 Metriken erfüllt

## Detaillierte Ergebnisse

### Upload & Verarbeitung
- Status: ✅ / ❌
- Zeit: ___ Sekunden
- Issues: ______

### Zeilenerkennung  
- Erkannt: __ / __ Zeilen (___%)
- Baselines: ✅ Korrekt / ❌ Falsch
- Issues: ______

### HTR Accuracy
- Durchschnitt CER: ___%
- Confidence: ___%
- Issues: ______

### Duplikat-Erkennung
- True Positive: ✅ / ❌
- False Positive: Ja / Nein
- Issues: ______

### Import
- Status: ✅ / ❌
- Webtrees Daten korrekt: ✅ / ❌
- Issues: ______

## Performance

| Step | Zeit |
|------|------|
| Upload | ___s |
| HTR | ___s |
| Editor | ___s |
| Import | ___s |
| **Gesamt** | **___min** |

## Bugs gefunden

1. [BUG-001] ______
2. [BUG-002] ______

## Empfehlungen

1. ______
2. ______

## Fazit

______
```

---

## 🚀 NÄCHSTE SCHRITTE

**Nach erfolgreichem Test:**

1. ✅ **Bugs fixen** (falls gefunden)
2. ✅ **Performance optimieren** (falls <Ziel)
3. ✅ **Dokumentation updaten** (README mit echten Zahlen)
4. ✅ **Community Release** vorbereiten

**Bei Fehlschlag:**

1. 🐛 **Debug-Session** (Logs analysieren)
2. 🔧 **Fixes implementieren**
3. 🔄 **Re-Test** durchführen

---

## 📞 SUPPORT

**Bei Problemen:**

1. **Logs prüfen:**

   ```
   - Browser Console (F12)
   - PHP Error Log (/var/log/apache2/error.log)
   - Rust stderr output
   ```

2. **GitHub Issue** erstellen mit:
   - Test-Report
   - Screenshots
   - Error Logs
   - System-Specs

---

**Test-Plan erstellt!** 🧪  
**Bereit für den ersten echten Test!** 🚀

**Viel Erfolg!** ✨
