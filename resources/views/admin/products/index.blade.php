@extends('layouts.admin')

@section('title', 'المنتجات')
@section('heading', 'المنتجات')
@section('subheading', 'إدارة الكتالوج والأسعار')

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-ink-500">{{ $products->total() }} {{ $archived ? 'منتج مؤرشف' : 'منتج' }}</p>

        <div class="flex items-center gap-2">
            {{-- Two tabs, not a checkbox: archived products are a different
                 list, and a seller looking for one needs to land on it. --}}
            <a href="{{ route('admin.products.index') }}" class="btn-ghost px-3 py-1.5 text-xs {{ $archived ? '' : 'border-ink-300' }}">{{ __('admin.products.tab_listed') }}</a>
            <a href="{{ route('admin.products.index', ['archived' => 1]) }}" class="btn-ghost px-3 py-1.5 text-xs {{ $archived ? 'border-ink-300' : '' }}">{{ __('admin.products.tab_archived') }}</a>
            <a href="{{ route('admin.products.create') }}" class="btn-primary">{{ __('admin.products.new') }}</a>
        </div>
    </div>

    <section class="card overflow-hidden overflow-x-auto">
        <table class="w-full table-fixed text-sm sm:table-auto">
            <thead class="bg-ink-50 text-xs text-ink-500">
                <tr>
                    <th class="w-[44%] px-3 py-3 text-start font-medium sm:w-auto sm:px-5">المنتج</th>
                    <th class="hidden px-3 py-3 text-start font-medium sm:table-cell">SKU</th>
                    <th class="hidden px-3 py-3 text-start font-medium sm:table-cell">المنصة</th>
                    <th class="w-[26%] px-3 py-3 text-start font-medium sm:w-auto">{{ __('validation.attributes.price') }}</th>
                    <th class="w-[14%] px-3 py-3 text-start font-medium sm:w-auto">{{ __('admin.roles.resources.codes') }}</th>
                    <th class="hidden px-3 py-3 text-start font-medium sm:table-cell">الحالة</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($products as $product)
                    <tr class="border-t border-ink-100">
                        <td class="px-3 py-3.5 font-medium sm:px-5">{{ $product->name }}</td>
                        <td class="hidden px-3 py-3.5 font-mono text-xs text-ink-500 sm:table-cell">{{ $product->sku }}</td>
                        <td class="hidden px-3 py-3.5 text-ink-700 sm:table-cell">{{ $product->platform }}</td>
                        <td class="px-3 py-3.5"><x-price :minor="$product->price_minor" :currency="$product->currency" :convert="false" /></td>
                        <td class="px-3 py-3.5">
                            <span class="badge {{ $product->available_codes_count > 2 ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $product->available_codes_count }}</span>
                        </td>
                        <td class="hidden px-3 py-3.5 sm:table-cell">
                            <span class="badge {{ $product->is_active ? 'bg-ink-50 text-ink-700' : 'bg-ink-100 text-ink-500' }}">{{ $product->is_active ? 'معروض' : 'موقوف' }}</span>
                        </td>
                        <td class="px-3 py-3.5 text-end sm:px-5">
                            <span class="flex items-center justify-end gap-2">
                                @if ($archived)
                                    <form method="POST" action="{{ route('admin.products.restore', $product->id) }}"
                                          data-confirm="ترجّع «{{ $product->name }}» للمتجر؟ هيرجع يظهر للزباين تاني.">
                                        @csrf
                                        <button class="btn-ghost px-2 py-1 text-xs">{{ __('admin.products.restore') }}</button>
                                    </form>
                                @else
                                    <a href="{{ route('admin.products.edit', $product) }}" class="text-xs text-brand-600 hover:underline">تعديل</a>
                                    <form method="POST" action="{{ route('admin.products.destroy', $product) }}"
                                          data-confirm="تأرشف «{{ $product->name }}»؟ هيختفي من المتجر، والأوردرات القديمة هتفضل سليمة.">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn-ghost px-2 py-1 text-xs text-rose-600">{{ __('admin.products.archive') }}</button>
                                    </form>
                                @endif
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <div class="mt-4">{{ $products->links() }}</div>
@endsection
