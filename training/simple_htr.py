#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Simple TrOCR inference - minimal dependencies, maximum compatibility
"""

import sys
import json
from pathlib import Path

def transcribe(image_path):
    """Transcribe image with TrOCR-Kurrent"""
    try:
        # Import here to catch errors cleanly
        from PIL import Image
        import torch
        from transformers import (
            AutoTokenizer,
            VisionEncoderDecoderModel,
            TrOCRProcessor
        )
        
        # Load model
        model_id = "dh-unibe/trocr-kurrent"
        
        # Use AutoTokenizer as workaround for save issues
        try:
            processor = TrOCRProcessor.from_pretrained(model_id)
        except:
            # Fallback: manual processor creation
            from transformers import ViTImageProcessor, AutoTokenizer
            image_processor = ViTImageProcessor.from_pretrained("microsoft/trocr-base-handwritten")
            tokenizer = AutoTokenizer.from_pretrained(model_id, use_fast=False)
            
            class SimpleProcessor:
                def __init__(self, img_proc, tok):
                    self.image_processor = img_proc
                    self.tokenizer = tok
                
                def __call__(self, images=None, text=None, **kwargs):
                    if images:
                        return self.image_processor(images, **kwargs)
                    return self.tokenizer(text, **kwargs)
                
                def batch_decode(self, *args, **kwargs):
                    return self.tokenizer.batch_decode(*args, **kwargs)
            
            processor = SimpleProcessor(image_processor, tokenizer)
        
        model = VisionEncoderDecoderModel.from_pretrained(model_id)
        model.eval()
        
        # Load image
        image = Image.open(image_path).convert("RGB")
        
        # Process
        pixel_values = processor(images=image, return_tensors="pt").pixel_values
        
        # Generate
        with torch.no_grad():
            generated_ids = model.generate(pixel_values, max_length=512)
            text = processor.batch_decode(generated_ids, skip_special_tokens=True)[0]
        
        return {
            "success": True,
            "text": text,
            "image_path": str(image_path),
            "image_size": list(image.size)
        }
        
    except Exception as e:
        return {
            "success": False,
            "error": str(e),
            "image_path": str(image_path)
        }


if __name__ == '__main__':
    if len(sys.argv) < 2:
        print("Usage: python simple_htr.py <image_path> [output.json]", file=sys.stderr)
        sys.exit(1)
    
    image_path = sys.argv[1]
    output_file = sys.argv[2] if len(sys.argv) > 2 else None
    
    result = transcribe(image_path)
    
    if output_file:
        with open(output_file, 'w', encoding='utf-8') as f:
            json.dump(result, f, indent=2, ensure_ascii=False)
    else:
        print(json.dumps(result, ensure_ascii=False, indent=2))
    
    sys.exit(0 if result['success'] else 1)
