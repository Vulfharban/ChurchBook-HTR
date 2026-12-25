#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Unified Fine-Tuning Pipeline for Webtrees HTR Plugin.

Model naming (language-independent, unified across Latin-script church books):
  - Shared base model:        webtrees-htr-base-v1
  - Project/scribe fine-tune: webtrees-htr-<project>-v1 (inherits from base!)

Active Learning rules:
  - Only human-verified ('verified') or corrected ('corrected') labels are used.
  - Unverified drafts ('draft_blocks.jsonl', 'rejected', 'unverified') are excluded.
  - Hard-Example-Mining: samples where the Teacher (Ollama/Gemini) made errors
    (block CER > 0) receive higher sampling weight (--error-weight, default 2.5),
    while confirmed successes (CER == 0) remain at weight 1.0 to prevent forgetting.
  - Automatic deterministic train/eval split (default 90/10) with holdout CER check:
    an existing checkpoint-best is only replaced when holdout CER improves (or --force-save).
"""

import sys
import json
import random
import argparse
import re
from datetime import datetime, timezone
from pathlib import Path
from PIL import Image
import warnings

if hasattr(sys.stdout, 'reconfigure'):
    sys.stdout.reconfigure(encoding='utf-8')

warnings.filterwarnings('ignore')

DEFAULT_BASE_MODEL = 'dh-unibe/trocr-kurrent'
DEFAULT_PROCESSOR = 'microsoft/trocr-base-handwritten'
MODEL_PREFIX = 'webtrees-htr'


def slugify(value: str) -> str:
    s = re.sub(r'[^a-z0-9]+', '-', (value or '').strip().lower()).strip('-')
    return s or 'base'


def build_model_name(project: str = None, version: int = 1, override: str = None) -> str:
    """Returns canonical model name containing 'webtrees-htr' (without language code)."""
    if override:
        clean = slugify(override)
        return clean if 'webtrees' in clean or 'htr' in clean else f'{MODEL_PREFIX}-{clean}'
    scope = slugify(project) if project else 'base'
    return f'{MODEL_PREFIX}-{scope}-v{max(1, int(version))}'


def levenshtein_distance(a: str, b: str) -> int:
    if a == b:
        return 0
    if not a:
        return len(b)
    if not b:
        return len(a)
    prev = list(range(len(b) + 1))
    for i, ca in enumerate(a, start=1):
        curr = [i]
        for j, cb in enumerate(b, start=1):
            cost = 0 if ca == cb else 1
            curr.append(min(curr[j - 1] + 1, prev[j] + 1, prev[j - 1] + cost))
        prev = curr
    return prev[-1]


def compute_cer(reference: str, hypothesis: str) -> float:
    ref = re.sub(r'\s+', ' ', (reference or '').strip())
    hyp = re.sub(r'\s+', ' ', (hypothesis or '').strip())
    if not ref:
        return 0.0
    return levenshtein_distance(ref, hyp) / len(ref)


def load_block_cer_map(dataset_dir: Path) -> dict:
    """Reads block_dataset.jsonl (if present) to map block_id -> teacher CER."""
    cer_map = {}
    jsonl_path = dataset_dir / 'block_dataset.jsonl'
    if not jsonl_path.exists():
        return cer_map
    try:
        with open(jsonl_path, 'r', encoding='utf-8') as f:
            for line in f:
                line = line.strip()
                if not line:
                    continue
                try:
                    rec = json.loads(line)
                except Exception:
                    continue
                meta = rec.get('metadata') or {}
                block_id = meta.get('block_id')
                cer = rec.get('cer')
                if block_id is not None and cer is not None:
                    try:
                        cer_map[int(block_id)] = float(cer)
                    except (TypeError, ValueError):
                        pass
    except Exception:
        pass
    return cer_map


def load_dataset(dataset_dir: Path, error_weight: float = 2.5):
    """Load images and verified text labels from a single dataset directory."""
    images_dir = dataset_dir / 'images'
    labels_dir = dataset_dir / 'labels'

    if not labels_dir.exists():
        return []

    block_cer_map = load_block_cer_map(dataset_dir)

    by_hash = {}
    no_hash = []
    stats = {'total': 0, 'skipped_status': 0, 'skipped_empty': 0, 'deduped': 0, 'hard_examples': 0}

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

            status = data.get('status', 'verified')
            if status not in ('verified', 'corrected'):
                stats['skipped_status'] += 1
                continue

            img_path = images_dir / f"{sample_id}.png"
            if not img_path.exists():
                img_path = images_dir / f"{sample_id}.jpg"
            if not img_path.exists():
                stats['skipped_empty'] += 1
                continue

            meta = data.get('metadata', {}) or {}
            source_hash = meta.get('source_hash')
            stamp = data.get('updated_at') or data.get('created_at') or ''
            block_id = meta.get('block_id')
            teacher_cer = block_cer_map.get(int(block_id)) if block_id is not None else None
            is_hard = (teacher_cer is not None and teacher_cer > 0.0)
            weight = float(error_weight) if is_hard else 1.0

            record = {
                'id': sample_id,
                'image_path': str(img_path),
                'text': text,
                'status': status,
                'dataset': dataset_dir.name,
                'teacher_cer': teacher_cer,
                'weight': weight,
                'is_hard': is_hard,
                'stamp': stamp,
            }

            if source_hash:
                existing = by_hash.get(source_hash)
                if existing is not None and existing['stamp'] >= stamp:
                    stats['deduped'] += 1
                    continue
                by_hash[source_hash] = record
            else:
                no_hash.append(record)
        except Exception:
            continue

    samples = list(by_hash.values()) + no_hash
    for s in samples:
        s.pop('stamp', None)
        if s['is_hard']:
            stats['hard_examples'] += 1

    print(
        f"Dataset '{dataset_dir.name}': {stats['total']} labels, "
        f"{len(samples)} training samples ({stats['hard_examples']} error-weighted, "
        f"excluded: {stats['skipped_status']} status, {stats['skipped_empty']} empty/no-image, "
        f"{stats['deduped']} duplicates)",
        file=sys.stderr,
    )
    return samples


def load_all_datasets(datasets_base: Path, script: str, error_weight: float):
    """Loads either all available script datasets ('all') or a single specified one."""
    if not datasets_base.exists():
        return []
    if script and script != 'all':
        return load_dataset(datasets_base / script, error_weight=error_weight)
    combined = []
    for child in sorted(datasets_base.iterdir()):
        if child.is_dir():
            combined.extend(load_dataset(child, error_weight=error_weight))
    return combined


def split_train_eval(samples: list, eval_ratio: float, seed: int):
    """Deterministic train/eval split (only creates eval set if >= 10 samples)."""
    if len(samples) < 10 or eval_ratio <= 0.0:
        return list(samples), []
    rng = random.Random(seed)
    shuffled = list(samples)
    rng.shuffle(shuffled)
    eval_size = max(1, int(round(len(shuffled) * eval_ratio)))
    eval_set = shuffled[:eval_size]
    train_set = shuffled[eval_size:]
    return train_set, eval_set


def find_latest_base_checkpoint(models_base: Path):
    """Returns path to latest webtrees-htr-base-*/checkpoint-best if present."""
    if not models_base.exists():
        return None
    candidates = []
    for d in models_base.iterdir():
        if d.is_dir() and d.name.startswith(f'{MODEL_PREFIX}-base-'):
            ckpt = d / 'checkpoint-best'
            if (ckpt / 'config.json').exists():
                candidates.append(ckpt)
    if not candidates:
        return None
    candidates.sort(key=lambda p: p.parent.name, reverse=True)
    return candidates[0]


def resolve_initial_model(models_base: Path, model_out_dir: Path, is_project_model: bool, cli_base: str = None):
    if model_out_dir.exists() and (model_out_dir / 'config.json').exists():
        return str(model_out_dir), 'resume_same_model'
    if cli_base:
        return cli_base, 'cli_base_model'
    if is_project_model:
        base_ckpt = find_latest_base_checkpoint(models_base)
        if base_ckpt is not None:
            return str(base_ckpt), 'inherit_webtrees_htr_base'
    return DEFAULT_BASE_MODEL, 'huggingface_base'


def read_previous_eval_cer(model_out_dir: Path):
    meta_file = model_out_dir / 'training_meta.json'
    if not meta_file.exists():
        return None
    try:
        with open(meta_file, 'r', encoding='utf-8') as f:
            meta = json.load(f)
        val = meta.get('eval_cer')
        return float(val) if val is not None else None
    except Exception:
        return None


def main():
    parser = argparse.ArgumentParser(description="Fine-tune unified webtrees-htr model on verified data.")
    parser.add_argument('--script', type=str, default='all',
                        help="Dataset folder to load (default: 'all' to combine all scripts into one model)")
    parser.add_argument('--project', type=str, default=None,
                        help="Optional project/handwriting slug for specialized fine-tune (e.g. 'plate' -> webtrees-htr-plate-v1)")
    parser.add_argument('--version', type=int, default=1, help='Model version number (default: 1)')
    parser.add_argument('--model-name', type=str, default=None, help='Explicit model name override')
    parser.add_argument('--base-model', type=str, default=None, help='Optional base model path or HF id')
    parser.add_argument('--epochs', type=int, default=5, help='Number of epochs')
    parser.add_argument('--batch-size', type=int, default=4, help='Batch size')
    parser.add_argument('--learning-rate', type=float, default=5e-5, help='Learning rate')
    parser.add_argument('--error-weight', type=float, default=2.5,
                        help='Sampling weight multiplier for teacher-error examples (CER > 0). Default: 2.5')
    parser.add_argument('--eval-ratio', type=float, default=0.1,
                        help='Fraction held out for CER evaluation (default: 0.1)')
    parser.add_argument('--seed', type=int, default=42, help='Random seed for train/eval split')
    parser.add_argument('--force-save', action='store_true',
                        help='Overwrite checkpoint-best even if holdout CER did not improve')
    parser.add_argument('--dry-run', action='store_true',
                        help='Validate datasets, naming, error weighting and split without running PyTorch')
    parser.add_argument('--datasets-dir', type=str, default=None, help='Datasets base directory')
    parser.add_argument('--models-dir', type=str, default=None, help='Models output directory')

    args = parser.parse_args()

    script = args.script.lower()
    root_dir = Path(__file__).resolve().parent.parent
    datasets_base = Path(args.datasets_dir) if args.datasets_dir else root_dir / 'training' / 'datasets'
    models_base = Path(args.models_dir) if args.models_dir else root_dir / 'models'

    model_name = build_model_name(project=args.project, version=args.version, override=args.model_name)
    model_output_dir = models_base / model_name / 'checkpoint-best'
    init_model, init_reason = resolve_initial_model(
        models_base, model_output_dir, is_project_model=bool(args.project), cli_base=args.base_model
    )

    samples = load_all_datasets(datasets_base, script, error_weight=args.error_weight)
    if not samples:
        print(json.dumps({
            'success': False,
            'model_name': model_name,
            'error': f"No verified training samples found in {datasets_base} (script={script})",
            'samples_trained': 0
        }))
        sys.exit(1)

    train_samples, eval_samples = split_train_eval(samples, args.eval_ratio, args.seed)
    hard_count = sum(1 for s in train_samples if s['is_hard'])

    if args.dry_run:
        print(json.dumps({
            'success': True,
            'dry_run': True,
            'model_name': model_name,
            'init_model': init_model,
            'init_reason': init_reason,
            'checkpoint_dir': str(model_output_dir),
            'script_filter': script,
            'total_samples': len(samples),
            'train_samples': len(train_samples),
            'eval_samples': len(eval_samples),
            'hard_examples_in_train': hard_count,
            'error_weight': args.error_weight,
        }, indent=2))
        return

    print(
        f"Training '{model_name}' (init: {init_model} [{init_reason}]) | "
        f"train={len(train_samples)} (hard={hard_count}, w={args.error_weight}), eval={len(eval_samples)}",
        file=sys.stderr,
    )

    try:
        import torch
        from torch.utils.data import Dataset, DataLoader, WeightedRandomSampler
        from transformers import TrOCRProcessor, VisionEncoderDecoderModel
        try:
            from transformers import AdamW
        except ImportError:
            from torch.optim import AdamW

        device = "cuda" if torch.cuda.is_available() else "cpu"
        print(f"Training on device: {device}", file=sys.stderr)

        processor_path = DEFAULT_PROCESSOR
        processor = TrOCRProcessor.from_pretrained(processor_path)
        model = VisionEncoderDecoderModel.from_pretrained(init_model)

        model.config.decoder_start_token_id = processor.tokenizer.cls_token_id
        model.config.pad_token_id = processor.tokenizer.pad_token_id
        model.config.vocab_size = model.config.decoder.vocab_size
        model.to(device)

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

        train_dataset = HtrDataset(train_samples, processor)
        weights = [float(s.get('weight', 1.0)) for s in train_samples]
        sampler = WeightedRandomSampler(weights=weights, num_samples=len(train_samples), replacement=True)
        train_loader = DataLoader(
            train_dataset,
            batch_size=min(args.batch_size, len(train_samples)),
            sampler=sampler,
        )

        optimizer = AdamW(model.parameters(), lr=args.learning_rate)

        model.train()
        final_loss = 0.0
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
            final_loss = total_loss / max(1, len(train_loader))
            print(f"Epoch {epoch + 1}/{args.epochs} - Loss: {final_loss:.4f}", file=sys.stderr)

        # Evaluate holdout CER if eval split exists
        eval_cer = None
        if eval_samples:
            model.eval()
            cer_sum = 0.0
            with torch.no_grad():
                for item in eval_samples:
                    image = Image.open(item['image_path']).convert("RGB")
                    pixel_values = processor(image, return_tensors="pt").pixel_values.to(device)
                    generated_ids = model.generate(pixel_values, max_new_tokens=64)
                    pred = processor.batch_decode(generated_ids, skip_special_tokens=True)[0]
                    cer_sum += compute_cer(item['text'], pred)
            eval_cer = round((cer_sum / len(eval_samples)) * 100.0, 2)
            print(f"Holdout CER ({len(eval_samples)} samples): {eval_cer:.2f}%", file=sys.stderr)

        prev_cer = read_previous_eval_cer(model_output_dir)
        should_save = (
            args.force_save
            or prev_cer is None
            or eval_cer is None
            or eval_cer <= prev_cer
        )

        if should_save:
            model_output_dir.mkdir(parents=True, exist_ok=True)
            model.save_pretrained(str(model_output_dir))
            processor.save_pretrained(str(model_output_dir))
            meta = {
                'model_name': model_name,
                'init_model': init_model,
                'init_reason': init_reason,
                'script_filter': script,
                'samples_total': len(samples),
                'train_samples': len(train_samples),
                'eval_samples': len(eval_samples),
                'hard_examples': hard_count,
                'error_weight': args.error_weight,
                'epochs': args.epochs,
                'final_loss': round(final_loss, 4),
                'eval_cer': eval_cer,
                'prev_eval_cer': prev_cer,
                'device': device,
                'trained_at': datetime.now(timezone.utc).isoformat(),
            }
            with open(model_output_dir / 'training_meta.json', 'w', encoding='utf-8') as f:
                json.dump(meta, f, indent=2)

        print(json.dumps({
            'success': True,
            'model_name': model_name,
            'saved': should_save,
            'eval_cer': eval_cer,
            'prev_eval_cer': prev_cer,
            'samples_trained': len(train_samples),
            'eval_samples': len(eval_samples),
            'hard_examples': hard_count,
            'epochs': args.epochs,
            'checkpoint_dir': str(model_output_dir),
            'device': device,
        }))

    except Exception as e:
        print(json.dumps({
            'success': False,
            'model_name': model_name,
            'error': str(e),
            'samples_trained': len(train_samples)
        }))
        sys.exit(1)


if __name__ == '__main__':
    main()
