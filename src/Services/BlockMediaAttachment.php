<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;

/**
 * Creates a compact JPEG crop of a church-book entry block (without overlay lines),
 * stores it inside the Webtrees tree media directory under `htr_crops/`,
 * and creates a linked `0 @@ OBJE` media record to attach inside `SOUR` citations.
 */
final class BlockMediaAttachment
{
    public const SUBFOLDER = 'htr_crops';
    public const MAX_WIDTH_PX = 1400;
    public const JPEG_QUALITY = 78;
    public const JPEG_QUALITY_FALLBACK = 65;
    public const MAX_BYTES = 256000; // ~250 KB soft cap

    /**
     * @param array<string, mixed> $meta Keys: project_id, block_id, year, book_page, entry_no, entry_type
     * @return array{xref:string, file:string, bytes:int}|null
     */
    public static function createFromBlock(
        Tree $tree,
        string $imagePath,
        float $bx,
        float $by,
        float $bw,
        float $bh,
        array $meta = []
    ): ?array {
        if ($imagePath === '' || !is_file($imagePath)) {
            return null;
        }
        if (!function_exists('imagecreatefromstring') || !function_exists('imagecrop') || !function_exists('imagejpeg')) {
            return null;
        }

        $jpegBytes = self::renderCompactCropJpeg($imagePath, $bx, $by, $bw, $bh);
        if ($jpegBytes === null || $jpegBytes === '') {
            return null;
        }

        $projectId = (int) ($meta['project_id'] ?? 0);
        $blockId   = (int) ($meta['block_id'] ?? 0);
        $yearRaw   = self::slug((string) ($meta['year'] ?? ''));
        $pageRaw   = self::slug((string) ($meta['book_page'] ?? ''));
        $entryNo   = trim((string) ($meta['entry_no'] ?? ''));
        $entryType = (string) ($meta['entry_type'] ?? 'taufe');

        $yearPart = $yearRaw !== '' ? $yearRaw : '0';
        $pagePart = $pageRaw !== '' ? $pageRaw : '0';
        $filename = sprintf('htr_%d_%s_s%s_b%d.jpg', $projectId, $yearPart, $pagePart, $blockId);
        $relativeToMedia = self::SUBFOLDER . '/' . $filename;

        $mediaFolder = trim(str_replace('\\', '/', $tree->mediaFolder()), '/');
        $storagePath = ($mediaFolder !== '' ? ($mediaFolder . '/') : '') . $relativeToMedia;

        $dataFs = Registry::filesystem()->data();
        $dataFs->write($storagePath, $jpegBytes);

        $entryLabel = CitationFormatter::ENTRY_LABELS[$entryType] ?? 'Kirchenbuch-Eintrag';
        $titleParts = [$entryLabel];
        if ($yearRaw !== '') {
            $titleParts[] = $yearRaw;
        }
        if ($entryNo !== '') {
            $titleParts[] = 'Nr. ' . $entryNo;
        }
        $title = implode(' ', $titleParts);
        if ($pageRaw !== '') {
            $title .= ' – Seite ' . $pageRaw;
        }

        $objeLines = [
            '0 @@ OBJE',
            '1 FILE ' . $relativeToMedia,
            '2 FORM image/jpeg',
            '3 TYPE document',
            '3 TITL ' . $title,
        ];
        $media = $tree->createRecord(implode("\n", $objeLines));

        return [
            'xref'  => $media->xref(),
            'file'  => $relativeToMedia,
            'bytes' => strlen($jpegBytes),
        ];
    }

    /**
     * Crops the block without overlays, resizes proportionally to <= MAX_WIDTH_PX,
     * and encodes as a compact JPEG.
     */
    public static function renderCompactCropJpeg(string $imagePath, float $bx, float $by, float $bw, float $bh): ?string
    {
        $raw = @file_get_contents($imagePath);
        if ($raw === false) {
            return null;
        }
        $im = @imagecreatefromstring($raw);
        unset($raw);
        if (!$im instanceof \GdImage) {
            return null;
        }

        $iw = imagesx($im);
        $ih = imagesy($im);

        $padY = min(0.015, max(0.004, $bh * 0.05));
        $padX = min(0.010, max(0.002, $bw * 0.015));

        $nx = max(0.0, min(0.99, $bx - $padX));
        $ny = max(0.0, min(0.99, $by - $padY));
        $nw = max(0.01, min(1.0 - $nx, $bw + 2 * $padX));
        $nh = max(0.01, min(1.0 - $ny, $bh + 2 * $padY));

        $cx = max(0, min($iw - 10, (int) floor($nx * $iw)));
        $cy = max(0, min($ih - 10, (int) floor($ny * $ih)));
        $cw = max(10, min($iw - $cx, (int) ceil($nw * $iw)));
        $ch = max(10, min($ih - $cy, (int) ceil($nh * $ih)));

        $crop = @imagecrop($im, ['x' => $cx, 'y' => $cy, 'width' => $cw, 'height' => $ch]);
        unset($im);
        if (!$crop instanceof \GdImage) {
            return null;
        }

        $targetW = $cw;
        $targetH = $ch;
        if ($cw > self::MAX_WIDTH_PX) {
            $targetW = self::MAX_WIDTH_PX;
            $targetH = max(1, (int) round(($ch * $targetW) / $cw));
        }

        // Always composite onto a white truecolor canvas so transparent PNG/WEBP snippets
        // (e.g. from Windows Snipping Tool Ctrl+V) never turn black when encoded as JPEG.
        $canvas = imagecreatetruecolor($targetW, $targetH);
        if ($canvas instanceof \GdImage) {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            if ($white !== false) {
                imagefill($canvas, 0, 0, $white);
            }
            imagecopyresampled($canvas, $crop, 0, 0, 0, 0, $targetW, $targetH, $cw, $ch);
            unset($crop);
            $crop = $canvas;
        }

        ob_start();
        imagejpeg($crop, null, self::JPEG_QUALITY);
        $bytes = (string) ob_get_clean();

        if (strlen($bytes) > self::MAX_BYTES) {
            ob_start();
            imagejpeg($crop, null, self::JPEG_QUALITY_FALLBACK);
            $smaller = (string) ob_get_clean();
            if ($smaller !== '') {
                $bytes = $smaller;
            }
        }

        unset($crop);
        return $bytes !== '' ? $bytes : null;
    }

    private static function slug(string $value): string
    {
        $clean = trim((string) preg_replace('/[^a-zA-Z0-9_-]+/', '-', $value), '-_');
        return substr($clean, 0, 24);
    }
}
