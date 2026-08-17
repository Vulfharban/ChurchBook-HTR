# GPU-Setup für HTR Plugin

**Version:** 0.5.0+  
**Datum:** 15. Januar 2026

---

## 🚀 GPU-Beschleunigung

Das HTR-Plugin unterstützt jetzt **GPU-Beschleunigung** für deutlich schnellere Inferenz!

### Automatische Erkennung

Das Plugin erkennt **automatisch**, ob eine CUDA-fähige GPU verfügbar ist:

| Szenario | Device | Performance |
|----------|--------|-------------|
| NVIDIA GPU + CUDA installiert | `cuda` | **10-50x schneller** ⚡ |
| Keine GPU / kein CUDA | `cpu` | Funktioniert normal ✅ |

---

## 📋 Voraussetzungen für GPU-Nutzung

### 1. Hardware

- NVIDIA GPU (z.B. RTX 3060, GTX 1660, etc.)
- Mindestens 4 GB VRAM empfohlen

### 2. Software

#### CUDA Toolkit installieren

1. Download: <https://developer.nvidia.com/cuda-downloads>
2. Empfohlene Version: **CUDA 11.8 oder 12.x**
3. Installation via Installer

#### PyTorch mit CUDA

```bash
# Aktiviere Virtual Environment
.venv\Scripts\activate

# Installiere PyTorch mit CUDA Support
pip3 install torch torchvision --index-url https://download.pytorch.org/whl/cu118
```

**Hinweis:** `cu118` = CUDA 11.8. Für andere Versionen siehe: <https://pytorch.org/get-started/locally/>

---

## ✅ Testen ob GPU erkannt wird

### Test-Skript

```bash
# Virtual Environment aktivieren
.venv\Scripts\activate

# Model-Info mit GPU-Status abrufen
python training/htr_inference.py --model-info test.jpg
```

**Erwartete Ausgabe (mit GPU):**

```
🚀 Using GPU: NVIDIA GeForce RTX 3060
Loading processor from microsoft/trocr-base-handwritten...
Loading model from dh-unibe/trocr-kurrent...
✅ Model loaded successfully on CUDA

{
  "model_name": "dh-unibe/trocr-kurrent",
  "device": "cuda",
  "ready": true
}
```

**Erwartete Ausgabe (ohne GPU):**

```
💻 Using CPU (no CUDA available)
Loading processor from microsoft/trocr-base-handwritten...
Loading model from dh-unibe/trocr-kurrent...
✅ Model loaded successfully on CPU

{
  "model_name": "dh-unibe/trocr-kurrent",
  "device": "cpu",
  "ready": true
}
```

---

## ⚡ Performance-Verbesserung

### Benchmarks (typisch)

| Hardware | Inferenz pro Zeile | Batch (10 Zeilen) |
|----------|-------------------|-------------------|
| **CPU** (Intel i7) | ~2-3 Sekunden | ~25-30 Sekunden |
| **GPU** (RTX 3060) | ~0.1-0.3 Sekunden | ~2-3 Sekunden |

**Beschleunigung:** 10-20x schneller mit GPU! 🔥

---

## 🔧 Troubleshooting

### GPU wird nicht erkannt

**Problem:** `Using CPU (no CUDA available)` obwohl GPU vorhanden

**Lösungen:**

1. **CUDA Toolkit prüfen:**

   ```bash
   nvcc --version
   ```

   Sollte CUDA-Version anzeigen (z.B. `11.8`)

2. **PyTorch CUDA Support prüfen:**

   ```python
   python -c "import torch; print(torch.cuda.is_available())"
   ```

   Sollte `True` zurückgeben

3. **PyTorch neu installieren:**

   ```bash
   pip uninstall torch torchvision
   pip install torch torchvision --index-url https://download.pytorch.org/whl/cu118
   ```

4. **GPU-Treiber aktualisieren:**
   - Download: <https://www.nvidia.com/Download/index.aspx>
   - Neueste Game Ready oder Studio Driver

---

## 📊 VRAM-Anforderungen

| Batch Size | VRAM-Nutzung (ca.) |
|------------|--------------------|
| 1 Zeile | ~2 GB |
| 10 Zeilen | ~3 GB |
| 50 Zeilen | ~5-6 GB |

**Empfehlung:** Mindestens 4 GB VRAM für komfortable Nutzung.

---

## 🎓 Expertentipps

### Batch-Processing optimieren

Für viele Bilder: Gruppiere in Batches und verarbeite sequenziell

```python
# Beispiel: 100 Bilder in 10er-Batches
for i in range(0, 100, 10):
    batch = images[i:i+10]
    process_batch(batch)
```

### Mixed Precision (FP16) für noch mehr Speed

```python
# In htr_inference.py (optional)
model = model.half()  # Use FP16 instead of FP32
```

**Achtung:** Kann Precision minimal reduzieren, aber 2x schneller!

---

## ✅ Zusammenfassung

- ✅ GPU-Support ist **automatisch** aktiviert wenn CUDA verfügbar
- ✅ **Kein manuelles Umschalten** nötig
- ✅ **Fallback auf CPU** wenn keine GPU
- ✅ **10-50x schneller** mit GPU
- ✅ Funktioniert mit allen NVIDIA GPUs (CUDA-fähig)

---

**Viel Erfolg mit der GPU-Beschleunigung! 🚀**
