# HTR Model Integration Plan

## Chosen Model: TrOCR-Kurrent from Hugging Face
**Source:** https://huggingface.co/dh-unibe/trocr-kurrent

### Model Details:
- **Base Model:** microsoft/trocr-base-handwritten
- **Fine-tuned for:** 19th-century German Kurrent
- **Framework:** PyTorch (Transformers)
- **Developer:** Digital Humanities @ University of Bern

### Integration Steps:

#### Phase 1: Model Export to ONNX ✅ (This document)
1. Create Python script to download model from Hugging Face
2. Export to ONNX format
3. Test ONNX model with sample images

#### Phase 2: Rust Integration ⏳
1. Add `ort` (ONNX Runtime) dependency to Cargo.toml
2. Update `rust_engine/src/main.rs` to load ONNX model
3. Create inference pipeline:
   - Load segmented line images
   - Preprocess for TrOCR (resize, normalize)
   - Run inference
   - Decode output text
4. Add confidence scores to output

#### Phase 3: Testing & Optimization ⏳
1. Test with your Krojanke dataset
2. Compare accuracy with your manual transcriptions
3. Fine-tune preprocessing if needed

## File Structure:
```
webtrees_htr_plugin/
├── models/                    # ONNX models
│   ├── trocr_kurrent.onnx
│   └── tokenizer.json
├── training/
│   ├── export_model_to_onnx.py  # Export script
│   └── test_model.py            # Testing script
└── rust_engine/
    └── src/
        ├── main.rs              # Updated with ONNX
        └── inference.rs         # New: inference logic
```

## Next Actions:
1. Run `export_model_to_onnx.py` to create ONNX model
2. Test inference with Python first
3. Integrate into Rust engine
