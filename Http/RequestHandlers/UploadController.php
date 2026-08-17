<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Http\RequestHandlers;

use Genea\ChurchBookHtr\Services\FileManager;
use Fisharebest\Webtrees\I18N;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Upload Controller - Handles file uploads and processing
 */
class UploadController implements RequestHandlerInterface
{
    private FileManager $fileManager;

    public function __construct()
    {
        $this->fileManager = new FileManager();
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $action = $request->getQueryParams()['action'] ?? 'view';

        return match ($action) {
            'upload' => $this->handleUpload($request),
            'status' => $this->getProcessingStatus($request),
            default => $this->showUploadPage($request),
        };
    }

    /**
     * Show upload page
     */
    private function showUploadPage(ServerRequestInterface $request): ResponseInterface
    {
        return response(view('genea_churchbook_htr::upload', [
            'title' => I18N::translate('Upload Kirchenbuch-Scans'),
        ]));
    }

    /**
     * Handle file upload
     */
    private function handleUpload(ServerRequestInterface $request): ResponseInterface
    {
        $uploadedFiles = $request->getUploadedFiles();
        
        if (empty($uploadedFiles['scans'])) {
            return response()->json([
                'success' => false,
                'message' => I18N::translate('Keine Dateien hochgeladen'),
            ]);
        }

        // Convert uploaded files to array format for FileManager
        $files = [
            'name' => [],
            'tmp_name' => [],
            'size' => [],
            'error' => [],
        ];

        foreach ($uploadedFiles['scans'] as $uploadedFile) {
            $files['name'][] = $uploadedFile->getClientFilename();
            $files['tmp_name'][] = $uploadedFile->getStream()->getMetadata('uri');
            $files['size'][] = $uploadedFile->getSize();
            $files['error'][] = $uploadedFile->getError();
        }

        $results = $this->fileManager->handleUpload($files);

        $successCount = count(array_filter($results, fn($r) => $r['success']));
        $failCount = count($results) - $successCount;

        return response()->json([
            'success' => $successCount > 0,
            'message' => I18N::translate('%s Datei(en) erfolgreich hochgeladen, %s fehlgeschlagen', $successCount, $failCount),
            'results' => $results,
        ]);
    }

    /**
     * Get processing status of uploaded files
     */
    private function getProcessingStatus(ServerRequestInterface $request): ResponseInterface
    {
        $inputFiles = $this->fileManager->getInputFiles();
        $outputDir = $this->fileManager->getOutputDir();

        $files = [];

        foreach ($inputFiles as $filename) {
            $jsonFile = $outputDir . '\\' . pathinfo($filename, PATHINFO_FILENAME) . '.json';
            
            $status = file_exists($jsonFile) ? 'done' : 'processing';
            
            $files[] = [
                'id' => md5($filename),
                'name' => $filename,
                'status' => $status,
                'date' => date('Y-m-d H:i', filemtime($this->fileManager->getInputDir() . '\\' . $filename)),
            ];
        }

        return response()->json([
            'files' => $files,
        ]);
    }
}
