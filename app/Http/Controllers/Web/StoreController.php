<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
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

    public function show(Product $product): View
    {
        abort_unless($product->is_active, 404);

        return view('store.show', [
            'product' => $product->loadCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')]),
        ]);
    }
}
