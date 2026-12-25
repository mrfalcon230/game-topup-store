<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Enums\ProductCodeStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductCode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The full catalogue: 262 cards across the ten brands we hold official artwork
 * for, each with a picture composed from that brand's own logo and eight codes
 * in stock.
 */
class CatalogSeeder extends Seeder
{
    public const TOTAL = 262;

    /** @var list<string> the brands we hold official artwork for, in store order */
    public const PLATFORMS = [
        'PlayStation',
        'Xbox',
        'Steam',
        'Google Play',
        'Apple',
        'Nintendo',
        'Roblox',
        'Spotify',
        'Netflix',
        'Valorant',
    ];

    private const AMOUNTS = [25, 50, 75, 100, 150, 200, 250, 300, 400, 500, 750, 1000, 1250, 1500, 1750, 2000, 2250, 2500, 2750, 3000, 3500, 4000, 4500, 5000, 5500, 6000];

    public function run(): void
    {
        $platforms = self::PLATFORMS;

        $rows = [];
        foreach ($platforms as $index => $platform) {
            $amounts = self::AMOUNTS;

            // two platforms carry one extra tier, to reach the round total
            if ($index < 2) {
                $amounts[] = 6500;
            }

            foreach ($amounts as $tier => $amount) {
                $rows[] = [$platform, $amount, $tier + 1];
            }
        }

        if (count($rows) !== self::TOTAL) {
            throw new \RuntimeException('The catalogue is '.count($rows).' products, expected '.self::TOTAL.'.');
        }

        $categories = collect($platforms)
            ->values()
            ->mapWithKeys(fn (string $name, int $index) => [
                $name => Category::create([
                    'name' => $name,
                    'slug' => Str::slug($name),
                    'position' => $index,
                    'sort_order' => $index,
                    'visible' => true,
                ]),
            ]);

        foreach ($rows as [$platform, $amount, $tier]) {
            $price = $amount * 100;
            $sku = Str::upper(Str::slug($platform, '')).'-EG-'.$amount.'-'.$tier;
            // The card the store shows is the shop's own render, chosen by the
            // product id in App\Support\StoreArt. Nothing is drawn or written
            // per product at seed time, so a price change never needs an image.
            $path = null;

            $product = Product::create([
                'category_id' => $categories[$platform]->id,
                'sku' => $sku,
                'name' => 'بطاقة '.$platform.' '.$amount.' دولار',
                'platform' => $platform,
                'region' => 'EG',
                'description' => 'كارت '.$platform.' بقيمة '.$amount.' جنيه مصري. بيتسلّم كود رقمي في صفحة الطلب '
                    .'بعد تأكيد الدفع، وتدخله في حسابك على '.$platform.' فيتحول لرصيد بنفس القيمة. '
                    .'صلاحية الكود ١٢ شهر، والضمان استرجاع كامل لو الكود مشتغلش.',
                'price_minor' => $price,
                'compare_at_price_minor' => $tier % 4 === 0 ? (int) round($price * 1.15) : null,
                'currency' => Currency::EGP,
                'image_path' => $path,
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
    }
}
