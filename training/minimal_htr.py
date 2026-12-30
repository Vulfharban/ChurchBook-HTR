#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Minimal TrOCR test - bypassing all save operations
"""

import sys
import json
from pathlib import Path


def test_model_loading():
    """Test if we can load the model at all"""
    print("Testing TrOCR model loading...\n", file=sys.stderr)
    
    try:
        from transformers import VisionEncoderDecoderModel
        
        model_id = "dh-unibe/trocr-kurrent"
        print(f"Loading model: {model_id}", file=sys.stderr)
        
        model = VisionEncoderDecoderModel.from_pretrained(model_id)
        
        print("✓ Model loaded successfully", file=sys.stderr)
        print(f"  Encoder: {model.config.encoder.model_type}", file=sys.stderr)
        print(f"  Decoder: {model.config.decoder.model_type}", file=sys.stderr)
        
        return True
        
    except Exception as e:
        print(f"✗ Model loading failed: {e}", file=sys.stderr)
        return False


def test_processor_loading():
    """Test processor loading separately"""
    print("\nTesting Processor loading...\n", file=sys.stderr)
    
    try:
        from transformers import TrOCRProcessor
        
        model_id = "dh-unibe/trocr-kurrent" 
        print(f"Loading processor: {model_id}", file=sys.stderr)
        
        processor = TrOCRProcessor.from_pretrained(model_id)
        
        print("✓ Processor loaded successfully", file=sys.stderr)
        
        return True
        
    except Exception as e:
        print(f"✗ Processor loading failed: {e}", file=sys.stderr)
        import traceback
        traceback.print_exc(file=sys.stderr)
        return False


def transcribe_minimal(image_path):
    """Minimal transcription function"""
    try:
        from PIL import Image
        import torch
        from transformers import TrOCRProcessor, VisionEncoderDecoderModel
        
        model_id = "dh-unibe/trocr-kurrent"
        
        print(f"Loading components...", file=sys.stderr)
        processor = TrOCRProcessor.from_pretrained(model_id)
        model = VisionEncoderDecoderModel.from_pretrained(model_id)
        model.eval()
        
        print(f"Loading image: {image_path}", file=sys.stderr)
        image = Image.open(image_path).convert("RGB")
        
        print(f"Processing...", file=sys.stderr)
        pixel_values = processor(images=image, return_tensors="pt").pixel_values
        
        print(f"Generating text...", file=sys.stderr)
        with torch.no_grad():
            generated_ids = model.generate(pixel_values, max_length=512)
            text = processor.batch_decode(generated_ids, skip_special_tokens=True)[0]
        
        return {
            "success": True,
            "text": text,
            "image_path": str(image_path)
        }
        
    except Exception as e:
        import traceback
        return {
            "success": False,
            "error": str(e),
            "traceback": traceback.format_exc()
        }


if __name__ == '__main__':
    if len(sys.argv) > 1:
        # Transcribe mode
        image_path = sys.argv[1]
        result = transcribe_minimal(image_path)
        print(json.dumps(result, ensure_ascii=False, indent=2))
    else:
        # Test mode
        print("="*60, file=sys.stderr)
        print("TrOCR-Kurrent Diagnostic Test", file=sys.stderr)
        print("="*60, file=sys.stderr)
        
        model_ok = test_model_loading()
        processor_ok = test_processor_loading()
        
        print("\n" + "="*60, file=sys.stderr)
        if model_ok and processor_ok:
            print("✓ All tests passed!", file=sys.stderr)
            print("\nUsage: python minimal_htr.py <image_path>", file=sys.stderr)
        else:
            print("✗ Some tests failed", file=sys.stderr)
            sys.exit(1)
