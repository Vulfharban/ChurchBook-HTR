use image::GrayImage;

/// One recognized word with its bounding box in LINE-local coordinates.
///
/// Coordinates are relative to the line crop (x: 0..line_width,
/// y: 0..line_height). The PHP side adds the line bbox offset to
/// map them back onto the original page.
#[derive(Debug, Clone, serde::Serialize, serde::Deserialize)]
pub struct WordBox {
    pub x: f64,
    pub y: f64,
    pub width: f64,
    pub height: f64,
}

/// Deterministic word segmentation via vertical projection profile.
///
/// The binarized line image is scanned column by column; ink-free
/// column gaps wider than `min_gap` separate words. No ML model is
/// involved, so results are reproducible across inference and training.
///
/// # Arguments
/// * `line_img` - the (already deskewed) binarized line crop, black ink on white
/// * `text`     - the transcribed line text (split into tokens for count matching)
///
/// Returns one `WordBox` per detected ink group.
pub fn segment_words(line_img: &GrayImage, text: &str) -> Vec<WordBox> {
    let (width, height) = line_img.dimensions();
    if width == 0 || height == 0 {
        return Vec::new();
    }

    let width_us = width as usize;
    let height_us = height as usize;

    // 1. Vertical projection: ink count per column
    let mut projection = vec![0u64; width_us];
    for x in 0..width_us {
        let mut ink = 0u64;
        for y in 0..height_us {
            if line_img.get_pixel(x as u32, y as u32)[0] < 128 {
                ink += 1;
            }
        }
        projection[x] = ink;
    }

    // 2. Minimum word gap: adaptive (25% of median character stroke width)
    //    clamped to a sane range (3px .. 25px)
    let ink_columns = projection.iter().filter(|&&v| v > 0).count().max(1);
    let estimated_char_width = width_us as f64 / ink_columns as f64;
    let min_gap = (estimated_char_width * 0.25).clamp(3.0, 25.0) as usize;

    // 3. Find ink runs separated by gaps >= min_gap
    let mut runs: Vec<(usize, usize)> = Vec::new(); // (start_x, end_x) inclusive
    let mut in_ink = false;
    let mut run_start = 0usize;
    let mut gap = 0usize;

    for x in 0..width_us {
        if projection[x] > 0 {
            if !in_ink {
                in_ink = true;
                run_start = x;
            }
            gap = 0;
        } else if in_ink {
            gap += 1;
            if gap >= min_gap {
                // Close the run min_gap-1 pixels before the gap start
                let run_end = x.saturating_sub(gap - 1).max(run_start);
                runs.push((run_start, run_end));
                in_ink = false;
            }
        }
    }
    if in_ink {
        runs.push((run_start, width_us - 1));
    }

    // 4. Drop runs that are too narrow to be words (< 2px)
    runs.retain(|&(s, e)| (e - s + 1) >= 2);

    if runs.is_empty() {
        return Vec::new();
    }

    // 5. Vertical bounds per run (with 1px margin)
    let mut boxes = Vec::with_capacity(runs.len());
    for &(x0, x1) in &runs {
        let mut y_min = height_us;
        let mut y_max = 0usize;
        for x in x0..=x1 {
            for y in 0..height_us {
                if line_img.get_pixel(x as u32, y as u32)[0] < 128 {
                    y_min = y_min.min(y);
                    y_max = y_max.max(y);
                }
            }
        }
        if y_min >= height_us {
            continue;
        }
        let y0 = y_min.saturating_sub(1).min(height_us - 1);
        let y1 = (y_max + 1).min(height_us - 1);
        boxes.push(WordBox {
            x: x0 as f64,
            y: y0 as f64,
            width: (x1 - x0 + 1) as f64,
            height: (y1 - y0 + 1) as f64,
        });
    }

    // 6. Match detected boxes against the text token count.
    //    - Fewer boxes than tokens (e.g. tight words glued in ink): split
    //      the widest boxes proportionally until counts match (best effort).
    //    - More boxes than tokens (e.g. stray marks/noise): keep the
    //      largest boxes and drop the smallest.
    let tokens: Vec<&str> = text.split_whitespace().collect();
    boxes = align_boxes_to_tokens(boxes, &tokens);

    boxes
}

/// Best-effort alignment of detected ink runs with the token count of the
/// transcribed text (see `segment_words` step 6).
fn align_boxes_to_tokens(mut boxes: Vec<WordBox>, tokens: &[&str]) -> Vec<WordBox> {
    let target = tokens.len();
    if target == 0 {
        return boxes;
    }

    if boxes.len() > target {
        // Drop smallest boxes (noise, punctuation specks)
        boxes.sort_by(|a, b| b.width.partial_cmp(&a.width).unwrap_or(std::cmp::Ordering::Equal));
        boxes.truncate(target);
        // Restore original left-to-right order
        boxes.sort_by(|a, b| a.x.partial_cmp(&b.x).unwrap_or(std::cmp::Ordering::Equal));
        return boxes;
    }

    if boxes.len() < target {
        // Split widest boxes until counts match (each split in two halves,
        // weighted evenly; the text tokens carry the actual label anyway).
        let mut pass = 0;
        while boxes.len() < target && pass < 64 {
            pass += 1;
            // Find the widest box that is wide enough to be split meaningfully
            let mut widest = 0usize;
            let mut widest_w = f64::MIN;
            for (i, b) in boxes.iter().enumerate() {
                if b.width > widest_w {
                    widest = i;
                    widest_w = b.width;
                }
            }
            if widest_w < 6.0 {
                break; // nothing wide enough left
            }
            let b = boxes[widest].clone();
            let split_at = (b.width / 2.0) as u32;
            boxes[widest] = WordBox {
                x: b.x,
                y: b.y,
                width: split_at as f64,
                height: b.height,
            };
            boxes.insert(widest + 1, WordBox {
                x: b.x + split_at as f64,
                y: b.y,
                width: (b.width - split_at as f64).max(1.0),
                height: b.height,
            });
        }
    }

    boxes
}

#[cfg(test)]
mod tests {
    use super::*;
    use image::{GrayImage, ImageBuffer, Luma};

    fn make_line(w: u32, h: u32) -> GrayImage {
        ImageBuffer::from_fn(w, h, |_, _| Luma([255]))
    }

    #[test]
    fn two_blocks_produce_two_words() {
        let mut img = make_line(100, 20);
        // word 1: columns 10..29, word 2: columns 50..79
        for x in 10..30 {
            for y in 5..15 {
                img.put_pixel(x, y, Luma([0]));
            }
        }
        for x in 50..80 {
            for y in 5..15 {
                img.put_pixel(x, y, Luma([0]));
            }
        }
        let words = segment_words(&img, "Hans Meyer");
        assert_eq!(words.len(), 2);
        assert!(words[0].x < 15.0);
        assert!(words[1].x > 45.0);
    }

    #[test]
    fn empty_image_yields_no_words() {
        let img = make_line(50, 10);
        let words = segment_words(&img, "nichts");
        assert!(words.is_empty());
    }

    #[test]
    fn single_block_matches_single_token() {
        let mut img = make_line(60, 20);
        for x in 10..50 {
            for y in 5..15 {
                img.put_pixel(x, y, Luma([0]));
            }
        }
        let words = segment_words(&img, "Wasser");
        assert_eq!(words.len(), 1);
    }
}
