<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ImageService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        // Archived products are hidden from the shop but kept, because an order
        // from last month still points at them. The tab is how they come back.
        $archived = $request->boolean('archived');

        return view('admin.products.index', [
            'archived' => $archived,
            'products' => Product::query()
                ->when($archived, fn ($query) => $query->onlyTrashed())
                ->withCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])
                ->orderBy('platform')
                ->paginate(12)
                ->withQueryString(),
        ]);
    }

    /**
     * Archive, not delete.
     *
     * A product that was sold is part of an order's history. Deleting the row
     * would leave the order pointing at nothing, so the button removes it from
     * the shop and keeps the row — and the codes, and the order items — intact.
     */
    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return redirect()
            ->route('admin.products.index')
            ->with('status', 'اتأرشف «'.$product->name.'». مش هيظهر في المتجر، والأوردرات القديمة زي ما هي.');
    }

    public function restore(string $product): RedirectResponse
    {
        $model = Product::withTrashed()->findOrFail($product);
        $model->restore();

        return redirect()
            ->route('admin.products.index', ['archived' => 1])
            ->with('status', 'رجّعنا «'.$model->name.'» للمتجر.');
    }

    public function create(): View
    {
        return view('admin.products.form', [
            'product' => new Product(['region' => 'EG', 'is_active' => true]),
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function store(Request $request, ImageService $images): RedirectResponse
    {
        $data = $this->validated($request);

        $variants = $request->hasFile('image')
            ? $images->storeVariants($request->file('image'), 'products', 'image')
            : null;

        if ($variants !== null) {
            $data['image_path'] = $variants['medium']['path'];
        }

        $product = Product::create($data);

        $this->saveVariants($product, $variants);

        return redirect()->route('admin.products.index')->with('status', 'تم إضافة المنتج.');
    }

    public function edit(Product $product): View
    {
        return view('admin.products.form', [
            'product' => $product,
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function update(Request $request, Product $product, ImageService $images): RedirectResponse
    {
        $data = $this->validated($request, $product);

        $variants = $request->hasFile('image')
            ? $images->storeVariants($request->file('image'), 'products', 'image')
            : null;

        if ($variants !== null) {
            $data['image_path'] = $variants['medium']['path'];
        } elseif ($request->boolean('remove_image')) {
            $data['image_path'] = null;
        }

        $product->update($data);

        if ($variants !== null || $request->boolean('remove_image')) {
            // Delete the models, not a query: the files go with the rows.
            $product->images()->get()->each(fn (ProductImage $image) => $image->delete());
        }

        $this->saveVariants($product, $variants);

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
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:1'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'image' => ['nullable', 'file', 'max:4096'],
            'remove_image' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => $data['name'],
            'sku' => $data['sku'],
            'platform' => $data['platform'],
            'region' => $data['region'] ?? 'EG',
            'description' => $data['description'] ?? null,
            // What Google and a shared link show; empty falls back to the name
            // and the description on the page itself.
            'meta_title' => filled($data['meta_title'] ?? null) ? $data['meta_title'] : null,
            'meta_description' => filled($data['meta_description'] ?? null) ? $data['meta_description'] : null,
            'price_minor' => (int) round($data['price'] * 100),
            // Null when the seller leaves it empty: no discount, no badge.
            'compare_at_price_minor' => filled($data['compare_at_price'] ?? null)
                ? (int) round(((float) $data['compare_at_price']) * 100)
                : null,
            'currency' => $product?->currency ?? Currency::EGP,
            'is_active' => (bool) ($data['is_active'] ?? false),
            'category_id' => ($data['category_id'] ?? null) ?: null,
        ];
    }

    /**
     * Roots in order, each followed by its children, so one <select> can carry
     * the whole tree without a second control.
     *
     * @return Collection<int, array{id: int, label: string}>
     */
    private function categoryOptions(): Collection
    {
        $roots = Category::query()
            ->roots()
            ->with('children')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return $roots->flatMap(fn (Category $root) => collect([
            ['id' => $root->id, 'label' => $root->name],
        ])->concat($root->children->map(fn (Category $child) => [
            'id' => $child->id,
            'label' => '— '.$child->name,
        ])))->values();
    }

    /**
     * @param  array<string, array{path: string, width: int, height: int, size_bytes: int}>|null  $variants
     */
    private function saveVariants(Product $product, ?array $variants): void
    {
        if ($variants === null) {
            return;
        }

        foreach ($variants as $name => $variant) {
            $product->images()->create([
                'variant' => $name,
                'path' => $variant['path'],
                'width' => $variant['width'],
                'height' => $variant['height'],
                'size_bytes' => $variant['size_bytes'],
            ]);
        }
    }
}
