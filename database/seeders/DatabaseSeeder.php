<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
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
        // Two containers can start at the same moment on a fresh deploy. One
        // takes the lock and seeds; the other waits and then finds the store
        // already built instead of creating a second catalogue.
        Cache::lock('store:seed', 120)->block(60, fn () => $this->seedOnce());
    }

    private function seedOnce(): void
    {
        $this->call(CurrencySeeder::class);

        // The owner's own sign-in comes from the environment, so a delivered
        // install never starts with an address nobody owns. The defaults are
        // for a local run only.
        $adminEmail = (string) config('app.admin_email', 'admin@example.com');

        // No password in the source. In production the owner sets ADMIN_PASSWORD;
        // anywhere else a random one is generated and printed once, so a seeded
        // install never ships with a password somebody read on GitHub.
        $adminPassword = (string) config('app.admin_password', '');

        if ($adminPassword === '') {
            if (app()->isProduction()) {
                throw new \RuntimeException('ADMIN_PASSWORD لازم يكون متعرّف قبل السيد في الإنتاج.');
            }

            $adminPassword = Str::password(20);
            $this->command?->warn('باسورد الأدمن المؤقت: '.$adminPassword.' — غيّره بعد أول دخول.');
        }

        $admin = User::create([
            'name' => 'مدير المتجر',
            'email' => $adminEmail,
            'password' => Hash::make($adminPassword),
        ]);
        $admin->forceFill(['role' => UserRole::Admin])->save();

        // The whole catalogue, cards included: fifteen platforms, 262 products.
        // Real data: a production shop needs it, so it is not behind the demo
        // guard below.
        $this->call(CatalogSeeder::class);

        // The four games sold by player ID. Separate seeder: these carry no
        // codes, so they are not part of the 262-card catalogue count.
        $this->call(PlayerIdCatalogSeeder::class);

        // A demo customer with a password that is printed in this repository,
        // and a paid order that would sit in the first real sales report: fine
        // on a laptop, wrong on a shop that takes money.
        if (! app()->isProduction()) {
            $customer = User::create([
                'name' => 'عميل تجريبي',
                'email' => (string) config('app.demo_customer_email', 'customer@example.com'),
                'password' => Hash::make('topup-demo-2026'),
            ]);
            $customer->forceFill(['role' => UserRole::Customer])->save();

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
        }

        // The shape of a transfer method, off by default: the owner edits it
        // into their own account instead of meeting an empty screen.
        $this->call(ManualPaymentSeeder::class);

        Setting::put('store_name', 'توب أب');
        Setting::put('support_email', '');
        Setting::put('low_stock_threshold', '5');

        if (! app()->isProduction()) {
            $this->call(DemoOrdersSeeder::class);
        }

        $this->command?->info("Seeded {$admin->email} (admin) and {$customer->email} (demo customer)");
    }
}
