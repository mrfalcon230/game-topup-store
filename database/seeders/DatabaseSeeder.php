<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\ProductCodeStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A store a person can actually walk through, seeded without factories.
 *
 * The factories lean on faker, which is a dev dependency, so a production
 * install (composer install --no-dev) could not run the old seeder at all:
 * `php artisan migrate --seed` died on Database\Factories\fake(). Everything
 * below is written out, so seeding works on any install.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CurrencySeeder::class);

        // The owner's own sign-in comes from the environment, so a delivered
        // install never starts with an address nobody owns. The defaults are
        // for a local run only.
        $adminEmail = (string) env('ADMIN_EMAIL', 'admin@example.com');
        $adminPassword = (string) env('ADMIN_PASSWORD', 'topup-demo-2026');

        $admin = User::create([
            'name' => 'مدير المتجر',
            'email' => $adminEmail,
            'password' => Hash::make($adminPassword),
            'role' => UserRole::Admin,
        ]);

        $customer = User::create([
            'name' => 'عميل تجريبي',
            'email' => (string) env('DEMO_CUSTOMER_EMAIL', 'customer@example.com'),
            'password' => Hash::make('topup-demo-2026'),
            'role' => UserRole::Customer,
        ]);

        // The whole catalogue, cards included: fifteen platforms, 262 products.
        $this->call(CatalogSeeder::class);

        // One paid-but-not-yet-fulfilled order, so a fresh install has
        // something to look at (and to run the fulfillment job against).
        $product = Product::query()->where('platform', 'PlayStation')->orderBy('price_minor')->firstOrFail();

        $order = Order::create([
            'user_id' => $customer->id,
            'status' => OrderStatus::Paid,
            'currency' => Currency::EGP,
            'subtotal_minor' => $product->price_minor,
            'total_minor' => $product->price_minor,
            'paid_at' => now(),
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price_minor' => $product->price_minor,
            'quantity' => 1,
            'line_total_minor' => $product->price_minor,
        ]);

        Setting::put('store_name', 'توب أب');
        Setting::put('support_email', '');
        Setting::put('low_stock_threshold', '5');

        $this->call(DemoOrdersSeeder::class);

        $this->command?->info("Seeded {$admin->email} (admin) and {$customer->email} (demo customer)");
    }
}
