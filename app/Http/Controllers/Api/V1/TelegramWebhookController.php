<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TelegramSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Where Telegram sends the bot's updates.
 *
 * The shop's bot only sends: nothing here acts on a message. The endpoint
 * exists so the webhook can be registered and so a mis-sent update is answered
 * with a 200 instead of retrying for hours. A request that does not carry the
 * bot's own secret token is ignored.
 */
final class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $settings = TelegramSetting::current();

        if (! $settings->isConfigured()) {
            return response()->json(['ok' => true]);
        }

        $expected = hash('sha256', (string) $settings->bot_token);
        $given = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if (! hash_equals($expected, $given)) {
            Log::warning('telegram webhook rejected: wrong secret token');

            return response()->json(['ok' => false], 403);
        }

        return response()->json(['ok' => true]);
    }
}
