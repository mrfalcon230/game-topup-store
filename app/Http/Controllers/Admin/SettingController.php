<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings.edit', [
            'settings' => [
                'store_name' => Setting::get('store_name', 'توب أب'),
                'support_email' => Setting::get('support_email', ''),
                'low_stock_threshold' => Setting::get('low_stock_threshold', '5'),
                'delivery_note' => Setting::get('delivery_note', 'التسليم فوري بعد تأكيد الدفع.'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'store_name' => ['required', 'string', 'max:80'],
            'support_email' => ['required', 'email', 'max:120'],
            'low_stock_threshold' => ['required', 'integer', 'min:1', 'max:50'],
            'delivery_note' => ['nullable', 'string', 'max:200'],
        ]);

        foreach ($validated as $key => $value) {
            Setting::put($key, (string) $value);
        }

        return back()->with('status', 'تم حفظ الإعدادات.');
    }
}
