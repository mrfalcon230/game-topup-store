<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\CurrencyService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    /**
     * Stock is counted in PHP rather than with HAVING, which SQLite refuses on
     * a non-aggregate query and which keeps the same SQL working on MySQL.
     *
     * @return Collection<int, Product>
     */
    private function lowStock(): Collection
    {
        return Product::query()
            ->active()
            ->withCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])
            ->get()
            ->filter(fn (Product $product): bool => $product->available_codes_count < 5)
            ->sortBy('available_codes_count')
            ->values();
    }

    /**
     * Fourteen days of revenue for the dashboard chart, oldest first. Each bar
     * carries the day number, its height as a percentage of the best day, and
     * the amount already formatted for display.
     *
     * @return array<int, array{label: string, percent: int, total: string}>
     */
    private function salesSeries(): array
    {
        $start = now()->subDays(13)->startOfDay();

        $orders = Order::query()
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Fulfilled])
            ->where('paid_at', '>=', $start)
            ->get(['paid_at', 'total_minor', 'exchange_rate', 'currency']);

        // Every order is converted back to the store's base currency, so a day
        // that sold in dinars and a day that sold in pounds compare fairly.
        $byDay = [];

        foreach ($orders as $order) {
            $day = $order->paid_at?->toDateString();

            if ($day === null) {
                continue;
            }

            $byDay[$day] = ($byDay[$day] ?? 0) + $this->baseMinor($order);
        }

        $series = [];

        for ($i = 0; $i < 14; $i++) {
            $date = $start->copy()->addDays($i);
            $series[$date->toDateString()] = $byDay[$date->toDateString()] ?? 0;
        }

        $peak = max(1, max($series));

        return collect($series)
            ->map(fn (int $minor, string $day): array => [
                'label' => (string) Carbon::parse($day)->day,
                'percent' => (int) round($minor / $peak * 100),
                'total' => $this->formatMinor($minor),
            ])
            ->values()
            ->all();
    }

    /**
     * The five products that sold most in the last thirty days.
     *
     * @return array<int, array{name: string, qty: int, percent: int}>
     */
    private function topProducts(): array
    {
        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.status', [OrderStatus::Paid, OrderStatus::Fulfilled])
            ->where('orders.paid_at', '>=', now()->subDays(29)->startOfDay())
            ->groupBy('order_items.product_name')
            ->selectRaw('order_items.product_name as name')
            ->selectRaw('sum(order_items.quantity) as qty')
            ->orderByDesc('qty')
            ->limit(5)
            ->get();

        $peak = max(1, (int) ($rows->first()->qty ?? 1));

        return $rows->map(fn ($row): array => [
            'name' => (string) $row->name,
            'qty' => (int) $row->qty,
            'percent' => (int) round($row->qty / $peak * 100),
        ])->all();
    }

    private function baseMinor(Order $order): int
    {
        $rate = (float) $order->exchange_rate;
        $base = app(CurrencyService::class)->base();

        if ($rate <= 0) {
            return (int) $order->total_minor;
        }

        // Convert through major units: the rate is base units per one unit of
        // the order's currency, and the two currencies may not share a decimal
        // count (KWD has three, EGP two).
        $major = $order->total_minor / (10 ** $order->currency->exponent());

        return (int) round($major / $rate * (10 ** $base->exponent()));
    }

    private function formatMinor(int $minor): string
    {
        $places = app(CurrencyService::class)->base()->exponent();
        $major = $minor / (10 ** $places);

        return $places === 2 && fmod($major, 1.0) === 0.0
            ? number_format($major, 0)
            : number_format($major, $places);
    }

    public function __invoke(): View
    {
        $today = now()->startOfDay();

        $revenue = Order::query()
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Fulfilled])
            ->where('paid_at', '>=', $today)
            ->sum('total_minor');

        $lowCount = $this->lowStock()->where('available_codes_count', '<', 3)->count();

        return view('admin.dashboard', [
            'stats' => [
                ['label' => 'أوردرات النهاردة', 'value' => (string) Order::query()->where('created_at', '>=', $today)->count(), 'hint' => 'من أول اليوم'],
                ['label' => 'إيراد النهاردة', 'value' => number_format($revenue / 100, 2).' ج.م', 'hint' => 'أوردرات مدفوعة', 'tone' => 'text-emerald-700'],
                ['label' => 'بانتظار التسليم', 'value' => (string) Order::query()->where('status', OrderStatus::Paid)->count(), 'hint' => 'مدفوع ولم يُسلَّم', 'tone' => 'text-amber-700'],
                ['label' => 'منتجات قربت تخلص', 'value' => (string) $lowCount, 'hint' => $lowCount > 0 ? 'أقل من ٣ أكواد' : 'المخزون كله تمام', 'tone' => $lowCount > 0 ? 'text-rose-700' : 'text-ink-500'],
                [
                    'label' => 'رسايل جديدة',
                    'value' => (string) ContactMessage::query()->unanswered()->count(),
                    'hint' => 'من صفحة «تواصل معنا»',
                    'tone' => 'text-brand-700',
                    'href' => route('admin.messages.index', ['status' => 'new']),
                ],
            ],
            'recentOrders' => Order::query()->with('user')->latest()->limit(6)->get(),
            'lowStock' => $this->lowStock()->take(5),
            'salesSeries' => $this->salesSeries(),
            'topProducts' => $this->topProducts(),
        ]);
    }
}
