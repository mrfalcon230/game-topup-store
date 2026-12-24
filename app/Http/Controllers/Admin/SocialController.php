<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SocialProvider;
use App\Services\SocialAuthService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SocialController extends Controller
{
    public function index(): View
    {
        $settings = SocialProvider::query()->get()->keyBy('provider');
        $rows = [];

        foreach (SocialProvider::PROVIDERS as $key => $label) {
            $rows[] = [
                'key' => $key,
                'label' => $label,
                'fields' => SocialProvider::FIELDS[$key] ?? [],
                'setting' => $settings->get($key),
                'redirect_uri' => route('social.callback', $key),
            ];
        }

        return view('admin.social', ['rows' => $rows]);
    }

    public function update(Request $request, string $provider): RedirectResponse
    {
        $fields = array_keys(SocialProvider::FIELDS[$provider] ?? []);

        $validated = $request->validate(
            collect($fields)->mapWithKeys(fn (string $field) => [
                "credentials.{$field}" => $field === 'private_key'
                    ? ['nullable', 'string', 'max:5000']
                    : ['nullable', 'string', 'max:255'],
            ])->all()
        );

        $setting = SocialProvider::query()->firstOrNew(['provider' => $provider]);
        $existing = $setting->credentials ?? [];
        $incoming = array_filter($validated['credentials'] ?? [], fn ($value) => filled($value));

        $setting->fill([
            'credentials' => array_merge($existing, $incoming),
            'enabled' => $request->boolean('enabled'),
            'status' => SocialProvider::STATUS_UNTESTED,
            'last_error' => null,
        ])->save();

        return back()->with('status', 'اتحفظت مفاتيح '.$setting->label().'. اضغط «اختبار الاتصال» — الزرار مش هيظهر للعميل قبل ما الاختبار ينجح.');
    }

    public function test(string $provider, SocialAuthService $social): RedirectResponse
    {
        $setting = SocialProvider::query()->where('provider', $provider)->firstOrFail();

        $result = $social->test($setting);

        $setting->forceFill([
            'status' => $result['ok'] ? SocialProvider::STATUS_OK : SocialProvider::STATUS_FAILED,
            'last_tested_at' => now(),
            'last_error' => $result['ok'] ? null : mb_substr($result['message'], 0, 250),
        ])->save();

        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }
}
