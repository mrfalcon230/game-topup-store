<?php

use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\Admin\AlertController;
use App\Http\Controllers\Api\V1\Admin\ApiKeyController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\SupplierController;
use App\Http\Controllers\Api\V1\Admin\SupportAdminController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Catalog\CatalogController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\Reseller\KeyController;
use App\Http\Controllers\Api\V1\Reseller\OrderController as ResellerOrderController;
use App\Http\Controllers\Api\V1\Reseller\WebhookController;
use App\Http\Controllers\Api\V1\StatsController;
use App\Http\Controllers\Api\V1\SupportTicketController;
use App\Http\Controllers\Api\V1\TelegramWebhookController;
use App\Http\Controllers\Api\V1\UploadController;
use App\Http\Middleware\EnsureIdempotencyKey;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {

    // Credentials endpoints are limited harder than the rest of the API.
    Route::middleware('throttle:auth')->group(function (): void {
        Route::post('auth/register', [AuthController::class, 'register']);
        Route::post('auth/login', [AuthController::class, 'login']);
    });

    // Public catalog.
    Route::middleware('throttle:api')->group(function (): void {
        Route::get('products', [ProductController::class, 'index']);
        Route::get('products/{product}', [ProductController::class, 'show']);

        // Public delivery stats: how much is in stock and what was delivered
        // recently, with nothing that identifies a buyer.
        Route::get('stats/deliveries', [StatsController::class, 'deliveries']);
    });

    // Called by the payment gateway, never by a user.
    // Telegram delivers the bot's updates here. The URL is registered with
    // Telegram from the admin notifications screen.
    Route::post('webhooks/telegram', TelegramWebhookController::class)
        ->name('webhooks.telegram');

    Route::post('webhooks/payments/{provider}', PaymentWebhookController::class)
        ->middleware('throttle:webhooks')
        ->name('webhooks.payments');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('auth/refresh', [AuthController::class, 'refresh']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('orders', [OrderController::class, 'index']);
        Route::post('orders', [OrderController::class, 'store'])
            ->middleware(EnsureIdempotencyKey::class);
        Route::get('orders/{order}', [OrderController::class, 'show']);
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel']);
        Route::post('orders/{order}/checkout', [OrderController::class, 'checkout']);

        // Support: a customer only ever sees their own tickets.
        Route::get('tickets', [SupportTicketController::class, 'index']);
        Route::post('tickets', [SupportTicketController::class, 'store']);
        Route::get('tickets/{ticket}', [SupportTicketController::class, 'show']);
        Route::post('tickets/{ticket}/messages', [SupportTicketController::class, 'reply']);
    });

    // Reseller API: authenticated by an API key, limited per key, scoped.
    Route::prefix('catalog')->middleware(['auth:api-key', 'throttle:api.key', 'scope:catalog:read'])->group(function (): void {
        Route::get('categories', [CatalogController::class, 'categories']);
        Route::get('products', [CatalogController::class, 'products']);
        Route::get('products/{product}', [CatalogController::class, 'product']);
        Route::get('stock', [CatalogController::class, 'stock'])->middleware('scope:stock:read');
        Route::get('prices', [CatalogController::class, 'prices'])->middleware('scope:prices:read');
        Route::get('changes', [CatalogController::class, 'changes'])->middleware('scope:catalog:read');
    });

    // Reseller account: balance, statement and orders paid from the balance.
    Route::prefix('reseller')->middleware(['auth:api-key', 'throttle:api.key'])->group(function (): void {
        Route::get('balance', [ResellerOrderController::class, 'balance'])->middleware('scope:orders:read');
        Route::get('transactions', [ResellerOrderController::class, 'transactions'])->middleware('scope:orders:read');
        Route::get('orders/{order}', [ResellerOrderController::class, 'show'])->middleware('scope:orders:read');

        Route::get('keys', [KeyController::class, 'index'])->middleware('scope:keys:manage');
        Route::post('keys', [KeyController::class, 'store'])->middleware('scope:keys:manage');
        Route::post('keys/{key}/rotate', [KeyController::class, 'rotate'])->middleware('scope:keys:manage');
        Route::delete('keys/{key}', [KeyController::class, 'destroy'])->middleware('scope:keys:manage');

        Route::post('orders', [ResellerOrderController::class, 'store'])->middleware([
            'scope:orders:write',
            EnsureIdempotencyKey::class,
        ]);
    });

    Route::prefix('reseller/webhooks')->middleware(['auth:api-key', 'throttle:api.key', 'scope:webhooks:manage'])->group(function (): void {
        Route::get('/', [WebhookController::class, 'index']);
        Route::post('/', [WebhookController::class, 'store']);
        Route::delete('{webhook}', [WebhookController::class, 'destroy']);
    });

    // Admin-only reporting.
    Route::middleware(['auth:sanctum', 'throttle:api', 'admin'])->group(function (): void {
        Route::get('admin/activity', [ActivityLogController::class, 'index']);
        Route::post('admin/uploads', [UploadController::class, 'store']);

        Route::get('admin/api-keys', [ApiKeyController::class, 'index']);
        Route::post('admin/api-keys', [ApiKeyController::class, 'store']);
        Route::delete('admin/api-keys/{apiKey}', [ApiKeyController::class, 'destroy']);

        Route::get('admin/suppliers', [SupplierController::class, 'index']);
        Route::post('admin/suppliers', [SupplierController::class, 'store']);
        Route::put('admin/suppliers/{supplier}', [SupplierController::class, 'update']);
        Route::put('admin/suppliers/{supplier}/mappings', [SupplierController::class, 'mappings']);
        Route::post('admin/suppliers/{supplier}/preview', [SupplierController::class, 'preview']);
        Route::post('admin/suppliers/{supplier}/sync', [SupplierController::class, 'syncNow']);

        Route::get('admin/alerts', [AlertController::class, 'index']);
        Route::post('admin/alerts/{alert}/read', [AlertController::class, 'markRead']);

        Route::get('admin/reports/sales', [ReportController::class, 'sales']);
        Route::get('admin/reports/products', [ReportController::class, 'products']);
        Route::get('admin/reports/conversion', [ReportController::class, 'conversion']);
        Route::get('admin/reports/sources', [ReportController::class, 'sources']);

        Route::get('admin/tickets', [SupportAdminController::class, 'index']);
        Route::get('admin/tickets/{ticket}', [SupportAdminController::class, 'show']);
        Route::post('admin/tickets/{ticket}/messages', [SupportAdminController::class, 'reply']);
        Route::post('admin/tickets/{ticket}/close', [SupportAdminController::class, 'close']);
    });

    // Catalog administration.
    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
        Route::post('products', [ProductController::class, 'store']);
        Route::patch('products/{product}', [ProductController::class, 'update']);
        Route::delete('products/{product}', [ProductController::class, 'destroy']);
    });
});
