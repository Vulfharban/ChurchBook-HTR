<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * ScanPaths - Central path resolution for scan input/output directories
 * and the Rust engine binary.
 *
 * All paths are overridable via module preferences (Admin > HTR):
 *   scan_input_dir, scan_output_dir, rust_engine_bin
 *
 * Defaults keep the legacy local layout for backwards compatibility.
 */
class ScanPaths
{
    private static ?\Genea\ChurchBookHtr\ChurchBookHtrModule $module = null;

    /**
     * Bind the module instance once (called from module.php boot/handlers)
     * so preferences can be resolved statically from anywhere.
     */
    public static function bindModule(\Genea\ChurchBookHtr\ChurchBookHtrModule $module): void
    {
        self::$module = $module;
    }

    private static function pref(string $name, string $default): string
    {
        $value = self::$module?->getPreference($name, $default) ?? $default;
        $value = trim($value);
        return $value === '' ? $default : $value;
    }

    /**
     * Base directory for scans (parent of input/output).
     */
    public static function baseDir(): string
    {
        return rtrim(self::pref('scan_base_dir', 'C:/webtrees_scans'), '/\\') . '/';
    }

    /**
     * Directory containing the original scan images.
     */
    public static function inputDir(): string
    {
        $dir = rtrim(self::pref('scan_input_dir', self::baseDir() . 'input'), '/\\') . '/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Directory containing the HTR JSON results.
     */
    public static function outputDir(): string
    {
        $dir = rtrim(self::pref('scan_output_dir', self::baseDir() . 'output'), '/\\') . '/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Directory containing archived scans.
     */
    public static function archiveDir(): string
    {
        $dir = rtrim(self::pref('scan_archive_dir', self::baseDir() . 'archive'), '/\\') . '/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Directory containing failed scan processing files.
     */
    public static function failedDir(): string
    {
        $dir = rtrim(self::pref('scan_failed_dir', self::baseDir() . 'failed'), '/\\') . '/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Path to the htr-engine binary (per preference or auto-detect).
     */
    public static function rustBinary(): string
    {
        $pref = self::pref('rust_engine_bin', '');
        if ($pref !== '' && is_file($pref)) {
            return $pref;
        }

        // Auto-detect relative to this module directory
        $moduleRoot = dirname(__DIR__);
        $candidates = [
            $moduleRoot . '/rust_engine/target/release/htr-engine.exe',
            $moduleRoot . '/rust_engine/target/debug/htr-engine.exe',
            $moduleRoot . '/rust_engine/target/release/htr-engine',
            $moduleRoot . '/rust_engine/target/debug/htr-engine',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return $pref !== '' ? $pref : ($moduleRoot . '/rust_engine/target/debug/htr-engine.exe');
    }

    /**
     * Resolve a scan image file: exact filename first, then with common
     * extensions. Returns the full path or null if not found.
     */
    public static function imageFile(string $filename): ?string
    {
        $filename = basename($filename);
        $exact = self::inputDir() . $filename;
        if (is_file($exact)) {
            return $exact;
        }
        foreach (['.jpg', '.jpeg', '.png', '.djvu', '.JPG', '.JPEG', '.PNG'] as $ext) {
            if (is_file($exact . $ext)) {
                return $exact . $ext;
            }
        }
        return null;
    }
}
