<?php

namespace App\Services;

use App\Enums\Currency;
use App\Exceptions\MissingExchangeRateException;
use App\Models\CurrencyRate;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turns every amount in the store into the currency the customer picked.
 *
 * Rates are stored once, as units of a currency per 1 unit of the base
 * currency, and are refreshed from a public FX feed on a schedule. Checkout
 * never calls the feed: it reads the stored rate, so a slow provider can never
 * block a sale.
 */
class CurrencyService
{
    public const SESSION_KEY = 'currency';

    private const CACHE_KEY = 'currency-rates';

    public function base(): Currency
    {
        $code = Cache::remember(self::CACHE_KEY, 300, function (): ?string {
            $row = CurrencyRate::query()->where('is_base', true)->first();

            return $row?->code->value;
        });

        return $code ? Currency::from($code) : Currency::EGP;
    }

    /**
     * The currency the visitor is shopping in: their pick if it is still on
     * sale, otherwise the store base.
     */
    public function current(): Currency
    {
        $code = session(self::SESSION_KEY);

        if (is_string($code)) {
            try {
                $picked = Currency::from($code);
            } catch (Throwable) {
                return $this->base();
            }

            if ($this->isEnabled($picked)) {
                return $picked;
            }
        }

        return $this->base();
    }

    public function setCurrent(Currency $currency): void
    {
        session([self::SESSION_KEY => $currency->value]);
    }

    public function rate(Currency $currency): float
    {
        if ($currency === $this->base()) {
            return 1.0;
        }

        $table = $this->rateTable();

        if (! array_key_exists($currency->value, $table)) {
            // A silent 1:1 fallback priced a $10 card at 10 EGP once the
            // dollar row was removed. No rate is a broken configuration, and a
            // broken configuration has to stop the sale, not undercharge it.
            throw MissingExchangeRateException::for($currency->value);
        }

        return (float) $table[$currency->value];
    }

    /**
     * The rate the store actually charges with: the stored market rate with
     * the owner's margin folded in. A percentage margin rides on the rate; a
     * flat margin is added to the converted amount instead, because a fixed
     * number of pounds has no meaning as a rate.
     *
     * @return array<string, float>
     */
    private function rateTable(): array
    {
        return Cache::remember(self::CACHE_KEY.'.map', 300, function (): array {
            $rows = CurrencyRate::query()->get();

            return $rows->mapWithKeys(function (CurrencyRate $row): array {
                $rate = (float) $row->rate;

                if ($row->margin_type === CurrencyRate::MARGIN_PERCENT) {
                    $rate *= 1 + ((float) $row->margin_value / 100);
                }

                return [$row->code->value => $rate];
            })->all();
        });
    }

    /**
     * Drop the cached rate table so a new rate or margin shows immediately.
     */
    public function forgetRates(): void
    {
        Cache::forget(self::CACHE_KEY.'.map');
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::CACHE_KEY.'.enabled');
        Cache::forget(self::CACHE_KEY.'.margins');
    }

    /**
     * @return array{type: string, value: float}
     */
    public function margin(Currency $currency): array
    {
        // Read once per request at most: a catalogue page converts every card
        // in every currency, and a query per card is an N+1 on the hot path.
        $margins = Cache::remember(self::CACHE_KEY.'.margins', 300, function (): array {
            return CurrencyRate::query()->get()->mapWithKeys(fn (CurrencyRate $row): array => [
                $row->code->value => [
                    'type' => $row->margin_type ?? CurrencyRate::MARGIN_NONE,
                    'value' => (float) ($row->margin_value ?? 0),
                ],
            ])->all();
        });

        return $margins[$currency->value] ?? ['type' => CurrencyRate::MARGIN_NONE, 'value' => 0.0];
    }

    public function isEnabled(Currency $currency): bool
    {
        foreach ($this->enabledRates() as $row) {
            if ($row->code === $currency) {
                return true;
            }
        }

        return false;
    }

    /**
     * The currencies on sale, in the order the store shows them.
     *
     * Cached: the catalogue converts every product into every one of them, and
     * a query per product was the other half of the API's N+1.
     *
     * @return array<int, CurrencyRate>
     */
    public function enabledRates(): array
    {
        return Cache::remember(self::CACHE_KEY.'.enabled', 300, function (): array {
            return CurrencyRate::query()
                ->where('enabled', true)
                ->orderByDesc('is_base')
                ->orderBy('code')
                ->get()
                ->all();
        });
    }

    /**
     * Convert an amount into another currency, rounding once at the end in the
     * target currency's own minor unit.
     */
    public function convert(Money $amount, ?Currency $target = null): Money
    {
        $target ??= $this->current();

        if ($amount->currency === $target) {
            return $amount;
        }

        $inBase = $amount->minor / (10 ** $amount->currency->exponent()) / $this->rate($amount->currency);
        $minor = (int) round($inBase * $this->rate($target) * (10 ** $target->exponent()));

        // A flat margin is charged on top, in the currency the customer sees.
        $margin = $this->margin($target);

        if ($margin['type'] === CurrencyRate::MARGIN_FIXED && $margin['value'] > 0) {
            $minor += (int) round($margin['value'] * (10 ** $target->exponent()));
        }

        return Money::of($minor, $target);
    }

    /**
     * Pull fresh rates from the FX feed. Returns how many currencies moved.
     *
     * @return array{ok: bool, message: string, updated: int}
     */
    public function refresh(): array
    {
        $base = $this->base();

        try {
            $response = Http::timeout(10)->get('https://open.er-api.com/v6/latest/'.$base->value);
        } catch (Throwable $e) {
            Log::warning('currency feed failed', ['error' => $e->getMessage()]);

            return ['ok' => false, 'message' => 'تعذّر الوصول إلى خدمة أسعار الصرف الآن. الأسعار القديمة سارية كما هي.', 'updated' => 0];
        }

        $rates = $response->json('rates');

        if (! $response->successful() || ! is_array($rates)) {
            return ['ok' => false, 'message' => 'أعادت خدمة أسعار الصرف ردًّا غير مفهوم.', 'updated' => 0];
        }

        $updated = 0;

        foreach (CurrencyRate::query()->get() as $row) {
            $code = $row->code->value;

            if ($row->is_base || ! isset($rates[$code])) {
                continue;
            }

            $rate = (string) $rates[$code];

            if ((string) $row->rate !== $rate) {
                $updated++;
            }

            $row->forceFill(['rate' => $rate, 'rates_updated_at' => now()])->save();
        }

        Cache::forget(self::CACHE_KEY.'.map');
        Cache::forget(self::CACHE_KEY);

        return ['ok' => true, 'message' => 'حُدّثت أسعار '.count($rates).' عملة من المصدر.', 'updated' => $updated];
    }

    /**
     * A JS-safe snapshot so the cart in the browser converts exactly the way
     * the server does.
     *
     * @return array<string, mixed>
     */
    public function jsConfig(): array
    {
        $current = $this->current();
        $base = $this->base();

        return [
            'code' => $current->value,
            'symbol' => $current->symbol(),
            'decimals' => $current->exponent(),
            'baseCode' => $base->value,
            'baseDecimals' => $base->exponent(),
            'rate' => $this->rate($current),
        ];
    }
}
