#!/usr/bin/env python3
"""
GEDCOM Training Data Extractor for HTR
Extracts transcribed church book entries from GEDCOM sources
"""

import re
from collections import defaultdict
from pathlib import Path
import json

class GedcomParser:
    def __init__(self, gedcom_path):
        self.path = gedcom_path
        self.sources = []
        self.families = []
        
    def parse(self):
        """Parse GEDCOM file and extract sources with transcriptions from events"""
        with open(self.path, 'r', encoding='utf-8-sig') as f:
            lines = f.readlines()
        
        in_individual = False
        in_event = None
        current_url = None
        current_text = None
        
        for i, line in enumerate(lines):
            line = line.rstrip('\n\r')
            
            # Parse level and tag
            parts = line.split(' ', 2)
            if len(parts) < 2:
                continue
                
            level = parts[0]
            tag = parts[1]
            value = parts[2] if len(parts) > 2 else ''
            
            # Start of individual record
            if level == '0' and '@' in tag and 'INDI' in line:
                in_individual = True
                in_event = None
                current_url = None
                current_text = None
                
            # Start of family record
            elif level == '0' and '@' in tag and 'FAM' in line:
                in_individual = False
                in_event = None
                
            # Event tags (can contain sources)
            elif level == '1' and tag in ['BIRT', 'BAPM', 'DEAT', 'MARR', 'OCCU', 'RESI'] and in_individual:
                in_event = tag
                current_url = None
                current_text = None
                
            # Level 2 SOURCE within an event
            elif level == '2' and tag == 'SOUR' and in_event:
                pass  # The source ID is here, but we want the details
                
            # Level 3 PAGE contains the URL
            elif level == '3' and tag == 'PAGE' and in_event:
                if 'genbaza.pl' in value:
                    current_url = value
                    
            # Level 3 DATA section
            elif level == '3' and tag == 'DATA' and in_event:
                pass  # Data section starts
                
            # Level 4 TEXT contains the transcription
            elif level == '4' and tag == 'TEXT' and in_event:
                current_text = value
                # Save when we have both URL and text
                if current_url and current_text:
                    self._save_source_from_event(current_url, current_text)
                    current_url = None
                    current_text = None
            
            # If we're leaving an event, check for URL in TEXT field
            elif level == '1' and in_event and current_url and not current_text:
                # Sometimes URL is in TEXT field itself
                if 'genbaza.pl' in current_url:
                    self._save_source_from_event(current_url, current_url)
                current_url = None
                current_text = None
                in_event = None
                
        return self.sources
    
    def _save_source_from_event(self, url, text):
        """Save a source extraction from an event"""
        # Check if URL contains genbaza pattern
        if not url or 'genbaza.pl' not in url:
            return
            
        # Extract page number from URL
        page_match = re.search(r',detail,(\d+),(\d+)', url)
        if not page_match:
            return
            
        directory_id = page_match.group(1)
        page_num = page_match.group(2)
        
        # Create unique key to avoid duplicates
        key = f"{directory_id}_{page_num}"
        
        # Check if we already have this page
        for existing in self.sources:
            if existing.get('filename') == f"krojanke_{key}.jpg":
                # Append text if different
                if text not in existing['text']:
                    existing['text'] += '\n\n' + text
                return
        
        # Add new source
        self.sources.append({
            'id': f"event_{len(self.sources)}",
            'title': text[:50] + '...' if len(text) > 50 else text,
            'url': url,
            'directory_id': directory_id,
            'page': page_num,
            'text': text,
            'filename': f"krojanke_{key}.jpg"
        })
    
    def get_statistics(self):
        """Get statistics about extracted sources"""
        total = len(self.sources)
        with_urls = sum(1 for s in self.sources if s['url'])
        with_text = sum(1 for s in self.sources if s['text'] and len(s['text']) > 20)
        
        # Count unique pages
        unique_pages = set()
        for s in self.sources:
            if s['directory_id'] and s['page']:
                unique_pages.add((s['directory_id'], s['page']))
        
        return {
            'total_sources': total,
            'with_genbaza_url': with_urls,
            'with_substantial_text': with_text,
            'unique_pages': len(unique_pages)
        }


def main():
    gedcom_file = Path(__file__).parent / 'ofbKrojanke.ged'
    output_dir = Path(__file__).parent / 'training_data'
    
    print(f"📖 Parsing GEDCOM: {gedcom_file}")
    parser = GedcomParser(gedcom_file)
    sources = parser.parse()
    
    print(f"\n✅ Extraction complete!")
    stats = parser.get_statistics()
    print(f"\n📊 Statistics:")
    print(f"  • Total sources: {stats['total_sources']}")
    print(f"  • With GenBaza URLs: {stats['with_genbaza_url']}")
    print(f"  • With substantial text: {stats['with_substantial_text']}")
    print(f"  • Unique pages (images): {stats['unique_pages']}")
    
    # Save to JSON for further processing
    output_dir.mkdir(exist_ok=True)
    output_file = output_dir / 'extracted_sources.json'
    
    with open(output_file, 'w', encoding='utf-8') as f:
        json.dump(sources, f, indent=2, ensure_ascii=False)
    
    print(f"\n💾 Saved to: {output_file}")
    
    # Show first few examples
    print("\n📝 First 3 examples:")
    for i, source in enumerate(sources[:3], 1):
        print(f"\n--- Example {i} ---")
        print(f"Title: {source['title']}")
        print(f"URL: {source['url']}")
        print(f"Filename: {source['filename']}")
        print(f"Text preview: {source['text'][:200]}...")
    
    # Create a simple text format for training
    text_output_dir = output_dir / 'transcriptions'
    text_output_dir.mkdir(exist_ok=True)
    
    created = 0
    for source in sources:
        if source['filename'] and source['text']:
            text_file = text_output_dir / source['filename'].replace('.jpg', '.txt')
            with open(text_file, 'w', encoding='utf-8') as f:
                f.write(source['text'])
            created += 1
    
    print(f"\n📝 Created {created} transcription text files in {text_output_dir}")
    
    # Create download list for images
    download_list = output_dir / 'download_urls.txt'
    with open(download_list, 'w', encoding='utf-8') as f:
        for source in sources:
            if source['url'] and source['filename']:
                f.write(f"{source['url']}\t{source['filename']}\n")
    
    print(f"📋 Created download list: {download_list}")
    print(f"\n🎯 Next step: Run image downloader to fetch {stats['unique_pages']} images from GenBaza")


if __name__ == '__main__':
    main()
