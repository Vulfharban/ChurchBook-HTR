use regex::Regex;
use serde::{Deserialize, Serialize};

#[derive(Debug, Serialize, Deserialize, Clone)]
pub struct EntryLine {
    pub line_number: String, // "z1", "z2", "z3"
    pub text: String,
    /// The raw HTR output before any user correction (for training diffing)
    #[serde(skip_serializing_if = "Option::is_none")]
    pub original_text: Option<String>,
    pub bbox: [f64; 4],
    pub baseline: Vec<[f64; 2]>,
    pub polygon: Vec<[f64; 2]>,
    pub confidence: f64,
    /// Deterministic word boxes in line-local coordinates (deskewed crop)
    #[serde(default, skip_serializing_if = "Vec::is_empty")]
    pub words: Vec<crate::word_segmentation::WordBox>,
    /// Record boundary flags for user-controlled start/end marking
    #[serde(default)]
    pub is_start_flag: bool,
    #[serde(default)]
    pub is_end_flag: bool,
}

#[derive(Debug, Serialize, Deserialize)]
pub struct Entry {
    pub entry_id: Option<i32>, // Eintragsnummer (3, 4, 5, ...) oder None
    pub lines: Vec<EntryLine>,
    pub extracted_data: Option<crate::parsing::ExtractedData>,
}

#[derive(Debug, Serialize, Deserialize)]
pub struct EntriesOutput {
    pub entries: Vec<Entry>,
    pub total_lines: usize,
    pub total_entries: usize,
}

/// Detects entry numbers from text (e.g., "3.", "5.", "No 3", "№4")
pub fn detect_entry_number(text: &str) -> Option<i32> {
    // Patterns for entry numbers:
    // - "3." or "3 "
    // - "No 3" or "No. 3"
    // - "№3" or "№ 3"
    // - "Nr. 3" or "Nr 3"

    let patterns = vec![
        r"^\s*(\d+)\.\s*",        // "3. Name"
        r"^\s*(\d+)\s+",          // "3 Name"
        r"(?i)^\s*No\.?\s*(\d+)", // "No 3" or "No. 3"
        r"^\s*№\s*(\d+)",         // "№3" or "№ 3"
        r"(?i)^\s*Nr\.?\s*(\d+)", // "Nr. 3" or "Nr 3"
    ];

    for pattern in patterns {
        if let Ok(re) = Regex::new(pattern) {
            if let Some(captures) = re.captures(text) {
                if let Some(num_str) = captures.get(1) {
                    if let Ok(num) = num_str.as_str().parse::<i32>() {
                        eprintln!("  🔢 Detected entry number: {} from text: '{}'", num, text);
                        return Some(num);
                    }
                }
            }
        }
    }

    None
}

/// Groups lines into entries based on entry numbers
pub fn group_lines_to_entries(
    lines: Vec<(
        String,
        f64,
        [f64; 4],
        Vec<[f64; 2]>,
        Vec<[f64; 2]>,
        Vec<crate::word_segmentation::WordBox>,
    )>,
) -> EntriesOutput {
    let mut entries: Vec<Entry> = Vec::new();
    let mut current_entry: Option<Entry> = None;

    eprintln!("📝 Grouping {} lines into entries...", lines.len());

    for (text, confidence, bbox, baseline, polygon, words) in lines {
        let detected_num = detect_entry_number(&text);

        if let Some(entry_num) = detected_num {
            // New entry detected
            if let Some(mut entry) = current_entry.take() {
                if let Some(last_line) = entry.lines.last_mut() {
                    last_line.is_end_flag = true;
                }
                eprintln!(
                    "  ✅ Finalized entry {} with {} lines",
                    entry.entry_id.unwrap_or(0),
                    entry.lines.len()
                );
                entries.push(entry);
            }

            current_entry = Some(Entry {
                entry_id: Some(entry_num),
                lines: vec![EntryLine {
                    line_number: "z1".to_string(),
                    original_text: Some(text.clone()),
                    text: text.clone(),
                    bbox,
                    baseline,
                    polygon,
                    confidence,
                    words,
                    is_start_flag: true,
                    is_end_flag: false,
                }],
                extracted_data: None,
            });

            eprintln!("  🆕 Started new entry #{}", entry_num);
        } else {
            // Continuation line
            if let Some(ref mut entry) = current_entry {
                let line_num = format!("z{}", entry.lines.len() + 1);
                entry.lines.push(EntryLine {
                    line_number: line_num.clone(),
                    original_text: Some(text.clone()),
                    text: text.clone(),
                    bbox,
                    baseline,
                    polygon,
                    confidence,
                    words,
                    is_start_flag: false,
                    is_end_flag: false,
                });
                eprintln!(
                    "  ➕ Added line {} to entry #{}",
                    line_num,
                    entry.entry_id.unwrap_or(0)
                );
            } else {
                // No entry started yet - create entry without number
                current_entry = Some(Entry {
                    entry_id: None,
                    lines: vec![EntryLine {
                        line_number: "z1".to_string(),
                        original_text: Some(text.clone()),
                        text: text.clone(),
                        bbox,
                        baseline,
                        polygon,
                        confidence,
                        words,
                        is_start_flag: true,
                        is_end_flag: false,
                    }],
                    extracted_data: None,
                });
                eprintln!("  🆕 Started unnumbered entry (header?)");
            }
        }
    }

    // Add last entry
    if let Some(mut entry) = current_entry {
        if let Some(last_line) = entry.lines.last_mut() {
            last_line.is_end_flag = true;
        }
        eprintln!(
            "  ✅ Finalized entry {} with {} lines",
            entry.entry_id.unwrap_or(0),
            entry.lines.len()
        );
        entries.push(entry);
    }

    let total_lines: usize = entries.iter().map(|e| e.lines.len()).sum();

    eprintln!(
        "📊 Grouped into {} entries, {} total lines",
        entries.len(),
        total_lines
    );

    // Phase 10: Advanced Parsing
    // Extract data from grouped text
    for entry in &mut entries {
        let full_text = entry
            .lines
            .iter()
            .map(|l| l.text.as_str())
            .collect::<Vec<_>>()
            .join(" ");

        entry.extracted_data = Some(crate::parsing::extract_data_from_entry_text(&full_text));

        if let Some(data) = &entry.extracted_data {
            eprintln!(
                "  🧠 Extracted: Name={:?}, Born={:?}",
                data.name, data.birth_date
            );
        }
    }

    EntriesOutput {
        total_entries: entries.len(),
        total_lines,
        entries,
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn test_detect_entry_number() {
        assert_eq!(detect_entry_number("3. Johann Müller"), Some(3));
        assert_eq!(detect_entry_number("5 Hans Schmidt"), Some(5));
        assert_eq!(detect_entry_number("No 7 Maria"), Some(7));
        assert_eq!(detect_entry_number("№9 Peter"), Some(9));
        assert_eq!(detect_entry_number("Nr. 12 Anna"), Some(12));
        assert_eq!(detect_entry_number("Geburt am 15. März"), None);
    }
}
