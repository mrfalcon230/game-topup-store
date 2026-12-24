<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * The category tree, from the admin side.
 *
 * Two levels, a sort order, an icon and a picture per node, and a delete that
 * refuses while anything still hangs off the node. The storefront menu is
 * built from this tree, so hiding a root hides its children with it.
 */
class CategoryController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.categories.index', [
            'roots' => Category::query()
                ->roots()
                ->with(['children' => fn ($query) => $query->withCount('products')])
                ->withCount('products')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'editing' => $request->integer('edit')
                ? Category::query()->find($request->integer('edit'))
                : null,
            'parents' => Category::query()->roots()->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['image_path'] = $this->storeImage($request, $data['name']);

        $category = Category::create($data + [
            'position' => (int) Category::query()->max('position') + 1,
            'sort_order' => (int) Category::query()->max('sort_order') + 1,
        ]);

        return redirect()
            ->route('admin.categories.index', ['edit' => $category->id])
            ->with('status', 'الفئة «'.$category->name.'» اتضافت.');
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validated($request, $category);

        if (isset($data['parent_id']) && (int) $data['parent_id'] === $category->id) {
            throw ValidationException::withMessages(['parent_id' => 'الفئة ما تقدرش تكون أب نفسها.']);
        }

        // Moving a root that has children under another root would make a third
        // level, which the menu does not draw.
        if (! empty($data['parent_id']) && $category->children()->exists()) {
            throw ValidationException::withMessages([
                'parent_id' => '«'.$category->name.'» فيها فئات فرعية، فمينفعش تتحول لفئة فرعية.',
            ]);
        }

        if ($request->boolean('remove_image') && $category->image_path !== null) {
            Storage::disk('public')->delete($category->image_path);
            $data['image_path'] = null;
        }

        $fresh = $this->storeImage($request, $data['name']);

        if ($fresh !== null) {
            if ($category->image_path !== null) {
                Storage::disk('public')->delete($category->image_path);
            }

            $data['image_path'] = $fresh;
        }

        $category->update($data);

        return redirect()
            ->route('admin.categories.index', ['edit' => $category->id])
            ->with('status', 'الفئة «'.$category->name.'» اتحدّثت.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        // Children first: an empty-looking root can still hold a subtree.
        $children = $category->children()->count();

        if ($children > 0) {
            return back()->withErrors([
                'category' => 'مش ممكن تحذف «'.$category->name.'»: فيها '.$children.' فئة فرعية. انقلها أو امسحها الأول.',
            ]);
        }

        $products = $category->products()->count();

        if ($products > 0) {
            return back()->withErrors([
                'category' => 'مش ممكن تحذف «'.$category->name.'»: فيها '.$products.' منتج. انقل المنتجات لفئة تانية الأول.',
            ]);
        }

        $name = $category->name;

        if ($category->image_path !== null) {
            Storage::disk('public')->delete($category->image_path);
        }

        $category->delete();

        return redirect()->route('admin.categories.index')->with('status', 'الفئة «'.$name.'» اتمسحت.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'string'],
        ]);

        $ids = collect(explode(',', $data['ids']))->map(fn ($id) => (int) trim($id))->filter();

        $ids->each(function (int $id, int $index): void {
            Category::query()->whereKey($id)->update(['sort_order' => $index]);
        });

        return back()->with('status', 'الترتيب اتحدّث.');
    }

    /**
     * The category's picture, stored on the public disk under its own folder.
     * The file name comes from the category and a random suffix, never from the
     * name the browser sent.
     */
    private function storeImage(Request $request, string $name): ?string
    {
        if (! $request->hasFile('image')) {
            return null;
        }

        $slug = \Illuminate\Support\Str::slug($name) ?: 'category';

        return $request->file('image')->storeAs(
            'categories',
            $slug.'-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8)).'.'.$request->file('image')->extension(),
            'public',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'icon' => ['nullable', 'string', 'max:60'],
            'visible' => ['nullable', 'boolean'],
            // A real upload, not a link: 2 MB, and only the three formats the
            // storefront can draw.
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
        ]);

        // A child's parent has to be a root: two levels, no deeper.
        if (! empty($data['parent_id'] ?? null)) {
            $parent = Category::query()->find($data['parent_id']);

            if ($parent && $parent->parent_id !== null) {
                throw ValidationException::withMessages([
                    'parent_id' => 'الفئات مستويين بس: الفئة الأب لازم تكون رئيسية.',
                ]);
            }
        }

        $data['visible'] = $request->boolean('visible');
        $data['parent_id'] = ($data['parent_id'] ?? null) ?: null;

        return $data;
    }
}
