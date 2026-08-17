#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Download TrOCR-Kurrent model and prepare for inference
"""

import torch
from transformers import TrOCRProcessor, VisionEncoderDecoderModel
from pathlib import Path
import json
import sys


def download_and_save_model():
    """Download TrOCR-Kurrent model from Hugging Face"""
    
    model_name = "dh-unibe/trocr-kurrent"
    output_dir = Path(__file__).parent.parent / "models"
    output_dir.mkdir(exist_ok=True)
    
    print("="*60)
    print("TrOCR-Kurrent Model Download")
    print("="*60)
    print(f"\nDownloading model: {model_name}")
    print("This may take a few minutes on first run...")
    
    # Load processor and model
    processor = TrOCRProcessor.from_pretrained(model_name)
    model = VisionEncoderDecoderModel.from_pretrained(model_name)
    model.eval()
    
    print("\nModel loaded successfully!")
    print(f"  - Encoder: {model.config.encoder.model_type}")
    print(f"  - Decoder: {model.config.decoder.model_type}")
    print(f"  - Vocab size: {model.config.decoder.vocab_size}")
    
    # Save model locally for faster loading
    model_dir = output_dir / "trocr_kurrent"
    print(f"\nSaving model to: {model_dir}")
    
    processor.save_pretrained(str(model_dir))
    model.save_pretrained(str(model_dir))
    
    print("Model saved successfully!")
    
    # Save model config for documentation
    config_path = output_dir / "model_info.json"
    config_data = {
        'model_name': model_name,
        'model_type': 'TrOCR (Vision Encoder-Decoder)',
        'input_size': [384, 384],
        'encoder': model.config.encoder.model_type,
        'decoder': model.config.decoder.model_type,
        'local_path': str(model_dir),
        'usage': 'Use with transformers library'
    }
    
    with open(config_path, 'w', encoding='utf-8') as f:
        json.dump(config_data, f, indent=2)
    
    print(f"Saved config to: {config_path}")
    
    return model_dir


def create_inference_script():
    """Create a Python inference script for testing"""
    script_path = Path(__file__).parent / "test_trocr_inference.py"
    
    script_content = '''#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Test TrOCR-Kurrent model inference on Kirchenbuch images
"""

import torch
from transformers import TrOCRProcessor, VisionEncoderDecoderModel
from PIL import Image
import sys
from pathlib import Path


def transcribe_image(image_path, model_path=None):
    """Transcribe a single image using TrOCR-Kurrent"""
    
    if model_path is None:
        # Use local model if available, otherwise download
        local_model = Path(__file__).parent.parent / "models" / "trocr_kurrent"
        if local_model.exists():
            model_path = str(local_model)
            print(f"Using local model: {model_path}")
        else:
            model_path = "dh-unibe/trocr-kurrent"
            print(f"Downloading model: {model_path}")
    
    # Load model and processor
    processor = TrOCRProcessor.from_pretrained(model_path)
    model = VisionEncoderDecoderModel.from_pretrained(model_path)
    
    # Load and prepare image
    print(f"Processing image: {image_path}")
    image = Image.open(image_path).convert("RGB")
    
    # Show image dimensions
    print(f"Image size: {image.size}")
    
    # Process image
    pixel_values = processor(image, return_tensors="pt").pixel_values
    
    # Generate transcription
    print("Generating transcription...")
    generated_ids = model.generate(pixel_values, max_length=512)
    text = processor.batch_decode(generated_ids, skip_special_tokens=True)[0]
    
    return text


def main():
    if len(sys.argv) < 2:
        print("Usage: python test_trocr_inference.py <image_path>")
        print("\\nExample:")
        print("  python test_trocr_inference.py ../path/to/kirchenbuch_line.jpg")
        sys.exit(1)
    
    image_path = sys.argv[1]
    
    try:
        result = transcribe_image(image_path)
        
        print("\\n" + "="*60)
        print("TRANSCRIPTION RESULT:")
        print("="*60)
        print(result)
        print("="*60)
        
    except Exception as e:
        print(f"\\nError: {e}")
        import traceback
        traceback.print_exc()


if __name__ == '__main__':
    main()
'''
    
    with open(script_path, 'w', encoding='utf-8') as f:
        f.write(script_content)
    
    print(f"\nCreated test script: {script_path}")
    return script_path


if __name__ == '__main__':
    try:
        model_dir = download_and_save_model()
        script_path = create_inference_script()
        
        print("\n" + "="*60)
        print("SETUP COMPLETE!")
        print("="*60)
        print(f"\nModel saved to: {model_dir}")
        print(f"\nNext Steps:")
        print(f"1. Test the model:")
        print(f"   python {script_path.name} <path_to_image>")
        print(f"\n2. For Rust integration:")
        print(f"   We'll create a Python subprocess wrapper")
        print("="*60)
        
    except Exception as e:
        print(f"\nError during setup: {e}")
        import traceback
        traceback.print_exc()
        sys.exit(1)
