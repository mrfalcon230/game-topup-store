<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\BaseAmount;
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
            // One rule for the badge and the list: five codes or fewer. The
            // badge used to count "< 3" while the list showed "< 5", so it said
            // "2 products" above three rows.
            ->filter(fn (Product $product): bool => $product->available_codes_count <= 5)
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

            $byDay[$day] = ($byDay[$day] ?? 0) + BaseAmount::minor($order);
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
                'total' => BaseAmount::format($minor),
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

    /**
     * Revenue between two instants, in the store's base currency. The old
     * version summed `total_minor` straight from the table, which added dinars
     * to pounds and divided the result by 100 whatever the currency was.
     */
    private function revenueBetween(Carbon $from, ?Carbon $to = null): int
    {
        $query = Order::query()
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Fulfilled])
            ->where('paid_at', '>=', $from);

        if ($to !== null) {
            $query->where('paid_at', '<', $to);
        }

        return (int) $query
            ->get(['total_minor', 'currency', 'exchange_rate'])
            ->sum(fn (Order $order): int => BaseAmount::minor($order));
    }

    /**
     * How many orders sit in each status right now, in the order a shopkeeper
     * reads them: what needs money, what needs delivering, what is done.
     *
     * @return array<int, array{label: string, status: string, count: int, href: string}>
     */
    private function statusBreakdown(): array
    {
        $counts = Order::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $rows = [];

        foreach ([
            ['بانتظار الدفع', OrderStatus::Pending],
            ['مدفوع — مستني التسليم', OrderStatus::Paid],
            ['اتسلّم', OrderStatus::Fulfilled],
            ['ملغي', OrderStatus::Cancelled],
            ['مرتجع', OrderStatus::Refunded],
        ] as [$label, $status]) {
            $rows[] = [
                'label' => $label,
                'status' => $status->value,
                'count' => (int) ($counts[$status->value] ?? 0),
                'href' => route('admin.orders.index', ['status' => $status->value]),
            ];
        }

        return $rows;
    }

    /**
     * Seven daily totals ending today, for the sparkline in a stat card.
     *
     * @return array<int, int>
     */
    private function weekSeries(): array
    {
        $start = now()->subDays(6)->startOfDay();

        $orders = Order::query()
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Fulfilled])
            ->where('paid_at', '>=', $start)
            ->get(['paid_at', 'total_minor', 'currency', 'exchange_rate']);

        $byDay = [];
        foreach ($orders as $order) {
            $day = $order->paid_at?->toDateString();
            if ($day !== null) {
                $byDay[$day] = ($byDay[$day] ?? 0) + BaseAmount::minor($order);
            }
        }

        $series = [];
        for ($i = 0; $i < 7; $i++) {
            $series[] = $byDay[$start->copy()->addDays($i)->toDateString()] ?? 0;
        }

        return $series;
    }

    /**
     * Percentage change against the previous period, or null when there is no
     * previous figure to compare with (a brand new shop should not read +100%).
     */
    private function delta(int $now, int $before): ?int
    {
        if ($before === 0) {
            return $now === 0 ? 0 : null;
        }

        return (int) round(($now - $before) / $before * 100);
    }

    public function __invoke(): View
    {
        $today = now()->startOfDay();
        $monthStart = now()->startOfMonth();

        $base = BaseAmount::currency();
        $suffix = ' '.$base->symbol();

        $todayRevenue = $this->revenueBetween($today);
        $monthRevenue = $this->revenueBetween($monthStart);

        $lowStock = $this->lowStock();
        $lowCount = $lowStock->count();

        $paid = Order::query()->where('status', OrderStatus::Paid)->count();

        // Yesterday, for the delta under each number.
        $yesterdayStart = now()->subDay()->startOfDay();
        $yesterdayRevenue = $this->revenueBetween($yesterdayStart, $today);
        $yesterdayOrders = Order::query()
            ->where('created_at', '>=', $yesterdayStart)
            ->where('created_at', '<', $today)
            ->count();

        $todayOrders = Order::query()->where('created_at', '>=', $today)->count();
        $week = $this->weekSeries();

        return view('admin.dashboard', [
            'stats' => [
                [
                    'label' => 'مبيعات النهاردة',
                    'value' => BaseAmount::format($todayRevenue).$suffix,
                    'hint' => 'مقابل أمس '.BaseAmount::format($yesterdayRevenue).$suffix,
                    'delta' => $this->delta($todayRevenue, $yesterdayRevenue),
                    'spark' => $week,
                ],
                [
                    'label' => 'مبيعات الشهر',
                    'value' => BaseAmount::format($monthRevenue).$suffix,
                    'hint' => 'من أول '.now()->startOfMonth()->format('Y-m-d'),
                    'delta' => null,
                    'spark' => null,
                ],
                [
                    'label' => 'أوردرات النهاردة',
                    'value' => (string) $todayOrders,
                    'hint' => 'مقابل '.$yesterdayOrders.' أمس',
                    'delta' => $this->delta($todayOrders, $yesterdayOrders),
                    'spark' => null,
                ],
                [
                    'label' => 'مستني التسليم',
                    'value' => (string) $paid,
                    'hint' => $paid > 0 ? 'مدفوع ولم يُسلَّم' : 'مفيش حاجة مستنية',
                    'href' => route('admin.orders.index', ['status' => OrderStatus::Paid->value]),
                    'delta' => null,
                    'spark' => null,
                    'tone' => $paid > 0 ? 'text-warning-600' : null,
                ],
                [
                    'label' => 'رسايل جديدة',
                    'value' => (string) ContactMessage::query()->unanswered()->count(),
                    'hint' => 'من صفحة «تواصل معنا»',
                    'tone' => 'text-brand-700',
                    'href' => route('admin.messages.index', ['status' => 'new']),
                ],
            ],
            'statusBreakdown' => $this->statusBreakdown(),
            // Newest by id, not by created_at: several orders can share a second,
            // and a tie would shuffle the panel between two loads.
            'recentOrders' => Order::query()->with('user')->latest('id')->limit(5)->get(),
            'lowStock' => $lowStock->take(5),
            'lowStockCount' => $lowCount,
            'salesSeries' => $this->salesSeries(),
            'topProducts' => $this->topProducts(),
        ]);
    }
}
