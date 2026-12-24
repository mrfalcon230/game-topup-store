<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ImageService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(): View
    {
        return view('admin.products.index', [
            'products' => Product::query()
                ->withCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])
                ->orderBy('platform')
                ->paginate(12),
        ]);
    }

    public function create(): View
    {
        return view('admin.products.form', ['product' => new Product(['region' => 'EG', 'is_active' => true])]);
    }

    public function store(Request $request, ImageService $images): RedirectResponse
    {
        $data = $this->validated($request);

        if ($request->hasFile('image')) {
            $data['image_path'] = $images->store($request->file('image'), 'products', 'image');
        }

        Product::create($data);

        return redirect()->route('admin.products.index')->with('status', 'تم إضافة المنتج.');
    }

    public function edit(Product $product): View
    {
        return view('admin.products.form', ['product' => $product]);
    }

    public function update(Request $request, Product $product, ImageService $images): RedirectResponse
    {
        $data = $this->validated($request, $product);

        if ($request->hasFile('image')) {
            $data['image_path'] = $images->store($request->file('image'), 'products', 'image');
        } elseif ($request->boolean('remove_image')) {
            $data['image_path'] = null;
        }

        $product->update($data);

        return redirect()->route('admin.products.index')->with('status', 'تم تحديث المنتج.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'sku' => ['required', 'string', 'max:64', Rule::unique('products', 'sku')->ignore($product)],
            'platform' => ['required', 'string', 'max:60'],
            'region' => ['nullable', 'string', 'size:2'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
            'image' => ['nullable', 'file', 'max:4096'],
            'remove_image' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => $data['name'],
            'sku' => $data['sku'],
            'platform' => $data['platform'],
            'region' => $data['region'] ?? 'EG',
            'description' => $data['description'] ?? null,
            'price_minor' => (int) round($data['price'] * 100),
            'currency' => $product?->currency ?? Currency::EGP,
            'is_active' => (bool) ($data['is_active'] ?? false),
        ];
    }
}
