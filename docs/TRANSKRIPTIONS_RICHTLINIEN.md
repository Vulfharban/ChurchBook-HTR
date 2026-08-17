# Transkriptions-Richtlinien OFB Plate

**Projekt:** Ortsfamilienbuch Plate (Kirchenbücher 1676-1771)  
**Version:** 1.0  
**Datum:** 11. Januar 2026  
**Bearbeiter:** Wolfrum

---

## 📋 Übersicht

Dieses Dokument definiert die Konventionen für die Transkription der Kirchenbücher von Plate. Die Richtlinien sind optimiert für:

- Konsistente und nachvollziehbare Transkriptionen
- Spätere Verwendung als Ground Truth für HTR-Training
- Import in genealogische Datenbanken (GEDCOM)

---

## 🔤 Transkriptions-Konventionen

### 1. Unsicherheiten

| Notation | Bedeutung | Beispiel | Verwendung |
|----------|-----------|----------|------------|
| `Wort?` | Unsichere Lesung des gesamten Wortes | `Sophir?`, `Krieserege?` | Wenn das Wort erkennbar, aber nicht sicher lesbar ist |
| `Wo[?]t` | Einzelnes Zeichen im Wort unleserlich | `Ha[?]s`, `Sorg[?]nfür` | Wenn 1-2 Zeichen unklar oder beschädigt sind |
| `W[??]t` | Mehrere Zeichen unleserlich | `M[??]ler`, `S[???]idt` | Wenn 2+ aufeinanderfolgende Zeichen fehlen |
| `...` | Ganzes Wort komplett unleserlich | `Hans ... Meyer` | Wenn keine Lesung möglich ist |
| `...?` | Fraglich ob überhaupt Text vorhanden | `1) Hans 2) ...? 3) Maria` | Bei Flecken oder unleserlichen Stellen |

**Hinweis:** Das `?` steht NACH dem Wort, `[?]` FÜR das unleserliche Zeichen.

### 2. Abbreviaturen und historische Schreibweisen

| Notation | Bedeutung | Beispiel Original | Transkription |
|----------|-----------|-------------------|---------------|
| `Abk [Auflösung]` | Historische Abbreviatur mit moderner Auflösung | 9br | `9br [November]` |
| | | Xbr | `Xbr [Dezember]` |
| | | 7br | `7br [September]` |
| | | d. | `d. [den]` (optional) |
| | | dito | `dito [ebenfalls/desgleichen]` (optional) |

**Wichtig:** Die Auflösung steht IMMER in eckigen Klammern `[...]` direkt nach der Abbreviatur.

### 3. Ortsnamen und Varianten

Wenn ein Ort in historischer Schreibweise vorkommt:

```
Peccatel → Peckatel (Peccatel)
Bantzkow → Banzkow (Bantzkow)
Plate → Plate (Plote)
```

**Format:** Moderne Schreibweise (historische Schreibweise)

**Im GEDCOM PLAC-Feld:**

```
Peckatel (Peccatel), Plate (Plote), Schwerin, Herzogtum Mecklenburg-Schwerin
```

### 4. Herkunftsangaben

Bei Zusätzen wie "ex" (aus):

```
Original:    Trien Dähnen ex peccatel
Erfassung:   Trien Dähnen ex peccatel (aus Peccatel)
```

Die deutsche Übersetzung kommt in runde Klammern.

### 5. Personenstände und besondere Vermerke

| Original | Transkription | Anmerkung |
|----------|---------------|-----------|
| `* ein Huren Kind` | `* ein Huren Kind` | Genau so übernehmen |
| `illegitim` | `illegitim` | Historische Terminologie beibehalten |
| `Magdt` | `Magdt` | Historische Berufsbezeichnung |

**Hinweis:** Historische Begriffe werden NICHT modernisiert, um die Authentizität zu bewahren.

---

## 📊 Qualitätsstufen

Bei jedem transkribierten Eintrag wird die Lesbarkeit bewertet:

### Gut lesbar

- ✅ Alle Namen und Daten klar erkennbar
- ✅ Maximal 1 unsicheres Zeichen (`[?]`)
- ✅ Keine unleserlichen Wörter (`...`)
- **HTR-Eignung:** ⭐⭐⭐⭐⭐ Ideal für Training

### Mäßig lesbar

- ⚠️ 1-3 unsichere Wörter (`Wort?`)
- ⚠️ Oder 2-5 unsichere Zeichen (`Wo[?]t`)
- ⚠️ Flecken oder Beschädigungen vorhanden
- **HTR-Eignung:** ⭐⭐⭐⭐ Gut verwendbar

### Schwer lesbar

- ❌ Mehrere unleserliche Wörter (`...`)
- ❌ Große Teile des Textes unklar
- ❌ Starke Beschädigungen
- **HTR-Eignung:** ⭐⭐ Nur für Kontext, nicht für Training

---

## 🎯 Struktur der Transkription

### Zeilenweise Erfassung

**Format:**

```
=== TRANSKRIPTION ===
Zeile 1: [Text der ersten Zeile]
Zeile 2: [Text der zweiten Zeile]
Zeile 3: [Text der dritten Zeile]
...

=== METADATEN ===
Bild: H:\Kirchenbücher\1_DE Mecklenburg\Plate\1676-1771 Taufen\0069412-00022.jpg
rechts, Seite: 69
Eintrag Nr. 1, 1676
Qualität: mäßig lesbar
```

### Metadaten-Felder

| Feld | Format | Beispiel |
|------|--------|----------|
| **Bild** | Vollständiger Pfad | `H:\Kirchenbücher\...\0069412-00022.jpg` |
| **Position** | `links` oder `rechts` | `rechts, Seite: 69` |
| **Eintrag Nr.** | Fortlaufend pro Seite | `Eintrag Nr. 1, 1676` |
| **Qualität** | Gut/Mäßig/Schwer lesbar | `Qualität: mäßig lesbar` |

---

## 🔍 Beispiele

### Beispiel 1: Gut lesbare Transkription

**Original-Scan:** Klare Schrift, keine Beschädigungen

```
=== TRANSKRIPTION ===
Zeile 1: d. 29. January ist zu Peccatel gebohren Marie
Zeile 2: Dähnen, getauft den 2. February; Gevattern
Zeile 3: sind 1) Sophia Seehasen 2) Emma Wöstenbergs
Zeile 4: 3) Hans Dähn

=== METADATEN ===
Bild: H:\Kirchenbücher\1_DE Mecklenburg\Plate\1676-1771 Taufen\0069412-00022.jpg
rechts, Seite: 69
Eintrag Nr. 3, 1677
Qualität: gut lesbar
```

### Beispiel 2: Mäßig lesbare Transkription mit Unsicherheiten

**Original-Scan:** Einige Stellen verblasst

```
=== TRANSKRIPTION ===
Zeile 1: d. 3. Marty ist zu Müss gebohren Else die Helms
Zeile 2: getauft d 7. dito. Gefattern sind 1) Soph[?]r? Pom-
Zeile 3: merennigten 2) Cathrien Sorgenfür 3) Henrich
Zeile 4: Helms

=== METADATEN ===
Bild: H:\Kirchenbücher\1_DE Mecklenburg\Plate\1676-1771 Taufen\0069412-00022.jpg
rechts, Seite: 69
Eintrag Nr. 6, 1677
Qualität: mäßig lesbar
```

**Erklärung:** `Soph[?]r?` bedeutet:

- Ein Zeichen in der Mitte ist unleserlich (`[?]`)
- Das gesamte Wort ist auch unsicher (`?` am Ende)

### Beispiel 3: Abbreviaturen

**Original-Scan:** Historische Monatsbezeichnung

```
=== TRANSKRIPTION ===
Zeile 1: d 21. 9br [November] ist zu Peccatel gebohren Sophia Elisabeth
Zeile 2: Dahlken, getaufft d 28. dito; gefattern sind 1) Ger-
Zeile 3: trud Dähnen 2) Anna Dähnen 3) ... Bargret?

=== METADATEN ===
Bild: H:\Kirchenbücher\1_DE Mecklenburg\Plate\1676-1771 Taufen\0069412-00023.jpg
links, Seite: 70
Eintrag Nr. 10, 1677
Qualität: mäßig lesbar
```

**Erklärung:**

- `9br [November]` - Historische Abbreviatur mit Auflösung
- `...` - Vorname komplett unleserlich
- `Bargret?` - Nachname unsicher gelesen

### Beispiel 4: Uneheliches Kind

**Original-Scan:** Spezialfall mit historischer Terminologie

```
=== TRANSKRIPTION ===
Zeile 1: d 27 July ist zu Bantzkow gebohren Anne * ein
Zeile 2: Huren Kind, der Anna Schrödter einer Magd des
Zeile 3: Pensionarii Johann Friederich Raßow, getaufft d
Zeile 4: 30. dito gevattern sind 1) Cathrin Paßauen 2) Ann
Zeile 5: Maria Bohtfürs 3) Hans Schütte.

=== METADATEN ===
Bild: H:\Kirchenbücher\1_DE Mecklenburg\Plate\1676-1771 Taufen\0069412-00023.jpg
links, Seite: 70
Eintrag Nr. 8, 1677
Qualität: mäßig lesbar
```

**Hinweis:** Der Vermerk "Huren Kind" wird original übernommen.

---

## 🤖 HTR-Training Eignung

### Verwendung für HTR-Training

| Transkriptions-Element | HTR-Eignung | Verwendung |
|------------------------|-------------|------------|
| **Klarer Text** | ✅✅✅ Optimal | 100% Trainingsgewicht |
| **Abbreviaturen `[...]`** | ✅✅ Sehr gut | Als separate Beispiele |
| **Unsichere Wörter `Wort?`** | ⚠️ Reduziert | 50% Trainingsgewicht |
| **Unsichere Zeichen `[?]`** | ⚠️ Reduziert | Zeichen ausschließen |
| **Unleserlich `...`** | ❌ Nicht verwenden | Komplett überspringen |

### Daten-Extraktion für Training

Für HTR-Training müssen die Transkriptionen extrahiert werden:

**Zeilen-Format:**

```json
{
  "image": "0069412-00022_zeile_01.jpg",
  "text": "d. 29. January ist zu Peccatel gebohren Marie",
  "quality": "gut lesbar",
  "uncertain_chars": [],
  "uncertain_words": []
}
```

**Mit Unsicherheiten:**

```json
{
  "image": "0069412-00022_zeile_02.jpg",
  "text": "getauft d 7. dito. Gefattern sind 1) Soph[?]r? Pom-",
  "quality": "mäßig lesbar",
  "uncertain_chars": [30],
  "uncertain_words": ["Soph[?]r?"]
}
```

---

## 📚 Webtrees-Spezifische Hinweise

### Forschungsaufgaben anlegen

Bei unsicheren oder unlesbaren Stellen sollte eine **Forschungsaufgabe** angelegt werden:

**Beispiele für Forschungsaufgaben:**

- "Nachname unsicher - im Original schwer lesbar"
- "Taufpaten komplett entziffern"
- "Vorname der Patin 2 prüfen"
- "Herkunftsort verifizieren"

**Format in GEDCOM:**

```gedcom
1 _TODO Nachname unsicher - im Original schwer lesbar
2 DATE 11 JAN 2026
2 _WT_USER Wolfrum
```

### Taufpaten erfassen

Taufpaten werden im Feld `_GODP` gespeichert:

```gedcom
2 _GODP 1) Margareth Elisabeth Meyer 2) Anna Grossen 3) Hans Wilcke
```

**Format:**

- Nummerierung beibehalten: `1)`, `2)`, `3)`
- Trennung durch Leerzeichen
- Auch unsichere Namen erfassen: `1) Hans? 2) ... 3) Maria`

---

## 🎓 Tipps und Best Practices

### Do's ✅

- ✅ Konsistente Notation verwenden
- ✅ Historische Schreibweisen beibehalten
- ✅ Abbreviaturen IMMER auflösen
- ✅ Unsicherheiten klar markieren
- ✅ Qualität ehrlich bewerten
- ✅ Bei Unsicherheit Forschungsaufgabe anlegen

### Don'ts ❌

- ❌ Keine Modernisierung der Sprache
- ❌ Keine Vervollständigung ohne Quelle
- ❌ Keine stillschweigenden Korrekturen
- ❌ Keine Vermischung von Notationen
- ❌ Keine Schätzungen ohne Kennzeichnung

---

## 📖 Glossar historischer Begriffe

| Begriff | Bedeutung | Kontext |
|---------|-----------|---------|
| **Gefattern / Gevattern** | Taufpaten | Standardbegriff in Taufeinträgen |
| **dito** | Desgleichen, ebenfalls | Für Datumswiederholung |
| **ex** | Aus (Herkunft) | z.B. "ex Peccatel" = aus Peccatel |
| **Jgfr.** | Jungfer | Unverheiratete Frau |
| **Hl.** | Herr | Respektvolle Anrede |
| **juratg** | Geschworener | Amtsbezeichnung |
| **Huren Kind / illegitim** | Uneheliches Kind | Historische Terminologie |
| **Magdt** | Magd | Berufsbezeichnung |
| **Pensionarii** | Pensionär | Ruheständler mit Pension |

---

## 📊 Statistik und Fortschritt

### Empfohlene Mindestmenge für HTR-Training

| Qualitätsstufe | Mindest-Zeilen | Optimal |
|----------------|----------------|---------|
| Gut lesbar | 200 | 500+ |
| Mäßig lesbar | 300 | 800+ |
| Schwer lesbar | 100 | 300+ |
| **Gesamt** | **600+** | **1500+** |

### Aktueller Stand (Beispiel)

- ✅ Erfasste Einträge: 25
- ✅ Transkribierte Zeilen: ~100
- 🎯 Ziel für erstes Training: 500 Zeilen
- 📈 Fortschritt: 20%

---

## 🔄 Versionskontrolle

| Version | Datum | Änderungen | Bearbeiter |
|---------|-------|------------|------------|
| 1.0 | 11.01.2026 | Initiale Version | Wolfrum |

---

## 📞 Kontakt und Fragen

Bei Unklarheiten oder Sonderfällen:

- Konsultiere dieses Dokument
- Lege eine Forschungsaufgabe an
- Dokumentiere Sonderfälle als Kommentar

**Prinzip:** Lieber eine Unsicherheit markieren als eine falsche Lesung eintragen!

---

**Letzte Aktualisierung:** 11. Januar 2026
