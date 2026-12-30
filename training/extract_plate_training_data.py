#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Extract HTR training data from Plate GEDCOM
Parses the format:
=== TRANSKRIPTION ===
Zeile 1: ...
=== METADATEN ===
Bild: ...
"""

import re
from pathlib import Path
import json
from collections import defaultdict


class PlateTrainingDataExtractor:
    def __init__(self, gedcom_path):
        self.gedcom_path = gedcom_path
        self.training_data = []
        
    def parse_gedcom(self):
        """Parse GEDCOM and extract training data"""
        with open(self.gedcom_path, 'r', encoding='utf-8-sig') as f:
            content = f.read()
        
        # Find all NOTE/TEXT blocks that contain TRANSKRIPTION
        pattern = r'(?:NOTE|TEXT)\s+===\s*TRANSKRIPTION\s*===\s*(.*?)(?:===\s*METADATEN\s*===\s*(.*?))?(?=\n\d+\s+(?:NOTE|TEXT|SOUR|CONT|CONC|\w)|$)'
        
        matches = re.finditer(pattern, content, re.DOTALL | re.MULTILINE)
        
        for match in matches:
            transcription_block = match.group(1)
            metadata_block = match.group(2) if match.group(2) else ""
            
            self._process_block(transcription_block, metadata_block)
        
        return self.training_data
    
    def _process_block(self, trans_block, meta_block):
        """Process a single TRANSKRIPTION block"""
        
        # Extract lines
        lines = []
        zeile_pattern = r'Zeile\s+(\d+):\s*(.+?)(?=\nZeile\s+\d+:|$)'
        
        for match in re.finditer(zeile_pattern, trans_block, re.MULTILINE | re.DOTALL):
            line_num = int(match.group(1))
            line_text = match.group(2).strip()
            # Clean up GEDCOM continuation artifacts
            line_text = re.sub(r'\s*\n\s*', ' ', line_text)
            lines.append({
                'line_number': line_num,
                'text': line_text
            })
        
        if not lines:
            return  # No valid lines found
        
        # Extract metadata
        metadata = {}
        
        # Image path
        img_match = re.search(r'Bild:\s*(.+?)(?=\n|$)', meta_block)
        if img_match:
            metadata['image_path'] = img_match.group(1).strip()
        
        # Position on page
        pos_match = re.search(r'Seite:\s*(.+?)(?=\n|$)', meta_block)
        if pos_match:
            metadata['position'] = pos_match.group(1).strip()
        
        # Quality
        qual_match = re.search(r'Qualität:\s*(.+?)(?=\n|$)', meta_block)
        if qual_match:
            metadata['quality'] = qual_match.group(1).strip()
        
        # Only add if we have an image path
        if metadata.get('image_path'):
            self.training_data.append({
                'lines': lines,
                'metadata': metadata,
                'full_text': '\n'.join(line['text'] for line in lines)
            })
    
    def export_to_htr_format(self, output_dir):
        """Export to HTR training format"""
        output_dir = Path(output_dir)
        output_dir.mkdir(exist_ok=True, parents=True)
        
        # Create subdirectories
        images_dir = output_dir / 'images'
        transcriptions_dir = output_dir / 'transcriptions'
        images_dir.mkdir(exist_ok=True)
        transcriptions_dir.mkdir(exist_ok=True)
        
        # Group by image
        by_image = defaultdict(list)
        for entry in self.training_data:
            img_path = entry['metadata'].get('image_path')
            if img_path:
                by_image[img_path].append(entry)
        
        print(f"\n📊 Statistics:")
        print(f"  • Total entries: {len(self.training_data)}")
        print(f"  • Unique images: {len(by_image)}")
        
        exported = []
        for img_path, entries in by_image.items():
            img_path_obj = Path(img_path)
            
            # Check if image exists
            if not img_path_obj.exists():
                print(f"  ⚠️  Image not found: {img_path}")
                continue
            
            # Create safe filename
            safe_name = img_path_obj.stem
            
            # Combine all lines from this image
            all_lines = []
            metadata_combined = {}
            
            for entry in entries:
                all_lines.extend(entry['lines'])
                metadata_combined.update(entry['metadata'])
            
            # Sort lines by line number
            all_lines.sort(key=lambda x: x['line_number'])
            
            # Save transcription
            trans_file = transcriptions_dir / f"{safe_name}.txt"
            with open(trans_file, 'w', encoding='utf-8') as f:
                for line in all_lines:
                    f.write(f"{line['text']}\n")
            
            exported.append({
                'image': str(img_path),
                'transcription': str(trans_file),
                'line_count': len(all_lines),
                'metadata': metadata_combined
            })
        
        # Save manifest
        manifest_file = output_dir / 'training_manifest.json'
        with open(manifest_file, 'w', encoding='utf-8') as f:
            json.dump(exported, f, indent=2, ensure_ascii=False)
        
        print(f"\n✅ Exported {len(exported)} image-transcription pairs")
        print(f"📁 Output directory: {output_dir}")
        print(f"📋 Manifest: {manifest_file}")
        
        return exported


def main():
    import sys
    
    if len(sys.argv) < 2:
        print("Usage: python extract_plate_training_data.py <gedcom_file> [output_dir]")
        print("\nExample:")
        print("  python extract_plate_training_data.py plate.ged training_data/plate")
        sys.exit(1)
    
    gedcom_file = sys.argv[1]
    output_dir = sys.argv[2] if len(sys.argv) > 2 else "training_data/plate"
    
    print("="*60)
    print("Plate Training Data Extractor")
    print("="*60)
    print(f"\nGEDCOM: {gedcom_file}")
    
    extractor = PlateTrainingDataExtractor(gedcom_file)
    
    print("\n🔍 Parsing GEDCOM...")
    training_data = extractor.parse_gedcom()
    
    if not training_data:
        print("\n⚠️  No training data found!")
        print("Make sure your GEDCOM contains:")
        print("  === TRANSKRIPTION ===")
        print("  Zeile 1: ...")
        print("  === METADATEN ===")
        print("  Bild: ...")
        sys.exit(1)
    
    print(f"Found {len(training_data)} transcription blocks")
    
    print("\n📦 Exporting to HTR format...")
    exported = extractor.export_to_htr_format(output_dir)
    
    print("\n🎉 Done!")
    print(f"\nNext steps:")
    print(f"1. Review the exported data in: {output_dir}")
    print(f"2. Add more transcriptions to your GEDCOM")
    print(f"3. Re-run this script to update training data")


if __name__ == '__main__':
    main()
