<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Services\DeliveryStats;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    public function index(Request $request, DeliveryStats $stats): View
    {
        // One filtered catalogue, read twice: the page of cards the visitor
        // scrolls and one shelf per platform. The shelves used to be sliced out
        // of the paginated page, which left every shelf but the first empty,
        // and they ignored the search box entirely.
        $catalogue = fn () => Product::query()
            ->active()
            ->search($request->query('q'))
            ->when($request->query('platform'), fn ($query, $platform) => $query->where('platform', $platform))
            ->when($request->query('category'), fn ($query, $slug) => $query->whereHas('category', fn ($q) => $q->where('slug', $slug)));

        // Sorting and a price ceiling: the two things a buyer reaches for after
        // a search returns too much.
        $sort = $request->query('sort');

        $products = $catalogue()
            ->withCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])
            ->when($request->query('max'), fn ($query, $max) => $query->where('price_minor', '<=', ((int) $max) * 100))
            ->when($sort === 'price_asc', fn ($query) => $query->orderBy('price_minor'))
            ->when($sort === 'price_desc', fn ($query) => $query->orderByDesc('price_minor'))
            ->when($sort === 'newest', fn ($query) => $query->orderByDesc('id'))
            ->when(! in_array($sort, ['price_asc', 'price_desc', 'newest'], true), fn ($query) => $query->orderBy('platform')->orderBy('price_minor'))
            ->paginate(24)
            ->withQueryString();

        return view('store.index', [
            'products' => $products,
            'platforms' => Product::query()->active()->distinct()->orderBy('platform')->pluck('platform'),
            'categories' => Category::query()->orderBy('position')->get(),
            'shelves' => $catalogue()
                ->withCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])
                ->orderBy('price_minor')
                ->get()
                ->groupBy('platform'),
            // The proof line under the trust bar: the same numbers the public
            // stats endpoint publishes, never a number written by hand.
            'stats' => $stats->snapshot(),
        ]);
    }

    public function show(Product $product): View
    {
        abort_unless($product->is_active, 404);

        return view('store.show', [
            'product' => $product->loadCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')]),
        ]);
    }
}
