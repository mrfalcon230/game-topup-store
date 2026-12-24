@extends('layouts.admin')

@section('title', $product->exists ? 'تعديل منتج' : 'منتج جديد')
@section('heading', $product->exists ? 'تعديل منتج' : 'منتج جديد')
@section('subheading', 'الأسعار بالجنيه المصري')

@section('content')
    <form method="POST" action="{{ $product->exists ? route('admin.products.update', $product) : route('admin.products.store') }}" class="card max-w-2xl p-6">
        @csrf
        @if ($product->exists) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="name">اسم المنتج</label>
                <input class="input" id="name" name="name" value="{{ old('name', $product->name) }}" required>
                @error('name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="sku">SKU</label>
                <input class="input font-mono" id="sku" name="sku" value="{{ old('sku', $product->sku) }}" required>
                @error('sku')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="platform">المنصة</label>
                <input class="input" id="platform" name="platform" value="{{ old('platform', $product->platform) }}" required>
                @error('platform')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="region">المنطقة</label>
                <input class="input" id="region" name="region" maxlength="2" value="{{ old('region', $product->region ?? 'EG') }}">
                @error('region')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="price">السعر (ج.م)</label>
                <input class="input" id="price" name="price" type="number" step="0.01" min="1" value="{{ old('price', $product->exists ? number_format($product->price_minor / 100, 2, '.', '') : '') }}" required>
                @error('price')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div class="flex items-end">
                <label class="flex cursor-pointer items-center gap-2 text-sm">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-brand-600" @checked(old('is_active', $product->is_active ?? true))>
                    معروض في المتجر
                </label>
            </div>
        </div>

        <div class="mt-4">
            <label class="label" for="description">الوصف</label>
            <textarea class="input" id="description" name="description" rows="3">{{ old('description', $product->description) }}</textarea>
        </div>

        <div class="mt-6 flex gap-2">
            <button class="btn-primary">حفظ</button>
            <a href="{{ route('admin.products.index') }}" class="btn-ghost">إلغاء</a>
        </div>
    </form>
@endsection
