#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Multi-Script Fine-Tuning Pipeline for Webtrees HTR Plugin
Fine-tunes TrOCR models on user-verified Active Learning datasets (Kurrent, Sütterlin, Polish).
"""

import sys
import os
import json
import argparse
from pathlib import Path
from PIL import Image
import warnings

if hasattr(sys.stdout, 'reconfigure'):
    sys.stdout.reconfigure(encoding='utf-8')

warnings.filterwarnings('ignore')

BASE_MODEL_MAP = {
    'kurrent': 'dh-unibe/trocr-kurrent',
    'suetterlin': 'microsoft/trocr-base-handwritten',
    'polish': 'microsoft/trocr-base-handwritten',
}

PROCESSOR_MAP = {
    'kurrent': 'microsoft/trocr-base-handwritten',
    'suetterlin': 'microsoft/trocr-base-handwritten',
    'polish': 'microsoft/trocr-base-handwritten',
}


def load_dataset(dataset_dir):
    """Load images and text labels from dataset directory.

    Quality rules (Active Learning):
      - Only labels with status 'verified' or 'corrected' are used
        (legacy labels without a status field are accepted).
      - 'rejected' and 'unverified' labels are excluded: an unverified
        HTR guess would actively teach the model its own errors.
      - Dedupe by metadata.source_hash: if the same line was collected
        multiple times, only the NEWEST label (by updated_at/created_at)
        is used.
    """
    images_dir = Path(dataset_dir) / 'images'
    labels_dir = Path(dataset_dir) / 'labels'

    if not labels_dir.exists():
        return []

    # Pass 1: collect valid labels, dedupe by source_hash (newest wins)
    by_hash = {}
    no_hash = []
    stats = {'total': 0, 'skipped_status': 0, 'skipped_empty': 0, 'deduped': 0}

    for label_file in labels_dir.glob('*.json'):
        try:
            with open(label_file, 'r', encoding='utf-8') as f:
                data = json.load(f)

            stats['total'] += 1
            sample_id = data.get('id')
            text = data.get('text', '')
            text = text.strip() if isinstance(text, str) else ''

            if not text:
                stats['skipped_empty'] += 1
                continue

            status = data.get('status', 'verified')  # legacy labels: accept
            if status not in ('verified', 'corrected'):
                stats['skipped_status'] += 1
                continue

            # Look for matching image
            img_path = images_dir / f"{sample_id}.png"
            if not img_path.exists():
                img_path = images_dir / f"{sample_id}.jpg"
            if not img_path.exists():
                stats['skipped_empty'] += 1
                continue

            meta = data.get('metadata', {}) or {}
            source_hash = meta.get('source_hash')
            stamp = data.get('updated_at') or data.get('created_at') or ''

            if source_hash:
                existing = by_hash.get(source_hash)
                if existing is not None and existing['stamp'] >= stamp:
                    stats['deduped'] += 1
                    continue
                by_hash[source_hash] = {
                    'image_path': str(img_path),
                    'text': text,
                    'stamp': stamp,
                }
            else:
                no_hash.append({
                    'image_path': str(img_path),
                    'text': text,
                })
        except Exception:
            continue

    samples = list(by_hash.values()) + no_hash
    # Strip helper field
    for s in samples:
        s.pop('stamp', None)

    print(
        f"Dataset '{dataset_dir.name}': {stats['total']} labels, "
        f"{len(samples)} training samples "
        f"(excluded: {stats['skipped_status']} status, {stats['skipped_empty']} empty/no-image, "
        f"{stats['deduped']} duplicates)",
        file=sys.stderr,
    )
    return samples


def main():
    parser = argparse.ArgumentParser(description="Fine-tune HTR model on Active Learning dataset.")
    parser.add_argument('--script', type=str, default='kurrent', choices=['kurrent', 'suetterlin', 'polish'], help='Script type')
    parser.add_argument('--epochs', type=int, default=5, help='Number of epochs')
    parser.add_argument('--batch-size', type=int, default=4, help='Batch size')
    parser.add_argument('--learning-rate', type=float, default=5e-5, help='Learning rate')
    parser.add_argument('--datasets-dir', type=str, default=None, help='Datasets base directory')
    parser.add_argument('--models-dir', type=str, default=None, help='Models output directory')

    args = parser.parse_args()

    script = args.script.lower()
    root_dir = Path(__file__).resolve().parent.parent

    datasets_base = Path(args.datasets_dir) if args.datasets_dir else root_dir / 'training' / 'datasets'
    models_base = Path(args.models_dir) if args.models_dir else root_dir / 'models'

    script_dataset_dir = datasets_base / script
    script_model_output_dir = models_base / script / 'checkpoint-best'

    samples = load_dataset(script_dataset_dir)
    if not samples:
        print(json.dumps({
            'success': False,
            'error': f"No training samples found in {script_dataset_dir}",
            'script': script,
            'samples_trained': 0
        }))
        sys.exit(1)

    print(f"Loaded {len(samples)} training samples for '{script}'", file=sys.stderr)

    try:
        import torch
        from torch.utils.data import Dataset, DataLoader
        from transformers import TrOCRProcessor, VisionEncoderDecoderModel, AdamW

        device = "cuda" if torch.cuda.is_available() else "cpu"
        print(f"Training on device: {device}", file=sys.stderr)

        # Check if existing checkpoint exists
        if script_model_output_dir.exists() and (script_model_output_dir / "config.json").exists():
            model_path = str(script_model_output_dir)
            print(f"Resuming fine-tuning from checkpoint: {model_path}", file=sys.stderr)
        else:
            model_path = BASE_MODEL_MAP.get(script, 'microsoft/trocr-base-handwritten')
            print(f"Initializing model from base: {model_path}", file=sys.stderr)

        processor_path = PROCESSOR_MAP.get(script, 'microsoft/trocr-base-handwritten')
        processor = TrOCRProcessor.from_pretrained(processor_path)
        model = VisionEncoderDecoderModel.from_pretrained(model_path)

        # Set special tokens
        model.config.decoder_start_token_id = processor.tokenizer.cls_token_id
        model.config.pad_token_id = processor.tokenizer.pad_token_id
        model.config.vocab_size = model.config.decoder.vocab_size

        model.to(device)
        model.train()

        class HtrDataset(Dataset):
            def __init__(self, sample_list, proc):
                self.samples = sample_list
                self.proc = proc

            def __len__(self):
                return len(self.samples)

            def __getitem__(self, idx):
                item = self.samples[idx]
                image = Image.open(item['image_path']).convert("RGB")
                pixel_values = self.proc(image, return_tensors="pt").pixel_values.squeeze(0)
                labels = self.proc.tokenizer(
                    item['text'],
                    padding="max_length",
                    max_length=64,
                    truncation=True,
                    return_tensors="pt"
                ).input_ids.squeeze(0)

                labels[labels == self.proc.tokenizer.pad_token_id] = -100
                return {"pixel_values": pixel_values, "labels": labels}

        train_dataset = HtrDataset(samples, processor)
        train_loader = DataLoader(train_dataset, batch_size=min(args.batch_size, len(samples)), shuffle=True)

        optimizer = AdamW(model.parameters(), lr=args.learning_rate)

        for epoch in range(args.epochs):
            total_loss = 0.0
            for batch in train_loader:
                optimizer.zero_grad()
                pixel_values = batch["pixel_values"].to(device)
                labels = batch["labels"].to(device)

                outputs = model(pixel_values=pixel_values, labels=labels)
                loss = outputs.loss
                loss.backward()
                optimizer.step()

                total_loss += loss.item()

            avg_loss = total_loss / max(1, len(train_loader))
            print(f"Epoch {epoch+1}/{args.epochs} - Loss: {avg_loss:.4f}", file=sys.stderr)

        # Save fine-tuned checkpoint
        script_model_output_dir.mkdir(parents=True, exist_ok=True)
        model.save_pretrained(str(script_model_output_dir))
        processor.save_pretrained(str(script_model_output_dir))

        result = {
            'success': True,
            'script': script,
            'samples_trained': len(samples),
            'epochs': args.epochs,
            'checkpoint_dir': str(script_model_output_dir),
            'device': device,
        }
        print(json.dumps(result))

    except Exception as e:
        err_res = {
            'success': False,
            'error': str(e),
            'script': script,
            'samples_trained': len(samples)
        }
        print(json.dumps(err_res))
        sys.exit(1)


if __name__ == '__main__':
    main()
