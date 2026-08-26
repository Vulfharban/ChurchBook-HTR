use anyhow::{Context, Result};
use serde::{Deserialize, Serialize};
use std::path::{Path, PathBuf};
use std::process::Command;

#[derive(Debug, Serialize, Deserialize)]
pub struct InferenceResult {
    pub text: String,
    pub confidence: f32,
    pub image_size: Option<(u32, u32)>,
    pub success: bool,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub error: Option<String>,
}

/// Run HTR inference on multiple images in one Python process call
pub fn transcribe_batch(
    image_paths: &[PathBuf],
    model_name: Option<&str>,
    model_dir: Option<&Path>,
) -> Result<Vec<InferenceResult>> {
    if image_paths.is_empty() {
        return Ok(Vec::new());
    }

    // Find Python executable in venv
    let project_root = PathBuf::from(env!("CARGO_MANIFEST_DIR"))
        .parent()
        .context("Failed to get project root")?
        .to_path_buf();

    let venv_py = if cfg!(windows) {
        project_root.join(".venv").join("Scripts").join("python.exe")
    } else {
        project_root.join(".venv").join("bin").join("python")
    };

    let python_exe = if venv_py.exists() {
        venv_py
    } else if cfg!(windows) {
        PathBuf::from("python")
    } else {
        PathBuf::from("python3")
    };

    // Path to inference script
    let script_path = project_root.join("training").join("htr_inference.py");
    if !script_path.exists() {
        anyhow::bail!("Inference script not found at {}", script_path.display());
    }

    // Build command
    let mut cmd = Command::new(&python_exe);
    cmd.arg(&script_path);

    // Add all image paths as arguments
    for path in image_paths {
        cmd.arg(path.to_str().context("Invalid image path")?);
    }

    // Add high-speed batching and greedy decoding options
    cmd.arg("--batch-size").arg("8");
    cmd.arg("--num-beams").arg("1");

    // Add model selection
    if let Some(model) = model_name {
        cmd.arg("--model-name");
        cmd.arg(model);
    }

    if let Some(model_path) = model_dir {
        cmd.arg("--model");
        cmd.arg(model_path.to_str().context("Invalid model path")?);
    }

    // Execute
    let output = cmd
        .output()
        .context("Failed to execute Python inference script")?;

    if !output.status.success() {
        let stderr = String::from_utf8_lossy(&output.stderr);
        anyhow::bail!("Python inference failed: {}", stderr);
    }

    // Parse JSON output from stdout
    let stdout = String::from_utf8(output.stdout).unwrap_or_else(|e| {
        eprintln!("⚠️ UTF-8 decode error: {}", e);
        String::from_utf8_lossy(&e.into_bytes()).to_string()
    });

    // Python script returns: {"results": [{...}], "count": N}
    #[derive(Deserialize)]
    struct BatchResponse {
        results: Vec<InferenceResult>,
    }

    let batch: BatchResponse =
        serde_json::from_str(&stdout).context("Failed to parse HTR batch response")?;

    Ok(batch.results)
}

/// Run HTR inference on a single line image using the Python TrOCR model
///
/// # Arguments
/// * `image_path` - Path to the line image to process
/// * `model_name` - Model identifier (e.g., "kurrent", "suetterlin", "polish")
/// * `model_dir` - Optional path to local model directory (uses HuggingFace if None)
///
/// # Returns
/// The transcribed text and confidence score
#[allow(dead_code)] // Kept for backward compatibility, use transcribe_batch for better performance
pub fn transcribe_line(
    image_path: &Path,
    model_name: Option<&str>,
    model_dir: Option<&Path>,
) -> Result<InferenceResult> {
    let results = transcribe_batch(&[image_path.to_path_buf()], model_name, model_dir)?;
    results
        .into_iter()
        .next()
        .context("No results returned from HTR inference")
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    #[ignore] // Only run when model is available
    fn test_inference() {
        let test_image = Path::new("../test_data/sample_line.jpg");
        if test_image.exists() {
            let result = transcribe_line(test_image, None, None).unwrap();
            println!("Transcription: {}", result.text);
            println!("Confidence: {}", result.confidence);
        }
    }
}
