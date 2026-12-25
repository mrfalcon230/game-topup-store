@extends('layouts.admin')

@section('title', 'الكوبونات')
@section('heading', 'كوبونات الخصم')
@section('subheading', 'كود بنسبة أو مبلغ، بحد أدنى للطلب وحد للاستخدام ومدة صلاحية — والتحقق بيحصل في الشيك أوت')

@section('content')
    <div class="space-y-4">
        <section class="card px-5 py-4 overflow-x-auto">
            <p class="text-sm font-bold">{{ __('admin.coupons.new') }}</p>
            <form method="POST" action="{{ route('admin.coupons.store') }}" class="mt-3 grid gap-3 md:grid-cols-4">
                @csrf
                <label class="text-xs text-ink-500">الكود
                    <input name="code" class="input mt-1 w-full font-mono" placeholder="EID25">
                </label>
                <label class="text-xs text-ink-500">النوع
                    <select name="type" class="input mt-1 w-full">
                        <option value="percent">{{ __('admin.coupons.type_percent') }}</option>
                        <option value="fixed">مبلغ ثابت ({{ $base->symbol() }})</option>
                    </select>
                </label>
                <label class="text-xs text-ink-500">{{ __('admin.coupons.value') }}
                    <input name="value" class="input mt-1 w-full font-mono" placeholder="25" inputmode="decimal">
                </label>
                <label class="text-xs text-ink-500">النطاق
                    <select name="scope" class="input mt-1 w-full">
                        <option value="all">{{ __('admin.coupons.scope_all') }}</option>
                        <option value="category">{{ __('admin.coupons.scope_category') }}</option>
                        <option value="product">{{ __('admin.coupons.scope_product') }}</option>
                    </select>
                </label>
                <label class="text-xs text-ink-500">{{ __('admin.coupons.scope_target') }}
                    <select name="scope_id" class="input mt-1 w-full">
                        <option value="">— لو النطاق كل المتجر —</option>
                        <optgroup label="فئات">
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="منتجات">
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}">{{ $product->name }}</option>
                            @endforeach
                        </optgroup>
                    </select>
                </label>
                <label class="text-xs text-ink-500">أقل قيمة للسلة ({{ $base->symbol() }})
                    <input name="min_subtotal" class="input mt-1 w-full font-mono" placeholder="0" inputmode="decimal">
                </label>
                <label class="text-xs text-ink-500">{{ __('admin.coupons.usage_limit') }}
                    <input name="usage_limit" class="input mt-1 w-full font-mono" placeholder="مفتوح">
                </label>
                <label class="text-xs text-ink-500">{{ __('admin.coupons.per_customer') }}
                    <input name="per_customer_limit" value="1" class="input mt-1 w-full font-mono">
                </label>
                <label class="text-xs text-ink-500">{{ __('admin.coupons.starts') }}
                    <input type="datetime-local" name="starts_at" class="input mt-1 w-full">
                </label>
                <label class="text-xs text-ink-500">{{ __('admin.coupons.ends') }}
                    <input type="datetime-local" name="ends_at" class="input mt-1 w-full">
                </label>
                <label class="flex items-center gap-2 text-xs md:col-span-2">
                    <input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 accent-brand-600">
                    {{ __('admin.coupons.active_now') }}
                </label>
                <div class="md:col-span-2 md:text-end">
                    <button class="btn-primary">{{ __('admin.coupons.add') }}</button>
                </div>
            </form>
        </section>

        <section class="card overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-4 py-3 text-start font-medium">الكود</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('validation.attributes.discount') }}</th>
                        <th class="px-4 py-3 text-start font-medium">النطاق</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.coupons.col_min') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('shop.product.usage') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.users.col_role') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.reviews.col_status') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($codes as $code)
                        <tr class="border-t border-ink-100 align-middle">
                            <td class="px-4 py-3 font-mono font-medium">{{ $code->code }}</td>
                            <td class="px-4 py-3">
                                @if ($code->isPercent())
                                    {{ $code->value }}%
                                @else
                                    <x-price :minor="$code->value" :currency="$code->currency ?? $base" :convert="false" />
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @switch($code->scope)
                                    @case('category') فئة @break
                                    @case('product') منتج @break
                                    @default كل المتجر
                                @endswitch
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @if ($code->min_subtotal_minor)
                                    <x-price :minor="$code->min_subtotal_minor" :currency="$base" :convert="false" />
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs">
                                {{ $code->used_count }} / {{ $code->usage_limit ?? '∞' }}
                                <span class="text-ink-500">({{ $code->per_customer_limit }} لكل عميل)</span>
                            </td>
                            <td class="px-4 py-3 text-xs text-ink-500">
                                {{ $code->starts_at?->format('Y-m-d') ?? 'الآن' }} → {{ $code->ends_at?->format('Y-m-d') ?? 'مفتوح' }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($code->is_active)
                                    <span class="badge bg-emerald-50 text-emerald-700">شغال</span>
                                @else
                                    <span class="badge bg-ink-100 text-ink-500">{{ __('admin.products.stopped') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-end">
                                <form method="POST" action="{{ route('admin.coupons.toggle', $code) }}">
                                    @csrf
                                    <button class="btn-ghost px-3 text-xs">{{ $code->is_active ? 'إيقاف' : 'تفعيل' }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-10 text-center text-xs text-ink-500">مفيش كوبونات لسه.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <div>{{ $codes->links() }}</div>
    </div>
@endsection
