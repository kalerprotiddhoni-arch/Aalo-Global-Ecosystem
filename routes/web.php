<?php

use App\Http\Controllers\Step05BusinessController;
use App\Http\Controllers\Step06MarketplaceController;
use App\Http\Controllers\Step07JobsController;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

// Step 05 Business Pages & Organization Profiles (Laravel 13 Native Routing)
Route::match(['get', 'post'], '/pages', [Step05BusinessController::class, 'directory'])
    ->withoutMiddleware([VerifyCsrfToken::class]);

Route::get('/b/{slug}', [Step05BusinessController::class, 'show'])->where('slug', '[a-z0-9-]+');
Route::post('/b/{slug}/follow', [Step05BusinessController::class, 'follow'])->where('slug', '[a-z0-9-]+')->withoutMiddleware([VerifyCsrfToken::class]);
Route::post('/b/{slug}/unfollow', [Step05BusinessController::class, 'unfollow'])->where('slug', '[a-z0-9-]+')->withoutMiddleware([VerifyCsrfToken::class]);
Route::post('/b/{slug}/posts', [Step05BusinessController::class, 'createPost'])->where('slug', '[a-z0-9-]+')->withoutMiddleware([VerifyCsrfToken::class]);
Route::post('/b/{slug}/posts/{postId}/edit', [Step05BusinessController::class, 'editPost'])->where(['slug' => '[a-z0-9-]+', 'postId' => '[0-9]+'])->withoutMiddleware([VerifyCsrfToken::class]);
Route::post('/b/{slug}/posts/{postId}/moderate', [Step05BusinessController::class, 'moderatePost'])->where(['slug' => '[a-z0-9-]+', 'postId' => '[0-9]+'])->withoutMiddleware([VerifyCsrfToken::class]);
Route::get('/b/{slug}/dashboard', [Step05BusinessController::class, 'dashboard'])->where('slug', '[a-z0-9-]+');
Route::match(['get', 'post'], '/b/{slug}/team', [Step05BusinessController::class, 'team'])->where('slug', '[a-z0-9-]+')->withoutMiddleware([VerifyCsrfToken::class]);
Route::match(['get', 'post'], '/b/{slug}/settings', [Step05BusinessController::class, 'settings'])->where('slug', '[a-z0-9-]+')->withoutMiddleware([VerifyCsrfToken::class]);
Route::get('/admin/business-docs/{verifId}', [Step05BusinessController::class, 'downloadVerificationDoc'])->where('verifId', '[0-9]+');

// Step 05 API Routes through Laravel 13
Route::get('/api/v1/business-pages', [Step05BusinessController::class, 'apiList']);
Route::any('/api/v1/business-pages/{any?}', [Step05BusinessController::class, 'apiProtected'])->where('any', '.*')->withoutMiddleware([VerifyCsrfToken::class]);
Route::post('/api/v1/admin/business-verifications/{id}/review', [Step05BusinessController::class, 'apiProtected'])->where('id', '[0-9]+')->withoutMiddleware([VerifyCsrfToken::class]);

// Step 06 Marketplace & Seller Ecosystem (Laravel 13 Native Routing)
Route::match(['get', 'post'], '/marketplace', [Step06MarketplaceController::class, 'directory'])->withoutMiddleware([VerifyCsrfToken::class]);
Route::get('/m/{slug}', [Step06MarketplaceController::class, 'store'])->where('slug', '[a-z0-9-]+');
Route::post('/m/{slug}/products', [Step06MarketplaceController::class, 'createProduct'])->where('slug', '[a-z0-9-]+')->withoutMiddleware([VerifyCsrfToken::class]);
Route::get('/m/{slug}/p/{productId}', [Step06MarketplaceController::class, 'product'])->where(['slug' => '[a-z0-9-]+', 'productId' => '[0-9]+']);
Route::post('/m/{slug}/p/{productId}/order', [Step06MarketplaceController::class, 'placeOrder'])->where(['slug' => '[a-z0-9-]+', 'productId' => '[0-9]+'])->withoutMiddleware([VerifyCsrfToken::class]);
Route::post('/m/{slug}/p/{productId}/review', [Step06MarketplaceController::class, 'submitReview'])->where(['slug' => '[a-z0-9-]+', 'productId' => '[0-9]+'])->withoutMiddleware([VerifyCsrfToken::class]);
Route::match(['get', 'post'], '/m/{slug}/dashboard', [Step06MarketplaceController::class, 'dashboard'])->where('slug', '[a-z0-9-]+')->withoutMiddleware([VerifyCsrfToken::class]);
Route::match(['get', 'post'], '/orders', [Step06MarketplaceController::class, 'orders'])->withoutMiddleware([VerifyCsrfToken::class]);
Route::get('/api/v1/marketplace/products', [Step06MarketplaceController::class, 'apiList']);
Route::post('/api/v1/marketplace/stores', [Step06MarketplaceController::class, 'apiProtected'])->defaults('action', 'create_store')->withoutMiddleware([VerifyCsrfToken::class]);

// Step 07 Job Portal & Career Ecosystem (Laravel 13 Native Routing)
Route::match(['get', 'post'], '/jobs', [Step07JobsController::class, 'directory'])->withoutMiddleware([VerifyCsrfToken::class]);
Route::get('/jobs/{slug}', [Step07JobsController::class, 'show'])->where('slug', '[a-z0-9-]+');
Route::post('/jobs/{slug}/apply', [Step07JobsController::class, 'apply'])->where('slug', '[a-z0-9-]+')->withoutMiddleware([VerifyCsrfToken::class]);
Route::post('/jobs/{slug}/save', [Step07JobsController::class, 'toggleSave'])->where('slug', '[a-z0-9-]+')->withoutMiddleware([VerifyCsrfToken::class]);
Route::match(['get', 'post'], '/jobs/{slug}/applicants', [Step07JobsController::class, 'applicants'])->where('slug', '[a-z0-9-]+')->withoutMiddleware([VerifyCsrfToken::class]);
Route::match(['get', 'post'], '/applications', [Step07JobsController::class, 'myApplications'])->withoutMiddleware([VerifyCsrfToken::class]);
Route::get('/api/v1/jobs', [Step07JobsController::class, 'apiList']);
Route::post('/api/v1/jobs', [Step07JobsController::class, 'apiCreate'])->withoutMiddleware([VerifyCsrfToken::class]);

// Compatibility layer preserving all Phase 01 - Step 04 routes untouched
Route::any('/{any?}', function () {
    require base_path('public/legacy_app.php');
    exit;
})->where('any', '.*')->withoutMiddleware([VerifyCsrfToken::class]);
