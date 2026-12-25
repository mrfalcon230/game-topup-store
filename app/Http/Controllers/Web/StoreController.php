<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Services\DeliveryStats;
use App\Services\ReviewService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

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

        // The whole active catalogue, once: the shelves and the popular row are
        // derived from this, not queried again.
        $all = $catalogue()
            ->with(['category.parent'])
            ->withCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])
            ->orderBy('price_minor')
            ->get();

        $products = $catalogue()
            ->with(['category.parent'])
            ->withCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])
            ->when($request->query('max'), fn ($query, $max) => $query->where('price_minor', '<=', ((int) $max) * 100))
            ->when($sort === 'price_asc', fn ($query) => $query->orderBy('price_minor'))
            ->when($sort === 'price_desc', fn ($query) => $query->orderByDesc('price_minor'))
            ->when($sort === 'newest', fn ($query) => $query->orderByDesc('id'))
            // Brand first, then the amount: a shopper reading the shelf wants
            // "PlayStation 25, 75, 300", not PlayStation 750 next to Apple 200
            // next to Xbox 1000. The old order was `(id * 37) % 101`, which
            // looked shuffled because it was.
            ->when(! in_array($sort, ['price_asc', 'price_desc', 'newest'], true), fn ($query) => $query
                ->orderBy('platform')
                ->orderBy('price_minor')
                ->orderBy('id'))
            // Twelve, not twenty-four: on a 390px screen the grid is two
            // columns, so twenty-four cards made the shelf four thousand pixels
            // tall before a shopper reached anything else.
            ->paginate(12)
            ->withQueryString();

        return view('store.index', [
            'products' => $products,
            'platforms' => Product::query()->active()->distinct()->orderBy('platform')->pluck('platform'),
            'categories' => Category::query()->orderBy('position')->get(),
            // One card per platform for the «الأكثر مبيعاً» row: ten brands on
            // the first screen, never the same artwork twice in a row.
            // One read of the catalogue, used twice: the «الأكثر مبيعاً» row
            // and the per-platform shelves used to run the same query, with the
            // same two eager loads and the same stock count, back to back. The
            // page paid for four copies of it before it rendered a single card.
            'popular' => $all->unique('platform')->take(10)->values(),
            'shelves' => $all->groupBy('platform'),
            // «عروض النهاردة» used to be sliced out of the current page, so it
            // showed nothing whenever the page had no discounted card on it.
            // It is now a query over the whole active catalogue.
            // Two offers from two different brands. Ordered by discount alone,
            // both slots landed on the same platform and the row showed the
            // same card twice.
            'deals' => Product::query()
                ->active()
                ->whereNotNull('compare_at_price_minor')
                ->whereColumn('compare_at_price_minor', '>', 'price_minor')
                ->with(['category.parent'])
                ->withCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])
                ->orderByDesc('compare_at_price_minor')
                ->orderBy('id')
                ->get()
                ->unique('platform')
                ->take(2)
                ->values(),
            // The proof line under the trust bar: the same numbers the public
            // stats endpoint publishes, never a number written by hand.
            'stats' => $stats->snapshot(),
        ]);
    }

    public function show(Product $product, Request $request, ReviewService $reviews): View
    {
        abort_unless($product->is_active, 404);

        $approved = $product->reviews()->approved();

        return view('store.show', [
            'product' => $product->loadCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')]),
            'ratingAverage' => round((float) (clone $approved)->avg('rating'), 1),
            'ratingCount' => (clone $approved)->count(),
            'reviews' => (clone $approved)->with('user')->latest('id')->limit(10)->get(),
            'canReview' => $request->user() !== null && $reviews->canReview($request->user(), $product),
            'myReview' => $request->user() !== null
                ? Review::query()->where('product_id', $product->id)->where('user_id', $request->user()->id)->first()
                : null,
        ]);
    }

    /**
     * One card from each platform in turn, so a row never repeats a brand while
     * another platform is still waiting.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    private function interleaveByPlatform(Collection $products): Collection
    {
        $queues = $products->groupBy('platform')->map(fn ($group) => $group->values())->all();

        $ordered = [];
        $left = count($queues);

        while ($left > 0) {
            $left = 0;

            foreach ($queues as $platform => $queue) {
                if ($queue->isEmpty()) {
                    continue;
                }

                $ordered[] = $queue->shift();
                $left += $queues[$platform]->count() > 0 ? 1 : 0;
            }
        }

        return collect($ordered);
    }
}
