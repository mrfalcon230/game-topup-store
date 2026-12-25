<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationAttempt;
use App\Models\TelegramSetting;
use App\Services\TelegramService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Notification settings: which bot sends, and which message types it sends.
 *
 * The token is write-only from the panel's point of view. A field left empty
 * keeps the stored value, and every render shows a mask instead of the secret.
 */
class NotificationSettingController extends Controller
{
    public function edit(): View
    {
        $settings = TelegramSetting::current();

        return view('admin.notifications.edit', [
            'settings' => $settings,
            'types' => TelegramSetting::TYPES,
            'selected' => (array) $settings->types,
            'attempts' => NotificationAttempt::query()->orderByDesc('id')->limit(20)->get(),
            'webhookUrl' => route('webhooks.telegram'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bot_token' => ['nullable', 'string', 'max:200'],
            'chat_id' => ['nullable', 'string', 'max:80'],
            'enabled' => ['nullable', 'boolean'],
            'types' => ['nullable', 'array'],
            'types.*' => ['string', 'in:'.implode(',', array_keys(TelegramSetting::TYPES))],
        ]);

        $settings = TelegramSetting::current();

        // An empty field means «keep what is stored»: the form never renders
        // the real value, so it cannot send it back.
        if (! empty($data['bot_token'])) {
            $settings->bot_token = $data['bot_token'];
        }

        if (! empty($data['chat_id'])) {
            $settings->chat_id = $data['chat_id'];
        }

        $settings->enabled = (bool) ($data['enabled'] ?? false);
        $settings->types = array_values($data['types'] ?? []);
        $settings->save();

        return redirect()->route('admin.notifications.edit')
            ->with('status', 'تم حفظ إعدادات الإشعارات.');
    }

    public function test(TelegramService $telegram): RedirectResponse
    {
        $settings = TelegramSetting::current();

        if (! $settings->isConfigured()) {
            return back()->with('error', 'أدخل رمز البوت ومعرّف المحادثة أولاً.');
        }

        $ok = $telegram->test($settings);

        $settings->forceFill([
            'status' => $ok ? 'ok' : 'failed',
            'last_tested_at' => now(),
            'last_error' => $ok ? null : 'تعذّر إرسال الرسالة التجريبية.',
        ])->save();

        return back()->with(
            $ok ? 'status' : 'error',
            $ok ? 'تم إرسال رسالة تجريبية إلى المحادثة.' : 'تعذّر إرسال الرسالة التجريبية. تحقّق من الرمز ومعرّف المحادثة.',
        );
    }

    public function registerWebhook(Request $request, TelegramService $telegram): RedirectResponse
    {
        $settings = TelegramSetting::current();

        if (! $settings->isConfigured()) {
            return back()->with('error', 'أدخل رمز البوت أولاً.');
        }

        $url = (string) $request->input('url', route('webhooks.telegram'));
        $ok = $telegram->setWebhook($settings, $url);

        return back()->with($ok ? 'status' : 'error', $ok ? 'تم تسجيل الـwebhook.' : 'تعذّر تسجيل الـwebhook.');
    }

    public function deleteWebhook(TelegramService $telegram): RedirectResponse
    {
        $settings = TelegramSetting::current();
        $ok = $telegram->deleteWebhook($settings);

        return back()->with($ok ? 'status' : 'error', $ok ? 'تم حذف الـwebhook.' : 'تعذّر حذف الـwebhook.');
    }
}
