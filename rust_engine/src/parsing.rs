use regex::Regex;
use serde::{Deserialize, Serialize};

#[derive(Debug, Clone, Serialize, Deserialize)]
pub struct ExtractedData {
    pub name: Option<String>,
    pub birth_date: Option<String>,
    pub death_date: Option<String>,
    pub location: Option<String>,
}

/// Helper to unify date formats or validate them
fn clean_date(raw: &str) -> String {
    raw.replace(" ", "") // Remove spaces inside date like "12. 10. 1890" -> "12.10.1890"
}

pub fn extract_data_from_entry_text(full_text: &str) -> ExtractedData {
    let mut data = ExtractedData {
        name: None,
        birth_date: None,
        death_date: None,
        location: None,
    };

    // Regex for dates: DD.MM.YYYY or DD.MM.YY
    // Support spaces like "12. 10. 1890"
    let date_regex = Regex::new(r"(\*|geb\.?|born)?\s*(\d{1,2}\.\s*\d{1,2}\.\s*\d{2,4})").unwrap();
    let death_regex =
        Regex::new(r"(\+|gest\.?|died)?\s*(\d{1,2}\.\s*\d{1,2}\.\s*\d{2,4})").unwrap();

    // 1. Specific Birth/Death Search with prefix
    if let Some(caps) = date_regex.captures(full_text) {
        if caps.get(1).is_some() {
            // Found with prefix *, geb, etc.
            data.birth_date = Some(clean_date(caps.get(2).unwrap().as_str()));
        }
    }

    if let Some(caps) = death_regex.captures(full_text) {
        if caps.get(1).is_some() {
            // Found with prefix +, gest, etc.
            data.death_date = Some(clean_date(caps.get(2).unwrap().as_str()));
        }
    }

    // 2. Fallback: Just find any dates if not found yet
    if data.birth_date.is_none() && data.death_date.is_none() {
        let simple_date_regex = Regex::new(r"(\d{1,2}\.\s*\d{1,2}\.\s*\d{2,4})").unwrap();
        let dates: Vec<String> = simple_date_regex
            .find_iter(full_text)
            .map(|m| clean_date(m.as_str()))
            .collect();

        if !dates.is_empty() {
            data.birth_date = Some(dates[0].clone()); // Assume first is birth
            if dates.len() > 1 {
                data.death_date = Some(dates[1].clone()); // Assume second is death
            }
        }
    }

    // 3. Name Heuristic
    // Look for capitalized words that are NOT keywords, usually at the start of the text.
    // We skip the entry number (handled in entry_grouping).

    let ignore_words = vec![
        "Geb", "Gest", "Den", "Am", "Im", "Jahr", "Monat", "Tag", "Uhr", "Getauft", "Sohn",
        "Tochter", "Von", "Und", "Der", "Die", "Das", "Hier", "No", "Nr", "Nummer",
    ];

    let words: Vec<&str> = full_text.split_whitespace().collect();
    let mut name_parts = Vec::new();

    // Scan words
    for word in words {
        // Strip punctuation
        let clean: String = word.chars().filter(|c| c.is_alphabetic()).collect();

        if clean.is_empty() {
            continue;
        }

        // Check capitalization
        let first_char = clean.chars().next().unwrap();
        if first_char.is_uppercase() {
            // Check ignore list
            if !ignore_words.contains(&clean.as_str()) && clean.len() > 1 {
                // Heuristic: If we hit a date-like structure or specific keyword, stop?
                // For now, just collect up to 3 likely name parts.
                name_parts.push(clean);
            }
        } else {
            // Lowercase word often breaks the name chain (e.g. "Johann Müller geb. am ...")
            if !name_parts.is_empty() {
                break;
            }
        }

        if name_parts.len() >= 3 {
            break;
        }
    }

    if !name_parts.is_empty() {
        data.name = Some(name_parts.join(" "));
    }

    data
}
