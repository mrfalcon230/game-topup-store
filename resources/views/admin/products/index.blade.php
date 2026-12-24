@extends('layouts.admin')

@section('title', 'المنتجات')
@section('heading', 'المنتجات')
@section('subheading', 'إدارة الكتالوج والأسعار')

@section('content')
    <div class="mb-4 flex items-center justify-between">
        <p class="text-sm text-ink-500">{{ $products->total() }} منتج</p>
        <a href="{{ route('admin.products.create') }}" class="btn-primary">منتج جديد</a>
    </div>

    <section class="card overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-xs text-ink-500">
                <tr>
                    <th class="px-5 py-3 text-start font-medium">المنتج</th>
                    <th class="px-3 py-3 text-start font-medium">SKU</th>
                    <th class="px-3 py-3 text-start font-medium">المنصة</th>
                    <th class="px-3 py-3 text-start font-medium">السعر</th>
                    <th class="px-3 py-3 text-start font-medium">المخزون</th>
                    <th class="px-3 py-3 text-start font-medium">الحالة</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($products as $product)
                    <tr class="border-t border-ink-100">
                        <td class="px-5 py-3.5 font-medium">{{ $product->name }}</td>
                        <td class="px-3 py-3.5 font-mono text-xs text-ink-500">{{ $product->sku }}</td>
                        <td class="px-3 py-3.5 text-ink-700">{{ $product->platform }}</td>
                        <td class="px-3 py-3.5"><x-price :minor="$product->price_minor" :currency="$product->currency" :convert="false" /></td>
                        <td class="px-3 py-3.5">
                            <span class="badge {{ $product->available_codes_count > 2 ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $product->available_codes_count }}</span>
                        </td>
                        <td class="px-3 py-3.5">
                            <span class="badge {{ $product->is_active ? 'bg-ink-50 text-ink-700' : 'bg-ink-100 text-ink-500' }}">{{ $product->is_active ? 'معروض' : 'موقوف' }}</span>
                        </td>
                        <td class="px-5 py-3.5 text-end">
                            <a href="{{ route('admin.products.edit', $product) }}" class="text-xs text-brand-600 hover:underline">تعديل</a>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <div class="mt-4">{{ $products->links() }}</div>
@endsection
