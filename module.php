<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr;

// Register PSR-4 autoloader for module classes
spl_autoload_register(static function (string $class): void {
    $prefix = 'Genea\\ChurchBookHtr\\';
    if (str_starts_with($class, $prefix)) {
        $relativeClass = substr($class, strlen($prefix));
        $file = __DIR__ . '/' . str_replace('\\', '/', $relativeClass) . '.php';
        if (file_exists($file)) {
            require $file;
        }
    }
});

use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleMenuInterface;
use Fisharebest\Webtrees\Module\ModuleMenuTrait;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\ModuleGlobalInterface;
use Fisharebest\Webtrees\Auth;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Fisharebest\Webtrees\Validator;

/**
 * ChurchBook HTR Module - Handwriting Recognition for Church Books
 */
class ChurchBookHtrModule extends AbstractModule implements ModuleCustomInterface, ModuleMenuInterface, ModuleGlobalInterface
{
    use ModuleCustomTrait;
    use ModuleMenuTrait;

    /**
     * How should this module be identified in the control panel, etc.?
     */
    public function title(): string
    {
        return I18N::translate('ChurchBook HTR (Handschriftenerkennung)');
    }

    /**
     * A sentence describing what this module does.
     */
    public function description(): string
    {
        return I18N::translate('Erkennung von Handschriften in Kirchenbüchern und automatische Erstellung von Datensätzen');
    }

    /**
     * The person or organisation who created this module.
     */
    public function customModuleAuthorName(): string
    {
        return 'Genea Web';
    }

    /**
     * The version of this module.
     */
    public function customModuleVersion(): string
    {
        return '0.5.0';
    }

    /**
     * A URL that will provide the latest version of this module.
     */
    public function customModuleLatestVersionUrl(): string
    {
        return '';
    }

    /**
     * Where to get support for this module. Perhaps a GitHub repository?
     */
    public function customModuleSupportUrl(): string
    {
        return '';
    }

    /**
     * Check if current user has access to HTR module
     * Administrators always have access
     * Other users must be explicitly allowed
     */
    private function checkAccess(): bool
    {
        // Check if user is logged in
        if (!Auth::check()) {
            return false;
        }

        // Admins always have access
        if (Auth::isAdmin()) {
            return true;
        }

        // Check if user is in allowed list
        $allowedUsers = $this->getPreference('allowed_users', '');
        if (empty($allowedUsers)) {
            return false;
        }

        $allowedUsernames = explode(',', $allowedUsers);
        $currentUsername = Auth::user()->userName();
        
        return in_array($currentUsername, $allowedUsernames);
        return in_array($currentUsername, $allowedUsernames);
    }

    /**
     * Add global content to the page header - this ensures our CSS is loaded globally for the menu icon
     */
    public function headContent(): string
    {
        return '<link rel="stylesheet" href="' . e($this->assetUrl('css/module.css')) . '">';
    }

    /**
     * Add global content to the page body
     */
    public function bodyContent(): string
    {
        return '';
    }

    /**
     * Main menu - only visible for authorized users
     */
    public function getMenu(\Fisharebest\Webtrees\Tree $tree): ?\Fisharebest\Webtrees\Menu
    {
        // Don't show menu if user doesn't have access
        if (!$this->checkAccess()) {
            return null;
        }

        return new Menu(
            'ChurchBook HTR',
            route('module', ['module' => $this->name(), 'action' => 'Admin', 'tree' => $tree->name()]),
            'menu-htr'
        );
    }

    /**
     * Custom module stylesheets
     *
     * @return string[]
     */
    public function customModuleStylesheets(): array
    {
        return [
            $this->assetUrl('css/module.css'),
        ];
    }

    /**
     * Where does this module store its resources
     */
    public function resourcesFolder(): string
    {
        return __DIR__ . '/resources/';
    }

    /**
     * Boot the module
     */
    public function boot(): void
    {
        // Register view namespace for .phtml support
        // Must use static call as $this->components is not available in AbstractModule
        \Fisharebest\Webtrees\View::registerNamespace($this->name(), $this->resourcesFolder() . 'views/');

        // Bind path resolution to this module (resolves scan_* preferences)
        \Genea\ChurchBookHtr\Services\ScanPaths::bindModule($this);
    }
    public function getAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        // Check access permissions
        if (!$this->checkAccess()) {
            return response(
                '<h2>Zugriff verweigert</h2>
                <p>Sie haben keine Berechtigung, auf das ChurchBook HTR Plugin zuzugreifen.</p>
                <p>Nur Administratoren können diese Funktion nutzen.</p>',
                403
            );
        }

        return $this->getUploadAction($request);
    }

    /**
     * Icon handler - serves the menu icon
     */
    public function getIconAction(ServerRequestInterface $request): ResponseInterface
    {
        $iconPath = __DIR__ . '/resources/images/htr-icon.png';
        
        if (file_exists($iconPath)) {
            $iconData = file_get_contents($iconPath);
            return response($iconData, 200, [
                'Content-Type' => 'image/png',
                'Cache-Control' => 'public, max-age=3600',
            ]);
        }
        
        return response('Icon not found', 404);
    }

    /**
     * Menu icon handler - serves small icon for navigation menu
     */
    public function getMenuIconAction(ServerRequestInterface $request): ResponseInterface
    {
        $iconPath = __DIR__ . '/resources/images/menu-icon.png';
        
        if (file_exists($iconPath)) {
            $iconData = file_get_contents($iconPath);
            return response($iconData, 200, [
                'Content-Type' => 'image/png',
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }
        
        return response('', 404);
    }

    /**
     * Save configuration handler (GET and POST)
     */
    public function postSaveConfigAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->getSaveConfigAction($request);
    }

    public function getSaveConfigAction(ServerRequestInterface $request): ResponseInterface
    {
        // Only admins can save config
        if (!Auth::isAdmin()) {
            return response('Zugriff verweigert', 403);
        }

        $params = (array) $request->getParsedBody();
        $allowedUsers = $params['allowed_users'] ?? null;
        $htrModel = $params['htr_model'] ?? null;

        // Scan path configuration (server-specific paths)
        foreach (['scan_base_dir', 'scan_input_dir', 'scan_output_dir', 'rust_engine_bin'] as $pathPref) {
            if (isset($params[$pathPref])) {
                $val = trim((string) $params[$pathPref]);
                // Normalize Windows slashes
                $val = str_replace('\\', '/', $val);
                $this->setPreference($pathPref, $val);
            }
        }
        \Genea\ChurchBookHtr\Services\ScanPaths::bindModule($this);

        // Clean up the user list if provided
        if ($allowedUsers !== null) {
            $usernames = array_map('trim', explode(',', $allowedUsers));
            $usernames = array_filter($usernames);
            $usernames = array_unique($usernames);
            $cleanedList = implode(',', $usernames);
            $this->setPreference('allowed_users', $cleanedList);
        }
        
        // Save HTR Model preference if provided
        if ($htrModel !== null) {
            $validModels = ['kurrent', 'suetterlin', 'polish', 'cyrillic', 'latin'];
            if (in_array($htrModel, $validModels, true)) {
                $this->setPreference('htr_model', $htrModel);
            }
        }

        $tree = \Fisharebest\Webtrees\Validator::attributes($request)->treeOptional();
        $treeName = $tree ? $tree->name() : null;

        $adminUrl = route('module', array_filter(['module' => $this->name(), 'action' => 'Admin', 'tree' => $treeName]));

        // Return a clean success page with automatic redirect back to config tab
        $html = '
            <div style="max-width: 800px; margin: 50px auto; padding: 30px; background: #fff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); font-family: sans-serif;">
                <h2 style="color: #4CAF50; margin-top: 0;">✓ Einstellungen erfolgreich gespeichert</h2>
                <p>Die Konfiguration wurde gespeichert.</p>
                <ul>
                    <li><strong>Rust Engine Binary:</strong> <code>' . e($this->getPreference('rust_engine_bin', '---')) . '</code></li>
                    <li><strong>Input-Verzeichnis:</strong> <code>' . e($this->getPreference('scan_input_dir', '---')) . '</code></li>
                    <li><strong>Output-Verzeichnis:</strong> <code>' . e($this->getPreference('scan_output_dir', '---')) . '</code></li>
                    <li><strong>HTR-Modell:</strong> <code>' . e($this->getPreference('htr_model', 'kurrent')) . '</code></li>
                </ul>
                <a href="' . e($adminUrl) . '#config" style="display: inline-block; margin-top: 15px; padding: 10px 20px; background: #4CAF50; color: white; text-decoration: none; border-radius: 4px; font-weight: bold;">
                    ← Zurück zur Konfiguration
                </a>
            </div>
            <script>setTimeout(function() { window.location.href = "' . e($adminUrl) . '"; }, 2000);</script>
        ';
        
        return response($html);
    }

    /**
     * Get dataset statistics (JSON)
     */
    public function getGetDatasetStatsAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(json_encode(['error' => 'Zugriff verweigert']), 403, ['Content-Type' => 'application/json']);
        }

        $collector = new \Genea\ChurchBookHtr\Services\DatasetCollectorService();
        $stats = $collector->getDatasetStats();

        return response(json_encode($stats), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Save active learning dataset sample from user correction/confirmation
     */
    public function postSaveActiveLearningSampleAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(json_encode(['error' => 'Zugriff verweigert']), 403, ['Content-Type' => 'application/json']);
        }

        $params = (array) $request->getParsedBody();
        $scriptType = $params['script_type'] ?? $this->getPreference('htr_model', 'kurrent');
        $imageData = $params['image_data'] ?? '';
        $textLabel = $params['text_label'] ?? '';

        if (empty($imageData) || empty($textLabel)) {
            return response(json_encode(['error' => 'Fehlende Bild- oder Textdaten']), 400, ['Content-Type' => 'application/json']);
        }

        $collector = new \Genea\ChurchBookHtr\Services\DatasetCollectorService();
        $result = $collector->saveSample($scriptType, $imageData, $textLabel);

        // Auto-trigger fine-tuning if N = 50 reached
        if ($result['should_trigger_fine_tuning'] ?? false) {
            $jobManager = new \Genea\ChurchBookHtr\Services\FineTuningJob();
            $jobResult = $jobManager->runFineTuning($scriptType, 5);
            $result['fine_tuning_triggered'] = true;
            $result['fine_tuning_result'] = $jobResult;
        }

        return response(json_encode($result), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Batch endpoint: persist corrected/verified/rejected lines from the editor
     * into the Active-Learning training dataset (server-side crop + deskew).
     *
     * Payload (JSON):
     * {
     *   "filename": "scan_123.jpg",          // original scan in input dir
     *   "script_type": "kurrent",            // optional, defaults to htr_model pref
     *   "lines": [
     *     {
     *       "bbox": {"x": 10.0, "y": 20.0, "w": 500.0, "h": 25.0},
     *       "baseline": [[10, 32], [510, 30]],
     *       "original_text": "N´┐¢ werde",
     *       "corrected_text": "Nächste werde",
     *       "status": "corrected",           // unverified|verified|corrected|rejected
     *       "word_corrections": [{"index": 0, "from": "N´┐¢", "to": "Nächste"}]
     *     }
     *   ]
     * }
     */
    public function postSaveLineCorrectionsAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(json_encode(['error' => 'Zugriff verweigert']), 403, ['Content-Type' => 'application/json']);
        }

        $body = json_decode($request->getBody()->getContents(), true);
        if (!is_array($body)) {
            return response(json_encode(['error' => 'Ungültiges JSON']), 400, ['Content-Type' => 'application/json']);
        }

        $filename = basename((string) ($body['filename'] ?? ''));
        $scriptType = (string) ($body['script_type'] ?? $this->getPreference('htr_model', 'kurrent'));
        $lines = $body['lines'] ?? [];

        if ($filename === '' || !is_array($lines) || $lines === []) {
            return response(json_encode(['error' => 'filename und lines[] erforderlich']), 400, ['Content-Type' => 'application/json']);
        }

        $service = new \Genea\ChurchBookHtr\Services\LineCorrectionService();
        $summary = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'rejected' => 0, 'errors' => 0];
        $results = [];

        foreach ($lines as $line) {
            if (!isset($line['bbox']) || !isset($line['corrected_text'])) {
                $summary['errors']++;
                $results[] = ['error' => 'Zeile ohne bbox/corrected_text übersprungen'];
                continue;
            }

            $result = $service->saveLineCorrection(
                $scriptType,
                $filename,
                $line['bbox'],
                (array) ($line['baseline'] ?? []),
                (string) ($line['original_text'] ?? ''),
                (string) $line['corrected_text'],
                (string) ($line['status'] ?? \Genea\ChurchBookHtr\Services\LineCorrectionService::STATUS_UNVERIFIED),
                (array) ($line['word_corrections'] ?? []),
                $filename,
            );

            $results[] = $result;
            if (!($result['success'] ?? false)) {
                $summary['errors']++;
                continue;
            }
            $action = $result['action'] ?? '';
            $status = (string) ($line['status'] ?? \Genea\ChurchBookHtr\Services\LineCorrectionService::STATUS_UNVERIFIED);
            if ($status === \Genea\ChurchBookHtr\Services\LineCorrectionService::STATUS_REJECTED) {
                $summary['rejected']++;
            } elseif (isset($summary[$action])) {
                $summary[$action]++;
            }
        }

        // Fine-tuning is NOT triggered synchronously here (would block the
        // request). The UI shows the count; training runs via the admin
        // trigger or the threshold check in postSaveActiveLearningSampleAction.
        $stats = (new \Genea\ChurchBookHtr\Services\DatasetCollectorService())->getDatasetStats($scriptType);

        return response(json_encode([
            'success' => true,
            'summary' => $summary,
            'results' => $results,
            'dataset_stats' => $stats,
        ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Trigger fine-tuning manually
     */
    public function postTriggerFineTuningAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!Auth::isAdmin()) {
            return response(json_encode(['error' => 'Zugriff verweigert']), 403, ['Content-Type' => 'application/json']);
        }

        $params = (array) $request->getParsedBody();
        $scriptType = $params['script_type'] ?? 'kurrent';

        $jobManager = new \Genea\ChurchBookHtr\Services\FineTuningJob();
        $result = $jobManager->runFineTuning($scriptType, 5);

        return response(json_encode($result), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Save record natively to Webtrees (JSON)
     */
    public function postSaveRecordToWebtreesAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(json_encode(['error' => 'Zugriff verweigert']), 403, ['Content-Type' => 'application/json']);
        }

        $params = (array) $request->getParsedBody();
        $treeName = $params['tree'] ?? '';
        $entryData = $params['entry_data'] ?? [];
        $mediaFilename = $params['filename'] ?? null;

        $tree = \Fisharebest\Webtrees\Registry::treeFactory()->make($treeName);
        if (!$tree) {
            return response(json_encode(['success' => false, 'error' => 'Stammbaum nicht gefunden']), 404, ['Content-Type' => 'application/json']);
        }

        $bridge = new \Genea\ChurchBookHtr\Services\WebtreesFormBridge();
        $result = $bridge->createPersonFromEntry($tree, $entryData, $mediaFilename);

        return response(json_encode($result), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Link record event to existing tree person (JSON)
     */
    public function postLinkRecordToTreeAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(json_encode(['error' => 'Zugriff verweigert']), 403, ['Content-Type' => 'application/json']);
        }

        $params = (array) $request->getParsedBody();
        $treeName = $params['tree'] ?? '';
        $personXref = $params['xref'] ?? '';
        $entryData = $params['entry_data'] ?? [];
        $mediaFilename = $params['filename'] ?? null;

        $tree = \Fisharebest\Webtrees\Registry::treeFactory()->make($treeName);
        if (!$tree) {
            return response(json_encode(['success' => false, 'error' => 'Stammbaum nicht gefunden']), 404, ['Content-Type' => 'application/json']);
        }

        $bridge = new \Genea\ChurchBookHtr\Services\WebtreesFormBridge();
        $result = $bridge->linkEventToExistingPerson($tree, $personXref, $entryData, $mediaFilename);

        return response(json_encode($result), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Process file upload (POST)
     */
    public function postProcessUploadAction(ServerRequestInterface $request): ResponseInterface
    {
        // Only authorized users
        if (!$this->checkAccess()) {
            return response('Zugriff verweigert', 403);
        }

        // Prevent PHP 30-second timeout during deep learning AI inference
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }

        $files = $request->getUploadedFiles();
        
        // Check for empty files (often due to post_max_size limit)
        if (empty($files['images'])) {
            $maxSize = ini_get('post_max_size');
            return response("Upload fehlgeschlagen. Keine Dateien empfangen. <br>Mögliche Ursache: Dateien sind größer als das Server-Limit ($maxSize).", 400);
        }

        $uploadDir = \Genea\ChurchBookHtr\Services\ScanPaths::inputDir();
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $uploadedCount = 0;
        $errors = [];

        foreach ($files['images'] as $file) {
            $errorCode = $file->getError();
            
            if ($errorCode === UPLOAD_ERR_OK) {
                $filename = $file->getClientFilename();
                // Sanitize filename
                $filename = preg_replace('/[^a-zA-Z0-9._-]/', '', $filename);
                $targetPath = $uploadDir . $filename;
                
                try {
                    $file->moveTo($targetPath);
                    $uploadedCount++;
                } catch (\Exception $e) {
                    $errors[] = "Fehler beim Speichern von $filename: " . $e->getMessage();
                }
            } else {
                // Detaillierte Fehlermeldungen
                $errorMessages = [
                    UPLOAD_ERR_INI_SIZE => 'Datei überschreitet upload_max_filesize (' . ini_get('upload_max_filesize') . ')',
                    UPLOAD_ERR_FORM_SIZE => 'Datei überschreitet MAX_FILE_SIZE aus HTML Form',
                    UPLOAD_ERR_PARTIAL => 'Datei wurde nur teilweise hochgeladen',
                    UPLOAD_ERR_NO_FILE => 'Keine Datei hochgeladen',
                    UPLOAD_ERR_NO_TMP_DIR => 'Temporäres Verzeichnis fehlt',
                    UPLOAD_ERR_CANT_WRITE => 'Fehler beim Schreiben auf Festplatte',
                    UPLOAD_ERR_EXTENSION => 'Upload durch PHP-Erweiterung gestoppt',
                ];
                
                $errorMsg = $errorMessages[$errorCode] ?? "Unbekannter Fehler (Code: $errorCode)";
                $errors[] = "Upload-Fehler bei Datei " . $file->getClientFilename() . ": " . $errorMsg;
            }
        }

        // Execute Rust Engine
        $rustBinary = \Genea\ChurchBookHtr\Services\ScanPaths::rustBinary();
        $outputDir = \Genea\ChurchBookHtr\Services\ScanPaths::outputDir();
        
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0777, true);
        }


        if (!is_file($rustBinary)) {
            $errors[] = "Die Rust-Engine Binary (htr-engine.exe) konnte am Pfad '" . e($rustBinary) . "' nicht gefunden werden. Bitte speichern Sie Ihre Pfad-Konfiguration im Konfigurations-Tab ab.";
        } else {
            $cmd = sprintf(
                '%s batch --input %s --output %s 2>&1',
                escapeshellarg($rustBinary),
                escapeshellarg(rtrim($uploadDir, '/\\')),
                escapeshellarg(rtrim($outputDir, '/\\'))
            );

            // Execute and capture output
            $output = [];
            $returnCode = 0;
            exec($cmd, $output, $returnCode);

            if ($returnCode !== 0) {
                $errors[] = "Fehler bei der HTR-Verarbeitung (Code $returnCode).";
                if (!empty($output)) {
                    $errors[] = "Engine Output: " . implode('<br>', $output);
                }
            }
        }

        $message = "<strong>$uploadedCount Dateien erfolgreich hochgeladen und verarbeitet.</strong>";
        if (!empty($errors)) {
            $message .= "<br><br>Fehler:<br>" . implode('<br>', $errors);
            $bg = '#fff3cd'; // Warning yellow
        } else {
            $bg = '#d1e7dd'; // Success green
        }

        // Return HTML fragment to be displayed
        $html = '<div style="margin-top: 20px; padding: 15px; background: ' . $bg . '; border-radius: 4px;">' . $message . '</div>';
        
        // Add buttons for next steps
        $html .= '<div style="margin-top: 20px;">';
        
        // Button to annotate entries (if files uploaded)
        if ($uploadedCount > 0) {
            foreach ($files['images'] as $file) {
                if ($file->getError() === UPLOAD_ERR_OK) {
                    $filename = $file->getClientFilename();
                    $filename = preg_replace('/[^a-zA-Z0-9._-]/', '', $filename);
                    
                    $annotateUrl = route('module', [
                        'module' => $this->name(),
                        'action' => 'AnnotateEntries',
                        'filename' => $filename
                    ]);
                    
                    $html .= '<a href="' . e($annotateUrl) . '" style="display: inline-block; margin: 5px; padding: 10px 20px; background: #007bff; color: white; text-decoration: none; border-radius: 4px;">';
                    $html .= '<i class="fas fa-vector-square"></i> Einträge markieren: ' . e($filename);
                    $html .= '</a><br>';
                }
            }
        }
        
        // Button to upload more
        $html .= '<button onclick="location.reload()" style="margin: 5px; padding: 10px 20px; background: #6c757d; color: white; border: none; border-radius: 4px; cursor: pointer;">';
        $html .= '<i class="fas fa-upload"></i> Weitere Dateien hochladen';
        $html .= '</button>';
        
        $html .= '</div>';

        return response($html);
    }

    /**
     * API: Serve protected image
     */
    public function getImageAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response('Zugriff verweigert', 403);
        }

        $filename = $request->getAttribute('filename') ?? $request->getQueryParams()['filename'] ?? '';
        // Sanitize: remove path traversal attempts
        $filename = basename($filename);

        if (empty($filename)) {
            return response('Kein Dateiname angegeben', 400);
        }

        $path = \Genea\ChurchBookHtr\Services\ScanPaths::inputDir() . $filename;

        if (!file_exists($path)) {
            return response('Datei nicht gefunden: ' . $filename, 404);
        }

        try {
            // Simple MIME type detection based on file extension
            $ext = \strtolower(\pathinfo($path, PATHINFO_EXTENSION));
            $mime = match($ext) {
                'jpg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'gif' => 'image/gif',
                'djvu' => 'image/vnd.djvu',
                default => 'image/jpeg' // Default to JPEG for church book scans
            };
            
            $filesize = \filesize($path);
            
            // Stream image directly
            \ob_start();
            \readfile($path);
            $imageData = \ob_get_clean();
            
            return response($imageData)
                ->withHeader('Content-Type', $mime)
                ->withHeader('Content-Length', (string)$filesize)
                ->withHeader('Cache-Control', 'public, max-age=3600');
                
        } catch (\Exception $e) {
            \error_log("Error serving image $filename: " . $e->getMessage());
            return response('Fehler beim Laden des Bildes: ' . $e->getMessage(), 500);
        }
    }

    /**
     * API: Serve HTR JSON result
     */
    public function getJsonAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(['error' => 'Zugriff verweigert'], 403)->withHeader('Content-Type', 'application/json');
        }

        $filename = $request->getAttribute('filename') ?? $request->getQueryParams()['filename'] ?? '';
        $filename = basename($filename);
        
        // 1. Try to find HTR Output in output/
        $candidates = [];
        if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'json') {
            $candidates[] = $filename;
        } else {
            $candidates[] = $filename . '.json';
            $candidates[] = pathinfo($filename, PATHINFO_FILENAME) . '.json';
        }

        $path = null;
        foreach ($candidates as $c) {
            if (file_exists(\Genea\ChurchBookHtr\Services\ScanPaths::outputDir() . $c)) {
                $path = \Genea\ChurchBookHtr\Services\ScanPaths::outputDir() . $c;
                break;
            }
        }
        
        // Return HTR Output if found
        if ($path) {
            return response(file_get_contents($path))->withHeader('Content-Type', 'application/json');
        }

        // 2. Fallback: Try to find Annotation Data in training/ and convert
        $trainingJsonPath = __DIR__ . '/training/' . pathinfo($filename, PATHINFO_FILENAME) . '_entries.json';

        if (file_exists($trainingJsonPath)) {
            $content = file_get_contents($trainingJsonPath);
            $data = json_decode($content, true);
            
            $lines = [];
            if (isset($data['entries']) && is_array($data['entries'])) {
                foreach ($data['entries'] as $entry) {
                    $lines[] = [
                        'bbox' => [
                            (float)($entry['x'] ?? 0), 
                            (float)($entry['y'] ?? 0), 
                            (float)($entry['width'] ?? 0), 
                            (float)($entry['height'] ?? 0)
                        ],
                        'text' => 'Eintrag #' . ($entry['entryNumber'] ?? '?'),
                        'confidence' => 0.0,
                        'user_data' => $entry
                    ];
                }
            }
            return response(['lines' => $lines])->withHeader('Content-Type', 'application/json');
        }

        // Nothing found
        return response(['error' => 'JSON nicht gefunden (Weder HTR Output noch Annotationen)', 'searched' => $candidates], 404)
            ->withHeader('Content-Type', 'application/json');
    }

    /**
     * API: Save HTR JSON correction
     */
    public function postSaveJsonAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response('Zugriff verweigert', 403);
        }

        $filename = $request->getAttribute('filename') ?? $request->getQueryParams()['filename'] ?? '';
        $filename = basename($filename);

        // Smart Search for JSON file to overwrite
        $candidates = [];
        if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'json') {
            $candidates[] = $filename;
        } else {
            $candidates[] = $filename . '.json';
            $candidates[] = pathinfo($filename, PATHINFO_FILENAME) . '.json';
        }

        $path = null;
        foreach ($candidates as $c) {
            if (file_exists(\Genea\ChurchBookHtr\Services\ScanPaths::outputDir() . $c)) {
                $path = \Genea\ChurchBookHtr\Services\ScanPaths::outputDir() . $c;
                break;
            }
        }

        // If not found, default to the second candidate (basename.json) as fallback for new files
        if (!$path) {
             $path = \Genea\ChurchBookHtr\Services\ScanPaths::outputDir() . (isset($candidates[1]) ? $candidates[1] : $filename . '.json');
        }

        $body = $request->getBody()->getContents();
        $json = json_decode($body, true);

        if ($json === null) {
            return response('Ungültiges JSON', 400);
        }

        // Save safely
        if (file_put_contents($path, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))) {
            return response('Gespeichert');
        }

        return response('Fehler beim Speichern', 500);
    }

    /**
     * API: List processed files
     */
    public function getListFilesAction(ServerRequestInterface $request): ResponseInterface
    {
        // Check access permissions
        if (!$this->checkAccess()) {
            return response('Zugriff verweigert', 403);
        }

        $outputDir = \Genea\ChurchBookHtr\Services\ScanPaths::outputDir();
        $files = [];

        if (is_dir($outputDir)) {
            $scan = scandir($outputDir);
            foreach ($scan as $file) {
                if ($file !== '.' && $file !== '..' && pathinfo($file, PATHINFO_EXTENSION) === 'json') {
                    $timestamp = filemtime($outputDir . $file);
                    $files[] = [
                        'name' => pathinfo($file, PATHINFO_FILENAME), // Filename without extension
                        'date' => date('d.m.Y H:i', $timestamp),
                        'size' => filesize($outputDir . $file)
                    ];
                }
            }
        }

        // Sort by date new to old
        usort($files, function($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });

        return response($files);
    }



    /**
     * Upload page handler
     */


    /**
     * Editor Page
     */
    public function getEditorAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response('Zugriff verweigert', 403);
        }

        $filename = $request->getAttribute('filename') ?? $request->getQueryParams()['filename'] ?? '';
        $filename = basename($filename);
        
        // Check if files exist (try with extensions if exact match fails)
        $basePath = \Genea\ChurchBookHtr\Services\ScanPaths::inputDir() . $filename;
        $realFilename = $filename;
        
        if (!file_exists($basePath)) {
            $found = false;
            foreach (['.jpg', '.jpeg', '.png', '.djvu', '.JPG', '.JPEG', '.PNG'] as $ext) {
                if (file_exists($basePath . $ext)) {
                    $realFilename = $filename . $ext;
                    $found = true;
                    break;
                }
            }
            
            if (!$found) {
                 return response("Bilddatei nicht gefunden (Suche nach $filename)", 404);
            }
        }
        
        $filename = $realFilename; // Use the found filename with extension

        $tree = Validator::attributes($request)->treeOptional();

        // Render editor view
        $content = view($this->name() . '::editor', [
            'module' => $this->name(),
            'treeName' => $tree ? $tree->name() : null,
            'filename' => $filename,
            'script_type' => $this->getPreference('htr_model', 'kurrent')
        ]);

        return response(view('layouts/default', [
            'title'   => 'HTR Editor: ' . $filename,
            'tree'    => $tree,
            'request' => $request,
            'content' => $content,
        ]));
    }

    /**
     * Upload page handler
     */
    public function getUploadAction(ServerRequestInterface $request): ResponseInterface
    {
        // Check access permissions
        if (!$this->checkAccess()) {
            return response('Zugriff verweigert', 403);
        }

        $tree = Validator::attributes($request)->treeOptional();
        $fileManager = new \Genea\ChurchBookHtr\Services\FileManager();

        // Render the module content (without layout directives)
        $content = view($this->name() . '::admin', [
            'module' => $this->name(),
            'treeName' => $tree ? $tree->name() : null,
            'allowed_users' => $this->getPreference('allowed_users', ''),
            'htr_model' => $this->getPreference('htr_model', 'kurrent'),
            'scan_base_dir' => $this->getPreference('scan_base_dir', ''),
            'scan_input_dir' => $this->getPreference('scan_input_dir', ''),
            'scan_output_dir' => $this->getPreference('scan_output_dir', ''),
            'rust_engine_bin' => $this->getPreference('rust_engine_bin', ''),
            'archived_files' => $fileManager->getArchivedFilesWithDetails(),
            'archive_stats' => $fileManager->getStats(),
        ]);

        // Wrap the content in the main layout
        return response(view('layouts/default', [
            'title'   => $this->title(),
            'tree'    => Validator::attributes($request)->treeOptional(),
            'request' => $request,
            'content' => $content,
        ]));
    }

    /**
     * Serve image from archive for preview modal
     */
    public function getArchivePreviewAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response('Zugriff verweigert', 403);
        }

        $params = $request->getQueryParams();
        $dateFolder = preg_replace('/[^0-9-]/', '', $params['date'] ?? '');
        $filename = basename($params['file'] ?? '');

        if ($dateFolder === '' || $filename === '') {
            return response('Ungültige Parameter', 400);
        }

        $filePath = \Genea\ChurchBookHtr\Services\ScanPaths::archiveDir() . $dateFolder . '/' . $filename;
        if (!is_file($filePath)) {
            return response('Datei nicht gefunden', 404);
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mimeTypes = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'djvu' => 'image/vnd.djvu',
        ];

        return response(file_get_contents($filePath), 200, [
            'Content-Type'  => $mimeTypes[$ext] ?? 'application/octet-stream',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Restore an archived scan back to input directory
     */
    public function postArchiveRestoreAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(json_encode(['success' => false, 'message' => 'Zugriff verweigert']), 403, ['Content-Type' => 'application/json']);
        }

        $parsedBody = (array)$request->getParsedBody();
        $dateFolder = (string)($parsedBody['date_folder'] ?? '');
        $filename = (string)($parsedBody['filename'] ?? '');

        $fileManager = new \Genea\ChurchBookHtr\Services\FileManager();
        $success = $fileManager->restoreArchivedFile($dateFolder, $filename);

        return response(json_encode([
            'success' => $success,
            'message' => $success ? 'Datei erfolgreich in den Input-Ordner zurückgestellt.' : 'Fehler beim Wiederherstellen der Datei.',
        ]), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Delete an archived scan
     */
    public function postArchiveDeleteAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(json_encode(['success' => false, 'message' => 'Zugriff verweigert']), 403, ['Content-Type' => 'application/json']);
        }

        $parsedBody = (array)$request->getParsedBody();
        $dateFolder = (string)($parsedBody['date_folder'] ?? '');
        $filename = (string)($parsedBody['filename'] ?? '');

        $fileManager = new \Genea\ChurchBookHtr\Services\FileManager();
        $success = $fileManager->deleteArchivedFile($dateFolder, $filename);

        return response(json_encode([
            'success' => $success,
            'message' => $success ? 'Datei aus dem Archiv gelöscht.' : 'Fehler beim Löschen der Datei.',
        ]), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Entry Annotator Page - Mark entries on scanned pages
     */
    public function getAnnotateEntriesAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response('Zugriff verweigert', 403);
        }

        $filename = $request->getAttribute('filename') ?? $request->getQueryParams()['filename'] ?? '';
        $filename = basename($filename);

        if (empty($filename)) {
            return response('Kein Dateiname angegeben', 400);
        }

        $tree = Validator::attributes($request)->treeOptional();

        $content = view($this->name() . '::annotate_entries', [
            'module' => $this->name(),
            'filename' => $filename,
            'treeName' => $tree ? $tree->name() : null,
        ]);

        return response(view('layouts/default', [
            'title' => 'Einträge markieren: ' . $filename,
            'tree' => $tree,
            'request' => $request,
            'content' => $content,
        ]));
    }

    /**
     * API: Get GEDCOM entries for an image
     */
    public function getGedcomEntriesAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(['success' => false, 'message' => 'Zugriff verweigert'], 403)
                ->withHeader('Content-Type', 'application/json');
        }

        $filename = $request->getQueryParams()['filename'] ?? '';
        $filename = basename($filename);

        if (empty($filename)) {
            return response(['success' => false, 'message' => 'Kein Dateiname angegeben'], 400)
                ->withHeader('Content-Type', 'application/json');
        }

        // Load GedcomEntryExtractor service
        require_once __DIR__ . '/Services/GedcomEntryExtractor.php';
        $extractor = new \Wolfrum\WebtreesModules\htr\Services\GedcomEntryExtractor();

        $gedcomPath = $extractor->findGedcomForProject('ofbPlate');

        if ($gedcomPath === null) {
            return response([
                'success' => false,
                'message' => 'Keine GEDCOM-Datei gefunden im gedcom/ Verzeichnis'
            ], 200)->withHeader('Content-Type', 'application/json');
        }

        $entries = $extractor->extractEntriesForImage($gedcomPath, $filename);

        if (empty($entries)) {
            return response([
                'success' => false,
                'message' => 'Keine GEDCOM-Einträge für dieses Bild gefunden'
            ], 200)->withHeader('Content-Type', 'application/json');
        }

        return response([
            'success' => true,
            'entries' => $entries,
            'gedcomFile' => basename($gedcomPath)
        ])->withHeader('Content-Type', 'application/json');
    }

    /**
     * API: Save entries with bounding boxes
     */
    public function postSaveEntriesAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(['success' => false, 'message' => 'Zugriff verweigert'], 403)
                ->withHeader('Content-Type', 'application/json');
        }

        $body = $request->getBody()->getContents();
        $data = json_decode($body, true);

        if ($data === null || empty($data['filename']) || empty($data['entries'])) {
            return response([
                'success' => false,
                'message' => 'Ungültige Daten'
            ], 400)->withHeader('Content-Type', 'application/json');
        }

        $filename = basename($data['filename']);
        $outputDir = __DIR__ . '/training/';

        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0777, true);
        }

        // Save entries to JSON file
        $entriesFile = $outputDir . pathinfo($filename, PATHINFO_FILENAME) . '_entries.json';
        $saved = file_put_contents(
            $entriesFile,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        if (!$saved) {
            return response([
                'success' => false,
                'message' => 'Fehler beim Speichern der Einträge'
            ], 500)->withHeader('Content-Type', 'application/json');
        }

        return response([
            'success' => true,
            'message' => 'Einträge gespeichert',
            'file' => $entriesFile,
            'redirect' => route('module', [
                'module' => $this->name(),
                'action' => 'ProcessEntries',
                'filename' => $filename
            ])
        ])->withHeader('Content-Type', 'application/json');
    }



    /**
     * Process entries - Run HTR on marked bounding boxes
     */
    public function getProcessEntriesAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response('Zugriff verweigert', 403);
        }

        $filename = $request->getQueryParams()['filename'] ?? '';
        $filename = basename($filename);
        $tree = Validator::attributes($request)->treeOptional();

        if (empty($filename)) {
            return response('Kein Dateiname angegeben', 400);
        }

        // Paths
        $imagePath = \Genea\ChurchBookHtr\Services\ScanPaths::inputDir() . $filename;
        $annotationPath = __DIR__ . '/training/' . pathinfo($filename, PATHINFO_FILENAME) . '_entries.json';

        $outputDir = \Genea\ChurchBookHtr\Services\ScanPaths::outputDir();
        if (!is_dir($outputDir)) mkdir($outputDir, 0777, true);
        
        $outputPath = $outputDir . pathinfo($filename, PATHINFO_FILENAME) . '.json';

        if (!file_exists($imagePath)) {
             return response('Bilddatei nicht gefunden: ' . $imagePath, 404);
        }
        if (!file_exists($annotationPath)) {
             return response('Keine Annotationen gefunden. Bitte zuerst das Bild markieren.', 400);
        }

        // Run Rust Engine
        $rustBinary = \Genea\ChurchBookHtr\Services\ScanPaths::rustBinary();

        // 2>&1 to capture stderr
        $cmd = sprintf(
            '%s regions --image %s --json %s --output %s 2>&1',
            escapeshellarg($rustBinary),
            escapeshellarg($imagePath),
            escapeshellarg($annotationPath),
            escapeshellarg($outputPath)
        );

        $output = [];
        $returnCode = 0;
        exec($cmd, $output, $returnCode);

        if ($returnCode !== 0) {
            return response("<h2>Fehler bei der HTR-Verarbeitung</h2><p>Kommando: $cmd</p><pre>" . implode("\n", $output) . "</pre>", 500);
        }

        // Success -> Redirect to Editor
        $redirectParams = [
            'module' => $this->name(),
            'action' => 'Editor',
            'filename' => $filename
        ];
        if ($tree) {
            $redirectParams['tree'] = $tree->name();
        }

        return redirect(route('module', $redirectParams));
    }

    /**
     * Export HTR results as GEDCOM file
     */
    public function getExportGedcomAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response('Zugriff verweigert', 403);
        }

        $filename = $request->getQueryParams()['filename'] ?? '';
        $filename = basename($filename);

        if (empty($filename)) {
            return response('Kein Dateiname angegeben', 400);
        }

        // Load HTR results JSON
        $jsonPath = \Genea\ChurchBookHtr\Services\ScanPaths::outputDir() . pathinfo($filename, PATHINFO_FILENAME) . '.json';
        
        if (!file_exists($jsonPath)) {
            return response('Keine HTR-Ergebnisse gefunden für: ' . $filename, 404);
        }

        $jsonContent = file_get_contents($jsonPath);
        $data = json_decode($jsonContent, true);

        if ($data === null || empty($data['lines'])) {
            return response('Ungültige oder leere HTR-Daten', 400);
        }

        // Load GEDCOM Generator service
        require_once __DIR__ . '/Services/GedcomGenerator.php';
        $generator = new \Wolfrum\WebtreesModules\htr\Services\GedcomGenerator();

        // Generate GEDCOM
        $gedcomContent = $generator->generateFromEntries($data['lines'], $filename);

        // Prepare download
        $gedcomFilename = pathinfo($filename, PATHINFO_FILENAME) . '_htr_export.ged';

        return response($gedcomContent)
            ->withHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $gedcomFilename . '"')
            ->withHeader('Content-Length', (string)strlen($gedcomContent));
    }

    /**
     * Show import review page
     */
    public function getImportReviewAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response('Zugriff verweigert', 403);
        }

        $filename = $request->getQueryParams()['filename'] ?? '';
        $filename = basename($filename);
        $tree = Validator::attributes($request)->tree();

        if (empty($filename)) {
            return response('Kein Dateiname angegeben', 400);
        }

        // Load HTR results
        $jsonPath = \Genea\ChurchBookHtr\Services\ScanPaths::outputDir() . pathinfo($filename, PATHINFO_FILENAME) . '.json';
        
        if (!file_exists($jsonPath)) {
            return response('Keine HTR-Ergebnisse gefunden für: ' . $filename, 404);
        }

        $jsonContent = file_get_contents($jsonPath);
        $data = json_decode($jsonContent, true);

        if ($data === null || empty($data['lines'])) {
            return response('Ungültige oder leere HTR-Daten', 400);
        }

        // Prepare entries with previews
        require_once __DIR__ . '/Services/WebtreesImportService.php';
        $importService = new \Wolfrum\WebtreesModules\htr\Services\WebtreesImportService();

        $entries = [];
        foreach ($data['lines'] as $line) {
            $entries[] = [
                'data' => $line,
                'preview' => $importService->getEntryPreview($line)
            ];
        }

        // Render import review page
        $content = view($this->name() . '::import_review', [
            'module' => $this->name(),
            'tree' => $tree,
            'filename' => $filename,
            'entries' => $entries
        ]);

        return response(view('layouts/default', [
            'title' => 'Import Review: ' . $filename,
            'tree' => $tree,
            'request' => $request,
            'content' => $content,
        ]));
    }

    /**
     * Import single entry (AJAX)
     */
    public function postImportSingleEntryAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(['success' => false, 'error' => 'Zugriff verweigert'], 403)
                ->withHeader('Content-Type', 'application/json');
        }

        $body = $request->getBody()->getContents();
        $data = json_decode($body, true);

        if ($data === null || empty($data['tree']) || empty($data['entry'])) {
            return response([
                'success' => false,
                'error' => 'Ungültige Daten'
            ], 400)->withHeader('Content-Type', 'application/json');
        }

        try {
            // Get tree
            $treeService = app(\Fisharebest\Webtrees\Services\TreeService::class);
            $tree = $treeService->all()->get($data['tree']);
            
            if (!$tree) {
                return response([
                    'success' => false,
                    'error' => 'Stammbaum nicht gefunden'
                ], 404)->withHeader('Content-Type', 'application/json');
            }

            // Import entry
            require_once __DIR__ . '/Services/WebtreesImportService.php';
            $importService = new \Wolfrum\WebtreesModules\htr\Services\WebtreesImportService();

            $result = $importService->importSingleEntry(
                $tree,
                $data['entry'],
                $data['filename'] ?? 'unknown.jpg'
            );

            return response($result)->withHeader('Content-Type', 'application/json');

        } catch (\Exception $e) {
            return response([
                'success' => false,
                'error' => $e->getMessage()
            ], 500)->withHeader('Content-Type', 'application/json');
        }
    }

    /**
     * Search for duplicate individuals (AJAX)
     */
    public function postSearchDuplicatesAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->checkAccess()) {
            return response(['success' => false, 'error' => 'Zugriff verweigert'], 403)
                ->withHeader('Content-Type', 'application/json');
        }

        $body = $request->getBody()->getContents();
        $data = json_decode($body, true);

        if ($data === null || empty($data['tree']) || empty($data['person_data'])) {
            return response([
                'success' => false,
                'error' => 'Ungültige Daten'
            ], 400)->withHeader('Content-Type', 'application/json');
        }

        try {
            // Get tree
            $treeService = app(\Fisharebest\Webtrees\Services\TreeService::class);
            $tree = $treeService->all()->get($data['tree']);
            
            if (!$tree) {
                return response([
                    'success' => false,
                    'error' => 'Stammbaum nicht gefunden'
                ], 404)->withHeader('Content-Type', 'application/json');
            }

            // Search for duplicates
            require_once __DIR__ . '/Services/DuplicateDetector.php';
            $detector = new \Wolfrum\WebtreesModules\htr\Services\DuplicateDetector();

            $matches = $detector->findDuplicates($tree, $data['person_data'], 5);

            // Convert Collection to array
            $matchesArray = $matches->values()->all();

            return response([
                'success' => true,
                'matches' => $matchesArray,
                'count' => count($matchesArray)
            ])->withHeader('Content-Type', 'application/json');

        } catch (\Exception $e) {
            return response([
                'success' => false,
                'error' => $e->getMessage()
            ], 500)->withHeader('Content-Type', 'application/json');
        }
    }
}

// Webtrees requires module files to return an instance of the module
return new ChurchBookHtrModule();
