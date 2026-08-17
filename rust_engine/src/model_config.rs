/// HTR Model Configuration
/// Supports different handwriting styles and languages

#[allow(dead_code)] // Infrastructure for future multi-model support
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum HtrModel {
    /// Deutsche Kurrent (1800-1911)
    TrOCRKurrent,

    /// Deutsche Sütterlin (ab 1911)
    TrOCRSuetterlin,

    /// Polnische Handschrift
    TrOCRPolish,

    /// Russisch/Kyrillisch
    TrOCRCyrillic,

    /// Lateinische Schrift
    TrOCRLatin,
}

#[allow(dead_code)]
impl HtrModel {
    /// Get the HuggingFace model identifier
    pub fn model_id(&self) -> &'static str {
        match self {
            Self::TrOCRKurrent => "dh-unibe/trocr-kurrent",
            Self::TrOCRSuetterlin => "microsoft/trocr-base-handwritten",
            Self::TrOCRPolish => "microsoft/trocr-base-handwritten",
            Self::TrOCRCyrillic => "microsoft/trocr-base-handwritten",
            Self::TrOCRLatin => "microsoft/trocr-base-handwritten",
        }
    }

    /// Get a human-readable display name
    pub fn display_name(&self) -> &'static str {
        match self {
            Self::TrOCRKurrent => "Deutsche Kurrent (1800-1911)",
            Self::TrOCRSuetterlin => "Deutsche Sütterlin (ab 1911)",
            Self::TrOCRPolish => "Polnisch",
            Self::TrOCRCyrillic => "Russisch/Kyrillisch",
            Self::TrOCRLatin => "Lateinische Schrift",
        }
    }

    /// Parse model from string identifier
    pub fn from_str(s: &str) -> Option<Self> {
        match s.to_lowercase().as_str() {
            "kurrent" | "trocr-kurrent" => Some(Self::TrOCRKurrent),
            "suetterlin" | "sütterlin" => Some(Self::TrOCRSuetterlin),
            "polish" | "polnisch" => Some(Self::TrOCRPolish),
            "cyrillic" | "kyrillisch" | "russian" => Some(Self::TrOCRCyrillic),
            "latin" | "lateinisch" => Some(Self::TrOCRLatin),
            _ => None,
        }
    }

    /// Convert to string identifier for CLI/API
    pub fn to_identifier(&self) -> &'static str {
        match self {
            Self::TrOCRKurrent => "kurrent",
            Self::TrOCRSuetterlin => "suetterlin",
            Self::TrOCRPolish => "polish",
            Self::TrOCRCyrillic => "cyrillic",
            Self::TrOCRLatin => "latin",
        }
    }

    /// Get all available models
    pub fn all() -> Vec<Self> {
        vec![
            Self::TrOCRKurrent,
            Self::TrOCRSuetterlin,
            Self::TrOCRPolish,
            Self::TrOCRCyrillic,
            Self::TrOCRLatin,
        ]
    }
}

impl Default for HtrModel {
    fn default() -> Self {
        // Default to Kurrent for German church books
        Self::TrOCRKurrent
    }
}

impl std::fmt::Display for HtrModel {
    fn fmt(&self, f: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
        write!(f, "{}", self.display_name())
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn test_model_parsing() {
        assert_eq!(HtrModel::from_str("kurrent"), Some(HtrModel::TrOCRKurrent));
        assert_eq!(
            HtrModel::from_str("Sütterlin"),
            Some(HtrModel::TrOCRSuetterlin)
        );
        assert_eq!(HtrModel::from_str("POLISH"), Some(HtrModel::TrOCRPolish));
        assert_eq!(HtrModel::from_str("invalid"), None);
    }

    #[test]
    fn test_model_identifier() {
        assert_eq!(HtrModel::TrOCRKurrent.to_identifier(), "kurrent");
        assert_eq!(HtrModel::TrOCRSuetterlin.to_identifier(), "suetterlin");
    }

    #[test]
    fn test_default_model() {
        assert_eq!(HtrModel::default(), HtrModel::TrOCRKurrent);
    }
}
