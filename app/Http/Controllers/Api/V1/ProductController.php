<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Support\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $products = Product::query()
            ->active()
            ->search($request->query('q'))
            ->when($request->query('platform'), fn ($query, $platform) => $query->where('platform', $platform))
            ->with('images')
            ->withCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])
            ->orderBy('name')
            ->paginate(PageSize::for($request, 15, 50));

        return ProductResource::collection($products);
    }

    public function show(Product $product): ProductResource
    {
        abort_if(! $product->is_active && ! (request()->user()?->isAdmin() ?? false), 404);

        return new ProductResource($product->loadCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])->load('images'));
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = Product::create($request->validated());

        return (new ProductResource($product))->response()->setStatusCode(201);
    }

    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $product->update($request->validated());

        return new ProductResource($product->refresh());
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->authorize('delete', $product);

        $product->delete();

        return response()->json(null, 204);
    }
}
