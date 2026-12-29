<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Database/Connection.php';
require_once dirname(__DIR__) . '/src/Database/Migrator.php';
require_once dirname(__DIR__) . '/src/Support/Security.php';
require_once dirname(__DIR__) . '/src/Support/AuditLogger.php';
require_once dirname(__DIR__) . '/src/Support/ErrorHandler.php';
require_once dirname(__DIR__) . '/src/Support/RateLimiter.php';
require_once dirname(__DIR__) . '/src/Support/Validator.php';
require_once dirname(__DIR__) . '/src/Support/Outbox.php';
require_once dirname(__DIR__) . '/src/Support/I18n.php';
require_once dirname(__DIR__) . '/src/Auth/SessionManager.php';
require_once dirname(__DIR__) . '/src/Auth/AuthService.php';
require_once dirname(__DIR__) . '/src/Auth/AuthViews.php';
require_once dirname(__DIR__) . '/src/Profile/ProfileService.php';
require_once dirname(__DIR__) . '/src/Profile/PrivacyService.php';
require_once dirname(__DIR__) . '/src/Profile/ProfileViews.php';
require_once dirname(__DIR__) . '/src/Verification/IdentityVerificationService.php';
require_once dirname(__DIR__) . '/src/Verification/VerificationViews.php';
require_once dirname(__DIR__) . '/src/Security/SecurityCenterService.php';
require_once dirname(__DIR__) . '/src/Security/SecurityViews.php';
require_once dirname(__DIR__) . '/src/Security/SessionRecoveryService.php';
require_once dirname(__DIR__) . '/src/Security/SessionRecoveryViews.php';
require_once dirname(__DIR__) . '/src/Account/DataRightsService.php';
require_once dirname(__DIR__) . '/src/Account/NotificationService.php';
require_once dirname(__DIR__) . '/src/Account/AccountViews.php';
require_once dirname(__DIR__) . '/src/Admin/AdminService.php';
require_once dirname(__DIR__) . '/src/Admin/AdminViews.php';
require_once dirname(__DIR__) . '/src/Social/SocialAuthorization.php';
require_once dirname(__DIR__) . '/src/Social/MediaService.php';
require_once dirname(__DIR__) . '/src/Social/PostService.php';
require_once dirname(__DIR__) . '/src/Social/FeedService.php';
require_once dirname(__DIR__) . '/src/Social/EngagementService.php';
require_once dirname(__DIR__) . '/src/Social/DiscoveryService.php';
require_once dirname(__DIR__) . '/src/Social/SocialViews.php';
require_once dirname(__DIR__) . '/src/Storage/StorageAdapter.php';
require_once dirname(__DIR__) . '/src/Storage/CopyrightService.php';
require_once dirname(__DIR__) . '/src/Storage/ResumableUploadService.php';
require_once dirname(__DIR__) . '/src/Messaging/MessagingService.php';
require_once dirname(__DIR__) . '/src/Messaging/MessagingViews.php';
require_once dirname(__DIR__) . '/src/Calling/CallService.php';
require_once dirname(__DIR__) . '/src/Admin/AdminPhase03Views.php';
require_once dirname(__DIR__) . '/src/Community/CommunityService.php';
require_once dirname(__DIR__) . '/src/Community/DiscussionService.php';
require_once dirname(__DIR__) . '/src/Community/CommunityViews.php';
require_once dirname(__DIR__) . '/src/Business/BusinessPageService.php';
require_once dirname(__DIR__) . '/src/Business/BusinessViews.php';
require_once dirname(__DIR__) . '/src/View/Layout.php';

use App\Social\DiscoveryService;
use App\Social\EngagementService;
use App\Social\FeedService;
use App\Social\MediaService;
use App\Social\PostService;
use App\Social\SocialAuthorization;
use App\Social\SocialViews;
use App\Storage\CopyrightService;
use App\Storage\ResumableUploadService;
use App\Storage\StorageAdapter;
use App\Messaging\MessagingService;
use App\Messaging\MessagingViews;
use App\Calling\CallService;
use App\Admin\AdminPhase03Views;
use App\Business\BusinessPageService;
use App\Business\BusinessViews;
use App\Community\CommunityService;
use App\Community\DiscussionService;
use App\Community\CommunityViews;
use App\Auth\AuthService;
use App\Auth\AuthViews;
use App\Auth\SessionManager;
use App\Database\Connection;
use App\Database\Migrator;
use App\Profile\PrivacyService;
use App\Profile\ProfileService;
use App\Profile\ProfileViews;
use App\Verification\IdentityVerificationService;
use App\Verification\VerificationViews;
use App\Security\SecurityCenterService;
use App\Security\SecurityViews;
use App\Security\SessionRecoveryService;
use App\Security\SessionRecoveryViews;
use App\Account\DataRightsService;
use App\Account\NotificationService;
use App\Account\AccountViews;
use App\Admin\AdminService;
use App\Admin\AdminViews;
use App\Support\AuditLogger;
use App\Support\ErrorHandler;
use App\Support\Outbox;
use App\Support\RateLimiter;
use App\Support\Security;
use App\View\Layout;

$appDebug = filter_var($_ENV['APP_DEBUG'] ?? getenv('APP_DEBUG') ?: 'true', FILTER_VALIDATE_BOOLEAN);
if (!$appDebug) {
    ini_set('display_errors', '0');
}

if (class_exists(\Illuminate\Support\Facades\DB::class) && function_exists('app') && app()->bound('db')) {
    $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
} else {
    $pdo = Connection::fromEnv(dirname(__DIR__));
}
(new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();

$sessions = new SessionManager($pdo);
$limiter = new RateLimiter($pdo);
$outbox = new Outbox();
$auth = new AuthService($pdo, $sessions, $limiter, $outbox);
$profiles = new ProfileService($pdo, $limiter);
$privacy = new PrivacyService($pdo);
$verif = new IdentityVerificationService($pdo, $limiter);
$secCenter = new SecurityCenterService($pdo, $sessions);
$sessRec = new SessionRecoveryService($pdo, $sessions, $limiter);
$dataRights = new DataRightsService($pdo, $sessions, $limiter);
$notifService = new NotificationService($pdo);
$adminService = new AdminService($pdo, $sessions, $verif);
$socialAuthz = new SocialAuthorization($pdo);
$mediaService = new MediaService($pdo);
$postService = new PostService($pdo, $socialAuthz, $mediaService, $limiter);
$feedService = new FeedService($pdo, $socialAuthz);
$engagementService = new EngagementService($pdo, $socialAuthz, $limiter);
$discoveryService = new DiscoveryService($pdo, $socialAuthz, $feedService, $limiter);
$storageAdapter = new StorageAdapter($pdo);
$copyrightService = new CopyrightService($pdo);
$uploadService = new ResumableUploadService($pdo, $storageAdapter, $copyrightService, $limiter);
$messagingService = new MessagingService($pdo, $socialAuthz);
$callService = new CallService($pdo, $socialAuthz, $messagingService);
$auditLogger = new AuditLogger($pdo);
$communityService = new CommunityService($pdo, $socialAuthz, $limiter, $auditLogger);
$discussionService = new DiscussionService($pdo, $communityService, $socialAuthz, $limiter, $auditLogger);
$businessService = new BusinessPageService($pdo, $socialAuthz, $limiter, $auditLogger);

$requestId = ErrorHandler::correlationId();
header('X-Request-Id: ' . $requestId);
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uri = $uri !== '/' ? rtrim($uri, '/') : '/';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$ctx = [
    'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
];
$communityService->setRequestContext($requestId, $ctx['ip']);
$discussionService->setRequestContext($requestId, $ctx['ip']);
$businessService->setRequestContext($requestId, $ctx['ip']);

$rawSession = $_COOKIE[SessionManager::COOKIE_NAME] ?? null;
$currentUser = $sessions->validateSession($rawSession);

$jsonResponse = static function (array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};

$readJson = static function (): array {
    $raw = file_get_contents('php://input') ?: '';
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
};

// --- Versioned REST API (/api/v1) ---
if (str_starts_with($uri, '/api/v1/')) {
    if ($uri === '/api/v1/auth/register' && $method === 'POST') {
        $res = $auth->register($readJson(), $ctx);
        unset($res['session_token']);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/auth/login' && $method === 'POST') {
        $res = $auth->login($readJson(), $ctx);
        unset($res['session_token']);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/auth/logout' && $method === 'POST') {
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403);
        }
        if ($rawSession) {
            $sessions->revokeSession($rawSession);
        }
        $sessions->clearCookie();
        $jsonResponse(['ok' => true]);
    }
    if ($uri === '/api/v1/auth/refresh' && $method === 'POST') {
        if (!$currentUser || !$rawSession) {
            $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401);
        }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403);
        }
        $rot = $sessions->rotateSession($rawSession);
        if (!$rot) {
            $jsonResponse(['ok' => false, 'error' => 'Session expired.'], 401);
        }
        $sessions->setCookie($rot['raw_token'], 86400);
        $jsonResponse(['ok' => true]);
    }
    if ($uri === '/api/v1/auth/forgot-password' && $method === 'POST') {
        $in = $readJson();
        $res = $auth->forgotPassword((string)($in['identifier'] ?? ''), $ctx);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/auth/reset-password' && $method === 'POST') {
        $in = $readJson();
        $res = $auth->resetPassword(
            (string)($in['token'] ?? ''),
            (string)($in['password'] ?? ''),
            (string)($in['confirm_password'] ?? ''),
            $ctx
        );
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if (($uri === '/api/v1/contacts/email/verify' || $uri === '/api/v1/contacts/phone/verify') && $method === 'POST') {
        if (!$currentUser) {
            $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401);
        }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403);
        }
        $type = str_contains($uri, '/email/') ? 'email' : 'phone';
        $in = $readJson();
        if (($in['intent'] ?? 'verify') === 'resend') {
            $res = $auth->resendContactOtp((int)$currentUser['user_id'], $type, $in['contact_value'] ?? null);
        } else {
            $res = $auth->verifyContactOtp((int)$currentUser['user_id'], $type, (string)($in['otp'] ?? ''));
        }
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/profile/me' && $method === 'GET') {
        if (!$currentUser) {
            $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401);
        }
        $p = $profiles->getMyProfile((int)$currentUser['user_id']);
        $jsonResponse(['ok' => true, 'profile' => $p]);
    }
    if ($uri === '/api/v1/profile/me' && $method === 'PATCH') {
        if (!$currentUser) {
            $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401);
        }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403);
        }
        $res = $profiles->updateMyProfile((int)$currentUser['user_id'], $readJson());
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if (preg_match('#^/api/v1/profile/([a-z0-9_.]{3,30})$#i', $uri, $mProf) && $method === 'GET') {
        $viewerId = $currentUser ? (int)$currentUser['user_id'] : null;
        $res = $profiles->getPublicProfile($mProf[1], $viewerId);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/settings/privacy' && $method === 'PATCH') {
        if (!$currentUser) {
            $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401);
        }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403);
        }
        $res = $privacy->updatePrivacySettings((int)$currentUser['user_id'], $readJson());
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/settings/security' && $method === 'GET') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        $jsonResponse(['ok' => true, 'security' => $secCenter->getDashboard((int)$currentUser['user_id'])]);
    }
    if ($uri === '/api/v1/security/2fa/enable' && $method === 'POST') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $in = $readJson();
        $res = $secCenter->enableTotp((int)$currentUser['user_id'], (string)($in['code'] ?? ''), $ctx);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/security/2fa/disable' && $method === 'POST') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $in = $readJson();
        $res = $secCenter->disableTotp((int)$currentUser['user_id'], (string)($in['current_password'] ?? ''), $ctx);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/security/passkeys/register' && $method === 'POST') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $res = $secCenter->registerPasskey((int)$currentUser['user_id'], $readJson(), $ctx);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/security/sessions' && $method === 'GET') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        $jsonResponse(['ok' => true, 'sessions' => $sessRec->listActiveSessions((int)$currentUser['user_id'], (int)$currentUser['session_id'])]);
    }
    if (preg_match('#^/api/v1/security/sessions/(\d+)$#', $uri, $mSess) && $method === 'DELETE') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $res = $sessRec->revokeSessionById((int)$currentUser['user_id'], (int)$mSess[1]);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/verification/personal' && $method === 'POST') {
        if (!$currentUser) {
            $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401);
        }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403);
        }
        $in = !empty($_POST) ? $_POST : $readJson();
        $res = $verif->submitApplication((int)$currentUser['user_id'], $in, $_FILES);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/verification/status' && $method === 'GET') {
        if (!$currentUser) {
            $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401);
        }
        $jsonResponse(['ok' => true, 'verification' => $verif->getStatusSummary((int)$currentUser['user_id'])]);
    }
    if ($uri === '/api/v1/data-export' && $method === 'POST') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $res = $dataRights->requestDataExport((int)$currentUser['user_id']);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/account/deactivation' && $method === 'POST') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $in = $readJson();
        $res = $dataRights->deactivateAccount((int)$currentUser['user_id'], (string)($in['current_password'] ?? ''), $ctx);
        if (!empty($res['ok'])) { $sessions->clearCookie(); }
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/account/deletion' && $method === 'POST') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $in = $readJson();
        $res = $dataRights->requestDeletion((int)$currentUser['user_id'], (string)($in['current_password'] ?? ''), !empty($in['confirm_delete']), (string)($in['reason'] ?? ''), 14, $ctx);
        if (!empty($res['ok'])) { $sessions->clearCookie(); }
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    // --- Phase 02 Social REST APIs ---
    if (($uri === '/api/v1/feed' || $uri === '/api/v1/feed/following' || $uri === '/api/v1/feed/latest') && $method === 'GET') {
        $filter = $uri === '/api/v1/feed/following' ? 'following' : ($uri === '/api/v1/feed/latest' ? 'latest' : (string)($_GET['filter'] ?? 'for_you'));
        if ($filter === 'following' && !$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = max(1, min(30, (int)($_GET['limit'] ?? 15)));
        $data = $feedService->getFeed($currentUser ? (int)$currentUser['user_id'] : null, $filter, $page, $limit);
        $jsonResponse(['ok' => true] + $data);
    }
    if ($uri === '/api/v1/feed/refresh' && $method === 'POST') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $data = $feedService->getFeed((int)$currentUser['user_id'], 'for_you', 1, 15);
        $jsonResponse(['ok' => true] + $data);
    }
    if ($uri === '/api/v1/posts' && $method === 'POST') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $in = !empty($_POST) ? $_POST : $readJson();
        $res = $postService->createPost((int)$currentUser['user_id'], $in, $_FILES);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if (preg_match('#^/api/v1/posts/(\d+)$#', $uri, $mPost)) {
        $pid = (int)$mPost[1];
        if ($method === 'GET') {
            $post = $feedService->getPostDetail($pid, $currentUser ? (int)$currentUser['user_id'] : null);
            if (!$post) { $jsonResponse(['ok' => false, 'error' => 'Post not found or inaccessible.'], 404); }
            $jsonResponse(['ok' => true, 'post' => $post]);
        }
        if ($method === 'PATCH') {
            if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
            if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
            $res = $postService->editPost((int)$currentUser['user_id'], $pid, $readJson());
            $jsonResponse($res, (int)($res['status'] ?? 200));
        }

        // --- Step 05 API Routes: Business Pages & Organization Profiles ---
        if ($uri === '/api/v1/business-pages' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'pages' => $businessService->listPages($vid, (string)($_GET['q'] ?? ''), isset($_GET['type']) ? (string)$_GET['type'] : null)]);
        }
        if ($uri === '/api/v1/business-pages' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->createPage($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/business-pages/([a-z0-9-]+)$#', $uri, $m) && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $page = $businessService->getPageBySlug($m[1], $vid);
            $jsonResponse(['ok' => true, 'page' => $page, 'posts' => $businessService->listPosts((int)$page['id'])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/update$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->updatePage($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/archive$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->archivePage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->restorePage($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/follow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->followPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/unfollow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->unfollowPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'members' => $businessService->listMembers((int)$m[1], $uid)]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true, 'member' => $businessService->addOrUpdateMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0), (string)($in['role'] ?? 'editor'))]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team/remove$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->removeMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/posts$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->createPost($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->editPost($uid, (int)$m[1], $readStep04Json()));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/dashboard$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'dashboard' => $businessService->getDashboard($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->moderatePost($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/verify$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->submitVerification($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/admin/business-verifications/(\d+)/review$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.review')) {
                ErrorHandler::jsonError(403, 'Permission denied (verification.review).', 'FORBIDDEN', $requestId);
            }
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->reviewVerification($uid, (int)$m[1], (string)($in['decision'] ?? ''), (string)($in['notes'] ?? '')));
        }
        if ($method === 'DELETE') {
            if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
            if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
            $res = $postService->deletePost((int)$currentUser['user_id'], $pid);
            $jsonResponse($res, (int)($res['status'] ?? 200));
        }

        // --- Step 05 API Routes: Business Pages & Organization Profiles ---
        if ($uri === '/api/v1/business-pages' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'pages' => $businessService->listPages($vid, (string)($_GET['q'] ?? ''), isset($_GET['type']) ? (string)$_GET['type'] : null)]);
        }
        if ($uri === '/api/v1/business-pages' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->createPage($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/business-pages/([a-z0-9-]+)$#', $uri, $m) && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $page = $businessService->getPageBySlug($m[1], $vid);
            $jsonResponse(['ok' => true, 'page' => $page, 'posts' => $businessService->listPosts((int)$page['id'])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/update$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->updatePage($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/archive$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->archivePage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->restorePage($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/follow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->followPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/unfollow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->unfollowPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'members' => $businessService->listMembers((int)$m[1], $uid)]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true, 'member' => $businessService->addOrUpdateMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0), (string)($in['role'] ?? 'editor'))]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team/remove$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->removeMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/posts$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->createPost($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->editPost($uid, (int)$m[1], $readStep04Json()));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/dashboard$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'dashboard' => $businessService->getDashboard($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->moderatePost($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/verify$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->submitVerification($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/admin/business-verifications/(\d+)/review$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.review')) {
                ErrorHandler::jsonError(403, 'Permission denied (verification.review).', 'FORBIDDEN', $requestId);
            }
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->reviewVerification($uid, (int)$m[1], (string)($in['decision'] ?? ''), (string)($in['notes'] ?? '')));
        }
    }
    if (preg_match('#^/api/v1/posts/(\d+)/repost$#', $uri, $mRep)) {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        if ($method === 'POST') {
            $in = $readJson();
            $res = $postService->createPost((int)$currentUser['user_id'], ['content' => (string)($in['content'] ?? ''), 'visibility' => 'public', 'repost_of_post_id' => (int)$mRep[1]]);
            $jsonResponse($res, (int)($res['status'] ?? 200));
        }

        // --- Step 05 API Routes: Business Pages & Organization Profiles ---
        if ($uri === '/api/v1/business-pages' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'pages' => $businessService->listPages($vid, (string)($_GET['q'] ?? ''), isset($_GET['type']) ? (string)$_GET['type'] : null)]);
        }
        if ($uri === '/api/v1/business-pages' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->createPage($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/business-pages/([a-z0-9-]+)$#', $uri, $m) && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $page = $businessService->getPageBySlug($m[1], $vid);
            $jsonResponse(['ok' => true, 'page' => $page, 'posts' => $businessService->listPosts((int)$page['id'])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/update$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->updatePage($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/archive$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->archivePage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->restorePage($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/follow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->followPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/unfollow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->unfollowPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'members' => $businessService->listMembers((int)$m[1], $uid)]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true, 'member' => $businessService->addOrUpdateMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0), (string)($in['role'] ?? 'editor'))]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team/remove$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->removeMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/posts$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->createPost($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->editPost($uid, (int)$m[1], $readStep04Json()));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/dashboard$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'dashboard' => $businessService->getDashboard($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->moderatePost($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/verify$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->submitVerification($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/admin/business-verifications/(\d+)/review$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.review')) {
                ErrorHandler::jsonError(403, 'Permission denied (verification.review).', 'FORBIDDEN', $requestId);
            }
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->reviewVerification($uid, (int)$m[1], (string)($in['decision'] ?? ''), (string)($in['notes'] ?? '')));
        }
        if ($method === 'DELETE') {
            $res = $postService->removeRepost((int)$currentUser['user_id'], (int)$mRep[1]);
            $jsonResponse($res, (int)($res['status'] ?? 200));
        }

        // --- Step 05 API Routes: Business Pages & Organization Profiles ---
        if ($uri === '/api/v1/business-pages' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'pages' => $businessService->listPages($vid, (string)($_GET['q'] ?? ''), isset($_GET['type']) ? (string)$_GET['type'] : null)]);
        }
        if ($uri === '/api/v1/business-pages' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->createPage($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/business-pages/([a-z0-9-]+)$#', $uri, $m) && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $page = $businessService->getPageBySlug($m[1], $vid);
            $jsonResponse(['ok' => true, 'page' => $page, 'posts' => $businessService->listPosts((int)$page['id'])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/update$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->updatePage($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/archive$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->archivePage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->restorePage($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/follow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->followPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/unfollow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->unfollowPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'members' => $businessService->listMembers((int)$m[1], $uid)]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true, 'member' => $businessService->addOrUpdateMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0), (string)($in['role'] ?? 'editor'))]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team/remove$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->removeMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/posts$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->createPost($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->editPost($uid, (int)$m[1], $readStep04Json()));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/dashboard$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'dashboard' => $businessService->getDashboard($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->moderatePost($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/verify$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->submitVerification($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/admin/business-verifications/(\d+)/review$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.review')) {
                ErrorHandler::jsonError(403, 'Permission denied (verification.review).', 'FORBIDDEN', $requestId);
            }
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->reviewVerification($uid, (int)$m[1], (string)($in['decision'] ?? ''), (string)($in['notes'] ?? '')));
        }
    }
    if (preg_match('#^/api/v1/posts/(\d+)/reaction$#', $uri, $mRea)) {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        if ($method === 'PUT' || $method === 'POST') {
            $in = $readJson();
            $res = $engagementService->setReaction((int)$currentUser['user_id'], (int)$mRea[1], (string)($in['reaction_type'] ?? 'like'));
            $jsonResponse($res, (int)($res['status'] ?? 200));
        }

        // --- Step 05 API Routes: Business Pages & Organization Profiles ---
        if ($uri === '/api/v1/business-pages' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'pages' => $businessService->listPages($vid, (string)($_GET['q'] ?? ''), isset($_GET['type']) ? (string)$_GET['type'] : null)]);
        }
        if ($uri === '/api/v1/business-pages' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->createPage($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/business-pages/([a-z0-9-]+)$#', $uri, $m) && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $page = $businessService->getPageBySlug($m[1], $vid);
            $jsonResponse(['ok' => true, 'page' => $page, 'posts' => $businessService->listPosts((int)$page['id'])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/update$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->updatePage($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/archive$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->archivePage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->restorePage($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/follow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->followPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/unfollow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->unfollowPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'members' => $businessService->listMembers((int)$m[1], $uid)]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true, 'member' => $businessService->addOrUpdateMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0), (string)($in['role'] ?? 'editor'))]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team/remove$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->removeMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/posts$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->createPost($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->editPost($uid, (int)$m[1], $readStep04Json()));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/dashboard$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'dashboard' => $businessService->getDashboard($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->moderatePost($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/verify$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->submitVerification($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/admin/business-verifications/(\d+)/review$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.review')) {
                ErrorHandler::jsonError(403, 'Permission denied (verification.review).', 'FORBIDDEN', $requestId);
            }
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->reviewVerification($uid, (int)$m[1], (string)($in['decision'] ?? ''), (string)($in['notes'] ?? '')));
        }
        if ($method === 'DELETE') {
            $res = $engagementService->removeReaction((int)$currentUser['user_id'], (int)$mRea[1]);
            $jsonResponse($res, (int)($res['status'] ?? 200));
        }

        // --- Step 05 API Routes: Business Pages & Organization Profiles ---
        if ($uri === '/api/v1/business-pages' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'pages' => $businessService->listPages($vid, (string)($_GET['q'] ?? ''), isset($_GET['type']) ? (string)$_GET['type'] : null)]);
        }
        if ($uri === '/api/v1/business-pages' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->createPage($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/business-pages/([a-z0-9-]+)$#', $uri, $m) && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $page = $businessService->getPageBySlug($m[1], $vid);
            $jsonResponse(['ok' => true, 'page' => $page, 'posts' => $businessService->listPosts((int)$page['id'])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/update$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->updatePage($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/archive$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->archivePage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->restorePage($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/follow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->followPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/unfollow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->unfollowPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'members' => $businessService->listMembers((int)$m[1], $uid)]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true, 'member' => $businessService->addOrUpdateMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0), (string)($in['role'] ?? 'editor'))]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team/remove$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->removeMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/posts$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->createPost($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->editPost($uid, (int)$m[1], $readStep04Json()));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/dashboard$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'dashboard' => $businessService->getDashboard($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->moderatePost($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/verify$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->submitVerification($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/admin/business-verifications/(\d+)/review$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.review')) {
                ErrorHandler::jsonError(403, 'Permission denied (verification.review).', 'FORBIDDEN', $requestId);
            }
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->reviewVerification($uid, (int)$m[1], (string)($in['decision'] ?? ''), (string)($in['notes'] ?? '')));
        }
    }
    if (preg_match('#^/api/v1/posts/(\d+)/reactions$#', $uri, $mReas) && $method === 'GET') {
        $res = $engagementService->listReactions((int)$mReas[1], $currentUser ? (int)$currentUser['user_id'] : null);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if (preg_match('#^/api/v1/posts/(\d+)/comments$#', $uri, $mCom)) {
        $pid = (int)$mCom[1];
        if ($method === 'GET') {
            $res = $engagementService->listComments($pid, $currentUser ? (int)$currentUser['user_id'] : null);
            $jsonResponse($res, (int)($res['status'] ?? 200));
        }

        // --- Step 05 API Routes: Business Pages & Organization Profiles ---
        if ($uri === '/api/v1/business-pages' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'pages' => $businessService->listPages($vid, (string)($_GET['q'] ?? ''), isset($_GET['type']) ? (string)$_GET['type'] : null)]);
        }
        if ($uri === '/api/v1/business-pages' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->createPage($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/business-pages/([a-z0-9-]+)$#', $uri, $m) && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $page = $businessService->getPageBySlug($m[1], $vid);
            $jsonResponse(['ok' => true, 'page' => $page, 'posts' => $businessService->listPosts((int)$page['id'])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/update$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->updatePage($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/archive$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->archivePage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->restorePage($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/follow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->followPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/unfollow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->unfollowPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'members' => $businessService->listMembers((int)$m[1], $uid)]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true, 'member' => $businessService->addOrUpdateMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0), (string)($in['role'] ?? 'editor'))]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team/remove$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->removeMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/posts$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->createPost($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->editPost($uid, (int)$m[1], $readStep04Json()));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/dashboard$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'dashboard' => $businessService->getDashboard($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->moderatePost($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/verify$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->submitVerification($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/admin/business-verifications/(\d+)/review$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.review')) {
                ErrorHandler::jsonError(403, 'Permission denied (verification.review).', 'FORBIDDEN', $requestId);
            }
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->reviewVerification($uid, (int)$m[1], (string)($in['decision'] ?? ''), (string)($in['notes'] ?? '')));
        }
        if ($method === 'POST') {
            if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
            if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
            $in = $readJson();
            $res = $engagementService->addComment((int)$currentUser['user_id'], $pid, (string)($in['content'] ?? ''), !empty($in['parent_comment_id']) ? (int)$in['parent_comment_id'] : null);
            $jsonResponse($res, (int)($res['status'] ?? 200));
        }

        // --- Step 05 API Routes: Business Pages & Organization Profiles ---
        if ($uri === '/api/v1/business-pages' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'pages' => $businessService->listPages($vid, (string)($_GET['q'] ?? ''), isset($_GET['type']) ? (string)$_GET['type'] : null)]);
        }
        if ($uri === '/api/v1/business-pages' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->createPage($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/business-pages/([a-z0-9-]+)$#', $uri, $m) && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $page = $businessService->getPageBySlug($m[1], $vid);
            $jsonResponse(['ok' => true, 'page' => $page, 'posts' => $businessService->listPosts((int)$page['id'])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/update$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->updatePage($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/archive$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->archivePage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->restorePage($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/follow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->followPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/unfollow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->unfollowPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'members' => $businessService->listMembers((int)$m[1], $uid)]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true, 'member' => $businessService->addOrUpdateMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0), (string)($in['role'] ?? 'editor'))]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team/remove$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->removeMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/posts$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->createPost($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->editPost($uid, (int)$m[1], $readStep04Json()));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/dashboard$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'dashboard' => $businessService->getDashboard($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->moderatePost($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/verify$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->submitVerification($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/admin/business-verifications/(\d+)/review$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.review')) {
                ErrorHandler::jsonError(403, 'Permission denied (verification.review).', 'FORBIDDEN', $requestId);
            }
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->reviewVerification($uid, (int)$m[1], (string)($in['decision'] ?? ''), (string)($in['notes'] ?? '')));
        }
    }
    if (preg_match('#^/api/v1/comments/(\d+)$#', $uri, $mComId)) {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        if ($method === 'PATCH') {
            $in = $readJson();
            $res = $engagementService->editComment((int)$currentUser['user_id'], (int)$mComId[1], (string)($in['content'] ?? ''));
            $jsonResponse($res, (int)($res['status'] ?? 200));
        }

        // --- Step 05 API Routes: Business Pages & Organization Profiles ---
        if ($uri === '/api/v1/business-pages' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'pages' => $businessService->listPages($vid, (string)($_GET['q'] ?? ''), isset($_GET['type']) ? (string)$_GET['type'] : null)]);
        }
        if ($uri === '/api/v1/business-pages' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->createPage($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/business-pages/([a-z0-9-]+)$#', $uri, $m) && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $page = $businessService->getPageBySlug($m[1], $vid);
            $jsonResponse(['ok' => true, 'page' => $page, 'posts' => $businessService->listPosts((int)$page['id'])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/update$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->updatePage($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/archive$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->archivePage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->restorePage($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/follow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->followPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/unfollow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->unfollowPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'members' => $businessService->listMembers((int)$m[1], $uid)]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true, 'member' => $businessService->addOrUpdateMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0), (string)($in['role'] ?? 'editor'))]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team/remove$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->removeMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/posts$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->createPost($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->editPost($uid, (int)$m[1], $readStep04Json()));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/dashboard$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'dashboard' => $businessService->getDashboard($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->moderatePost($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/verify$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->submitVerification($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/admin/business-verifications/(\d+)/review$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.review')) {
                ErrorHandler::jsonError(403, 'Permission denied (verification.review).', 'FORBIDDEN', $requestId);
            }
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->reviewVerification($uid, (int)$m[1], (string)($in['decision'] ?? ''), (string)($in['notes'] ?? '')));
        }
        if ($method === 'DELETE') {
            $res = $engagementService->deleteComment((int)$currentUser['user_id'], (int)$mComId[1]);
            $jsonResponse($res, (int)($res['status'] ?? 200));
        }

        // --- Step 05 API Routes: Business Pages & Organization Profiles ---
        if ($uri === '/api/v1/business-pages' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'pages' => $businessService->listPages($vid, (string)($_GET['q'] ?? ''), isset($_GET['type']) ? (string)$_GET['type'] : null)]);
        }
        if ($uri === '/api/v1/business-pages' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->createPage($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/business-pages/([a-z0-9-]+)$#', $uri, $m) && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $page = $businessService->getPageBySlug($m[1], $vid);
            $jsonResponse(['ok' => true, 'page' => $page, 'posts' => $businessService->listPosts((int)$page['id'])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/update$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->updatePage($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/archive$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->archivePage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->restorePage($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/follow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->followPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/unfollow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->unfollowPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'members' => $businessService->listMembers((int)$m[1], $uid)]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true, 'member' => $businessService->addOrUpdateMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0), (string)($in['role'] ?? 'editor'))]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team/remove$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->removeMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/posts$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->createPost($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->editPost($uid, (int)$m[1], $readStep04Json()));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/dashboard$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'dashboard' => $businessService->getDashboard($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->moderatePost($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/verify$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->submitVerification($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/admin/business-verifications/(\d+)/review$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.review')) {
                ErrorHandler::jsonError(403, 'Permission denied (verification.review).', 'FORBIDDEN', $requestId);
            }
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->reviewVerification($uid, (int)$m[1], (string)($in['decision'] ?? ''), (string)($in['notes'] ?? '')));
        }
    }
    if (preg_match('#^/api/v1/comments/(\d+)/reaction$#', $uri, $mCRea)) {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $res = $engagementService->toggleCommentLike((int)$currentUser['user_id'], (int)$mCRea[1], $method !== 'DELETE');
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if (preg_match('#^/api/v1/posts/(\d+)/save$#', $uri, $mSave)) {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $res = $engagementService->toggleSave((int)$currentUser['user_id'], (int)$mSave[1], $method !== 'DELETE');
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/saved-posts' && $method === 'GET') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        $jsonResponse(['ok' => true] + $feedService->getSavedPosts((int)$currentUser['user_id'], max(1, (int)($_GET['page'] ?? 1))));
    }
    if (preg_match('#^/api/v1/posts/(\d+)/hide$#', $uri, $mHide) && $method === 'POST') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $jsonResponse($postService->hidePost((int)$currentUser['user_id'], (int)$mHide[1]));
    }
    if (preg_match('#^/api/v1/(posts|comments)/(\d+)/report$#', $uri, $mRepT) && $method === 'POST') {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $in = $readJson();
        $tType = $mRepT[1] === 'comments' ? 'comment' : 'post';
        $res = $postService->reportTarget((int)$currentUser['user_id'], $tType, (int)$mRepT[2], (string)($in['reason'] ?? ''));
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if (preg_match('#^/api/v1/users/(\d+)/mute$#', $uri, $mMute)) {
        if (!$currentUser) { $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401); }
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) { $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403); }
        $res = $discoveryService->setMute((int)$currentUser['user_id'], (int)$mMute[1], $method !== 'DELETE');
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if (($uri === '/api/v1/search' || str_starts_with($uri, '/api/v1/search/')) && $method === 'GET') {
        $type = match ($uri) {
            '/api/v1/search/users' => 'users',
            '/api/v1/search/posts' => 'posts',
            '/api/v1/search/hashtags' => 'hashtags',
            default => 'all',
        };
        $res = $discoveryService->search((string)($_GET['q'] ?? ''), $currentUser ? (int)$currentUser['user_id'] : null, $type, 20, (string)$ctx['ip']);
        $jsonResponse($res, (int)($res['status'] ?? 200));
    }
    if ($uri === '/api/v1/explore' && $method === 'GET') {
        $jsonResponse(['ok' => true] + $discoveryService->getExplore($currentUser ? (int)$currentUser['user_id'] : null));
    }
    if (preg_match('#^/api/v1/hashtags/([^/]+)/posts$#', $uri, $mTagApi) && $method === 'GET') {
        $jsonResponse(['ok' => true] + $discoveryService->getHashtagPosts(rawurldecode($mTagApi[1]), $currentUser ? (int)$currentUser['user_id'] : null));
    }
    if ($uri === '/api/v1/mentions/suggestions' && $method === 'GET') {
        $jsonResponse(['ok' => true, 'users' => $discoveryService->mentionSuggestions((string)($_GET['q'] ?? ''), $currentUser ? (int)$currentUser['user_id'] : null)]);
    }

    // --- Phase 03 API Routes: Messaging, Resumable Media, Copyright & WebRTC Calling ---
    $requireApiUser = static function () use ($currentUser, $jsonResponse): int {
        if (!$currentUser) {
            $jsonResponse(['ok' => false, 'error' => 'Authentication required.'], 401);
        }
        return (int)$currentUser['user_id'];
    };
    $requireApiCsrf = static function () use ($jsonResponse): void {
        if (!Security::verifyCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null)))) {
            $jsonResponse(['ok' => false, 'error' => 'Invalid CSRF token.'], 403);
        }
    };

    try {
        if ($uri === '/api/v1/messages/events' && $method === 'GET') {
            $uid = $requireApiUser();
            $afterId = max(0, (int)($_GET['after_id'] ?? 0));
            $messagingService->updatePresence($uid, 'online');
            $jsonResponse(['ok' => true, 'events' => $messagingService->pollEvents($uid, $afterId)]);
        }
        if ($uri === '/api/v1/messages/conversations/direct' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $conv = $messagingService->startDirectConversation($uid, (int)($in['target_user_id'] ?? 0));
            $jsonResponse(['ok' => true, 'conversation' => $conv], 201);
        }
        if ($uri === '/api/v1/messages/conversations/group' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $conv = $messagingService->createGroupConversation($uid, (string)($in['title'] ?? ''), (array)($in['member_ids'] ?? []), (string)($in['description'] ?? ''));
            $jsonResponse(['ok' => true, 'conversation' => $conv], 201);
        }
        if (preg_match('#^/api/v1/messages/conversations/(\d+)/send$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $msg = $messagingService->sendMessage($uid, (int)$m[1], $readJson());
            $jsonResponse(['ok' => true, 'message' => $msg], 201);
        }
        if (preg_match('#^/api/v1/messages/conversations/(\d+)/read$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $jsonResponse(['ok' => true] + $messagingService->markRead($uid, (int)$m[1], (int)($in['last_message_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/messages/conversations/(\d+)/typing$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $messagingService->setTyping($uid, (int)$m[1], !empty($in['typing']));
            $jsonResponse(['ok' => true]);
        }
        if (preg_match('#^/api/v1/messages/conversations/(\d+)/request$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $jsonResponse(['ok' => true] + $messagingService->respondToRequest($uid, (int)$m[1], (string)($in['decision'] ?? '')));
        }
        if (preg_match('#^/api/v1/messages/conversations/(\d+)/prefs$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'conversation' => $messagingService->updateConversationPrefs($uid, (int)$m[1], $readJson())]);
        }
        if (preg_match('#^/api/v1/messages/conversations/(\d+)/members$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $jsonResponse(['ok' => true] + $messagingService->manageGroupMember($uid, (int)$m[1], (string)($in['action'] ?? ''), (int)($in['target_user_id'] ?? 0), isset($in['role']) ? (string)$in['role'] : null));
        }
        if (preg_match('#^/api/v1/messages/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $jsonResponse(['ok' => true, 'message' => $messagingService->editMessage($uid, (int)$m[1], (string)($in['body'] ?? ''))]);
        }
        if (preg_match('#^/api/v1/messages/(\d+)/delete$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $jsonResponse(['ok' => true] + $messagingService->deleteMessage($uid, (int)$m[1], (string)($in['scope'] ?? 'me')));
        }
        if (preg_match('#^/api/v1/messages/(\d+)/react$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $jsonResponse(['ok' => true, 'message' => $messagingService->reactToMessage($uid, (int)$m[1], (string)($in['reaction'] ?? ''))]);
        }
        if (preg_match('#^/api/v1/messages/(\d+)/pin$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $jsonResponse(['ok' => true, 'message' => $messagingService->pinMessage($uid, (int)$m[1], !empty($in['pin']))]);
        }
        if (preg_match('#^/api/v1/messages/(\d+)/report$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $jsonResponse(['ok' => true] + $messagingService->reportMessage($uid, (int)$m[1], (string)($in['reason'] ?? '')));
        }

        // Resumable Media Upload API
        if ($uri === '/api/v1/media/upload/initiate' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $uploadService->initiate($uid, $readJson()), 201);
        }
        if (preg_match('#^/api/v1/media/upload/([a-zA-Z0-9_-]+)/chunk$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $chunkIndex = (int)($_POST['chunk_index'] ?? -1);
            $bytes = '';
            if (!empty($_FILES['chunk']['tmp_name']) && is_uploaded_file($_FILES['chunk']['tmp_name'])) {
                $bytes = (string)file_get_contents($_FILES['chunk']['tmp_name']);
            } else {
                $bytes = (string)file_get_contents('php://input');
            }
            $jsonResponse(['ok' => true] + $uploadService->uploadChunk($uid, $m[1], $chunkIndex, $bytes));
        }
        if (preg_match('#^/api/v1/media/upload/([a-zA-Z0-9_-]+)/finalize$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $jsonResponse(['ok' => true, 'media' => $uploadService->finalize($uid, $m[1], (string)($in['visibility'] ?? 'private'))]);
        }
        if (preg_match('#^/api/v1/media/upload/([a-zA-Z0-9_-]+)/cancel$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $uploadService->cancel($uid, $m[1]));
        }

        // Copyright Reports & Appeals API
        if ($uri === '/api/v1/copyright/report' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $rep = $copyrightService->submitReport($uid, isset($in['media_object_id']) ? (int)$in['media_object_id'] : null, (string)($in['claim_type'] ?? 'copyright_claim'), (string)($in['evidence_text'] ?? ''));
            $jsonResponse(['ok' => true, 'report' => $rep], 201);
        }
        if ($uri === '/api/v1/copyright/appeal' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $app = $copyrightService->submitAppeal((int)($in['report_id'] ?? 0), $uid, (string)($in['reason'] ?? ''));
            $jsonResponse(['ok' => true, 'appeal' => $app], 201);
        }

        // Self-Hosted WebRTC Calling Signaling API
        if ($uri === '/api/v1/calls/ice-config' && $method === 'GET') {
            $requireApiUser();
            $jsonResponse(['ok' => true] + $callService->getIceServersConfig());
        }
        if ($uri === '/api/v1/calls/initiate' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $call = $callService->initiateCall($uid, (int)($in['conversation_id'] ?? 0), (string)($in['call_type'] ?? 'audio'));
            $jsonResponse(['ok' => true, 'call' => $call], 201);
        }
        if (preg_match('#^/api/v1/calls/([a-zA-Z0-9_-]+)/accept$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'call' => $callService->acceptCall($uid, $m[1])]);
        }
        if (preg_match('#^/api/v1/calls/([a-zA-Z0-9_-]+)/reject$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'call' => $callService->rejectCall($uid, $m[1])]);
        }
        if (preg_match('#^/api/v1/calls/([a-zA-Z0-9_-]+)/end$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'call' => $callService->endCall($uid, $m[1])]);
        }
        if (preg_match('#^/api/v1/calls/([a-zA-Z0-9_-]+)/signal$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readJson();
            $jsonResponse(['ok' => true] + $callService->sendSignal($uid, $m[1], (int)($in['target_user_id'] ?? 0), (string)($in['signal_type'] ?? ''), (array)($in['payload'] ?? [])));
        }
        if (preg_match('#^/api/v1/calls/([a-zA-Z0-9_-]+)/poll$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true] + $callService->pollSignals($uid, $m[1], max(0, (int)($_GET['after_id'] ?? 0))));
        }

        // --- Step 04 API Routes: Communities & Discussions ---
        $readStep04Json = static function () use ($jsonResponse): array {
            $raw = file_get_contents('php://input') ?: '';
            if (strlen($raw) > 65536) {
                $jsonResponse(['ok' => false, 'error' => 'Request payload too large.'], 413);
            }
            if (trim($raw) === '') {
                return [];
            }
            $decoded = json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                $jsonResponse(['ok' => false, 'error' => 'Invalid JSON payload.'], 400);
            }
            return $decoded;
        };
        if ($uri === '/api/v1/communities' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'communities' => $communityService->listCommunities($vid, (string)($_GET['q'] ?? ''))]);
        }
        if ($uri === '/api/v1/communities/search' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $q = (string)($_GET['q'] ?? '');
            $jsonResponse(['ok' => true, 'communities' => $communityService->listCommunities($vid, $q), 'discussions' => $discussionService->searchDiscussions($q, $vid)]);
        }
        if ($uri === '/api/v1/communities' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'community' => $communityService->createCommunity($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/communities/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'community' => $communityService->editCommunity($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/communities/(\d+)/settings$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'community' => $communityService->updateCommunitySettings($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/communities/(\d+)/delete$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $communityService->deleteCommunity($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/communities/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'community' => $communityService->restoreCommunity($uid, (int)$m[1])]);
        }
        if ($uri === '/api/v1/admin/platform-audit-logs' && $method === 'GET') {
            $uid = $requireApiUser();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx) {
                ErrorHandler::jsonError(403, 'Administrator access required.', 'FORBIDDEN', $requestId);
            }
            $res = $adminService->listPlatformAuditLogs(
                $adminCtx,
                (int)($_GET['limit'] ?? 50),
                (int)($_GET['offset'] ?? 0),
                isset($_GET['action_type']) ? (string)$_GET['action_type'] : null
            );
            $jsonResponse($res, (int)($res['status'] ?? 200));
        }

        // --- Step 05 API Routes: Business Pages & Organization Profiles ---
        if ($uri === '/api/v1/business-pages' && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $jsonResponse(['ok' => true, 'pages' => $businessService->listPages($vid, (string)($_GET['q'] ?? ''), isset($_GET['type']) ? (string)$_GET['type'] : null)]);
        }
        if ($uri === '/api/v1/business-pages' && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->createPage($uid, $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/business-pages/([a-z0-9-]+)$#', $uri, $m) && $method === 'GET') {
            $vid = $currentUser ? (int)$currentUser['user_id'] : null;
            $page = $businessService->getPageBySlug($m[1], $vid);
            $jsonResponse(['ok' => true, 'page' => $page, 'posts' => $businessService->listPosts((int)$page['id'])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/update$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->updatePage($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/archive$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->archivePage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/restore$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'page' => $businessService->restorePage($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/follow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->followPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/unfollow$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->unfollowPage($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'members' => $businessService->listMembers((int)$m[1], $uid)]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true, 'member' => $businessService->addOrUpdateMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0), (string)($in['role'] ?? 'editor'))]);
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/team/remove$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->removeMember($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/posts$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->createPost($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->editPost($uid, (int)$m[1], $readStep04Json()));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/dashboard$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'dashboard' => $businessService->getDashboard($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/business-pages/posts/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->moderatePost($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/business-pages/(\d+)/verify$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $businessService->submitVerification($uid, (int)$m[1], $readStep04Json()), 201);
        }
        if (preg_match('#^/api/v1/admin/business-verifications/(\d+)/review$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $adminCtx = $adminService->getAdminContext($uid);
            if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.review')) {
                ErrorHandler::jsonError(403, 'Permission denied (verification.review).', 'FORBIDDEN', $requestId);
            }
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $businessService->reviewVerification($uid, (int)$m[1], (string)($in['decision'] ?? ''), (string)($in['notes'] ?? '')));
        }
        if (preg_match('#^/api/v1/communities/(\d+)/join$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $communityService->joinCommunity($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/communities/(\d+)/leave$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $communityService->leaveCommunity($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/communities/(\d+)/invite$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $communityService->inviteUser($uid, (int)$m[1], (int)($in['target_user_id'] ?? 0)));
        }
        if (preg_match('#^/api/v1/communities/(\d+)/members/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $communityService->moderateMember($uid, (int)$m[1], (string)($in['action'] ?? ''), (int)($in['target_user_id'] ?? 0), isset($in['role']) ? (string)$in['role'] : null));
        }
        if (preg_match('#^/api/v1/communities/(\d+)/discussions$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'discussion' => $discussionService->createDiscussion($uid, (int)$m[1], $readStep04Json())], 201);
        }
        if (preg_match('#^/api/v1/communities/discussions/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true, 'discussion' => $discussionService->editDiscussion($uid, (int)$m[1], $readStep04Json())]);
        }
        if (preg_match('#^/api/v1/communities/discussions/(\d+)/comment$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $discussionService->addComment($uid, (int)$m[1], (string)($in['body'] ?? ''), isset($in['parent_comment_id']) ? (int)$in['parent_comment_id'] : null), 201);
        }
        if (preg_match('#^/api/v1/communities/comments/(\d+)/edit$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $discussionService->editComment($uid, (int)$m[1], (string)($in['body'] ?? '')));
        }
        if (preg_match('#^/api/v1/communities/comments/(\d+)/delete$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $discussionService->deleteComment($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/communities/discussions/(\d+)/react$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $discussionService->reactToDiscussion($uid, (int)$m[1], (string)($in['reaction_type'] ?? 'upvote')));
        }
        if (preg_match('#^/api/v1/communities/discussions/(\d+)/unreact$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $discussionService->removeReaction($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/communities/polls/(\d+)/vote$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $discussionService->votePoll($uid, (int)$m[1], (array)($in['option_ids'] ?? [])));
        }
        if (preg_match('#^/api/v1/communities/polls/(\d+)/unvote$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $jsonResponse(['ok' => true] + $discussionService->removeVote($uid, (int)$m[1]));
        }
        if (preg_match('#^/api/v1/communities/discussions/(\d+)/moderate$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $discussionService->moderateDiscussion($uid, (int)$m[1], (string)($in['action'] ?? '')));
        }
        if (preg_match('#^/api/v1/communities/(\d+)/report$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $discussionService->reportTarget($uid, (int)$m[1], (string)($in['target_type'] ?? ''), (int)($in['target_id'] ?? 0), (string)($in['reason'] ?? '')), 201);
        }
        if (preg_match('#^/api/v1/communities/(\d+)/reports$#', $uri, $m) && $method === 'GET') {
            $uid = $requireApiUser();
            $jsonResponse(['ok' => true, 'reports' => $discussionService->listReports($uid, (int)$m[1])]);
        }
        if (preg_match('#^/api/v1/communities/(\d+)/reports/(\d+)/resolve$#', $uri, $m) && $method === 'POST') {
            $uid = $requireApiUser(); $requireApiCsrf();
            $in = $readStep04Json();
            $jsonResponse(['ok' => true] + $discussionService->resolveReport($uid, (int)$m[1], (int)$m[2], (string)($in['decision'] ?? 'resolved'), (string)($in['notes'] ?? '')));
        }
    } catch (\RuntimeException $re) {
        $code = $re->getCode();
        $status = ($code >= 400 && $code < 600) ? $code : 400;
        $errCode = match ($status) {
            401 => 'UNAUTHORIZED',
            403 => 'FORBIDDEN',
            404 => 'NOT_FOUND',
            422 => 'VALIDATION_ERROR',
            429 => 'RATE_LIMITED',
            default => 'BAD_REQUEST',
        };
        ErrorHandler::jsonError($status, $re->getMessage(), $errCode, $requestId);
    } catch (\Throwable $e) {
        ErrorHandler::logException($e, $requestId, 'api');
        ErrorHandler::jsonError(500, 'An unexpected server error occurred.', 'INTERNAL_ERROR', $requestId);
    }

    ErrorHandler::jsonError(404, 'Endpoint not found.', 'NOT_FOUND', $requestId);
}

// --- Web Routes ---
if ($uri === '/') {
    if ($currentUser) {
        header('Location: /feed');
        exit;
    }
    $csrfHome = Security::e(Security::csrfToken());
    $statsUsers = 0;
    $statsPosts = 0;
    try {
        $statsUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active' AND deleted_at IS NULL")->fetchColumn();
        $statsPosts = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE visibility = 'public' AND deleted_at IS NULL")->fetchColumn();
    } catch (\Throwable $e) {
        $statsUsers = 0;
        $statsPosts = 0;
    }

    $cardStyle = 'padding:12px;background:rgba(255,255,255,0.68);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);border:1px solid rgba(255,255,255,0.8);box-shadow:0 8px 24px rgba(17,17,17,0.06);display:block;color:inherit;text-decoration:none;';
    $homeHtml = '<style>.alo-hero-grid{display:grid;grid-template-columns:minmax(320px,510px) 400px;justify-content:center;gap:64px;align-items:center}.alo-bottom-bar{position:absolute;left:0;right:0;bottom:0;height:8px;background:#111111;pointer-events:none;z-index:3}.alo-feature-link:hover,.alo-feature-link:focus-visible{border-color:#E72B83!important;text-decoration:none}.alo-stats-strip{background:#FFFFFF;border-top:1px solid var(--color-border);padding:16px 24px}.alo-stats-grid{max-width:1120px;margin:0 auto;display:grid;grid-template-columns:repeat(4,1fr);gap:16px;align-items:center}@media(prefers-color-scheme:dark){.alo-bottom-bar{background:#E72B83}}@media(max-width:980px){.alo-hero-grid{grid-template-columns:1fr;gap:28px}.alo-hero-login-card{order:-1}.alo-stats-grid{grid-template-columns:repeat(2,1fr)}}@media(max-width:768px){.site-header,.alo-hero-left-col,.alo-stats-strip,.alo-site-footer,.alo-bottom-bar{display:none!important}.mobile-auth-logo{display:flex!important}.alo-hero-wrap{min-height:100dvh!important;padding:16px 0!important}.alo-hero-login-card{padding:22px!important}}@media(max-width:520px){.alo-stats-grid{grid-template-columns:1fr}}</style>
    <div class="alo-hero-wrap" style="position:relative;overflow:hidden;background:#FFFFFF;min-height:calc(100vh - 68px);display:flex;flex-direction:column;justify-content:space-between;">
      <div style="position:relative;flex:1;display:flex;align-items:center;padding:32px 0 40px;">
        <div id="alo-hero-slides" class="alo-hero-3d" aria-hidden="true" style="position:absolute;inset:0;pointer-events:none;">
          <div class="alo-hero-slide active" style="position:absolute;inset:0;background:url(\'/assets/hero-markets.jpg\') center center / cover no-repeat;opacity:1;transition:opacity 0.9s ease;"></div>
          <div class="alo-hero-slide" style="position:absolute;inset:0;background:url(\'/assets/hero-jobs.jpg\') center center / cover no-repeat;opacity:0;transition:opacity 0.9s ease;"></div>
          <div class="alo-hero-slide" style="position:absolute;inset:0;background:url(\'/assets/hero-team.jpg\') center center / cover no-repeat;transform:scaleX(-1);opacity:0;transition:opacity 0.9s ease;"></div>
          <div class="alo-hero-slide" style="position:absolute;inset:0;background:url(\'/assets/hero-business.jpg\') center center / cover no-repeat;transform:scaleX(-1);opacity:0;transition:opacity 0.9s ease;"></div>
          <div class="alo-hero-slide" style="position:absolute;inset:0;background:url(\'/assets/hero-media.jpg\') center center / cover no-repeat;transform:scaleX(-1);opacity:0;transition:opacity 0.9s ease;"></div>
        </div>
        <div aria-hidden="true" style="position:absolute;inset:0;background:linear-gradient(90deg,rgba(255,255,255,0.82) 0%,rgba(255,255,255,0.48) 38%,rgba(255,255,255,0.10) 72%,rgba(255,255,255,0.14) 100%);pointer-events:none;"></div>
        <div class="alo-bottom-bar" aria-hidden="true"></div>
        <div class="container" style="max-width:1120px;padding:0 24px;position:relative;z-index:2;width:100%;">
          <div class="alo-hero-grid">
            <div class="alo-hero-left-col">
              <h1 style="font-size:clamp(2rem,3.6vw,3rem);line-height:1.1;margin:0 0 12px;font-weight:800;color:#111111;">Connect. Share. Grow.<br>Together on <span style="color:#E72B83;">Alo</span></h1>
              <p style="font-size:1rem;margin:0 0 18px;max-width:460px;color:#111111;font-weight:500;text-shadow:0 1px 12px rgba(255,255,255,0.95);">A global community platform to share ideas, build opportunities and grow together.</p>
              <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(135px,1fr));gap:10px;margin-bottom:20px;">
                <a href="/explore" class="card alo-feature-link" style="' . $cardStyle . '"><div style="color:#E72B83;margin-bottom:4px;">' . \App\View\Icons::svg('users', 18) . '</div><strong style="font-size:.9rem;">Social Network</strong><div class="muted" style="font-size:.78rem;margin-top:2px;">Connect with people worldwide</div></a>
                <a href="/pages" class="card alo-feature-link" style="' . $cardStyle . '"><div style="color:#E72B83;margin-bottom:4px;">' . \App\View\Icons::svg('trending-up', 18) . '</div><strong style="font-size:.9rem;">Business Tools</strong><div class="muted" style="font-size:.78rem;margin-top:2px;">Grow your business globally</div></a>
                <div class="card" aria-disabled="true" title="Learning module coming soon" style="' . $cardStyle . 'opacity:0.86;"><div style="color:#E72B83;margin-bottom:4px;">' . \App\View\Icons::svg('graduation-cap', 18) . '</div><strong style="font-size:.9rem;">Learn &amp; Train</strong><div class="muted" style="font-size:.78rem;margin-top:2px;">Build skills (Coming soon)</div></div>
                <div class="card" aria-disabled="true" title="Job portal module coming soon" style="' . $cardStyle . 'opacity:0.86;"><div style="color:#E72B83;margin-bottom:4px;">' . \App\View\Icons::svg('briefcase', 18) . '</div><strong style="font-size:.9rem;">Job Portal</strong><div class="muted" style="font-size:.78rem;margin-top:2px;">Career portal (Coming soon)</div></div>
                <a href="/explore" class="card alo-feature-link" style="' . $cardStyle . '"><div style="color:#E72B83;margin-bottom:4px;">' . \App\View\Icons::svg('camera', 18) . '</div><strong style="font-size:.9rem;">Video &amp; Media</strong><div class="muted" style="font-size:.78rem;margin-top:2px;">Share your content with the world</div></a>
                <a href="/explore#community" class="card alo-feature-link" style="' . $cardStyle . '"><div style="color:#E72B83;margin-bottom:4px;">' . \App\View\Icons::svg('compass', 18) . '</div><strong style="font-size:.9rem;">Global Community</strong><div class="muted" style="font-size:.78rem;margin-top:2px;">Be part of something bigger</div></a>
              </div>
              <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                <a class="btn btn-primary" href="/signup" style="background:#E72B83;border-color:#E72B83;border-radius:999px;padding:10px 22px;">Join Alo Free &rarr;</a>
                <button type="button" class="btn btn-secondary" disabled aria-disabled="true" title="Platform introduction video coming soon" style="border-radius:999px;padding:10px 18px;background:rgba(255,255,255,0.72);opacity:0.65;cursor:not-allowed;">' . \App\View\Icons::svg('play-circle', 18) . '<span>Watch Intro (Coming Soon)</span></button>
              </div>
            </div>
            <div class="card alo-hero-login-card" style="padding:26px;width:100%;box-shadow:0 20px 48px rgba(17,17,17,.12);border-radius:18px;background:rgba(255,255,255,0.78);backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px);border:1px solid rgba(255,255,255,0.75);">
              <div class="mobile-auth-logo" style="display:none;justify-content:center;margin-bottom:14px;"><img src="/assets/logo.svg" alt="Alo Logo" width="48" height="48" style="border-radius:12px;"></div>
              <h2 style="margin:0 0 6px;font-size:1.35rem;text-align:center;">Welcome Back!</h2>
              <p class="muted" style="margin:0 0 18px;font-size:.88rem;text-align:center;">Sign in to continue to Alo Global Ecosystem</p>
              <form method="post" action="/login" style="display:flex;flex-direction:column;gap:14px;">
                <input type="hidden" name="csrf_token" value="' . $csrfHome . '">
                <div><label class="form-label" for="home-login-id">Email or Phone Number</label><input id="home-login-id" class="form-input" name="identifier" type="text" required placeholder="Email or Phone Number"></div>
                <div><label class="form-label" for="home-login-pw">Password</label><div style="position:relative;display:flex;align-items:center;"><input id="home-login-pw" class="form-input" name="password" type="password" required placeholder="Password" style="padding-right:42px;"><button type="button" aria-label="Toggle password visibility" onclick="var p=document.getElementById(\'home-login-pw\');p.type=p.type===\'password\'?\'text\':\'password\';" style="position:absolute;right:10px;background:none;border:0;cursor:pointer;color:var(--color-text-secondary);padding:4px;">' . \App\View\Icons::svg('eye-off', 18) . '</button></div></div>
                <div style="display:flex;justify-content:space-between;align-items:center;font-size:.85rem;">
                  <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="remember_me" value="1"> Remember Me</label>
                  <a href="/forgot-password" style="color:#E72B83;">Forgot Password?</a>
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;background:#E72B83;border-color:#E72B83;border-radius:999px;height:44px;">Log In &rarr;</button>
              </form>
              <div style="text-align:center;margin-top:16px;font-size:.88rem;" class="muted">Don\'t have an account? <a href="/signup" style="color:#E72B83;font-weight:600;">Create Account</a></div>
            </div>
          </div>
        </div>
      </div>
      <section class="alo-stats-strip" aria-label="Platform Statistics">
        <div class="alo-stats-grid">
          <div style="display:flex;align-items:center;gap:10px;"><span style="color:#E72B83;">' . \App\View\Icons::svg('users', 20) . '</span><div><div style="font-weight:700;color:#111111;font-size:1.05rem;">' . number_format($statsUsers) . '</div><div class="muted" style="font-size:.8rem;">Global Users</div></div></div>
          <div style="display:flex;align-items:center;gap:10px;"><span style="color:#E72B83;">' . \App\View\Icons::svg('compass', 20) . '</span><div><div style="font-weight:700;color:#111111;font-size:1.05rem;">' . number_format($statsPosts) . '</div><div class="muted" style="font-size:.8rem;">Active Community Posts</div></div></div>
          <div style="display:flex;align-items:center;gap:10px;"><span style="color:#E72B83;">' . \App\View\Icons::svg('briefcase', 20) . '</span><div><div style="font-weight:700;color:#111111;font-size:1.05rem;">Launching Soon</div><div class="muted" style="font-size:.8rem;">Job Opportunities</div></div></div>
          <div style="display:flex;align-items:center;gap:10px;"><span style="color:#E72B83;">' . \App\View\Icons::svg('heart', 20) . '</span><div><div style="font-weight:700;color:#111111;font-size:1.05rem;">Not Yet Rated</div><div class="muted" style="font-size:.8rem;">User Rating</div></div></div>
        </div>
      </section>
      <footer class="alo-site-footer" role="contentinfo" style="background:#111111;color:#FFFFFF;padding:16px 20px;">
        <div class="container" style="max-width:1120px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;font-size:.88rem;">
          <span style="color:#FFFFFF;">&copy; 2026 Alo Global Ecosystem. All rights reserved.</span>
          <nav aria-label="Footer Navigation" style="display:flex;gap:16px;flex-wrap:wrap;align-items:center;">
            <a href="/explore" style="color:#FFFFFF;">Explore</a>
            <a href="/search" style="color:#FFFFFF;">Search</a>
            <a href="/login" style="color:#FFFFFF;">Sign In</a>
            <a href="/signup" style="color:#E72B83;font-weight:600;">Create Account</a>
            <span class="muted" style="color:#A1A1AA;" title="About, Privacy, Terms, Help, and Contact pages coming soon">About &middot; Privacy &middot; Terms &middot; Help &middot; Contact (Coming Soon)</span>
          </nav>
        </div>
      </footer>
    </div>
    <script>
      (function(){
        if (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
        var slides = document.querySelectorAll("#alo-hero-slides .alo-hero-slide");
        if (slides.length < 2) return;
        var idx = 0;
        setInterval(function(){
          slides[idx].style.opacity = "0";
          idx = (idx + 1) % slides.length;
          slides[idx].style.opacity = "1";
        }, 3000);
      })();
    </script>';
    Layout::render('Welcome', $homeHtml);
    exit;
}

if ($uri === '/signup') {
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            Layout::render('Sign Up', AuthViews::signup('Invalid security token. Please refresh and try again.', $_POST));
            exit;
        }
        $res = $auth->register($_POST, $ctx);
        if (!empty($res['ok'])) {
            header('Location: ' . $res['next_route']);
            exit;
        }
        Layout::render('Sign Up', AuthViews::signup((string)($res['error'] ?? 'Registration failed.'), $_POST));
        exit;
    }
    Layout::render('Sign Up', AuthViews::signup());
    exit;
}

if ($uri === '/login') {
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            Layout::render('Sign In', AuthViews::login('Invalid security token.'));
            exit;
        }
        $res = $auth->login($_POST, $ctx);
        if (!empty($res['ok'])) {
            header('Location: ' . $res['next_route']);
            exit;
        }
        Layout::render('Sign In', AuthViews::login((string)($res['error'] ?? 'Invalid credentials.')));
        exit;
    }
    Layout::render('Sign In', AuthViews::login());
    exit;
}

if ($uri === '/logout' && $method === 'POST') {
    if (Security::verifyCsrf($_POST['csrf_token'] ?? null) && $rawSession) {
        $sessions->revokeSession($rawSession);
    }
    $sessions->clearCookie();
    header('Location: /login');
    exit;
}

if ($uri === '/verify-email' || $uri === '/verify-phone') {
    if (!$currentUser) {
        header('Location: /login');
        exit;
    }
    $type = $uri === '/verify-phone' ? 'phone' : 'email';
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            Layout::render('Verify Contact', AuthViews::verifyContact($type, 'Invalid security token.'));
            exit;
        }
        if (($_POST['intent'] ?? 'verify') === 'resend') {
            $res = $auth->resendContactOtp((int)$currentUser['user_id'], $type);
            Layout::render('Verify Contact', AuthViews::verifyContact($type, $res['ok'] ? null : ($res['error'] ?? null), $res['ok'] ? ($res['message'] ?? 'Code sent.') : null));
            exit;
        }
        if (($_POST['intent'] ?? '') === 'change') {
            $res = $auth->resendContactOtp((int)$currentUser['user_id'], $type, (string)($_POST['contact_value'] ?? ''));
            Layout::render('Verify Contact', AuthViews::verifyContact($type, $res['ok'] ? null : ($res['error'] ?? null), $res['ok'] ? ($res['message'] ?? 'Contact updated and code sent.') : null));
            exit;
        }
        $res = $auth->verifyContactOtp((int)$currentUser['user_id'], $type, (string)($_POST['otp'] ?? ''));
        if (!empty($res['ok'])) {
            header('Location: ' . $res['next_route']);
            exit;
        }
        Layout::render('Verify Contact', AuthViews::verifyContact($type, (string)($res['error'] ?? 'Verification failed.')));
        exit;
    }
    Layout::render('Verify Contact', AuthViews::verifyContact($type));
    exit;
}

if ($uri === '/forgot-password') {
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            Layout::render('Forgot Password', AuthViews::forgotPassword('Invalid security token.'));
            exit;
        }
        $res = $auth->forgotPassword((string)($_POST['identifier'] ?? ''), $ctx);
        Layout::render('Forgot Password', AuthViews::forgotPassword(null, (string)$res['message']));
        exit;
    }
    Layout::render('Forgot Password', AuthViews::forgotPassword());
    exit;
}

if ($uri === '/reset-password') {
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            Layout::render('Reset Password', AuthViews::resetPassword((string)($_POST['token'] ?? ''), 'Invalid security token.'));
            exit;
        }
        $res = $auth->resetPassword((string)($_POST['token'] ?? ''), (string)($_POST['password'] ?? ''), (string)($_POST['confirm_password'] ?? ''), $ctx);
        if (!empty($res['ok'])) {
            Layout::render('Sign In', AuthViews::login(null, (string)$res['message']));
            exit;
        }
        Layout::render('Reset Password', AuthViews::resetPassword((string)($_POST['token'] ?? ''), (string)($res['error'] ?? 'Unable to reset password.')));
        exit;
    }
    Layout::render('Reset Password', AuthViews::resetPassword((string)($_GET['token'] ?? '')));
    exit;
}

if ($uri === '/onboarding/profile') {
    if (!$currentUser) {
        header('Location: /login');
        exit;
    }
    $err = null;
    $okMsg = null;
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $err = 'Invalid security token.';
        } else {
            $res = $profiles->updateMyProfile((int)$currentUser['user_id'], $_POST);
            if (!empty($res['ok'])) {
                $okMsg = 'Profile saved successfully.';
            } else {
                $err = (string)($res['error'] ?? 'Could not save profile.');
            }
        }
    }
    $myProf = $profiles->getMyProfile((int)$currentUser['user_id']) ?? [];
    Layout::render('Profile Onboarding', ProfileViews::onboarding($myProf, $err, $okMsg), $currentUser);
    exit;
}

if ($uri === '/settings/profile') {
    if (!$currentUser) {
        header('Location: /login');
        exit;
    }
    $err = null;
    $okMsg = null;
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $err = 'Invalid security token.';
        } elseif (($_POST['action'] ?? '') === 'upload_photo') {
            $res = $profiles->uploadProfileImage((int)$currentUser['user_id'], $_FILES['image'] ?? [], (string)($_POST['purpose'] ?? 'profile_photo'));
            if (!empty($res['ok'])) { $okMsg = 'Image uploaded successfully.'; } else { $err = (string)($res['error'] ?? 'Upload failed.'); }
        } elseif (($_POST['action'] ?? '') === 'remove_photo') {
            $res = $profiles->removeProfileImage((int)$currentUser['user_id'], (string)($_POST['purpose'] ?? 'profile_photo'));
            if (!empty($res['ok'])) { $okMsg = 'Photo removed.'; } else { $err = (string)($res['error'] ?? 'Failed to remove photo.'); }
        } else {
            $res = $profiles->updateMyProfile((int)$currentUser['user_id'], $_POST);
            if (!empty($res['ok'])) { $okMsg = 'Profile updated successfully.'; } else { $err = (string)($res['error'] ?? 'Update failed.'); }
        }
    }
    $myProf = $profiles->getMyProfile((int)$currentUser['user_id']) ?? [];
    Layout::render('Profile Settings', ProfileViews::editProfile($myProf, $err, $okMsg), $currentUser);
    exit;
}

if (preg_match('#^/admin/docs/(\d+)$#', $uri, $mDoc) && $method === 'GET') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $adminCtx = $adminService->getAdminContext((int)$currentUser['user_id']);
    if (!$adminCtx) {
        http_response_code(403);
        Layout::render('Forbidden', '<div class="container" style="padding:48px 20px;max-width:640px;"><div class="card"><h1 class="h1">403 — Forbidden</h1><p class="text-secondary">Administrator privileges required.</p></div></div>', $currentUser);
        exit;
    }
    $docRes = $adminService->readVerificationDocument($adminCtx, (int)$mDoc[1], (string)$ctx['ip']);
    if (empty($docRes['ok'])) {
        http_response_code((int)($docRes['status'] ?? 403));
        Layout::render('Unavailable', '<div class="container" style="padding:48px 20px;max-width:640px;"><div class="card"><h1 class="h1">Document Unavailable</h1><p class="text-secondary">' . Security::e((string)($docRes['error'] ?? 'Denied')) . '</p></div></div>', $currentUser);
        exit;
    }
    header('Content-Type: ' . $docRes['mime_type']);
    header('Content-Disposition: attachment; filename="verification-doc-' . (int)$mDoc[1] . '"');
    header('X-Content-Type-Options: nosniff');
    echo $docRes['bytes'];
    exit;
}

if ($uri === '/admin') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $adminCtx = $adminService->getAdminContext((int)$currentUser['user_id']);
    if (!$adminCtx) {
        http_response_code(403);
        Layout::render('Forbidden', '<div class="container" style="padding:48px 20px;max-width:640px;"><div class="card"><h1 class="h1">403 — Forbidden</h1><p class="text-secondary">You are not authorized to access the administration console.</p></div></div>', $currentUser);
        exit;
    }
    $err = null;
    $okMsg = null;
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $err = 'Invalid security token.';
        } else {
            $act = (string)($_POST['action'] ?? '');
            if ($act === 'suspend_user' || $act === 'restore_user') {
                $res = $adminService->setAccountSuspension($adminCtx, (int)($_POST['target_user_id'] ?? 0), $act === 'suspend_user', 'Admin action', (string)$ctx['ip']);
                if (!empty($res['ok'])) { $okMsg = 'User account updated.'; } else { $err = (string)($res['error'] ?? 'Failed.'); }
            } elseif ($act === 'review_case') {
                $res = $adminService->reviewVerification($adminCtx, (int)($_POST['case_id'] ?? 0), (string)($_POST['decision'] ?? ''), '', 'Reviewed via Admin Console', (string)$ctx['ip']);
                if (!empty($res['ok'])) { $okMsg = 'Verification case updated.'; } else { $err = (string)($res['error'] ?? 'Failed.'); }
            }
        }
    }
    $metrics = $adminService->getMetrics();
    $uRes = $adminService->searchUsers($adminCtx, (string)($_GET['q'] ?? ''));
    $cRes = $adminService->listVerificationCases($adminCtx);
    $iRes = $adminService->listSecurityIncidents($adminCtx);
    $aRes = $adminService->listAuditLogs($adminCtx);
    Layout::render('Admin Console', AdminViews::dashboard($adminCtx, $metrics, $uRes['users'] ?? [], $cRes['cases'] ?? [], $iRes['incidents'] ?? [], $aRes['logs'] ?? [], $err, $okMsg), $currentUser);
    exit;
}

if ($uri === '/settings/data-privacy/download') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $file = $dataRights->resolveExportDownload((int)$currentUser['user_id'], (string)($_GET['token'] ?? ''));
    if (!$file) {
        // --- Phase 03 Web Routes ---
// --- Step 04 Web Routes: Communities & Discussions ---
if ($uri === '/communities') {
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    $flash = null;
    if ($method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $created = $communityService->createCommunity((int)$currentUser['user_id'], $_POST);
                header('Location: /c/' . rawurlencode((string)$created['slug']));
                exit;
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
    }
    $q = trim((string)($_GET['q'] ?? ''));
    Layout::render('Communities', CommunityViews::renderDirectory($communityService->listCommunities($vid, $q), $q, $currentUser, $flash), $currentUser);
    exit;
}

if (preg_match('#^/c/([a-z0-9-]+)(?:/(join|leave|moderation|settings))?$#', $uri, $mComm)) {
    $slug = $mComm[1];
    $sub = $mComm[2] ?? '';
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    try {
        $comm = $communityService->getCommunityBySlug($slug, $vid);
    } catch (\Throwable $e) {
        http_response_code(404);
        Layout::render('Community Not Found', '<div class="container" style="padding:40px;"><div class="card"><h1>Community Not Found</h1></div></div>', $currentUser);
        exit;
    }
    $cid = (int)$comm['id'];
    if ($sub === 'join' && $method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try { $communityService->joinCommunity((int)$currentUser['user_id'], $cid); } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug));
        exit;
    }
    if ($sub === 'leave' && $method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try { $communityService->leaveCommunity((int)$currentUser['user_id'], $cid); } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug));
        exit;
    }
    if ($sub === 'settings') {
        if (!$currentUser) { header('Location: /login'); exit; }
        $uid = (int)$currentUser['user_id'];
        try {
            $communityService->requireOwner($cid, $uid);
        } catch (\Throwable $e) {
            http_response_code(403);
            Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser);
            exit;
        }
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $act = (string)($_POST['action'] ?? 'update');
            try {
                if ($act === 'delete') {
                    $communityService->deleteCommunity($uid, $cid);
                    header('Location: /communities');
                    exit;
                }
                $communityService->editCommunity($uid, $cid, $_POST);
                header('Location: /c/' . rawurlencode($slug));
                exit;
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
        Layout::render('Community Settings', CommunityViews::renderSettings($comm, $flash ?? null), $currentUser);
        exit;
    }
    if ($sub === 'moderation') {
        if (!$currentUser) { header('Location: /login'); exit; }
        $uid = (int)$currentUser['user_id'];
        try {
            $communityService->requireModerator($cid, $uid);
        } catch (\Throwable $e) {
            http_response_code(403);
            Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser);
            exit;
        }
        $flash = null;
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $act = (string)($_POST['action'] ?? '');
            try {
                if (in_array($act, ['approve', 'reject', 'ban', 'unban'], true)) {
                    $communityService->moderateMember($uid, $cid, $act, (int)($_POST['target_user_id'] ?? 0));
                    $flash = 'Member action applied.';
                } elseif ($act === 'resolve_report') {
                    $discussionService->resolveReport($uid, $cid, (int)($_POST['report_id'] ?? 0), 'resolved');
                    $flash = 'Report resolved.';
                }
            } catch (\Throwable $e) { $flash = $e->getMessage(); }
        }
        Layout::render('Moderation', CommunityViews::renderModeration($comm, $communityService->listMembers($cid, $uid, 'pending'), $communityService->listMembers($cid, $uid, 'active'), $discussionService->listReports($uid, $cid), $flash), $currentUser);
        exit;
    }
    $flash = null;
    if ($method === 'POST' && $sub === '') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $createdD = $discussionService->createDiscussion((int)$currentUser['user_id'], $cid, $_POST);
                header('Location: /c/' . rawurlencode($slug) . '/d/' . (int)$createdD['id']);
                exit;
            } catch (\Throwable $e) { $flash = $e->getMessage(); }
        }
    }
    $discussions = null; $accessErr = null;
    try { $discussions = $discussionService->listDiscussions($comm, $vid); } catch (\Throwable $e) { $accessErr = $e->getMessage(); }
    Layout::render($comm['name'], CommunityViews::renderCommunity($comm, $discussions, $accessErr, $currentUser, $flash), $currentUser);
    exit;
}

if (preg_match('#^/c/([a-z0-9-]+)/d/(\d+)(?:/(comment|vote|unvote|moderate|react|unreact|edit|report))?$#', $uri, $mDisc)) {
    $slug = $mDisc[1]; $did = (int)$mDisc[2]; $act = $mDisc[3] ?? '';
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    if ($method === 'POST' && $act !== '') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $uid = (int)$currentUser['user_id'];
                if ($act === 'comment') { $discussionService->addComment($uid, $did, (string)($_POST['body'] ?? '')); }
                elseif ($act === 'vote') { $discussionService->votePoll($uid, (int)($_POST['poll_id'] ?? 0), (array)($_POST['option_ids'] ?? [])); }
                elseif ($act === 'unvote') { $discussionService->removeVote($uid, (int)($_POST['poll_id'] ?? 0)); }
                elseif ($act === 'moderate') { $discussionService->moderateDiscussion($uid, $did, (string)($_POST['action'] ?? '')); }
                elseif ($act === 'react') { $discussionService->reactToDiscussion($uid, $did, (string)($_POST['reaction_type'] ?? 'upvote')); }
                elseif ($act === 'unreact') { $discussionService->removeReaction($uid, $did); }
                elseif ($act === 'edit') { $discussionService->editDiscussion($uid, $did, $_POST); }
                elseif ($act === 'report') {
                    $dRow = $discussionService->getDiscussionDetail($did, $uid);
                    $discussionService->reportTarget($uid, (int)$dRow['community_id'], 'discussion', $did, (string)($_POST['reason'] ?? ''));
                }
            } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug) . '/d/' . $did);
        exit;
    }
    try {
        $disc = $discussionService->getDiscussionDetail($did, $vid);
        $vm = $vid ? $communityService->getMembership((int)$disc['community_id'], $vid) : null;
        Layout::render($disc['title'], CommunityViews::renderDiscussion($disc, $vm, $currentUser), $currentUser);
    } catch (\Throwable $e) {
        http_response_code($e->getCode() === 403 ? 403 : 404);
        Layout::render('Unavailable', '<div class="container" style="padding:40px;"><div class="card"><h1>' . Security::e($e->getMessage()) . '</h1></div></div>', $currentUser);
    }
    exit;
}

if ($uri === '/communities/redirect-check') { exit; }

if ($uri === '/messages' || $uri === '/messages/requests' || preg_match('#^/messages/(\d+)$#', $uri, $mMsgId)) {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $filter = $uri === '/messages/requests' ? 'requests' : (string)($_GET['filter'] ?? 'inbox');
    if (!in_array($filter, ['inbox', 'archived', 'requests'], true)) { $filter = 'inbox'; }
    $conversations = $messagingService->listConversations($uid, $filter);
    $activeDetail = null;
    $targetCid = isset($mMsgId[1]) ? (int)$mMsgId[1] : ($conversations ? (int)$conversations[0]['id'] : 0);
    if ($targetCid > 0) {
        try {
            $activeDetail = $messagingService->getConversationDetail($uid, $targetCid);
        } catch (\Throwable $e) {
            $activeDetail = null;
        }
    }
    $iceJson = json_encode($callService->getIceServersConfig()['iceServers'], JSON_UNESCAPED_UNICODE);
    Layout::render('Messages', MessagingViews::renderInbox($conversations, $activeDetail, $filter, $currentUser, $messagingService->getPrivacySettings($uid), $iceJson ?: '[]'), $currentUser);
    exit;
}

if ($uri === '/messages/search') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $q = trim((string)($_GET['q'] ?? ''));
    $results = $q !== '' ? $messagingService->searchMessages((int)$currentUser['user_id'], $q) : [];
    Layout::render('Search Messages', MessagingViews::renderSearch($q, $results), $currentUser);
    exit;
}

if ($uri === '/messages/settings') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
        $messagingService->updatePrivacySettings($uid, $_POST);
        $callService->updateCallPrivacy($uid, (string)($_POST['who_can_call'] ?? 'followers'));
        header('Location: /messages/settings?saved=1');
        exit;
    }
    Layout::render('Messaging Settings', MessagingViews::renderSettings($messagingService->getPrivacySettings($uid), $callService->getCallPrivacy($uid)), $currentUser);
    exit;
}

if (preg_match('#^/media/object/(\d+)$#', $uri, $mObj) && $method === 'GET') {
    $oid = (int)$mObj[1];
    $stmt = $pdo->prepare('SELECT * FROM media_objects WHERE id = ?');
    $stmt->execute([$oid]);
    $obj = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$obj) { http_response_code(404); echo 'Media not found.'; exit; }

    $authorized = ($obj['visibility'] === 'public');
    if (!$authorized && $currentUser) {
        $uid = (int)$currentUser['user_id'];
        if ((int)$obj['owner_user_id'] === $uid) {
            $authorized = true;
        } else {
            $cStmt = $pdo->prepare(
                "SELECT 1 FROM message_attachments ma
                 JOIN messages m ON m.id = ma.message_id
                 JOIN conversation_participants cp ON cp.conversation_id = m.conversation_id
                 WHERE ma.media_object_id = ? AND cp.user_id = ? AND cp.status IN ('active','request_pending')
                 LIMIT 1"
            );
            $cStmt->execute([$oid, $uid]);
            $authorized = (bool)$cStmt->fetchColumn();
        }
    }
    if (!$authorized) { http_response_code(403); echo 'Forbidden.'; exit; }
    $bytes = $storageAdapter->getObjectBytes((string)$obj['storage_provider'], (string)$obj['object_key']);
    if ($bytes === null) { http_response_code(404); echo 'File missing.'; exit; }
    header('Content-Type: ' . $obj['mime_type']);
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    echo $bytes;
    exit;
}

if (in_array($uri, ['/admin/settings/storage', '/admin/media', '/admin/copyright'], true)) {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $adminCtx = $adminService->getAdminContext($uid);
    if (!$adminCtx) {
        http_response_code(403);
        Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1><p>Admin privileges required.</p></div></div>', $currentUser);
        exit;
    }
    $flash = null;
    if ($uri === '/admin/settings/storage') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            $act = (string)($_POST['action'] ?? '');
            try {
                if ($act === 'save_s3') {
                    $storageAdapter->saveS3Config($uid, $_POST);
                    $flash = 'S3 configuration saved securely.';
                } elseif ($act === 'test_s3') {
                    $res = $storageAdapter->testS3Connection($uid);
                    $flash = 'S3 Test: ' . $res['message'];
                } elseif ($act === 'set_default') {
                    $storageAdapter->setDefaultProvider($uid, (string)($_POST['provider_key'] ?? 'local'));
                    $flash = 'Default storage provider updated.';
                }
            } catch (\Throwable $e) {
                $flash = 'Error: ' . $e->getMessage();
            }
        }
        $jobs = $pdo->query('SELECT * FROM storage_migration_jobs ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        $audits = $pdo->query('SELECT * FROM storage_audit_events ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        Layout::render('Storage Settings', AdminPhase03Views::renderStorageSettings($storageAdapter->getProviders(), $storageAdapter->getHealthStats(), $jobs, $audits, $flash), $currentUser);
        exit;
    }
    if ($uri === '/admin/media') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            if (($_POST['action'] ?? '') === 'retry_job') {
                $jid = (int)($_POST['job_id'] ?? 0);
                $pdo->prepare("UPDATE media_processing_jobs SET status = 'queued', attempts = 0, next_retry_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$jid]);
                $flash = 'Job #' . $jid . ' re-queued.';
            }
        }
        $objects = $pdo->query('SELECT * FROM media_objects ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        $jobs = $pdo->query('SELECT * FROM media_processing_jobs ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        Layout::render('Media Manager', AdminPhase03Views::renderMediaManager($objects, $jobs, $flash), $currentUser);
        exit;
    }
    if ($uri === '/admin/copyright') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            $rid = (int)($_POST['report_id'] ?? 0);
            $dec = (string)($_POST['decision'] ?? '');
            if ($rid > 0 && in_array($dec, ['approved', 'rejected'], true)) {
                $copyrightService->reviewReport($rid, $uid, $dec, 'Reviewed via Admin Copyright Center');
                $flash = 'Report #' . $rid . ' marked ' . $dec . '.';
            }
        }
        $q = trim((string)($_GET['q'] ?? ''));
        Layout::render('Copyright Center', AdminPhase03Views::renderCopyrightCenter($copyrightService->listReports($q), $q, $flash), $currentUser);
        exit;
    }
}

http_response_code(404);
        Layout::render('Download Unavailable', '<div class="container" style="padding:48px 20px;max-width:640px;"><div class="card"><h1 class="h1">Export Unavailable</h1><p class="text-secondary">This export link is invalid or has expired.</p></div></div>', $currentUser);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="personal-data-export.json"');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

if ($uri === '/settings/data-privacy') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $err = null;
    $okMsg = null;
    $dlUrl = null;
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $err = 'Invalid security token.';
        } else {
            $act = (string)($_POST['action'] ?? '');
            if ($act === 'export') {
                $res = $dataRights->requestDataExport($uid);
                if (!empty($res['ok'])) { $okMsg = 'Data export ready.'; $dlUrl = (string)$res['download_url']; }
                else { $err = (string)($res['error'] ?? 'Export failed.'); }
            } elseif ($act === 'deactivate') {
                $res = $dataRights->deactivateAccount($uid, (string)($_POST['current_password'] ?? ''), $ctx);
                if (!empty($res['ok'])) { $sessions->clearCookie(); header('Location: /login'); exit; }
                $err = (string)($res['error'] ?? 'Deactivation failed.');
            } elseif ($act === 'delete') {
                $res = $dataRights->requestDeletion($uid, (string)($_POST['current_password'] ?? ''), !empty($_POST['confirm_delete']), '', 14, $ctx);
                if (!empty($res['ok'])) { $sessions->clearCookie(); header('Location: /login'); exit; }
                $err = (string)($res['error'] ?? 'Deletion request failed.');
            }
        }
    }
    Layout::render('Data & Privacy Rights', AccountViews::dataPrivacy($dataRights->getOverview($uid), $dlUrl, $err, $okMsg), $currentUser);
    exit;
}

if ($uri === '/settings/notifications') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $okMsg = null;
    if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $notifService->updatePreferences($uid, $_POST);
        $okMsg = 'Notification preferences saved.';
    }
    Layout::render('Notification Preferences', AccountViews::notifications($notifService->getDashboard($uid), $okMsg), $currentUser);
    exit;
}

if ($uri === '/settings/sessions') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $curSid = (int)$currentUser['session_id'];
    $err = null;
    $okMsg = null;
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $err = 'Invalid security token.';
        } else {
            $act = (string)($_POST['action'] ?? '');
            if ($act === 'revoke_one') {
                $res = $sessRec->revokeSessionById($uid, (int)($_POST['session_id'] ?? 0));
                if (!empty($res['ok'])) { $okMsg = 'Session logged out.'; } else { $err = (string)($res['error'] ?? 'Failed.'); }
            } elseif ($act === 'revoke_others') {
                $sessRec->revokeOtherSessions($uid, $curSid);
                $okMsg = 'All other devices logged out.';
            } elseif ($act === 'report_suspicious') {
                $res = $sessRec->reportSuspiciousSession($uid, (int)($_POST['session_id'] ?? 0), $ctx);
                if (!empty($res['ok'])) { $okMsg = (string)$res['message']; } else { $err = (string)($res['error'] ?? 'Failed.'); }
            }
        }
    }
    Layout::render('Active Sessions', SessionRecoveryViews::sessionsPage($sessRec->listActiveSessions($uid, $curSid), $err, $okMsg), $currentUser);
    exit;
}

if ($uri === '/account/recovery') {
    $err = null;
    $okMsg = null;
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $err = 'Invalid security token.';
        } else {
            $res = $sessRec->recoverWithRecoveryCode(
                (string)($_POST['identifier'] ?? ''),
                (string)($_POST['recovery_code'] ?? ''),
                (string)($_POST['new_password'] ?? ''),
                (string)($_POST['confirm_password'] ?? ''),
                $ctx
            );
            if (!empty($res['ok'])) { $okMsg = (string)$res['message']; } else { $err = (string)($res['error'] ?? 'Recovery failed.'); }
        }
    }
    Layout::render('Account Recovery', SessionRecoveryViews::accountRecovery($err, $okMsg), $currentUser);
    exit;
}

if ($uri === '/settings/security') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $err = null;
    $okMsg = null;
    $totpSetup = null;
    $recoveryCodes = null;
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $err = 'Invalid security token.';
        } else {
            $act = (string)($_POST['action'] ?? '');
            if ($act === 'start_2fa') {
                $totpSetup = $secCenter->startTotpSetup($uid, (string)($currentUser['username'] ?? $currentUser['public_id']));
            } elseif ($act === 'enable_2fa') {
                $res = $secCenter->enableTotp($uid, (string)($_POST['code'] ?? ''), $ctx);
                if (!empty($res['ok'])) { $okMsg = '2FA enabled successfully.'; $recoveryCodes = $res['recovery_codes'] ?? null; }
                else { $err = (string)($res['error'] ?? 'Failed to enable 2FA.'); }
            } elseif ($act === 'disable_2fa') {
                $res = $secCenter->disableTotp($uid, (string)($_POST['current_password'] ?? ''), $ctx);
                if (!empty($res['ok'])) { $okMsg = '2FA disabled.'; } else { $err = (string)($res['error'] ?? 'Failed to disable 2FA.'); }
            } elseif ($act === 'remove_passkey') {
                $res = $secCenter->removePasskey($uid, (int)($_POST['passkey_id'] ?? 0), (string)($_POST['current_password'] ?? ''), $ctx);
                if (!empty($res['ok'])) { $okMsg = 'Passkey removed.'; } else { $err = (string)($res['error'] ?? 'Failed to remove passkey.'); }
            } elseif ($act === 'change_password') {
                $res = $secCenter->changePassword($uid, (string)($_POST['current_password'] ?? ''), (string)($_POST['new_password'] ?? ''), (string)($_POST['confirm_password'] ?? ''), (int)$currentUser['session_id'], $ctx);
                if (!empty($res['ok'])) { $okMsg = 'Password updated and other sessions logged out.'; } else { $err = (string)($res['error'] ?? 'Failed to change password.'); }
            }
        }
    }
    Layout::render('Security Center', SecurityViews::render($secCenter->getDashboard($uid), $totpSetup, $recoveryCodes, $err, $okMsg), $currentUser);
    exit;
}

if ($uri === '/verification') {
    if (!$currentUser) { header('Location: /login'); exit; }
    Layout::render('Verification Center', VerificationViews::overview($verif->getStatusSummary((int)$currentUser['user_id'])), $currentUser);
    exit;
}

if ($uri === '/verification/personal') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $err = null;
    $okMsg = null;
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $err = 'Invalid security token.';
        } else {
            $res = $verif->submitApplication((int)$currentUser['user_id'], $_POST, $_FILES);
            if (!empty($res['ok'])) {
                header('Location: /verification/status');
                exit;
            }
            $err = (string)($res['error'] ?? 'Submission failed.');
        }
    }
    Layout::render('Personal Identity Verification', VerificationViews::personalForm($err, $okMsg), $currentUser);
    exit;
}

if ($uri === '/verification/status') {
    if (!$currentUser) { header('Location: /login'); exit; }
    Layout::render('Verification Status', VerificationViews::statusPage($verif->getStatusSummary((int)$currentUser['user_id'])), $currentUser);
    exit;
}

if ($uri === '/settings/privacy') {
    if (!$currentUser) {
        header('Location: /login');
        exit;
    }
    $err = null;
    $okMsg = null;
    $uid = (int)$currentUser['user_id'];
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $err = 'Invalid security token.';
        } else {
            $act = (string)($_POST['action'] ?? 'save_privacy');
            if ($act === 'save_privacy') {
                $res = $privacy->updatePrivacySettings($uid, $_POST);
                if (!empty($res['ok'])) { $okMsg = 'Privacy settings updated.'; } else { $err = (string)($res['error'] ?? 'Update failed.'); }
            } elseif ($act === 'follow_decision') {
                $res = $privacy->handleFollowRequest($uid, (int)($_POST['follower_user_id'] ?? 0), (string)($_POST['decision'] ?? ''));
                if (!empty($res['ok'])) { $okMsg = 'Follow request updated.'; } else { $err = (string)($res['error'] ?? 'Failed.'); }
            } elseif ($act === 'block_user') {
                $res = $privacy->blockOrRestrictUser($uid, (string)($_POST['target_username'] ?? ''), (string)($_POST['relation_type'] ?? 'block'));
                if (!empty($res['ok'])) { $okMsg = 'User restriction updated.'; } else { $err = (string)($res['error'] ?? 'Failed.'); }
            } elseif ($act === 'unblock') {
                $privacy->unblockUser($uid, (int)($_POST['target_user_id'] ?? 0));
                $okMsg = 'User unblocked.';
            }
        }
    }
    $dash = $privacy->getPrivacyDashboard($uid);
    Layout::render('Privacy Settings', ProfileViews::privacySettings($dash, $err, $okMsg), $currentUser);
    exit;
}

if ($uri === '/settings/account') {
    if (!$currentUser) {
        header('Location: /login');
        exit;
    }
    $err = null;
    $okMsg = null;
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $err = 'Invalid security token.';
        } else {
            $res = $profiles->updateMyProfile((int)$currentUser['user_id'], ['username' => $_POST['username'] ?? '']);
            if (!empty($res['ok'])) { $okMsg = 'Username updated successfully.'; } else { $err = (string)($res['error'] ?? 'Update failed.'); }
        }
    }
    $myProf = $profiles->getMyProfile((int)$currentUser['user_id']) ?? [];
    Layout::render('Account & Username', ProfileViews::accountSettings($myProf, $err, $okMsg), $currentUser);
    exit;
}

if (preg_match('#^/profile/([a-z0-9_.]{3,30})/follow$#i', $uri, $mFol) && $method === 'POST') {
    if (!$currentUser) {
        header('Location: /login');
        exit;
    }
    if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $profiles->toggleFollow((int)$currentUser['user_id'], $mFol[1]);
    }
    header('Location: /profile/' . rawurlencode(strtolower($mFol[1])));
    exit;
}

if (preg_match('#^/media/social/(\d+)$#', $uri, $mMedia) && $method === 'GET') {
    $media = $socialAuthz->canViewMedia((int)$mMedia[1], $currentUser ? (int)$currentUser['user_id'] : null);
    if (!$media) {
        http_response_code(403);
        exit('Forbidden');
    }
    $abs = dirname(__DIR__) . '/storage/' . $media['storage_key'];
    if (!file_exists($abs)) {
        // --- Phase 03 Web Routes ---
// --- Step 04 Web Routes: Communities & Discussions ---
if ($uri === '/communities') {
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    $flash = null;
    if ($method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $created = $communityService->createCommunity((int)$currentUser['user_id'], $_POST);
                header('Location: /c/' . rawurlencode((string)$created['slug']));
                exit;
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
    }
    $q = trim((string)($_GET['q'] ?? ''));
    Layout::render('Communities', CommunityViews::renderDirectory($communityService->listCommunities($vid, $q), $q, $currentUser, $flash), $currentUser);
    exit;
}

if (preg_match('#^/c/([a-z0-9-]+)(?:/(join|leave|moderation|settings))?$#', $uri, $mComm)) {
    $slug = $mComm[1];
    $sub = $mComm[2] ?? '';
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    try {
        $comm = $communityService->getCommunityBySlug($slug, $vid);
    } catch (\Throwable $e) {
        http_response_code(404);
        Layout::render('Community Not Found', '<div class="container" style="padding:40px;"><div class="card"><h1>Community Not Found</h1></div></div>', $currentUser);
        exit;
    }
    $cid = (int)$comm['id'];
    if ($sub === 'join' && $method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try { $communityService->joinCommunity((int)$currentUser['user_id'], $cid); } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug));
        exit;
    }
    if ($sub === 'leave' && $method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try { $communityService->leaveCommunity((int)$currentUser['user_id'], $cid); } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug));
        exit;
    }
    if ($sub === 'settings') {
        if (!$currentUser) { header('Location: /login'); exit; }
        $uid = (int)$currentUser['user_id'];
        try {
            $communityService->requireOwner($cid, $uid);
        } catch (\Throwable $e) {
            http_response_code(403);
            Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser);
            exit;
        }
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $act = (string)($_POST['action'] ?? 'update');
            try {
                if ($act === 'delete') {
                    $communityService->deleteCommunity($uid, $cid);
                    header('Location: /communities');
                    exit;
                }
                $communityService->editCommunity($uid, $cid, $_POST);
                header('Location: /c/' . rawurlencode($slug));
                exit;
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
        Layout::render('Community Settings', CommunityViews::renderSettings($comm, $flash ?? null), $currentUser);
        exit;
    }
    if ($sub === 'moderation') {
        if (!$currentUser) { header('Location: /login'); exit; }
        $uid = (int)$currentUser['user_id'];
        try {
            $communityService->requireModerator($cid, $uid);
        } catch (\Throwable $e) {
            http_response_code(403);
            Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser);
            exit;
        }
        $flash = null;
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $act = (string)($_POST['action'] ?? '');
            try {
                if (in_array($act, ['approve', 'reject', 'ban', 'unban'], true)) {
                    $communityService->moderateMember($uid, $cid, $act, (int)($_POST['target_user_id'] ?? 0));
                    $flash = 'Member action applied.';
                } elseif ($act === 'resolve_report') {
                    $discussionService->resolveReport($uid, $cid, (int)($_POST['report_id'] ?? 0), 'resolved');
                    $flash = 'Report resolved.';
                }
            } catch (\Throwable $e) { $flash = $e->getMessage(); }
        }
        Layout::render('Moderation', CommunityViews::renderModeration($comm, $communityService->listMembers($cid, $uid, 'pending'), $communityService->listMembers($cid, $uid, 'active'), $discussionService->listReports($uid, $cid), $flash), $currentUser);
        exit;
    }
    $flash = null;
    if ($method === 'POST' && $sub === '') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $createdD = $discussionService->createDiscussion((int)$currentUser['user_id'], $cid, $_POST);
                header('Location: /c/' . rawurlencode($slug) . '/d/' . (int)$createdD['id']);
                exit;
            } catch (\Throwable $e) { $flash = $e->getMessage(); }
        }
    }
    $discussions = null; $accessErr = null;
    try { $discussions = $discussionService->listDiscussions($comm, $vid); } catch (\Throwable $e) { $accessErr = $e->getMessage(); }
    Layout::render($comm['name'], CommunityViews::renderCommunity($comm, $discussions, $accessErr, $currentUser, $flash), $currentUser);
    exit;
}

if (preg_match('#^/c/([a-z0-9-]+)/d/(\d+)(?:/(comment|vote|unvote|moderate|react|unreact|edit|report))?$#', $uri, $mDisc)) {
    $slug = $mDisc[1]; $did = (int)$mDisc[2]; $act = $mDisc[3] ?? '';
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    if ($method === 'POST' && $act !== '') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $uid = (int)$currentUser['user_id'];
                if ($act === 'comment') { $discussionService->addComment($uid, $did, (string)($_POST['body'] ?? '')); }
                elseif ($act === 'vote') { $discussionService->votePoll($uid, (int)($_POST['poll_id'] ?? 0), (array)($_POST['option_ids'] ?? [])); }
                elseif ($act === 'unvote') { $discussionService->removeVote($uid, (int)($_POST['poll_id'] ?? 0)); }
                elseif ($act === 'moderate') { $discussionService->moderateDiscussion($uid, $did, (string)($_POST['action'] ?? '')); }
                elseif ($act === 'react') { $discussionService->reactToDiscussion($uid, $did, (string)($_POST['reaction_type'] ?? 'upvote')); }
                elseif ($act === 'unreact') { $discussionService->removeReaction($uid, $did); }
                elseif ($act === 'edit') { $discussionService->editDiscussion($uid, $did, $_POST); }
                elseif ($act === 'report') {
                    $dRow = $discussionService->getDiscussionDetail($did, $uid);
                    $discussionService->reportTarget($uid, (int)$dRow['community_id'], 'discussion', $did, (string)($_POST['reason'] ?? ''));
                }
            } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug) . '/d/' . $did);
        exit;
    }
    try {
        $disc = $discussionService->getDiscussionDetail($did, $vid);
        $vm = $vid ? $communityService->getMembership((int)$disc['community_id'], $vid) : null;
        Layout::render($disc['title'], CommunityViews::renderDiscussion($disc, $vm, $currentUser), $currentUser);
    } catch (\Throwable $e) {
        http_response_code($e->getCode() === 403 ? 403 : 404);
        Layout::render('Unavailable', '<div class="container" style="padding:40px;"><div class="card"><h1>' . Security::e($e->getMessage()) . '</h1></div></div>', $currentUser);
    }
    exit;
}

if ($uri === '/communities/redirect-check') { exit; }

if ($uri === '/messages' || $uri === '/messages/requests' || preg_match('#^/messages/(\d+)$#', $uri, $mMsgId)) {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $filter = $uri === '/messages/requests' ? 'requests' : (string)($_GET['filter'] ?? 'inbox');
    if (!in_array($filter, ['inbox', 'archived', 'requests'], true)) { $filter = 'inbox'; }
    $conversations = $messagingService->listConversations($uid, $filter);
    $activeDetail = null;
    $targetCid = isset($mMsgId[1]) ? (int)$mMsgId[1] : ($conversations ? (int)$conversations[0]['id'] : 0);
    if ($targetCid > 0) {
        try {
            $activeDetail = $messagingService->getConversationDetail($uid, $targetCid);
        } catch (\Throwable $e) {
            $activeDetail = null;
        }
    }
    $iceJson = json_encode($callService->getIceServersConfig()['iceServers'], JSON_UNESCAPED_UNICODE);
    Layout::render('Messages', MessagingViews::renderInbox($conversations, $activeDetail, $filter, $currentUser, $messagingService->getPrivacySettings($uid), $iceJson ?: '[]'), $currentUser);
    exit;
}

if ($uri === '/messages/search') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $q = trim((string)($_GET['q'] ?? ''));
    $results = $q !== '' ? $messagingService->searchMessages((int)$currentUser['user_id'], $q) : [];
    Layout::render('Search Messages', MessagingViews::renderSearch($q, $results), $currentUser);
    exit;
}

if ($uri === '/messages/settings') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
        $messagingService->updatePrivacySettings($uid, $_POST);
        $callService->updateCallPrivacy($uid, (string)($_POST['who_can_call'] ?? 'followers'));
        header('Location: /messages/settings?saved=1');
        exit;
    }
    Layout::render('Messaging Settings', MessagingViews::renderSettings($messagingService->getPrivacySettings($uid), $callService->getCallPrivacy($uid)), $currentUser);
    exit;
}

if (preg_match('#^/media/object/(\d+)$#', $uri, $mObj) && $method === 'GET') {
    $oid = (int)$mObj[1];
    $stmt = $pdo->prepare('SELECT * FROM media_objects WHERE id = ?');
    $stmt->execute([$oid]);
    $obj = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$obj) { http_response_code(404); echo 'Media not found.'; exit; }

    $authorized = ($obj['visibility'] === 'public');
    if (!$authorized && $currentUser) {
        $uid = (int)$currentUser['user_id'];
        if ((int)$obj['owner_user_id'] === $uid) {
            $authorized = true;
        } else {
            $cStmt = $pdo->prepare(
                "SELECT 1 FROM message_attachments ma
                 JOIN messages m ON m.id = ma.message_id
                 JOIN conversation_participants cp ON cp.conversation_id = m.conversation_id
                 WHERE ma.media_object_id = ? AND cp.user_id = ? AND cp.status IN ('active','request_pending')
                 LIMIT 1"
            );
            $cStmt->execute([$oid, $uid]);
            $authorized = (bool)$cStmt->fetchColumn();
        }
    }
    if (!$authorized) { http_response_code(403); echo 'Forbidden.'; exit; }
    $bytes = $storageAdapter->getObjectBytes((string)$obj['storage_provider'], (string)$obj['object_key']);
    if ($bytes === null) { http_response_code(404); echo 'File missing.'; exit; }
    header('Content-Type: ' . $obj['mime_type']);
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    echo $bytes;
    exit;
}

if (in_array($uri, ['/admin/settings/storage', '/admin/media', '/admin/copyright'], true)) {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $adminCtx = $adminService->getAdminContext($uid);
    if (!$adminCtx) {
        http_response_code(403);
        Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1><p>Admin privileges required.</p></div></div>', $currentUser);
        exit;
    }
    $flash = null;
    if ($uri === '/admin/settings/storage') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            $act = (string)($_POST['action'] ?? '');
            try {
                if ($act === 'save_s3') {
                    $storageAdapter->saveS3Config($uid, $_POST);
                    $flash = 'S3 configuration saved securely.';
                } elseif ($act === 'test_s3') {
                    $res = $storageAdapter->testS3Connection($uid);
                    $flash = 'S3 Test: ' . $res['message'];
                } elseif ($act === 'set_default') {
                    $storageAdapter->setDefaultProvider($uid, (string)($_POST['provider_key'] ?? 'local'));
                    $flash = 'Default storage provider updated.';
                }
            } catch (\Throwable $e) {
                $flash = 'Error: ' . $e->getMessage();
            }
        }
        $jobs = $pdo->query('SELECT * FROM storage_migration_jobs ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        $audits = $pdo->query('SELECT * FROM storage_audit_events ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        Layout::render('Storage Settings', AdminPhase03Views::renderStorageSettings($storageAdapter->getProviders(), $storageAdapter->getHealthStats(), $jobs, $audits, $flash), $currentUser);
        exit;
    }
    if ($uri === '/admin/media') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            if (($_POST['action'] ?? '') === 'retry_job') {
                $jid = (int)($_POST['job_id'] ?? 0);
                $pdo->prepare("UPDATE media_processing_jobs SET status = 'queued', attempts = 0, next_retry_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$jid]);
                $flash = 'Job #' . $jid . ' re-queued.';
            }
        }
        $objects = $pdo->query('SELECT * FROM media_objects ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        $jobs = $pdo->query('SELECT * FROM media_processing_jobs ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        Layout::render('Media Manager', AdminPhase03Views::renderMediaManager($objects, $jobs, $flash), $currentUser);
        exit;
    }
    if ($uri === '/admin/copyright') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            $rid = (int)($_POST['report_id'] ?? 0);
            $dec = (string)($_POST['decision'] ?? '');
            if ($rid > 0 && in_array($dec, ['approved', 'rejected'], true)) {
                $copyrightService->reviewReport($rid, $uid, $dec, 'Reviewed via Admin Copyright Center');
                $flash = 'Report #' . $rid . ' marked ' . $dec . '.';
            }
        }
        $q = trim((string)($_GET['q'] ?? ''));
        Layout::render('Copyright Center', AdminPhase03Views::renderCopyrightCenter($copyrightService->listReports($q), $q, $flash), $currentUser);
        exit;
    }
}

http_response_code(404);
        exit('Not found');
    }
    header('Content-Type: ' . $media['mime_type']);
    header('Content-Length: ' . filesize($abs));
    header('X-Content-Type-Options: nosniff');
    readfile($abs);
    exit;
}

if ($uri === '/pages') {
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    $flash = null;
    if ($method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $created = $businessService->createPage((int)$currentUser['user_id'], $_POST);
                header('Location: /b/' . rawurlencode((string)$created['slug']));
                exit;
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
    }
    $q = trim((string)($_GET['q'] ?? ''));
    Layout::render('Business Pages', BusinessViews::renderDirectory($businessService->listPages($vid, $q), $q, $currentUser, $flash), $currentUser);
    exit;
}

if (preg_match('#^/b/([a-z0-9-]+)(?:/(follow|unfollow|posts|team|settings|dashboard))?$#', $uri, $mBp)) {
    $slug = $mBp[1];
    $sub = $mBp[2] ?? '';
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    try {
        $page = $businessService->getPageBySlug($slug, $vid);
    } catch (\Throwable $e) {
        http_response_code(404);
        Layout::render('Page Not Found', '<div class="container" style="padding:40px;"><div class="card"><h1>Business Page Not Found</h1></div></div>', $currentUser);
        exit;
    }
    $pid = (int)$page['id'];
    if (($sub === 'follow' || $sub === 'unfollow') && $method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                if ($sub === 'follow') { $businessService->followPage((int)$currentUser['user_id'], $pid); }
                else { $businessService->unfollowPage((int)$currentUser['user_id'], $pid); }
            } catch (\Throwable) {}
        }
        header('Location: /b/' . rawurlencode($slug));
        exit;
    }
    if ($sub === 'posts' && $method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try { $businessService->createPost((int)$currentUser['user_id'], $pid, $_POST, $_FILES['image'] ?? null); } catch (\Throwable $e) {}
        }
        header('Location: /b/' . rawurlencode($slug));
        exit;
    }
    if ($sub === 'dashboard') {
        if (!$currentUser) { header('Location: /login'); exit; }
        try {
            $dash = $businessService->getDashboard((int)$currentUser['user_id'], $pid);
            Layout::render('Business Dashboard', BusinessViews::renderDashboard($dash), $currentUser);
        } catch (\Throwable $e) {
            http_response_code(403);
            Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser);
        }
        exit;
    }
    if ($sub === 'team') {
        if (!$currentUser) { header('Location: /login'); exit; }
        $uid = (int)$currentUser['user_id'];
        try {
            $businessService->requireRole($pid, $uid, ['owner', 'admin']);
        } catch (\Throwable) {
            http_response_code(403);
            Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser);
            exit;
        }
        $flash = null;
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $act = (string)($_POST['action'] ?? '');
            try {
                if ($act === 'add') {
                    $businessService->addOrUpdateMember($uid, $pid, (int)($_POST['target_user_id'] ?? 0), (string)($_POST['role'] ?? 'editor'));
                    $flash = 'Team member updated.';
                } elseif ($act === 'remove') {
                    $businessService->removeMember($uid, $pid, (int)($_POST['target_user_id'] ?? 0));
                    $flash = 'Team member removed.';
                }
            } catch (\Throwable $e) { $flash = $e->getMessage(); }
        }
        Layout::render('Page Team', BusinessViews::renderTeam($page, $businessService->listMembers($pid, $uid), $flash), $currentUser);
        exit;
    }
    if ($sub === 'settings') {
        if (!$currentUser) { header('Location: /login'); exit; }
        $uid = (int)$currentUser['user_id'];
        try {
            $actorRole = $businessService->requireRole($pid, $uid, ['owner', 'admin']);
        } catch (\Throwable) {
            http_response_code(403);
            Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser);
            exit;
        }
        $flash = null;
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $act = (string)($_POST['action'] ?? 'update');
            try {
                if ($act === 'archive') {
                    $businessService->archivePage($uid, $pid);
                    header('Location: /pages');
                    exit;
                } elseif ($act === 'media') {
                    $businessService->uploadPageMedia($uid, $pid, (string)($_POST['slot'] ?? 'logo'), $_FILES['media_file'] ?? []);
                    $flash = 'Brand media uploaded.';
                } elseif ($act === 'verify') {
                    $businessService->submitVerification($uid, $pid, $_POST, $_FILES['verification_doc'] ?? null);
                    $flash = 'Verification request submitted.';
                } else {
                    $page = $businessService->updatePage($uid, $pid, $_POST);
                    $flash = 'Page settings saved.';
                }
            } catch (\Throwable $e) { $flash = $e->getMessage(); }
        }
        Layout::render('Page Settings', BusinessViews::renderSettings($page, $actorRole['role'] === 'owner', $flash), $currentUser);
        exit;
    }
    Layout::render($page['name'], BusinessViews::renderPage($page, $businessService->listPosts($pid, $vid), $currentUser), $currentUser);
    exit;
}

if (preg_match('#^/b/([a-z0-9-]+)/posts/(\d+)/edit$#', $uri, $mBpEdit) && $method === 'POST') {
    if (!$currentUser) { header('Location: /login'); exit; }
    if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        try { $businessService->editPost((int)$currentUser['user_id'], (int)$mBpEdit[2], $_POST); } catch (\Throwable $e) {}
    }
    header('Location: /b/' . rawurlencode($mBpEdit[1]));
    exit;
}

if (preg_match('#^/admin/business-docs/(\d+)$#', $uri, $mBpDoc) && $method === 'GET') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $adminCtx = $adminService->getAdminContext((int)$currentUser['user_id']);
    if (!$adminCtx || !AdminService::hasPermission($adminCtx, 'verification.docs.read')) {
        http_response_code(403);
        echo '403 Forbidden';
        exit;
    }
    try {
        $doc = $businessService->readVerificationDocument((int)$currentUser['user_id'], (int)$mBpDoc[1]);
        header('Content-Type: ' . $doc['mime_type']);
        header('X-Content-Type-Options: nosniff');
        echo $doc['bytes'];
    } catch (\Throwable $e) {
        http_response_code(404);
        echo 'Document not found';
    }
    exit;
}

if (preg_match('#^/b/([a-z0-9-]+)/posts/(\d+)/moderate$#', $uri, $mBpMod) && $method === 'POST') {
    if (!$currentUser) { header('Location: /login'); exit; }
    if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        try { $businessService->moderatePost((int)$currentUser['user_id'], (int)$mBpMod[2], (string)($_POST['action'] ?? '')); } catch (\Throwable) {}
    }
    header('Location: /b/' . rawurlencode($mBpMod[1]));
    exit;
}

if ($uri === '/feed') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $filter = (string)($_GET['filter'] ?? 'for_you');
    if (!in_array($filter, ['for_you', 'following', 'latest'], true)) { $filter = 'for_you'; }
    $err = null;
    $okMsg = !empty($_GET['posted']) ? 'Post published.' : null;
    if ($method === 'POST') {
        if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $err = 'Invalid security token.';
        } else {
            $res = $postService->createPost($uid, $_POST, $_FILES);
            if (!empty($res['ok'])) {
                header('Location: /feed?filter=' . rawurlencode($filter) . '&posted=1');
                exit;
            }
            $err = (string)($res['error'] ?? 'Could not publish post.');
        }
    }
    $feedData = $feedService->getFeed($uid, $filter, max(1, (int)($_GET['page'] ?? 1)), 15);
    $sidebarData = $discoveryService->getExplore($uid);
    Layout::render('Social Feed', SocialViews::feedPage($feedData, $filter, $currentUser, $err, $okMsg, $sidebarData), $currentUser);
    exit;
}

if ($uri === '/explore') {
    $data = $discoveryService->getExplore($currentUser ? (int)$currentUser['user_id'] : null);
    Layout::render('Explore', SocialViews::explorePage($data, $currentUser), $currentUser);
    exit;
}

if ($uri === '/search') {
    $q = trim((string)($_GET['q'] ?? ''));
    $res = $q !== '' ? $discoveryService->search($q, $currentUser ? (int)$currentUser['user_id'] : null, 'all', 20, (string)$ctx['ip']) : [];
    Layout::render('Search', SocialViews::searchPage($q, $res, $currentUser), $currentUser);
    exit;
}

if ($uri === '/saved') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $data = $feedService->getSavedPosts((int)$currentUser['user_id'], max(1, (int)($_GET['page'] ?? 1)));
    Layout::render('Saved Posts', SocialViews::savedPage($data, $currentUser), $currentUser);
    exit;
}

if ($uri === '/notifications') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $act = (string)($_POST['action'] ?? '');
        if ($act === 'mark_all_read') { $notifService->markAllRead($uid); }
        elseif ($act === 'mark_read') { $notifService->markRead($uid, (int)($_POST['notification_id'] ?? 0)); }
        elseif ($act === 'mark_unread') { $notifService->markUnread($uid, (int)($_POST['notification_id'] ?? 0)); }
    }
    $dash = $notifService->getDashboard($uid);
    Layout::render('Notifications', SocialViews::notificationsPage($dash['notifications']), $currentUser);
    exit;
}

if (preg_match('#^/hashtag/([^/]+)$#', $uri, $mTag)) {
    $data = $discoveryService->getHashtagPosts(rawurldecode($mTag[1]), $currentUser ? (int)$currentUser['user_id'] : null);
    Layout::render('#' . $data['tag'], SocialViews::hashtagPage($data['tag'], $data['posts'], $currentUser), $currentUser);
    exit;
}

if (preg_match('#^/(followers|following)/([a-z0-9_.]{3,30})$#i', $uri, $mFl)) {
    $kind = strtolower($mFl[1]);
    $res = $discoveryService->getFollowList($mFl[2], $kind, $currentUser ? (int)$currentUser['user_id'] : null);
    if (empty($res['ok'])) {
        http_response_code((int)($res['status'] ?? 403));
        Layout::render('Unavailable', '<div class="container" style="padding:48px 20px;max-width:640px;"><div class="card"><h1 class="h1">Unavailable</h1><p class="text-secondary">' . Security::e((string)($res['error'] ?? 'Denied')) . '</p></div></div>', $currentUser);
        exit;
    }
    Layout::render(ucfirst($kind), SocialViews::followListPage(ucfirst($kind), $res['target'], $res['users']), $currentUser);
    exit;
}

if (preg_match('#^/post/(\d+)/(edit|delete|comment|repost|hide|report)$#', $uri, $mPostAct) && $method === 'POST') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $pid = (int)$mPostAct[1];
    $act = $mPostAct[2];
    $uid = (int)$currentUser['user_id'];
    if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        if ($act === 'edit') { $postService->editPost($uid, $pid, $_POST); }
        elseif ($act === 'delete') { $postService->deletePost($uid, $pid); header('Location: /feed'); exit; }
        elseif ($act === 'comment') { $engagementService->addComment($uid, $pid, (string)($_POST['content'] ?? ''), !empty($_POST['parent_comment_id']) ? (int)$_POST['parent_comment_id'] : null); }
        elseif ($act === 'repost') { $postService->createPost($uid, ['content' => '', 'visibility' => 'public', 'repost_of_post_id' => $pid]); }
        elseif ($act === 'hide') { $postService->hidePost($uid, $pid); header('Location: /feed'); exit; }
        elseif ($act === 'report') { $postService->reportTarget($uid, 'post', $pid, (string)($_POST['reason'] ?? '')); }
    }
    header('Location: /post/' . $pid);
    exit;
}

if (preg_match('#^/comment/(\d+)/delete$#', $uri, $mComDel) && $method === 'POST') {
    if (!$currentUser) { header('Location: /login'); exit; }
    if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $engagementService->deleteComment((int)$currentUser['user_id'], (int)$mComDel[1]);
    }
    header('Location: /post/' . (int)($_POST['post_id'] ?? 0));
    exit;
}

if (preg_match('#^/post/(\d+)$#', $uri, $mPostView)) {
    $pid = (int)$mPostView[1];
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    $post = $feedService->getPostDetail($pid, $vid);
    if (!$post) {
        // --- Phase 03 Web Routes ---
// --- Step 04 Web Routes: Communities & Discussions ---
if ($uri === '/communities') {
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    $flash = null;
    if ($method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $created = $communityService->createCommunity((int)$currentUser['user_id'], $_POST);
                header('Location: /c/' . rawurlencode((string)$created['slug']));
                exit;
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
    }
    $q = trim((string)($_GET['q'] ?? ''));
    Layout::render('Communities', CommunityViews::renderDirectory($communityService->listCommunities($vid, $q), $q, $currentUser, $flash), $currentUser);
    exit;
}

if (preg_match('#^/c/([a-z0-9-]+)(?:/(join|leave|moderation|settings))?$#', $uri, $mComm)) {
    $slug = $mComm[1];
    $sub = $mComm[2] ?? '';
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    try {
        $comm = $communityService->getCommunityBySlug($slug, $vid);
    } catch (\Throwable $e) {
        http_response_code(404);
        Layout::render('Community Not Found', '<div class="container" style="padding:40px;"><div class="card"><h1>Community Not Found</h1></div></div>', $currentUser);
        exit;
    }
    $cid = (int)$comm['id'];
    if ($sub === 'join' && $method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try { $communityService->joinCommunity((int)$currentUser['user_id'], $cid); } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug));
        exit;
    }
    if ($sub === 'leave' && $method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try { $communityService->leaveCommunity((int)$currentUser['user_id'], $cid); } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug));
        exit;
    }
    if ($sub === 'settings') {
        if (!$currentUser) { header('Location: /login'); exit; }
        $uid = (int)$currentUser['user_id'];
        try {
            $communityService->requireOwner($cid, $uid);
        } catch (\Throwable $e) {
            http_response_code(403);
            Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser);
            exit;
        }
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $act = (string)($_POST['action'] ?? 'update');
            try {
                if ($act === 'delete') {
                    $communityService->deleteCommunity($uid, $cid);
                    header('Location: /communities');
                    exit;
                }
                $communityService->editCommunity($uid, $cid, $_POST);
                header('Location: /c/' . rawurlencode($slug));
                exit;
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
        Layout::render('Community Settings', CommunityViews::renderSettings($comm, $flash ?? null), $currentUser);
        exit;
    }
    if ($sub === 'moderation') {
        if (!$currentUser) { header('Location: /login'); exit; }
        $uid = (int)$currentUser['user_id'];
        try {
            $communityService->requireModerator($cid, $uid);
        } catch (\Throwable $e) {
            http_response_code(403);
            Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser);
            exit;
        }
        $flash = null;
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $act = (string)($_POST['action'] ?? '');
            try {
                if (in_array($act, ['approve', 'reject', 'ban', 'unban'], true)) {
                    $communityService->moderateMember($uid, $cid, $act, (int)($_POST['target_user_id'] ?? 0));
                    $flash = 'Member action applied.';
                } elseif ($act === 'resolve_report') {
                    $discussionService->resolveReport($uid, $cid, (int)($_POST['report_id'] ?? 0), 'resolved');
                    $flash = 'Report resolved.';
                }
            } catch (\Throwable $e) { $flash = $e->getMessage(); }
        }
        Layout::render('Moderation', CommunityViews::renderModeration($comm, $communityService->listMembers($cid, $uid, 'pending'), $communityService->listMembers($cid, $uid, 'active'), $discussionService->listReports($uid, $cid), $flash), $currentUser);
        exit;
    }
    $flash = null;
    if ($method === 'POST' && $sub === '') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $createdD = $discussionService->createDiscussion((int)$currentUser['user_id'], $cid, $_POST);
                header('Location: /c/' . rawurlencode($slug) . '/d/' . (int)$createdD['id']);
                exit;
            } catch (\Throwable $e) { $flash = $e->getMessage(); }
        }
    }
    $discussions = null; $accessErr = null;
    try { $discussions = $discussionService->listDiscussions($comm, $vid); } catch (\Throwable $e) { $accessErr = $e->getMessage(); }
    Layout::render($comm['name'], CommunityViews::renderCommunity($comm, $discussions, $accessErr, $currentUser, $flash), $currentUser);
    exit;
}

if (preg_match('#^/c/([a-z0-9-]+)/d/(\d+)(?:/(comment|vote|unvote|moderate|react|unreact|edit|report))?$#', $uri, $mDisc)) {
    $slug = $mDisc[1]; $did = (int)$mDisc[2]; $act = $mDisc[3] ?? '';
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    if ($method === 'POST' && $act !== '') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $uid = (int)$currentUser['user_id'];
                if ($act === 'comment') { $discussionService->addComment($uid, $did, (string)($_POST['body'] ?? '')); }
                elseif ($act === 'vote') { $discussionService->votePoll($uid, (int)($_POST['poll_id'] ?? 0), (array)($_POST['option_ids'] ?? [])); }
                elseif ($act === 'unvote') { $discussionService->removeVote($uid, (int)($_POST['poll_id'] ?? 0)); }
                elseif ($act === 'moderate') { $discussionService->moderateDiscussion($uid, $did, (string)($_POST['action'] ?? '')); }
                elseif ($act === 'react') { $discussionService->reactToDiscussion($uid, $did, (string)($_POST['reaction_type'] ?? 'upvote')); }
                elseif ($act === 'unreact') { $discussionService->removeReaction($uid, $did); }
                elseif ($act === 'edit') { $discussionService->editDiscussion($uid, $did, $_POST); }
                elseif ($act === 'report') {
                    $dRow = $discussionService->getDiscussionDetail($did, $uid);
                    $discussionService->reportTarget($uid, (int)$dRow['community_id'], 'discussion', $did, (string)($_POST['reason'] ?? ''));
                }
            } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug) . '/d/' . $did);
        exit;
    }
    try {
        $disc = $discussionService->getDiscussionDetail($did, $vid);
        $vm = $vid ? $communityService->getMembership((int)$disc['community_id'], $vid) : null;
        Layout::render($disc['title'], CommunityViews::renderDiscussion($disc, $vm, $currentUser), $currentUser);
    } catch (\Throwable $e) {
        http_response_code($e->getCode() === 403 ? 403 : 404);
        Layout::render('Unavailable', '<div class="container" style="padding:40px;"><div class="card"><h1>' . Security::e($e->getMessage()) . '</h1></div></div>', $currentUser);
    }
    exit;
}

if ($uri === '/communities/redirect-check') { exit; }

if ($uri === '/messages' || $uri === '/messages/requests' || preg_match('#^/messages/(\d+)$#', $uri, $mMsgId)) {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $filter = $uri === '/messages/requests' ? 'requests' : (string)($_GET['filter'] ?? 'inbox');
    if (!in_array($filter, ['inbox', 'archived', 'requests'], true)) { $filter = 'inbox'; }
    $conversations = $messagingService->listConversations($uid, $filter);
    $activeDetail = null;
    $targetCid = isset($mMsgId[1]) ? (int)$mMsgId[1] : ($conversations ? (int)$conversations[0]['id'] : 0);
    if ($targetCid > 0) {
        try {
            $activeDetail = $messagingService->getConversationDetail($uid, $targetCid);
        } catch (\Throwable $e) {
            $activeDetail = null;
        }
    }
    $iceJson = json_encode($callService->getIceServersConfig()['iceServers'], JSON_UNESCAPED_UNICODE);
    Layout::render('Messages', MessagingViews::renderInbox($conversations, $activeDetail, $filter, $currentUser, $messagingService->getPrivacySettings($uid), $iceJson ?: '[]'), $currentUser);
    exit;
}

if ($uri === '/messages/search') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $q = trim((string)($_GET['q'] ?? ''));
    $results = $q !== '' ? $messagingService->searchMessages((int)$currentUser['user_id'], $q) : [];
    Layout::render('Search Messages', MessagingViews::renderSearch($q, $results), $currentUser);
    exit;
}

if ($uri === '/messages/settings') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
        $messagingService->updatePrivacySettings($uid, $_POST);
        $callService->updateCallPrivacy($uid, (string)($_POST['who_can_call'] ?? 'followers'));
        header('Location: /messages/settings?saved=1');
        exit;
    }
    Layout::render('Messaging Settings', MessagingViews::renderSettings($messagingService->getPrivacySettings($uid), $callService->getCallPrivacy($uid)), $currentUser);
    exit;
}

if (preg_match('#^/media/object/(\d+)$#', $uri, $mObj) && $method === 'GET') {
    $oid = (int)$mObj[1];
    $stmt = $pdo->prepare('SELECT * FROM media_objects WHERE id = ?');
    $stmt->execute([$oid]);
    $obj = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$obj) { http_response_code(404); echo 'Media not found.'; exit; }

    $authorized = ($obj['visibility'] === 'public');
    if (!$authorized && $currentUser) {
        $uid = (int)$currentUser['user_id'];
        if ((int)$obj['owner_user_id'] === $uid) {
            $authorized = true;
        } else {
            $cStmt = $pdo->prepare(
                "SELECT 1 FROM message_attachments ma
                 JOIN messages m ON m.id = ma.message_id
                 JOIN conversation_participants cp ON cp.conversation_id = m.conversation_id
                 WHERE ma.media_object_id = ? AND cp.user_id = ? AND cp.status IN ('active','request_pending')
                 LIMIT 1"
            );
            $cStmt->execute([$oid, $uid]);
            $authorized = (bool)$cStmt->fetchColumn();
        }
    }
    if (!$authorized) { http_response_code(403); echo 'Forbidden.'; exit; }
    $bytes = $storageAdapter->getObjectBytes((string)$obj['storage_provider'], (string)$obj['object_key']);
    if ($bytes === null) { http_response_code(404); echo 'File missing.'; exit; }
    header('Content-Type: ' . $obj['mime_type']);
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    echo $bytes;
    exit;
}

if (in_array($uri, ['/admin/settings/storage', '/admin/media', '/admin/copyright'], true)) {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $adminCtx = $adminService->getAdminContext($uid);
    if (!$adminCtx) {
        http_response_code(403);
        Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1><p>Admin privileges required.</p></div></div>', $currentUser);
        exit;
    }
    $flash = null;
    if ($uri === '/admin/settings/storage') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            $act = (string)($_POST['action'] ?? '');
            try {
                if ($act === 'save_s3') {
                    $storageAdapter->saveS3Config($uid, $_POST);
                    $flash = 'S3 configuration saved securely.';
                } elseif ($act === 'test_s3') {
                    $res = $storageAdapter->testS3Connection($uid);
                    $flash = 'S3 Test: ' . $res['message'];
                } elseif ($act === 'set_default') {
                    $storageAdapter->setDefaultProvider($uid, (string)($_POST['provider_key'] ?? 'local'));
                    $flash = 'Default storage provider updated.';
                }
            } catch (\Throwable $e) {
                $flash = 'Error: ' . $e->getMessage();
            }
        }
        $jobs = $pdo->query('SELECT * FROM storage_migration_jobs ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        $audits = $pdo->query('SELECT * FROM storage_audit_events ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        Layout::render('Storage Settings', AdminPhase03Views::renderStorageSettings($storageAdapter->getProviders(), $storageAdapter->getHealthStats(), $jobs, $audits, $flash), $currentUser);
        exit;
    }
    if ($uri === '/admin/media') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            if (($_POST['action'] ?? '') === 'retry_job') {
                $jid = (int)($_POST['job_id'] ?? 0);
                $pdo->prepare("UPDATE media_processing_jobs SET status = 'queued', attempts = 0, next_retry_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$jid]);
                $flash = 'Job #' . $jid . ' re-queued.';
            }
        }
        $objects = $pdo->query('SELECT * FROM media_objects ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        $jobs = $pdo->query('SELECT * FROM media_processing_jobs ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        Layout::render('Media Manager', AdminPhase03Views::renderMediaManager($objects, $jobs, $flash), $currentUser);
        exit;
    }
    if ($uri === '/admin/copyright') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            $rid = (int)($_POST['report_id'] ?? 0);
            $dec = (string)($_POST['decision'] ?? '');
            if ($rid > 0 && in_array($dec, ['approved', 'rejected'], true)) {
                $copyrightService->reviewReport($rid, $uid, $dec, 'Reviewed via Admin Copyright Center');
                $flash = 'Report #' . $rid . ' marked ' . $dec . '.';
            }
        }
        $q = trim((string)($_GET['q'] ?? ''));
        Layout::render('Copyright Center', AdminPhase03Views::renderCopyrightCenter($copyrightService->listReports($q), $q, $flash), $currentUser);
        exit;
    }
}

http_response_code(404);
        Layout::render('Post Unavailable', '<div class="container" style="padding:48px 20px;max-width:640px;"><div class="card"><h1 class="h1">Post Not Found</h1><p class="text-secondary">This post does not exist or you do not have permission to view it.</p></div></div>', $currentUser);
        exit;
    }
    $cRes = $engagementService->listComments($pid, $vid);
    Layout::render('Post Detail', SocialViews::postDetailPage($post, $cRes['comments'] ?? [], $currentUser), $currentUser);
    exit;
}

if (preg_match('#^/profile/([a-z0-9_.]{3,30})$#i', $uri, $mProfView)) {
    $viewerId = $currentUser ? (int)$currentUser['user_id'] : null;
    $res = $profiles->getPublicProfile($mProfView[1], $viewerId);
    if (empty($res['ok'])) {
        http_response_code((int)($res['status'] ?? 404));
        Layout::render('Profile Unavailable', '<div class="container" style="padding:48px 20px;max-width:640px;"><div class="card"><h1 class="h1">Profile Unavailable</h1><p class="text-secondary">' . Security::e((string)($res['error'] ?? 'Not found.')) . '</p></div></div>', $currentUser);
        exit;
    }
    $tUserId = (int)$pdo->query("SELECT user_id FROM user_profiles WHERE username = " . $pdo->quote(strtolower($mProfView[1])))->fetchColumn();
    $uPosts = $tUserId > 0 ? $feedService->getUserProfilePosts($tUserId, $viewerId, false) : [];
    $uMedia = $tUserId > 0 ? $feedService->getUserProfilePosts($tUserId, $viewerId, true) : [];
    Layout::render($res['profile']['display_name'] . ' (@' . $res['profile']['username'] . ')', ProfileViews::publicProfile($res['profile'], $currentUser, $uPosts, $uMedia), $currentUser);
    exit;
}

// --- Phase 03 Web Routes ---
// --- Step 04 Web Routes: Communities & Discussions ---
if ($uri === '/communities') {
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    $flash = null;
    if ($method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $created = $communityService->createCommunity((int)$currentUser['user_id'], $_POST);
                header('Location: /c/' . rawurlencode((string)$created['slug']));
                exit;
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
    }
    $q = trim((string)($_GET['q'] ?? ''));
    Layout::render('Communities', CommunityViews::renderDirectory($communityService->listCommunities($vid, $q), $q, $currentUser, $flash), $currentUser);
    exit;
}

if (preg_match('#^/c/([a-z0-9-]+)(?:/(join|leave|moderation|settings))?$#', $uri, $mComm)) {
    $slug = $mComm[1];
    $sub = $mComm[2] ?? '';
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    try {
        $comm = $communityService->getCommunityBySlug($slug, $vid);
    } catch (\Throwable $e) {
        http_response_code(404);
        Layout::render('Community Not Found', '<div class="container" style="padding:40px;"><div class="card"><h1>Community Not Found</h1></div></div>', $currentUser);
        exit;
    }
    $cid = (int)$comm['id'];
    if ($sub === 'join' && $method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try { $communityService->joinCommunity((int)$currentUser['user_id'], $cid); } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug));
        exit;
    }
    if ($sub === 'leave' && $method === 'POST') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try { $communityService->leaveCommunity((int)$currentUser['user_id'], $cid); } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug));
        exit;
    }
    if ($sub === 'settings') {
        if (!$currentUser) { header('Location: /login'); exit; }
        $uid = (int)$currentUser['user_id'];
        try {
            $communityService->requireOwner($cid, $uid);
        } catch (\Throwable $e) {
            http_response_code(403);
            Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser);
            exit;
        }
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $act = (string)($_POST['action'] ?? 'update');
            try {
                if ($act === 'delete') {
                    $communityService->deleteCommunity($uid, $cid);
                    header('Location: /communities');
                    exit;
                }
                $communityService->editCommunity($uid, $cid, $_POST);
                header('Location: /c/' . rawurlencode($slug));
                exit;
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
        Layout::render('Community Settings', CommunityViews::renderSettings($comm, $flash ?? null), $currentUser);
        exit;
    }
    if ($sub === 'moderation') {
        if (!$currentUser) { header('Location: /login'); exit; }
        $uid = (int)$currentUser['user_id'];
        try {
            $communityService->requireModerator($cid, $uid);
        } catch (\Throwable $e) {
            http_response_code(403);
            Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser);
            exit;
        }
        $flash = null;
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            $act = (string)($_POST['action'] ?? '');
            try {
                if (in_array($act, ['approve', 'reject', 'ban', 'unban'], true)) {
                    $communityService->moderateMember($uid, $cid, $act, (int)($_POST['target_user_id'] ?? 0));
                    $flash = 'Member action applied.';
                } elseif ($act === 'resolve_report') {
                    $discussionService->resolveReport($uid, $cid, (int)($_POST['report_id'] ?? 0), 'resolved');
                    $flash = 'Report resolved.';
                }
            } catch (\Throwable $e) { $flash = $e->getMessage(); }
        }
        Layout::render('Moderation', CommunityViews::renderModeration($comm, $communityService->listMembers($cid, $uid, 'pending'), $communityService->listMembers($cid, $uid, 'active'), $discussionService->listReports($uid, $cid), $flash), $currentUser);
        exit;
    }
    $flash = null;
    if ($method === 'POST' && $sub === '') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $createdD = $discussionService->createDiscussion((int)$currentUser['user_id'], $cid, $_POST);
                header('Location: /c/' . rawurlencode($slug) . '/d/' . (int)$createdD['id']);
                exit;
            } catch (\Throwable $e) { $flash = $e->getMessage(); }
        }
    }
    $discussions = null; $accessErr = null;
    try { $discussions = $discussionService->listDiscussions($comm, $vid); } catch (\Throwable $e) { $accessErr = $e->getMessage(); }
    Layout::render($comm['name'], CommunityViews::renderCommunity($comm, $discussions, $accessErr, $currentUser, $flash), $currentUser);
    exit;
}

if (preg_match('#^/c/([a-z0-9-]+)/d/(\d+)(?:/(comment|vote|unvote|moderate|react|unreact|edit|report))?$#', $uri, $mDisc)) {
    $slug = $mDisc[1]; $did = (int)$mDisc[2]; $act = $mDisc[3] ?? '';
    $vid = $currentUser ? (int)$currentUser['user_id'] : null;
    if ($method === 'POST' && $act !== '') {
        if (!$currentUser) { header('Location: /login'); exit; }
        if (Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
            try {
                $uid = (int)$currentUser['user_id'];
                if ($act === 'comment') { $discussionService->addComment($uid, $did, (string)($_POST['body'] ?? '')); }
                elseif ($act === 'vote') { $discussionService->votePoll($uid, (int)($_POST['poll_id'] ?? 0), (array)($_POST['option_ids'] ?? [])); }
                elseif ($act === 'unvote') { $discussionService->removeVote($uid, (int)($_POST['poll_id'] ?? 0)); }
                elseif ($act === 'moderate') { $discussionService->moderateDiscussion($uid, $did, (string)($_POST['action'] ?? '')); }
                elseif ($act === 'react') { $discussionService->reactToDiscussion($uid, $did, (string)($_POST['reaction_type'] ?? 'upvote')); }
                elseif ($act === 'unreact') { $discussionService->removeReaction($uid, $did); }
                elseif ($act === 'edit') { $discussionService->editDiscussion($uid, $did, $_POST); }
                elseif ($act === 'report') {
                    $dRow = $discussionService->getDiscussionDetail($did, $uid);
                    $discussionService->reportTarget($uid, (int)$dRow['community_id'], 'discussion', $did, (string)($_POST['reason'] ?? ''));
                }
            } catch (\Throwable $e) {}
        }
        header('Location: /c/' . rawurlencode($slug) . '/d/' . $did);
        exit;
    }
    try {
        $disc = $discussionService->getDiscussionDetail($did, $vid);
        $vm = $vid ? $communityService->getMembership((int)$disc['community_id'], $vid) : null;
        Layout::render($disc['title'], CommunityViews::renderDiscussion($disc, $vm, $currentUser), $currentUser);
    } catch (\Throwable $e) {
        http_response_code($e->getCode() === 403 ? 403 : 404);
        Layout::render('Unavailable', '<div class="container" style="padding:40px;"><div class="card"><h1>' . Security::e($e->getMessage()) . '</h1></div></div>', $currentUser);
    }
    exit;
}

if ($uri === '/communities/redirect-check') { exit; }

if ($uri === '/messages' || $uri === '/messages/requests' || preg_match('#^/messages/(\d+)$#', $uri, $mMsgId)) {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $filter = $uri === '/messages/requests' ? 'requests' : (string)($_GET['filter'] ?? 'inbox');
    if (!in_array($filter, ['inbox', 'archived', 'requests'], true)) { $filter = 'inbox'; }
    $conversations = $messagingService->listConversations($uid, $filter);
    $activeDetail = null;
    $targetCid = isset($mMsgId[1]) ? (int)$mMsgId[1] : ($conversations ? (int)$conversations[0]['id'] : 0);
    if ($targetCid > 0) {
        try {
            $activeDetail = $messagingService->getConversationDetail($uid, $targetCid);
        } catch (\Throwable $e) {
            $activeDetail = null;
        }
    }
    $iceJson = json_encode($callService->getIceServersConfig()['iceServers'], JSON_UNESCAPED_UNICODE);
    Layout::render('Messages', MessagingViews::renderInbox($conversations, $activeDetail, $filter, $currentUser, $messagingService->getPrivacySettings($uid), $iceJson ?: '[]'), $currentUser);
    exit;
}

if ($uri === '/messages/search') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $q = trim((string)($_GET['q'] ?? ''));
    $results = $q !== '' ? $messagingService->searchMessages((int)$currentUser['user_id'], $q) : [];
    Layout::render('Search Messages', MessagingViews::renderSearch($q, $results), $currentUser);
    exit;
}

if ($uri === '/messages/settings') {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
        $messagingService->updatePrivacySettings($uid, $_POST);
        $callService->updateCallPrivacy($uid, (string)($_POST['who_can_call'] ?? 'followers'));
        header('Location: /messages/settings?saved=1');
        exit;
    }
    Layout::render('Messaging Settings', MessagingViews::renderSettings($messagingService->getPrivacySettings($uid), $callService->getCallPrivacy($uid)), $currentUser);
    exit;
}

if (preg_match('#^/media/object/(\d+)$#', $uri, $mObj) && $method === 'GET') {
    $oid = (int)$mObj[1];
    $stmt = $pdo->prepare('SELECT * FROM media_objects WHERE id = ?');
    $stmt->execute([$oid]);
    $obj = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$obj) { http_response_code(404); echo 'Media not found.'; exit; }

    $authorized = ($obj['visibility'] === 'public');
    if (!$authorized && $currentUser) {
        $uid = (int)$currentUser['user_id'];
        if ((int)$obj['owner_user_id'] === $uid) {
            $authorized = true;
        } else {
            $cStmt = $pdo->prepare(
                "SELECT 1 FROM message_attachments ma
                 JOIN messages m ON m.id = ma.message_id
                 JOIN conversation_participants cp ON cp.conversation_id = m.conversation_id
                 WHERE ma.media_object_id = ? AND cp.user_id = ? AND cp.status IN ('active','request_pending')
                 LIMIT 1"
            );
            $cStmt->execute([$oid, $uid]);
            $authorized = (bool)$cStmt->fetchColumn();
        }
    }
    if (!$authorized) { http_response_code(403); echo 'Forbidden.'; exit; }
    $bytes = $storageAdapter->getObjectBytes((string)$obj['storage_provider'], (string)$obj['object_key']);
    if ($bytes === null) { http_response_code(404); echo 'File missing.'; exit; }
    header('Content-Type: ' . $obj['mime_type']);
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=3600');
    echo $bytes;
    exit;
}

if (in_array($uri, ['/admin/settings/storage', '/admin/media', '/admin/copyright'], true)) {
    if (!$currentUser) { header('Location: /login'); exit; }
    $uid = (int)$currentUser['user_id'];
    $adminCtx = $adminService->getAdminContext($uid);
    if (!$adminCtx) {
        http_response_code(403);
        Layout::render('Forbidden', '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1><p>Admin privileges required.</p></div></div>', $currentUser);
        exit;
    }
    $flash = null;
    if ($uri === '/admin/settings/storage') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            $act = (string)($_POST['action'] ?? '');
            try {
                if ($act === 'save_s3') {
                    $storageAdapter->saveS3Config($uid, $_POST);
                    $flash = 'S3 configuration saved securely.';
                } elseif ($act === 'test_s3') {
                    $res = $storageAdapter->testS3Connection($uid);
                    $flash = 'S3 Test: ' . $res['message'];
                } elseif ($act === 'set_default') {
                    $storageAdapter->setDefaultProvider($uid, (string)($_POST['provider_key'] ?? 'local'));
                    $flash = 'Default storage provider updated.';
                }
            } catch (\Throwable $e) {
                $flash = 'Error: ' . $e->getMessage();
            }
        }
        $jobs = $pdo->query('SELECT * FROM storage_migration_jobs ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        $audits = $pdo->query('SELECT * FROM storage_audit_events ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        Layout::render('Storage Settings', AdminPhase03Views::renderStorageSettings($storageAdapter->getProviders(), $storageAdapter->getHealthStats(), $jobs, $audits, $flash), $currentUser);
        exit;
    }
    if ($uri === '/admin/media') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            if (($_POST['action'] ?? '') === 'retry_job') {
                $jid = (int)($_POST['job_id'] ?? 0);
                $pdo->prepare("UPDATE media_processing_jobs SET status = 'queued', attempts = 0, next_retry_at = NULL, updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$jid]);
                $flash = 'Job #' . $jid . ' re-queued.';
            }
        }
        $objects = $pdo->query('SELECT * FROM media_objects ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        $jobs = $pdo->query('SELECT * FROM media_processing_jobs ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        Layout::render('Media Manager', AdminPhase03Views::renderMediaManager($objects, $jobs, $flash), $currentUser);
        exit;
    }
    if ($uri === '/admin/copyright') {
        if ($method === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? ($_POST['_csrf'] ?? null))) {
            $rid = (int)($_POST['report_id'] ?? 0);
            $dec = (string)($_POST['decision'] ?? '');
            if ($rid > 0 && in_array($dec, ['approved', 'rejected'], true)) {
                $copyrightService->reviewReport($rid, $uid, $dec, 'Reviewed via Admin Copyright Center');
                $flash = 'Report #' . $rid . ' marked ' . $dec . '.';
            }
        }
        $q = trim((string)($_GET['q'] ?? ''));
        Layout::render('Copyright Center', AdminPhase03Views::renderCopyrightCenter($copyrightService->listReports($q), $q, $flash), $currentUser);
        exit;
    }
}

http_response_code(404);
Layout::render('Page Not Found', '<div class="container" style="padding:48px 20px;max-width:640px;"><div class="card"><h1 class="h1">404 — Page Not Found</h1><p class="text-secondary">The page you requested does not exist.</p></div></div>', $currentUser);
