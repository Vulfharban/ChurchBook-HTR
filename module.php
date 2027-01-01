<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Genea\\ChurchBookHtr\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Http\RequestHandlers\TreePage;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleConfigInterface;
use Fisharebest\Webtrees\Module\ModuleConfigTrait;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleGlobalInterface;
use Fisharebest\Webtrees\Module\ModuleGlobalTrait;
use Fisharebest\Webtrees\Module\ModuleMenuInterface;
use Fisharebest\Webtrees\Module\ModuleMenuTrait;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Genea\ChurchBookHtr\Database\Migrations;
use Genea\ChurchBookHtr\Domain\EntryTypes;
use Genea\ChurchBookHtr\Domain\Languages;
use Genea\ChurchBookHtr\Domain\LayoutTypes;
use Genea\ChurchBookHtr\Helpers\LocaleHelper;
use Genea\ChurchBookHtr\Providers\ProviderChain;
use Genea\ChurchBookHtr\Services\BlockMediaAttachment;
use Genea\ChurchBookHtr\Services\BlockSegmenter;
use Genea\ChurchBookHtr\Services\CitationFormatter;
use Genea\ChurchBookHtr\Services\DuplicateChecker;
use Genea\ChurchBookHtr\Services\EntityExtractor;
use Genea\ChurchBookHtr\Services\EntryImporter;
use Genea\ChurchBookHtr\Services\GitUpdater;
use Genea\ChurchBookHtr\Services\HttpClient;
use Genea\ChurchBookHtr\Services\HtrLogger;
use Genea\ChurchBookHtr\Services\LocalModelRegistry;
use Genea\ChurchBookHtr\Services\PlausibilityChecker;
use Genea\ChurchBookHtr\Services\Repository;
use Genea\ChurchBookHtr\Services\TextMerge;
use Genea\ChurchBookHtr\Services\TrainingDatasetExporter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function redirect;
use function response;

/**
 * ChurchBook HTR v2 — Project-based, layout-aware church book transcription for Webtrees.
 */
class ChurchBookHtrModule extends AbstractModule implements ModuleCustomInterface, ModuleMenuInterface, ModuleGlobalInterface, ModuleConfigInterface
{
    use ModuleCustomTrait;
    use ModuleMenuTrait;
    use ModuleGlobalTrait;
    use ModuleConfigTrait;

    private bool $migrated = false;
    /** @var array<string, \GdImage|null> */
    private array $gdCache = [];

    public function title(): string
    {
        return LocaleHelper::tr('module.title');
    }

    public function description(): string
    {
        return LocaleHelper::tr('module.description');
    }

    public function customModuleAuthorName(): string
    {
        return 'Vulfharban';
    }

    public const CUSTOM_VERSION = '0.5.3';

    public function customModuleVersion(): string
    {
        $versionFile = __DIR__ . '/latest-version.txt';
        if (is_file($versionFile)) {
            $ver = trim((string) @file_get_contents($versionFile));
            if ($ver !== '') {
                return $ver;
            }
        }

        return self::CUSTOM_VERSION;
    }

    public function customModuleLatestVersionUrl(): string
    {
        return 'https://github.com/Vulfharban/ChurchBook-HTR/releases';
    }

    public function customModuleLatestVersion(): string
    {
        $url = 'https://raw.githubusercontent.com/Vulfharban/ChurchBook-HTR/main/latest-version.txt';
        $cacheFile = sys_get_temp_dir() . '/churchbook_htr_ver_' . substr(md5(__DIR__), 0, 8) . '.txt';

        // Cache for 1 hour so Webtrees admin module list stays fast
        if (is_file($cacheFile) && (time() - (int) @filemtime($cacheFile) < 3600)) {
            $cached = trim((string) @file_get_contents($cacheFile));
            if ($cached !== '') {
                return $cached;
            }
        }

        try {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => 3,
                    'header'  => 'User-Agent: ChurchBook-HTR/' . $this->customModuleVersion() . "\r\n",
                ],
            ]);
            $latest = trim((string) @file_get_contents($url, false, $ctx));
            if ($latest !== '' && preg_match('/^\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.\-]+)?$/', $latest) === 1) {
                @file_put_contents($cacheFile, $latest);
                return $latest;
            }
        } catch (\Throwable) {
            // Ignore network errors and fall back to installed version
        }

        return $this->customModuleVersion();
    }

    public function customModuleSupportUrl(): string
    {
        return 'https://github.com/Vulfharban/ChurchBook-HTR/issues';
    }

    public function defaultMenuOrder(): int
    {
        return 90;
    }

    public function boot(): void
    {
        $this->ensureMigrated();
    }

    private const VALID_MENU_ROLES = ['admin', 'manager', 'moderator', 'editor', 'member'];

    private function menuMinRole(): string
    {
        try {
            $role = strtolower(trim($this->repo()->getSetting('menu_min_role', 'manager')));
            return in_array($role, self::VALID_MENU_ROLES, true) ? $role : 'manager';
        } catch (\Throwable) {
            return 'manager';
        }
    }

    private function userHasTreeAccess(Tree $tree, ?\Fisharebest\Webtrees\Contracts\UserInterface $user = null): bool
    {
        $u = $user ?? Auth::user();
        if ($u === null || $u->id() === 0) {
            return false;
        }
        return Auth::isAdmin($u)
            || Auth::isManager($tree, $u)
            || Auth::isModerator($tree, $u)
            || Auth::isEditor($tree, $u)
            || Auth::isMember($tree, $u);
    }

    private function currentUserDisplayName(): string
    {
        $u = Auth::user();
        if ($u === null) {
            return '';
        }
        $real = trim($u->realName());
        return $real !== '' ? $real : $u->userName();
    }

    private function canAccessProject(object $project, ?Tree $tree, ?Repository $repo = null): bool
    {
        $u = Auth::user();
        if ($u === null || $u->id() === 0) {
            return false;
        }
        if (Auth::isAdmin($u)) {
            return true;
        }
        if ($tree instanceof Tree && Auth::isManager($tree, $u)) {
            return true;
        }
        if ($tree instanceof Tree && !$this->userHasTreeAccess($tree, $u)) {
            return false;
        }
        $r = $repo ?? $this->repo();
        if ($r->hasAnyProjectMembers((int) $project->id)) {
            return $r->isProjectMember((int) $project->id, $u->id());
        }
        return $this->userMeetsRole($this->menuMinRole(), $tree);
    }

    private function userMeetsRole(string $minRole, ?Tree $tree): bool
    {
        if (Auth::isAdmin()) {
            return true;
        }
        if ($minRole === 'admin' || $tree === null) {
            return false;
        }
        return match ($minRole) {
            'manager'   => Auth::isManager($tree),
            'moderator' => Auth::isModerator($tree),
            'editor'    => Auth::isEditor($tree),
            'member'    => Auth::isMember($tree),
            default     => Auth::isManager($tree),
        };
    }

    public function customModuleImage(): string
    {
        $iconPath = __DIR__ . '/resources/images/htr-icon.png';
        if (is_file($iconPath)) {
            $raw = @file_get_contents($iconPath);
            if ($raw !== false) {
                return 'data:image/png;base64,' . base64_encode($raw);
            }
        }
        return '';
    }

    public function headContent(): string
    {
        $iconPath = __DIR__ . '/resources/images/htr-icon.png';
        if (!is_file($iconPath)) {
            return '';
        }
        $ver = (string) filemtime($iconPath);
        $iconUrl = htmlspecialchars(
            $this->moduleUrl('Asset', ['file' => 'images/htr-icon.png', 'v' => $ver]),
            ENT_QUOTES,
            'UTF-8'
        );

        // Theme-specific menu icon rules matching native Webtrees themes (from webtrees-datencheck-plugin):
        // Uses cached Asset URL instead of repeating the 161 KB PNG 4x as inline base64 (~1.8 KB HTML vs ~865 KB).
        // Text-only / 3rd-party themes (JustLight, Minimal, FAB, Paper) stay cleanly text-only.
        return '<style>'
            . '/* 1. Default: hide icon on text-only & 3rd-party themes */'
            . '.menu-htr-v2 .nav-link::before,.menu-htr-v2 > a::before{display:none !important;}'
            . '/* 2. Webtrees default & Modern */'
            . '.wt-theme-webtrees .menu-htr-v2 .nav-link::before,.wt-theme-webtrees .menu-htr-v2 > a::before,'
            . '.wt-theme-modern .menu-htr-v2 .nav-link::before,.wt-theme-modern .menu-htr-v2 > a::before{'
            . 'content:"" !important;display:block !important;width:57.2px !important;height:56.2px !important;margin:0 auto !important;'
            . 'background-color:transparent !important;border:none !important;box-shadow:none !important;border-radius:0 !important;'
            . 'background-image:url("' . $iconUrl . '") !important;background-repeat:no-repeat !important;background-position:center center !important;background-size:contain !important;}'
            . '/* 3. Xenea */'
            . '.wt-theme-xenea .menu-htr-v2 .nav-link::before,.wt-theme-xenea .menu-htr-v2 > a::before{'
            . 'content:"" !important;display:block !important;width:28px !important;height:28px !important;margin:0 auto 6px auto !important;'
            . 'background-color:#ffffff !important;border:1px solid #a6a6a6 !important;border-radius:4px !important;box-shadow:0 1px 2px rgba(0,0,0,0.08) !important;'
            . 'background-image:url("' . $iconUrl . '") !important;background-repeat:no-repeat !important;background-position:center center !important;background-size:22px 22px !important;}'
            . '/* 4. Clouds */'
            . '.wt-theme-clouds .menu-htr-v2 .nav-link::before,.wt-theme-clouds .menu-htr-v2 > a::before{'
            . 'content:"" !important;display:block !important;width:22px !important;height:22px !important;margin:0 auto 4px auto !important;'
            . 'background-color:#ffffff !important;border:1px solid #5b82a6 !important;border-radius:3px !important;box-shadow:0 1px 3px rgba(0,0,0,0.15) !important;'
            . 'background-image:url("' . $iconUrl . '") !important;background-repeat:no-repeat !important;background-position:center center !important;background-size:18px 18px !important;}'
            . '/* 5. Colors */'
            . '.wt-theme-colors .menu-htr-v2 .nav-link::before,.wt-theme-colors .menu-htr-v2 > a::before{'
            . 'content:"" !important;display:block !important;width:40px !important;height:40px !important;margin:0 auto !important;'
            . 'background-color:#ffffff !important;border:1px solid #555555 !important;border-radius:4px !important;box-shadow:0 1px 3px rgba(0,0,0,0.2) !important;'
            . 'background-image:url("' . $iconUrl . '") !important;background-repeat:no-repeat !important;background-position:center center !important;background-size:32px 32px !important;}'
            . '/* 6. Mobile / collapsed navbar */'
            . '@media (max-width:767.98px){'
            . '.wt-theme-webtrees .navbar-collapse .menu-htr-v2 .nav-link::before,.wt-theme-webtrees .navbar-collapse .menu-htr-v2 > a::before,'
            . '.wt-theme-modern .navbar-collapse .menu-htr-v2 .nav-link::before,.wt-theme-modern .navbar-collapse .menu-htr-v2 > a::before,'
            . '.wt-theme-xenea .navbar-collapse .menu-htr-v2 .nav-link::before,.wt-theme-xenea .navbar-collapse .menu-htr-v2 > a::before,'
            . '.wt-theme-clouds .navbar-collapse .menu-htr-v2 .nav-link::before,.wt-theme-clouds .navbar-collapse .menu-htr-v2 > a::before,'
            . '.wt-theme-colors .navbar-collapse .menu-htr-v2 .nav-link::before,.wt-theme-colors .navbar-collapse .menu-htr-v2 > a::before{'
            . 'display:inline-block !important;width:1.25rem !important;height:1.25rem !important;vertical-align:middle !important;margin:0 0.4rem 0 0 !important;'
            . 'background-color:transparent !important;border:none !important;box-shadow:none !important;background-size:contain !important;}}'
            . '</style>';
    }

    public function getMenu(Tree $tree): ?Menu
    {
        if (!$this->userMeetsRole($this->menuMinRole(), $tree)) {
            return null;
        }
        $url = route('module', [
            'module' => $this->name(),
            'action' => 'Projects',
            'tree'   => $tree->name(),
        ]);

        return new Menu($this->title(), $url, 'menu-htr-v2');
    }

    private function ensureMigrated(): void
    {
        if (!$this->migrated) {
            Migrations::run();
            $this->migrated = true;
        }
    }

    private function storageDir(): string
    {
        $dir = __DIR__ . '/storage/scans';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    private function repo(): Repository
    {
        $this->ensureMigrated();
        return new Repository();
    }

    private function moduleUrl(string $action, array $params = []): string
    {
        return route('module', array_merge([
            'module' => $this->name(),
            'action' => $action,
        ], $params));
    }

    private function resolveTreeName(ServerRequestInterface $request): string
    {
        $attr = $request->getAttribute('tree');
        if ($attr instanceof Tree) {
            return $attr->name();
        }
        if (is_string($attr) && $attr !== '') {
            return $attr;
        }
        $q = Validator::queryParams($request)->string('tree', '');
        if ($q !== '') {
            return $q;
        }
        $b = $request->getParsedBody();
        if (is_array($b) && !empty($b['tree'])) {
            return (string) $b['tree'];
        }
        return '';
    }

    private function treeService(): TreeService
    {
        return Registry::container()->get(TreeService::class);
    }

    private function requireAdmin(ServerRequestInterface $request): void
    {
        $treeName = $this->resolveTreeName($request);
        $tree = $treeName !== '' ? $this->treeService()->all()->get($treeName) : null;
        if ($tree instanceof Tree) {
            Auth::checkComponentAccess($this, 'menu', $tree, Auth::user());
            if (!$this->userMeetsRole($this->menuMinRole(), $tree)) {
                throw new \Fisharebest\Webtrees\Http\Exceptions\HttpAccessDeniedException();
            }
            return;
        }
        if (!Auth::isAdmin()) {
            throw new \Fisharebest\Webtrees\Http\Exceptions\HttpAccessDeniedException();
        }
    }

    /**
     * Settings (API keys & minimum menu role) stay restricted to Manager / Admin.
     */
    private function requireManagerOrAdmin(ServerRequestInterface $request): void
    {
        $treeName = $this->resolveTreeName($request);
        $tree = $treeName !== '' ? $this->treeService()->all()->get($treeName) : null;
        if ($tree instanceof Tree) {
            Auth::checkComponentAccess($this, 'menu', $tree, Auth::user());
            if (!Auth::isAdmin() && !Auth::isManager($tree)) {
                throw new \Fisharebest\Webtrees\Http\Exceptions\HttpAccessDeniedException();
            }
            return;
        }
        if (!Auth::isAdmin()) {
            throw new \Fisharebest\Webtrees\Http\Exceptions\HttpAccessDeniedException();
        }
    }

    private function treeUrl(?Tree $treeObj): string
    {
        if ($treeObj instanceof Tree) {
            try {
                return route(TreePage::class, ['tree' => $treeObj->name()]);
            } catch (\Throwable) {
                return '/webtrees/tree/' . rawurlencode($treeObj->name());
            }
        }
        return '/';
    }

    private function renderView(string $template, array $data = []): string
    {
        $treeName = (string) ($data['tree'] ?? '');
        $treeObj = $treeName !== '' ? $this->treeService()->all()->get($treeName) : $this->treeService()->all()->first();
        $data['moduleName']  = $this->name();
        $data['moduleUrl']   = fn(string $action, array $params = []): string => $this->moduleUrl($action, $params);
        $data['webtreesUrl'] = $this->treeUrl($treeObj);
        $data['inlineCss']   = (string) @file_get_contents(__DIR__ . '/resources/css/htr-v2.css');
        $jsParts = [
            (string) @file_get_contents(__DIR__ . '/resources/js/editor-utils.js'),
            (string) @file_get_contents(__DIR__ . '/resources/js/editor-undo.js'),
            (string) @file_get_contents(__DIR__ . '/resources/js/editor-canvas.js'),
            (string) @file_get_contents(__DIR__ . '/resources/js/editor-text.js'),
            (string) @file_get_contents(__DIR__ . '/resources/js/editor-meta.js'),
            (string) @file_get_contents(__DIR__ . '/resources/js/editor-bars.js'),
            (string) @file_get_contents(__DIR__ . '/resources/js/editor-baselines.js'),
            (string) @file_get_contents(__DIR__ . '/resources/js/editor-ocr.js'),
            (string) @file_get_contents(__DIR__ . '/resources/js/editor.js'),
        ];
        $data['inlineJs']    = implode("\n", $jsParts);
        $data['csrf']        = csrf_field();
        $data['tr']          = static fn(string $key, array $params = []): string => LocaleHelper::tr($key, $params);
        $data['langCode']    = LocaleHelper::current();

        extract($data, EXTR_SKIP);
        ob_start();
        require __DIR__ . '/resources/views/' . $template . '.phtml';
        return (string) ob_get_clean();
    }

    /**
     * Wraps our rendered view inside the native Webtrees page layout (header, menu, theme, footer).
     * Falls back cleanly to standalone HTML if no tree layout is available.
     */
    private function pageResponse(string $html, string $title, string $treeName = '', ?ServerRequestInterface $request = null): ResponseInterface
    {
        $trees = $this->treeService()->all();
        $treeObj = $treeName !== '' ? $trees->get($treeName) : $trees->first();

        if ($treeObj instanceof Tree && function_exists('view')) {
            // Collect inline <style> blocks from <head>
            $styles = '';
            if (preg_match_all('/<style\b[^>]*>.*?<\/style>/is', $html, $sm)) {
                $styles = implode("\n", $sm[0]);
            }
            // Extract <body> inner HTML (keeps our topbar, cards, modals and inline <script>s)
            $inner = $html;
            if (preg_match('/<body[^>]*>(.*)<\/body>/is', $html, $bm)) {
                $inner = $bm[1];
            }
            // Inject "← Webtrees" backlink into our HTR sub-topbar if not already present
            $wtUrl = htmlspecialchars($this->treeUrl($treeObj), ENT_QUOTES, 'UTF-8');
            if (!str_contains($inner, 'htr-back-webtrees')) {
                $backLink = '<a class="htr-back-webtrees" href="' . $wtUrl . '" style="color:#93c5fd;font-weight:600">' . htmlspecialchars(LocaleHelper::tr('nav.back_webtrees'), ENT_QUOTES, 'UTF-8') . '</a>';
                $inner = (string) preg_replace('/(<div class="htr-topbar">\s*<div>)/i', '$1' . $backLink . ' ', $inner, 1);
            }

            $content = $styles . '<div class="htr-v2-shell">' . $inner . '</div>';
            try {
                $viewData = [
                    'title'   => $title,
                    'tree'    => $treeObj,
                    'content' => $content,
                ];
                if ($request !== null) {
                    $viewData['request'] = $request;
                }
                return response(view('layouts/default', $viewData));
            } catch (\Throwable $e) {
                error_log('[ChurchBookHTR] layouts/default failed: ' . $e->getMessage());
            }
        }

        return response($html);
    }

    // -------------------------------------------------------------------------
    // Assets & Images
    // -------------------------------------------------------------------------

    public function getAssetAction(ServerRequestInterface $request): ResponseInterface
    {
        $file = ltrim(str_replace(['..', '\\'], ['', '/'], Validator::queryParams($request)->string('file', '')), '/');
        $allowed = [
            'css/htr-v2.css'      => 'text/css; charset=utf-8',
            'js/editor-utils.js'  => 'application/javascript; charset=utf-8',
            'js/editor-undo.js'   => 'application/javascript; charset=utf-8',
            'js/editor-canvas.js' => 'application/javascript; charset=utf-8',
            'js/editor-text.js'   => 'application/javascript; charset=utf-8',
            'js/editor-meta.js'   => 'application/javascript; charset=utf-8',
            'js/editor-bars.js'      => 'application/javascript; charset=utf-8',
            'js/editor-baselines.js' => 'application/javascript; charset=utf-8',
            'js/editor-ocr.js'       => 'application/javascript; charset=utf-8',
            'js/editor.js'           => 'application/javascript; charset=utf-8',
            'images/htr-icon.png' => 'image/png',
        ];
        if (!isset($allowed[$file])) {
            return response('Not found', 404);
        }
        $path = __DIR__ . '/resources/' . $file;
        if (!is_file($path)) {
            return response('Not found', 404);
        }
        return response((string) file_get_contents($path), 200, ['Content-Type' => $allowed[$file]]);
    }

    public function getScanImageAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $pageId = Validator::queryParams($request)->integer('page_id', 0);
        $page = $this->repo()->getPage($pageId);
        if (!$page || !is_file((string) $page->storage_path)) {
            return response('Scan not found', 404);
        }
        $mime = mime_content_type((string) $page->storage_path) ?: 'image/jpeg';
        return response((string) file_get_contents((string) $page->storage_path), 200, ['Content-Type' => $mime]);
    }

    // -------------------------------------------------------------------------
    // Projects
    // -------------------------------------------------------------------------

    public function getConfigLink(): string
    {
        return $this->moduleUrl('AdminConfig');
    }

    public function getAdminConfigAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireManagerOrAdmin($request);
        $tree = $this->resolveTreeName($request);
        $dbStatus = Migrations::status();

        $html = $this->renderView('install', [
            'title'    => 'ChurchBook HTR – Einrichtung',
            'tree'     => $tree,
            'dbStatus' => $dbStatus,
            'error'    => Validator::queryParams($request)->string('error', ''),
            'savedMsg' => Validator::queryParams($request)->string('saved_msg', ''),
        ]);
        return $this->pageResponse($html, 'ChurchBook HTR – Einrichtung', $tree, $request);
    }

    public function postInstallTablesAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireManagerOrAdmin($request);
        $body = (array) ($request->getParsedBody() ?? []);
        $tree = (string) ($body['tree'] ?? $this->resolveTreeName($request));
        $res = Migrations::runForced();

        if (!empty($res['success'])) {
            $cnt = count($res['created']);
            $msg = $cnt > 0
                ? "Erfolgreich {$cnt} Tabelle(n) angelegt: " . implode(', ', $res['created']) . '.'
                : 'Alle benötigten HTR-Tabellen sind bereits vorhanden.';
            HtrLogger::info(__DIR__, 'Migrations', $msg);
            return redirect($this->moduleUrl('AdminConfig', ['tree' => $tree, 'saved_msg' => $msg]));
        }
        $err = 'Fehler beim Anlegen der Tabellen: ' . ($res['error'] ?? 'Unbekannter Fehler');
        HtrLogger::error(__DIR__, 'Migrations', $err);
        return redirect($this->moduleUrl('AdminConfig', ['tree' => $tree, 'error' => $err]));
    }

    public function getProjectsAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $tree = $this->resolveTreeName($request);
        if (!Migrations::allTablesExist()) {
            return redirect($this->moduleUrl('AdminConfig', ['tree' => $tree]));
        }
        $repo = $this->repo();
        $treesAll = $this->treeService()->all();
        $allProjects = $repo->listProjects();
        $projects = [];
        foreach ($allProjects as $p) {
            $pTree = !empty($p->tree_name) ? $treesAll->get((string) $p->tree_name) : null;
            if (!$this->canAccessProject($p, $pTree instanceof Tree ? $pTree : null, $repo)) {
                continue;
            }
            $p->page_count = $repo->countPagesForProject((int) $p->id);
            $p->team_count = count($repo->listProjectMembers((int) $p->id));
            $projects[] = $p;
        }

        $html = $this->renderView('projects', [
            'title'      => 'HTR-Projekte',
            'tree'       => $tree,
            'trees'      => $this->treeService()->all()->keys()->all(),
            'projects'   => $projects,
            'languages'  => Languages::options(),
            'entryTypes' => EntryTypes::options(),
            'layouts'    => LayoutTypes::options(),
            'error'      => Validator::queryParams($request)->string('error', ''),
        ]);
        return $this->pageResponse($html, 'HTR-Projekte', $tree, $request);
    }

    public function postCreateProjectAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $body = (array) ($request->getParsedBody() ?? []);
        $name = trim((string) ($body['name'] ?? ''));
        $tree = trim((string) ($body['tree_name'] ?? ''));
        if ($name === '') {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree, 'error' => 'Projektname fehlt']));
        }
        $lang   = Languages::isValid((string) ($body['default_language'] ?? '')) ? (string) $body['default_language'] : 'de_kurrent';
        $type   = EntryTypes::isValid((string) ($body['default_entry_type'] ?? '')) ? (string) $body['default_entry_type'] : 'taufe';
        $layout = LayoutTypes::isValid((string) ($body['default_layout'] ?? '')) ? (string) $body['default_layout'] : 'auto';

        $id = $this->repo()->createProject([
            'name'               => $name,
            'tree_name'          => $tree,
            'source_xref'        => (string) ($body['source_xref'] ?? ''),
            'default_language'   => $lang,
            'default_entry_type' => $type,
            'default_layout'     => $layout,
            'description'        => (string) ($body['description'] ?? ''),
        ]);

        return redirect($this->moduleUrl('ProjectDetail', ['id' => $id, 'tree' => $tree]));
    }

    public function postUpdateProjectSourceAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $body = (array) ($request->getParsedBody() ?? []);
        $id = (int) ($body['project_id'] ?? 0);
        $tree = (string) ($body['tree'] ?? '');
        if ($id > 0) {
            $this->repo()->updateProjectSource($id, (string) ($body['source_xref'] ?? ''));
        }
        return redirect($this->moduleUrl('ProjectDetail', ['id' => $id, 'tree' => $tree, 'saved' => '1']));
    }

    private function decodeLines(array $rows): array
    {
        foreach ($rows as $row) {
            $row->baseline = null;
            if (!empty($row->baseline_json)) {
                $dec = json_decode((string) $row->baseline_json, true);
                if (is_array($dec) && count($dec) >= 2) {
                    $row->baseline = $dec;
                }
            }
        }
        return $rows;
    }

    public function postAutoDetectBlocksAction(ServerRequestInterface $request): ResponseInterface
    {
        @set_time_limit(300);
        $this->requireAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true) ?: (array) ($request->getParsedBody() ?? []);
        $pageId = (int) ($payload['page_id'] ?? 0);
        $providerId = trim((string) ($payload['provider'] ?? 'gd'));
        $page = $repo->getPage($pageId);
        if (!$page || !is_file((string) $page->storage_path)) {
            return response(json_encode(['success' => false, 'error' => 'Seite nicht gefunden.'], JSON_UNESCAPED_UNICODE), 404, ['Content-Type' => 'application/json']);
        }
        $reqLayout = (string) ($payload['layout_type'] ?? $page->layout_type);
        $reqSplit = isset($payload['split_ratio']) ? max(0.15, min(0.85, (float) $payload['split_ratio'])) : (float) $page->split_ratio;
        $marginLeft = isset($payload['margin_left']) ? max(0.0, min(0.4, (float) $payload['margin_left'])) : 0.0;
        $marginRight = isset($payload['margin_right']) ? max(0.0, min(0.4, (float) $payload['margin_right'])) : 0.0;
        $targetBlockH = isset($payload['target_block_h']) && is_numeric($payload['target_block_h'])
            ? (float) $payload['target_block_h']
            : null;
        if ($targetBlockH !== null && ($targetBlockH < 0.015 || $targetBlockH > 0.25)) {
            $targetBlockH = null;
        }

        // Stufe 1 + 2: Fast, deterministic PHP-GD half-page block segmentation (no LLM coordinate guessing)
        if ($providerId === 'gd') {
            $segmenter = new BlockSegmenter();
            $blocks = $segmenter->detectBlocks((string) $page->storage_path, $reqLayout, $reqSplit, $marginLeft, $marginRight, $targetBlockH);
            return response(json_encode([
                'success'     => true,
                'provider'    => 'php-gd (Halbseiten)',
                'layout_type' => $reqLayout,
                'split_ratio' => $reqSplit,
                'confidence'  => 0.85,
                'blocks'      => $blocks,
                'warnings'    => [],
            ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }

        $chain = ProviderChain::fromSettings($repo, __DIR__, $providerId);
        $layout = $chain->analyzeLayout((string) $page->storage_path, (string) $page->language, (string) $page->entry_type);
        $layoutType = $reqLayout !== '' && $reqLayout !== 'auto' ? $reqLayout : (string) ($layout['layout_type'] ?? $page->layout_type);
        $splitRatio = isset($payload['split_ratio']) ? $reqSplit : (float) ($layout['split_ratio'] ?? $page->split_ratio);

        $blocks = [];
        $warnings = [];
        $usedProvider = (string) ($layout['provider'] ?? 'heuristic');

        // Stufe 1: For double pages, crop LEFT and RIGHT half-pages separately for better LLM accuracy
        if (in_array($layoutType, ['double_lr', 'two_col'], true)) {
            $halves = [
                ['side' => 'left',  'x' => $marginLeft, 'w' => max(0.05, $splitRatio - $marginLeft)],
                ['side' => 'right', 'x' => $splitRatio, 'w' => max(0.05, 1.0 - $splitRatio - $marginRight)],
            ];
            $gdBlocksCache = null;
            foreach ($halves as $hf) {
                $cropPath = $this->cropBlockToTemp((string) $page->storage_path, $hf['x'], 0.0, $hf['w'], 1.0);
                $res = $chain->recognizePage($cropPath ?: (string) $page->storage_path, (string) $page->language, (string) $page->entry_type, 'blocks', 0.5);
                if ($cropPath) {
                    @unlink($cropPath);
                }
                if (!empty($res['provider']) && $res['provider'] !== 'none') {
                    $usedProvider = (string) $res['provider'];
                }
                if (!empty($res['errors'])) {
                    $warnings = array_merge($warnings, $res['errors']);
                }
                $halfBlocks = [];
                foreach (($res['blocks'] ?? []) as $b) {
                    $bx = max(0.0, min(0.95, $hf['x'] + ((float) ($b['x'] ?? 0.03)) * $hf['w']));
                    $by = max(0.0, min(0.95, (float) ($b['y'] ?? 0.05)));
                    $bw = max(0.05, min(1.0 - $bx, ((float) ($b['w'] ?? 0.94)) * $hf['w']));
                    $bh = max(0.03, min(1.0 - $by, (float) ($b['h'] ?? 0.14)));
                    $halfBlocks[] = ['side' => $hf['side'], 'x' => $bx, 'y' => $by, 'w' => $bw, 'h' => $bh];
                }
                // Guard against VLMs (especially 7B local models) returning 1 giant block covering the whole half-page
                $maxH = $halfBlocks !== [] ? max(array_column($halfBlocks, 'h')) : 0.0;
                if ($halfBlocks === [] || (count($halfBlocks) <= 2 && $maxH >= 0.60)) {
                    if ($gdBlocksCache === null) {
                        $gdBlocksCache = (new BlockSegmenter())->detectBlocks((string) $page->storage_path, $layoutType, $splitRatio, $marginLeft, $marginRight);
                    }
                    $gdHalf = array_values(array_filter($gdBlocksCache, static fn(array $gb): bool => $gb['side'] === $hf['side']));
                    if (count($gdHalf) > count($halfBlocks)) {
                        $halfBlocks = $gdHalf;
                        $warnings[] = "Seite {$hf['side']}: KI lieferte nur einen großen Seitenblock — automatisch per PHP-GD in " . count($gdHalf) . ' Einzel-Einträge zerlegt.';
                    }
                }
                $blocks = array_merge($blocks, $halfBlocks);
            }
        } else {
            $res = $chain->recognizePage(
                (string) $page->storage_path,
                (string) $page->language,
                (string) $page->entry_type,
                $layoutType,
                $splitRatio
            );
            $usedProvider = (string) ($res['provider'] ?? $usedProvider);
            if (!empty($res['errors'])) {
                $warnings = $res['errors'];
            }
            foreach (($res['blocks'] ?? []) as $b) {
                $side = in_array((string) ($b['side'] ?? 'full'), ['full', 'left', 'right'], true) ? (string) $b['side'] : 'full';
                $blocks[] = [
                    'side' => $side,
                    'x'    => max(0.0, min(0.95, (float) ($b['x'] ?? 0.05))),
                    'y'    => max(0.0, min(0.95, (float) ($b['y'] ?? 0.05))),
                    'w'    => max(0.05, min(1.0, (float) ($b['w'] ?? 0.42))),
                    'h'    => max(0.03, min(1.0, (float) ($b['h'] ?? 0.14))),
                ];
            }
        }

        // Clean fallback to deterministic PHP-GD half-page segmentation if LLM returned no blocks
        if ($blocks === []) {
            $segmenter = new BlockSegmenter();
            $blocks = $segmenter->detectBlocks((string) $page->storage_path, $layoutType, $splitRatio, $marginLeft, $marginRight);
            if ($blocks !== []) {
                $warnings[] = 'Fallback auf PHP-GD (Halbseiten) genutzt.';
                $usedProvider .= ' + php-gd';
            }
        }

        return response(json_encode([
            'success'     => true,
            'provider'    => $usedProvider,
            'layout_type' => $layoutType,
            'split_ratio' => $splitRatio,
            'confidence'  => (float) ($layout['confidence'] ?? 0.0),
            'blocks'      => $blocks,
            'warnings'    => $warnings,
        ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    public function postRerunPageAction(ServerRequestInterface $request): ResponseInterface
    {
        @set_time_limit(300);
        $this->requireAdmin($request);
        $repo = $this->repo();
        $body = (array) ($request->getParsedBody() ?? []);
        $pageId = (int) ($body['page_id'] ?? 0);
        $providerId = trim((string) ($body['provider'] ?? ''));
        $tree = (string) ($body['tree'] ?? '');
        $page = $repo->getPage($pageId);
        if (!$page || !is_file((string) $page->storage_path)) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree, 'error' => 'Seite nicht gefunden.']));
        }

        $chain = ProviderChain::fromSettings($repo, __DIR__, $providerId);
        $blocks = $repo->listBlocks($pageId);
        $updatedCount = 0;
        $skippedImported = 0;
        $skippedManual = 0;
        $emptyResults = 0;
        $errors = [];
        $lastProvider = $providerId ?: 'none';

        // If page has no blocks yet, run full-page recognition
        if ($blocks === []) {
            $res = $chain->recognizePage(
                (string) $page->storage_path,
                (string) $page->language,
                (string) $page->entry_type,
                (string) $page->layout_type,
                (float) $page->split_ratio
            );
            $lastProvider = (string) ($res['provider'] ?? $lastProvider);
            if (!empty($res['blocks'])) {
                $repo->saveRecognizedBlocks($pageId, $res['blocks']);
                $updatedCount = count($res['blocks']);
            } else {
                $emptyResults = 1;
            }
            if (!empty($res['errors'])) {
                $errors = $res['errors'];
            }
        } else {
            // Re-run only blocks that are NOT imported and NOT manually edited
            foreach ($blocks as $blk) {
                $blkStatus = (string) $blk->status;
                if ($blkStatus === 'imported') {
                    $skippedImported++;
                    continue;
                }
                $rawTxt = trim((string) ($blk->raw_text ?? ''));
                $corrTxt = trim((string) ($blk->corrected_text ?? ''));
                if ($blkStatus === 'edited' || ($corrTxt !== '' && $corrTxt !== $rawTxt)) {
                    $skippedManual++;
                    continue; // preserve manually transcribed/edited text
                }
                $cropPath = $this->cropBlockToTemp((string) $page->storage_path, (float) $blk->x, (float) $blk->y, (float) $blk->w, (float) $blk->h);
                // Do NOT pass foreign few-shot transcriptions on cropped single blocks: local VLMs
                // can echo verbatim text from other scans when a crop is tight or skewed.
                $res = $chain->recognizePage($cropPath ?: (string) $page->storage_path, (string) $page->language, (string) $blk->entry_type, 'single', 0.5, []);
                if ($cropPath) {
                    @unlink($cropPath);
                }
                $lastProvider = (string) ($res['provider'] ?? $lastProvider);
                if (!empty($res['errors'])) {
                    $errors = array_merge($errors, $res['errors']);
                }
                if (empty($res['blocks'])) {
                    $emptyResults++;
                    continue;
                }
                $texts = [];
                $lines = [];
                $entities = [];
                foreach ($res['blocks'] as $rb) {
                    $t = trim((string) ($rb['text'] ?? ''));
                    if ($t !== '') {
                        $texts[] = $t;
                    }
                    foreach (($rb['lines'] ?? []) as $ln) {
                        $lines[] = [
                            'x'          => (float) $blk->x + ((float) ($ln['x'] ?? 0.02)) * (float) $blk->w,
                            'y'          => (float) $blk->y + ((float) ($ln['y'] ?? 0.05)) * (float) $blk->h,
                            'w'          => max(0.01, ((float) ($ln['w'] ?? 0.96)) * (float) $blk->w),
                            'h'          => max(0.01, ((float) ($ln['h'] ?? 0.08)) * (float) $blk->h),
                            'text'       => (string) ($ln['text'] ?? ''),
                            'confidence' => (float) ($ln['confidence'] ?? 0.5),
                        ];
                    }
                    foreach (($rb['entities'] ?? []) as $ent) {
                        if (!empty($ent['value'])) {
                            $entities[] = $ent;
                        }
                    }
                }
                $merged = implode("\n", $texts);
                if ($merged === '' && $lines === []) {
                    $emptyResults++;
                    continue;
                }
                if ($entities === [] && $merged !== '') {
                    $entities = (new EntityExtractor())->extract($merged, (string) $blk->entry_type);
                }
                // Never wipe existing text completely; only merge uncertain words (?, [?], ...)
                $existingTxt = (string) ($blk->corrected_text ?? '');
                if (trim($existingTxt) !== '') {
                    $repo->updateBlockRecognition((int) $blk->id, $merged, 0.75, $lines, $entities, true);
                    if (TextMerge::hasUncertainTokens($existingTxt)) {
                        $mRes = TextMerge::mergeUncertainWords($existingTxt, $merged);
                        if ($mRes['replaced'] !== []) {
                            $repo->updateBlockGeometryAndText((int) $blk->id, ['corrected_text' => $mRes['merged']]);
                            $reEnt = (new EntityExtractor())->extract($mRes['merged'], (string) $blk->entry_type);
                            if ($reEnt !== []) {
                                $repo->replaceBlockEntities((int) $blk->id, $reEnt);
                            }
                        }
                    }
                } else {
                    $repo->updateBlockRecognition((int) $blk->id, $merged, 0.75, $lines, $entities, false);
                }
                $updatedCount++;
            }
        }

        $repo->updatePage($pageId, [
            'provider_used' => $lastProvider !== 'none' ? $lastProvider : (string) $page->provider_used,
            'error_message' => $errors !== [] ? implode(' | ', array_unique($errors)) : null,
            'status'        => 'ready',
        ]);

        if ($updatedCount > 0) {
            $msg = "Erkennung abgeschlossen ({$updatedCount} Block/Blöcke über {$lastProvider}).";
        } else {
            $reasons = [];
            if ($skippedImported > 0) {
                $reasons[] = "{$skippedImported} bereits importiert";
            }
            if ($skippedManual > 0) {
                $reasons[] = "{$skippedManual} manuell bearbeitet";
            }
            if ($emptyResults > 0) {
                $reasons[] = "{$emptyResults} ohne Text-Antwort von {$lastProvider}";
            }
            $msg = 'Keine offenen Blöcke aktualisiert'
                . ($reasons !== [] ? ' (' . implode(', ', $reasons) . ')' : '')
                . '.'
                . ($errors !== [] ? ' Fehler: ' . implode(' | ', array_unique($errors)) : '');
        }
        HtrLogger::info(__DIR__, 'RerunPage', $msg, [
            'page_id'          => $pageId,
            'provider'         => $lastProvider,
            'updated'          => $updatedCount,
            'skipped_imported' => $skippedImported,
            'skipped_manual'   => $skippedManual,
            'empty_results'    => $emptyResults,
        ]);

        return redirect($this->moduleUrl('ProjectDetail', [
            'id'    => (int) $page->project_id,
            'tree'  => $tree,
            $updatedCount > 0 ? 'saved_msg' : 'error' => $msg,
        ]));
    }

    public function postDeletePageAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireManagerOrAdmin($request);
        $repo = $this->repo();
        $body = (array) ($request->getParsedBody() ?? []);
        $pageId = (int) ($body['page_id'] ?? 0);
        $tree = (string) ($body['tree'] ?? '');
        $page = $pageId > 0 ? $repo->getPage($pageId) : null;
        if (!$page) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree, 'error' => 'Seite nicht gefunden.']));
        }
        $projectId = (int) $page->project_id;
        $storagePath = (string) ($page->storage_path ?? '');
        $repo->deletePage($pageId);
        $baseDir = realpath($this->storageDir());
        $realFile = $storagePath !== '' ? realpath($storagePath) : false;
        if ($baseDir !== false && $realFile !== false && str_starts_with($realFile, $baseDir . DIRECTORY_SEPARATOR) && is_file($realFile)) {
            @unlink($realFile);
        }
        HtrLogger::info(__DIR__, 'DeletePage', 'Seite gelöscht', ['page_id' => $pageId, 'file' => (string) $page->filename]);
        return redirect($this->moduleUrl('ProjectDetail', [
            'id'        => $projectId,
            'tree'      => $tree,
            'saved_msg' => "Seite „{$page->filename}“ wurde gelöscht.",
        ]));
    }

    public function getProjectDetailAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $id   = Validator::queryParams($request)->integer('id', 0);
        $tree = $this->resolveTreeName($request);
        $project = $repo->getProject($id);
        if (!$project) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree]));
        }

        $exporter = new TrainingDatasetExporter(__DIR__, $repo);
        $effectiveTree = !empty($project->tree_name) ? (string) $project->tree_name : $tree;
        $treeObj = $this->treeService()->all()->get($effectiveTree);
        if (!$this->canAccessProject($project, $treeObj instanceof Tree ? $treeObj : null, $repo)) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree, 'error' => LocaleHelper::tr('team.no_access')]));
        }

        $canManageTeam = Auth::isAdmin() || ($treeObj instanceof Tree && Auth::isManager($treeObj));
        $userService = Registry::container()->get(\Fisharebest\Webtrees\Services\UserService::class);
        $membersRaw = $repo->listProjectMembers($id);
        $memberIds = [];
        $teamMembers = [];
        foreach ($membersRaw as $m) {
            $uid = (int) $m->user_id;
            $memberIds[$uid] = true;
            $uObj = $userService->find($uid);
            $teamMembers[] = (object) [
                'user_id'   => $uid,
                'name'      => $uObj !== null ? (trim($uObj->realName()) !== '' ? $uObj->realName() : $uObj->userName()) : ('User #' . $uid),
                'user_name' => $uObj !== null ? $uObj->userName() : '',
                'has_tree'  => ($uObj !== null && $treeObj instanceof Tree) ? $this->userHasTreeAccess($treeObj, $uObj) : true,
            ];
        }
        $availableUsers = [];
        if ($canManageTeam && $treeObj instanceof Tree) {
            foreach ($userService->all() as $cand) {
                if (isset($memberIds[$cand->id()])) {
                    continue;
                }
                if (!$this->userHasTreeAccess($treeObj, $cand)) {
                    continue;
                }
                $availableUsers[] = (object) [
                    'user_id' => $cand->id(),
                    'name'    => trim($cand->realName()) !== '' ? $cand->realName() : $cand->userName(),
                    'user_name' => $cand->userName(),
                ];
            }
        }

        $uncertainBlocks = [];
        $latestImports = $repo->listLatestImportsByProject($id);
        foreach ($repo->listBlocksForProject($id) as $ub) {
            $txt = trim((string) ($ub->corrected_text ?? ''));
            if ($txt === '') {
                continue;
            }
            $tokens = CitationFormatter::findUncertainTokens($txt);
            if ($tokens === []) {
                continue;
            }
            $importXref = '';
            $importUrl = '';
            $impRow = $latestImports[(int) $ub->id] ?? null;
            if ($impRow !== null && !empty($impRow->xref)) {
                $importXref = (string) $impRow->xref;
                if ($treeObj instanceof Tree) {
                    $rec = Registry::individualFactory()->make($importXref, $treeObj)
                        ?? Registry::familyFactory()->make($importXref, $treeObj);
                    if ($rec !== null) {
                        $importUrl = $rec->url();
                    }
                }
            }
            $flat = (string) preg_replace('/\s+/u', ' ', $txt);
            $uncertainBlocks[] = (object) [
                'block_id'    => (int) $ub->id,
                'page_id'     => (int) $ub->page_id,
                'filename'    => (string) $ub->filename,
                'block_no'    => ((int) ($ub->sort_order ?? 0)) + 1,
                'side'        => (string) ($ub->side ?? 'full'),
                'status'      => (string) ($ub->status ?? 'detected'),
                'import_xref' => $importXref,
                'import_url'  => $importUrl,
                'tokens'      => $tokens,
                'excerpt'     => mb_substr($flat, 0, 140) . (mb_strlen($flat, 'UTF-8') > 140 ? '…' : ''),
            ];
        }

        $html = $this->renderView('project_detail', [
            'title'           => $project->name,
            'tree'            => $effectiveTree,
            'project'         => $project,
            'pages'           => $repo->listPages($id),
            'uncertainBlocks' => $uncertainBlocks,
            'teamMembers'     => $teamMembers,
            'availableUsers' => $availableUsers,
            'canManageTeam'  => $canManageTeam,
            'currentUserId'  => Auth::user()->id(),
            'trainingStats'  => $exporter->statsForProject($id),
            'languages'      => Languages::options(),
            'entryTypes'     => EntryTypes::options(),
            'layouts'        => LayoutTypes::options(),
            'error'          => Validator::queryParams($request)->string('error', ''),
            'saved'          => Validator::queryParams($request)->string('saved', '') === '1',
            'savedMsg'       => Validator::queryParams($request)->string('saved_msg', ''),
        ]);
        return $this->pageResponse($html, (string) $project->name, $effectiveTree, $request);
    }

    public function postAddTeamMemberAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireManagerOrAdmin($request);
        $repo = $this->repo();
        $body = (array) ($request->getParsedBody() ?? []);
        $projectId = (int) ($body['project_id'] ?? 0);
        $userId = (int) ($body['user_id'] ?? 0);
        $tree = (string) ($body['tree'] ?? '');
        $project = $repo->getProject($projectId);
        if (!$project) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree, 'error' => 'Projekt nicht gefunden.']));
        }
        $effectiveTree = !empty($project->tree_name) ? (string) $project->tree_name : $tree;
        $treeObj = $this->treeService()->all()->get($effectiveTree);
        $userService = Registry::container()->get(\Fisharebest\Webtrees\Services\UserService::class);
        $cand = $userId > 0 ? $userService->find($userId) : null;
        if ($cand === null) {
            return redirect($this->moduleUrl('ProjectDetail', ['id' => $projectId, 'tree' => $effectiveTree, 'error' => LocaleHelper::tr('team.user_not_found')]));
        }
        if ($treeObj instanceof Tree && !$this->userHasTreeAccess($treeObj, $cand)) {
            return redirect($this->moduleUrl('ProjectDetail', ['id' => $projectId, 'tree' => $effectiveTree, 'error' => LocaleHelper::tr('team.user_no_tree_rights')]));
        }
        $repo->addProjectMember($projectId, $userId, Auth::user()->id());
        $label = trim($cand->realName()) !== '' ? $cand->realName() : $cand->userName();
        $msg = LocaleHelper::tr('team.member_added', ['name' => $label]);
        if ((string) ($body['return_to'] ?? '') === 'team') {
            return redirect($this->moduleUrl('Team', ['tree' => $effectiveTree, 'saved_msg' => $msg]));
        }
        return redirect($this->moduleUrl('ProjectDetail', ['id' => $projectId, 'tree' => $effectiveTree, 'saved_msg' => $msg]));
    }

    public function postRemoveTeamMemberAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireManagerOrAdmin($request);
        $repo = $this->repo();
        $body = (array) ($request->getParsedBody() ?? []);
        $projectId = (int) ($body['project_id'] ?? 0);
        $userId = (int) ($body['user_id'] ?? 0);
        $tree = (string) ($body['tree'] ?? '');
        $project = $projectId > 0 ? $repo->getProject($projectId) : null;
        $effectiveTree = ($project && !empty($project->tree_name)) ? (string) $project->tree_name : $tree;
        if ($projectId > 0 && $userId > 0) {
            $repo->removeProjectMember($projectId, $userId);
        }
        $msg = LocaleHelper::tr('team.member_removed');
        if ((string) ($body['return_to'] ?? '') === 'team') {
            return redirect($this->moduleUrl('Team', ['tree' => $effectiveTree, 'saved_msg' => $msg]));
        }
        return redirect($this->moduleUrl('ProjectDetail', ['id' => $projectId, 'tree' => $effectiveTree, 'saved_msg' => $msg]));
    }

    public function postClaimPageAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $body = (array) ($request->getParsedBody() ?? []);
        $pageId = (int) ($body['page_id'] ?? 0);
        $mode = (string) ($body['mode'] ?? 'claim');
        $tree = (string) ($body['tree'] ?? '');
        $page = $repo->getPage($pageId);
        if (!$page) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree, 'error' => 'Seite nicht gefunden.']));
        }
        $project = $repo->getProject((int) $page->project_id);
        $effectiveTree = ($project && !empty($project->tree_name)) ? (string) $project->tree_name : $tree;
        $treeObj = $this->treeService()->all()->get($effectiveTree);
        if ($project && !$this->canAccessProject($project, $treeObj instanceof Tree ? $treeObj : null, $repo)) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree, 'error' => LocaleHelper::tr('team.no_access')]));
        }

        $curUserId = Auth::user()->id();
        $isMgrOrAdmin = Auth::isAdmin() || ($treeObj instanceof Tree && Auth::isManager($treeObj));
        $curAssId = isset($page->assigned_user_id) && $page->assigned_user_id !== null ? (int) $page->assigned_user_id : 0;

        if ($mode === 'release') {
            if ($curAssId > 0 && $curAssId !== $curUserId && !$isMgrOrAdmin) {
                if ((string) ($body['return_to'] ?? '') === 'team') {
                    return redirect($this->moduleUrl('Team', ['tree' => $effectiveTree, 'error' => LocaleHelper::tr('team.no_access')]));
                }
                return redirect($this->moduleUrl('ProjectDetail', ['id' => (int) $page->project_id, 'tree' => $effectiveTree, 'error' => LocaleHelper::tr('team.no_access')]));
            }
            $repo->setPageAssignment($pageId, null, null);
        } else {
            $repo->setPageAssignment($pageId, $curUserId, $this->currentUserDisplayName());
        }
        if ((string) ($body['return_to'] ?? '') === 'team') {
            return redirect($this->moduleUrl('Team', ['tree' => $effectiveTree]));
        }
        return redirect($this->moduleUrl('ProjectDetail', ['id' => (int) $page->project_id, 'tree' => $effectiveTree]));
    }

    public function postClaimBlockAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true) ?: (array) ($request->getParsedBody() ?? []);
        $blockId = (int) ($payload['block_id'] ?? 0);
        $mode = (string) ($payload['mode'] ?? 'claim');
        $blk = $blockId > 0 ? $repo->getBlock($blockId) : null;
        if (!$blk) {
            return response(json_encode(['success' => false, 'error' => 'Block nicht gefunden.'], JSON_UNESCAPED_UNICODE), 404, ['Content-Type' => 'application/json']);
        }
        $page = $repo->getPage((int) $blk->page_id);
        $project = $page ? $repo->getProject((int) $page->project_id) : null;
        $treeObj = ($project && !empty($project->tree_name)) ? $this->treeService()->all()->get((string) $project->tree_name) : null;
        if ($project && !$this->canAccessProject($project, $treeObj instanceof Tree ? $treeObj : null, $repo)) {
            return response(json_encode(['success' => false, 'error' => LocaleHelper::tr('team.no_access')], JSON_UNESCAPED_UNICODE), 403, ['Content-Type' => 'application/json']);
        }

        if ($mode === 'release') {
            $repo->setBlockAssignment($blockId, null, null);
            return response(json_encode([
                'success'            => true,
                'assigned_user_id'   => null,
                'assigned_user_name' => '',
                'assigned_at'        => null,
            ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }

        $uid = Auth::user()->id();
        $uname = $this->currentUserDisplayName();
        $repo->setBlockAssignment($blockId, $uid, $uname);
        return response(json_encode([
            'success'            => true,
            'assigned_user_id'   => $uid,
            'assigned_user_name' => $uname,
            'assigned_at'        => date('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    public function postExportTrainingAction(ServerRequestInterface $request): ResponseInterface
    {
        @set_time_limit(300);
        $this->requireAdmin($request);
        $repo = $this->repo();
        $body = (array) ($request->getParsedBody() ?? []);
        $projectId = (int) ($body['project_id'] ?? 0);
        $tree = (string) ($body['tree'] ?? '');
        $includeDrafts = !empty($body['include_drafts']);
        $includeUncertain = !empty($body['include_uncertain']);

        if ($projectId <= 0 || !$repo->getProject($projectId)) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree, 'error' => 'Projekt nicht gefunden.']));
        }

        $exporter = new TrainingDatasetExporter(__DIR__, $repo);
        $res = $exporter->exportProject($projectId, $includeDrafts, $includeUncertain);
        HtrLogger::info(__DIR__, 'ExportTraining', 'Trainingsdaten exportiert', [
            'project_id' => $projectId,
            'lines'      => $res['lines_exported'],
            'blocks'     => $res['blocks_exported'],
            'drafts'     => $res['drafts_exported'],
            'avg_cer'    => $res['avg_cer'],
        ]);

        $msg = sprintf(
            'Export abgeschlossen: %d Zeilen (TrOCR), %d Blöcke (VLM-JSONL)%s%s%s.',
            $res['lines_exported'],
            $res['blocks_exported'],
            $res['drafts_exported'] > 0 ? sprintf(', %d Entwürfe (separat)', $res['drafts_exported']) : '',
            $res['skipped_uncertain'] > 0 ? sprintf(', %d mit [?]/... übersprungen', $res['skipped_uncertain']) : '',
            $res['avg_cer'] !== null ? sprintf(' · Ø CER (KI vs. Korrektur): %.1f%%', $res['avg_cer']) : ''
        );

        return redirect($this->moduleUrl('ProjectDetail', [
            'id'        => $projectId,
            'tree'      => $tree,
            'saved_msg' => $msg,
        ]));
    }

    // -------------------------------------------------------------------------
    // Scan Import & Layout Analysis
    // -------------------------------------------------------------------------

    public function postUploadPageAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $body = (array) ($request->getParsedBody() ?? []);
        $projectId = (int) ($body['project_id'] ?? 0);
        $project = $repo->getProject($projectId);
        if (!$project) {
            return redirect($this->moduleUrl('Projects'));
        }
        $tree = (string) ($body['tree'] ?? $project->tree_name);

        $files = $request->getUploadedFiles();
        $upload = $files['scan'] ?? null;
        if (!$upload || $upload->getError() !== UPLOAD_ERR_OK) {
            return redirect($this->moduleUrl('ProjectDetail', ['id' => $projectId, 'tree' => $tree, 'error' => 'Upload fehlgeschlagen']));
        }

        $origName = (string) $upload->getClientFilename();
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return redirect($this->moduleUrl('ProjectDetail', ['id' => $projectId, 'tree' => $tree, 'error' => 'Bitte JPG, PNG oder WEBP hochladen (TIFF wird vom Browser nicht direkt angezeigt).']));
        }

        $projDir = $this->storageDir() . '/project_' . $projectId;
        if (!is_dir($projDir)) {
            @mkdir($projDir, 0775, true);
        }
        $target = $projDir . '/' . uniqid('scan_', true) . '.' . $ext;
        $upload->moveTo($target);

        $language = Languages::isValid((string) ($body['language'] ?? '')) ? (string) $body['language'] : (string) $project->default_language;
        $entryType = EntryTypes::isValid((string) ($body['entry_type'] ?? '')) ? (string) $body['entry_type'] : (string) $project->default_entry_type;
        $requestedLayout = LayoutTypes::isValid((string) ($body['layout_type'] ?? '')) ? (string) $body['layout_type'] : (string) $project->default_layout;

        $res = $this->finalizeUploadedScan($repo, $project, $target, $origName, $language, $entryType, $requestedLayout, $tree);
        if (!$res['success']) {
            return redirect($this->moduleUrl('ProjectDetail', ['id' => $projectId, 'tree' => $tree, 'error' => $res['error']]));
        }
        return redirect($res['redirect']);
    }

    /**
     * Chunked image upload endpoint (default 512 KB chunks from browser).
     * Bypasses strict 1 MB reverse-proxy limits (e.g. default Nginx client_max_body_size)
     * with ZERO image quality loss. Also used for clipboard copy/paste snippets.
     */
    public function postUploadPageChunkAction(ServerRequestInterface $request): ResponseInterface
    {
        @set_time_limit(300);
        $this->requireAdmin($request);
        $repo = $this->repo();
        $body = (array) ($request->getParsedBody() ?? []);
        $projectId = (int) ($body['project_id'] ?? 0);
        $project = $repo->getProject($projectId);
        if (!$project) {
            return response(json_encode(['success' => false, 'error' => 'Projekt nicht gefunden.'], JSON_UNESCAPED_UNICODE), 404, ['Content-Type' => 'application/json']);
        }
        $tree = (string) ($body['tree'] ?? $project->tree_name);

        $uploadId = (string) preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($body['upload_id'] ?? ''));
        $chunkIndex = (int) ($body['chunk_index'] ?? -1);
        $totalChunks = (int) ($body['total_chunks'] ?? 0);
        $origName = basename(str_replace('\\', '/', (string) ($body['filename'] ?? 'scan.png')));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext === '') {
            $ext = 'png';
            $origName .= '.png';
        }
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return response(json_encode(['success' => false, 'error' => 'Bitte JPG, PNG oder WEBP hochladen (TIFF wird vom Browser nicht direkt angezeigt).'], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }

        if (strlen($uploadId) < 8 || $chunkIndex < 0 || $totalChunks < 1 || $totalChunks > 200 || $chunkIndex >= $totalChunks) {
            return response(json_encode(['success' => false, 'error' => 'Ungültige Chunk-Parameter.'], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }

        $files = $request->getUploadedFiles();
        $chunk = $files['chunk'] ?? null;
        if (!$chunk || $chunk->getError() !== UPLOAD_ERR_OK) {
            return response(json_encode(['success' => false, 'error' => 'Chunk-Upload fehlgeschlagen.'], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }
        if (($chunk->getSize() ?? 0) > 1024 * 1024) {
            return response(json_encode(['success' => false, 'error' => 'Einzelner Chunk ist zu groß (max. 1 MB).'], JSON_UNESCAPED_UNICODE), 413, ['Content-Type' => 'application/json']);
        }

        $chunkDir = $this->storageDir() . '/.chunks';
        if (!is_dir($chunkDir) && !@mkdir($chunkDir, 0775, true) && !is_dir($chunkDir)) {
            return response(json_encode([
                'success' => false,
                'error'   => 'Upload-Ordner nicht beschreibbar: ' . $chunkDir . ' — auf dem Server bitte Schreibrechte für www-data setzen.',
            ], JSON_UNESCAPED_UNICODE), 500, ['Content-Type' => 'application/json']);
        }
        if (!is_writable($chunkDir)) {
            return response(json_encode([
                'success' => false,
                'error'   => 'Upload-Ordner nicht beschreibbar: ' . $chunkDir . ' — auf dem Server bitte Schreibrechte für www-data setzen.',
            ], JSON_UNESCAPED_UNICODE), 500, ['Content-Type' => 'application/json']);
        }
        $prefix = 'p' . $projectId . '_' . $uploadId . '.part.';
        // Opportunistic cleanup of abandoned chunk files older than 1 hour
        if ($chunkIndex === 0) {
            $staleBefore = time() - 3600;
            foreach (glob($chunkDir . '/*.part.*') ?: [] as $oldPart) {
                if (is_file($oldPart) && (@filemtime($oldPart) ?: 0) < $staleBefore) {
                    @unlink($oldPart);
                }
            }
        }
        try {
            $chunk->moveTo($chunkDir . '/' . $prefix . $chunkIndex);
        } catch (\Throwable $e) {
            HtrLogger::error(__DIR__, 'UploadChunk', $e->getMessage(), ['project_id' => $projectId, 'chunk' => $chunkIndex]);
            return response(json_encode(['success' => false, 'error' => 'Chunk konnte nicht gespeichert werden: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE), 500, ['Content-Type' => 'application/json']);
        }

        if ($chunkIndex < $totalChunks - 1) {
            return response(json_encode([
                'success'  => true,
                'done'     => false,
                'received' => $chunkIndex + 1,
                'total'    => $totalChunks,
            ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }

        $cleanupParts = static function () use ($chunkDir, $prefix, $totalChunks): void {
            for ($i = 0; $i < $totalChunks; $i++) {
                @unlink($chunkDir . '/' . $prefix . $i);
            }
        };

        // Last chunk arrived: verify all parts exist & assemble via streaming
        $projDir = $this->storageDir() . '/project_' . $projectId;
        if (!is_dir($projDir)) {
            @mkdir($projDir, 0775, true);
        }
        $target = $projDir . '/' . uniqid('scan_', true) . '.' . $ext;
        $out = @fopen($target, 'wb');
        if ($out === false) {
            $cleanupParts();
            return response(json_encode(['success' => false, 'error' => 'Zieldatei konnte nicht angelegt werden.'], JSON_UNESCAPED_UNICODE), 500, ['Content-Type' => 'application/json']);
        }

        $totalBytes = 0;
        $maxBytes = 60 * 1024 * 1024;
        for ($i = 0; $i < $totalChunks; $i++) {
            $p = $chunkDir . '/' . $prefix . $i;
            if (!is_file($p)) {
                fclose($out);
                @unlink($target);
                $cleanupParts();
                return response(json_encode(['success' => false, 'error' => "Fehlender Dateiteil {$i}/{$totalChunks}."], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
            }
            $in = @fopen($p, 'rb');
            if ($in === false) {
                fclose($out);
                @unlink($target);
                $cleanupParts();
                return response(json_encode(['success' => false, 'error' => "Dateiteil {$i} konnte nicht gelesen werden."], JSON_UNESCAPED_UNICODE), 500, ['Content-Type' => 'application/json']);
            }
            $copied = stream_copy_to_stream($in, $out);
            fclose($in);
            $totalBytes += ($copied !== false ? $copied : 0);
            if ($copied === false || $totalBytes > $maxBytes) {
                fclose($out);
                @unlink($target);
                $cleanupParts();
                return response(json_encode(['success' => false, 'error' => 'Maximale Dateigröße (60 MB) überschritten.'], JSON_UNESCAPED_UNICODE), 413, ['Content-Type' => 'application/json']);
            }
        }
        fclose($out);
        $cleanupParts();

        $language = Languages::isValid((string) ($body['language'] ?? '')) ? (string) $body['language'] : (string) $project->default_language;
        $entryType = EntryTypes::isValid((string) ($body['entry_type'] ?? '')) ? (string) $body['entry_type'] : (string) $project->default_entry_type;
        $requestedLayout = LayoutTypes::isValid((string) ($body['layout_type'] ?? '')) ? (string) $body['layout_type'] : (string) $project->default_layout;

        $res = $this->finalizeUploadedScan($repo, $project, $target, $origName, $language, $entryType, $requestedLayout, $tree);
        if (!$res['success']) {
            return response(json_encode($res, JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }
        return response(json_encode([
            'success'  => true,
            'done'     => true,
            'redirect' => $res['redirect'],
        ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * @return array{success:bool, redirect?:string, error?:string}
     */
    private function finalizeUploadedScan(
        Repository $repo,
        object $project,
        string $target,
        string $origName,
        string $language,
        string $entryType,
        string $requestedLayout,
        string $tree
    ): array {
        $imgSize = @getimagesize($target);
        if (!$imgSize || ($imgSize[0] ?? 0) <= 0 || ($imgSize[1] ?? 0) <= 0) {
            @unlink($target);
            return ['success' => false, 'error' => 'Die hochgeladene Datei ist kein gültiges Bild.'];
        }

        // Instant upload workflow (no slow LLM call during upload!):
        // 1. Determine layout locally via requested type or aspect-ratio heuristic (< 1 ms)
        // 2. Pre-segment blocks immediately with fast PHP-GD (~200 ms)
        // 3. Always open LayoutConfirm so blocks can be reviewed/adjusted before OCR starts
        if ($requestedLayout === 'auto') {
            $ratio = $imgSize[0] / max(1, $imgSize[1]);
            $layoutType = $ratio >= 1.28 ? 'double_lr' : 'single';
            $confidence = $ratio >= 1.28 ? 0.85 : 0.75;
            $splitRatio = 0.5;
            $provider   = 'php-gd';
        } else {
            $layoutType = $requestedLayout;
            $confidence = 1.0;
            $splitRatio = 0.5;
            $provider   = 'php-gd';
        }

        $pageId = $repo->createPage([
            'project_id'        => (int) $project->id,
            'filename'          => $origName,
            'storage_path'      => $target,
            'width'             => (int) $imgSize[0],
            'height'            => (int) $imgSize[1],
            'language'          => $language,
            'entry_type'        => $entryType,
            'layout_type'       => $layoutType,
            'layout_confidence' => $confidence,
            'layout_confirmed'  => false,
            'split_ratio'       => $splitRatio,
            'status'            => 'layout_pending',
            'provider_used'     => $provider,
        ]);

        // Pre-populate blocks immediately with fast PHP-GD so the user can adjust them right away
        try {
            $preBlocks = (new BlockSegmenter())->detectBlocks($target, $layoutType, $splitRatio, 0.0, 0.0);
            if ($preBlocks !== []) {
                $toSave = [];
                foreach (array_values($preBlocks) as $i => $pb) {
                    $side = (string) ($pb['side'] ?? 'full');
                    $toSave[] = [
                        'side'         => $side,
                        'column_index' => $side === 'right' ? 1 : 0,
                        'sort_order'   => $i,
                        'entry_type'   => $entryType,
                        'x'            => (float) ($pb['x'] ?? 0.0),
                        'y'            => (float) ($pb['y'] ?? 0.0),
                        'w'            => (float) ($pb['w'] ?? 0.4),
                        'h'            => (float) ($pb['h'] ?? 0.1),
                        'text'         => '',
                        'confidence'   => 0.85,
                        'lines'        => [],
                        'entities'     => [],
                    ];
                }
                $repo->saveRecognizedBlocks($pageId, $toSave);
            }
        } catch (\Throwable $e) {
            HtrLogger::warn(__DIR__, 'UploadSegment', $e->getMessage(), ['page_id' => $pageId]);
        }

        return ['success' => true, 'redirect' => $this->moduleUrl('LayoutConfirm', ['page_id' => $pageId, 'tree' => $tree])];
    }

    public function getLayoutConfirmAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $pageId = Validator::queryParams($request)->integer('page_id', 0);
        $tree = $this->resolveTreeName($request);
        $page = $repo->getPage($pageId);
        if (!$page) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree]));
        }

        $project = $repo->getProject((int) $page->project_id);
        $effectiveTree = !empty($project->tree_name) ? (string) $project->tree_name : $tree;

        $existingBlocks = [];
        foreach ($repo->listBlocks($pageId) as $blk) {
            $status = (string) ($blk->status ?? 'detected');
            $hasText = trim((string) ($blk->corrected_text ?? '')) !== '' || trim((string) ($blk->raw_text ?? '')) !== '';
            $existingBlocks[] = [
                'id'     => (int) $blk->id,
                'side'   => (string) ($blk->side ?? 'full'),
                'x'      => (float) ($blk->x ?? 0.0),
                'y'      => (float) ($blk->y ?? 0.0),
                'w'      => (float) ($blk->w ?? 0.4),
                'h'      => (float) ($blk->h ?? 0.1),
                'status' => $status,
                'locked' => in_array($status, ['edited', 'imported'], true) || $hasText,
            ];
        }

        $html = $this->renderView('layout_confirm', [
            'title'          => 'Seitenaufteilung bestätigen',
            'tree'           => $effectiveTree,
            'page'           => $page,
            'project'        => $project,
            'existingBlocks' => $existingBlocks,
            'imageUrl'       => $this->moduleUrl('ScanImage', ['page_id' => $pageId, 'tree' => $effectiveTree]),
            'layouts'        => LayoutTypes::options(false),
        ]);
        return $this->pageResponse($html, 'Seitenaufteilung bestätigen', $effectiveTree, $request);
    }

    public function postConfirmLayoutAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $body = (array) ($request->getParsedBody() ?? []);
        $pageId = (int) ($body['page_id'] ?? 0);
        $tree = (string) ($body['tree'] ?? '');
        $page = $repo->getPage($pageId);
        if (!$page) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree]));
        }

        $layout = LayoutTypes::isValid((string) ($body['layout_type'] ?? '')) ? (string) $body['layout_type'] : 'single';
        if ($layout === 'auto') {
            $layout = 'single';
        }
        $split = max(0.15, min(0.85, (float) ($body['split_ratio'] ?? 0.5)));
        $sectionsLeft  = max(0, min(50, (int) ($body['sections_left'] ?? 1)));
        $sectionsRight = max(0, min(50, (int) ($body['sections_right'] ?? 1)));
        $marginLeft    = max(0.0, min(0.45, (float) ($body['margin_left'] ?? 0.0)));
        $marginRight   = max(0.0, min(0.45, (float) ($body['margin_right'] ?? 0.0)));

        $customBlocks = [];
        $rawCustom = trim((string) ($body['custom_blocks_json'] ?? ''));
        if ($rawCustom !== '') {
            $decoded = json_decode($rawCustom, true);
            if (is_array($decoded)) {
                foreach (array_values($decoded) as $i => $cb) {
                    if (!is_array($cb)) {
                        continue;
                    }
                    $side = in_array((string) ($cb['side'] ?? 'full'), ['full', 'left', 'right'], true) ? (string) $cb['side'] : 'full';
                    $customBlocks[] = [
                        'id'           => isset($cb['id']) ? (int) $cb['id'] : 0,
                        'side'         => $side,
                        'column_index' => $side === 'right' ? 1 : 0,
                        'sort_order'   => $i,
                        'entry_type'   => (string) $page->entry_type,
                        'x'            => max(0.0, min(0.98, (float) ($cb['x'] ?? 0.0))),
                        'y'            => max(0.0, min(0.98, (float) ($cb['y'] ?? 0.0))),
                        'w'            => max(0.02, min(1.0, (float) ($cb['w'] ?? 0.4))),
                        'h'            => max(0.012, min(1.0, (float) ($cb['h'] ?? 0.1))),
                        'text'         => '',
                        'confidence'   => 1.0,
                        'lines'        => [],
                        'entities'     => [],
                    ];
                }
            }
        }

        $repo->updatePage($pageId, [
            'layout_type'      => $layout,
            'split_ratio'      => $split,
            'layout_confirmed' => true,
            'status'           => 'recognizing',
        ]);

        $chain = ProviderChain::fromSettings($repo, __DIR__);
        if ($customBlocks !== []) {
            $existingById = [];
            foreach ($repo->listBlocks($pageId) as $eb) {
                $existingById[(int) $eb->id] = $eb;
            }
            $hasExistingIds = false;
            foreach ($customBlocks as $cb) {
                if ((int) ($cb['id'] ?? 0) > 0 && isset($existingById[(int) $cb['id']])) {
                    $hasExistingIds = true;
                    break;
                }
            }

            if ($hasExistingIds) {
                // Preserve existing/manual blocks (text, status, lines, entities, imports);
                // only update geometry for kept IDs, insert new blocks, and delete explicitly removed ones.
                $keptIds = [];
                foreach ($customBlocks as $i => $cb) {
                    $cid = (int) ($cb['id'] ?? 0);
                    if ($cid > 0 && isset($existingById[$cid])) {
                        $keptIds[$cid] = true;
                        $repo->updateBlockGeometryAndText($cid, [
                            'side'         => $cb['side'],
                            'column_index' => $cb['column_index'],
                            'sort_order'   => $i,
                            'x'            => $cb['x'],
                            'y'            => $cb['y'],
                            'w'            => $cb['w'],
                            'h'            => $cb['h'],
                        ]);
                    } else {
                        $repo->createBlock($pageId, [
                            'side'         => $cb['side'],
                            'column_index' => $cb['column_index'],
                            'sort_order'   => $i,
                            'entry_type'   => $cb['entry_type'],
                            'x'            => $cb['x'],
                            'y'            => $cb['y'],
                            'w'            => $cb['w'],
                            'h'            => $cb['h'],
                        ]);
                    }
                }
                foreach ($existingById as $eid => $eb) {
                    if (!isset($keptIds[$eid]) && (string) ($eb->status ?? '') !== 'imported') {
                        $repo->deleteBlock($eid);
                    }
                }
            } else {
                $repo->saveRecognizedBlocks($pageId, $customBlocks);
            }
            $repo->updatePage($pageId, [
                'status'        => 'ready',
                'provider_used' => 'manual',
                'error_message' => null,
            ]);
        } else {
            $this->runRecognition($repo, $pageId, $chain, $sectionsLeft, $sectionsRight, $marginLeft, $marginRight);
        }

        return redirect($this->moduleUrl('Editor', ['page_id' => $pageId, 'tree' => $tree]));
    }

    private function runRecognition(
        Repository $repo,
        int $pageId,
        ProviderChain $chain,
        int $sectionsLeft = 1,
        int $sectionsRight = 1,
        float $marginLeft = 0.0,
        float $marginRight = 0.0
    ): void {
        $page = $repo->getPage($pageId);
        if (!$page) {
            return;
        }
        $res = $chain->recognizePage(
            (string) $page->storage_path,
            (string) $page->language,
            (string) $page->entry_type,
            (string) $page->layout_type,
            (float) $page->split_ratio
        );
        $blocks = $res['blocks'];
        $provider = $res['provider'];

        // If user explicitly requested section splitting OR provider returned no structured blocks, generate clean grid blocks.
        if ($blocks === [] || ($provider === 'local_rust' && ($sectionsLeft > 1 || $sectionsRight > 1)) || ($provider === 'none' && ($sectionsLeft > 1 || $sectionsRight > 1))) {
            $blocks = $this->buildPreSplitBlocks(
                (string) $page->entry_type,
                (string) $page->layout_type,
                (float) $page->split_ratio,
                $sectionsLeft,
                $sectionsRight,
                $marginLeft,
                $marginRight
            );
        } elseif ($sectionsLeft > 1 || $sectionsRight > 1) {
            // If only placeholder text-less blocks came back from fallback, replace with user's section grid.
            $hasText = false;
            foreach ($blocks as $b) {
                if (trim((string) ($b['text'] ?? '')) !== '') {
                    $hasText = true;
                    break;
                }
            }
            if (!$hasText) {
                $blocks = $this->buildPreSplitBlocks(
                    (string) $page->entry_type,
                    (string) $page->layout_type,
                    (float) $page->split_ratio,
                    $sectionsLeft,
                    $sectionsRight,
                    $marginLeft,
                    $marginRight
                );
            }
        }

        $repo->saveRecognizedBlocks($pageId, $blocks);
        $repo->updatePage($pageId, [
            'status'        => 'ready',
            'provider_used' => $provider,
            'error_message' => !empty($res['errors']) ? implode(' | ', $res['errors']) : null,
        ]);
    }

    /**
     * Builds initial editable entry blocks for single or double-page scans based on user section counts.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildPreSplitBlocks(
        string $entryType,
        string $layoutType,
        float $splitRatio,
        int $sectionsLeft,
        int $sectionsRight,
        float $marginLeft,
        float $marginRight
    ): array {
        $blocks = [];
        $padY = 0.03;
        $usableH = 1.0 - 2 * $padY;
        $order = 0;

        if ($layoutType === 'double_lr') {
            if ($sectionsLeft > 0) {
                $lx0 = min($marginLeft, $splitRatio - 0.08);
                $lw  = max(0.06, $splitRatio - $lx0 - 0.01);
                $lh  = $usableH / $sectionsLeft;
                for ($i = 0; $i < $sectionsLeft; $i++) {
                    $blocks[] = [
                        'side' => 'left', 'column_index' => 0, 'sort_order' => $order++,
                        'entry_type' => $entryType,
                        'x' => $lx0, 'y' => $padY + $i * $lh, 'w' => $lw, 'h' => max(0.03, $lh - 0.008),
                        'text' => '', 'confidence' => 0.0, 'lines' => [], 'entities' => [],
                    ];
                }
            }

            if ($sectionsRight > 0) {
                $rx0 = min($splitRatio + 0.01, 1.0 - $marginRight - 0.08);
                $rw  = max(0.06, (1.0 - $marginRight) - $rx0);
                $rh  = $usableH / $sectionsRight;
                for ($i = 0; $i < $sectionsRight; $i++) {
                    $blocks[] = [
                        'side' => 'right', 'column_index' => 1, 'sort_order' => $order++,
                        'entry_type' => $entryType,
                        'x' => $rx0, 'y' => $padY + $i * $rh, 'w' => $rw, 'h' => max(0.03, $rh - 0.008),
                        'text' => '', 'confidence' => 0.0, 'lines' => [], 'entities' => [],
                    ];
                }
            }
            return $blocks;
        }

        $x0 = $marginLeft;
        $w  = max(0.10, 1.0 - $marginLeft - $marginRight);
        $count = $sectionsLeft;
        if ($count > 0) {
            $h = $usableH / $count;
            for ($i = 0; $i < $count; $i++) {
                $blocks[] = [
                    'side' => 'full', 'column_index' => 0, 'sort_order' => $order++,
                    'entry_type' => $entryType,
                    'x' => $x0, 'y' => $padY + $i * $h, 'w' => $w, 'h' => max(0.03, $h - 0.008),
                    'text' => '', 'confidence' => 0.0, 'lines' => [], 'entities' => [],
                ];
            }
        }
        return $blocks;
    }

    // -------------------------------------------------------------------------
    // Split-View Editor
    // -------------------------------------------------------------------------

    public function getEditorAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $pageId = Validator::queryParams($request)->integer('page_id', 0);
        $tree = $this->resolveTreeName($request);
        $page = $repo->getPage($pageId);
        if (!$page) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree]));
        }
        $project = $repo->getProject((int) $page->project_id);
        $resolvedTreeName = !empty($project->tree_name) ? (string) $project->tree_name : $tree;
        $treeObj = $this->treeService()->all()->get($resolvedTreeName);
        if ($project && !$this->canAccessProject($project, $treeObj instanceof Tree ? $treeObj : null, $repo)) {
            return redirect($this->moduleUrl('Projects', ['tree' => $tree, 'error' => LocaleHelper::tr('team.no_access')]));
        }
        $blocks = $repo->listBlocks($pageId);
        $enriched = [];
        foreach ($blocks as $b) {
            $blockImports = [];
            foreach ($repo->listImports((int) $b->id) as $imp) {
                $xref = trim((string) ($imp->xref ?? ''));
                $tType = (string) ($imp->target_type ?? 'individual');
                $impUrl = '';
                if ($xref !== '' && $treeObj instanceof Tree) {
                    if ($tType === 'family') {
                        $rec = Registry::familyFactory()->make($xref, $treeObj);
                    } else {
                        $rec = Registry::individualFactory()->make($xref, $treeObj);
                    }
                    if ($rec !== null) {
                        $impUrl = $rec->url();
                    }
                }
                $blockImports[] = [
                    'target_type' => $tType,
                    'xref'        => $xref,
                    'action'      => (string) ($imp->action ?? ''),
                    'imported_at' => (string) ($imp->imported_at ?? ''),
                    'url'         => $impUrl,
                ];
            }
            $enriched[] = [
                'id'                 => (int) $b->id,
                'side'               => (string) $b->side,
                'column_index'       => (int) $b->column_index,
                'sort_order'         => (int) $b->sort_order,
                'entry_type'         => (string) $b->entry_type,
                'x'                  => (float) $b->x,
                'y'                  => (float) $b->y,
                'w'                  => (float) $b->w,
                'h'                  => (float) $b->h,
                'raw_text'           => (string) ($b->raw_text ?? ''),
                'corrected_text'     => (string) ($b->corrected_text ?? ''),
                'status'             => (string) $b->status,
                'confidence'         => (float) $b->confidence,
                'assigned_user_id'   => isset($b->assigned_user_id) && $b->assigned_user_id !== null ? (int) $b->assigned_user_id : null,
                'assigned_user_name' => (string) ($b->assigned_user_name ?? ''),
                'assigned_at'        => $b->assigned_at ?? null,
                'lines'              => $this->decodeLines($repo->listLines((int) $b->id)),
                'entities'           => $repo->listEntities((int) $b->id),
                'imports'            => $blockImports,
            ];
        }

        $canImport = Auth::isAdmin() || ($treeObj instanceof Tree && Auth::isManager($treeObj));

        // Auto-mark a free scan as "in progress" by the current user when opened in the editor,
        // without overwriting another team member's existing claim.
        $curUid = Auth::user()->id();
        $curUname = $this->currentUserDisplayName();
        $existingPageAssId = isset($page->assigned_user_id) && $page->assigned_user_id !== null ? (int) $page->assigned_user_id : 0;
        if ($curUid > 0 && $existingPageAssId === 0) {
            $repo->setPageAssignment($pageId, $curUid, $curUname);
        }

        $html = $this->renderView('editor', [
            'title'           => 'Editor – ' . $page->filename,
            'tree'            => $resolvedTreeName,
            'project'         => $project,
            'page'            => $page,
            'blocksJson'      => json_encode($enriched, JSON_UNESCAPED_UNICODE),
            'imageUrl'        => $this->moduleUrl('ScanImage', ['page_id' => $pageId, 'tree' => $tree]),
            'entryTypes'      => EntryTypes::ALL,
            'canImport'       => $canImport,
            'initialBlockId'  => Validator::queryParams($request)->integer('block_id', 0),
            'currentUserId'   => $curUid,
            'currentUserName' => $curUname,
        ]);
        return $this->pageResponse($html, 'Editor – ' . $page->filename, $resolvedTreeName, $request);
    }

    public function postSaveBlockAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true);
        if (!is_array($payload)) {
            $payload = (array) ($request->getParsedBody() ?? []);
        }
        $blockId = (int) ($payload['block_id'] ?? 0);
        $existingBlock = $blockId > 0 ? $repo->getBlock($blockId) : null;
        if (!$existingBlock) {
            return response(json_encode(['success' => false, 'error' => 'Block nicht gefunden.']), 404, ['Content-Type' => 'application/json']);
        }

        // Collapse multiple consecutive spaces/tabs per line (keep newlines intact)
        $cleanText = (string) preg_replace('/[ \t]{2,}/u', ' ', (string) ($payload['corrected_text'] ?? ''));
        $cleanText = implode("\n", array_map(static fn(string $l): string => trim($l), preg_split('/\r\n|\r|\n/', $cleanText) ?: []));

        // Preserve 'imported' status so saving edits/lines never removes the imported checkmark
        $newStatus = ((string) ($existingBlock->status ?? '') === 'imported') ? 'imported' : 'edited';
        $update = [
            'corrected_text' => $cleanText,
            'status'         => $newStatus,
        ];
        foreach (['x', 'y', 'w', 'h'] as $coord) {
            if (isset($payload[$coord]) && is_numeric($payload[$coord])) {
                $update[$coord] = max(0.0, min(1.0, (float) $payload[$coord]));
            }
        }
        if (isset($payload['side']) && in_array((string) $payload['side'], ['full', 'left', 'right'], true)) {
            $update['side'] = (string) $payload['side'];
        }
        if (isset($payload['entry_type']) && EntryTypes::isValid((string) $payload['entry_type'])) {
            $update['entry_type'] = (string) $payload['entry_type'];
        }
        $repo->updateBlockGeometryAndText($blockId, $update);

        $savedEntities = isset($payload['entities']) && is_array($payload['entities']) ? $payload['entities'] : [];
        if ($savedEntities === [] && trim((string) ($payload['corrected_text'] ?? '')) !== '') {
            $extractor = new EntityExtractor();
            $blockEntryType = isset($payload['entry_type']) && EntryTypes::isValid((string) $payload['entry_type'])
                ? (string) $payload['entry_type']
                : (string) ($repo->getBlock($blockId)->entry_type ?? 'taufe');
            $savedEntities = $extractor->extract((string) $payload['corrected_text'], $blockEntryType, trim((string) ($payload['year'] ?? '')));
            $repo->replaceBlockEntities($blockId, $savedEntities);
        } elseif (isset($payload['entities']) && is_array($payload['entities'])) {
            $repo->replaceBlockEntities($blockId, $payload['entities']);
        }
        if (isset($payload['lines']) && is_array($payload['lines'])) {
            $cleanedLines = [];
            foreach ($payload['lines'] as $ln) {
                if (is_array($ln)) {
                    $ln['text'] = trim((string) preg_replace('/[ \t]{2,}/u', ' ', (string) ($ln['text'] ?? '')));
                    $cleanedLines[] = $ln;
                }
            }
            $repo->replaceBlockLines($blockId, $cleanedLines);
        }

        return response(json_encode([
            'success'  => true,
            'status'   => $newStatus,
            'entities' => $repo->listEntities($blockId),
        ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    public function postExtractEntitiesAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true) ?: (array) ($request->getParsedBody() ?? []);
        $blockId = (int) ($payload['block_id'] ?? 0);
        $text = (string) ($payload['text'] ?? '');
        $entryType = isset($payload['entry_type']) && EntryTypes::isValid((string) $payload['entry_type'])
            ? (string) $payload['entry_type']
            : 'taufe';

        $extractor = new EntityExtractor();
        $fallbackYear = trim((string) ($payload['year'] ?? ''));
        $entities = $extractor->extract($text, $entryType, $fallbackYear);

        if ($blockId > 0 && $repo->getBlock($blockId)) {
            $repo->replaceBlockEntities($blockId, $entities);
            $entities = $repo->listEntities($blockId);
        }

        return response(json_encode([
            'success'  => true,
            'entities' => $entities,
        ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    public function postCreateBlockAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true) ?: (array) ($request->getParsedBody() ?? []);
        $pageId = (int) ($payload['page_id'] ?? 0);
        $page = $repo->getPage($pageId);
        if (!$page) {
            return response(json_encode(['success' => false, 'error' => 'Seite nicht gefunden.']), 404, ['Content-Type' => 'application/json']);
        }

        $entryType = isset($payload['entry_type']) && EntryTypes::isValid((string) $payload['entry_type'])
            ? (string) $payload['entry_type']
            : (string) $page->entry_type;

        $blockId = $repo->createBlock($pageId, [
            'side'       => in_array((string) ($payload['side'] ?? 'full'), ['full', 'left', 'right'], true) ? (string) $payload['side'] : 'full',
            'entry_type' => $entryType,
            'x'          => (float) ($payload['x'] ?? 0.05),
            'y'          => (float) ($payload['y'] ?? 0.05),
            'w'          => (float) ($payload['w'] ?? 0.40),
            'h'          => (float) ($payload['h'] ?? 0.15),
        ]);

        return response(json_encode([
            'success' => true,
            'block'   => $repo->getBlock($blockId),
        ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    public function postDeleteBlockAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true) ?: (array) ($request->getParsedBody() ?? []);
        $blockId = (int) ($payload['block_id'] ?? 0);
        if ($blockId <= 0 || !$repo->getBlock($blockId)) {
            return response(json_encode(['success' => false, 'error' => 'Block nicht gefunden.']), 404, ['Content-Type' => 'application/json']);
        }
        $repo->deleteBlock($blockId);
        return response(json_encode(['success' => true]), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Fast local line-band detector using PHP-GD horizontal ink projection inside a block.
     * Places editable baseline polylines directly under each detected handwritten text line.
     */
    public function postDetectLinesAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true) ?: (array) ($request->getParsedBody() ?? []);
        $blockId = (int) ($payload['block_id'] ?? 0);
        $blk = $blockId > 0 ? $repo->getBlock($blockId) : null;
        if (!$blk) {
            return response(json_encode(['success' => false, 'error' => 'Block nicht gefunden.'], JSON_UNESCAPED_UNICODE), 404, ['Content-Type' => 'application/json']);
        }
        $page = $repo->getPage((int) $blk->page_id);
        if (!$page || !is_file((string) $page->storage_path)) {
            return response(json_encode(['success' => false, 'error' => 'Scan-Datei nicht gefunden.'], JSON_UNESCAPED_UNICODE), 404, ['Content-Type' => 'application/json']);
        }
        if (!function_exists('imagecreatefromstring') || !function_exists('imagecrop')) {
            return response(json_encode(['success' => false, 'error' => 'PHP-GD ist nicht verfügbar.'], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }

        $raw = @file_get_contents((string) $page->storage_path);
        $im = $raw !== false ? @imagecreatefromstring($raw) : false;
        unset($raw);
        if (!$im instanceof \GdImage) {
            return response(json_encode(['success' => false, 'error' => 'Bild konnte nicht geladen werden.'], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }
        $iw = imagesx($im);
        $ih = imagesy($im);
        $cx = max(0, min($iw - 10, (int) floor((float) $blk->x * $iw)));
        $cy = max(0, min($ih - 10, (int) floor((float) $blk->y * $ih)));
        $cw = max(10, min($iw - $cx, (int) ceil((float) $blk->w * $iw)));
        $ch = max(10, min($ih - $cy, (int) ceil((float) $blk->h * $ih)));
        $crop = @imagecrop($im, ['x' => $cx, 'y' => $cy, 'width' => $cw, 'height' => $ch]);
        unset($im);
        if (!$crop instanceof \GdImage) {
            return response(json_encode(['success' => false, 'error' => 'Block-Zuschnitt fehlgeschlagen.'], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }

        // 1) Adaptive paper background luminance (75th percentile inside block)
        $xStart = (int) ($cw * 0.04);
        $xEnd   = (int) ($cw * 0.96);
        $stepX  = max(1, (int) floor(($xEnd - $xStart) / 300));
        $bgSamples = [];
        $bgStepY = max(1, (int) floor($ch / 40));
        $bgStepX = max($stepX, (int) floor(($xEnd - $xStart) / 40));
        for ($y = 0; $y < $ch; $y += $bgStepY) {
            for ($x = $xStart; $x < $xEnd; $x += $bgStepX) {
                $rgb = imagecolorat($crop, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $bgSamples[] = (int) (($r * 299 + $g * 587 + $b * 114) / 1000);
            }
        }
        sort($bgSamples);
        $bgLum = $bgSamples !== [] ? $bgSamples[(int) floor(count($bgSamples) * 0.75)] : 220;
        $inkCutoff = max(90, min(195, (int) round($bgLum * 0.74)));

        // 2) Row ink density & horizontal ink bounds (suppress solid-black border rows)
        $rowInk = array_fill(0, $ch, 0.0);
        $rowFirstX = array_fill(0, $ch, -1);
        $rowLastX  = array_fill(0, $ch, -1);
        for ($y = 0; $y < $ch; $y++) {
            $dark = 0;
            $samples = 0;
            $firstX = -1;
            $lastX = -1;
            for ($x = $xStart; $x < $xEnd; $x += $stepX) {
                $rgb = imagecolorat($crop, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $lum = ($r * 299 + $g * 587 + $b * 114) / 1000;
                if ($lum < $inkCutoff) {
                    $dark++;
                    if ($firstX < 0) {
                        $firstX = $x;
                    }
                    $lastX = $x;
                }
                $samples++;
            }
            $density = $samples > 0 ? ($dark / $samples) : 0.0;
            if ($density > 0.72) {
                $rowInk[$y] = 0.0;
            } else {
                $rowInk[$y] = $density;
                $rowFirstX[$y] = $firstX;
                $rowLastX[$y]  = $lastX;
            }
        }

        // 3) Smooth with a small vertical window
        $smooth = array_fill(0, $ch, 0.0);
        for ($y = 0; $y < $ch; $y++) {
            $sum = 0.0;
            $cnt = 0;
            for ($k = -2; $k <= 2; $k++) {
                $yy = $y + $k;
                if ($yy >= 0 && $yy < $ch) {
                    $sum += $rowInk[$yy];
                    $cnt++;
                }
            }
            $smooth[$y] = $cnt > 0 ? ($sum / $cnt) : 0.0;
        }

        // Robust percentile threshold (immune to dark outliers & scanner borders)
        $sortedSmooth = $smooth;
        sort($sortedSmooth);
        $p25 = $sortedSmooth[(int) floor($ch * 0.25)];
        $p90 = $sortedSmooth[(int) floor($ch * 0.90)];
        $spread = max(0.0, $p90 - $p25);
        $threshold = max(0.020, min(0.16, $p25 + $spread * 0.22));
        $minBandH = max(8, (int) ($ch * 0.06));

        $bands = [];
        $inBand = false;
        $startY = 0;
        for ($y = 0; $y < $ch; $y++) {
            if ($smooth[$y] >= $threshold && !$inBand) {
                $inBand = true;
                $startY = $y;
            } elseif ($smooth[$y] < $threshold && $inBand) {
                $inBand = false;
                if (($y - $startY) >= $minBandH) {
                    $bands[] = [$startY, $y];
                }
            }
        }
        if ($inBand && ($ch - $startY) >= $minBandH) {
            $bands[] = [$startY, $ch];
        }

        // Suppress clipped neighbor-line bleed peeking in at the very top or bottom edge of the block crop
        if (count($bands) > 1) {
            $edgeMargin = max(2, (int) round($ch * 0.03));
            $bandMeta = [];
            $maxBandH = 1;
            $maxBandInk = 0.0001;
            foreach ($bands as [$by0, $by1]) {
                $bh = max(1, $by1 - $by0);
                $inkSum = 0.0;
                $fx = $cw;
                $lx = 0;
                for ($yy = $by0; $yy < $by1; $yy++) {
                    $inkSum += $smooth[$yy];
                    if ($rowFirstX[$yy] >= 0 && $rowFirstX[$yy] < $fx) {
                        $fx = $rowFirstX[$yy];
                    }
                    if ($rowLastX[$yy] > $lx) {
                        $lx = $rowLastX[$yy];
                    }
                }
                $avgInk = $inkSum / $bh;
                $span = $lx > $fx ? ($lx - $fx) : 0;
                $bandMeta[] = ['y0' => $by0, 'y1' => $by1, 'h' => $bh, 'ink' => $avgInk, 'span' => $span];
                if ($bh > $maxBandH) {
                    $maxBandH = $bh;
                }
                if ($avgInk > $maxBandInk) {
                    $maxBandInk = $avgInk;
                }
            }
            $filtered = [];
            foreach ($bandMeta as $bm) {
                $touchesEdge = ($bm['y0'] <= $edgeMargin) || ($bm['y1'] >= ($ch - $edgeMargin));
                $isClippedFragment = $touchesEdge && (
                    $bm['h'] < ($maxBandH * 0.62)
                    || $bm['ink'] < ($maxBandInk * 0.55)
                    || ($bm['span'] > 0 && $bm['span'] < ($cw * 0.45))
                );
                if (!$isClippedFragment) {
                    $filtered[] = [$bm['y0'], $bm['y1']];
                }
            }
            if ($filtered !== []) {
                $bands = $filtered;
            }
        }

        // Preserve any existing line texts in order if the user already typed some
        $existingLines = $repo->listLines($blockId);
        $detected = [];
        $padX = max(4, (int) ($cw * 0.015));
        $numSlices = 5;
        foreach ($bands as $i => [$y0, $y1]) {
            $minX = $cw;
            $maxX = 0;
            for ($yy = $y0; $yy < $y1; $yy++) {
                if ($rowFirstX[$yy] >= 0 && $rowFirstX[$yy] < $minX) {
                    $minX = $rowFirstX[$yy];
                }
                if ($rowLastX[$yy] > $maxX) {
                    $maxX = $rowLastX[$yy];
                }
            }
            if ($maxX <= $minX || ($maxX - $minX) < ($cw * 0.15)) {
                $minX = $xStart;
                $maxX = $xEnd;
            } else {
                $minX = max(0, $minX - $padX);
                $maxX = min($cw, $maxX + $padX);
            }

            // Sample vertical ink baseline across horizontal slices so slanted/curved lines follow the script
            $spanW = max(1, $maxX - $minX);
            $bandH = max(1, $y1 - $y0);
            $defaultBasePx = $y0 + $bandH * 0.85;
            $baselinePts = [];
            $sStepX = max(1, (int) floor($spanW / 60));
            $sStepY = max(1, (int) floor($bandH / 20));
            for ($si = 0; $si < $numSlices; $si++) {
                $sx0 = $minX + (int) floor(($spanW * $si) / $numSlices);
                $sx1 = $minX + (int) floor(($spanW * ($si + 1)) / $numSlices);
                $cntY = 0;
                $ys = [];
                for ($yy = $y0; $yy < $y1; $yy += $sStepY) {
                    for ($xx = $sx0; $xx < $sx1; $xx += $sStepX) {
                        $rgb = imagecolorat($crop, min($cw - 1, max(0, $xx)), min($ch - 1, max(0, $yy)));
                        $r = ($rgb >> 16) & 0xFF;
                        $g = ($rgb >> 8) & 0xFF;
                        $b = $rgb & 0xFF;
                        $lum = ($r * 299 + $g * 587 + $b * 114) / 1000;
                        if ($lum < $inkCutoff) {
                            $ys[] = $yy;
                            $cntY++;
                        }
                    }
                }
                if ($cntY >= 3) {
                    sort($ys);
                    // 78th percentile approximates the true writing baseline (ignoring rare descenders)
                    $sliceBasePx = $ys[(int) floor($cntY * 0.78)];
                } else {
                    $sliceBasePx = $defaultBasePx;
                }
                $px = ($si === 0) ? $minX : (($si === $numSlices - 1) ? $maxX : (($sx0 + $sx1) / 2.0));
                $nx = max(0.0, min(1.0, (float) $blk->x + ($px / $cw) * (float) $blk->w));
                $ny = max(0.0, min(1.0, (float) $blk->y + ($sliceBasePx / $ch) * (float) $blk->h));
                $baselinePts[] = [round($nx, 5), round($ny, 5)];
            }

            $normX0 = max(0.0, min(1.0, (float) $blk->x + ($minX / $cw) * (float) $blk->w));
            $normX1 = max(0.0, min(1.0, (float) $blk->x + ($maxX / $cw) * (float) $blk->w));
            $normY0 = max(0.0, min(1.0, (float) $blk->y + ($y0 / $ch) * (float) $blk->h));
            $normH  = max(0.012, min(1.0 - $normY0, (($y1 - $y0) / $ch) * (float) $blk->h));
            $prevText = isset($existingLines[$i]) ? (string) ($existingLines[$i]->text ?? '') : '';
            $detected[] = [
                'sort_order' => $i,
                'x'          => round($normX0, 5),
                'y'          => round($normY0, 5),
                'w'          => round(max(0.02, $normX1 - $normX0), 5),
                'h'          => round($normH, 5),
                'baseline'   => $baselinePts,
                'text'       => $prevText,
                'confidence' => 0.8,
            ];
        }

        unset($crop);

        if ($detected === []) {
            return response(json_encode([
                'success' => false,
                'error'   => 'Keine eindeutigen Zeilen gefunden — du kannst sie per „+ Zeile“ direkt anlegen.',
            ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }

        $repo->replaceBlockLines($blockId, $detected);
        return response(json_encode([
            'success' => true,
            'lines'   => $this->decodeLines($repo->listLines($blockId)),
        ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Recognizes the handwritten text of ONE user-positioned line WITHOUT altering
     * or deleting any line geometry / baselines in the block.
     */
    public function postRecognizeLineAction(ServerRequestInterface $request): ResponseInterface
    {
        @set_time_limit(180);
        try {
            $this->requireAdmin($request);
            $repo = $this->repo();
            $payload = json_decode((string) $request->getBody(), true) ?: (array) ($request->getParsedBody() ?? []);
            $blockId = (int) ($payload['block_id'] ?? 0);
            $providerId = trim((string) ($payload['provider'] ?? ''));

            $blk = $blockId > 0 ? $repo->getBlock($blockId) : null;
            if (!$blk) {
                return response(json_encode(['success' => false, 'error' => 'Block nicht gefunden.'], JSON_UNESCAPED_UNICODE), 404, ['Content-Type' => 'application/json']);
            }
            $page = $repo->getPage((int) $blk->page_id);
            if (!$page || !is_file((string) $page->storage_path)) {
                return response(json_encode(['success' => false, 'error' => 'Scan-Datei nicht gefunden.'], JSON_UNESCAPED_UNICODE), 404, ['Content-Type' => 'application/json']);
            }

            $lx = max(0.0, min(0.99, (float) ($payload['x'] ?? $blk->x)));
            $ly = max(0.0, min(0.99, (float) ($payload['y'] ?? $blk->y)));
            $lw = max(0.01, min(1.0 - $lx, (float) ($payload['w'] ?? $blk->w)));
            $lh = max(0.008, min(1.0 - $ly, (float) ($payload['h'] ?? 0.03)));

            $baseline = isset($payload['baseline']) && is_array($payload['baseline']) ? $payload['baseline'] : [];
            // Always derive the crop bounds from the full baseline span when present,
            // so slanted/curved lines are NEVER clipped at the left or right end!
            $basePts = [];
            foreach ($baseline as $bp) {
                if (is_array($bp) && isset($bp[0], $bp[1])) {
                    $basePts[] = [(float) $bp[0], (float) $bp[1]];
                }
            }
            if (count($basePts) >= 2) {
                $bxs = array_column($basePts, 0);
                $bys = array_column($basePts, 1);
                $lx = max(0.0, min(0.99, min($bxs)));
                $lw = max(0.01, min(1.0 - $lx, max($bxs) - $lx));
                $lineAbove = 0.019;
                $lineBelow = 0.008;
                $topY = max(0.0, min($bys) - $lineAbove);
                $botY = min(1.0, max($bys) + $lineBelow);
                $ly = $topY;
                $lh = max(0.014, $botY - $topY);
            }

            // Add gentle padding around the line box so ascenders/descenders are preserved
            $padY = max(0.003, $lh * 0.15);
            $padX = max(0.004, $lw * 0.02);
            $cx = max(0.0, $lx - $padX);
            $cy = max(0.0, $ly - $padY);
            $cw = min(1.0 - $cx, $lw + 2 * $padX);
            $ch = min(1.0 - $cy, $lh + 2 * $padY);

            $cropPath = $this->cropBlockToTemp((string) $page->storage_path, $cx, $cy, $cw, $ch);
            if (!$cropPath) {
                return response(json_encode(['success' => false, 'error' => 'Zeilen-Ausschnitt konnte nicht erzeugt werden.'], JSON_UNESCAPED_UNICODE), 500, ['Content-Type' => 'application/json']);
            }

            // If the user placed a slanted/curved baseline, mask out pixels outside the narrow ribbon
            // around the polyline so neighboring lines above/below are NOT read by the VLM.
            if (count($basePts) >= 2 && function_exists('imagecreatefromstring') && function_exists('imagecolorallocate') && function_exists('imagefilledrectangle')) {
                $this->maskCropToBaseline($cropPath, $cx, $cy, $cw, $ch, $basePts);
            }

            $chain = ProviderChain::fromSettings($repo, __DIR__, $providerId);
            $res = $chain->recognizePage(
                $cropPath,
                (string) $page->language,
                (string) $blk->entry_type,
                'single',
                0.5,
                []
            );
            @unlink($cropPath);

            $texts = [];
            foreach (($res['blocks'] ?? []) as $rb) {
                $t = trim((string) ($rb['text'] ?? ''));
                if ($t !== '') {
                    $texts[] = (string) preg_replace('/\s+/', ' ', $t);
                }
            }
            $lineText = trim(implode(' ', $texts));
            if ($lineText === '') {
                $err = !empty($res['errors']) ? implode(' | ', $res['errors']) : 'Kein Text in diesem Zeilenausschnitt erkannt.';
                return response(json_encode(['success' => false, 'error' => $err], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
            }

            return response(json_encode([
                'success'  => true,
                'text'     => $lineText,
                'provider' => (string) ($res['provider'] ?? 'unknown'),
            ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        } catch (\Throwable $e) {
            return response(json_encode([
                'success' => false,
                'error'   => 'Zeilen-Texterkennung fehlgeschlagen: ' . $e->getMessage(),
            ], JSON_UNESCAPED_UNICODE), 500, ['Content-Type' => 'application/json']);
        }
    }

    /**
     * Straightens/isolates a slanted or curved baseline inside a line crop by masking
     * pixels outside a narrow ribbon above/below the polyline with white background.
     *
     * @param array<int, array<int, float|int>> $baseline
     */
    private function maskCropToBaseline(string $cropPath, float $cx, float $cy, float $cw, float $ch, array $baseline): void
    {
        $pts = [];
        foreach ($baseline as $p) {
            if (is_array($p) && isset($p[0], $p[1])) {
                $pts[] = [(float) $p[0], (float) $p[1]];
            }
        }
        if (count($pts) < 2) {
            return;
        }
        usort($pts, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        $ys = array_column($pts, 1);
        $ySpread = max($ys) - min($ys);
        // Skip masking when the line is already nearly flat
        if ($ySpread < 0.004) {
            return;
        }

        $raw = @file_get_contents($cropPath);
        $im = ($raw !== false) ? @imagecreatefromstring($raw) : false;
        unset($raw);
        if (!$im instanceof \GdImage) {
            return;
        }
        $w = imagesx($im);
        $h = imagesy($im);
        if ($w < 10 || $h < 10) {
            unset($im);
            return;
        }

        $white = imagecolorallocate($im, 255, 255, 255);
        if ($white === false) {
            $white = imagecolorclosest($im, 255, 255, 255);
        }
        // Keep ~1.6 line-heights above baseline (ascenders/capitals) and ~0.55 below (descenders)
        $ribbonAbove = max(14, (int) round(min($h * 0.65, 0.017 / max($ch, 0.001) * $h)));
        $ribbonBelow = max(6, (int) round(min($h * 0.28, 0.006 / max($ch, 0.001) * $h)));

        $strip = max(2, (int) floor($w / 140));
        $lastIdx = count($pts) - 1;
        for ($px = 0; $px < $w; $px += $strip) {
            $normX = $cx + (($px + $strip * 0.5) / $w) * $cw;
            // Piecewise linear interpolation along the user's baseline
            $baseNormY = $pts[0][1];
            if ($normX >= $pts[$lastIdx][0]) {
                $baseNormY = $pts[$lastIdx][1];
            } else {
                for ($i = 0; $i < $lastIdx; $i++) {
                    [$x0, $y0] = $pts[$i];
                    [$x1, $y1] = $pts[$i + 1];
                    if ($normX >= $x0 && $normX <= $x1) {
                        $t = ($x1 - $x0) > 1e-6 ? (($normX - $x0) / ($x1 - $x0)) : 0.0;
                        $baseNormY = $y0 + $t * ($y1 - $y0);
                        break;
                    }
                }
            }
            $py = (int) round((($baseNormY - $cy) / max($ch, 0.0001)) * $h);
            $keepTop = max(0, $py - $ribbonAbove);
            $keepBot = min($h - 1, $py + $ribbonBelow);
            $xEnd = min($w - 1, $px + $strip - 1);
            if ($keepTop > 0) {
                imagefilledrectangle($im, $px, 0, $xEnd, $keepTop - 1, $white);
            }
            if ($keepBot < $h - 1) {
                imagefilledrectangle($im, $px, $keepBot + 1, $xEnd, $h - 1, $white);
            }
        }

        if (str_ends_with(strtolower($cropPath), '.png')) {
            @imagepng($im, $cropPath);
        } else {
            @imagejpeg($im, $cropPath, 92);
        }
        unset($im);
    }

    public function postRecognizeBlockAction(ServerRequestInterface $request): ResponseInterface
    {
        @set_time_limit(300);
        try {
            return $this->handleRecognizeBlock($request);
        } catch (\Throwable $e) {
            return response(json_encode([
                'success' => false,
                'error'   => $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')',
            ], JSON_UNESCAPED_UNICODE), 500, ['Content-Type' => 'application/json']);
        }
    }

    private function handleRecognizeBlock(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true) ?: (array) ($request->getParsedBody() ?? []);
        $pageId = (int) ($payload['page_id'] ?? 0);
        $onlyBlockId = isset($payload['block_id']) && (int) $payload['block_id'] > 0 ? (int) $payload['block_id'] : 0;
        $onlyProvider = trim((string) ($payload['provider'] ?? ''));

        $page = $repo->getPage($pageId);
        if (!$page || !is_file((string) $page->storage_path)) {
            return response(json_encode(['success' => false, 'error' => 'Seite oder Scan-Datei nicht gefunden.']), 404, ['Content-Type' => 'application/json']);
        }

        $targets = [];
        if ($onlyBlockId > 0) {
            $b = $repo->getBlock($onlyBlockId);
            if ($b && (int) $b->page_id === $pageId) {
                $targets[] = $b;
            }
        } else {
            $targets = array_values(array_filter(
                $repo->listBlocks($pageId),
                static fn(object $b): bool => (string) $b->status !== 'imported'
            ));
        }

        if ($targets === []) {
            return response(json_encode(['success' => false, 'error' => 'Keine Blöcke zum Erkennen vorhanden.']), 400, ['Content-Type' => 'application/json']);
        }

        $chain = ProviderChain::fromSettings($repo, __DIR__, $onlyProvider);
        $updated = [];
        $errors = [];
        $lastProvider = 'none';

        foreach ($targets as $blk) {
            $cropPath = $this->cropBlockToTemp(
                (string) $page->storage_path,
                (float) $blk->x,
                (float) $blk->y,
                (float) $blk->w,
                (float) $blk->h
            );
            $imgToSend = $cropPath ?: (string) $page->storage_path;

            // Do NOT pass foreign few-shot transcriptions on cropped single blocks: local VLMs
            // can echo verbatim text from other scans when a crop is tight or skewed.
            // Keep ONLY the current block's own partial text when resolving uncertain tokens.
            $examples = [];
            $preText = trim((string) ($blk->corrected_text ?? ''));
            if ($preText !== '' && TextMerge::hasUncertainTokens($preText)) {
                $examples[] = [
                    'text'               => $preText,
                    'is_partial_context' => true,
                    'entities'           => [],
                ];
            }
            $res = $chain->recognizePage(
                $imgToSend,
                (string) $page->language,
                (string) $blk->entry_type,
                'single',
                0.5,
                $examples
            );
            if ($cropPath) {
                @unlink($cropPath);
            }

            if (!empty($res['errors'])) {
                $errors = array_merge($errors, $res['errors']);
            }
            $lastProvider = (string) ($res['provider'] ?? 'none');
            if ($lastProvider === 'none' || empty($res['blocks'])) {
                continue;
            }

            // Merge returned blocks inside this cropped snippet into the single user block
            $texts = [];
            $summaries = [];
            $lines = [];
            $entities = [];
            $confSum = 0.0;
            $confCnt = 0;

            foreach ($res['blocks'] as $rb) {
                $t = trim((string) ($rb['text'] ?? ''));
                if ($t !== '') {
                    $texts[] = $t;
                }
                $s = trim((string) ($rb['summary'] ?? ''));
                if ($s !== '') {
                    $summaries[] = $s;
                }
                $confSum += (float) ($rb['confidence'] ?? 0.5);
                $confCnt++;

                foreach (($rb['lines'] ?? []) as $ln) {
                    $lines[] = [
                        'x'          => (float) $blk->x + ((float) ($ln['x'] ?? 0.02)) * (float) $blk->w,
                        'y'          => (float) $blk->y + ((float) ($ln['y'] ?? 0.05)) * (float) $blk->h,
                        'w'          => max(0.01, ((float) ($ln['w'] ?? 0.96)) * (float) $blk->w),
                        'h'          => max(0.01, ((float) ($ln['h'] ?? 0.08)) * (float) $blk->h),
                        'text'       => (string) ($ln['text'] ?? ''),
                        'confidence' => (float) ($ln['confidence'] ?? 0.5),
                    ];
                }
                foreach (($rb['entities'] ?? []) as $ent) {
                    if (!empty($ent['value'])) {
                        $entities[] = $ent;
                    }
                }
            }

            $mergedText = implode("\n", $texts);
            if ($mergedText === '' && $lines === []) {
                continue;
            }
            if ($entities === [] && $mergedText !== '') {
                $entities = (new EntityExtractor())->extract($mergedText, (string) $blk->entry_type);
            }
            $avgConf = $confCnt > 0 ? ($confSum / $confCnt) : 0.0;

            // Strict user-text protection: NEVER overwrite existing user text completely!
            // If corrected_text already exists, only uncertain words (?, [?], [??], ...) may be replaced.
            $existingUserText = (string) ($blk->corrected_text ?? '');
            $replacements = [];
            if (trim($existingUserText) !== '') {
                if (TextMerge::hasUncertainTokens($existingUserText)) {
                    $mergeRes = TextMerge::mergeUncertainWords($existingUserText, $mergedText);
                    $replacements = $mergeRes['replaced'];
                    $repo->updateBlockRecognition((int) $blk->id, $mergedText, $avgConf, $lines, $entities, true);
                    if ($replacements !== []) {
                        $repo->updateBlockGeometryAndText((int) $blk->id, [
                            'corrected_text' => $mergeRes['merged'],
                        ]);
                        $reExtracted = (new EntityExtractor())->extract($mergeRes['merged'], (string) $blk->entry_type);
                        if ($reExtracted !== []) {
                            $repo->replaceBlockEntities((int) $blk->id, $reExtracted);
                        }
                    }
                } else {
                    // User text has no uncertain markers -> store raw_text only, preserve corrected_text verbatim
                    $repo->updateBlockRecognition((int) $blk->id, $mergedText, $avgConf, $lines, $entities, true);
                }
            } else {
                $repo->updateBlockRecognition((int) $blk->id, $mergedText, $avgConf, $lines, $entities, false);
            }

            $fresh = $repo->getBlock((int) $blk->id);

            $updated[] = [
                'id'             => (int) $blk->id,
                'raw_text'       => (string) ($fresh->raw_text ?? $mergedText),
                'corrected_text' => (string) ($fresh->corrected_text ?? $mergedText),
                'status'         => (string) ($fresh->status ?? 'detected'),
                'confidence'     => $avgConf,
                'lines'          => $this->decodeLines($repo->listLines((int) $blk->id)),
                'entities'       => $repo->listEntities((int) $blk->id),
                'replacements'   => $replacements,
                'summary'        => implode("\n", $summaries),
            ];
        }

        if ($updated === []) {
            $hint = $errors !== []
                ? implode(' | ', array_unique($errors))
                : 'Kein aktiver HTR-Provider konfiguriert. Bitte unter „Provider & API“ z. B. Gemini Free Tier oder lokales Ollama eintragen.';
            return response(json_encode(['success' => false, 'error' => $hint], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }

        $repo->updatePage($pageId, [
            'provider_used' => $lastProvider,
            'error_message' => $errors !== [] ? implode(' | ', array_unique($errors)) : null,
        ]);

        return response(json_encode([
            'success'  => true,
            'provider' => $lastProvider,
            'blocks'   => $updated,
            'warnings' => array_values(array_unique($errors)),
        ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Crops a normalized rectangle from a scan image to a temporary file using PHP GD.
     * Caches decoded source images per request (avoids decoding 48 MP scans repeatedly)
     * and caps crop width at 1800px as compact JPEG for faster Vision-LLM inference.
     */
    private function cropBlockToTemp(string $srcPath, float $x, float $y, float $w, float $h): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagecrop')) {
            return null;
        }
        if (!array_key_exists($srcPath, $this->gdCache)) {
            // Keep at most 1 decoded 48 MP bitmap (~194 MB) in RAM per request
            $this->gdCache = [];
            $raw = @file_get_contents($srcPath);
            $decoded = ($raw !== false) ? @imagecreatefromstring($raw) : false;
            unset($raw);
            $this->gdCache[$srcPath] = ($decoded instanceof \GdImage) ? $decoded : null;
        }
        $im = $this->gdCache[$srcPath];
        if (!$im instanceof \GdImage) {
            return null;
        }
        $iw = imagesx($im);
        $ih = imagesy($im);
        $cx = max(0, min($iw - 10, (int) floor($x * $iw)));
        $cy = max(0, min($ih - 10, (int) floor($y * $ih)));
        $cw = max(10, min($iw - $cx, (int) ceil($w * $iw)));
        $ch = max(10, min($ih - $cy, (int) ceil($h * $ih)));

        $cropped = @imagecrop($im, ['x' => $cx, 'y' => $cy, 'width' => $cw, 'height' => $ch]);
        if (!$cropped instanceof \GdImage) {
            return null;
        }

        // Downscale oversized crops (> 1800px wide) to keep Ollama/Gemini fast & low-VRAM
        $maxW = 1800;
        if ($cw > $maxW && function_exists('imagescale')) {
            $newH = max(10, (int) round($ch * ($maxW / $cw)));
            $scaled = @imagescale($cropped, $maxW, $newH);
            if ($scaled instanceof \GdImage) {
                unset($cropped);
                $cropped = $scaled;
            }
        }

        if (function_exists('imagejpeg')) {
            $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'htr_crop_' . uniqid('', true) . '.jpg';
            $ok = @imagejpeg($cropped, $tmp, 92);
        } else {
            $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'htr_crop_' . uniqid('', true) . '.png';
            $ok = @imagepng($cropped, $tmp);
        }
        unset($cropped);
        return $ok && is_file($tmp) ? $tmp : null;
    }

    // -------------------------------------------------------------------------
    // Webtrees Import (MVP: Taufe)
    // -------------------------------------------------------------------------

    /**
     * Webtrees-native place autocomplete endpoint for all place inputs in the editor
     * (Geburtsort, Taufort, Heiratsort, Herkunft, Sterbe-/Beerdigungsort).
     */
    public function getSearchPlacesAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $treeName = $this->resolveTreeName($request);
        $q = trim(Validator::queryParams($request)->string('q', ''));
        if (mb_strlen($q, 'UTF-8') < 2) {
            return response(json_encode(['success' => true, 'places' => []], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }
        $tree = $this->treeService()->all()->get($treeName);
        if (!$tree instanceof Tree) {
            return response(json_encode(['success' => true, 'places' => []], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }
        try {
            /** @var \Fisharebest\Webtrees\Services\SearchService $search */
            $search = Registry::container()->get(\Fisharebest\Webtrees\Services\SearchService::class);
            $places = [];
            $seen = [];
            foreach ($search->searchPlaces($tree, $q, 0, 20) as $place) {
                $name = $place->gedcomName();
                if ($name !== '' && !isset($seen[$name])) {
                    $seen[$name] = true;
                    $places[] = $name;
                }
            }
            return response(json_encode(['success' => true, 'places' => $places], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        } catch (\Throwable $e) {
            HtrLogger::warn(__DIR__, 'SearchPlaces', $e->getMessage(), ['q' => $q]);
            return response(json_encode(['success' => true, 'places' => []], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }
    }

    public function postCheckDuplicatesAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true) ?: (array) ($request->getParsedBody() ?? []);
        $blockId = (int) ($payload['block_id'] ?? 0);
        $treeName = (string) ($payload['tree'] ?? '');
        $fields = is_array($payload['fields'] ?? null) ? $payload['fields'] : [];
        $entryType = (string) ($payload['entry_type'] ?? 'taufe');
        $yearHint = (string) ($payload['year'] ?? '');

        $block = $blockId > 0 ? $repo->getBlock($blockId) : null;
        $page = $block ? $repo->getPage((int) $block->page_id) : null;
        $project = $page ? $repo->getProject((int) $page->project_id) : null;
        if ($treeName === '' && !empty($project->tree_name)) {
            $treeName = (string) $project->tree_name;
        }
        $tree = $this->treeService()->all()->get($treeName);
        if (!$tree instanceof Tree && !empty($project->tree_name)) {
            $tree = $this->treeService()->all()->get((string) $project->tree_name);
        }
        if (!$tree instanceof Tree) {
            return response(json_encode([
                'success' => false,
                'error'   => 'Ziel-Stammbaum für die Duplikatprüfung nicht gefunden.',
            ], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }

        $res = (new DuplicateChecker())->check($tree, $fields, $entryType, $yearHint);

        // Pre-import biological & temporal plausibility check (rules adapted from webtrees-datencheck-plugin)
        $familyXref = strtoupper(trim((string) ($payload['family_xref'] ?? ''), " @\t\n\r"));
        if ($familyXref === '' && !empty($res['families'][0]['xref'])) {
            $familyXref = (string) $res['families'][0]['xref'];
        }
        $linkedFamily = $familyXref !== '' ? Registry::familyFactory()->make($familyXref, $tree) : null;
        $candidatePerson = (!empty($res['persons'][0]['xref']) && !empty($res['persons'][0]['year_match']))
            ? Registry::individualFactory()->make((string) $res['persons'][0]['xref'], $tree)
            : null;
        $res['plausibility'] = (new PlausibilityChecker())->check($entryType, $fields, $yearHint, $linkedFamily, $candidatePerson, $tree);

        return response(json_encode(array_merge(['success' => true], $res), JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    public function postImportBlockAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true);
        if (!is_array($payload)) {
            $payload = (array) ($request->getParsedBody() ?? []);
        }

        $blockId    = (int) ($payload['block_id'] ?? 0);
        $treeName   = (string) ($payload['tree'] ?? '');
        $familyXref = (string) ($payload['family_xref'] ?? '');
        $fields     = is_array($payload['fields'] ?? null) ? $payload['fields'] : [];
        $rawText    = (string) ($payload['corrected_text'] ?? '');
        $source     = (string) ($payload['source'] ?? 'HTR-Import');

        $block = $blockId > 0 ? $repo->getBlock($blockId) : null;
        $page = $block ? $repo->getPage((int) $block->page_id) : null;
        $project = $page ? $repo->getProject((int) $page->project_id) : null;

        if ($treeName === '' && !empty($project->tree_name)) {
            $treeName = (string) $project->tree_name;
        }
        $tree = $this->treeService()->all()->get($treeName);
        if (!$tree instanceof Tree && !empty($project->tree_name)) {
            $treeName = (string) $project->tree_name;
            $tree = $this->treeService()->all()->get($treeName);
        }
        if (!$tree instanceof Tree) {
            $available = implode(', ', $this->treeService()->all()->keys()->all());
            return response(json_encode([
                'success' => false,
                'error'   => "Webtrees-Stammbaum „{$treeName}“ nicht gefunden. Verfügbar: {$available}",
            ], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }
        if (!Auth::isManager($tree)) {
            return response(json_encode(['success' => false, 'error' => 'Keine Berechtigung für diesen Stammbaum.']), 403, ['Content-Type' => 'application/json']);
        }

        $meta = [
            'source_xref' => (string) ($payload['source_xref'] ?? ($project->source_xref ?? '')),
            'person_xref' => (string) ($payload['person_xref'] ?? ''),
            'image_name'  => (string) ($page->filename ?? ''),
            'side'        => (string) ($block->side ?? ''),
            'book_page'   => (string) ($payload['book_page'] ?? ''),
            'year'        => (string) ($payload['year'] ?? ''),
            'entry_no'    => (string) ($payload['entry_no'] ?? ''),
            'quality'     => (string) ($payload['quality'] ?? 'mäßig lesbar'),
        ];

        $entryType = (string) ($block->entry_type ?? ($page->entry_type ?? 'taufe'));

        // Attach a compact JPEG crop of the block (without overlay lines) inside the source citation.
        // Quick pre-check prevents creating orphan OBJE records when required fields/XREFs are missing.
        $canAttachMedia = $block && $page && is_file((string) $page->storage_path);
        if ($canAttachMedia) {
            $srcChk = strtoupper(trim((string) $meta['source_xref'], " @\t\n\r"));
            $famChk = strtoupper(trim($familyXref, " @\t\n\r"));
            if ($srcChk !== '' && Registry::sourceFactory()->make($srcChk, $tree) === null) {
                $canAttachMedia = false;
            }
            if ($famChk !== '' && Registry::familyFactory()->make($famChk, $tree) === null) {
                $canAttachMedia = false;
            }
            if ($entryType === 'taufe' && trim((string) ($fields['child'] ?? '')) === '' && trim((string) $meta['person_xref']) === '') {
                $canAttachMedia = false;
            }
        }

        $attachedMedia = null;
        if ($canAttachMedia) {
            try {
                $attachedMedia = BlockMediaAttachment::createFromBlock(
                    $tree,
                    (string) $page->storage_path,
                    (float) $block->x,
                    (float) $block->y,
                    (float) $block->w,
                    (float) $block->h,
                    [
                        'project_id' => (int) ($page->project_id ?? 0),
                        'block_id'   => $blockId,
                        'year'       => $meta['year'],
                        'book_page'  => $meta['book_page'],
                        'entry_no'   => $meta['entry_no'],
                        'entry_type' => $entryType,
                    ]
                );
                if ($attachedMedia !== null && !empty($attachedMedia['xref'])) {
                    $meta['media_xref'] = (string) $attachedMedia['xref'];
                }
            } catch (\Throwable $e) {
                HtrLogger::warn(__DIR__, 'MediaAttach', $e->getMessage(), ['block_id' => $blockId]);
            }
        }

        $importer = new EntryImporter();
        $result = $importer->import($entryType, $tree, $fields, $rawText, $source, $familyXref, $meta);
        if (!empty($result['success']) && $attachedMedia !== null) {
            $kb = max(1, (int) round(((int) ($attachedMedia['bytes'] ?? 0)) / 1024));
            $result['media_xref'] = (string) $attachedMedia['xref'];
            $result['message'] = trim((string) ($result['message'] ?? '')) . " (Bildanhang {$attachedMedia['xref']}, {$kb} KB)";
        }
        if (!empty($result['success']) && $blockId > 0) {
            $importUid = Auth::user()->id();
            $importUname = $this->currentUserDisplayName();
            $repo->recordImport($blockId, (string) $result['target_type'], (string) $result['xref'], (string) $result['action'], $importUid, $importUname);
            HtrLogger::info(__DIR__, 'Import', "Eintrag ({$entryType}) übernommen", ['block_id' => $blockId, 'xref' => $result['xref'] ?? '', 'user' => $importUname, 'action' => $result['action'] ?? '']);
        } elseif (empty($result['success'])) {
            HtrLogger::warn(__DIR__, 'Import', (string) ($result['error'] ?? 'Import fehlgeschlagen'), ['block_id' => $blockId, 'entry_type' => $entryType]);
        }

        if (!empty($result['success']) && !empty($result['xref'])) {
            $xref = (string) $result['xref'];
            $rec = Registry::individualFactory()->make($xref, $tree) ?? Registry::familyFactory()->make($xref, $tree);
            if ($rec !== null) {
                $result['url'] = $rec->url();
            }
        }

        return response(json_encode($result, JSON_UNESCAPED_UNICODE), $result['success'] ? 200 : 400, ['Content-Type' => 'application/json']);
    }

    // -------------------------------------------------------------------------
    // Provider Settings
    // -------------------------------------------------------------------------

    public function getSettingsAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireManagerOrAdmin($request);
        $repo = $this->repo();
        $tree = $this->resolveTreeName($request);

        $ollamaKey = $repo->getSetting('ollama_api_key', '');
        $geminiKey = $repo->getSetting('gemini_api_key', '');
        $defaultPref = $geminiKey !== '' ? 'gemini' : 'ollama';

        $modelRegistry = new LocalModelRegistry(__DIR__);
        $localModelCfg = LocalModelRegistry::loadConfiguredModels($repo);
        $gitUpdater = new GitUpdater(__DIR__, $this->customModuleVersion());

        // Live database training totals (includes blocks/lines not yet exported to training/datasets/)
        $exporter = new TrainingDatasetExporter(__DIR__, $repo);
        $dbTotals = [
            'verified_blocks' => 0,
            'clean_blocks'    => 0,
            'verified_lines'  => 0,
            'draft_blocks'    => 0,
            'cer_sum'         => 0.0,
            'cer_samples'     => 0,
        ];
        try {
            foreach ($repo->listProjects() as $proj) {
                $st = $exporter->statsForProject((int) $proj->id);
                $dbTotals['verified_blocks'] += (int) ($st['verified_blocks'] ?? 0);
                $dbTotals['clean_blocks']    += (int) ($st['clean_blocks'] ?? 0);
                $dbTotals['verified_lines']  += (int) ($st['verified_lines'] ?? 0);
                $dbTotals['draft_blocks']    += (int) ($st['draft_blocks'] ?? 0);
                if (($st['avg_cer'] ?? null) !== null && (int) ($st['cer_samples'] ?? 0) > 0) {
                    $dbTotals['cer_sum']     += ((float) $st['avg_cer']) * ((int) $st['cer_samples']);
                    $dbTotals['cer_samples'] += (int) $st['cer_samples'];
                }
            }
        } catch (\Throwable) {
            // keep zeros if tables are not ready
        }
        $dbTotals['avg_cer'] = $dbTotals['cer_samples'] > 0
            ? ($dbTotals['cer_sum'] / $dbTotals['cer_samples'])
            : null;

        $html = $this->renderView('settings', [
            'title'             => LocaleHelper::tr('settings.title'),
            'tree'              => $tree,
            'preferredProvider' => $repo->getSetting('preferred_provider', '') ?: $defaultPref,
            'menuMinRole'       => $this->menuMinRole(),
            'geminiKeySet'      => $geminiKey !== '',
            'geminiModel'       => $repo->getSetting('gemini_model', 'gemini-2.0-flash'),
            'ollamaUrl'         => $repo->getSetting('ollama_url', 'http://localhost:11434'),
            'ollamaModel'       => $repo->getSetting('ollama_model', 'qwen2.5vl:7b'),
            'ollamaKeySet'      => $ollamaKey !== '',
            'localModels'       => $modelRegistry->listModels(),
            'datasetStats'      => $modelRegistry->datasetStatsByLanguage(),
            'dbTrainingStats'   => $dbTotals,
            'localModelDefault' => $localModelCfg['default'],
            'localModelByLang'  => $localModelCfg['by_language'],
            'languages'         => Languages::options(),
            'rustAvailable'     => is_file(__DIR__ . '/rust_engine/target/release/' . (DIRECTORY_SEPARATOR === '\\' ? 'htr-engine.exe' : 'htr-engine')),
            'gitStatus'         => $gitUpdater->localStatus(),
            'logTail'           => HtrLogger::tail(__DIR__, 120),
            'saved'             => Validator::queryParams($request)->string('saved', '') === '1',
        ]);
        return $this->pageResponse($html, LocaleHelper::tr('settings.title'), $tree, $request);
    }

    public function getTeamAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $repo = $this->repo();
        $tree = $this->resolveTreeName($request);
        $treesAll = $this->treeService()->all();
        $userService = Registry::container()->get(\Fisharebest\Webtrees\Services\UserService::class);

        $qp = Validator::queryParams($request);
        $filterProjectId = $qp->integer('project_id', 0);
        $filterDays      = $qp->integer('days', 0);
        if (!in_array($filterDays, [0, 7, 30, 90], true)) {
            $filterDays = 0;
        }
        $filterUserId    = $qp->integer('user_id', 0);
        $sinceSql        = $filterDays > 0 ? date('Y-m-d H:i:s', time() - ($filterDays * 86400)) : null;

        $projects = [];
        $allProjectsForFilter = [];
        $allUsersForFilterMap = [];
        $projectsWithTeam = 0;
        $userMap = [];
        $activePages = [];
        $activeBlocks = [];
        $recentActivity = [];

        $ensureUser = static function (int $uid, string $fallbackName = '') use (&$userMap, $userService): void {
            if ($uid <= 0 || isset($userMap[$uid])) {
                return;
            }
            $uObj = $userService->find($uid);
            $name = $uObj !== null
                ? (trim($uObj->realName()) !== '' ? trim($uObj->realName()) : $uObj->userName())
                : ($fallbackName !== '' ? $fallbackName : ('User #' . $uid));
            $userMap[$uid] = (object) [
                'user_id'         => $uid,
                'name'            => $name,
                'user_name'       => $uObj !== null ? $uObj->userName() : '',
                'projects'        => [],
                'active_pages'    => 0,
                'active_blocks'   => 0,
                'imports_created' => 0,
                'imports_updated' => 0,
            ];
        };

        $projectTeams = [];
        $allUsers = $userService->all()->all();

        foreach ($repo->listProjects() as $p) {
            $pTreeName = (string) ($p->tree_name ?? '');
            $pTree = $pTreeName !== '' ? $treesAll->get($pTreeName) : null;
            if (!$this->canAccessProject($p, $pTree instanceof Tree ? $pTree : null, $repo)) {
                continue;
            }
            $allProjectsForFilter[] = $p;
            foreach ($repo->listProjectMembers((int) $p->id) as $fm) {
                $fUid = (int) $fm->user_id;
                if ($fUid > 0 && !isset($allUsersForFilterMap[$fUid])) {
                    $fuObj = $userService->find($fUid);
                    $fName = $fuObj !== null
                        ? (trim($fuObj->realName()) !== '' ? trim($fuObj->realName()) : $fuObj->userName())
                        : ('User #' . $fUid);
                    $allUsersForFilterMap[$fUid] = (object) ['user_id' => $fUid, 'name' => $fName];
                }
            }
            if ($filterProjectId > 0 && (int) $p->id !== $filterProjectId) {
                continue;
            }
            $projects[] = $p;
            $members = $repo->listProjectMembers((int) $p->id);
            $memberIdSet = [];
            $projMemberList = [];
            if ($members !== []) {
                $projectsWithTeam++;
                foreach ($members as $m) {
                    $uid = (int) $m->user_id;
                    $memberIdSet[$uid] = true;
                    $ensureUser($uid);
                    if (isset($userMap[$uid])) {
                        $userMap[$uid]->projects[] = [
                            'id'   => (int) $p->id,
                            'name' => (string) $p->name,
                            'tree' => $pTreeName,
                        ];
                        $projMemberList[] = (object) [
                            'user_id' => $uid,
                            'name'    => $userMap[$uid]->name,
                        ];
                    }
                }
            }

            $canManageProj = Auth::isAdmin() || ($pTree instanceof Tree && Auth::isManager($pTree));
            $availForProj = [];
            if ($canManageProj && $pTree instanceof Tree) {
                foreach ($allUsers as $cand) {
                    if (isset($memberIdSet[$cand->id()]) || !$this->userHasTreeAccess($pTree, $cand)) {
                        continue;
                    }
                    $availForProj[] = (object) [
                        'user_id'   => $cand->id(),
                        'name'      => trim($cand->realName()) !== '' ? trim($cand->realName()) : $cand->userName(),
                        'user_name' => $cand->userName(),
                    ];
                }
            }
            $projectTeams[] = (object) [
                'id'              => (int) $p->id,
                'name'            => (string) $p->name,
                'tree_name'       => $pTreeName,
                'members'         => $projMemberList,
                'available_users' => $availForProj,
                'can_manage'      => $canManageProj,
            ];

            foreach ($repo->listPages((int) $p->id) as $pg) {
                $pgAssId = isset($pg->assigned_user_id) && $pg->assigned_user_id !== null ? (int) $pg->assigned_user_id : 0;
                $pgAssName = (string) ($pg->assigned_user_name ?? '');
                if ($pgAssId > 0) {
                    $ensureUser($pgAssId, $pgAssName);
                    $userMap[$pgAssId]->active_pages++;
                    $activePages[] = (object) [
                        'id'                 => (int) $pg->id,
                        'filename'           => (string) $pg->filename,
                        'project_name'       => (string) $p->name,
                        'tree_name'          => $pTreeName,
                        'assigned_user_id'   => $pgAssId,
                        'assigned_user_name' => $pgAssName !== '' ? $pgAssName : $userMap[$pgAssId]->name,
                        'assigned_at'        => $pg->assigned_at ?? null,
                    ];
                }
            }

            foreach ($repo->listAssignedBlocksForProject((int) $p->id) as $blk) {
                $bAssId = (int) ($blk->assigned_user_id ?? 0);
                $bAssName = (string) ($blk->assigned_user_name ?? '');
                if ($bAssId > 0) {
                    $ensureUser($bAssId, $bAssName);
                    $userMap[$bAssId]->active_blocks++;
                    $activeBlocks[] = (object) [
                        'id'                 => (int) $blk->id,
                        'page_id'            => (int) $blk->page_id,
                        'sort_order'         => (int) ($blk->sort_order ?? 0),
                        'side'               => (string) ($blk->side ?? 'full'),
                        'filename'           => (string) $blk->filename,
                        'project_name'       => (string) $p->name,
                        'tree_name'          => $pTreeName,
                        'assigned_user_id'   => $bAssId,
                        'assigned_user_name' => $bAssName !== '' ? $bAssName : $userMap[$bAssId]->name,
                        'assigned_at'        => $blk->assigned_at ?? null,
                    ];
                }
            }

            foreach ($repo->listImportStatsForProject((int) $p->id, $sinceSql) as $imp) {
                $impUid = (int) ($imp->user_id ?? 0);
                $impUname = (string) ($imp->user_name ?? '');
                $impCnt = max(1, (int) ($imp->cnt ?? 1));
                if ($impUid > 0) {
                    $ensureUser($impUid, $impUname);
                    if ((string) ($imp->action ?? '') === 'created') {
                        $userMap[$impUid]->imports_created += $impCnt;
                    } else {
                        $userMap[$impUid]->imports_updated += $impCnt;
                    }
                }
            }

            foreach ($repo->listRecentActivityForProject((int) $p->id, 100, $sinceSql, $filterUserId > 0 ? $filterUserId : null) as $act) {
                $actUid = isset($act->user_id) ? (int) $act->user_id : 0;
                $actName = (string) ($act->user_name ?? '');
                if ($actUid > 0) {
                    $ensureUser($actUid, $actName);
                    if ($actName === '' && isset($userMap[$actUid])) {
                        $actName = $userMap[$actUid]->name;
                    }
                }
                $recentActivity[] = (object) [
                    'project_id'   => (int) $p->id,
                    'project_name' => (string) $p->name,
                    'tree_name'    => $pTreeName,
                    'page_id'      => (int) $act->page_id,
                    'block_id'     => (int) $act->block_id,
                    'sort_order'   => (int) ($act->sort_order ?? 0),
                    'side'         => (string) ($act->side ?? 'full'),
                    'filename'     => (string) $act->filename,
                    'target_type'  => (string) ($act->target_type ?? 'individual'),
                    'xref'         => (string) ($act->xref ?? ''),
                    'action'       => (string) ($act->action ?? ''),
                    'imported_at'  => (string) ($act->imported_at ?? ''),
                    'user_id'      => $actUid,
                    'user_name'    => $actName !== '' ? $actName : '-',
                ];
            }
        }

        usort($recentActivity, static fn(object $a, object $b): int => strcmp((string) $b->imported_at, (string) $a->imported_at));
        $recentActivity = array_slice($recentActivity, 0, 200);

        $allUserStats = array_values($userMap);
        usort($allUserStats, static fn(object $a, object $b): int => strcasecmp((string) $a->name, (string) $b->name));
        foreach ($allUserStats as $uItem) {
            $uId = (int) $uItem->user_id;
            if (!isset($allUsersForFilterMap[$uId])) {
                $allUsersForFilterMap[$uId] = (object) ['user_id' => $uId, 'name' => (string) $uItem->name];
            }
        }
        $allUsersFilter = array_values($allUsersForFilterMap);
        usort($allUsersFilter, static fn(object $a, object $b): int => strcasecmp((string) $a->name, (string) $b->name));

        $userStats = $filterUserId > 0
            ? array_values(array_filter($allUserStats, static fn(object $u): bool => (int) $u->user_id === $filterUserId))
            : $allUserStats;
        if ($filterUserId > 0) {
            $activePages = array_values(array_filter($activePages, static fn(object $ap): bool => (int) ($ap->assigned_user_id ?? 0) === $filterUserId));
            $activeBlocks = array_values(array_filter($activeBlocks, static fn(object $ab): bool => (int) ($ab->assigned_user_id ?? 0) === $filterUserId));
        }

        $title = LocaleHelper::tr('team_page.title');
        $schemaReady = \Illuminate\Database\Capsule\Manager::schema()->hasColumn('htr_pages', 'assigned_user_id')
            && \Illuminate\Database\Capsule\Manager::schema()->hasColumn('htr_blocks', 'assigned_user_id')
            && \Illuminate\Database\Capsule\Manager::schema()->hasColumn('htr_imports', 'user_id')
            && \Illuminate\Database\Capsule\Manager::schema()->hasTable('htr_project_members');

        $html = $this->renderView('team', [
            'title'                => $title,
            'tree'                 => $tree,
            'userStats'            => $userStats,
            'allUsersFilter'       => $allUsersFilter,
            'allProjectsFilter'    => $allProjectsForFilter,
            'filterProjectId'      => $filterProjectId,
            'filterDays'           => $filterDays,
            'filterUserId'         => $filterUserId,
            'projectTeams'         => $projectTeams,
            'activePages'          => $activePages,
            'activeBlocks'         => $activeBlocks,
            'recentActivity'       => $recentActivity,
            'schemaMissing'        => !$schemaReady,
            'savedMsg'             => $qp->string('saved_msg', ''),
            'error'                => $qp->string('error', ''),
            'summary'       => [
                'members'            => count($userStats),
                'projects_with_team' => $projectsWithTeam,
                'projects_total'     => count($projects),
                'active_pages'       => count($activePages),
                'active_blocks'      => count($activeBlocks),
            ],
        ]);
        return $this->pageResponse($html, $title, $tree, $request);
    }

    public function getHelpAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireAdmin($request);
        $tree = $this->resolveTreeName($request);
        $title = LocaleHelper::tr('help.page_title');
        $html = $this->renderView('help', [
            'title' => $title,
            'tree'  => $tree,
        ]);
        return $this->pageResponse($html, $title, $tree, $request);
    }

    public function postCheckUpdateAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireManagerOrAdmin($request);
        $updater = new GitUpdater(__DIR__, $this->customModuleVersion());
        return response(json_encode($updater->checkForUpdates(), JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    public function postRunUpdateAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireManagerOrAdmin($request);
        $updater = new GitUpdater(__DIR__, $this->customModuleVersion());
        return response(json_encode($updater->pullFastForward(), JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    public function postClearLogAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireManagerOrAdmin($request);
        $body = (array) ($request->getParsedBody() ?? []);
        $tree = (string) ($body['tree'] ?? '');
        HtrLogger::clear(__DIR__);
        return redirect($this->moduleUrl('Settings', ['tree' => $tree, 'saved' => '1']));
    }

    public function postSaveSettingsAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireManagerOrAdmin($request);
        $repo = $this->repo();
        $body = (array) ($request->getParsedBody() ?? []);
        $tree = (string) ($body['tree'] ?? '');

        if (array_key_exists('menu_min_role', $body)) {
            $role = strtolower(trim((string) $body['menu_min_role']));
            if (in_array($role, self::VALID_MENU_ROLES, true)) {
                $repo->setSetting('menu_min_role', $role);
            }
        }
        foreach (['preferred_provider', 'gemini_model', 'ollama_url', 'ollama_model', 'local_model_default'] as $key) {
            if (array_key_exists($key, $body)) {
                $repo->setSetting($key, trim((string) $body[$key]));
            }
        }
        foreach (array_keys(Languages::ALL) as $langCode) {
            $k = 'local_model_' . $langCode;
            if (array_key_exists($k, $body)) {
                $repo->setSetting($k, trim((string) $body[$k]));
            }
        }
        foreach (['gemini_api_key', 'ollama_api_key'] as $key) {
            if (!empty($body[$key . '_clear'])) {
                $repo->setSetting($key, '');
            } elseif (array_key_exists($key, $body) && trim((string) $body[$key]) !== '') {
                $repo->setSetting($key, trim((string) $body[$key]));
            }
        }

        return redirect($this->moduleUrl('Settings', ['tree' => $tree, 'saved' => '1']));
    }

    public function postTestOllamaAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->requireManagerOrAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true) ?: (array) ($request->getParsedBody() ?? []);
        $url = rtrim(trim((string) ($payload['ollama_url'] ?? '')), '/');
        if ($url === '') {
            $url = rtrim($repo->getSetting('ollama_url', 'http://localhost:11434'), '/');
        }
        $key = trim((string) ($payload['ollama_api_key'] ?? ''));
        if ($key === '') {
            $key = $repo->getSetting('ollama_api_key', '');
        }
        $isCloud = str_contains(strtolower($url), 'ollama.com');

        $headers = ['Accept: application/json'];
        if ($isCloud && $key !== '') {
            $headers[] = 'Authorization: Bearer ' . $key;
        }
        $res = HttpClient::get($url . '/api/tags', $headers, 8);
        if ($res['error'] !== '') {
            return response(json_encode([
                'success' => false,
                'error'   => "Server {$url} nicht erreichbar: {$res['error']}",
            ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }
        if ($res['status'] >= 400) {
            return response(json_encode([
                'success' => false,
                'error'   => "HTTP {$res['status']} von {$url}: " . mb_substr($res['body'], 0, 200),
            ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }
        $json = json_decode($res['body'], true);
        $models = [];
        foreach (($json['models'] ?? []) as $m) {
            if (!empty($m['name'])) {
                $models[] = (string) $m['name'];
            }
        }
        return response(json_encode([
            'success' => true,
            'url'     => $url,
            'isCloud' => $isCloud,
            'models'  => $models,
        ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Downloads (pulls) a Vision/OCR model directly onto a local/Tailscale Ollama server
     * via HTTP `/api/pull` — no API key and no manual CLI command required.
     */
    public function postPullOllamaModelAction(ServerRequestInterface $request): ResponseInterface
    {
        @set_time_limit(600);
        $this->requireManagerOrAdmin($request);
        $repo = $this->repo();
        $payload = json_decode((string) $request->getBody(), true) ?: (array) ($request->getParsedBody() ?? []);
        $url = rtrim(trim((string) ($payload['ollama_url'] ?? '')), '/');
        if ($url === '') {
            $url = rtrim($repo->getSetting('ollama_url', 'http://localhost:11434'), '/');
        }
        $model = trim((string) ($payload['ollama_model'] ?? ''));
        if ($model === '') {
            $model = trim($repo->getSetting('ollama_model', 'gemma4'));
        }
        if (str_contains(strtolower($url), 'ollama.com')) {
            return response(json_encode([
                'success' => false,
                'error'   => 'Modelle können nur auf einem lokalen/Tailscale Ollama-Server geladen werden (nicht auf Ollama Cloud).',
            ], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }
        if (str_contains($model, '..') || !preg_match('/^[a-zA-Z0-9._:\/-]{1,120}$/', $model)) {
            return response(json_encode([
                'success' => false,
                'error'   => 'Ungültiger Modellname.',
            ], JSON_UNESCAPED_UNICODE), 400, ['Content-Type' => 'application/json']);
        }

        $res = HttpClient::postJson(
            $url . '/api/pull',
            (string) json_encode(['name' => $model, 'stream' => false], JSON_UNESCAPED_UNICODE),
            ['Accept: application/json'],
            600
        );
        if ($res['error'] !== '') {
            return response(json_encode([
                'success' => false,
                'error'   => "Modell-Download fehlgeschlagen ({$url}): {$res['error']}",
            ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }
        if ($res['status'] >= 400) {
            return response(json_encode([
                'success' => false,
                'error'   => "HTTP {$res['status']} beim Laden von „{$model}“: " . mb_substr($res['body'], 0, 220),
            ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }

        $json = json_decode($res['body'], true);
        if (is_array($json) && !empty($json['error'])) {
            return response(json_encode([
                'success' => false,
                'error'   => (string) $json['error'],
            ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
        }

        return response(json_encode([
            'success' => true,
            'model'   => $model,
            'status'  => (string) ($json['status'] ?? 'success'),
        ], JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/json']);
    }
}

return new ChurchBookHtrModule();
