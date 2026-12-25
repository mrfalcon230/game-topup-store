@extends('layouts.admin')

@section('title', 'أوردر ' . $order->reference)
@section('heading', 'أوردر ' . $order->reference)
@section('subheading', $order->user->name . ' · ' . $order->created_at->format('Y-m-d H:i'))

@section('content')
    <div class="grid gap-6 xl:grid-cols-[1.5fr_1fr]">
        <section class="card overflow-hidden overflow-x-auto">
            <div class="border-b border-ink-100 px-5 py-4"><h2 class="text-sm font-bold">المنتجات</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-5 py-2.5 text-start font-medium">المنتج</th>
                        <th class="px-3 py-2.5 text-start font-medium">ID اللاعب</th>
                        <th class="px-3 py-2.5 text-start font-medium">{{ __('validation.attributes.quantity') }}</th>
                        <th class="px-5 py-2.5 text-start font-medium">الإجمالي</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr class="border-t border-ink-100">
                            <td class="px-5 py-3">{{ $item->product_name }}</td>
                            <td class="px-3 py-3">
                                @if ($item->player_id)
                                    <div class="flex items-center gap-2">
                                        <span dir="ltr" class="font-mono text-sm tabular-nums">{{ $item->player_id }}</span>
                                        <button
                                            type="button"
                                            class="text-[11px] text-brand-600 hover:underline"
                                            data-copy="{{ $item->player_id }}"
                                            aria-label="انسخ الـID"
                                        >نسخ</button>
                                    </div>
                                    @if ($item->player_nickname)
                                        <p class="mt-0.5 text-xs text-ink-500">{{ $item->player_nickname }}</p>
                                    @endif
                                    <div class="mt-1.5">
                                        @if ($item->player_id_verified)
                                            <span class="badge bg-emerald-50 text-emerald-700">اتأكد</span>
                                        @else
                                            <span class="badge bg-rose-50 text-rose-700">مش متأكد</span>
                                            <form method="POST" action="{{ route('admin.orders.items.verify-player', [$order, $item]) }}" class="mt-1.5">
                                                @csrf
                                                <button type="submit" class="text-[11px] text-brand-600 hover:underline">راجعته، علّمه متأكد</button>
                                            </form>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-ink-400">—</span>
                                @endif
                            </td>
                            <td class="px-3 py-3">{{ $item->quantity }}</td>
                            <td class="px-5 py-3"><x-price :minor="$item->line_total_minor" :currency="$order->currency" :convert="false" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if ($order->status->value === 'processing')
                <div class="border-t border-ink-100 bg-amber-50 px-5 py-4">
                    <p class="text-sm font-bold text-amber-900">قيد المعالجة — الشحن محتاج تدخّل</p>
                    <p class="mt-1 text-xs text-amber-800">{{ $order->fulfilment_note }}</p>
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <form method="POST" action="{{ route('admin.orders.shipped', $order) }}">
                            @csrf
                            <button class="btn-primary text-sm">{{ __('admin.order_show.shipped') }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.orders.failed', $order) }}" class="flex items-center gap-2">
                            @csrf
                            <input class="input h-10 w-64 text-sm" name="note" placeholder="سبب الفشل (بيظهر للعميل)" required maxlength="200">
                            <button class="btn-ghost text-sm text-rose-700">{{ __('admin.order_show.failed') }}</button>
                        </form>
                    </div>
                </div>
            @endif

            @if ($order->fulfilled_at)
                <p class="border-t border-ink-100 px-5 py-3 text-xs text-ink-500">
                    اتشحن بواسطة {{ $order->fulfilledBy?->name ?? '—' }} في {{ $order->fulfilled_at->format('Y-m-d H:i') }}
                </p>
            @endif

            <div class="border-t border-ink-100 px-5 py-4">
                <h3 class="text-xs font-bold text-ink-500">{{ __('pages.order.codes') }}</h3>
                <ul class="mt-2 space-y-1 font-mono text-xs text-ink-700">
                    @forelse ($order->items->flatMap->codes as $code)
                        <li>{{ $code->code }} <span class="text-ink-500">— {{ $code->sold_at?->format('m-d H:i') }}</span></li>
                    @empty
                        <li class="text-ink-500">لسه مفيش أكواد مسلّمة.</li>
                    @endforelse
                </ul>
            </div>
        </section>

        <aside class="space-y-4">
            <div class="card p-5">
                <p class="text-xs text-ink-500">الحالة</p>
                <div class="mt-2">@include('partials.status', ['status' => $order->status->value])</div>
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-ink-500">الإجمالي</dt><dd class="font-bold"><x-price :minor="$order->total_minor" :currency="$order->currency" :convert="false" /></dd></div>
                    <div class="flex justify-between"><dt class="text-ink-500">{{ __('pages.static.about.sections.payment.heading') }}</dt><dd>{{ $order->payment?->status->value ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-500">{{ __('admin.order_show.paid_at') }}</dt><dd>{{ $order->paid_at?->format('m-d H:i') ?? '—' }}</dd></div>
                </dl>
            </div>

            @if (in_array($order->status->value, ['paid', 'fulfilled'], true))
                {{-- Money back. Paid but not delivered returns the codes to the
                     shelf; a delivered order burns them, because the customer
                     has already seen them. --}}
                <form method="POST" action="{{ route('admin.orders.refund', $order) }}" class="card mt-4 p-5"
                      data-confirm="ترجّع فلوس الأوردر {{ $order->reference }}؟ {{ $order->status->value === 'fulfilled' ? 'الأكواد اتسلّمت فهتتحرق ومش هترجع للمخزون.' : 'الأكواد لسه ما اتسلّمتش فهترجع للمخزون.' }}">
                    @csrf
                    <p class="text-sm font-medium">{{ __('admin.order_show.refund') }}</p>
                    <p class="mt-1 text-xs text-ink-500">
                        الحالة هتبقى «مرتجع». لو الدفع كان بكارت، رجّع المبلغ من بوابة الدفع كمان.
                    </p>
                    <button class="btn-danger mt-3 w-full">{{ __('admin.roles.actions.refund') }}</button>
                </form>
            @endif

            @if ($order->status->value === 'pending')
                <form method="POST" action="{{ route('admin.orders.confirm', $order) }}" class="card p-5">
                    @csrf
                    <p class="text-sm font-medium">{{ __('admin.order_show.confirm_title') }}</p>
                    <p class="mt-1 text-xs text-ink-500">بيحوّل الأوردر لمدفوع ويشغّل التسليم.</p>
                    <button class="btn-primary mt-3 w-full">{{ __('admin.order_show.confirm_button') }}</button>

                    {{-- The way out of a stuck order. Without it the only exit
                         was the scheduler, which is not running on every host. --}}
                    <button form="cancel-order" class="btn-ghost mt-2 w-full text-rose-700">إلغاء الأوردر وإرجاع المخزون</button>
                </form>

                <form method="POST" action="{{ route('admin.orders.cancel', $order) }}" id="cancel-order"
                      data-confirm="إلغاء الأوردر {{ $order->reference }}؟ الأكواد المحجوزة هترجع للمخزون، ولو المحفظة دفعت هيت رجّع الرصيد.">
                    @csrf
                </form>
            @endif
        </aside>
    </div>
@endsection
