<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * Fast, deterministic PHP-GD block segmenter for historical church books.
 *
 * Optimized for high-resolution aged/white scans (e.g. 8000x5800 px):
 * 1. For double pages (`double_lr` / `two_col`), analyzes LEFT and RIGHT half-pages
 *    independently using `split_ratio`, avoiding the book spine shadow.
 * 2. Estimates paper background luminance per half-page (75th percentile) instead
 *    of a hardcoded brightness cutoff.
 * 3. Ignores solid-black scanner borders & cover edges (row ink > 0.72) and uses
 *    a robust percentile threshold (p25/p90) instead of max(), so faint Kurrent
 *    lines are never drowned out by dark edges.
 * 4. Groups consecutive text lines into entry blocks (e.g. individual baptisms),
 *    splitting on horizontal divider rules, vertical whitespace gaps, and
 *    left-margin outdents (e.g. "d. 23.", "№ 1.").
 * 5. PHP 8.5 clean (no deprecated imagedestroy()).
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
        float $marginRight = 0.0,
        ?float $targetBlockH = null
    ): array {
        if (!function_exists('imagecreatefromstring') || !is_file($imagePath)) {
            return [];
        }
        $raw = @file_get_contents($imagePath);
        if ($raw === false) {
            return [];
        }
        $im = @imagecreatefromstring($raw);
        unset($raw);
        if (!$im instanceof \GdImage) {
            return [];
        }

        $iw = imagesx($im);
        $ih = imagesy($im);
        if ($iw < 40 || $ih < 40) {
            unset($im);
            return [];
        }

        $split = max(0.15, min(0.85, $splitRatio));
        $mL = max(0.0, min(0.4, $marginLeft));
        $mR = max(0.0, min(0.4, $marginRight));

        $regions = [];
        if ($layoutType === 'double_lr') {
            $regions[] = ['side' => 'left',  'x0' => $mL, 'x1' => max($mL + 0.05, $split - 0.015)];
            $regions[] = ['side' => 'right', 'x0' => min(0.95, $split + 0.015), 'x1' => max($split + 0.06, 1.0 - $mR)];
        } elseif ($layoutType === 'two_col') {
            // Double page with 2 columns per page (4 columns total)
            $lEnd = max($mL + 0.10, $split - 0.015);
            $lMid = ($mL + $lEnd) / 2.0;
            $rStart = min(0.90, $split + 0.015);
            $rEnd = max($rStart + 0.10, 1.0 - $mR);
            $rMid = ($rStart + $rEnd) / 2.0;
            $regions[] = ['side' => 'left',  'x0' => $mL,           'x1' => $lMid - 0.005];
            $regions[] = ['side' => 'left',  'x0' => $lMid + 0.005, 'x1' => $lEnd];
            $regions[] = ['side' => 'right', 'x0' => $rStart,       'x1' => $rMid - 0.005];
            $regions[] = ['side' => 'right', 'x0' => $rMid + 0.005, 'x1' => $rEnd];
        } elseif ($layoutType === 'blocks') {
            // Auto-detect vertical column gutters for tabular forms / free block grids
            $cols = $this->detectVerticalColumns($im, $iw, $ih, $mL, 1.0 - $mR);
            foreach ($cols as [$cx0, $cx1]) {
                $side = (($cx0 + $cx1) / 2.0) < $split ? 'left' : 'right';
                if (count($cols) === 1) {
                    $side = 'full';
                }
                $regions[] = ['side' => $side, 'x0' => $cx0, 'x1' => $cx1];
            }
        } else {
            $regions[] = ['side' => 'full',  'x0' => $mL, 'x1' => max($mL + 0.05, 1.0 - $mR)];
        }

        $blocks = [];
        foreach ($regions as $reg) {
            $px0 = (int) floor($reg['x0'] * $iw);
            $px1 = (int) ceil($reg['x1'] * $iw);
            $rw = $px1 - $px0;
            if ($rw < 20) {
                continue;
            }
            $regionBlocks = $this->segmentRegion($im, $px0, $px1, $iw, $ih, (string) $reg['side'], $targetBlockH);
            $blocks = array_merge($blocks, $regionBlocks);
        }

        unset($im);
        return $blocks;
    }

    /**
     * Detects vertical whitespace column gutters inside [$x0Norm, $x1Norm] using vertical ink projection.
     * Falls back to the single input range if no clear column separator is found.
     *
     * @return array<int, array{0:float, 1:float}>
     */
    private function detectVerticalColumns(\GdImage $im, int $iw, int $ih, float $x0Norm, float $x1Norm): array
    {
        $px0 = max(0, (int) floor($x0Norm * $iw));
        $px1 = min($iw - 1, (int) ceil($x1Norm * $iw));
        $rw = $px1 - $px0;
        if ($rw < 80) {
            return [[$x0Norm, $x1Norm]];
        }

        $y0 = (int) ($ih * 0.08);
        $y1 = (int) ($ih * 0.92);
        $stepY = max(1, (int) floor(($y1 - $y0) / 220));
        $stepX = max(1, (int) floor($rw / 240));

        // Estimate background luminance
        $bgSamples = [];
        for ($y = $y0; $y < $y1; $y += max($stepY, (int) floor(($y1 - $y0) / 30))) {
            for ($x = $px0; $x <= $px1; $x += max($stepX, (int) floor($rw / 30))) {
                $rgb = imagecolorat($im, $x, $y);
                $bgSamples[] = (int) (((($rgb >> 16) & 0xFF) * 299 + (($rgb >> 8) & 0xFF) * 587 + ($rgb & 0xFF) * 114) / 1000);
            }
        }
        sort($bgSamples);
        $bgLum = $bgSamples !== [] ? $bgSamples[(int) floor(count($bgSamples) * 0.75)] : 220;
        $inkCutoff = max(90, min(195, (int) round($bgLum * 0.74)));

        $colInk = [];
        $colXs = [];
        for ($x = $px0; $x <= $px1; $x += $stepX) {
            $dark = 0;
            $samples = 0;
            for ($y = $y0; $y < $y1; $y += $stepY) {
                $rgb = imagecolorat($im, $x, $y);
                $lum = ((($rgb >> 16) & 0xFF) * 299 + (($rgb >> 8) & 0xFF) * 587 + ($rgb & 0xFF) * 114) / 1000;
                if ($lum < $inkCutoff) {
                    $dark++;
                }
                $samples++;
            }
            $density = $samples > 0 ? ($dark / $samples) : 0.0;
            // Suppress solid-black vertical scanner borders so they never skew p85 or form fake columns
            $colInk[] = $density > 0.72 ? 0.0 : $density;
            $colXs[] = $x;
        }

        $nCols = count($colInk);
        if ($nCols < 20) {
            return [[$x0Norm, $x1Norm]];
        }
        $sorted = $colInk;
        sort($sorted);
        $p15 = $sorted[(int) floor($nCols * 0.15)];
        $p85 = $sorted[(int) floor($nCols * 0.85)];
        $gutterThr = $p15 + max(0.012, ($p85 - $p15) * 0.18);
        $minGutterSteps = max(3, (int) round($nCols * 0.018));

        $ranges = [];
        $inInk = false;
        $startX = $px0;
        $gutterLen = 0;
        $gutterStartX = $px0;
        for ($i = 0; $i < $nCols; $i++) {
            if ($colInk[$i] > $gutterThr) {
                if (!$inInk) {
                    $inInk = true;
                    $startX = $colXs[$i];
                }
                $gutterLen = 0;
            } elseif ($inInk) {
                if ($gutterLen === 0) {
                    $gutterStartX = $colXs[$i];
                }
                $gutterLen++;
                if ($gutterLen >= $minGutterSteps) {
                    $endX = $gutterStartX;
                    if (($endX - $startX) >= ($rw * 0.12)) {
                        $ranges[] = [round($startX / $iw, 4), round($endX / $iw, 4)];
                    }
                    $inInk = false;
                    $gutterLen = 0;
                }
            }
        }
        if ($inInk && ($px1 - $startX) >= ($rw * 0.12)) {
            $ranges[] = [round($startX / $iw, 4), round($px1 / $iw, 4)];
        }

        return ($ranges !== [] && count($ranges) <= 6) ? $ranges : [[$x0Norm, $x1Norm]];
    }

    /**
     * @return array<int, array{side:string, x:float, y:float, w:float, h:float}>
     */
    private function segmentRegion(\GdImage $im, int $px0, int $px1, int $iw, int $ih, string $side, ?float $targetBlockH = null): array
    {
        $rw = $px1 - $px0;
        // Trim slightly inward to avoid outer scanner borders & inner book spine shadow
        $innerX0 = $px0 + (int) ($rw * 0.07);
        $innerX1 = $px1 - (int) ($rw * 0.07);
        $yStart = (int) ($ih * 0.05);
        $yEnd = (int) ($ih * 0.94);

        $stepX = max(1, (int) floor(($innerX1 - $innerX0) / 220));
        $stepY = max(1, (int) floor(($yEnd - $yStart) / 700));

        // 1) Adaptive paper background luminance (75th percentile of interior samples)
        $bgSamples = [];
        $bgStepY = max($stepY, (int) floor(($yEnd - $yStart) / 45));
        $bgStepX = max($stepX, (int) floor(($innerX1 - $innerX0) / 40));
        for ($y = $yStart; $y < $yEnd; $y += $bgStepY) {
            for ($x = $innerX0; $x < $innerX1; $x += $bgStepX) {
                $rgb = imagecolorat($im, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $bgSamples[] = (int) (($r * 299 + $g * 587 + $b * 114) / 1000);
            }
        }
        sort($bgSamples);
        $bgLum = $bgSamples !== [] ? $bgSamples[(int) floor(count($bgSamples) * 0.75)] : 220;
        // Ink must be noticeably darker than paper background
        $inkCutoff = max(90, min(195, (int) round($bgLum * 0.74)));

        // 2) Row ink density, left/right ink edges, and horizontal divider rules
        $sampledRows = [];
        $rowInk = [];
        $ruleYs = [];
        for ($y = $yStart; $y < $yEnd; $y += $stepY) {
            $dark = 0;
            $samples = 0;
            $firstDarkX = -1;
            $lastDarkX = -1;
            $darkRun = 0;
            $maxDarkRun = 0;

            for ($x = $innerX0; $x < $innerX1; $x += $stepX) {
                $rgb = imagecolorat($im, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $lum = ($r * 299 + $g * 587 + $b * 114) / 1000;
                if ($lum < $inkCutoff) {
                    $dark++;
                    $darkRun++;
                    if ($darkRun > $maxDarkRun) {
                        $maxDarkRun = $darkRun;
                    }
                    if ($firstDarkX < 0) {
                        $firstDarkX = $x;
                    }
                    $lastDarkX = $x;
                } else {
                    $darkRun = 0;
                }
                $samples++;
            }

            $density = $samples > 0 ? ($dark / $samples) : 0.0;
            $runFrac = $samples > 0 ? ($maxDarkRun / $samples) : 0.0;
            // Suppress solid-black scanner border / cover rows
            $isBorder = $density > 0.72;
            $effectiveInk = $isBorder ? 0.0 : $density;

            $sampledRows[] = [
                'y'      => $y,
                'ink'    => $effectiveInk,
                'firstX' => $isBorder ? -1 : $firstDarkX,
                'lastX'  => $isBorder ? -1 : $lastDarkX,
            ];
            $rowInk[] = $effectiveInk;

            // Horizontal divider rule between entries (not top/bottom scanner edge)
            if (!$isBorder && $density >= 0.36 && $runFrac >= 0.30 && $y > ($ih * 0.08) && $y < ($ih * 0.91)) {
                $ruleYs[] = $y;
            }
        }

        $nRows = count($sampledRows);
        if ($nRows < 10) {
            return [];
        }

        // 3) Smooth ink profile vertically (small window keeps narrow gaps sharp)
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

        // Robust percentile threshold (immune to dark outliers & scanner borders)
        $sortedSmooth = $smooth;
        sort($sortedSmooth);
        $p25 = $sortedSmooth[(int) floor($nRows * 0.25)];
        $p90 = $sortedSmooth[(int) floor($nRows * 0.90)];
        $spread = max(0.0, $p90 - $p25);
        if ($p90 < 0.025) {
            return []; // Blank / nearly empty page
        }
        $threshold = max(0.016, min(0.12, $p25 + $spread * 0.16));
        $minLineH = max(4, (int) ($ih * 0.006));

        // 4) Extract text line bands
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
                    $lines[] = $this->buildLineInfo($sampledRows, $startIdx, $i, $innerX0, $innerX1, $y0, $y1);
                }
            }
        }
        if ($inBand) {
            $y0 = $sampledRows[$startIdx]['y'];
            $y1 = $sampledRows[$nRows - 1]['y'];
            if (($y1 - $y0) >= $minLineH) {
                $lines[] = $this->buildLineInfo($sampledRows, $startIdx, $nRows - 1, $innerX0, $innerX1, $y0, $y1);
            }
        }

        if ($lines === []) {
            return [];
        }

        // 5) Compute median line height & median vertical gap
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
        $gapSplitThreshold = max((int) ($medGap * 1.15), (int) ($medH * 0.35));
        $outdentThreshold = max(6, (int) ($rw * 0.020));
        $strongOutdentThreshold = max(12, (int) ($rw * 0.035));

        // 6) Group consecutive lines into entry blocks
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
            // On dense church book pages, new entries often start with a slight left-margin outdent
            // (e.g. "d. 9. April") even without a large blank vertical gap.
            $deltaLeft = $prev['xL'] - $curr['xL'];
            $isOutdent = ($deltaLeft >= $outdentThreshold && $gap >= (int) ($medGap * 0.20))
                || ($deltaLeft >= $strongOutdentThreshold);

            if ($hasRuleBetween || $isGapBreak || $isOutdent) {
                $groups[] = $current;
                $current = [$curr];
            } else {
                $current[] = $curr;
            }
        }
        $groups[] = $current;

        // 7) Convert groups to normalized full-page bounding boxes with tight horizontal trim
        $out = [];
        $padY = max(2, (int) ($medH * 0.10));
        $padX = max(6, (int) ($rw * 0.015));
        $minBlockH = max(12, (int) ($ih * 0.014));

        $rawBoxes = [];
        foreach ($groups as $idx => $grp) {
            $baseY0 = $grp[0]['y0'];
            $baseY1 = $grp[count($grp) - 1]['y1'];
            // Clamp padding to half the gap to neighbors so adjacent blocks never overlap needlessly
            $prevY1 = $idx > 0 ? $groups[$idx - 1][count($groups[$idx - 1]) - 1]['y1'] : 0;
            $nextY0 = $idx < count($groups) - 1 ? $groups[$idx + 1][0]['y0'] : $ih;
            $topPad = $idx > 0 ? min($padY, max(0, (int) floor(($baseY0 - $prevY1) / 2))) : $padY;
            $botPad = $idx < count($groups) - 1 ? min($padY, max(0, (int) floor(($nextY0 - $baseY1) / 2))) : $padY;

            $gy0 = max(0, $baseY0 - $topPad);
            $gy1 = min($ih, $baseY1 + $botPad);
            $gh = $gy1 - $gy0;
            if ($gh < $minBlockH) {
                continue;
            }
            $rawBoxes[] = ['grp' => $grp, 'gy0' => $gy0, 'gy1' => $gy1, 'gh' => $gh];
        }

        foreach ($rawBoxes as $rb) {
            $grp = $rb['grp'];
            $gy0 = $rb['gy0'];
            $gh = $rb['gh'];

            $gx0 = max($px0, min(array_column($grp, 'xL')) - $padX);
            $gx1 = min($px1, max(array_column($grp, 'xR')) + $padX);
            if (($gx1 - $gx0) < ($rw * 0.25)) {
                // Ensure narrow single-word glitches don't produce unusable slivers
                $gx0 = $px0 + (int) ($rw * 0.04);
                $gx1 = $px1 - (int) ($rw * 0.04);
            }

            $xNorm = max(0.0, min(0.95, $gx0 / $iw));
            $yNorm = max(0.0, min(0.97, $gy0 / $ih));
            $wNorm = max(0.05, min(1.0 - $xNorm, ($gx1 - $gx0) / $iw));
            $hNorm = max(0.03, min(1.0 - $yNorm, $gh / $ih));

            $out[] = [
                'side' => $side,
                'x'    => round($xNorm, 4),
                'y'    => round($yNorm, 4),
                'w'    => round($wNorm, 4),
                'h'    => round($hNorm, 4),
            ];
        }

        // 8) Optional calibration using manual/existing blocks' median height:
        //    split any merged block taller than 1.55 * targetBlockH at the lowest-ink row valley.
        if ($targetBlockH !== null && $targetBlockH >= 0.015 && $targetBlockH <= 0.25 && $out !== []) {
            $splitOut = [];
            foreach ($out as $blk) {
                if ($blk['h'] > $targetBlockH * 1.55) {
                    $sub = $this->splitTallBlockByInkValley($im, $iw, $ih, $blk, $targetBlockH, $inkCutoff);
                    foreach ($sub as $sb) {
                        $splitOut[] = $sb;
                    }
                } else {
                    $splitOut[] = $blk;
                }
            }
            $out = $splitOut;
        }

        return $out;
    }

    /**
     * Splits a tall merged entry block at the cleanest horizontal ink valley near multiples of $targetBlockH.
     *
     * @param array{side:string, x:float, y:float, w:float, h:float} $blk
     * @return array<int, array{side:string, x:float, y:float, w:float, h:float}>
     */
    private function splitTallBlockByInkValley(
        \GdImage $im,
        int $iw,
        int $ih,
        array $blk,
        float $targetBlockH,
        int $inkCutoff
    ): array {
        $bx0 = max(0, (int) floor($blk['x'] * $iw));
        $bx1 = min($iw - 1, (int) ceil(($blk['x'] + $blk['w']) * $iw));
        $by0 = max(0, (int) floor($blk['y'] * $ih));
        $by1 = min($ih - 1, (int) ceil(($blk['y'] + $blk['h']) * $ih));
        $bh = $by1 - $by0;
        $targetPx = max(12, (int) round($targetBlockH * $ih));
        if ($bh <= (int) round($targetPx * 1.55) || ($bx1 - $bx0) < 20) {
            return [$blk];
        }

        $stepX = max(1, (int) floor(($bx1 - $bx0) / 180));
        $ink = array_fill(0, $bh, 0.0);
        for ($ry = 0; $ry < $bh; $ry++) {
            $y = $by0 + $ry;
            $dark = 0;
            $samples = 0;
            for ($x = $bx0; $x <= $bx1; $x += $stepX) {
                $rgb = imagecolorat($im, $x, $y);
                $lum = ((($rgb >> 16) & 0xFF) * 299 + (($rgb >> 8) & 0xFF) * 587 + ($rgb & 0xFF) * 114) / 1000;
                if ($lum < $inkCutoff) {
                    $dark++;
                }
                $samples++;
            }
            $ink[$ry] = $samples > 0 ? ($dark / $samples) : 0.0;
        }

        $cuts = [0];
        $cur = 0;
        while (($bh - $cur) > (int) round($targetPx * 1.55)) {
            $winStart = min($bh - 2, $cur + (int) round($targetPx * 0.65));
            $winEnd   = min($bh - 2, $cur + (int) round($targetPx * 1.35));
            if ($winEnd <= $winStart) {
                break;
            }
            $bestY = $winStart;
            $bestVal = PHP_FLOAT_MAX;
            for ($ry = $winStart; $ry <= $winEnd; $ry++) {
                // 3-row average avoids splitting on a single 1px gap inside letters
                $val = ($ink[max(0, $ry - 1)] + $ink[$ry] + $ink[min($bh - 1, $ry + 1)]) / 3.0;
                if ($val < $bestVal) {
                    $bestVal = $val;
                    $bestY = $ry;
                }
            }
            $cuts[] = $bestY;
            $cur = $bestY;
        }
        $cuts[] = $bh;

        $res = [];
        for ($i = 0; $i < count($cuts) - 1; $i++) {
            $sy0 = $by0 + $cuts[$i];
            $sy1 = $by0 + $cuts[$i + 1];
            $sh = $sy1 - $sy0;
            if ($sh < max(10, (int) round($targetPx * 0.45))) {
                continue;
            }
            $res[] = [
                'side' => $blk['side'],
                'x'    => $blk['x'],
                'y'    => round($sy0 / $ih, 4),
                'w'    => $blk['w'],
                'h'    => round($sh / $ih, 4),
            ];
        }

        return $res !== [] ? $res : [$blk];
    }

    /**
     * @param array<int, array{y:int, ink:float, firstX:int, lastX:int}> $sampledRows
     * @return array{y0:int, y1:int, h:int, xL:int, xR:int}
     */
    private function buildLineInfo(array $sampledRows, int $startIdx, int $endIdx, int $innerX0, int $innerX1, int $y0, int $y1): array
    {
        $leftEdges = [];
        $rightEdges = [];
        for ($j = $startIdx; $j <= $endIdx; $j++) {
            if ($sampledRows[$j]['firstX'] >= 0) {
                $leftEdges[] = $sampledRows[$j]['firstX'];
            }
            if ($sampledRows[$j]['lastX'] >= 0) {
                $rightEdges[] = $sampledRows[$j]['lastX'];
            }
        }
        return [
            'y0' => $y0,
            'y1' => $y1,
            'h'  => $y1 - $y0,
            'xL' => $leftEdges !== [] ? min($leftEdges) : $innerX0,
            'xR' => $rightEdges !== [] ? max($rightEdges) : $innerX1,
        ];
    }
}
