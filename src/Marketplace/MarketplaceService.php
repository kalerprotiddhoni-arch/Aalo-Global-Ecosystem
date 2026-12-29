<?php
declare(strict_types=1);

namespace App\Marketplace;

require_once dirname(__DIR__) . '/Support/AuditLogger.php';
require_once dirname(__DIR__) . '/Support/ErrorHandler.php';

use App\Social\SocialAuthorization;
use App\Support\AuditLogger;
use App\Support\RateLimiter;
use App\Support\Validator;
use PDO;
use RuntimeException;

final class MarketplaceService
{
    private const CURRENCIES = ['USD', 'BDT', 'EUR', 'GBP'];
    private const ORDER_STATUSES = ['pending', 'confirmed', 'shipped', 'delivered', 'cancelled', 'refunded'];

    private AuditLogger $audit;
    private string $correlationId = '';
    private string $clientIp = '127.0.0.1';

    public function __construct(
        private PDO $pdo,
        private SocialAuthorization $auth,
        private RateLimiter $limiter,
        ?AuditLogger $audit = null
    ) {
        $this->audit = $audit ?? new AuditLogger($pdo);
    }

    public function setRequestContext(string $correlationId, string $ip): void
    {
        $this->correlationId = $correlationId;
        $this->clientIp = $ip;
    }

    public function createStore(int $userId, array $in): array
    {
        if (!$this->limiter->allow("mp_store_create:{$userId}", 5, 3600)) {
            throw new RuntimeException('Store creation rate limit reached.', 429);
        }

        $name = trim((string)($in['name'] ?? ''));
        $description = mb_substr(trim((string)($in['description'] ?? '')), 0, 1500);
        $email = trim((string)($in['contact_email'] ?? ''));
        $country = strtoupper(substr(trim((string)($in['country_code'] ?? 'BD')), 0, 2) ?: 'BD');
        $currency = strtoupper(trim((string)($in['currency'] ?? 'USD')));
        $businessPageId = isset($in['business_page_id']) && (int)$in['business_page_id'] > 0 ? (int)$in['business_page_id'] : null;

        if ($name === '' || mb_strlen($name) > 100) {
            throw new RuntimeException('Store name must be 1 to 100 characters.', 422);
        }
        if ($email !== '' && !Validator::isValidEmail($email)) {
            throw new RuntimeException('Invalid contact email.', 422);
        }
        if (!in_array($currency, self::CURRENCIES, true)) {
            throw new RuntimeException('Unsupported currency.', 422);
        }
        if ($businessPageId !== null) {
            $bpSt = $this->pdo->prepare("SELECT 1 FROM business_page_members WHERE page_id = ? AND user_id = ? AND role IN ('owner','admin') AND status = 'active' LIMIT 1");
            $bpSt->execute([$businessPageId, $userId]);
            if (!$bpSt->fetchColumn()) {
                throw new RuntimeException('You must own or admin the linked business page.', 403);
            }
        }

        $rawSlug = trim((string)($in['slug'] ?? ''));
        $slug = strtolower(preg_replace('/[^a-z0-9-]+/i', '-', $rawSlug !== '' ? $rawSlug : $name) ?? '');
        $slug = trim($slug, '-');
        if ($slug === '' || strlen($slug) < 3) {
            $slug = 'store-' . bin2hex(random_bytes(3));
        }
        $slug = substr($slug, 0, 64);
        $chk = $this->pdo->prepare('SELECT id FROM seller_stores WHERE slug = ? LIMIT 1');
        $chk->execute([$slug]);
        if ($chk->fetchColumn()) {
            $slug = substr($slug, 0, 56) . '-' . bin2hex(random_bytes(3));
        }

        $this->pdo->prepare(
            "INSERT INTO seller_stores (owner_user_id, business_page_id, slug, name, description, contact_email, country_code, currency, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')"
        )->execute([$userId, $businessPageId, $slug, $name, $description, $email, $country, $currency]);
        $storeId = (int)$this->pdo->lastInsertId();

        $this->audit->record($userId, 'marketplace.store_created', 'seller_store', $storeId, ['slug' => $slug, 'currency' => $currency], $this->correlationId, $this->clientIp);
        return $this->getStoreBySlug($slug);
    }

    public function getStoreBySlug(string $slug): array
    {
        $st = $this->pdo->prepare("SELECT * FROM seller_stores WHERE slug = ? AND status = 'active' LIMIT 1");
        $st->execute([strtolower(trim($slug))]);
        $store = $st->fetch(PDO::FETCH_ASSOC);
        if (!$store) {
            throw new RuntimeException('Seller store not found.', 404);
        }
        $store['id'] = (int)$store['id'];
        $store['owner_user_id'] = (int)$store['owner_user_id'];
        return $store;
    }

    public function requireStoreOwner(int $storeId, int $userId): array
    {
        $st = $this->pdo->prepare("SELECT * FROM seller_stores WHERE id = ? AND status = 'active' LIMIT 1");
        $st->execute([$storeId]);
        $store = $st->fetch(PDO::FETCH_ASSOC);
        if (!$store) {
            throw new RuntimeException('Seller store not found.', 404);
        }
        if ((int)$store['owner_user_id'] !== $userId) {
            throw new RuntimeException('Only the store owner can perform this action.', 403);
        }
        return $store;
    }

    public function listStores(string $query = ''): array
    {
        $sql = "SELECT s.*,
                       (SELECT COUNT(*) FROM marketplace_products p WHERE p.store_id = s.id AND p.status = 'active' AND p.visibility = 'public' AND p.deleted_at IS NULL) AS product_count
                FROM seller_stores s
                WHERE s.status = 'active'";
        $params = [];
        if (trim($query) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($query));
            $like = '%' . $escaped . '%';
            $sql .= " AND (s.name LIKE ? ESCAPE '!' OR s.description LIKE ? ESCAPE '!')";
            $params[] = $like;
            $params[] = $like;
        }
        $sql .= ' ORDER BY product_count DESC, s.id DESC LIMIT 30';
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function archiveStore(int $actorId, int $storeId): array
    {
        $this->requireStoreOwner($storeId, $actorId);
        $this->pdo->prepare("UPDATE seller_stores SET status = 'archived', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$storeId]);
        $this->audit->record($actorId, 'marketplace.store_archived', 'seller_store', $storeId, [], $this->correlationId, $this->clientIp);
        return ['archived' => true, 'store_id' => $storeId];
    }

    public function restoreStore(int $actorId, int $storeId): array
    {
        $st = $this->pdo->prepare('SELECT * FROM seller_stores WHERE id = ? LIMIT 1');
        $st->execute([$storeId]);
        $store = $st->fetch(PDO::FETCH_ASSOC);
        if (!$store) {
            throw new RuntimeException('Seller store not found.', 404);
        }
        if ((int)$store['owner_user_id'] !== $actorId) {
            throw new RuntimeException('Only the store owner can restore this store.', 403);
        }
        $this->pdo->prepare("UPDATE seller_stores SET status = 'active', updated_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$storeId]);
        $this->audit->record($actorId, 'marketplace.store_restored', 'seller_store', $storeId, [], $this->correlationId, $this->clientIp);
        return $this->getStoreBySlug((string)$store['slug']);
    }

    public function createProduct(int $actorId, int $storeId, array $in, ?array $imageFile = null): array
    {
        $store = $this->requireStoreOwner($storeId, $actorId);
        if (!$this->limiter->allow("mp_prod_create:{$actorId}", 30, 600)) {
            throw new RuntimeException('Product creation rate limit reached.', 429);
        }

        $title = trim((string)($in['title'] ?? ''));
        $description = mb_substr(trim((string)($in['description'] ?? '')), 0, 3000);
        $category = mb_substr(trim((string)($in['category'] ?? 'general')), 0, 64) ?: 'general';
        $priceCents = isset($in['price_cents']) ? (int)$in['price_cents'] : (int)round((float)($in['price'] ?? 0) * 100);
        $stockQty = max(0, (int)($in['stock_qty'] ?? 0));
        $visIn = (string)($in['visibility'] ?? 'public');
        $visibility = in_array($visIn, ['public', 'unlisted'], true) ? $visIn : 'public';

        if ($title === '' || mb_strlen($title) > 140) {
            throw new RuntimeException('Product title must be 1 to 140 characters.', 422);
        }
        if ($priceCents <= 0) {
            throw new RuntimeException('Price must be greater than zero.', 422);
        }

        $imagePath = '';
        if ($imageFile && ($imageFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $imagePath = $this->storeProductImage($imageFile, $storeId);
        }

        $slugBase = strtolower(preg_replace('/[^a-z0-9-]+/i', '-', $title) ?? '');
        $slugBase = trim($slugBase, '-') ?: 'item';
        $slug = substr($slugBase, 0, 50) . '-' . bin2hex(random_bytes(3));

        $this->pdo->prepare(
            "INSERT INTO marketplace_products (store_id, seller_user_id, slug, title, description, category, price_cents, currency, stock_qty, image_path, visibility, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')"
        )->execute([$storeId, $actorId, $slug, $title, $description, $category, $priceCents, (string)$store['currency'], $stockQty, $imagePath, $visibility]);
        $pid = (int)$this->pdo->lastInsertId();

        $this->audit->record($actorId, 'marketplace.product_created', 'marketplace_product', $pid, ['store_id' => $storeId, 'price_cents' => $priceCents], $this->correlationId, $this->clientIp);
        return $this->getProductById($pid, $actorId);
    }

    public function updateProduct(int $actorId, int $productId, array $in): array
    {
        $p = $this->getProductById($productId, $actorId);
        $this->requireStoreOwner((int)$p['store_id'], $actorId);

        $title = array_key_exists('title', $in) ? trim((string)$in['title']) : (string)$p['title'];
        $description = array_key_exists('description', $in) ? mb_substr(trim((string)$in['description']), 0, 3000) : (string)$p['description'];
        $category = array_key_exists('category', $in) ? (mb_substr(trim((string)$in['category']), 0, 64) ?: 'general') : (string)$p['category'];
        $priceCents = array_key_exists('price_cents', $in)
            ? (int)$in['price_cents']
            : (array_key_exists('price', $in) ? (int)round((float)$in['price'] * 100) : (int)$p['price_cents']);
        $stockQty = array_key_exists('stock_qty', $in) ? max(0, (int)$in['stock_qty']) : (int)$p['stock_qty'];
        $status = array_key_exists('status', $in) && in_array((string)$in['status'], ['active', 'paused', 'archived'], true)
            ? (string)$in['status']
            : (string)$p['status'];
        $visibility = array_key_exists('visibility', $in) && in_array((string)$in['visibility'], ['public', 'unlisted'], true)
            ? (string)$in['visibility']
            : (string)($p['visibility'] ?? 'public');

        if ($title === '' || mb_strlen($title) > 140 || $priceCents <= 0) {
            throw new RuntimeException('Invalid product title or price.', 422);
        }

        $this->pdo->prepare(
            'UPDATE marketplace_products SET title = ?, description = ?, category = ?, price_cents = ?, stock_qty = ?, visibility = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        )->execute([$title, $description, $category, $priceCents, $stockQty, $visibility, $status, $productId]);

        $this->audit->record($actorId, 'marketplace.product_updated', 'marketplace_product', $productId, ['status' => $status, 'visibility' => $visibility, 'stock_qty' => $stockQty], $this->correlationId, $this->clientIp);
        return $this->getProductById($productId, $actorId);
    }

    public function listProducts(string $query = '', ?string $category = null, ?int $storeId = null): array
    {
        $sql = "SELECT p.*, s.slug AS store_slug, s.name AS store_name
                FROM marketplace_products p
                JOIN seller_stores s ON s.id = p.store_id
                WHERE p.status = 'active' AND p.visibility = 'public' AND p.deleted_at IS NULL AND s.status = 'active'";
        $params = [];
        if ($storeId !== null) {
            $sql .= ' AND p.store_id = ?';
            $params[] = $storeId;
        }
        if (trim($query) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($query));
            $like = '%' . $escaped . '%';
            $sql .= " AND (p.title LIKE ? ESCAPE '!' OR p.description LIKE ? ESCAPE '!' OR p.category LIKE ? ESCAPE '!')";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if ($category !== null && trim($category) !== '') {
            $sql .= ' AND p.category = ?';
            $params[] = trim($category);
        }
        $sql .= ' ORDER BY p.id DESC LIMIT 40';
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getProductById(int $productId, ?int $viewerId = null): array
    {
        $st = $this->pdo->prepare(
            "SELECT p.*, s.slug AS store_slug, s.name AS store_name, s.owner_user_id AS store_owner_id
             FROM marketplace_products p
             JOIN seller_stores s ON s.id = p.store_id
             WHERE p.id = ? AND p.deleted_at IS NULL AND s.status = 'active' LIMIT 1"
        );
        $st->execute([$productId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('Product not found.', 404);
        }
        if ($row['status'] !== 'active' && (int)$row['store_owner_id'] !== ($viewerId ?? 0)) {
            throw new RuntimeException('Product not found.', 404);
        }
        $row['id'] = (int)$row['id'];
        $row['store_id'] = (int)$row['store_id'];
        $row['price_cents'] = (int)$row['price_cents'];
        $row['stock_qty'] = (int)$row['stock_qty'];

        $rSt = $this->pdo->prepare(
            "SELECT r.*, COALESCE(up.display_name, up.username, 'Buyer') AS buyer_name
             FROM marketplace_reviews r
             LEFT JOIN user_profiles up ON up.user_id = r.buyer_user_id
             WHERE r.product_id = ? AND r.status = 'active'
             ORDER BY r.id DESC LIMIT 20"
        );
        $rSt->execute([$productId]);
        $row['reviews'] = $rSt->fetchAll(PDO::FETCH_ASSOC);
        return $row;
    }

    public function placeOrder(int $buyerId, int $productId, int $quantity, array $shipping): array
    {
        if (!$this->limiter->allow("mp_order:{$buyerId}", 20, 600)) {
            throw new RuntimeException('Order rate limit reached.', 429);
        }
        if ($quantity <= 0 || $quantity > 50) {
            throw new RuntimeException('Quantity must be between 1 and 50.', 422);
        }
        $shipName = trim((string)($shipping['shipping_name'] ?? ''));
        $shipAddr = mb_substr(trim((string)($shipping['shipping_address'] ?? '')), 0, 400);
        $notes = mb_substr(trim((string)($shipping['notes'] ?? '')), 0, 300);
        if ($shipName === '' || $shipAddr === '') {
            throw new RuntimeException('Shipping name and address are required.', 422);
        }

        $this->pdo->beginTransaction();
        try {
            $pSt = $this->pdo->prepare(
                "SELECT p.*, s.owner_user_id AS store_owner_id, s.slug AS store_slug
                 FROM marketplace_products p
                 JOIN seller_stores s ON s.id = p.store_id
                 WHERE p.id = ? AND p.status = 'active' AND p.deleted_at IS NULL AND s.status = 'active' LIMIT 1"
            );
            $pSt->execute([$productId]);
            $prod = $pSt->fetch(PDO::FETCH_ASSOC);
            if (!$prod) {
                throw new RuntimeException('Product is unavailable.', 404);
            }
            if ((int)$prod['store_owner_id'] === $buyerId) {
                throw new RuntimeException('Sellers cannot purchase their own product.', 422);
            }
            if ((int)$prod['stock_qty'] < $quantity) {
                throw new RuntimeException('Insufficient stock available.', 422);
            }

            $upd = $this->pdo->prepare('UPDATE marketplace_products SET stock_qty = stock_qty - ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND stock_qty >= ?');
            $upd->execute([$quantity, $productId, $quantity]);
            if ($upd->rowCount() === 0) {
                throw new RuntimeException('Insufficient stock available.', 422);
            }

            $unitPrice = (int)$prod['price_cents'];
            $lineTotal = $unitPrice * $quantity;
            $orderNo = 'ORD-' . strtoupper(bin2hex(random_bytes(4)));

            $this->pdo->prepare(
                "INSERT INTO marketplace_orders (order_number, buyer_user_id, store_id, total_cents, currency, status, shipping_name, shipping_address, notes)
                 VALUES (?, ?, ?, ?, ?, 'pending', ?, ?, ?)"
            )->execute([$orderNo, $buyerId, (int)$prod['store_id'], $lineTotal, (string)$prod['currency'], $shipName, $shipAddr, $notes]);
            $orderId = (int)$this->pdo->lastInsertId();

            $this->pdo->prepare(
                'INSERT INTO marketplace_order_items (order_id, product_id, title_snapshot, unit_price_cents, quantity, line_total_cents) VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$orderId, $productId, (string)$prod['title'], $unitPrice, $quantity, $lineTotal]);

            $this->pdo->commit();
            $this->audit->record($buyerId, 'marketplace.order_placed', 'marketplace_order', $orderId, ['order_number' => $orderNo, 'total_cents' => $lineTotal], $this->correlationId, $this->clientIp);
            $this->notify((int)$prod['store_owner_id'], 'New Order: ' . $orderNo, 'You received a new order for ' . $prod['title'] . '.', '/m/' . $prod['store_slug'] . '/dashboard');

            return $this->getOrderDetail($orderId, $buyerId);
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateOrderStatus(int $actorId, int $orderId, string $newStatus): array
    {
        if (!in_array($newStatus, self::ORDER_STATUSES, true)) {
            throw new RuntimeException('Invalid order status.', 422);
        }
        $st = $this->pdo->prepare(
            'SELECT o.*, s.owner_user_id AS store_owner_id FROM marketplace_orders o JOIN seller_stores s ON s.id = o.store_id WHERE o.id = ? LIMIT 1'
        );
        $st->execute([$orderId]);
        $order = $st->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            throw new RuntimeException('Order not found.', 404);
        }

        $isSeller = ((int)$order['store_owner_id'] === $actorId);
        $isBuyer = ((int)$order['buyer_user_id'] === $actorId);
        if (!$isSeller && !$isBuyer) {
            throw new RuntimeException('Order access denied.', 403);
        }
        if ($isBuyer && !$isSeller) {
            if ($newStatus !== 'cancelled' || $order['status'] !== 'pending') {
                throw new RuntimeException('Buyers can only cancel pending orders.', 403);
            }
        }

        $oldStatus = (string)$order['status'];
        $restoreStock = in_array($newStatus, ['cancelled', 'refunded'], true) && !in_array($oldStatus, ['cancelled', 'refunded'], true);

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE marketplace_orders SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                ->execute([$newStatus, $orderId]);
            if ($restoreStock) {
                $items = $this->pdo->prepare('SELECT product_id, quantity FROM marketplace_order_items WHERE order_id = ?');
                $items->execute([$orderId]);
                foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $it) {
                    $this->pdo->prepare('UPDATE marketplace_products SET stock_qty = stock_qty + ? WHERE id = ?')
                        ->execute([(int)$it['quantity'], (int)$it['product_id']]);
                }
            }
            $this->pdo->commit();
            $this->audit->record($actorId, 'marketplace.order_status_updated', 'marketplace_order', $orderId, ['old_status' => $oldStatus, 'new_status' => $newStatus], $this->correlationId, $this->clientIp);
            return ['order_id' => $orderId, 'status' => $newStatus];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getOrderDetail(int $orderId, int $viewerId): array
    {
        $st = $this->pdo->prepare(
            'SELECT o.*, s.name AS store_name, s.slug AS store_slug, s.owner_user_id AS store_owner_id
             FROM marketplace_orders o
             JOIN seller_stores s ON s.id = o.store_id
             WHERE o.id = ? LIMIT 1'
        );
        $st->execute([$orderId]);
        $order = $st->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            throw new RuntimeException('Order not found.', 404);
        }
        if ((int)$order['buyer_user_id'] !== $viewerId && (int)$order['store_owner_id'] !== $viewerId) {
            throw new RuntimeException('Order access denied.', 403);
        }
        $iSt = $this->pdo->prepare('SELECT * FROM marketplace_order_items WHERE order_id = ?');
        $iSt->execute([$orderId]);
        $order['items'] = $iSt->fetchAll(PDO::FETCH_ASSOC);
        return $order;
    }

    public function listBuyerOrders(int $buyerId): array
    {
        $st = $this->pdo->prepare(
            'SELECT o.*, s.name AS store_name, s.slug AS store_slug
             FROM marketplace_orders o
             JOIN seller_stores s ON s.id = o.store_id
             WHERE o.buyer_user_id = ?
             ORDER BY o.id DESC LIMIT 30'
        );
        $st->execute([$buyerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function submitReview(int $buyerId, int $productId, int $rating, string $comment): array
    {
        if ($rating < 1 || $rating > 5) {
            throw new RuntimeException('Rating must be between 1 and 5.', 422);
        }
        $chk = $this->pdo->prepare(
            "SELECT 1 FROM marketplace_orders o
             JOIN marketplace_order_items oi ON oi.order_id = o.id
             WHERE o.buyer_user_id = ? AND oi.product_id = ? AND o.status NOT IN ('cancelled','refunded') LIMIT 1"
        );
        $chk->execute([$buyerId, $productId]);
        if (!$chk->fetchColumn()) {
            throw new RuntimeException('Only verified buyers can review this product.', 403);
        }

        $this->pdo->prepare(
            "INSERT INTO marketplace_reviews (product_id, buyer_user_id, rating, comment, status) VALUES (?, ?, ?, ?, 'active')
             ON CONFLICT(product_id, buyer_user_id) DO UPDATE SET rating = excluded.rating, comment = excluded.comment"
        )->execute([$productId, $buyerId, $rating, mb_substr(trim($comment), 0, 1000)]);
        return ['reviewed' => true, 'rating' => $rating];
    }

    public function getSellerDashboard(int $actorId, int $storeId): array
    {
        $store = $this->requireStoreOwner($storeId, $actorId);
        $prodCount = (int)$this->pdo->query("SELECT COUNT(*) FROM marketplace_products WHERE store_id = {$storeId} AND status = 'active' AND deleted_at IS NULL")->fetchColumn();
        $lowStock = (int)$this->pdo->query("SELECT COUNT(*) FROM marketplace_products WHERE store_id = {$storeId} AND status = 'active' AND stock_qty <= 5 AND deleted_at IS NULL")->fetchColumn();
        $ordersCount = (int)$this->pdo->query("SELECT COUNT(*) FROM marketplace_orders WHERE store_id = {$storeId}")->fetchColumn();
        $revenueCents = (int)$this->pdo->query("SELECT COALESCE(SUM(total_cents), 0) FROM marketplace_orders WHERE store_id = {$storeId} AND status NOT IN ('cancelled','refunded')")->fetchColumn();

        $oSt = $this->pdo->prepare('SELECT * FROM marketplace_orders WHERE store_id = ? ORDER BY id DESC LIMIT 20');
        $oSt->execute([$storeId]);

        return [
            'store' => $store,
            'metrics' => [
                'active_products' => $prodCount,
                'low_stock_products' => $lowStock,
                'total_orders' => $ordersCount,
                'revenue_cents' => $revenueCents,
            ],
            'orders' => $oSt->fetchAll(PDO::FETCH_ASSOC),
            'products' => $this->listProducts('', null, $storeId),
        ];
    }

    private function storeProductImage(array $file, int $storeId): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            throw new RuntimeException('Product image upload failed.', 422);
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            throw new RuntimeException('Product image must be under 5 MB.', 422);
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file((string)$file['tmp_name']);
        $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extMap[$mime])) {
            throw new RuntimeException('Unsupported product image MIME type.', 422);
        }
        $dir = dirname(__DIR__, 2) . '/public/uploads/marketplace/' . $storeId;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $name = bin2hex(random_bytes(12)) . '.' . $extMap[$mime];
        $dest = $dir . '/' . $name;
        if (!@move_uploaded_file((string)$file['tmp_name'], $dest) && !@copy((string)$file['tmp_name'], $dest)) {
            throw new RuntimeException('Unable to store product image.', 500);
        }
        return '/uploads/marketplace/' . $storeId . '/' . $name;
    }

    private function notify(int $userId, string $title, string $message, string $actionUrl): void
    {
        $this->pdo->prepare(
            "INSERT INTO notifications (user_id, category, title, message, action_url) VALUES (?, 'social', ?, ?, ?)"
        )->execute([$userId, mb_substr($title, 0, 140), mb_substr($message, 0, 500), $actionUrl]);
    }
}
