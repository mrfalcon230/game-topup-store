<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Contracts\View\View;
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

    public function __invoke(): View
    {
        $today = now()->startOfDay();

        $revenue = Order::query()
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Fulfilled])
            ->where('paid_at', '>=', $today)
            ->sum('total_minor');

        return view('admin.dashboard', [
            'stats' => [
                ['label' => 'أوردرات النهاردة', 'value' => (string) Order::query()->where('created_at', '>=', $today)->count(), 'hint' => 'من أول اليوم'],
                ['label' => 'إيراد النهاردة', 'value' => number_format($revenue / 100, 2).' ج.م', 'hint' => 'أوردرات مدفوعة', 'tone' => 'text-emerald-700'],
                ['label' => 'بانتظار التسليم', 'value' => (string) Order::query()->where('status', OrderStatus::Paid)->count(), 'hint' => 'مدفوع ولم يُسلَّم', 'tone' => 'text-amber-700'],
                ['label' => 'منتجات قربت تخلص', 'value' => (string) $this->lowStock()->where('available_codes_count', '<', 3)->count(), 'hint' => 'أقل من ٣ أكواد', 'tone' => 'text-rose-700'],
            ],
            'recentOrders' => Order::query()->with('user')->latest()->limit(6)->get(),
            'lowStock' => $this->lowStock()->take(5),
        ]);
    }
}
