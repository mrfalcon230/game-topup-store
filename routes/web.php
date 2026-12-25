<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Web;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Storefront
|--------------------------------------------------------------------------
*/

Route::middleware(['track.visit', 'catalog.cache'])->group(function (): void {
    Route::get('/', [Web\StoreController::class, 'index'])->name('store.index');
    Route::get('/products/{product}', [Web\StoreController::class, 'show'])->name('store.show');
});
// What a search engine asks for: the crawlable pages and the rules.
Route::get('/sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

Route::get('/cart', [Web\CartController::class, 'index'])->name('cart.index');

// The pages a buyer is entitled to read before paying, plus who we are.
Route::get('/about', [Web\PageController::class, 'show'])->defaults('page', 'about')->name('pages.about');
Route::get('/contact', [Web\ContactController::class, 'create'])->name('pages.contact');
Route::post('/contact', [Web\ContactController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('pages.contact.store');
Route::get('/refund-policy', [Web\PageController::class, 'show'])->defaults('page', 'refunds')->name('pages.refunds');
Route::get('/terms', [Web\PageController::class, 'show'])->defaults('page', 'terms')->name('pages.terms');
Route::get('/privacy', [Web\PageController::class, 'show'])->defaults('page', 'privacy')->name('pages.privacy');
Route::get('/faq', [Web\PageController::class, 'show'])->defaults('page', 'faq')->name('pages.faq');
Route::get('/security', [Web\PageController::class, 'show'])->defaults('page', 'security')->name('pages.security');

// RFC 9116. Generated from config instead of stored as a file: a static
// security.txt keeps pointing at whatever domain was typed the day it was
// written, and a dead contact address is worse than none.
Route::get('/.well-known/security.txt', Web\SecurityTxtController::class)->name('security.txt');

// Public order tracking: an order number and the contact it was placed with.
Route::get('/track', [Web\TrackController::class, 'show'])->name('track.show');
Route::post('/track', [Web\TrackController::class, 'lookup'])->middleware('throttle:auth')->name('track.lookup');
Route::post('/currency', [Web\CurrencyController::class, 'update'])->name('currency.update');

// عربي / English. A GET so it can also be a plain link when the script has not
// run, and a POST from the header switch.
Route::get('/language/{locale}', [Web\LocaleController::class, 'update'])->name('locale.update');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [Web\AuthController::class, 'showLogin'])->name('login');
    // Login throttles itself in the controller (five tries per address+email,
    // cleared on success), so a second route-level limit here would keep
    // counting after a correct password and lock out a shopper who typed it.
    Route::post('/login', [Web\AuthController::class, 'login'])->name('login.store');
    Route::get('/register', [Web\AuthController::class, 'showRegister'])->name('register');
    // Five an hour per address, with a message a person can act on. The
    // controller-level login throttle is untouched: it clears on success.
    Route::post('/register', [Web\AuthController::class, 'register'])
        ->middleware('throttle:register')
        ->name('register.store');

    // «نسيت الباسورد». Six an hour per address: the form sends mail, and mail
    // to a stranger is the cheapest way to get a domain blacklisted.
    Route::get('/forgot-password', [Web\PasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post('/forgot-password', [Web\PasswordResetController::class, 'sendLink'])
        ->middleware('throttle:6,60')
        ->name('password.email');
    Route::get('/reset-password/{token}', [Web\PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [Web\PasswordResetController::class, 'reset'])
        ->middleware('throttle:6,60')
        ->name('password.update');
});

Route::post('/logout', [Web\AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Second factor: the challenge step runs before the visitor is signed in.
Route::get('/two-factor/challenge', [Web\TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
Route::post('/two-factor/challenge', [Web\TwoFactorController::class, 'verify'])->name('two-factor.verify');

Route::middleware('auth')->prefix('account/security')->name('two-factor.')->group(function (): void {
    Route::post('enable', [Web\TwoFactorController::class, 'enable'])->name('enable');
    Route::post('confirm', [Web\TwoFactorController::class, 'confirm'])->name('confirm');
    Route::post('disable', [Web\TwoFactorController::class, 'disable'])->name('disable');
    Route::post('recovery-codes', [Web\TwoFactorController::class, 'regenerateRecoveryCodes'])->name('recovery-codes');
});

// Social sign-in. The controller answers 404 unless that provider's panel card
// is enabled and its connection test has passed.
Route::get('/auth/{provider}/redirect', [Web\SocialAuthController::class, 'redirect'])->name('social.redirect');
Route::get('/auth/{provider}/callback', [Web\SocialAuthController::class, 'callback'])->name('social.callback');

// The cart asks whether a player ID exists before the buyer reaches checkout.
// It is a read against someone else's provider, so it is capped per address.
Route::post('/player-id/verify', [Web\PlayerIdController::class, 'verify'])
    ->middleware('throttle:player-id')
    ->name('player-id.verify');

Route::middleware('auth')->group(function (): void {
    Route::get('/checkout', [Web\CheckoutController::class, 'show'])->name('checkout.show');
    Route::post('/checkout', [Web\CheckoutController::class, 'store'])->middleware('throttle:checkout')->name('checkout.store');
    Route::get('/orders/{order:reference}', [Web\OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order:reference}/receipt', [Web\ManualPaymentController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('orders.receipt');
    Route::post('/orders/{order:reference}/cancel', [Web\OrderController::class, 'cancel'])
        ->middleware('throttle:6,60')
        ->name('orders.cancel');
    Route::get('/account', [Web\AccountController::class, 'show'])->name('account.show');

    // «طلباتي» in the mobile bottom bar needs its own address: the order list
    // lives inside the account page, and a link to a page with an anchor is
    // not the same thing as a page.
    Route::get('/account/orders', fn () => redirect()->to(route('account.show').'#orders'))
        ->name('account.orders');
    Route::get('/account/wallet', [Web\AccountController::class, 'wallet'])->name('account.wallet');
    // Five an hour per address: a stolen session guessing at the current
    // password should not get unlimited tries.
    Route::post('/account/password', [Web\AccountController::class, 'updatePassword'])
        ->middleware('throttle:6,60')
        ->name('account.password');
    Route::post('/products/{product}/reviews', [Web\ReviewController::class, 'store'])->name('reviews.store');
});

/*
|--------------------------------------------------------------------------
| Admin
|--------------------------------------------------------------------------
*/

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function (): void {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');

    Route::get('products', [Admin\ProductController::class, 'index'])->name('products.index');
    Route::get('products/create', [Admin\ProductController::class, 'create'])->name('products.create');
    Route::post('products', [Admin\ProductController::class, 'store'])->name('products.store');
    Route::get('products/{product}/edit', [Admin\ProductController::class, 'edit'])->name('products.edit');
    Route::put('products/{product}', [Admin\ProductController::class, 'update'])->name('products.update');
    Route::delete('products/{product}', [Admin\ProductController::class, 'destroy'])->name('products.destroy');
    Route::post('products/{product}/restore', [Admin\ProductController::class, 'restore'])->name('products.restore');

    // The category tree. Two levels, an order, and a delete that refuses while
    // anything still hangs off the node.
    Route::get('categories', [Admin\CategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [Admin\CategoryController::class, 'store'])->name('categories.store');
    Route::post('categories/reorder', [Admin\CategoryController::class, 'reorder'])->name('categories.reorder');
    Route::put('categories/{category}', [Admin\CategoryController::class, 'update'])->name('categories.update');
    Route::delete('categories/{category}', [Admin\CategoryController::class, 'destroy'])->name('categories.destroy');

    Route::get('codes', [Admin\CodeController::class, 'index'])->name('codes.index');
    Route::post('codes', [Admin\CodeController::class, 'store'])->name('codes.store');
    Route::get('codes/export', [Admin\CodeController::class, 'export'])->name('codes.export');
    Route::post('codes/import', [Admin\CodeController::class, 'import'])->name('codes.import');

    // What visitors write on the contact form.
    Route::get('messages', [Admin\ContactMessageController::class, 'index'])->name('messages.index');
    Route::patch('messages/{message}', [Admin\ContactMessageController::class, 'update'])->name('messages.update');
    Route::delete('messages/{message}', [Admin\ContactMessageController::class, 'destroy'])->name('messages.destroy');

    Route::get('users', [Admin\UserController::class, 'index'])->name('users.index');
    Route::patch('users/{user}/role', [Admin\UserController::class, 'updateRole'])->name('users.role');

    Route::get('payments', [Admin\PaymentGatewayController::class, 'index'])->name('payments.index');
    Route::put('payments/{key}', [Admin\PaymentGatewayController::class, 'update'])->name('payments.update');
    Route::post('payments/{key}/test', [Admin\PaymentGatewayController::class, 'test'])->name('payments.test');

    Route::get('social', [Admin\SocialController::class, 'index'])->name('social.index');
    Route::put('social/{provider}', [Admin\SocialController::class, 'update'])->name('social.update');
    Route::post('social/{provider}/test', [Admin\SocialController::class, 'test'])->name('social.test');

    Route::get('currencies', [Admin\CurrencyController::class, 'index'])->name('currencies.index');
    Route::put('currencies/{code}', [Admin\CurrencyController::class, 'update'])->name('currencies.update');
    Route::post('currencies/refresh', [Admin\CurrencyController::class, 'refresh'])->name('currencies.refresh');

    Route::get('activity', [Admin\ActivityLogController::class, 'index'])->name('activity.index');

    Route::get('reviews', [Admin\ReviewController::class, 'index'])->name('reviews.index');
    Route::post('reviews/{review}/approve', [Admin\ReviewController::class, 'approve'])->name('reviews.approve');
    Route::post('reviews/{review}/reject', [Admin\ReviewController::class, 'reject'])->name('reviews.reject');

    Route::get('coupons', [Admin\DiscountCodeController::class, 'index'])->name('coupons.index');
    Route::post('coupons', [Admin\DiscountCodeController::class, 'store'])->name('coupons.store');
    Route::put('coupons/{coupon}', [Admin\DiscountCodeController::class, 'update'])->name('coupons.update');
    Route::post('coupons/{coupon}/toggle', [Admin\DiscountCodeController::class, 'toggle'])->name('coupons.toggle');

    Route::get('wallets', [Admin\WalletController::class, 'index'])->name('wallets.index');
    Route::post('wallets/{user}/adjust', [Admin\WalletController::class, 'adjust'])->name('wallets.adjust');

    Route::get('notifications', [Admin\NotificationSettingController::class, 'edit'])->name('notifications.edit');
    Route::put('notifications', [Admin\NotificationSettingController::class, 'update'])->name('notifications.update');
    Route::post('notifications/test', [Admin\NotificationSettingController::class, 'test'])->name('notifications.test');
    Route::post('notifications/webhook', [Admin\NotificationSettingController::class, 'registerWebhook'])->name('notifications.webhook');
    Route::delete('notifications/webhook', [Admin\NotificationSettingController::class, 'deleteWebhook'])->name('notifications.webhook.delete');


    Route::get('settings', [Admin\SettingController::class, 'edit'])->name('settings.edit');
    Route::get('settings/theme/{theme}', [Admin\SettingController::class, 'preview'])->name('settings.theme-preview');
    Route::put('settings', [Admin\SettingController::class, 'update'])->name('settings.update');

    Route::get('addons', [Admin\AddonController::class, 'index'])->name('addons.index');
    Route::post('addons', [Admin\AddonController::class, 'store'])->name('addons.store');
    Route::post('addons/{slug}/enable', [Admin\AddonController::class, 'enable'])->name('addons.enable');
    Route::post('addons/{slug}/disable', [Admin\AddonController::class, 'disable'])->name('addons.disable');
    Route::delete('addons/{slug}', [Admin\AddonController::class, 'destroy'])->name('addons.destroy');

    Route::get('orders', [Admin\OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order}', [Admin\OrderController::class, 'show'])->name('orders.show');
    Route::post('orders/{order}/items/{item}/verify-player', [Admin\OrderController::class, 'verifyPlayerId'])
        ->name('orders.items.verify-player');
    Route::post('orders/{order}/shipped', [Admin\OrderController::class, 'markShipped'])->name('orders.shipped');
    Route::post('orders/{order}/failed', [Admin\OrderController::class, 'markFailed'])->name('orders.failed');
    Route::post('orders/{order}/shipped', [Admin\OrderController::class, 'markShipped'])->name('orders.shipped');
    Route::post('orders/{order}/failed', [Admin\OrderController::class, 'markFailed'])->name('orders.failed');
    Route::post('orders/{order}/confirm', [Admin\OrderController::class, 'confirm'])->name('orders.confirm');
    Route::post('orders/{order}/cancel', [Admin\OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('orders/{order}/refund', [Admin\OrderController::class, 'refund'])->name('orders.refund');

    Route::get('manual-payments', [Admin\ManualPaymentController::class, 'index'])->name('manual-payments.index');
    Route::get('manual-payments/create', [Admin\ManualPaymentController::class, 'create'])->name('manual-payments.create');
    Route::post('manual-payments', [Admin\ManualPaymentController::class, 'store'])->name('manual-payments.store');
    Route::get('manual-payments/{method}/edit', [Admin\ManualPaymentController::class, 'edit'])->name('manual-payments.edit');
    Route::put('manual-payments/{method}', [Admin\ManualPaymentController::class, 'update'])->name('manual-payments.update');
    Route::delete('manual-payments/{method}', [Admin\ManualPaymentController::class, 'destroy'])->name('manual-payments.destroy');

    Route::get('receipts', [Admin\ReceiptController::class, 'index'])->name('receipts.index');
    Route::post('receipts/{receipt}/approve', [Admin\ReceiptController::class, 'approve'])->name('receipts.approve');
    Route::post('receipts/{receipt}/reject', [Admin\ReceiptController::class, 'reject'])->name('receipts.reject');
});

/*
 * What the load balancer asks. A controller, not a closure: route:cache cannot
 * serialise a Closure and the container boot runs route:cache.
 */
Route::get('/healthz', HealthController::class)
    ->withoutMiddleware(['web'])
    ->name('health');
