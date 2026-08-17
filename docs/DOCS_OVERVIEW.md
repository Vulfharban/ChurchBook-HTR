# Docs-Ordner Übersicht & Konsolidierung

**Datum:** 18.01.2026  
**Zweck:** Aufräumen und Strukturieren der Dokumentation

---

## 📂 Aktuelle Dateien (22 Docs)

### **🎯 AKTIV & AKTUELL (Behalten)**

| Datei | Zweck | Status |
|-------|-------|--------|
| **DEPLOYMENT_GUIDE.md** | Production Deployment | ✅ **AKTUELL** (heute) |
| **MASTER_PLAN.md** | Gesamt-Roadmap | 🔄 **ZU ÜBERARBEITEN** |
| **SESSION_2026_01_18_PHASE456.md** | Heute's Session Log | ✅ **AKTUELL** |
| **SESSION_2026_01_19_PHASE_7_10.md** | Implementierung Phase 7 & 10 | ✅ **NEU** |

### **📚 REFERENZ (Behalten, ggf. konsolidieren)**

| Datei | Zweck | Aktion |
|-------|-------|--------|
| **BASELINE_QUICKSTART.md** | Baseline-Editing Guide | ✅ Behalten |
| **TRANSKRIPTIONS_RICHTLINIEN.md** | Transcription Rules | ✅ Behalten |
| **GPU_SETUP.md** | CUDA Setup Guide | ✅ Behalten |

### **🗄️ HISTORISCH (Archivieren)**

| Datei | Zweck | Aktion |
|-------|-------|--------|
| SESSION_2026_01_17.md | Gestrige Session | → **archive/** |
| SESSION_2026_01_18.md | Teilweise Session | → **archive/** (ersetzt durch PHASE456) |
| HTR_INTEGRATION_COMPLETE.md | Alte HTR Docs | → **archive/** |
| MODEL_INTEGRATION.md | Veraltet (heute neu) | → **archive/** |
| VERSION_0_5_0_DIRECT_IMPORT.md | Alte Version | → **archive/** |
| WEBTREES_EXPORT.md | Duplikat | → **archive/** |
| WEBTREES_EXPORT_COMPLETE.md | Veraltet | → **archive/** |
| STATUS.md | Veraltet | → **archive/** |
| TASK_1_PROGRESS.md | Veraltet | → **archive/** |
| TEST_PLAN_BASELINE.md | Integriert in Sessions | → **archive/** |

### **🔧 WORKFLOW-DOCS (Konsolidieren zu README?)**

| Datei | Zweck | Aktion |
|-------|-------|--------|
| GEDCOM_WORKFLOW.md | GEDCOM Export | ✅ Behalten (spezifisch) |
| PLATE_WORKFLOW.md | Plate Processing | ✅ Behalten (spezifisch) |
| QUICK_START_HTR.md | Quick Start | → **Merge in README.md?** |
| INSTALL.md | Installation | → **Ersetzt durch DEPLOYMENT_GUIDE** |

### **⚙️ CONFIG (Klein, behalten)**

| Datei | Zweck | Aktion |
|-------|-------|--------|
| CONFIG.md | Konfiguration | ✅ Behalten |
| .htaccess_template | Apache Config | ✅ Behalten |

---

## 🎯 EMPFOHLENE KONSOLIDIERUNG

### **Behalten (10 Dateien):**

```
docs/
├── MASTER_PLAN.md                      # Haupt-Roadmap (neu überarbeitet)
├── DEPLOYMENT_GUIDE.md                 # Production Deployment
├── SESSION_2026_01_18_PHASE456.md      # Aktuelle Session
├── BASELINE_QUICKSTART.md              # Baseline-Editing
├── TRANSKRIPTIONS_RICHTLINIEN.md       # Transcription Rules
├── GPU_SETUP.md                        # CUDA Setup
├── GEDCOM_WORKFLOW.md                  # GEDCOM Workflow
├── PLATE_WORKFLOW.md                   # Plate Workflow
├── CONFIG.md                           # Configuration
└── .htaccess_template                  # Apache Config
```

### **Archivieren (12 Dateien):**

```
docs/archive/
├── SESSION_2026_01_17.md
├── SESSION_2026_01_18.md
├── HTR_INTEGRATION_COMPLETE.md
├── MODEL_INTEGRATION.md
├── VERSION_0_5_0_DIRECT_IMPORT.md
├── WEBTREES_EXPORT.md
├── WEBTREES_EXPORT_COMPLETE.md
├── STATUS.md
├── TASK_1_PROGRESS.md
├── TEST_PLAN_BASELINE.md
├── INSTALL.md (ersetzt durch DEPLOYMENT_GUIDE)
└── QUICK_START_HTR.md (in README integrieren)
```

---

## 📊 ZUSAMMENFASSUNG

**Vorher:** 22 Dateien (teilweise redundant, veraltet)  
**Nachher:** 10 aktive Dateien + 12 archivierte

**Vorteile:**

- ✅ Klare Struktur
- ✅ Keine veralteten Infos
- ✅ Einfacher für neue User
- ✅ Historie bleibt im archive/

---

## ✅ NÄCHSTE SCHRITTE

1. **Dateien archivieren** (automatisch)
2. **MASTER_PLAN.md überarbeiten**
3. **Roadmap für v1.1+ definieren**
