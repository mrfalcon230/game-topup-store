<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Services\ReviewService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class StoreController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::query()
            ->active()
            ->search($request->query('q'))
            ->when($request->query('platform'), fn ($query, $platform) => $query->where('platform', $platform))
            ->when($request->query('category'), fn ($query, $slug) => $query->whereHas('category', fn ($q) => $q->where('slug', $slug)))
            ->withCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])
            ->orderBy('platform')
            ->orderBy('price_minor')
            ->paginate(9)
            ->withQueryString();

        return view('store.index', [
            'products' => $products,
            'platforms' => Product::query()->active()->distinct()->orderBy('platform')->pluck('platform'),
            'categories' => Category::query()->orderBy('position')->get(),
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
}
