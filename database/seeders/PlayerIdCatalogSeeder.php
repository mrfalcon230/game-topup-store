<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The four games that are topped up by the buyer's player ID.
 *
 * No codes are created for these: there is nothing to hand over. The order
 * waits for a person to top the account up, and the ID is what they work from.
 */
class PlayerIdCatalogSeeder extends Seeder
{
    /** @var array<string, array{label: string, platform: string, packs: array<int, array{0:string,1:int}>}> */
    private const GAMES = [
        'PUBG Mobile' => [
            'label' => 'ID اللاعب',
            'platform' => 'PUBG Mobile',
            'packs' => [['60 UC', 3500], ['325 UC', 15000], ['660 UC', 29000], ['1800 UC', 75000]],
        ],
        'Free Fire' => [
            'label' => 'ID اللاعب',
            'platform' => 'Free Fire',
            'packs' => [['110 جوهرة', 3000], ['341 جوهرة', 8500], ['720 جوهرة', 17000], ['1440 جوهرة', 33000]],
        ],
        'Call of Duty Mobile' => [
            'label' => 'ID اللاعب',
            'platform' => 'Call of Duty Mobile',
            'packs' => [['80 CP', 3500], ['420 CP', 16000], ['880 CP', 31000], ['2400 CP', 79000]],
        ],
        'Fortnite' => [
            'label' => 'اسم الحساب',
            'platform' => 'Fortnite',
            'packs' => [['1000 V-Bucks', 32000], ['2800 V-Bucks', 80000], ['5000 V-Bucks', 135000]],
        ],
    ];

    public function run(): void
    {
        $position = (int) Category::query()->max('sort_order') + 1;

        foreach (self::GAMES as $name => $game) {
            $category = Category::create([
                'name' => $name,
                'slug' => Str::slug($name),
                'position' => $position,
                'sort_order' => $position,
                'visible' => true,
            ]);
            $position++;

            foreach ($game['packs'] as $index => [$pack, $price]) {
                Product::create([
                    'category_id' => $category->id,
                    'sku' => Str::upper(Str::slug($name, '')).'-'.($index + 1),
                    // "Top-up 60 UC — PUBG Mobile": the product is a top-up, and
                    // the name says so. "Card" was the wrong word entirely.
                    'name' => 'شحن '.$pack.' — '.$name,
                    'platform' => $game['platform'],
                    'region' => 'EG',
                    'description' => $pack.' على '.$name.'، بتتضاف على حسابك بالـ'.$game['label']
                        .' اللي بتكتبه في السلة. بنراجع الـID قبل الشحن، ولو طلع غلط بنرجّع المبلغ كامل.',
                    'price_minor' => $price,
                    'currency' => Currency::EGP,
                    'is_active' => true,
                    'fulfillment_type' => 'player_id',
                    'player_id_min' => 6,
                    'player_id_max' => 15,
                    'player_id_label' => $game['label'],
                ]);
            }
        }
    }
}
