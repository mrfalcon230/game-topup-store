@extends('layouts.admin')

@section('title', $product->exists ? 'تعديل منتج' : 'منتج جديد')
@section('heading', $product->exists ? 'تعديل منتج' : 'منتج جديد')
@section('subheading', 'الأسعار بالجنيه المصري')

@section('content')
    <form method="POST" action="{{ $product->exists ? route('admin.products.update', $product) : route('admin.products.store') }}" enctype="multipart/form-data" class="card max-w-2xl p-6">
        @csrf
        @if ($product->exists) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="name">{{ __('admin.product_form.name') }}</label>
                <input class="input" id="name" name="name" value="{{ old('name', $product->name) }}" required>
                @error('name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="sku">SKU</label>
                <input class="input font-mono" id="sku" name="sku" value="{{ old('sku', $product->sku) }}" required>
                @error('sku')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="platform">{{ __('validation.attributes.platform') }}</label>
                <input class="input" id="platform" name="platform" value="{{ old('platform', $product->platform) }}" required>
                @error('platform')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                {{-- A product with no category never appears under a category
                     filter, and every product made from this form used to be
                     created without one. --}}
                <label class="label" for="category_id">{{ __('validation.attributes.category_id') }}</label>
                <select class="input" id="category_id" name="category_id" required>
                    <option value="">اختار فئة</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category['id'] }}" @selected((int) old('category_id', $product->category_id) === $category['id'])>
                            {{ $category['label'] }}
                        </option>
                    @endforeach
                </select>
                @error('category_id')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="region">{{ __('shop.product.region') }}</label>
                <input class="input" id="region" name="region" maxlength="2" value="{{ old('region', $product->region ?? 'EG') }}">
                @error('region')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="price">{{ __('admin.product_form.price') }}</label>
                <input class="input" id="price" name="price" type="number" step="0.01" min="1" value="{{ old('price', $product->exists ? number_format($product->price_minor / 100, 2, '.', '') : '') }}" required>
                @error('price')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="compare_at_price">{{ __('admin.product_form.compare_at_price') }}</label>
                <input class="input" id="compare_at_price" name="compare_at_price" type="number" step="0.01" min="0" value="{{ old('compare_at_price', $product->compare_at_price_minor !== null ? number_format($product->compare_at_price_minor / 100, 2, '.', '') : '') }}">
                <p class="mt-1 text-xs text-ink-500">سيبه فاضي لو مفيش خصم — البادج مش هتظهر.</p>
                @error('compare_at_price')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div class="flex items-end">
                <label class="flex cursor-pointer items-center gap-2 text-sm">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-brand-600" @checked(old('is_active', $product->is_active ?? true))>
                    {{ __('admin.product_form.visible') }}
                </label>
            </div>
        </div>

        <div class="mt-4">
            <label class="label" for="description">{{ __('validation.attributes.description') }}</label>
            <textarea class="input" id="description" name="description" rows="3">{{ old('description', $product->description) }}</textarea>

            <label class="label" for="meta_title">عنوان في جوجل (اختياري)</label>
            <input class="input" id="meta_title" name="meta_title" maxlength="255" value="{{ old('meta_title', $product->meta_title) }}" placeholder="لو سايبه فاضي، اسم المنتج هو اللي هيظهر">

            <label class="label" for="meta_description">وصف في جوجل (اختياري)</label>
            <textarea class="input" id="meta_description" name="meta_description" rows="2" maxlength="500">{{ old('meta_description', $product->meta_description) }}</textarea>
        </div>

        <div class="mt-4">
            <label class="label" for="image">{{ __('admin.product_form.image') }}</label>
            @if ($product->image_url)
                <img src="{{ $product->image_url }}" alt="" class="mb-2 h-24 w-24 rounded-xl border border-ink-100 object-cover">
                <label class="flex items-center gap-2 text-xs text-ink-500">
                    <input type="checkbox" name="remove_image" value="1" class="h-4 w-4 accent-brand-600">
                    {{ __('admin.product_form.remove_image') }}
                </label>
            @endif
            <input class="input" id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp">
            <p class="mt-1 text-xs text-ink-500">JPG أو PNG أو WebP، أقصى ٤ ميجا.</p>
            @error('image')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
        </div>

        <div class="mt-6 flex gap-2">
            <button class="btn-primary">حفظ</button>
            <a href="{{ route('admin.products.index') }}" class="btn-ghost">{{ __('errors.confirm_cancel') }}</a>
        </div>
    </form>
@endsection
