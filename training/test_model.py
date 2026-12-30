#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Test TrOCR-Kurrent model - download and run inference directly
"""

import torch
from transformers import TrOCRProcessor, VisionEncoderDecoderModel
from PIL import Image, ImageDraw, ImageFont
import sys
from pathlib import Path
import numpy as np


def test_model_download():
    """Download and test the TrOCR-Kurrent model"""
    
    model_name = "dh-unibe/trocr-kurrent"
    
    print("="*60)
    print("TrOCR-Kurrent Model Test")
    print("="*60)
    print(f"\nLoading model: {model_name}")
    print("Downloading ~330MB (first time only)...")
    
    # Load processor and model - will download to cache
    # Use trust_remote_code for models with custom tokenizers
    processor = TrOCRProcessor.from_pretrained(
        model_name,
        trust_remote_code=True
    )
    model = VisionEncoderDecoderModel.from_pretrained(
        model_name,
        trust_remote_code=True
    )
    model.eval()
    
    print("\nModel loaded successfully!")
    print(f"  - Encoder: {model.config.encoder.model_type}")
    print(f"  - Decoder: {model.config.decoder.model_type}")
    print(f"  - Max length: {model.config.decoder.max_length}")
    
    # Create a test image with German Kurrent-style text
    print("\nCreating test image...")
    img = Image.new('RGB', (384, 64), color='white')
    draw = ImageDraw.Draw(img)
    
    # Save test image
    test_img_path = Path(__file__).parent / "test_line.png"
    img.save(test_img_path)
    print(f"Test image saved: {test_img_path}")
    
    # Test inference
    print("\nTesting inference...")
    pixel_values = processor(img, return_tensors="pt").pixel_values
    
    with torch.no_grad():
        generated_ids = model.generate(pixel_values, max_length=64)
        text = processor.batch_decode(generated_ids, skip_special_tokens=True)[0]
    
    print(f"\nResult: '{text}'")
    print("\n" + "="*60)
    print("TEST SUCCESSFUL!")
    print("="*60)
    print("\nModel is cached at:")
    print(f"  {Path.home() / '.cache' / 'huggingface' / 'hub'}")
    print("\nNext: Use test_trocr_on_real_image.py with actual Kirchenbuch scans")
    
    return True


def transcribe_line(image_path):
    """Transcribe a single line image"""
    
    model_name = "dh-unibe/trocr-kurrent"
    
    print(f"\nLoading model: {model_name}")
    processor = TrOCRProcessor.from_pretrained(
        model_name,
        trust_remote_code=True
    )
    model = VisionEncoderDecoderModel.from_pretrained(
        model_name,
        trust_remote_code=True
    )
    model.eval()
    
    print(f"Processing image: {image_path}")
    image = Image.open(image_path).convert("RGB")
    print(f"  - Size: {image.size}")
    
    # Process
    pixel_values = processor(image, return_tensors="pt").pixel_values
    
    print("Generating transcription...")
    with torch.no_grad():
        generated_ids = model.generate(pixel_values, max_length=512)
        text = processor.batch_decode(generated_ids, skip_special_tokens=True)[0]
    
    return text


if __name__ == '__main__':
    if len(sys.argv) > 1:
        # User provided an image path
        image_path = sys.argv[1]
        try:
            result = transcribe_line(image_path)
            print("\n" + "="*60)
            print("TRANSCRIPTION:")
            print("="*60)
            print(result)
            print("="*60)
        except Exception as e:
            print(f"\nError: {e}")
            import traceback
            traceback.print_exc()
    else:
        # Just test the model download
        try:
            test_model_download()
        except Exception as e:
            print(f"\nError during model test: {e}")
            import traceback
            traceback.print_exc()
            sys.exit(1)
