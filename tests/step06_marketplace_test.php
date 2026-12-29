<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Database/Migrator.php';
require_once dirname(__DIR__) . '/src/Support/Security.php';
require_once dirname(__DIR__) . '/src/Support/Validator.php';
require_once dirname(__DIR__) . '/src/Support/AuditLogger.php';
require_once dirname(__DIR__) . '/src/Support/ErrorHandler.php';
require_once dirname(__DIR__) . '/src/Support/RateLimiter.php';
require_once dirname(__DIR__) . '/src/Social/SocialAuthorization.php';
require_once dirname(__DIR__) . '/src/Business/BusinessPageService.php';
require_once dirname(__DIR__) . '/src/Marketplace/MarketplaceService.php';

use App\Business\BusinessPageService;
use App\Database\Migrator;
use App\Marketplace\MarketplaceService;
use App\Social\SocialAuthorization;
use App\Support\AuditLogger;
use App\Support\RateLimiter;

$pass = 0; $fail = 0;
$assert = static function (bool $cond, string $label) use (&$pass, &$fail): void {
    if ($cond) { echo "[PASS] {$label}\n"; $pass++; }
    else { echo "[FAIL] {$label}\n"; $fail++; }
};

$pgDsn = getenv('PG_DSN') ?: '';
$dbPath = null;
if ($pgDsn !== '') {
    $pdo = new PDO($pgDsn, getenv('PG_USER') ?: 'postgres', getenv('PG_PASS') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} else {
    $dbPath = sys_get_temp_dir() . '/step06_test_' . bin2hex(random_bytes(4)) . '.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
}

(new Migrator($pdo, dirname(__DIR__) . '/config/migrations'))->migrate();

$sfx = bin2hex(random_bytes(4));
$u1Uuid = '1111aaaa-' . substr($sfx, 0, 4) . '-4111-8111-' . $sfx . '1111';
$u2Uuid = '2222bbbb-' . substr($sfx, 0, 4) . '-4222-8222-' . $sfx . '2222';
$u3Uuid = '3333cccc-' . substr($sfx, 0, 4) . '-4333-8333-' . $sfx . '3333';
$pdo->exec("INSERT INTO users (public_id, status, password_hash, terms_accepted_at, privacy_accepted_at) VALUES
    ('{$u1Uuid}', 'active', 'h', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
    ('{$u2Uuid}', 'active', 'h', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
    ('{$u3Uuid}', 'active', 'h', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
$u1 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '{$u1Uuid}'")->fetchColumn();
$u2 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '{$u2Uuid}'")->fetchColumn();
$u3 = (int)$pdo->query("SELECT id FROM users WHERE public_id = '{$u3Uuid}'")->fetchColumn();
$pdo->exec("INSERT INTO user_profiles (user_id, display_name, username) VALUES ({$u1}, 'Seller One', 'seller1_{$sfx}'), ({$u2}, 'Buyer Two', 'buyer2_{$sfx}'), ({$u3}, 'Stranger Three', 'stranger3_{$sfx}')");

$auth = new SocialAuthorization($pdo);
$lim = new RateLimiter($pdo);
$audit = new AuditLogger($pdo);
$bp = new BusinessPageService($pdo, $auth, $lim, $audit);
$mp = new MarketplaceService($pdo, $auth, $lim, $audit);
$mp->setRequestContext('step06-req-1', '127.0.0.1');

// 1. Store creation & Business Page link RBAC
$page = $bp->createPage($u1, ['name' => 'Alo Tech Store Org', 'page_type' => 'business']);
$unauthLink = false;
try {
    $mp->createStore($u2, ['name' => 'Fake Store', 'business_page_id' => (int)$page['id']]);
} catch (RuntimeException $e) {
    $unauthLink = ($e->getCode() === 403);
}
$assert($unauthLink, 'Non-admin blocked from linking store to another user business page (403)');

$store = $mp->createStore($u1, [
    'name' => 'Alo Official Shop',
    'business_page_id' => (int)$page['id'],
    'currency' => 'USD',
    'description' => 'Official gadgets & বাংলা বই',
]);
$assert((int)$store['id'] > 0 && $store['currency'] === 'USD', 'Seller created storefront linked to business page');

// 2. Product creation, MIME check, Bangla/English search
$badMime = sys_get_temp_dir() . '/bad_prod_' . bin2hex(random_bytes(3)) . '.txt';
file_put_contents($badMime, 'not an img');
$badMimeBlocked = false;
try {
    $mp->createProduct($u1, (int)$store['id'], ['title' => 'Bad', 'price' => 10, 'stock_qty' => 5], ['error' => UPLOAD_ERR_OK, 'tmp_name' => $badMime, 'size' => 10]);
} catch (RuntimeException $e) {
    $badMimeBlocked = ($e->getCode() === 422);
}
@unlink($badMime);
$assert($badMimeBlocked, 'Invalid product image MIME rejected (422)');

$prod = $mp->createProduct($u1, (int)$store['id'], [
    'title' => 'Alo Smart Hub (বাংলা সংস্করণ)',
    'description' => 'Next-gen ecosystem hub',
    'category' => 'Electronics',
    'price_cents' => 4999,
    'stock_qty' => 5,
]);
$assert((int)$prod['id'] > 0 && $prod['stock_qty'] === 5 && ($prod['visibility'] ?? '') === 'public', 'Product created with price_cents=4999, stock_qty=5, and default visibility=public');
$assert(count($mp->listProducts('বাংলা', null, (int)$store['id'])) === 1, 'Bangla Unicode product search works');

$unlistedProd = $mp->createProduct($u1, (int)$store['id'], [
    'title' => 'Unlisted Draft Item',
    'price_cents' => 1500,
    'stock_qty' => 2,
    'visibility' => 'unlisted',
]);
$assert(($unlistedProd['visibility'] ?? '') === 'unlisted' && count($mp->listProducts('Unlisted Draft Item', null, (int)$store['id'])) === 0, 'Unlisted product excluded from public catalog');
$republished = $mp->updateProduct($u1, (int)$unlistedProd['id'], ['visibility' => 'public']);
$assert(($republished['visibility'] ?? '') === 'public' && count($mp->listProducts('Unlisted Draft Item', null, (int)$store['id'])) === 1, 'updateProduct toggles visibility from unlisted to public');

// 3. Order placement, stock decrement, self-purchase block, over-order block
$selfBuyBlocked = false;
try {
    $mp->placeOrder($u1, (int)$prod['id'], 1, ['shipping_name' => 'Self', 'shipping_address' => 'Dhaka']);
} catch (RuntimeException $e) {
    $selfBuyBlocked = ($e->getCode() === 422);
}
$assert($selfBuyBlocked, 'Seller blocked from purchasing own product (422)');

$overOrderBlocked = false;
try {
    $mp->placeOrder($u2, (int)$prod['id'], 10, ['shipping_name' => 'Buyer', 'shipping_address' => 'Dhaka']);
} catch (RuntimeException $e) {
    $overOrderBlocked = ($e->getCode() === 422);
}
$assert($overOrderBlocked, 'Order exceeding stock_qty rejected (422)');

$order = $mp->placeOrder($u2, (int)$prod['id'], 2, ['shipping_name' => 'Buyer Two', 'shipping_address' => 'Dhaka 1205']);
$afterOrderProd = $mp->getProductById((int)$prod['id']);
$assert($order['total_cents'] === 9998 && $afterOrderProd['stock_qty'] === 3, 'Order placed and stock decremented atomically (5 -> 3)');

// 4. Order IDOR isolation & Seller/Buyer status transitions
$idorBlocked = false;
try {
    $mp->getOrderDetail((int)$order['id'], $u3);
} catch (RuntimeException $e) {
    $idorBlocked = ($e->getCode() === 403);
}
$assert($idorBlocked, 'Stranger blocked from viewing another buyer order (403 IDOR)');

$buyerShipBlocked = false;
try {
    $mp->updateOrderStatus($u2, (int)$order['id'], 'shipped');
} catch (RuntimeException $e) {
    $buyerShipBlocked = ($e->getCode() === 403);
}
$assert($buyerShipBlocked, 'Buyer blocked from marking order shipped (403)');

$mp->updateOrderStatus($u2, (int)$order['id'], 'cancelled');
$afterCancelProd = $mp->getProductById((int)$prod['id']);
$assert($afterCancelProd['stock_qty'] === 5, 'Cancelling pending order restores stock atomically (3 -> 5)');

$order2 = $mp->placeOrder($u2, (int)$prod['id'], 1, ['shipping_name' => 'Buyer Two', 'shipping_address' => 'Dhaka 1205']);
$mp->updateOrderStatus($u1, (int)$order2['id'], 'confirmed');
$mp->updateOrderStatus($u1, (int)$order2['id'], 'delivered');

// 5. Verified Buyer Review Enforcement
$unverifiedRevBlocked = false;
try {
    $mp->submitReview($u3, (int)$prod['id'], 5, 'Fake review');
} catch (RuntimeException $e) {
    $unverifiedRevBlocked = ($e->getCode() === 403);
}
$assert($unverifiedRevBlocked, 'Non-buyer blocked from reviewing product (403)');

$mp->submitReview($u2, (int)$prod['id'], 5, 'Excellent quality!');
$prodWithRev = $mp->getProductById((int)$prod['id']);
$assert(count($prodWithRev['reviews']) === 1 && (int)$prodWithRev['reviews'][0]['rating'] === 5, 'Verified buyer review recorded');

// 6. Seller Dashboard, Archive/Restore, Audit Logs
$dash = $mp->getSellerDashboard($u1, (int)$store['id']);
$assert($dash['metrics']['revenue_cents'] === 4999 && $dash['metrics']['total_orders'] === 2, 'Seller Dashboard calculates revenue excluding cancelled orders');

$mp->archiveStore($u1, (int)$store['id']);
$archGone = false;
try {
    $mp->getStoreBySlug((string)$store['slug']);
} catch (RuntimeException $e) {
    $archGone = ($e->getCode() === 404);
}
$assert($archGone, 'Archived store returns 404');

$restored = $mp->restoreStore($u1, (int)$store['id']);
$assert($restored['status'] === 'active', 'Owner can restore archived store');

$logs = array_column($audit->listPaginated(30, 0), 'action_type');
$assert(in_array('marketplace.store_created', $logs, true) && in_array('marketplace.order_placed', $logs, true) && in_array('marketplace.store_restored', $logs, true), 'Step 06 actions recorded in platform_audit_logs');

if ($dbPath !== null) {
    @unlink($dbPath);
}
echo "SUMMARY: PASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
