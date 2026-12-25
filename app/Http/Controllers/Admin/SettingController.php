<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\CurrencyRate;
use App\Models\PaymentGatewaySetting;
use App\Models\Setting;
use App\Payments\PaymentGatewayManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SettingController extends Controller
{
    public function edit(PaymentGatewayManager $gateways): View
    {
        $stored = PaymentGatewaySetting::query()->get()->keyBy('key');
        $rows = [];

        foreach (array_keys(config('payments.gateways', [])) as $key) {
            $driver = $gateways->driver($key);
            $setting = $stored->get($key);

            $rows[] = [
                'key' => $key,
                'label' => $driver->label(),
                'enabled' => (bool) ($setting?->enabled),
                'configured' => $driver->isConfigured(),
            ];
        }

        return view('admin.settings.edit', [
            'themes' => config('themes.available', []),
            'settings' => [
                'store_name' => Setting::get('store_name', 'توب أب'),
                'support_email' => Setting::get('support_email', ''),
                'low_stock_threshold' => Setting::get('low_stock_threshold', '5'),
                'delivery_note' => Setting::get('delivery_note', 'التسليم فوري بعد تأكيد الدفع.'),
                'default_currency' => Setting::get('default_currency', 'EGP'),
                'maintenance_mode' => Setting::get('maintenance_mode', '0'),
                'maintenance_message' => Setting::get('maintenance_message', 'بنعمل صيانة سريعة، بنرجع بعد شوية.'),
                'terms_note' => Setting::get('terms_note', ''),
                'privacy_note' => Setting::get('privacy_note', ''),
                'theme' => Setting::get('theme', (string) config('themes.default', 'classic')),
            ],
            'gateways' => $rows,
            'currencies' => Currency::cases(),
        ]);
    }

    /**
     * Re-express every rate against the new base, the same way the currencies
     * screen does it: the numbers on the storefront keep meaning the same thing.
     */
    private function moveBaseCurrency(string $code): void
    {
        $row = CurrencyRate::query()->where('code', $code)->first();

        if ($row === null || $row->is_base) {
            return;
        }

        $factor = (float) ($row->rate ?: 1);

        foreach (CurrencyRate::query()->get() as $other) {
            $other->forceFill(['rate' => (float) $other->rate / $factor, 'is_base' => false])->save();
        }

        $row->forceFill(['rate' => 1, 'is_base' => true, 'enabled' => true])->save();

        Cache::forget('currency-rates');
    }

    /**
     * A theme on trial, on the real pages: the two iframes below load the shop
     * with ?theme= and nothing else changes.
     */
    public function preview(string $theme): View
    {
        $themes = config('themes.available', []);

        abort_unless(array_key_exists($theme, $themes), 404);

        return view('admin.settings.theme-preview', [
            'theme' => $theme,
            'label' => __('admin.settings.theme_'.$theme),
            'themes' => $themes,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'store_name' => ['required', 'string', 'max:80'],
            'support_email' => ['nullable', 'email', 'max:120'],
            'low_stock_threshold' => ['required', 'integer', 'min:1', 'max:50'],
            'delivery_note' => ['nullable', 'string', 'max:200'],
            'default_currency' => ['nullable', 'string', 'in:'.implode(',', array_column(Currency::cases(), 'value'))],
            'maintenance_mode' => ['nullable', 'boolean'],
            'maintenance_message' => ['nullable', 'string', 'max:200'],
            'terms_note' => ['nullable', 'string', 'max:2000'],
            'privacy_note' => ['nullable', 'string', 'max:2000'],
            'theme' => ['nullable', 'string', 'in:'.implode(',', array_keys(config('themes.available', [])))],
            'gateways' => ['nullable', 'array'],
            'gateways.*' => ['string'],
        ]);

        $known = array_keys(config('payments.gateways', []));

        // A request that does not mention gateways at all leaves them alone; the
        // settings screen always sends the field, even when every box is clear.
        $touchesGateways = $request->exists('gateways');

        if ($touchesGateways) {
            $wanted = array_intersect($known, array_keys($validated['gateways'] ?? []));

            // Switching every gateway off would leave a shop that cannot take
            // money, so the screen refuses that instead of silently saving it.
            if ($known !== [] && $wanted === []) {
                return back()->withInput()->withErrors([
                    'gateways' => 'لازم تسيب بوابة دفع واحدة على الأقل مفعّلة، وإلا المتجر مش هيقدر يستلم فلوس.',
                ]);
            }
        }

        $values = [
            'store_name' => $validated['store_name'],
            'support_email' => $validated['support_email'] ?? '',
            'low_stock_threshold' => (string) $validated['low_stock_threshold'],
            'delivery_note' => $validated['delivery_note'] ?? '',
            'default_currency' => $validated['default_currency'] ?? Setting::get('default_currency', 'EGP'),
            'maintenance_mode' => $request->boolean('maintenance_mode') ? '1' : '0',
            'maintenance_message' => $validated['maintenance_message'] ?? '',
            'terms_note' => $validated['terms_note'] ?? '',
            'privacy_note' => $validated['privacy_note'] ?? '',
            'theme' => $validated['theme'] ?? (string) Setting::get('theme', config('themes.default', 'classic')),
        ];

        foreach ($values as $key => $value) {
            Setting::put($key, (string) $value);
        }

        // The base currency is what the prices are stored and converted in, so
        // the field on this screen has to move it, not just record a wish.
        $this->moveBaseCurrency($values['default_currency']);

        if ($touchesGateways) {
            foreach ($known as $key) {
                $setting = PaymentGatewaySetting::query()->firstOrNew(['key' => $key]);
                $setting->enabled = in_array($key, $wanted, true);
                $setting->save();
            }
        }

        return back()->with('status', 'اتحفظت الإعدادات.');
    }
}
