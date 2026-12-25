<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row: the bot this shop talks through.
 *
 * `bot_token` and `chat_id` are encrypted with APP_KEY, so a database dump does
 * not hand anyone a working bot. Nothing in the panel ever renders them back in
 * clear — the form shows a mask and a saved-but-empty field means "keep it".
 */
class TelegramSetting extends Model
{
    /** Every kind of message the shop can send. */
    public const TYPES = [
        'order_new' => 'أوردر جديد',
        'payment_confirmed' => 'دفع اتأكد',
        'topup_processing' => 'شحن قيد المعالجة',
        'topup_shipped' => 'شحن تم',
        'topup_failed' => 'شحن فشل',
        'refund' => 'استرجاع',
        'low_stock' => 'مخزون قرب يخلص',
        'receipt_waiting' => 'إيصال دفع مستني مراجعة',
    ];

    protected $fillable = [
        'bot_token', 'chat_id', 'enabled', 'types', 'status', 'last_tested_at', 'last_error',
    ];

    protected function casts(): array
    {
        return [
            'bot_token' => 'encrypted',
            'chat_id' => 'encrypted',
            'enabled' => 'boolean',
            'types' => 'array',
            'last_tested_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate([], ['status' => 'untested']);
    }

    /** «••••1a2b» — enough to tell two tokens apart, useless to anyone else. */
    public function maskedToken(): ?string
    {
        $token = (string) $this->bot_token;

        return $token === '' ? null : '••••'.substr($token, -4);
    }

    public function maskedChat(): ?string
    {
        $chat = (string) $this->chat_id;

        return $chat === '' ? null : '••••'.substr($chat, -4);
    }

    public function isConfigured(): bool
    {
        return (string) $this->bot_token !== '' && (string) $this->chat_id !== '';
    }

    /** The master switch: nothing goes out unless this is on and the type is on. */
    public function allows(string $type): bool
    {
        return $this->enabled
            && $this->isConfigured()
            && in_array($type, (array) $this->types, true);
    }
}
