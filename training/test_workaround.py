#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Test if TrOCR-Kurrent model can be loaded with microsoft processor
"""

import torch
from transformers import TrOCRProcessor, VisionEncoderDecoderModel
from PIL import Image, ImageDraw
import sys

def test_workaround():
    """Test loading TrOCR-Kurrent with microsoft/trocr processor"""
    
    print("="*60)
    print("TrOCR-Kurrent Model Test (Workaround)")
    print("="*60)
    
    model_name = "dh-unibe/trocr-kurrent"
    base_processor_name = "microsoft/trocr-base-handwritten"
    
    print(f"\nStep 1: Loading base processor from {base_processor_name}")
    processor = TrOCRProcessor.from_pretrained(base_processor_name)
    
    print(f"\nStep 2: Loading Kurrent model from {model_name}")
    model = VisionEncoderDecoderModel.from_pretrained(model_name)
    model.eval()
    
    print("\n✓ Model loaded successfully!")
    print(f"  - Encoder: {model.config.encoder.model_type}")
    print(f"  - Decoder: {model.config.decoder.model_type}")
    
    # Create test image
    print("\nStep 3: Testing inference...")
    img = Image.new('RGB', (384, 64), color='white')
    draw = ImageDraw.Draw(img)
    draw.text((10, 20), "Test", fill='black')
    
    # Test inference
    pixel_values = processor(img, return_tensors="pt").pixel_values
    
    with torch.no_grad():
        generated_ids = model.generate(pixel_values, max_length=64)
        text = processor.batch_decode(generated_ids, skip_special_tokens=True)[0]
    
    print(f"\nResult: '{text}'")
    print("\n" + "="*60)
    print("✓ TEST SUCCESSFUL!")
    print("="*60)
    print("\nWorkaround works! Use microsoft processor with Kurrent model.")
    
    return True

if __name__ == '__main__':
    try:
        test_workaround()
    except Exception as e:
        print(f"\nError: {e}")
        import traceback
        traceback.print_exc()
        sys.exit(1)
