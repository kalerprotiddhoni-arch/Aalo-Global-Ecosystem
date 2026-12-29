<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\SessionManager;
use App\Database\Migrator;
use App\Marketplace\MarketplaceService;
use App\Marketplace\MarketplaceViews;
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

final class Step06MarketplaceController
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
            '/src/Marketplace/MarketplaceService.php',
            '/src/Marketplace/MarketplaceViews.php',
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
        $mp = new MarketplaceService($pdo, $socialAuthz, $limiter, $audit);

        $requestId = ErrorHandler::correlationId();
        $mp->setRequestContext($requestId, request()?->ip() ?? '127.0.0.1');

        $rawSession = $_COOKIE[SessionManager::COOKIE_NAME] ?? null;
        $currentUser = $sessions->validateSession($rawSession);

        return [$mp, $currentUser, $requestId];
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
        [$mp, $currentUser] = $this->boot();
        $flash = null;
        if ($request->isMethod('post')) {
            if (!$currentUser) {
                return redirect('/login');
            }
            if (Security::verifyCsrf($request->input('csrf_token'))) {
                try {
                    $store = $mp->createStore((int)$currentUser['user_id'], $request->all());
                    return redirect('/m/' . rawurlencode((string)$store['slug']));
                } catch (\Throwable $e) {
                    $flash = $e->getMessage();
                }
            }
        }
        $q = trim((string)$request->query('q', ''));
        $cat = $request->query('category');
        return $this->renderHtml(
            'Alo Marketplace',
            fn () => MarketplaceViews::renderDirectory($mp->listProducts($q, $cat ? (string)$cat : null), $mp->listStores($q), $q, $currentUser, $flash),
            $currentUser
        );
    }

    public function store(Request $request, string $slug)
    {
        [$mp, $currentUser] = $this->boot();
        try {
            $store = $mp->getStoreBySlug($slug);
        } catch (\Throwable) {
            return $this->renderHtml('Store Not Found', fn () => '<div class="container" style="padding:40px;"><div class="card"><h1>Seller Store Not Found</h1></div></div>', $currentUser, 404);
        }
        return $this->renderHtml(
            (string)$store['name'],
            fn () => MarketplaceViews::renderStore($store, $mp->listProducts('', null, (int)$store['id']), $currentUser),
            $currentUser
        );
    }

    public function createProduct(Request $request, string $slug)
    {
        [$mp, $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        $store = $mp->getStoreBySlug($slug);
        if (Security::verifyCsrf($request->input('csrf_token'))) {
            try {
                $prod = $mp->createProduct((int)$currentUser['user_id'], (int)$store['id'], $request->all(), $_FILES['image'] ?? null);
                return redirect('/m/' . rawurlencode($slug) . '/p/' . (int)$prod['id']);
            } catch (\Throwable) {
            }
        }
        return redirect('/m/' . rawurlencode($slug));
    }

    public function product(Request $request, string $slug, int $productId)
    {
        [$mp, $currentUser] = $this->boot();
        try {
            $store = $mp->getStoreBySlug($slug);
            $prod = $mp->getProductById($productId, $currentUser ? (int)$currentUser['user_id'] : null);
            if ((int)$prod['store_id'] !== (int)$store['id']) {
                return $this->renderHtml('Not Found', fn () => '<div class="container" style="padding:40px;"><div class="card"><h1>Product Not Found</h1></div></div>', $currentUser, 404);
            }
        } catch (\Throwable) {
            return $this->renderHtml('Not Found', fn () => '<div class="container" style="padding:40px;"><div class="card"><h1>Product Not Found</h1></div></div>', $currentUser, 404);
        }
        $flash = $request->query('ordered') ? 'Order placed successfully!' : null;
        return $this->renderHtml((string)$prod['title'], fn () => MarketplaceViews::renderProduct($prod, $currentUser, $flash), $currentUser);
    }

    public function placeOrder(Request $request, string $slug, int $productId)
    {
        [$mp, $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        if (Security::verifyCsrf($request->input('csrf_token'))) {
            try {
                $mp->placeOrder((int)$currentUser['user_id'], $productId, (int)$request->input('quantity', 1), $request->all());
                return redirect('/orders?placed=1');
            } catch (\Throwable $e) {
                $prod = $mp->getProductById($productId, (int)$currentUser['user_id']);
                return $this->renderHtml((string)$prod['title'], fn () => MarketplaceViews::renderProduct($prod, $currentUser, $e->getMessage()), $currentUser, 422);
            }
        }
        return redirect('/m/' . rawurlencode($slug) . '/p/' . $productId);
    }

    public function submitReview(Request $request, string $slug, int $productId)
    {
        [$mp, $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        if (Security::verifyCsrf($request->input('csrf_token'))) {
            try {
                $mp->submitReview((int)$currentUser['user_id'], $productId, (int)$request->input('rating', 5), (string)$request->input('comment', ''));
            } catch (\Throwable $e) {
                $prod = $mp->getProductById($productId, (int)$currentUser['user_id']);
                return $this->renderHtml((string)$prod['title'], fn () => MarketplaceViews::renderProduct($prod, $currentUser, $e->getMessage()), $currentUser, 403);
            }
        }
        return redirect('/m/' . rawurlencode($slug) . '/p/' . $productId);
    }

    public function dashboard(Request $request, string $slug)
    {
        [$mp, $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        $uid = (int)$currentUser['user_id'];
        try {
            $store = $mp->getStoreBySlug($slug);
            $mp->requireStoreOwner((int)$store['id'], $uid);
        } catch (\Throwable) {
            return $this->renderHtml('Forbidden', fn () => '<div class="container" style="padding:40px;"><div class="card"><h1>403 Forbidden</h1></div></div>', $currentUser, 403);
        }
        $flash = null;
        if ($request->isMethod('post') && Security::verifyCsrf($request->input('csrf_token'))) {
            try {
                $mp->updateOrderStatus($uid, (int)$request->input('order_id', 0), (string)$request->input('status', ''));
                $flash = 'Order status updated.';
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
        return $this->renderHtml('Seller Dashboard', fn () => MarketplaceViews::renderDashboard($mp->getSellerDashboard($uid, (int)$store['id']), $flash), $currentUser);
    }

    public function orders(Request $request)
    {
        [$mp, $currentUser] = $this->boot();
        if (!$currentUser) {
            return redirect('/login');
        }
        $uid = (int)$currentUser['user_id'];
        $flash = $request->query('placed') ? 'Order placed successfully!' : null;
        if ($request->isMethod('post') && Security::verifyCsrf($request->input('csrf_token'))) {
            try {
                $mp->updateOrderStatus($uid, (int)$request->input('order_id', 0), 'cancelled');
                $flash = 'Order cancelled and stock restored.';
            } catch (\Throwable $e) {
                $flash = $e->getMessage();
            }
        }
        return $this->renderHtml('My Orders', fn () => MarketplaceViews::renderBuyerOrders($mp->listBuyerOrders($uid), $flash), $currentUser);
    }

    public function apiList(Request $request)
    {
        [$mp, , $reqId] = $this->boot();
        return response()->json([
            'ok' => true,
            'products' => $mp->listProducts((string)$request->query('q', ''), $request->query('category') ? (string)$request->query('category') : null),
            'stores' => $mp->listStores((string)$request->query('q', '')),
        ])->header('X-Request-Id', $reqId);
    }

    public function apiProtected(Request $request, string $action = '')
    {
        [$mp, $currentUser, $reqId] = $this->boot();
        if (!$currentUser) {
            return response()->json(['ok' => false, 'error' => 'Authentication required.', 'code' => 'UNAUTHORIZED', 'request_id' => $reqId], 401)
                ->header('X-Request-Id', $reqId);
        }
        $csrf = $request->header('X-CSRF-Token') ?: $request->input('csrf_token');
        if ($request->isMethod('post') && !Security::verifyCsrf(is_string($csrf) ? $csrf : null)) {
            return response()->json(['ok' => false, 'error' => 'Invalid CSRF token.', 'code' => 'FORBIDDEN', 'request_id' => $reqId], 403)
                ->header('X-Request-Id', $reqId);
        }
        $uid = (int)$currentUser['user_id'];
        $in = $request->all();
        try {
            if ($request->isMethod('post') && $action === 'create_store') {
                return response()->json(['ok' => true, 'store' => $mp->createStore($uid, $in)], 201)->header('X-Request-Id', $reqId);
            }
            return response()->json(['ok' => false, 'error' => 'Unsupported marketplace action.', 'code' => 'NOT_FOUND', 'request_id' => $reqId], 404)
                ->header('X-Request-Id', $reqId);
        } catch (\RuntimeException $re) {
            $code = $re->getCode();
            $status = ($code >= 400 && $code < 600) ? $code : 400;
            return response()->json(['ok' => false, 'error' => $re->getMessage(), 'code' => 'ERROR', 'request_id' => $reqId], $status)
                ->header('X-Request-Id', $reqId);
        }
    }
}
