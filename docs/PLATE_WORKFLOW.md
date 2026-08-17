# Workflow: Plate Kirchenbücher Transkription für HTR-Training

## 📝 Transkriptions-Format in Webtrees

### In der Quelle (SOURCE) - TEXT oder NOTE Feld

```
=== TRANSKRIPTION ===
Zeile 1: d. 26 February ist zu Bantzkow gebohren Marie
Zeile 2: Albrechts getauft d. 2. Marty. Gefattern sind
Zeile 3: 1) Dorthie Müller 2) Maria Bohtfürs 3) Jochim
Zeile 4: Paßow

=== METADATEN ===
Bild: H:\Kirchenbücher\1_DE Mecklenburg\Plate\1676-1771 Taufen\0069412-00022.jpg
Seite: links, 5. Eintrag
Qualität: mäßig lesbar
```

## ✅ Wichtige Regeln

1. **Zeilennummern**: Fortlaufend (1, 2, 3, 4, ...)
2. **Bildpfad**: Absoluter Pfad zur Bilddatei
3. **Position**: Beschreibung wo auf dem Bild (links/rechts/mittig, welcher Eintrag)
4. **Qualität**: Optional - hilft später beim Training
   - `gut lesbar`
   - `mäßig lesbar`  
   - `schwer lesbar`

## 🔄 Workflow

### 1. Transkribieren in Webtrees

- Öffne deinen Plate-Stammbaum
- Bei jeder Quelle/Person:
  - Füge NOTE oder TEXT hinzu
  - Nutze das obige Format

### 2. GEDCOM Export

- Exportiere deinen Plate-Stammbaum als GEDCOM
- Speichere z.B. als: `plate.ged`

### 3. Training Data extrahieren

```bash
cd C:\Dev\rust\webtrees_htr_plugin\training
python extract_plate_training_data.py path/to/plate.ged training_data/plate
```

### 4. Ergebnis prüfen

```
training_data/plate/
├── images/              # (leer - Bilder bleiben am Original-Ort)
├── transcriptions/      # Text-Dateien
│   ├── 0069412-00022.txt
│   └── ...
└── training_manifest.json  # Mapping: Bild → Transkription
```

## 📊 Fortschritt tracken

Das Script zeigt dir:

- Anzahl gefundener Transkriptionen
- Anzahl unique Bilder
- Welche Bilder nicht gefunden wurden

## 🎯 Ziel

**Minimum für gutes Training:**

- ~50 Bilder mit mindestens 500 Zeilen Text
- Verschiedene Schreiber/Jahre
- Verschiedene Dokumenttypen (Taufen, Heiraten, etc.)

**Optimal:**

- 100+ Bilder
- 1000+ Zeilen
- Repräsentativ für alle Plate-Kirchenbücher

## 💡 Tipps

1. **Start mit gut lesbaren Seiten**
   - Baut solide Basis auf
   - Modell lernt klare Beispiele

2. **Danach schwierigere Seiten**
   - Modell lernt mit Herausforderungen umzugehen

3. **Regelmäßig exportieren**
   - Nach jeweils 10-20 neuen Transkriptionen
   - Checkpoints erstellen

4. **Konsistenz**
   - Versuche einheitlich zu transkribieren
   - Bei Abkürzungen: wie im Original
   - Satzzeichen: wie im Original

## 🚀 Sobald genug Daten

Nach ~100 Transkriptionen:

- Fine-Tuning des TrOCR-Modells
- Spezialisierung auf Plate-Kirchenbücher
- Erwartete Genauigkeit: 95%+

---

**Viel Erfolg beim Transkribieren!** 📖✨
