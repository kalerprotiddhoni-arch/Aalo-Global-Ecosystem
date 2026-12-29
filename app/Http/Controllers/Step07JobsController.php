<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\SessionManager;
use App\Database\Migrator;
use App\Jobs\JobPortalService;
use App\Jobs\JobPortalViews;
use App\Social\SocialAuthorization;
use App\Support\AuditLogger;
use App\Support\ErrorHandler;
use App\Support\RateLimiter;
use App\Support\Security;
use App\View\Layout;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use PDO;

final class Step07JobsController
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
            '/src/Social/SocialAuthorization.php',
            '/src/Jobs/JobPortalService.php',
            '/src/Jobs/JobPortalViews.php',
            '/src/View/Layout.php',
        ] as $file) {
            require_once $root . $file;
        }

        /** @var PDO $pdo */
        $pdo = DB::connection()->getPdo();
        (new Migrator($pdo, $root . '/config/migrations'))->migrate();

        $sessions = new SessionManager($pdo);
        $limiter = new RateLimiter($pdo);
        $socialAuthz = new SocialAuthorization($pdo);
        $audit = new AuditLogger($pdo);
        $jobs = new JobPortalService($pdo, $socialAuthz, $limiter, $audit);

        $requestId = ErrorHandler::correlationId();
        $jobs->setRequestContext($requestId, request()?->ip() ?? '127.0.0.1');

        $rawSession = $_COOKIE[SessionManager::COOKIE_NAME] ?? null;
        $currentUser = $sessions->validateSession($rawSession);

        return [$jobs, $currentUser, $requestId];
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
        [$jobsSvc, $currentUser] = $this->boot();
        $flash = null;
        if ($request->isMethod('post')) {
            if (!$currentUser) {
                return redirect('/login');
            }
            if (!Security::verifyCsrf($request->input('csrf_token'))) {
                return response('Invalid CSRF token.', 403);
            }
            try {
                $created = $jobsSvc->createJob((int)$currentUser['user_id'], $request->all());
                return redirect('/jobs/' . $created['slug']);
            } catch (\RuntimeException $e) {
                $flash = $e->getMessage();
            }
        }
        $q = trim((string)$request->query('q', ''));
        $wm = trim((string)$request->query('work_mode', ''));
        $jobs = $jobsSvc->listJobs($q, $wm !== '' ? $wm : null);
        $employerJobs = $currentUser ? $jobsSvc->listEmployerJobs((int)$currentUser['user_id']) : [];
        $savedJobs = $currentUser ? $jobsSvc->listSavedJobs((int)$currentUser['user_id']) : [];

        return $this->renderHtml('Jobs', static fn() => JobPortalViews::directory($jobs, $employerJobs, $savedJobs, $currentUser, $q, $wm, $flash), $currentUser);
    }

    public function show(string $slug)
    {
        [$jobsSvc, $currentUser] = $this->boot();
        try {
            $job = $jobsSvc->getJobBySlug($slug, $currentUser ? (int)$currentUser['user_id'] : null);
        } catch (\RuntimeException $e) {
            return response(Security::e($e->getMessage()), (int)($e->getCode() ?: 404));
        }
        return $this->renderHtml((string)$job['title'], static fn() => JobPortalViews::detail($job, $currentUser), $currentUser);
    }

    public function apply(Request $request, string $slug)
    {
        [$jobsSvc, $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        if (!Security::verifyCsrf($request->input('csrf_token'))) {
            return response('Invalid CSRF token.', 403);
        }
        try {
            $job = $jobsSvc->getJobBySlug($slug, (int)$currentUser['user_id']);
            $jobsSvc->applyToJob((int)$currentUser['user_id'], (int)$job['id'], $request->all());
            $updated = $jobsSvc->getJobBySlug($slug, (int)$currentUser['user_id']);
            return $this->renderHtml((string)$updated['title'], static fn() => JobPortalViews::detail($updated, $currentUser, 'Application submitted successfully.'), $currentUser);
        } catch (\RuntimeException $e) {
            $code = (int)($e->getCode() ?: 422);
            $job = $jobsSvc->getJobBySlug($slug, (int)$currentUser['user_id']);
            return $this->renderHtml((string)$job['title'], static fn() => JobPortalViews::detail($job, $currentUser, null, $e->getMessage()), $currentUser, $code);
        }
    }

    public function toggleSave(Request $request, string $slug)
    {
        [$jobsSvc, $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        if (!Security::verifyCsrf($request->input('csrf_token'))) {
            return response('Invalid CSRF token.', 403);
        }
        $job = $jobsSvc->getJobBySlug($slug, (int)$currentUser['user_id']);
        $jobsSvc->toggleSaveJob((int)$currentUser['user_id'], (int)$job['id']);
        return redirect('/jobs/' . $slug);
    }

    public function applicants(Request $request, string $slug)
    {
        [$jobsSvc, $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        $flash = null;
        try {
            $job = $jobsSvc->getJobBySlug($slug, (int)$currentUser['user_id']);
            if ($request->isMethod('post')) {
                if (!Security::verifyCsrf($request->input('csrf_token'))) {
                    return response('Invalid CSRF token.', 403);
                }
                $jobsSvc->updateApplicationStatus((int)$currentUser['user_id'], (int)$request->input('application_id'), (string)$request->input('status'));
                $flash = 'Application status updated.';
            }
            $dash = $jobsSvc->getEmployerDashboard((int)$currentUser['user_id'], (int)$job['id']);
            return $this->renderHtml('Applicants — ' . $job['title'], static fn() => JobPortalViews::employerDashboard($dash, $flash), $currentUser);
        } catch (\RuntimeException $e) {
            return response(Security::e($e->getMessage()), (int)($e->getCode() ?: 403));
        }
    }

    public function myApplications(Request $request)
    {
        [$jobsSvc, $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        $flash = null;
        if ($request->isMethod('post')) {
            if (!Security::verifyCsrf($request->input('csrf_token'))) {
                return response('Invalid CSRF token.', 403);
            }
            try {
                $jobsSvc->withdrawApplication((int)$currentUser['user_id'], (int)$request->input('withdraw_id'));
                $flash = 'Application withdrawn.';
            } catch (\RuntimeException $e) {
                $flash = $e->getMessage();
            }
        }
        $apps = $jobsSvc->listApplicantApplications((int)$currentUser['user_id']);
        return $this->renderHtml('My Applications', static fn() => JobPortalViews::myApplications($apps, $flash), $currentUser);
    }

    public function apiList(Request $request)
    {
        [$jobsSvc] = $this->boot();
        $q = trim((string)$request->query('q', ''));
        $wm = trim((string)$request->query('work_mode', ''));
        return response()->json(['jobs' => $jobsSvc->listJobs($q, $wm !== '' ? $wm : null)]);
    }

    public function apiCreate(Request $request)
    {
        [$jobsSvc, $currentUser] = $this->boot();
        if (!$currentUser) {
            return response()->json(['error' => 'Authentication required.'], 401);
        }
        try {
            $payload = $request->json()->all() ?: $request->all();
            $job = $jobsSvc->createJob((int)$currentUser['user_id'], $payload);
            return response()->json(['job' => $job], 201);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], (int)($e->getCode() ?: 422));
        }
    }
}
