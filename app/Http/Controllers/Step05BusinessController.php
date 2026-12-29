<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Admin\AdminService;
use App\Auth\SessionManager;
use App\Business\BusinessPageService;
use App\Business\BusinessViews;
use App\Database\Migrator;
use App\Social\SocialAuthorization;
use App\Support\AuditLogger;
use App\Support\ErrorHandler;
use App\Support\RateLimiter;
use App\Support\Security;
use App\Verification\IdentityVerificationService;
use App\View\Layout;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;

final class Step05BusinessController
{
    private function boot(): array
    {
        $root = base_path();
        foreach ([
            '/src/Database/Connection.php',
            '/src/Database/Migrator.php',
            '/src/Support/Security.php',
            '/src/Support/AuditLogger.php',
            '/src/Support/ErrorHandler.php',
            '/src/Support/RateLimiter.php',
            '/src/Support/Validator.php',
            '/src/Support/I18n.php',
            '/src/Auth/SessionManager.php',
            '/src/Verification/IdentityVerificationService.php',
            '/src/Admin/AdminService.php',
            '/src/Social/SocialAuthorization.php',
            '/src/Business/BusinessPageService.php',
            '/src/Business/BusinessViews.php',
            '/src/View/Layout.php',
        ] as $file) {
            require_once $root . $file;
        }

        /** @var PDO $pdo */
        $pdo = DB::connection()->getPdo();
        (new Migrator($pdo, $root . '/config/migrations'))->migrate();

        $sessions = new SessionManager($pdo);
        $limiter = new RateLimiter($pdo);
        $verif = new IdentityVerificationService($pdo, $limiter);
        $adminService = new AdminService($pdo, $sessions, $verif);
        $socialAuthz = new SocialAuthorization($pdo);
        $audit = new AuditLogger($pdo);
        $bp = new BusinessPageService($pdo, $socialAuthz, $limiter, $audit);

        $requestId = ErrorHandler::correlationId();
        $ip = request()?->ip() ?? '127.0.0.1';
        $bp->setRequestContext($requestId, $ip);

        $rawSession = $_COOKIE[SessionManager::COOKIE_NAME] ?? null;
        $currentUser = $sessions->validateSession($rawSession);

        return [$bp, $adminService, $currentUser, $requestId];
    }

    private function renderHtml(string $title, callable $renderer, ?array $currentUser, int $status = 200): Response
    {
        ob_start();
        Layout::render($title, $renderer(), $currentUser);
        $html = (string)ob_get_clean();
        return response($html, $status)->header('Content-Type', 'text/html; charset=utf-8');
    }

    public function directory(Request $request)
    {
        [$bp, , $currentUser] = $this->boot();
        $vid = $currentUser ? (int)$currentUser['user_id'] : null;
        $flash = null;
        if ($request->isMethod('post')) {
            if (!$currentUser) {
                return redirect('/login');
            }
            if (Security::verifyCsrf($request->input('csrf_token'))) {
                try {
                    $created = $bp->createPage((int)$currentUser['user_id'], $request->all());
                    Log::info('Step05 page created via Laravel 13', ['slug' => $created['slug']]);
                    return redirect('/b/' . rawurlencode((string)$created['slug']));
                } catch (\Throwable $e) {
                    $flash = $e->getMessage();
                }
            }
        }
        $q = trim((string)$request->query('q', ''));
        return $this->renderHtml('Business Pages', fn () => BusinessViews::renderDirectory($bp->listPages($vid, $q), $q, $currentUser, $flash), $currentUser);
    }

    public function show(Request $request, string $slug)
    {
        [$bp, , $currentUser] = $this->boot();
        $vid = $currentUser ? (int)$currentUser['user_id'] : null;
        try {
            $page = $bp->getPageBySlug($slug, $vid);
        } catch (\Throwable) {
            return $this->renderHtml('Page Not Found', fn () => '<div class="container" style="padding:40px;"><div class="card"><h1>Business Page Not Found</h1></div></div>', $currentUser, 404);
        }
        return $this->renderHtml((string)$page['name'], fn () => BusinessViews::renderPage($page, $bp->listPosts((int)$page['id'], $vid), $currentUser), $currentUser);
    }

    public function follow(Request $request, string $slug)
    {
        [$bp, , $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        $page = $bp->getPageBySlug($slug, (int)$currentUser['user_id']);
        if (Security::verifyCsrf($request->input('csrf_token'))) {
            $bp->followPage((int)$currentUser['user_id'], (int)$page['id']);
        }
        return redirect('/b/' . rawurlencode($slug));
    }

    public function unfollow(Request $request, string $slug)
    {
        [$bp, , $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        $page = $bp->getPageBySlug($slug, (int)$currentUser['user_id']);
        if (Security::verifyCsrf($request->input('csrf_token'))) {
            $bp->unfollowPage((int)$currentUser['user_id'], (int)$page['id']);
        }
        return redirect('/b/' . rawurlencode($slug));
    }

    public function createPost(Request $request, string $slug)
    {
        [$bp, , $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        $page = $bp->getPageBySlug($slug, (int)$currentUser['user_id']);
        if (Security::verifyCsrf($request->input('csrf_token'))) {
            try {
                $bp->createPost((int)$currentUser['user_id'], (int)$page['id'], $request->all(), $_FILES['image'] ?? null);
            } catch (\Throwable) {
            }
        }
        return redirect('/b/' . rawurlencode($slug));
    }

    public function editPost(Request $request, string $slug, int $postId)
    {
        [$bp, , $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        if (Security::verifyCsrf($request->input('csrf_token'))) {
            try {
                $bp->editPost((int)$currentUser['user_id'], $postId, $request->all());
            } catch (\Throwable) {
            }
        }
        return redirect('/b/' . rawurlencode($slug));
    }

    public function moderatePost(Request $request, string $slug, int $postId)
    {
        [$bp, , $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        if (Security::verifyCsrf($request->input('csrf_token'))) {
            try {
                $bp->moderatePost((int)$currentUser['user_id'], $postId, (string)$request->input('action', ''));
            } catch (\Throwable) {
            }
        }
        return redirect('/b/' . rawurlencode($slug));
    }

    public function dashboard(Request $request, string $slug)
    {
        [$bp, , $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        try {
            $page = $bp->getPageBySlug($slug, (int)$currentUser['user_id']);
            $dash = $bp->getDashboard((int)$currentUser['user_id'], (int)$page['id']);
            return $this->renderHtml('Business Dashboard', fn () => BusinessViews::renderDashboard($dash), $currentUser);
        } catch (\Throwable) {
            return $this->renderHtml('Forbidden', fn () => '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser, 403);
        }
    }

    public function team(Request $request, string $slug)
    {
        [$bp, , $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        $uid = (int)$currentUser['user_id'];
        try {
            $page = $bp->getPageBySlug($slug, $uid);
            $bp->requireRole((int)$page['id'], $uid, ['owner', 'admin']);
        } catch (\Throwable) {
            return $this->renderHtml('Forbidden', fn () => '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser, 403);
        }
        $flash = null;
        if ($request->isMethod('post') && Security::verifyCsrf($request->input('csrf_token'))) {
            $act = (string)$request->input('action', '');
            try {
                if ($act === 'add') {
                    $bp->addOrUpdateMember($uid, (int)$page['id'], (int)$request->input('target_user_id', 0), (string)$request->input('role', 'editor'));
                    $flash = 'Team member updated.';
                } elseif ($act === 'remove') {
                    $bp->removeMember($uid, (int)$page['id'], (int)$request->input('target_user_id', 0));
                    $flash = 'Team member removed.';
                }
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
        return $this->renderHtml('Page Team', fn () => BusinessViews::renderTeam($page, $bp->listMembers((int)$page['id'], $uid), $flash), $currentUser);
    }

    public function settings(Request $request, string $slug)
    {
        [$bp, , $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        $uid = (int)$currentUser['user_id'];
        try {
            $page = $bp->getPageBySlug($slug, $uid);
            $actorRole = $bp->requireRole((int)$page['id'], $uid, ['owner', 'admin']);
        } catch (\Throwable) {
            return $this->renderHtml('Forbidden', fn () => '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser, 403);
        }
        $flash = null;
        if ($request->isMethod('post') && Security::verifyCsrf($request->input('csrf_token'))) {
            $act = (string)$request->input('action', 'update');
            try {
                if ($act === 'archive') {
                    $bp->archivePage($uid, (int)$page['id']);
                    return redirect('/pages');
                }
                if ($act === 'media') {
                    $bp->uploadPageMedia($uid, (int)$page['id'], (string)$request->input('slot', 'logo'), $_FILES['media_file'] ?? []);
                    $flash = 'Brand media uploaded.';
                } elseif ($act === 'verify') {
                    $bp->submitVerification($uid, (int)$page['id'], $request->all(), $_FILES['verification_doc'] ?? null);
                    $flash = 'Verification request submitted.';
                } else {
                    $page = $bp->updatePage($uid, (int)$page['id'], $request->all());
                    $flash = 'Page settings saved.';
                }
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
        return $this->renderHtml('Page Settings', fn () => BusinessViews::renderSettings($page, $actorRole['role'] === 'owner', $flash), $currentUser);
    }

    public function downloadVerificationDoc(Request $request, int $verifId)
    {
        [$bp, $adminService, $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        $adminCtx = $adminService->getAdminContext((int)$currentUser['user_id']);
        if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.docs.read')) {
            return response('403 Forbidden', 403);
        }
        try {
            $doc = $bp->readVerificationDocument((int)$currentUser['user_id'], $verifId);
            return response($doc['bytes'], 200)
                ->header('Content-Type', $doc['mime_type'])
                ->header('X-Content-Type-Options', 'nosniff');
        } catch (\Throwable) {
            return response('Document not found', 404);
        }
    }

    public function apiList(Request $request)
    {
        [$bp, , $currentUser, $reqId] = $this->boot();
        $vid = $currentUser ? (int)$currentUser['user_id'] : null;
        return response()->json([
            'ok' => true,
            'pages' => $bp->listPages($vid, (string)$request->query('q', ''), $request->query('type')),
        ])->header('X-Request-Id', $reqId);
    }

    public function apiProtected(Request $request)
    {
        [, , $currentUser, $reqId] = $this->boot();
        if (!$currentUser) {
            return response()->json(['ok' => false, 'error' => 'Authentication required.', 'code' => 'UNAUTHORIZED', 'request_id' => $reqId], 401)
                ->header('X-Request-Id', $reqId);
        }
        require base_path('public/legacy_app.php');
        exit;
    }
}
