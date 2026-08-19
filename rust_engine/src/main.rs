use anyhow::{Context, Result};
use clap::{Parser, Subcommand};
use image::{GenericImageView, ImageBuffer, Rgb};
use std::path::PathBuf;

mod deskew;
mod entry_grouping;
mod inference;
mod model_config;
mod parsing;
mod preprocessor;
mod word_segmentation;

#[derive(Parser, Debug)]
#[command(author, version, about, long_about = None)]
struct Args {
    #[command(subcommand)]
    command: Commands,
}

#[derive(Subcommand, Debug)]
enum Commands {
    /// Process a single image
    Process {
        /// Path to the image file (JPG, PNG, TIFF, DJVU converted)
        #[arg(short, long)]
        image: PathBuf,

        /// HTR Model to use (kurrent, suetterlin, polish, cyrillic, latin)
        #[arg(long, default_value = "kurrent")]
        model_name: String,

        /// Path to the ONNX/TorchScript model file
        #[arg(short, long)]
        model: Option<PathBuf>,

        /// Output format (json, text)
        #[arg(short, long, default_value = "json")]
        format: String,
    },
    /// Process a batch of images from a directory
    Batch {
        /// Input directory containing images
        #[arg(short, long)]
        input: PathBuf,

        /// Output directory for JSON results
        #[arg(short, long)]
        output: PathBuf,
    },
    /// Generate a dummy test image with lines
    Generate {
        #[arg(short, long, default_value = "scan_test.png")]
        output: PathBuf,
    },
    /// Process specific regions defined in a JSON file
    Regions {
        /// Path to the original image
        #[arg(short, long)]
        image: PathBuf,

        /// Path to the input JSON file containing bounding boxes
        #[arg(short, long)]
        json: PathBuf,

        /// Path to the output JSON file
        #[arg(short, long)]
        output: PathBuf,
    },
}

fn main() -> Result<()> {
    let args = Args::parse();

    match args.command {
        Commands::Generate { output } => {
            println!("Generating test image at {:?}", output);
            generate_test_image(&output)?;
        }
        Commands::Process {
            image: image_path,
            model_name,
            model: _,
            format: _,
        } => {
            // Parse model name to enum
            let htr_model = model_config::HtrModel::from_str(&model_name).unwrap_or_else(|| {
                eprintln!("⚠️ Unknown model '{}', using default 'kurrent'", model_name);
                model_config::HtrModel::default()
            });

            eprintln!("📚 Using HTR Model: {}", htr_model);
            process_single_image(&image_path, Some(htr_model))?;
        }
        Commands::Batch { input, output } => {
            println!("Batch processing started...");
            println!("Input directory: {:?}", input);
            println!("Output directory: {:?}", output);

            if !input.exists() {
                anyhow::bail!("Input directory does not exist: {:?}", input);
            }

            if !output.exists() {
                std::fs::create_dir_all(&output).context("Failed to create output directory")?;
            }

            let entries = std::fs::read_dir(&input).context("Failed to read input directory")?;
            let mut count = 0;

            for entry in entries {
                let entry = entry?;
                let path = entry.path();

                if path.is_file() {
                    if let Some(extension) = path.extension() {
                        let ext = extension.to_string_lossy().to_lowercase();
                        if ["jpg", "jpeg", "png", "tif", "tiff", "djvu"].contains(&ext.as_str()) {
                            let filename = path.file_stem().unwrap().to_string_lossy();
                            let output_file = output.join(format!("{}.json", filename));

                            if output_file.exists() {
                                println!("Skipping already processed file (JSON exists): {:?}", path);
                                continue;
                            }

                            println!("Processing file: {:?}", path);

                            match process_image_to_json(&path, None) {
                                Ok(json_content) => {
                                    std::fs::write(&output_file, json_content)
                                        .context("Failed to write output JSON")?;
                                    println!("Saved result to: {:?}", output_file);
                                    count += 1;
                                }
                                Err(e) => {
                                    eprintln!("Failed to process file {:?}: {}", path, e);
                                }
                            }
                        }
                    }
                }
            }
            println!("Batch processing complete. Processed {} files.", count);
            println!("Batch processing complete. Processed {} files.", count);
        }
        Commands::Regions {
            image,
            json,
            output,
        } => {
            println!("Processing regions from JSON...");
            process_regions(&image, &json, &output)?;
        }
    }

    Ok(())
}

fn process_single_image(image_path: &PathBuf, model: Option<model_config::HtrModel>) -> Result<()> {
    let output = process_image_to_json(image_path, model)?;
    println!("{}", output);
    Ok(())
}

#[derive(Debug, serde::Deserialize)]
#[allow(non_snake_case)]
struct InputAnnotation {
    entries: Vec<Entry>,
}

#[derive(Debug, serde::Deserialize)]
#[allow(non_snake_case)]
struct Entry {
    x: f64,
    y: f64,
    width: f64,
    height: f64,
    entryNumber: Option<i32>,
    transcription: Option<String>,
}

#[derive(Debug, serde::Serialize)]
struct OutputLine {
    bbox: [f64; 4],
    text: String,
    confidence: f64,
    orig_entry_id: Option<i32>,
    baseline: Option<Vec<[f64; 2]>>, // Array of [x, y] coordinates for the baseline
    polygon: Option<Vec<[f64; 2]>>,  // Array of [x, y] coordinates for the text polygon
    /// Deterministic word boxes (line-local coordinates, deskewed crop)
    #[serde(skip_serializing_if = "Vec::is_empty")]
    words: Vec<word_segmentation::WordBox>,
}

#[derive(Debug, serde::Serialize)]
struct OutputResult {
    lines: Vec<OutputLine>,
}

fn process_regions(image_path: &PathBuf, json_path: &PathBuf, output_path: &PathBuf) -> Result<()> {
    if !image_path.exists() {
        anyhow::bail!("Image file not found: {:?}", image_path);
    }
    if !json_path.exists() {
        anyhow::bail!("JSON file not found: {:?}", json_path);
    }

    // Load Image
    let img = image::open(image_path).context("Failed to open image")?;
    let (img_w, img_h) = img.dimensions();

    // Load JSON
    let json_content = std::fs::read_to_string(json_path).context("Failed to read JSON")?;
    let annotation: InputAnnotation =
        serde_json::from_str(&json_content).context("Failed to parse JSON")?;

    // Create temp directory for cropped regions
    let temp_dir = std::env::temp_dir().join("webtrees_htr_regions");
    std::fs::create_dir_all(&temp_dir).context("Failed to create temp directory")?;

    let mut temp_paths = Vec::new();
    let mut region_crops: Vec<image::DynamicImage> = Vec::new(); // kept in memory for word segmentation
    let mut entry_metadata: Vec<(
        Option<image::DynamicImage>,
        Option<[f64; 4]>,
        Option<i32>,
        Option<String>,
    )> = Vec::new();

    for (idx, entry) in annotation.entries.iter().enumerate() {
        // Validation of bbox
        let x = entry.x.max(0.0) as u32;
        let y = entry.y.max(0.0) as u32;
        let w = entry.width as u32;
        let h = entry.height as u32;

        if w == 0 || h == 0 {
            entry_metadata.push((None, None, entry.entryNumber, entry.transcription.clone()));
            continue;
        }

        // Ensure crop is within bounds
        let valid_w = w.min(img_w.saturating_sub(x));
        let valid_h = h.min(img_h.saturating_sub(y));

        if valid_w == 0 || valid_h == 0 {
            entry_metadata.push((None, None, entry.entryNumber, entry.transcription.clone()));
            continue;
        }

        // Crop region
        let region = img.view(x, y, valid_w, valid_h).to_image();

        // Save cropped region as temp image
        let temp_image = temp_dir.join(format!("region_{}.jpg", idx));
        region.save(&temp_image).context("Failed to save crop")?;

        temp_paths.push(temp_image);
        region_crops.push(image::DynamicImage::ImageRgba8(region.clone()));
        entry_metadata.push((
            Some(image::DynamicImage::ImageRgba8(region)),
            Some([entry.x, entry.y, entry.width, entry.height]),
            entry.entryNumber,
            entry.transcription.clone(),
        ));
    }

    eprintln!(
        "🚀 Starting batch HTR inference for {} regions...",
        temp_paths.len()
    );

    // Run batch HTR inference
    let htr_results = inference::transcribe_batch(&temp_paths, None, None)?;

    let mut results: Vec<OutputLine> = Vec::new();
    let mut htr_idx = 0;
    let mut crop_idx = 0;

    for (region_crop, bbox, entry_num, transcription) in entry_metadata {
        let mut text = format!("Erkannter Text für Eintrag #{}", entry_num.unwrap_or(0));
        let mut confidence = 0.5;

        if let Some(ref t) = transcription {
            if !t.trim().is_empty() {
                text = t.clone();
                confidence = 1.0;
            }
        } else if let Some(_) = region_crop {
            if let Some(result) = htr_results.get(htr_idx) {
                if result.success {
                    text = result.text.clone();
                    confidence = result.confidence as f64;
                }
                htr_idx += 1;
            }
        }

        if let Some(b) = bbox {
            // Generate baseline (horizontal line at ~80% of height)
            let baseline_y = b[1] + b[3] * 0.8;
            let baseline = vec![[b[0], baseline_y], [b[0] + b[2], baseline_y]];

            // Generate text polygon (simplified trapezoid for now)
            let polygon = vec![
                [b[0], b[1]],               // top-left
                [b[0] + b[2], b[1]],        // top-right
                [b[0] + b[2], b[1] + b[3]], // bottom-right
                [b[0], b[1] + b[3]],        // bottom-left
            ];

            // Word segmentation on the deskewed region crop
            // (deterministic column projection, no model involved)
            let mut words: Vec<word_segmentation::WordBox> = Vec::new();
            if region_crop.is_some() {
                if crop_idx < region_crops.len() {
                    let bin = preprocessor::preprocess_image(&region_crops[crop_idx]);
                    words = word_segmentation::segment_words(&bin, &text);
                }
                crop_idx += 1;
            }

            results.push(OutputLine {
                bbox: b,
                text,
                confidence,
                orig_entry_id: entry_num,
                baseline: Some(baseline),
                polygon: Some(polygon),
                words,
            });
        }
    }

    // Clean up temp images
    for path in temp_paths {
        let _ = std::fs::remove_file(path);
    }
    let _ = std::fs::remove_dir_all(&temp_dir);

    let output_json = OutputResult { lines: results };
    std::fs::write(output_path, serde_json::to_string_pretty(&output_json)?)?;

    println!("Saved region results to {:?}", output_path);
    Ok(())
}

/// Crops a line region from the image based on bounding box,
/// deskewed by the baseline angle (same transformation is used for
/// HTR inference AND for the training crops, so the model always sees
/// straightened lines).
fn crop_line_from_image(
    img: &image::DynamicImage,
    bbox: &[f64; 4],
    baseline: &[[f64; 2]],
) -> image::DynamicImage {
    let x = bbox[0].max(0.0) as u32;
    let y = bbox[1].max(0.0) as u32;
    let width = bbox[2].max(1.0) as u32;
    let height = bbox[3].max(1.0) as u32;

    // Clamp to image bounds
    let img_width = img.width();
    let img_height = img.height();

    let x = x.min(img_width.saturating_sub(1));
    let y = y.min(img_height.saturating_sub(1));
    let width = width.min(img_width - x);
    let height = height.min(img_height - y);

    let cropped = image::DynamicImage::ImageRgba8(image::imageops::crop_imm(img, x, y, width, height).to_image());

    // Deskew: rotate by the negative baseline angle so the line becomes horizontal
    let angle = deskew::baseline_angle(baseline);
    deskew::deskew_image(&cropped, angle)
}

fn process_image_to_json(
    image_path: &PathBuf,
    model: Option<model_config::HtrModel>,
) -> Result<String> {
    if !image_path.exists() {
        anyhow::bail!("Image file does not exist: {:?}", image_path);
    }

    // Load Image
    let img = image::open(image_path).context("Failed to open image file")?;

    // Preprocess Image
    let binarized = preprocessor::preprocess_image(&img);

    // Advanced Line Segmentation with baselines and polygons
    let line_info = preprocessor::segment_lines_detailed(&binarized);

    eprintln!("📊 Detected {} lines", line_info.len());

    // Create temp directory for HTR processing
    let temp_dir = std::env::temp_dir().join("htr_temp");
    std::fs::create_dir_all(&temp_dir).context("Failed to create temp directory")?;

    let mut temp_paths = Vec::new();
    // Deskewed binarized crops (kept in memory) for deterministic word segmentation
    let mut bin_crops: Vec<image::GrayImage> = Vec::new();

    // 1. Prepare all cropped images (deskewed by baseline angle)
    for (idx, info) in line_info.iter().enumerate() {
        let cropped = crop_line_from_image(&img, &info.bbox, &info.baseline);
        let temp_filename = format!("line_{}.png", idx);
        let temp_path = temp_dir.join(&temp_filename);
        cropped
            .save(&temp_path)
            .context("Failed to save temp image")?;
        temp_paths.push(temp_path);
        bin_crops.push(preprocessor::preprocess_image(&cropped));
    }

    eprintln!(
        "🚀 Starting batch HTR inference for {} lines...",
        temp_paths.len()
    );

    // 2. Run batch HTR inference
    let htr_results =
        inference::transcribe_batch(&temp_paths, model.as_ref().map(|m| m.to_identifier()), None)?;

    // 3. Clean up temp files
    for path in &temp_paths {
        let _ = std::fs::remove_file(path);
    }
    let _ = std::fs::remove_dir_all(&temp_dir);

    // 4. Combine results with line info + deterministic word segmentation.
    //    Words are computed on the SAME deskewed crop that was sent to HTR,
    //    so word boxes line up with the recognized text.
    let line_data: Vec<(
        String,
        f64,
        [f64; 4],
        Vec<[f64; 2]>,
        Vec<[f64; 2]>,
        Vec<word_segmentation::WordBox>,
    )> = line_info
        .iter()
        .zip(htr_results.iter())
        .zip(bin_crops.iter())
        .map(|((info, result), bin_crop)| {
            let words = word_segmentation::segment_words(bin_crop, &result.text);
            (
                result.text.clone(),
                result.confidence as f64,
                info.bbox,
                info.baseline.clone(),
                info.polygon.clone(),
                words,
            )
        })
        .collect();

    // Clean up temp directory
    let _ = std::fs::remove_dir_all(&temp_dir);

    eprintln!("✅ HTR processing complete!");

    // Group lines into entries based on entry numbers
    let grouped_output = entry_grouping::group_lines_to_entries(line_data);

    Ok(serde_json::to_string_pretty(&grouped_output)?)
}

fn generate_test_image(path: &PathBuf) -> Result<()> {
    let width = 800;
    let height = 1000;
    let mut img = ImageBuffer::new(width, height);

    // Fill with white
    for pixel in img.pixels_mut() {
        *pixel = Rgb([255u8, 255u8, 255u8]);
    }

    // Draw some black lines simulating text
    let line_height = 40;
    let gap = 20;
    let start_y = 100;

    for i in 0..10 {
        let y_pos = start_y + i * (line_height + gap);
        if y_pos + line_height >= height {
            break;
        }

        // Draw a simulated line of text (black rectangle for now)
        for y in y_pos..(y_pos + line_height) {
            for x in 100..700 {
                // Add some noise to make it realistic
                if rand::random::<f32>() > 0.1 {
                    img.put_pixel(x, y, Rgb([0u8, 0u8, 0u8]));
                }
            }
        }
    }

    img.save(path).context("Failed to save test image")?;
    println!("Created test image with 10 lines.");
    Ok(())
}
