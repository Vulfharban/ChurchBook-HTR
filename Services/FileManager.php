<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * File Manager - Handles upload, archiving, and folder structure
 */
class FileManager
{
    private const BASE_DIR = 'C:\webtrees_scans';
    
    private string $inputDir;
    private string $outputDir;
    private string $archiveDir;
    private string $failedDir;

    public function __construct()
    {
        $this->inputDir = self::BASE_DIR . '\input';
        $this->outputDir = self::BASE_DIR . '\output';
        $this->archiveDir = self::BASE_DIR . '\archive';
        $this->failedDir = self::BASE_DIR . '\failed';
        
        $this->ensureDirectoriesExist();
    }

    /**
     * Create all required directories if they don't exist
     */
    private function ensureDirectoriesExist(): void
    {
        $dirs = [
            $this->inputDir,
            $this->outputDir,
            $this->archiveDir,
            $this->failedDir,
        ];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
        }
    }

    /**
     * Handle file upload to input directory
     */
    public function handleUpload(array $files): array
    {
        $results = [];

        foreach ($files['name'] as $index => $name) {
            $tmpName = $files['tmp_name'][$index];
            $size = $files['size'][$index];
            $error = $files['error'][$index];

            if ($error !== UPLOAD_ERR_OK) {
                $results[] = [
                    'name' => $name,
                    'success' => false,
                    'message' => 'Upload error: ' . $error,
                ];
                continue;
            }

            // Validate file extension
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'djvu'])) {
                $results[] = [
                    'name' => $name,
                    'success' => false,
                    'message' => 'Invalid file type: ' . $ext,
                ];
                continue;
            }

            // Generate unique filename
            $safeName = $this->generateSafeFilename($name);
            $destination = $this->inputDir . '\\' . $safeName;

            if (move_uploaded_file($tmpName, $destination)) {
                $results[] = [
                    'name' => $name,
                    'success' => true,
                    'path' => $destination,
                    'size' => $size,
                ];
            } else {
                $results[] = [
                    'name' => $name,
                    'success' => false,
                    'message' => 'Failed to move uploaded file',
                ];
            }
        }

        return $results;
    }

    /**
     * Archive a processed file
     */
    public function archiveFile(string $filename): bool
    {
        $sourceFile = $this->inputDir . '\\' . $filename;
        
        if (!file_exists($sourceFile)) {
            return false;
        }

        // Create dated subfolder
        $dateFolder = $this->archiveDir . '\\' . date('Y-m-d');
        if (!is_dir($dateFolder)) {
            mkdir($dateFolder, 0755, true);
        }

        $destination = $dateFolder . '\\' . $filename;
        return rename($sourceFile, $destination);
    }

    /**
     * Move failed file to failed directory
     */
    public function markAsFailed(string $filename): bool
    {
        $sourceFile = $this->inputDir . '\\' . $filename;
        
        if (!file_exists($sourceFile)) {
            return false;
        }

        $destination = $this->failedDir . '\\' . $filename;
        return rename($sourceFile, $destination);
    }

    /**
     * Get list of files in input directory
     */
    public function getInputFiles(): array
    {
        if (!is_dir($this->inputDir)) {
            return [];
        }

        $files = array_diff(scandir($this->inputDir), ['.', '..']);
        return array_values($files);
    }

    /**
     * Get list of archived files grouped by date
     */
    public function getArchivedFiles(): array
    {
        if (!is_dir($this->archiveDir)) {
            return [];
        }

        $archived = [];
        $dateFolders = array_diff(scandir($this->archiveDir), ['.', '..']);

        foreach ($dateFolders as $dateFolder) {
            $fullPath = $this->archiveDir . '\\' . $dateFolder;
            if (is_dir($fullPath)) {
                $files = array_diff(scandir($fullPath), ['.', '..']);
                $archived[$dateFolder] = array_values($files);
            }
        }

        return $archived;
    }

    /**
     * Generate a safe filename (remove special characters, add timestamp)
     */
    private function generateSafeFilename(string $originalName): string
    {
        $ext = pathinfo($originalName, PATHINFO_EXTENSION);
        $basename = pathinfo($originalName, PATHINFO_FILENAME);
        
        // Remove special characters
        $basename = preg_replace('/[^a-zA-Z0-9_-]/', '_', $basename);
        
        // Add timestamp to prevent collisions
        $timestamp = time();
        
        return $basename . '_' . $timestamp . '.' . $ext;
    }

    public function getInputDir(): string
    {
        return $this->inputDir;
    }

    public function getOutputDir(): string
    {
        return $this->outputDir;
    }

    public function getArchiveDir(): string
    {
        return $this->archiveDir;
    }
}
