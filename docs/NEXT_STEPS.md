# Webtrees HTR Plugin - Nächste Schritte & Roadmap

**Version:** 1.0.0 → 1.1+  
**Datum:** 18. Januar 2026  
**Status:** Planning Future Development

---

## 🎯 KURZFRISTIG (Nächste 1-2 Wochen)

### **1. End-to-End Testing** ⏰ **HÖCHSTE PRIORITÄT**

**Ziel:** Sicherstellen, dass der komplette Workflow funktioniert

**Schritte:**

1. **Echten Kirchenbuch-Scan testen:**
   - Krojanke Register oder ähnlich
   - Scan hochladen (Admin Panel)
   - Rust Engine verarbeiten lassen
   - Editor öffnen & Text korrigieren
   - Import Review durchführen
   - In Webtrees importieren

2. **Duplikat-Erkennung validieren:**
   - Person 2x importieren versuchen
   - Fuzzy Matching testen
   - "Verknüpfen" Aktion verifizieren

3. **Multi-Model testen:**
   - Model auf "Sütterlin" umstellen
   - Upload erneut durchführen
   - Genauigkeit vergleichen

**Geschätzte Zeit:** 2-3 Stunden  
**Deliverable:** Test-Report Dokument

---

### **2. GPU Support verifizieren** ⚡

**Ziel:** CUDA-Beschleunigung testen und dokumentieren

**Schritte:**

1. CUDA Toolkit installieren (falls GPU vorhanden)
2. PyTorch mit CUDA neu installieren
3. Performance-Vergleich: CPU vs GPU
4. GPU_SETUP.md aktualisieren

**Geschätzte Zeit:** 1-2 Stunden  
**Deliverable:** GPU Performance Report

---

### **3. Bug-Fixing & Polish** 🐛

**Bekannte Potenzielle Issues:**

- [ ] PHP Upload-Limit Warnung beim Upload großer Dateien
- [ ] ProcessUpload Error-Handling verbessern
- [ ] Editor: Baseline-Saving persistieren
- [ ] Import Review: "Überspringen" Zähler aktualisieren

**Geschätzte Zeit:** 2-4 Stunden  
**Deliverable:** Bug-frei

---

## 🚀 MITTELFRISTIG (v1.1 - Nächste 1-2 Monate)

### **Phase 7: Advanced Layout Analysis** 🔮

**Features:**

- **Gekrümmte Baselines:** Spline-Fitting statt gerade Linien
- **Column Detection:** Mehrspaltige Seiten automatisch erkennen
- **Adaptive Segmentierung:** Dynamische Line-Height Detection

**Technologie:**

```rust
// Bezier/Spline Curve Fitting
fn fit_curved_baseline(points: Vec<Point>) -> BezierCurve {
    // Least-Squares Approximation
}
```

**Geschätzte Zeit:** 1 Woche  
**Impact:** Höhere Genauigkeit bei historischen Dokumenten

---

### **Phase 8: ONNX Integration** ⚡

**Ziel:** Rust-Native Inference (ohne Python)

**Vorteile:**

- 🚀 **Schneller:** Kein Subprocess-Overhead
- 🔒 **Sicherer:** Keine separate Python-Installation nötig
- 📦 **Einfacher:** Single Binary Deployment

**Schritte:**

1. TrOCR Modell nach ONNX exportieren
2. `ort` crate in Rust integrieren
3. `inference.rs` umschreiben
4. Benchmark: ONNX vs Python

**Geschätzte Zeit:** 2 Wochen  
**Priority:** Medium (Performance-Optimierung)

---

### **Phase 9: Batch-Import UI** 📚

**Features:**

- **Multi-Page Upload:** 10+ Seiten gleichzeitig
- **Progress-Bar:** Real-time Processing Status
- **Background Jobs:** Queue-System für große Batches
- **Pagination:** Seite-für-Seite Review

**UI Sketch:**

```text
┌─────────────────────────────────────┐
│  Batch Upload: 15 Seiten           │
│  Progress: ████████░░░░ 60% (9/15) │
│  ├─ Seite 1: ✅ Fertig             │
│  ├─ Seite 2: ✅ Fertig             │
│  ├─ Seite 9: ⏳ Verarbeitung...    │
│  └─ Seite 15: ⏸️ Warteschlange     │
└─────────────────────────────────────┘
```

**Geschätzte Zeit:** 1 Woche  
**Priority:** High (User Experience)

---

## 🔮 LANGFRISTIG (v2.0 - Nächste 3-6 Monate)

### **Phase 10: Named Entity Recognition (NER)** 🧠

**Ziel:** Automatische Extraktion von strukturierten Daten

**Features:**

- **Personen-Namen:** Vor-/Nachname automatisch trennen
- **Orte:** Geburts-/Sterbeort erkennen
- **Daten:** Date-Parsing verbessern
- **Beziehungen:** Vater/Mutter/Ehepartner extrahieren

**Technologie:**

- **SpaCy** oder **Custom BERT-Model**
- Training auf Kirchenbuch-Korpus

**Example:**

```json
{
  "name": {"given": "Johann", "surname": "Schmidt"},
  "birth": {"date": "1845-03-15", "place": "Krojanke"},
  "relations": {
    "father": {"name": "Peter Schmidt"}
  }
}
```

**Geschätzte Zeit:** 4-6 Wochen  
**Impact:** 🚀 **GAME-CHANGER** - Fast keine manuelle Arbeit mehr!

---

### **Phase 11: Fine-Tuning Framework** 🎓

**Ziel:** User können eigene Modelle trainieren

**Features:**

- **Ground Truth Editor:** Korrekte Transkriptionen markieren
- **Export Training Data:** HuggingFace-kompatibles Format
- **One-Click Fine-Tuning:** Automated Training Pipeline
- **Model Versioning:** A/B Testing verschiedener Modelle

**Workflow:**

```text
1. Upload Scans mit Ground Truth
2. Editor: Korrekturen machen
3. "Als Training-Daten exportieren"
4. Training starten (Cloud or Local)
5. Neues Modell testen
6. Deploy in Production
```

**Geschätzte Zeit:** 8 Wochen  
**Priority:** Medium (Advanced Users)

---

### **Phase 12: Cloud/SaaS Option** ☁️

**Ziel:** Hosted Version für nicht-technische User

**Features:**

- **Managed Hosting:** Keine Installation nötig
- **GPU-Cluster:** Sehr schnelle Verarbeitung
- **Abo-Modell:** $5-10/Monat
- **Premium Features:** Unlimited Scans, Priority Support

**Technologie:**

- **Frontend:** Next.js + Vercel
- **Backend:** AWS Lambda + S3
- **GPU:** AWS SageMaker oder Modal

**Geschätzte Zeit:** 3 Monate  
**ROI:** Monetarisierung möglich

---

## 🛠️ TECHNISCHE VERBESSERUNGEN

### **Code Quality**

- [ ] **Unit Tests:** Rust Engine (cargo test)
- [ ] **Integration Tests:** PHP Backend
- [ ] **E2E Tests:** Cypress oder Playwright
- [ ] **Code Coverage:** >80%
- [ ] **CI/CD:** GitHub Actions

### **Performance**

- [ ] **Caching:** Processed JSON cachen
- [ ] **Database:** SQLite statt JSON-Files
- [ ] **Lazy Loading:** Editor große Bilder lazy loaden
- [ ] **WebWorker:** Heavy JS in Background Thread

### **Security**

- [ ] **Input Validation:** File-Upload sanitizing
- [ ] **CSRF Protection:** Token-based
- [ ] **Rate Limiting:** Upload-Limit pro User
- [ ] **Audit Logs:** Who imported what, when

---

## 📊 PRIORITÄTS-MATRIX

| Feature | Impact | Effort | Priority |
| :--- | :--- | :--- | :--- |
| End-to-End Testing | 🔴 Critical | 2h | **P0** |
| Bug Fixing | 🔴 High | 4h | **P0** |
| GPU Support | 🟡 Medium | 2h | **P1** |
| Batch Import UI | 🔴 High | 1w | **P1** |
| ONNX Integration | 🟡 Medium | 2w | **P2** |
| Advanced Layout | 🟢 Low | 1w | **P3** |
| NER | 🔴 Very High | 6w | **P2** (v2.0) |
| Fine-Tuning | 🟡 Medium | 8w | **P3** (v2.0) |
| SaaS | 🟢 Low | 3m | **P4** (v3.0) |

**Legende:**

- **P0:** Diese Woche
- **P1:** Nächster Monat (v1.1)
- **P2:** Nächsten 3 Monate (v1.5-2.0)
- **P3:** Nächsten 6 Monate (v2.0)
- **P4:** Langfristig (v3.0+)

---

## 🎯 NÄCHSTE KONKRETE SCHRITTE (Diese Woche)

### **Tag 1 (Montag):**

1. ☐ End-to-End Test mit echtem Scan
2. ☐ Bug-Liste erstellen
3. ☐ GPU Setup (falls Hardware vorhanden)

### **Tag 2 (Dienstag):**

1. ☐ Top 3 Bugs fixen
2. ☐ ProcessUpload Error-Handling verbessern
3. ☐ Test-Report schreiben

### **Tag 3 (Mittwoch):**

1. ☐ GPU Performance messen
2. ☐ Dokumentation finalisieren
3. ☐ GitHub Repository aufräumen

### **Tag 4-5 (Do/Fr):**

1. ☐ Community Feedback einholen
2. ☐ v1.1 Roadmap detaillieren
3. ☐ Optional: Batch UI prototyping starten

---

## 💡 IDEEN-BACKLOG

**Features, die interessant wären:**

- 🔍 **OCR für gedruckte Texte:** Zusätzlich zu handgeschriebenen
- 📊 **Analytics Dashboard:** Wie viele Scans verarbeitet, Accuracy-Trends
- 🌐 **Crowd-Sourcing:** Community kann Korrekturen beitragen
- 📱 **Mobile App:** Scans direkt vom Handy hochladen
- 🎨 **Themes:** Dark Mode für Editor
- 🔊 **Accessibility:** Screen-Reader Support
- 🌍 **i18n:** Multi-Language UI (Englisch, Deutsch, Polnisch)

---

## 📝 LESSONS LEARNED ANWENDEN

### **Aus v1.0 Entwicklung:**

1. **Früh testen:** E2E Tests von Anfang an
2. **Iterativ:** Kleine PRs statt große Rewrites
3. **Dokumentieren:** Während der Entwicklung, nicht danach
4. **User Feedback:** Früh Prototypen zeigen
5. **Performance:** Profiling vor Optimierung

---

## 🤝 COMMUNITY INVOLVEMENT

### **Wie User helfen können:**

- 🐛 **Bug Reports:** Issues auf GitHub
- 💡 **Feature Requests:** Discussions
- 📝 **Dokumentation:** README verbessern
- 🎨 **UI/UX:** Design-Feedback
- 🧪 **Testing:** Beta-Tester werden
- 💻 **Code:** Pull Requests willkommen!

---

## 📞 KONTAKT & FEEDBACK

**GitHub:** <https://github.com/your-repo/webtrees_htr_plugin>  
**Email:** <support@example.com>  
**Discord:** (Optional: Community-Server)

---

## ✅ ZUSAMMENFASSUNG

**Sofort (diese Woche):**

- End-to-End Testing
- Bug Fixing
- GPU Verification

**v1.1 (nächster Monat):**

- Batch Import UI
- Advanced Layout Analysis
- ONNX Integration (optional)

**v2.0 (Q2 2026):**

- Named Entity Recognition
- Fine-Tuning Framework
- Advanced Features

**v3.0+ (Q3-Q4 2026):**

- SaaS Option
- Mobile App
- Crowd-Sourcing

---

**Status:** 📋 **ROADMAP DEFINIERT**  
**Nächster Milestone:** v1.1 (März 2026)  
**Vision:** Die beste HTR-Lösung für Genealogie werden! 🏆

**Let's build this together!** 🚀
