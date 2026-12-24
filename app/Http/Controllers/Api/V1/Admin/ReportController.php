<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The numbers a shop owner asks for, as JSON so the panel can draw them.
 *
 * Revenue counts only orders that were actually paid (paid or fulfilled), and
 * every endpoint takes the same from/to window.
 */
class ReportController extends Controller
{
    private const PAID = [OrderStatus::Paid, OrderStatus::Fulfilled];

    public function sales(Request $request): JsonResponse
    {
        [$from, $to, $group] = $this->window($request);

        $rows = Order::query()
            ->whereIn('status', self::PAID)
            ->whereBetween('paid_at', [$from, $to])
            ->selectRaw($this->bucket($group).' as bucket')
            ->selectRaw('count(*) as orders')
            ->selectRaw('sum(total_minor) as revenue_minor')
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get();

        $revenue = (int) $rows->sum('revenue_minor');
        $orders = (int) $rows->sum('orders');

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'group' => $group,
            'currency' => 'EGP',
            'totals' => [
                'orders' => $orders,
                'revenue_minor' => $revenue,
                'average_order_minor' => $orders > 0 ? (int) round($revenue / $orders) : 0,
            ],
            'series' => $rows->map(fn ($row) => [
                'bucket' => $row->bucket,
                'orders' => (int) $row->orders,
                'revenue_minor' => (int) $row->revenue_minor,
            ])->all(),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        [$from, $to] = $this->window($request);

        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.status', self::PAID)
            ->whereBetween('orders.paid_at', [$from, $to])
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->selectRaw('order_items.product_id as product_id')
            ->selectRaw('order_items.product_name as product_name')
            ->selectRaw('sum(order_items.quantity) as units')
            ->selectRaw('sum(order_items.line_total_minor) as revenue_minor')
            ->orderByDesc('revenue_minor')
            ->limit(min((int) $request->query('limit', 10), 50))
            ->get();

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'products' => $rows->map(fn ($row) => [
                'product_id' => (int) $row->product_id,
                'name' => $row->product_name,
                'units' => (int) $row->units,
                'revenue_minor' => (int) $row->revenue_minor,
            ])->all(),
        ]);
    }

    public function conversion(Request $request): JsonResponse
    {
        [$from, $to, $group] = $this->window($request);

        $visits = Visit::query()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw($this->bucket($group, 'created_at').' as bucket')
            ->selectRaw('count(*) as visits')
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get()
            ->keyBy('bucket');

        $orders = Order::query()
            ->whereIn('status', self::PAID)
            ->whereBetween('paid_at', [$from, $to])
            ->selectRaw($this->bucket($group, 'paid_at').' as bucket')
            ->selectRaw('count(*) as orders')
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get()
            ->keyBy('bucket');

        $buckets = collect($visits->keys())->merge($orders->keys())->unique()->sort()->values();

        $series = $buckets->map(function ($bucket) use ($visits, $orders): array {
            $visitCount = (int) ($visits[$bucket]->visits ?? 0);
            $orderCount = (int) ($orders[$bucket]->orders ?? 0);

            return [
                'bucket' => $bucket,
                'visits' => $visitCount,
                'orders' => $orderCount,
                'conversion_rate' => $visitCount > 0 ? round($orderCount / $visitCount * 100, 2) : 0.0,
            ];
        });

        $totalVisits = (int) $series->sum('visits');
        $totalOrders = (int) $series->sum('orders');

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'group' => $group,
            'totals' => [
                'visits' => $totalVisits,
                'orders' => $totalOrders,
                'conversion_rate' => $totalVisits > 0 ? round($totalOrders / $totalVisits * 100, 2) : 0.0,
            ],
            'series' => $series->all(),
        ]);
    }

    public function sources(Request $request): JsonResponse
    {
        [$from, $to] = $this->window($request);

        $rows = Visit::query()
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('source')
            ->selectRaw('source, count(*) as visits')
            ->orderByDesc('visits')
            ->get();

        $total = (int) $rows->sum('visits');

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'sources' => $rows->map(fn ($row) => [
                'source' => $row->source,
                'visits' => (int) $row->visits,
                'share' => $total > 0 ? round($row->visits / $total * 100, 1) : 0.0,
            ])->all(),
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    /** A window longer than this would scan the whole history on every request. */
    private const MAX_DAYS = 366;

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function window(Request $request): array
    {
        // Dates are parsed only after the format is checked, and the range has a
        // ceiling: an open-ended or year-long window is a denial of service on
        // the reports, not a report.
        $validated = validator($request->query(), [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'group' => ['nullable', 'in:day,month'],
        ])->validate();

        $group = ($validated['group'] ?? 'day') === 'month' ? 'month' : 'day';

        $from = isset($validated['from'])
            ? Carbon::createFromFormat('Y-m-d', $validated['from'])->startOfDay()
            : now()->subDays(29)->startOfDay();

        $to = isset($validated['to'])
            ? Carbon::createFromFormat('Y-m-d', $validated['to'])->endOfDay()
            : now()->endOfDay();

        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages(['from' => 'from لازم يكون قبل to.']);
        }

        if ($from->diffInDays($to) > self::MAX_DAYS) {
            throw ValidationException::withMessages([
                'to' => 'أقصى مدى للتقارير '.self::MAX_DAYS.' يوم.',
            ]);
        }

        return [$from, $to, $group];
    }

    private function bucket(string $group, string $column = 'paid_at'): string
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            return $group === 'month'
                ? "strftime('%Y-%m', {$column})"
                : "strftime('%Y-%m-%d', {$column})";
        }

        return $group === 'month'
            ? "DATE_FORMAT({$column}, '%Y-%m')"
            : "DATE_FORMAT({$column}, '%Y-%m-%d')";
    }
}
