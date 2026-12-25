<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGatewaySetting;
use App\Payments\PaymentGatewayManager;
use App\Payments\UnverifiedGateway;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaymentGatewayController extends Controller
{
    /**
     * Which credential fields each gateway needs. This is the form the seller
     * fills in; nothing here is a secret value.
     *
     * @var array<string, array<string, string>>
     */
    private const FIELDS = [
        'fakegateway' => ['secret' => 'Webhook secret'],
        'paymob' => ['api_key' => 'API key', 'integration_id' => 'Integration ID', 'iframe_id' => 'Iframe ID', 'hmac_secret' => 'HMAC secret'],
        'kashier' => ['mid' => 'Merchant ID', 'api_key' => 'Payment API key'],
        'stripe' => ['secret_key' => 'Secret key (sk_...)', 'webhook_secret' => 'Webhook signing secret (whsec_...)'],
        'nowpayments' => ['api_key' => 'API key', 'ipn_secret' => 'IPN secret'],
        'coinbase' => ['api_key' => 'API key', 'webhook_secret' => 'Webhook shared secret'],
        'btcpay' => ['host' => 'Server URL', 'store_id' => 'Store ID', 'api_key' => 'API key', 'webhook_secret' => 'Webhook secret'],
        'binancepay' => ['api_key' => 'API key', 'api_secret' => 'API secret', 'certificate_sn' => 'Certificate SN'],
        'tap' => ['secret_key' => 'Secret key', 'webhook_secret' => 'Webhook secret'],
        'fawry' => ['merchant_code' => 'Merchant code', 'security_key' => 'Security key'],
    ];

    public function index(PaymentGatewayManager $gateways): View
    {
        $settings = PaymentGatewaySetting::query()->get()->keyBy('key');
        $rows = [];

        foreach (array_keys(config('payments.gateways', [])) as $key) {
            $driver = $gateways->driver($key);

            $rows[] = [
                'key' => $key,
                'label' => $driver->label(),
                'fields' => self::FIELDS[$key] ?? [],
                'implemented' => ! $driver instanceof UnverifiedGateway,
                'setting' => $settings->get($key),
                'configured' => $driver->isConfigured(),
            ];
        }

        return view('admin.payments.index', ['rows' => $rows]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        $fields = array_keys(self::FIELDS[$key] ?? []);

        $validated = $request->validate(
            collect($fields)->mapWithKeys(fn (string $field) => ["credentials.{$field}" => ['nullable', 'string', 'max:255']])->all()
        );

        $setting = PaymentGatewaySetting::query()->firstOrNew(['key' => $key]);
        $existing = $setting->credentials ?? [];
        $incoming = array_filter($validated['credentials'] ?? [], fn ($value) => filled($value));

        // Blank fields keep the stored value, so the panel never has to echo a
        // secret back to the browser to let the seller save the form again.
        $setting->fill([
            'credentials' => array_merge($existing, $incoming),
            'enabled' => $request->boolean('enabled'),
            'status' => PaymentGatewaySetting::STATUS_UNTESTED,
            'last_error' => null,
        ])->save();

        return back()->with('status', 'تم حفظ مفاتيح '.$key.'. اضغط «اختبار الاتصال» قبل ما تظهر في الدفع.');
    }

    public function test(string $key, PaymentGatewayManager $gateways): RedirectResponse
    {
        $setting = PaymentGatewaySetting::query()->firstOrNew(['key' => $key]);

        try {
            $ok = $gateways->driver($key)->testConnection();

            $setting->fill([
                'status' => $ok ? PaymentGatewaySetting::STATUS_OK : PaymentGatewaySetting::STATUS_FAILED,
                'last_tested_at' => now(),
                'last_error' => $ok ? null : 'البوابة رفضت المفاتيح أو مش متاحة.',
            ])->save();

            return back()->with($ok ? 'status' : 'error', $ok
                ? 'الاتصال ناجح — البوابة ظهرت في الدفع.'
                : 'فشل الاتصال — راجع المفاتيح.');
        } catch (Throwable $e) {
            $setting->fill([
                'status' => PaymentGatewaySetting::STATUS_FAILED,
                'last_tested_at' => now(),
                'last_error' => 'فشل اختبار الاتصال — التفاصيل في سجل العمليات.',
            ])->save();

            Log::warning('gateway test failed', ['error' => $e->getMessage()]);

            return back()->with('error', 'فشل الاتصال بالبوابة. راجع المفاتيح، والتفاصيل في سجل العمليات.');
        }
    }
}
