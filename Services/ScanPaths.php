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

        // Auto-detect relative to plugin dir
        $defaultPath = __DIR__ . '/../rust_engine/target/release/htr-engine.exe';
        if (is_file($defaultPath)) {
            return $defaultPath;
        }

        $debugPath = __DIR__ . '/../rust_engine/target/debug/htr-engine.exe';
        if (is_file($debugPath)) {
            return $debugPath;
        }

        return 'htr-engine.exe';
    }

    /**
     * Smart Image File Finder
     * Searches inputDir, baseDir, archiveDir (and subfolders) for $filename
     * supporting all case extensions (.jpg, .jpeg, .png, .djvu, .tif, .webp, etc.)
     */
    public static function findImageFile(string $filename): ?string
    {
        $cleanName = basename($filename);
        $nameWithoutExt = pathinfo($cleanName, PATHINFO_FILENAME);
        $extensions = ['', '.jpg', '.jpeg', '.png', '.djvu', '.tif', '.tiff', '.webp', '.bmp', '.JPG', '.JPEG', '.PNG', '.DJVU'];

        $searchDirs = [
            self::inputDir(),
            self::baseDir(),
            self::archiveDir(),
        ];

        // 1. Direct search in key scan directories
        foreach ($searchDirs as $dir) {
            if (!is_dir($dir)) continue;
            foreach ($extensions as $ext) {
                $target = rtrim($dir, '/\\') . '/' . $nameWithoutExt . $ext;
                if (is_file($target)) {
                    return $target;
                }
                $targetExact = rtrim($dir, '/\\') . '/' . $cleanName . $ext;
                if (is_file($targetExact)) {
                    return $targetExact;
                }
            }
        }

        // 2. Recursive search in baseDir as fallback
        $base = self::baseDir();
        if (is_dir($base)) {
            try {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($base, \RecursiveDirectoryIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::SELF_FIRST
                );
                foreach ($iterator as $fileInfo) {
                    if ($fileInfo->isFile()) {
                        $currentBaseName = $fileInfo->getBasename();
                        $currentNameNoExt = pathinfo($currentBaseName, PATHINFO_FILENAME);
                        if (strcasecmp($currentNameNoExt, $nameWithoutExt) === 0 || strcasecmp($currentBaseName, $cleanName) === 0) {
                            return $fileInfo->getPathname();
                        }
                    }
                }
            } catch (\Exception $e) {
                // Ignore filesystem exceptions
            }
        }

        return null;
    }
}
