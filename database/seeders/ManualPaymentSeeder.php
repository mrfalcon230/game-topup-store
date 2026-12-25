<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

/**
 * One example transfer method, switched off. A new install has to show the
 * owner the shape of the screen; it must not show a shopper a wallet number
 * nobody owns.
 */
class ManualPaymentSeeder extends Seeder
{
    public function run(): void
    {
        if (PaymentMethod::query()->exists()) {
            return;
        }

        PaymentMethod::query()->create([
            'name' => 'تحويل بنكي',
            'account_number' => '0000 0000 0000 0000',
            'account_name' => 'اسم صاحب الحساب',
            'instructions' => 'حوّل المبلغ على الحساب ثم ارفع صورة التحويل مع رقم العملية.',
            'currency' => 'EGP',
            'min_amount_minor' => 1000,
            'max_amount_minor' => 1000000,
            'fee_type' => PaymentMethod::FEE_NONE,
            'fee_value' => 0,
            'sort' => 1,
            'is_active' => false,
        ]);
    }
}
