<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\ProductCodeStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CurrencySeeder::class);

        $admin = User::factory()->admin()->create([
            'name' => 'Catalog Admin',
            'email' => 'admin@topup.test',
        ]);

        $customer = User::factory()->create([
            'name' => 'Demo Customer',
            'email' => 'customer@topup.test',
        ]);

        $catalog = [
            ['sku' => 'PSN-EG-100', 'name' => 'PlayStation Store EG 100 EGP', 'platform' => 'PlayStation', 'price_minor' => 10000],
            ['sku' => 'PSN-EG-250', 'name' => 'PlayStation Store EG 250 EGP', 'platform' => 'PlayStation', 'price_minor' => 25000],
            ['sku' => 'XBOX-US-10', 'name' => 'Xbox Live US 10 USD', 'platform' => 'Xbox', 'price_minor' => 1000],
            ['sku' => 'STEAM-50', 'name' => 'Steam Wallet 50 EGP', 'platform' => 'Steam', 'price_minor' => 5000],
            ['sku' => 'GP-EG-60', 'name' => 'Google Play EG 60 EGP', 'platform' => 'Google Play', 'price_minor' => 6000],
            ['sku' => 'ITUNES-EG-100', 'name' => 'iTunes EG 100 EGP', 'platform' => 'Apple', 'price_minor' => 10000],
        ];

        $categories = collect(['PlayStation', 'Xbox', 'Steam', 'Google Play', 'Apple'])
            ->values()
            ->mapWithKeys(fn (string $name, int $index) => [
                $name => Category::create(['name' => $name, 'slug' => Str::slug($name), 'position' => $index]),
            ]);

        foreach ($catalog as $row) {
            $product = Product::create([
                'category_id' => $categories[$row['platform']]->id,
                ...$row,
                'region' => 'EG',
                'description' => 'Delivered instantly as a redeemable code.',
                'currency' => Currency::EGP,
                'is_active' => true,
            ]);

            foreach (range(1, 8) as $ignored) {
                ProductCode::create([
                    'product_id' => $product->id,
                    'code' => strtoupper(Str::random(4).'-'.Str::random(4).'-'.Str::random(4)),
                    'status' => ProductCodeStatus::Available,
                ]);
            }
        }

        // One paid-but-not-yet-fulfilled order, so a fresh install has
        // something to look at (and to run the fulfillment job against).
        $product = Product::query()->where('sku', 'PSN-EG-100')->firstOrFail();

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
        Setting::put('support_email', 'support@topup.test');
        Setting::put('low_stock_threshold', '5');

        $this->call(DemoOrdersSeeder::class);

        $this->command?->info("Seeded. Admin: {$admin->email} / customer: {$customer->email} (password: password)");
    }
}
