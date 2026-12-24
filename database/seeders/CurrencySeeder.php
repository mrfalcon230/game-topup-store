<?php

namespace Database\Seeders;

use App\Enums\Currency;
use App\Models\CurrencyRate;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        foreach (Currency::cases() as $currency) {
            CurrencyRate::query()->updateOrCreate(
                ['code' => $currency->value],
                [
                    'rate' => $currency->seedRate(),
                    'enabled' => $currency !== Currency::EUR,
                    'is_base' => $currency === Currency::EGP,
                ],
            );
        }
    }
}
