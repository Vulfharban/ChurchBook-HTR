use image::{DynamicImage, GrayImage};
use imageproc::contrast::adaptive_threshold;

/// Preprocesses the document image for HTR.
///
/// Steps:
/// 1. Convert to Grayscale.
/// 2. Apply Adaptive Thresholding (Binarization) to handle uneven lighting/stains.
/// 3. Invert if necessary (we want black text on white background usually, but models might vary).
pub fn preprocess_image(img: &DynamicImage) -> GrayImage {
    // 1. Convert to Grayscale & downscale if image is huge (>2500px) to prevent
    // integral_image u32 overflow in imageproc.
    let (width, height) = (img.width(), img.height());
    let max_dim = width.max(height);
    let gray = if max_dim > 2500 {
        let nwidth = (width as f64 * 2500.0 / max_dim as f64) as u32;
        let nheight = (height as f64 * 2500.0 / max_dim as f64) as u32;
        img.resize(nwidth, nheight, image::imageops::FilterType::Triangle).to_luma8()
    } else {
        img.to_luma8()
    };

    // 2. Adaptive Thresholding
    // Block radius: 20 (context size)
    adaptive_threshold(&gray, 20)
}

/// Simple Line Segmentation using Horizontal Projection Profile.
/// Returns a list of bounding boxes (y, height) for each detected line.
pub fn segment_lines(img: &GrayImage) -> Vec<(u32, u32)> {
    let (width, height) = img.dimensions();
    let mut projection = vec![0u64; height as usize];

    // Calculate horizontal projection profile
    // Count black pixels in each row (assuming text is black=0 and background is white=255)
    for y in 0..height {
        let mut black_pixels = 0;
        for x in 0..width {
            if img.get_pixel(x, y)[0] < 128 {
                black_pixels += 1;
            }
        }
        projection[y as usize] = black_pixels;
    }

    // Minimal smoothing to preserve tight separations (window=2)
    let mut smoothed = vec![0u64; height as usize];
    smoothed[0] = projection[0];
    for y in 1..(height as usize) {
        smoothed[y] = (projection[y - 1] + projection[y]) / 2;
    }

    // Calculate statistics for adaptive thresholding
    let max_projection = *smoothed.iter().max().unwrap_or(&1);
    let avg_projection: u64 = smoothed.iter().sum::<u64>() / height as u64;

    eprintln!(
        "📊 Projection stats: avg={}, max={}",
        avg_projection, max_projection
    );

    // Very low threshold to catch separation between tight lines
    // Use 15% of average projection OR 2% of width (whichever is lower)
    let rel_threshold = (avg_projection as f64 * 0.15) as u64;
    let abs_threshold = (width as f64 * 0.02) as u64;
    let separation_threshold = rel_threshold.min(abs_threshold);

    eprintln!("🎯 Separation threshold: {}", separation_threshold);

    // Find ALL local minima (even shallow ones)
    let mut minima = Vec::new();
    minima.push(0); // Start boundary

    for y in 1..(height - 1) as usize {
        let current = smoothed[y];
        let prev = smoothed[y - 1];
        let next = smoothed[y + 1];

        // Local minimum: lower than both neighbors OR very low value
        if (current < prev && current < next) || current < separation_threshold {
            minima.push(y);
        }
    }

    minima.push(height as usize - 1); // End boundary

    eprintln!(
        "🔍 Found {} minima (potential line separators)",
        minima.len()
    );

    // Merge minima that are too close (< 3 pixels)
    let mut merged_minima = vec![minima[0]];
    for &min in &minima[1..] {
        let last = *merged_minima.last().unwrap();
        if min - last > 3 {
            merged_minima.push(min);
        }
    }

    eprintln!("🔗 After merging: {} separators", merged_minima.len());

    // Convert minima to line boundaries
    let mut lines = Vec::new();
    for window in merged_minima.windows(2) {
        let start_y = window[0] as u32;
        let end_y = window[1] as u32;

        // Find peak content within this range
        let mut max_content = 0u64;
        for y in start_y..end_y {
            max_content = max_content.max(smoothed[y as usize]);
        }

        // Only keep regions with significant content
        // At least 10% of max projection OR 5% of width
        let min_content = ((max_projection as f64 * 0.10) as u64).max((width as f64 * 0.05) as u64);

        if max_content > min_content {
            let line_height = end_y - start_y;

            // Accept lines as small as 3 pixels (for very tight text)
            if line_height >= 3 {
                lines.push((start_y, line_height));
                eprintln!(
                    "  ✅ Line at y={}, height={}, max_content={}",
                    start_y, line_height, max_content
                );
            }
        }
    }

    eprintln!("📋 Total lines detected: {}", lines.len());

    lines
}

/// Detailed line information including baseline and polygon coordinates
#[derive(Debug, Clone)]
pub struct LineInfo {
    pub baseline: Vec<[f64; 2]>,
    pub polygon: Vec<[f64; 2]>,
    pub bbox: [f64; 4], // [x, y, width, height]
}

/// Detects a curved baseline by splitting the line image into segments
/// and calculating the visual center of mass (centroid) of ink pixels.
fn detect_curved_baseline(
    img: &GrayImage,
    x_start: u32,
    y_start: u32,
    width: u32,
    height: u32,
) -> Vec<[f64; 2]> {
    let num_segments = 10; // Split line into N vertical stripes
    let segment_width = (width as f64 / num_segments as f64).ceil() as u32;
    let mut points = Vec::new();

    // Iterate through segments
    for i in 0..num_segments {
        let seg_x_start = x_start + i * segment_width;
        // Ensure we don't go out of bounds
        let seg_x_end = (seg_x_start + segment_width).min(x_start + width);

        if seg_x_start >= seg_x_end {
            break;
        }

        let mut sum_y = 0u64;
        let mut count = 0u64;

        // Calculate vertical centroid of black pixels in this segment
        for x in seg_x_start..seg_x_end {
            if x >= img.width() {
                break;
            }
            for y in y_start..(y_start + height) {
                if y >= img.height() {
                    break;
                }

                // Assuming black text (< 128)
                if img.get_pixel(x, y)[0] < 128 {
                    sum_y += y as u64;
                    count += 1;
                }
            }
        }

        if count > 0 {
            let avg_y = sum_y as f64 / count as f64;
            // Baseline is typically at the bottom of the "body" of text.
            // Centroid is usually in the middle.
            // We approximate baseline by moving down from centroid by ~25% of line height.
            // But we must clamp it to the bottom of the bbox.
            let baseline_y_candidate = avg_y + (height as f64 * 0.25);
            let baseline_y = baseline_y_candidate.min((y_start + height) as f64);

            let center_x = (seg_x_start + seg_x_end) as f64 / 2.0;
            points.push([center_x, baseline_y]);
        }
    }

    // If we found too few points (e.g. empty line), fallback to straight line
    if points.len() < 2 {
        let y_bottom_80 = (y_start as f64) + (height as f64 * 0.8);
        return vec![
            [x_start as f64, y_bottom_80],
            [(x_start + width) as f64, y_bottom_80],
        ];
    }

    // Extend start and end to full width (extropolation)
    let first = points[0];
    let last = points[points.len() - 1];

    let mut final_points = Vec::new();

    // Add start point (same Y as first centroid, but at X=start)
    final_points.push([x_start as f64, first[1]]);

    // Add all calculated points
    final_points.extend(points);

    // Add end point
    final_points.push([(x_start + width) as f64, last[1]]);

    // Simple smoothing (Moving Average) to reduce jitter
    let mut smoothed_points = Vec::new();
    if final_points.len() >= 3 {
        smoothed_points.push(final_points[0]); // Keep start
        for i in 1..final_points.len() - 1 {
            let prev = final_points[i - 1];
            let curr = final_points[i];
            let next = final_points[i + 1];

            // Average Y
            let new_y = (prev[1] + curr[1] + next[1]) / 3.0;
            smoothed_points.push([curr[0], new_y]);
        }
        smoothed_points.push(final_points[final_points.len() - 1]); // Keep end
        final_points = smoothed_points;
    }

    final_points
}

/// Advanced Line Segmentation with baseline and polygon extraction.
/// Returns detailed line information for each detected text line.
pub fn segment_lines_detailed(img: &GrayImage) -> Vec<LineInfo> {
    let (width, _height) = img.dimensions();
    let basic_lines = segment_lines(img);

    basic_lines
        .iter()
        .map(|(y, h)| {
            let y_f = *y as f64;
            let h_f = *h as f64;
            let width_f = width as f64;

            // Find actual text bounds horizontally by scanning for black pixels
            let mut x_min = width;
            let mut x_max = 0;

            for scan_y in *y..(*y + h) {
                for x in 0..width {
                    if img.get_pixel(x, scan_y)[0] < 128 {
                        x_min = x_min.min(x);
                        x_max = x_max.max(x);
                    }
                }
            }

            // Expand bounds slightly (5% margin)
            let margin = (width_f * 0.05) as u32;
            x_min = x_min.saturating_sub(margin);
            x_max = (x_max + margin).min(width - 1);

            let x_f = x_min as f64;
            let w_f = (x_max - x_min) as f64;

            // Phase 7: Curved Baseline Detection
            // Instead of a static straight line, we calculate it based on pixel density
            let baseline = detect_curved_baseline(img, x_min, *y, x_max - x_min, *h);

            // Polygon as a quadrilateral around the text
            let polygon = vec![
                [x_f, y_f],             // top-left
                [x_f + w_f, y_f],       // top-right
                [x_f + w_f, y_f + h_f], // bottom-right
                [x_f, y_f + h_f],       // bottom-left
            ];

            LineInfo {
                baseline,
                polygon,
                bbox: [x_f, y_f, w_f, h_f],
            }
        })
        .collect()
}
