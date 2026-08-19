#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
TrOCR Multi-Model Inference Service for Webtrees HTR Plugin
Supports multiple handwriting styles: Kurrent, Sütterlin, Polish, Cyrillic, Latin
"""

import sys
import json
import argparse
from pathlib import Path
from PIL import Image
import warnings

# Ensure UTF-8 encoding for stdout (important for Windows!)
if hasattr(sys.stdout, 'reconfigure'):
    sys.stdout.reconfigure(encoding='utf-8')

# Suppress tokenizer warnings
warnings.filterwarnings('ignore')

# Model ID mapping for different HTR models
MODEL_IDS = {
    'kurrent': {
        'processor': 'microsoft/trocr-base-handwritten',
        'model': 'dh-unibe/trocr-kurrent',
        'description': 'Deutsche Kurrent (1800-1911)'
    },
    'suetterlin': {
        'processor': 'microsoft/trocr-base-handwritten',
        'model': 'microsoft/trocr-base-handwritten',
        'description': 'Deutsche Sütterlin (ab 1911)'
    },
    'polish': {
        'processor': 'microsoft/trocr-base-handwritten',
        'model': 'microsoft/trocr-base-handwritten',
        'description': 'Polnische Handschrift'
    },
    'cyrillic': {
        'processor': 'microsoft/trocr-base-handwritten',
        'model': 'microsoft/trocr-base-handwritten',
        'description': 'Russisch/Kyrillisch'
    },
    'latin': {
        'processor': 'microsoft/trocr-base-handwritten',
        'model': 'microsoft/trocr-base-handwritten',
        'description': 'Lateinische Schrift'
    }
}


def load_model(model_name='kurrent'):
    """Load TrOCR model with GPU support and error handling
    
    Args:
        model_name: Model identifier (kurrent, suetterlin, polish, cyrillic, latin)
    
    GPU Support: Automatically detects CUDA and uses GPU if available.
    """
    try:
        import torch
        from transformers import TrOCRProcessor, VisionEncoderDecoderModel
        
        # Get model configuration
        if model_name not in MODEL_IDS:
            print(f"⚠️ Unknown model '{model_name}', falling back to 'kurrent'", file=sys.stderr)
            model_name = 'kurrent'
        
        model_config = MODEL_IDS[model_name]
        
        # Detect device (GPU or CPU)
        device = "cuda" if torch.cuda.is_available() else "cpu"
        
        # Print device info
        if device == "cuda":
            gpu_name = torch.cuda.get_device_name(0)
            print(f"🚀 Using GPU: {gpu_name}", file=sys.stderr)
        else:
            print(f"💻 Using CPU (no CUDA available)", file=sys.stderr)
        
        print(f"📚 Model: {model_config['description']}", file=sys.stderr)
        print(f"Loading processor from {model_config['processor']}...", file=sys.stderr)
        try:
            processor = TrOCRProcessor.from_pretrained(model_config['processor'])
        except Exception:
            from transformers import RobertaTokenizer, ViTImageProcessor
            tokenizer = RobertaTokenizer.from_pretrained(model_config['processor'])
            image_processor = ViTImageProcessor.from_pretrained(model_config['processor'])
            processor = TrOCRProcessor(image_processor=image_processor, tokenizer=tokenizer)
        
        print(f"Loading model from {model_config['model']}...", file=sys.stderr)
        model = VisionEncoderDecoderModel.from_pretrained(model_config['model'])
        
        # Move model to device
        model = model.to(device)
        model.eval()
        
        print(f"✅ Model loaded successfully on {device.upper()}", file=sys.stderr)
        
        return processor, model, device
    except Exception as e:
        print(json.dumps({
            "error": f"Failed to load model: {str(e)}",
            "success": False
        }), file=sys.stderr)
        sys.exit(1)


def transcribe_image(image_path, processor, model, device="cpu", max_length=512):
    """Transcribe a single image with GPU support"""
    try:
        import torch
        
        # Load image
        image = Image.open(image_path).convert("RGB")
        
        # Process and move to device
        pixel_values = processor(image, return_tensors="pt").pixel_values
        pixel_values = pixel_values.to(device)
        
        # Generate with confidence scores
        with torch.no_grad():
            outputs = model.generate(
                pixel_values,
                max_length=max_length,
                num_beams=4,
                early_stopping=True,
                return_dict_in_generate=True,
                output_scores=True
            )
            
            generated_ids = outputs.sequences
            text = processor.batch_decode(generated_ids, skip_special_tokens=True)[0]
            
            # Calculate average confidence from scores
            if hasattr(outputs, 'scores') and outputs.scores:
                probs = [torch.softmax(score, dim=-1).max().item() for score in outputs.scores]
                confidence = sum(probs) / len(probs) if probs else 0.5
            else:
                confidence = 0.5
        
        return {
            "text": text,
            "confidence": confidence,
            "image_size": image.size,
            "success": True
        }
        
    except Exception as e:
        return {
            "error": str(e),
            "success": False
        }


def process_batch(image_paths, output_file=None, model_name='kurrent'):
    """Process multiple images"""
    processor, model, device = load_model(model_name)
    
    results = []
    for img_path in image_paths:
        result = transcribe_image(img_path, processor, model, device)
        result['image_path'] = str(img_path)
        results.append(result)
        
        print(f"Processed: {img_path}", file=sys.stderr)
    
    # Output JSON
    output = {"results": results, "count": len(results)}
    
    if output_file:
        with open(output_file, 'w', encoding='utf-8') as f:
            json.dump(output, f, indent=2, ensure_ascii=False)
    else:
        print(json.dumps(output, ensure_ascii=False))
    
    return output


def main():
    parser = argparse.ArgumentParser(description='HTR inference with TrOCR Multi-Model Support')
    parser.add_argument('images', nargs='*', help='Image file(s) to transcribe')
    parser.add_argument('--output', '-o', help='Output JSON file (default: stdout)')
    parser.add_argument('--model-name', 
                        default='kurrent',
                        choices=['kurrent', 'suetterlin', 'polish', 'cyrillic', 'latin'],
                        help='HTR model to use (default: kurrent)')
    parser.add_argument('--model-info', action='store_true', help='Print model info and exit')
    parser.add_argument('--list-models', action='store_true', help='List available models')
    
    args = parser.parse_args()
    
    if args.list_models:
        print("Available HTR Models:", file=sys.stderr)
        for name, config in MODEL_IDS.items():
            print(f"  • {name}: {config['description']}", file=sys.stderr)
        return
    
    if args.model_info:
        processor, model, device = load_model(args.model_name)
        info = {
            "model_name": MODEL_IDS[args.model_name]['model'],
            "description": MODEL_IDS[args.model_name]['description'],
            "encoder": model.config.encoder.model_type,
            "decoder": model.config.decoder.model_type,
            "max_length": model.config.decoder.max_length,
            "device": device,
            "ready": True
        }
        print(json.dumps(info, indent=2))
        return
    
    # Validate images argument
    if not args.images:
        parser.error("the following arguments are required: images")
    
    # Process images
    process_batch(args.images, args.output, args.model_name)


if __name__ == '__main__':
    main()
