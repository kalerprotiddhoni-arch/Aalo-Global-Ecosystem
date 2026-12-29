<?php
declare(strict_types=1);

namespace App\Marketplace;

use App\Support\Security;

final class MarketplaceViews
{
    public static function money(int $cents, string $currency = 'USD'): string
    {
        return Security::e($currency) . ' ' . number_format($cents / 100, 2);
    }

    public static function renderDirectory(array $products, array $stores, string $query, ?array $user, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $prodCards = '';
        foreach ($products as $p) {
            $slug = Security::e((string)$p['store_slug']);
            $img = !empty($p['image_path']) ? '<img src="' . Security::e((string)$p['image_path']) . '" alt="" style="width:100%;height:150px;object-fit:cover;border-radius:8px;margin-bottom:8px;" loading="lazy">' : '';
            $prodCards .= '<a href="/m/' . $slug . '/p/' . (int)$p['id'] . '" class="card" style="display:block;text-decoration:none;color:inherit;">'
                . $img
                . '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:4px;"><strong>' . Security::e((string)$p['title']) . '</strong><span class="badge">' . self::money((int)$p['price_cents'], (string)$p['currency']) . '</span></div>'
                . '<div class="muted" style="font-size:.82rem;">' . Security::e((string)$p['store_name']) . ' &middot; ' . Security::e((string)$p['category']) . ' &middot; ' . (int)$p['stock_qty'] . ' in stock</div>'
                . '</a>';
        }
        if ($prodCards === '') {
            $prodCards = '<div class="card muted">No marketplace products listed yet. Open a seller store to list the first item!</div>';
        }

        $storeHtml = '';
        foreach ($stores as $s) {
            $storeHtml .= '<a class="btn" href="/m/' . Security::e((string)$s['slug']) . '">' . Security::e((string)$s['name']) . ' (' . (int)$s['product_count'] . ')</a> ';
        }

        $createHtml = $user ? '<form method="POST" action="/marketplace" class="card" style="display:flex;flex-direction:column;gap:10px;margin-bottom:18px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;"><h3 style="margin:0;">Open a Seller Storefront</h3><a class="btn" href="/orders">My Orders</a></div>'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;">'
            . '<input class="form-input" name="name" placeholder="Storefront name" required maxlength="100">'
            . '<select class="form-select" name="currency"><option value="USD">USD</option><option value="BDT">BDT</option><option value="EUR">EUR</option><option value="GBP">GBP</option></select>'
            . '</div>'
            . '<textarea class="form-textarea" name="description" placeholder="What do you sell?" style="min-height:60px;"></textarea>'
            . '<div><button class="btn btn-primary" type="submit">Create Seller Store</button></div></form>' : '';

        return '<div class="container" style="max-width:1040px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px;">'
            . '<div><h1 style="margin:0;">Alo Marketplace</h1><p class="muted" style="margin:4px 0 0;">Verified seller storefronts, products, and secure order management</p></div>'
            . '<form method="GET" action="/marketplace" style="display:flex;gap:8px;"><input class="form-input" name="q" value="' . Security::e($query) . '" placeholder="Search products..."><button class="btn" type="submit">Search</button></form>'
            . '</div>'
            . $flashHtml . $createHtml
            . ($storeHtml !== '' ? '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">' . $storeHtml . '</div>' : '')
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;">' . $prodCards . '</div></div>';
    }

    public static function renderStore(array $store, array $products, ?array $user, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $slug = Security::e((string)$store['slug']);
        $isOwner = $user && (int)$user['user_id'] === (int)$store['owner_user_id'];
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $addProduct = $isOwner ? '<form method="POST" action="/m/' . $slug . '/products" enctype="multipart/form-data" class="card" style="display:flex;flex-direction:column;gap:10px;margin-bottom:16px;">'
            . '<h3 style="margin:0;">Add Product</h3>'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;">'
            . '<input class="form-input" name="title" placeholder="Product title" required maxlength="140">'
            . '<input class="form-input" name="category" placeholder="Category" value="general" maxlength="64">'
            . '<input class="form-input" name="price" type="number" step="0.01" min="0.01" placeholder="Price" required>'
            . '<input class="form-input" name="stock_qty" type="number" min="0" value="10" placeholder="Stock" required>'
            . '</div>'
            . '<textarea class="form-textarea" name="description" placeholder="Product details..." style="min-height:60px;"></textarea>'
            . '<input class="form-input" type="file" name="image" accept="image/jpeg,image/png,image/webp">'
            . '<div><button class="btn btn-primary" type="submit">Publish Product</button></div></form>' : '';

        $cards = '';
        foreach ($products as $p) {
            $cards .= '<a href="/m/' . $slug . '/p/' . (int)$p['id'] . '" class="card" style="display:block;text-decoration:none;color:inherit;">'
                . '<div style="display:flex;justify-content:space-between;align-items:center;"><strong>' . Security::e((string)$p['title']) . '</strong><span class="badge">' . self::money((int)$p['price_cents'], (string)$p['currency']) . '</span></div>'
                . '<div class="muted" style="font-size:.82rem;margin-top:6px;">' . Security::e((string)$p['category']) . ' &middot; ' . (int)$p['stock_qty'] . ' in stock</div></a>';
        }
        if ($cards === '') {
            $cards = '<div class="card muted">No products in this store yet.</div>';
        }

        return '<div class="container" style="max-width:960px;margin:20px auto;padding:0 16px;">'
            . '<div class="card" style="margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">'
            . '<div><h1 style="margin:0;">' . Security::e((string)$store['name']) . '</h1><p class="muted" style="margin:4px 0 0;">' . Security::e((string)$store['description']) . ' (' . Security::e((string)$store['currency']) . ')</p></div>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap;">' . ($isOwner ? '<a class="btn btn-primary" href="/m/' . $slug . '/dashboard">Seller Dashboard</a>' : '') . '<a class="btn" href="/marketplace">Marketplace</a></div>'
            . '</div>'
            . $flashHtml . $addProduct
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;">' . $cards . '</div></div>';
    }

    public static function renderProduct(array $product, ?array $user, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $slug = Security::e((string)$product['store_slug']);
        $pid = (int)$product['id'];
        $isOwner = $user && (int)$user['user_id'] === (int)$product['store_owner_id'];
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $buyForm = ($user && !$isOwner && (int)$product['stock_qty'] > 0) ? '<form method="POST" action="/m/' . $slug . '/p/' . $pid . '/order" class="card" style="display:flex;flex-direction:column;gap:10px;margin-top:14px;">'
            . '<h3 style="margin:0;">Place Order</h3>'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<input class="form-input" name="quantity" type="number" min="1" max="' . (int)$product['stock_qty'] . '" value="1" required>'
            . '<input class="form-input" name="shipping_name" placeholder="Recipient full name" required maxlength="100">'
            . '<textarea class="form-textarea" name="shipping_address" placeholder="Shipping address" required style="min-height:60px;"></textarea>'
            . '<div><button class="btn btn-primary" type="submit">Buy Now</button></div></form>' : '';

        $revHtml = '';
        foreach ($product['reviews'] ?? [] as $r) {
            $revHtml .= '<div class="card" style="margin-top:8px;"><strong>' . Security::e((string)$r['buyer_name']) . '</strong> &middot; ' . (int)$r['rating'] . '/5<div style="margin-top:4px;">' . Security::e((string)$r['comment']) . '</div></div>';
        }

        $revForm = ($user && !$isOwner) ? '<form method="POST" action="/m/' . $slug . '/p/' . $pid . '/review" class="card" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<select class="form-select" name="rating" style="width:120px;"><option value="5">5 Stars</option><option value="4">4 Stars</option><option value="3">3 Stars</option><option value="2">2 Stars</option><option value="1">1 Star</option></select>'
            . '<input class="form-input" name="comment" placeholder="Verified buyer review..." style="flex:1;min-width:180px;">'
            . '<button class="btn" type="submit">Submit Review</button></form>' : '';

        return '<div class="container" style="max-width:860px;margin:20px auto;padding:0 16px;">'
            . '<div style="margin-bottom:12px;"><a class="btn" href="/m/' . $slug . '">&larr; Back to ' . Security::e((string)$product['store_name']) . '</a></div>'
            . $flashHtml
            . '<article class="card">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;"><h1 style="margin:0;">' . Security::e((string)$product['title']) . '</h1><span class="badge" style="font-size:1rem;">' . self::money((int)$product['price_cents'], (string)$product['currency']) . '</span></div>'
            . '<div class="muted" style="margin:6px 0 12px;">' . Security::e((string)$product['category']) . ' &middot; ' . (int)$product['stock_qty'] . ' available</div>'
            . '<div>' . nl2br(Security::e((string)$product['description'])) . '</div>'
            . '</article>'
            . $buyForm . $revForm . $revHtml . '</div>';
    }

    public static function renderDashboard(array $dash, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $s = $dash['store'];
        $m = $dash['metrics'];
        $slug = Security::e((string)$s['slug']);
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';

        $orderRows = '';
        foreach ($dash['orders'] as $o) {
            $oid = (int)$o['id'];
            $orderRows .= '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:8px 0;border-bottom:1px solid var(--color-border);">'
                . '<span><strong>' . Security::e((string)$o['order_number']) . '</strong> &middot; ' . self::money((int)$o['total_cents'], (string)$o['currency']) . ' <span class="badge">' . Security::e((string)$o['status']) . '</span></span>'
                . '<form method="POST" action="/m/' . $slug . '/dashboard" style="display:flex;gap:6px;">'
                . '<input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="order_id" value="' . $oid . '">'
                . '<button class="btn" name="status" value="confirmed" type="submit">Confirm</button>'
                . '<button class="btn" name="status" value="shipped" type="submit">Ship</button>'
                . '<button class="btn" name="status" value="delivered" type="submit">Deliver</button>'
                . '<button class="btn" name="status" value="cancelled" type="submit">Cancel</button></form></div>';
        }
        if ($orderRows === '') {
            $orderRows = '<div class="muted">No orders yet.</div>';
        }

        return '<div class="container" style="max-width:960px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;"><h1 style="margin:0;">Seller Dashboard: ' . Security::e((string)$s['name']) . '</h1><a class="btn" href="/m/' . $slug . '">Storefront</a></div>'
            . $flashHtml
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px;">'
            . '<div class="card"><div class="muted">Active Products</div><div style="font-size:1.5rem;font-weight:700;">' . (int)$m['active_products'] . '</div></div>'
            . '<div class="card"><div class="muted">Low Stock (&le;5)</div><div style="font-size:1.5rem;font-weight:700;">' . (int)$m['low_stock_products'] . '</div></div>'
            . '<div class="card"><div class="muted">Total Orders</div><div style="font-size:1.5rem;font-weight:700;">' . (int)$m['total_orders'] . '</div></div>'
            . '<div class="card"><div class="muted">Revenue</div><div style="font-size:1.5rem;font-weight:700;">' . self::money((int)$m['revenue_cents'], (string)$s['currency']) . '</div></div>'
            . '</div>'
            . '<div class="card"><h3 style="margin-top:0;">Incoming Orders</h3>' . $orderRows . '</div></div>';
    }

    public static function renderBuyerOrders(array $orders, ?string $flash = null): string
    {
        $csrf = Security::e(Security::csrfToken());
        $flashHtml = $flash ? '<div class="card" style="border-color:var(--color-primary);margin-bottom:14px;">' . Security::e($flash) . '</div>' : '';
        $rows = '';
        foreach ($orders as $o) {
            $cancelBtn = $o['status'] === 'pending'
                ? '<form method="POST" action="/orders" style="margin:0;"><input type="hidden" name="csrf_token" value="' . $csrf . '"><input type="hidden" name="order_id" value="' . (int)$o['id'] . '"><button class="btn" type="submit">Cancel Order</button></form>'
                : '';
            $rows .= '<div class="card" style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;">'
                . '<div><strong>' . Security::e((string)$o['order_number']) . '</strong> &middot; ' . Security::e((string)$o['store_name']) . ' &middot; ' . self::money((int)$o['total_cents'], (string)$o['currency']) . ' <span class="badge">' . Security::e((string)$o['status']) . '</span></div>'
                . $cancelBtn . '</div>';
        }
        if ($rows === '') {
            $rows = '<div class="card muted">You have not placed any orders yet.</div>';
        }
        return '<div class="container" style="max-width:860px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;"><h1 style="margin:0;">My Orders</h1><a class="btn" href="/marketplace">Browse Marketplace</a></div>'
            . $flashHtml . $rows . '</div>';
    }
}
