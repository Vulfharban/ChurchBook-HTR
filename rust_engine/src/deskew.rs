use image::{DynamicImage, RgbImage};

/// Minimum absolute angle (degrees) below which no deskew is applied.
/// This threshold must stay in sync with the PHP side (LineCorrectionService).
pub const DESKEW_THRESHOLD_DEG: f64 = 0.3;

/// Least-squares fit of a straight line through the baseline points.
/// Returns the angle in degrees (negative = line rises to the right,
/// because image Y grows downwards).
pub fn baseline_angle(baseline: &[[f64; 2]]) -> f64 {
    if baseline.len() < 2 {
        return 0.0;
    }
    let n = baseline.len() as f64;
    let sum_x: f64 = baseline.iter().map(|p| p[0]).sum();
    let sum_y: f64 = baseline.iter().map(|p| p[1]).sum();
    let sum_xx: f64 = baseline.iter().map(|p| p[0] * p[0]).sum();
    let sum_xy: f64 = baseline.iter().map(|p| p[0] * p[1]).sum();
    let denom = n * sum_xx - sum_x * sum_x;
    if denom.abs() < 1e-9 {
        return 0.0;
    }
    let slope = (n * sum_xy - sum_x * sum_y) / denom;
    slope.atan().to_degrees()
}

/// Deskews an image by rotating it by `-angle` around the top-left corner,
/// expands the canvas so no content is clipped, fills the background with
/// white and auto-crops to the ink bounding box.
///
/// The rotation is deterministic (bilinear sampling), so the exact same
/// output is produced during inference and for training crops.
pub fn deskew_image(img: &DynamicImage, angle: f64) -> DynamicImage {
    if angle.abs() < DESKEW_THRESHOLD_DEG {
        return img.clone();
    }

    let src = img.to_rgb8();
    let (w, h) = src.dimensions();
    if w == 0 || h == 0 {
        return img.clone();
    }

    // Rotate by the NEGATED baseline angle so the line becomes horizontal:
    // content is mapped d = R_cw(-a) * s, hence s = R_cw(a) * d.
    // (With the plain angle the tilt would be doubled, not cancelled.)
    let rad = (-angle).to_radians();
    let cos = rad.cos();
    let sin = rad.sin();

    // Expanded canvas (with safety margin) so the rotated content fits
    let margin = (cos.abs() * h as f64 + sin.abs() * w as f64).max(4.0) as u32;
    let w2 = w + 2 * margin;
    let h2 = h + 2 * margin;

    let mut out = RgbImage::from_pixel(w2, h2, image::Rgb([255, 255, 255]));

    for dy in 0..h2 {
        for dx in 0..w2 {
            // Destination pixel is offset by the margin; rotate back by +angle
            // to find the source coordinate (image coords: Y down).
            let px = dx as f64 - margin as f64;
            let py = dy as f64 - margin as f64;
            let sx = px * cos + py * sin;
            let sy = -px * sin + py * cos;
            let rgb = sample_bilinear(&src, sx, sy);
            out.put_pixel(dx as u32, dy as u32, image::Rgb(rgb));
        }
    }

    // Auto-crop to the ink bounding box (whitespace normalizes crop sizes)
    let (min_x, max_x, min_y, max_y) = ink_bounds(&out);
    if min_x.is_some() {
        let (mx0, mx1, my0, my1) = (min_x.unwrap(), max_x.unwrap(), min_y.unwrap(), max_y.unwrap());
        let crop_w = (mx1 - mx0 + 1).min(w2);
        let crop_h = (my1 - my0 + 1).min(h2);
        let cropped = image::imageops::crop_imm(&out, mx0, my0, crop_w, crop_h).to_image();
        DynamicImage::ImageRgb8(cropped)
    } else {
        // Empty image (no ink): return a 1x1 white pixel
        let blank = RgbImage::from_pixel(1, 1, image::Rgb([255, 255, 255]));
        DynamicImage::ImageRgb8(blank)
    }
}

/// Bilinear sample of the source image at (x, y). White if out of bounds.
fn sample_bilinear(src: &RgbImage, x: f64, y: f64) -> [u8; 3] {
    let (w, h) = src.dimensions();
    if x < -0.5 || y < -0.5 || x >= w as f64 - 0.5 || y >= h as f64 - 0.5 {
        return [255, 255, 255];
    }
    let x0 = x.floor() as u32;
    let y0 = y.floor() as u32;
    let x1 = (x0 + 1).min(w - 1);
    let y1 = (y0 + 1).min(h - 1);
    let fx = (x - x0 as f64).clamp(0.0, 1.0);
    let fy = (y - y0 as f64).clamp(0.0, 1.0);

    let p00 = src.get_pixel(x0, y0);
    let p10 = src.get_pixel(x1, y0);
    let p01 = src.get_pixel(x0, y1);
    let p11 = src.get_pixel(x1, y1);

    let mut rgb = [0u8; 3];
    for c in 0..3 {
        let top = p00[c] as f64 * (1.0 - fx) + p10[c] as f64 * fx;
        let bot = p01[c] as f64 * (1.0 - fx) + p11[c] as f64 * fx;
        rgb[c] = (top * (1.0 - fy) + bot * fy).round().clamp(0.0, 255.0) as u8;
    }
    rgb
}

/// Bounding box of non-white pixels: (min_x, max_x, min_y, max_y).
fn ink_bounds(img: &RgbImage) -> (Option<u32>, Option<u32>, Option<u32>, Option<u32>) {
    let (w, h) = img.dimensions();
    let mut min_x = w;
    let mut max_x = 0u32;
    let mut min_y = h;
    let mut max_y = 0u32;
    for y in 0..h {
        for x in 0..w {
            let p = img.get_pixel(x, y);
            if p[0] < 245 || p[1] < 245 || p[2] < 245 {
                min_x = min_x.min(x);
                max_x = max_x.max(x);
                min_y = min_y.min(y);
                max_y = max_y.max(y);
            }
        }
    }
    if min_x >= w || min_y >= h {
        (None, None, None, None)
    } else {
        (Some(min_x), Some(max_x), Some(min_y), Some(max_y))
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn angle_of_flat_baseline_is_zero() {
        let baseline = vec![[0.0, 10.0], [100.0, 10.0], [200.0, 10.0]];
        assert!((baseline_angle(&baseline)).abs() < 0.01);
    }

    #[test]
    fn angle_of_rising_baseline_is_negative() {
        // Y decreases to the right -> rising line -> negative angle
        let baseline = vec![[0.0, 20.0], [100.0, 15.0], [200.0, 10.0]];
        let angle = baseline_angle(&baseline);
        assert!(angle < -1.0 && angle > -10.0);
    }

    #[test]
    fn deskew_small_angle_returns_same_image() {
        let img = RgbImage::from_pixel(10, 5, image::Rgb([0, 0, 0]));
        let dyn_img = DynamicImage::ImageRgb8(img);
        let out = deskew_image(&dyn_img, 0.1);
        assert_eq!(out.width(), 10);
        assert_eq!(out.height(), 5);
    }

    #[test]
    fn deskew_levels_a_falling_line() {
        // Regression test: a line falling to the right (positive baseline
        // angle in image coords, Y down) must be rotated to horizontal.
        // Before the sign fix the tilt was DOUBLED instead of cancelled.
        let w = 200;
        let h = 50;
        let mut img = RgbImage::from_pixel(w, h, image::Rgb([255, 255, 255]));
        // Thick line from (20, 20) to (180, 40): fall 20 over run 160
        for i in 0..=160 {
            let x = 20 + i;
            let y = (20.0 + i as f64 * (20.0 / 160.0)) as u32;
            for t in 0..4 {
                if y + t < h {
                    img.put_pixel(x, y + t, image::Rgb([0, 0, 0]));
                }
            }
        }
        // Ink bounds before deskew: the line spans ~20px vertically
        let (bmin_y, bmax_y) = {
            let mut min_y = h;
            let mut max_y = 0;
            for y in 0..h {
                for x in 0..w {
                    let p = img.get_pixel(x, y);
                    if p[0] < 245 {
                        min_y = min_y.min(y);
                        max_y = max_y.max(y);
                    }
                }
            }
            (min_y, max_y)
        };
        assert!(bmax_y - bmin_y >= 15, "precondition: line is tilted");

        let dyn_img = DynamicImage::ImageRgb8(img);
        let angle = f64::atan(20.0_f64 / 160.0_f64) * 180.0_f64 / std::f64::consts::PI;
        let out = deskew_image(&dyn_img, angle).to_rgb8();

        // After deskew the ink must be nearly horizontal: bounding box
        // height close to the line thickness (4px), far below the 20px span.
        let (min_y, max_y) = {
            let (ow, oh) = (out.width(), out.height());
            let mut min_y = oh;
            let mut max_y = 0;
            for y in 0..oh {
                for x in 0..ow {
                    let p = out.get_pixel(x, y);
                    if p[0] < 245 {
                        min_y = min_y.min(y);
                        max_y = max_y.max(y);
                    }
                }
            }
            (min_y, max_y)
        };
        let span = max_y - min_y;
        assert!(span < 12, "deskewed line must be near-horizontal, got span {span}px");
    }
}

