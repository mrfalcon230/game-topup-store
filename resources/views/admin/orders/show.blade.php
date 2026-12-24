@extends('layouts.admin')

@section('title', 'أوردر ' . $order->reference)
@section('heading', 'أوردر ' . $order->reference)
@section('subheading', $order->user->name . ' · ' . $order->created_at->format('Y-m-d H:i'))

@section('content')
    <div class="grid gap-6 xl:grid-cols-[1.5fr_1fr]">
        <section class="card overflow-hidden">
            <div class="border-b border-ink-100 px-5 py-4"><h2 class="text-sm font-bold">المنتجات</h2></div>
            <table class="w-full text-sm">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-5 py-2.5 text-start font-medium">المنتج</th>
                        <th class="px-3 py-2.5 text-start font-medium">الكمية</th>
                        <th class="px-5 py-2.5 text-start font-medium">الإجمالي</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->items as $item)
                        <tr class="border-t border-ink-100">
                            <td class="px-5 py-3">{{ $item->product_name }}</td>
                            <td class="px-3 py-3">{{ $item->quantity }}</td>
                            <td class="px-5 py-3"><x-price :minor="$item->line_total_minor" :currency="$order->currency" :convert="false" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="border-t border-ink-100 px-5 py-4">
                <h3 class="text-xs font-bold text-ink-500">الأكواد المسلّمة</h3>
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
                    <div class="flex justify-between"><dt class="text-ink-500">الدفع</dt><dd>{{ $order->payment?->status->value ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-500">مدفوع في</dt><dd>{{ $order->paid_at?->format('m-d H:i') ?? '—' }}</dd></div>
                </dl>
            </div>

            @if ($order->status->value === 'pending')
                <form method="POST" action="{{ route('admin.orders.confirm', $order) }}" class="card p-5">
                    @csrf
                    <p class="text-sm font-medium">تأكيد الدفع وتسليم الأكواد</p>
                    <p class="mt-1 text-xs text-ink-500">بيحوّل الأوردر لمدفوع ويشغّل التسليم.</p>
                    <button class="btn-primary mt-3 w-full">تأكيد الدفع</button>
                </form>
            @endif
        </aside>
    </div>
@endsection
