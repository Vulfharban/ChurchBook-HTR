<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * Fast, deterministic PHP-GD block segmenter for historical church books.
 *
 * Strategy (Stufe 1 + 2):
 * 1. For double pages (`double_lr` / `two_col`), analyzes LEFT and RIGHT half-pages
 *    independently using the user-confirmed `split_ratio`.
 * 2. Detects horizontal ink-density text lines AND horizontal divider rules.
 * 3. Groups consecutive text lines into entry blocks (e.g. individual baptisms),
 *    splitting on:
 *      - horizontal separator rules (> 42% row darkness)
 *      - vertical whitespace gaps (> 1.45 * median gap and >= 0.65 * median line height)
 *      - left-margin outdents (entry start hanging left, e.g. "d. 23.", "№ 1.")
 */
final class BlockSegmenter
{
    /**
     * @return array<int, array{side:string, x:float, y:float, w:float, h:float}>
     */
    public function detectBlocks(
        string $imagePath,
        string $layoutType = 'single',
        float $splitRatio = 0.5,
        float $marginLeft = 0.0,
        float $marginRight = 0.0
    ): array {
        if (!function_exists('imagecreatefromstring') || !is_file($imagePath)) {
            return [];
        }
        $raw = @file_get_contents($imagePath);
        if ($raw === false) {
            return [];
        }
        $im = @imagecreatefromstring($raw);
        if (!$im instanceof \GdImage) {
            return [];
        }

        $iw = imagesx($im);
        $ih = imagesy($im);
        if ($iw < 40 || $ih < 40) {
            imagedestroy($im);
            return [];
        }

        $split = max(0.15, min(0.85, $splitRatio));
        $mL = max(0.0, min(0.4, $marginLeft));
        $mR = max(0.0, min(0.4, $marginRight));

        $regions = [];
        if (in_array($layoutType, ['double_lr', 'two_col'], true)) {
            $regions[] = ['side' => 'left',  'x0' => $mL,    'x1' => max($mL + 0.05, $split - 0.01)];
            $regions[] = ['side' => 'right', 'x0' => min(0.95, $split + 0.01), 'x1' => max($split + 0.06, 1.0 - $mR)];
        } else {
            $regions[] = ['side' => 'full',  'x0' => $mL,    'x1' => max($mL + 0.05, 1.0 - $mR)];
        }

        $blocks = [];
        foreach ($regions as $reg) {
            $px0 = (int) floor($reg['x0'] * $iw);
            $px1 = (int) ceil($reg['x1'] * $iw);
            $rw = $px1 - $px0;
            if ($rw < 20) {
                continue;
            }
            $regionBlocks = $this->segmentRegion($im, $px0, $px1, $iw, $ih, (string) $reg['side']);
            $blocks = array_merge($blocks, $regionBlocks);
        }

        imagedestroy($im);
        return $blocks;
    }

    /**
     * @return array<int, array{side:string, x:float, y:float, w:float, h:float}>
     */
    private function segmentRegion(\GdImage $im, int $px0, int $px1, int $iw, int $ih, string $side): array
    {
        $rw = $px1 - $px0;
        $innerX0 = $px0 + (int) ($rw * 0.04);
        $innerX1 = $px1 - (int) ($rw * 0.04);
        $stepX = max(1, (int) floor(($innerX1 - $innerX0) / 220));
        $stepY = max(1, (int) floor($ih / 900));

        // 1) Row ink density & horizontal separator rules
        $sampledRows = [];
        $rowInk = [];
        $ruleYs = [];
        for ($y = (int) ($ih * 0.02); $y < (int) ($ih * 0.98); $y += $stepY) {
            $dark = 0;
            $samples = 0;
            $firstDarkX = -1;
            $darkRun = 0;
            $maxDarkRun = 0;

            for ($x = $innerX0; $x < $innerX1; $x += $stepX) {
                $rgb = imagecolorat($im, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $lum = ($r * 299 + $g * 587 + $b * 114) / 1000;
                if ($lum < 155) {
                    $dark++;
                    $darkRun++;
                    if ($darkRun > $maxDarkRun) {
                        $maxDarkRun = $darkRun;
                    }
                    if ($firstDarkX < 0) {
                        $firstDarkX = $x;
                    }
                } else {
                    $darkRun = 0;
                }
                $samples++;
            }

            $density = $samples > 0 ? ($dark / $samples) : 0.0;
            $runFrac = $samples > 0 ? ($maxDarkRun / $samples) : 0.0;
            $sampledRows[] = ['y' => $y, 'ink' => $density, 'firstX' => $firstDarkX];
            $rowInk[] = $density;

            // Long dark horizontal rule separating entries
            if ($density > 0.42 && $runFrac > 0.35) {
                $ruleYs[] = $y;
            }
        }

        $nRows = count($sampledRows);
        if ($nRows < 10) {
            return [];
        }

        // 2) Smooth ink profile
        $smooth = array_fill(0, $nRows, 0.0);
        for ($i = 0; $i < $nRows; $i++) {
            $sum = 0.0;
            $cnt = 0;
            for ($k = -2; $k <= 2; $k++) {
                $idx = $i + $k;
                if ($idx >= 0 && $idx < $nRows) {
                    $sum += $rowInk[$idx];
                    $cnt++;
                }
            }
            $smooth[$i] = $cnt > 0 ? ($sum / $cnt) : 0.0;
        }

        $maxVal = max($smooth) ?: 0.01;
        $meanVal = array_sum($smooth) / max(1, $nRows);
        $threshold = max($meanVal * 0.65, $maxVal * 0.16);
        $minLineH = max(4, (int) ($ih * 0.008));

        // 3) Extract text line bands
        $lines = [];
        $inBand = false;
        $startIdx = 0;
        for ($i = 0; $i < $nRows; $i++) {
            if ($smooth[$i] >= $threshold && !$inBand) {
                $inBand = true;
                $startIdx = $i;
            } elseif ($smooth[$i] < $threshold && $inBand) {
                $inBand = false;
                $y0 = $sampledRows[$startIdx]['y'];
                $y1 = $sampledRows[$i]['y'];
                if (($y1 - $y0) >= $minLineH) {
                    $leftEdges = [];
                    for ($j = $startIdx; $j < $i; $j++) {
                        if ($sampledRows[$j]['firstX'] >= 0) {
                            $leftEdges[] = $sampledRows[$j]['firstX'];
                        }
                    }
                    $lines[] = [
                        'y0' => $y0,
                        'y1' => $y1,
                        'h'  => $y1 - $y0,
                        'xL' => $leftEdges !== [] ? min($leftEdges) : $innerX0,
                    ];
                }
            }
        }
        if ($inBand) {
            $y0 = $sampledRows[$startIdx]['y'];
            $y1 = $sampledRows[$nRows - 1]['y'];
            if (($y1 - $y0) >= $minLineH) {
                $lines[] = ['y0' => $y0, 'y1' => $y1, 'h' => $y1 - $y0, 'xL' => $innerX0];
            }
        }

        if ($lines === []) {
            return [];
        }

        // 4) Median line height & median vertical gap
        $heights = array_column($lines, 'h');
        sort($heights);
        $medH = $heights[(int) floor(count($heights) / 2)] ?: 10;

        $gaps = [];
        for ($i = 1; $i < count($lines); $i++) {
            $g = max(0, $lines[$i]['y0'] - $lines[$i - 1]['y1']);
            if ($g > 0) {
                $gaps[] = $g;
            }
        }
        sort($gaps);
        $medGap = $gaps !== [] ? $gaps[(int) floor(count($gaps) / 2)] : (int) ($medH * 0.5);
        $gapSplitThreshold = max((int) ($medGap * 1.45), (int) ($medH * 0.65));
        $outdentThreshold = (int) ($rw * 0.045);

        // 5) Group lines into entry blocks
        $groups = [];
        $current = [$lines[0]];
        for ($i = 1; $i < count($lines); $i++) {
            $prev = $lines[$i - 1];
            $curr = $lines[$i];
            $gap = $curr['y0'] - $prev['y1'];

            $hasRuleBetween = false;
            foreach ($ruleYs as $ry) {
                if ($ry >= $prev['y0'] && $ry <= $curr['y1']) {
                    $hasRuleBetween = true;
                    break;
                }
            }
            $isGapBreak = $gap >= $gapSplitThreshold;
            $isOutdent = ($prev['xL'] - $curr['xL']) >= $outdentThreshold && $gap >= (int) ($medGap * 0.7);

            if ($hasRuleBetween || $isGapBreak || $isOutdent) {
                $groups[] = $current;
                $current = [$curr];
            } else {
                $current[] = $curr;
            }
        }
        $groups[] = $current;

        // 6) Convert groups to normalized full-page bounding boxes
        $out = [];
        $padY = max(4, (int) ($medH * 0.25));
        $xNorm = max(0.0, min(0.95, ($px0 + $rw * 0.02) / $iw));
        $wNorm = max(0.05, min(1.0 - $xNorm, ($rw * 0.96) / $iw));

        foreach ($groups as $grp) {
            $gy0 = max(0, $grp[0]['y0'] - $padY);
            $gy1 = min($ih, $grp[count($grp) - 1]['y1'] + $padY);
            $gh = $gy1 - $gy0;
            // Ignore tiny specks / stray single-dot noise
            if ($gh < max(16, (int) ($ih * 0.025))) {
                continue;
            }
            $yNorm = max(0.0, min(0.97, $gy0 / $ih));
            $hNorm = max(0.03, min(1.0 - $yNorm, $gh / $ih));
            $out[] = [
                'side' => $side,
                'x'    => round($xNorm, 4),
                'y'    => round($yNorm, 4),
                'w'    => round($wNorm, 4),
                'h'    => round($hNorm, 4),
            ];
        }

        return $out;
    }
}
