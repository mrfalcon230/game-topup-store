<?php

namespace App\Services;

use App\Models\NotificationAttempt;
use App\Models\TelegramSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Talks to the shop's own Telegram bot.
 *
 * Nothing here can break a sale: every call is wrapped, a failure is recorded
 * and swallowed, and the caller is never made to wait on Telegram. The panel
 * shows the last twenty attempts so a silent bot is a visible problem, not a
 * mystery.
 */
class TelegramService
{
    private const API = 'https://api.telegram.org/bot';

    public function send(string $type, string $title, string $body = ''): bool
    {
        $settings = TelegramSetting::current();

        if (! $settings->allows($type)) {
            return false;
        }

        $text = '*'.$title.'*'.($body === '' ? '' : "\n".$body);

        return $this->deliver($settings, $text, $type, $title);
    }

    /** The "Test" button in the panel: a message that says it is a test. */
    public function test(TelegramSetting $settings): bool
    {
        return $this->deliver($settings, 'اختبار من لوحة التحكم — البوت يعمل ✓', 'test', 'اختبار الاتصال');
    }

    public function setWebhook(TelegramSetting $settings, string $url): bool
    {
        try {
            $response = Http::timeout(8)->post($this->endpoint($settings, 'setWebhook'), ['url' => $url]);

            return (bool) $response->json('ok');
        } catch (Throwable $e) {
            Log::warning('telegram setWebhook failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    public function deleteWebhook(TelegramSetting $settings): bool
    {
        try {
            $response = Http::timeout(8)->post($this->endpoint($settings, 'deleteWebhook'));

            return (bool) $response->json('ok');
        } catch (Throwable $e) {
            Log::warning('telegram deleteWebhook failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    private function deliver(TelegramSetting $settings, string $text, string $type, string $title): bool
    {
        $ok = false;
        $error = null;

        try {
            $response = Http::timeout(8)->post($this->endpoint($settings, 'sendMessage'), [
                'chat_id' => (string) $settings->chat_id,
                'text' => $text,
                'parse_mode' => 'Markdown',
                'disable_web_page_preview' => true,
            ]);

            $ok = (bool) $response->json('ok');

            if (! $ok) {
                $error = (string) ($response->json('description') ?? 'HTTP '.$response->status());
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
            Log::warning('telegram send failed', ['type' => $type, 'error' => $error]);
        }

        NotificationAttempt::create([
            'type' => $type,
            'title' => mb_substr($title, 0, 160),
            'ok' => $ok,
            'error' => $error === null ? null : mb_substr($error, 0, 300),
            'created_at' => now(),
        ]);

        // Keep the table small: it is a debugging window, not an archive.
        NotificationAttempt::query()
            ->orderByDesc('id')
            ->skip(20)
            ->take(200)
            ->pluck('id')
            ->whenNotEmpty(fn ($ids) => NotificationAttempt::query()->whereIn('id', $ids)->delete());

        return $ok;
    }

    private function endpoint(TelegramSetting $settings, string $method): string
    {
        return self::API.$settings->bot_token.'/'.$method;
    }
}
