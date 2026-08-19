<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * File Manager - Handles upload, archiving, and folder structure
 */
class FileManager
{
    public function getInputDir(): string
    {
        return ScanPaths::inputDir();
    }

    public function getOutputDir(): string
    {
        return ScanPaths::outputDir();
    }

    public function getArchiveDir(): string
    {
        return ScanPaths::archiveDir();
    }

    public function getFailedDir(): string
    {
        return ScanPaths::failedDir();
    }

    /**
     * Handle file upload to input directory
     */
    public function handleUpload(array $files): array
    {
        $results = [];
        $inputDir = $this->getInputDir();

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
            $destination = $inputDir . $safeName;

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
        $sourceFile = $this->getInputDir() . basename($filename);
        
        if (!file_exists($sourceFile)) {
            return false;
        }

        // Create dated subfolder
        $dateFolder = $this->getArchiveDir() . date('Y-m-d');
        if (!is_dir($dateFolder)) {
            @mkdir($dateFolder, 0755, true);
        }

        $destination = $dateFolder . '/' . basename($filename);
        return rename($sourceFile, $destination);
    }

    /**
     * Restore an archived file back to input directory
     */
    public function restoreArchivedFile(string $dateFolder, string $filename): bool
    {
        $dateFolder = preg_replace('/[^0-9-]/', '', $dateFolder);
        $safeFilename = basename($filename);
        $sourceFile = $this->getArchiveDir() . $dateFolder . '/' . $safeFilename;
        
        if (!is_file($sourceFile)) {
            return false;
        }

        $targetFile = $this->getInputDir() . $safeFilename;
        return rename($sourceFile, $targetFile);
    }

    /**
     * Delete an archived file
     */
    public function deleteArchivedFile(string $dateFolder, string $filename): bool
    {
        $dateFolder = preg_replace('/[^0-9-]/', '', $dateFolder);
        $safeFilename = basename($filename);
        $sourceFile = $this->getArchiveDir() . $dateFolder . '/' . $safeFilename;
        
        if (!is_file($sourceFile)) {
            return false;
        }

        return unlink($sourceFile);
    }

    /**
     * Move failed file to failed directory
     */
    public function markAsFailed(string $filename): bool
    {
        $sourceFile = $this->getInputDir() . basename($filename);
        
        if (!file_exists($sourceFile)) {
            return false;
        }

        $destination = $this->getFailedDir() . basename($filename);
        return rename($sourceFile, $destination);
    }

    /**
     * Get list of files in input directory
     */
    public function getInputFiles(): array
    {
        $inputDir = $this->getInputDir();
        if (!is_dir($inputDir)) {
            return [];
        }

        $files = array_diff(scandir($inputDir), ['.', '..']);
        return array_values($files);
    }

    /**
     * Get list of archived files grouped by date with full details
     */
    public function getArchivedFilesWithDetails(): array
    {
        $archiveDir = $this->getArchiveDir();
        $outputDir = $this->getOutputDir();

        if (!is_dir($archiveDir)) {
            return [];
        }

        $archived = [];
        $dateFolders = array_diff(scandir($archiveDir), ['.', '..']);
        rsort($dateFolders); // Latest date first

        foreach ($dateFolders as $dateFolder) {
            $fullPath = $archiveDir . $dateFolder;
            if (is_dir($fullPath)) {
                $files = array_diff(scandir($fullPath), ['.', '..']);
                $fileList = [];

                foreach ($files as $file) {
                    $filePath = $fullPath . '/' . $file;
                    if (is_file($filePath)) {
                        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'djvu'])) {
                            continue;
                        }

                        $size = filesize($filePath) ?: 0;
                        $mtime = filemtime($filePath) ?: time();
                        $baseName = pathinfo($file, PATHINFO_FILENAME);
                        $jsonExists = is_file($outputDir . $baseName . '.json');

                        $fileList[] = [
                            'filename' => $file,
                            'date_folder' => $dateFolder,
                            'size' => $size,
                            'size_human' => $this->formatBytes($size),
                            'mtime' => $mtime,
                            'formatted_date' => date('d.m.Y H:i', $mtime),
                            'has_json' => $jsonExists,
                        ];
                    }
                }

                if (!empty($fileList)) {
                    usort($fileList, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);
                    $archived[$dateFolder] = $fileList;
                }
            }
        }

        return $archived;
    }

    /**
     * Get overall storage and file counts
     */
    public function getStats(): array
    {
        $archivedDetails = $this->getArchivedFilesWithDetails();
        $totalFiles = 0;
        $totalBytes = 0;
        $folderCount = count($archivedDetails);

        foreach ($archivedDetails as $fileList) {
            foreach ($fileList as $item) {
                $totalFiles++;
                $totalBytes += $item['size'];
            }
        }

        $failedDir = $this->getFailedDir();
        $failedCount = 0;
        if (is_dir($failedDir)) {
            $failedFiles = array_diff(scandir($failedDir), ['.', '..']);
            $failedCount = count($failedFiles);
        }

        return [
            'total_archived' => $totalFiles,
            'total_bytes' => $totalBytes,
            'total_bytes_human' => $this->formatBytes($totalBytes),
            'folder_count' => $folderCount,
            'failed_count' => $failedCount,
        ];
    }

    /**
     * Format bytes to human readable string
     */
    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = (int) floor(log($bytes, 1024));
        return round($bytes / (1024 ** $i), 1) . ' ' . ($units[$i] ?? 'B');
    }

    /**
     * Generate a safe filename (remove special characters, add timestamp)
     */
    private function generateSafeFilename(string $originalName): string
    {
        $ext = pathinfo($originalName, PATHINFO_EXTENSION);
        $basename = pathinfo($originalName, PATHINFO_FILENAME);
        
        $basename = preg_replace('/[^a-zA-Z0-9_-]/', '_', $basename);
        $timestamp = time();
        
        return $basename . '_' . $timestamp . '.' . $ext;
    }
}
