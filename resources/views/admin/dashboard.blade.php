@extends('layouts.admin')

@section('title', 'لوحة التحكم')
@section('heading', 'لوحة التحكم')
@section('subheading', 'نظرة سريعة على المتجر النهاردة')

@section('content')
    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        @foreach (array_slice($stats, 0, 4) as $stat)
            @php($tag = isset($stat['href']) ? 'a' : 'div')
            <{{ $tag }} @if (isset($stat['href'])) href="{{ $stat['href'] }}" @endif class="card block p-4 sm:p-5 {{ isset($stat['href']) ? 'hover:border-ink-300' : '' }}">
                <p class="text-xs text-ink-500">{{ $stat['label'] }}</p>
                <p class="mt-1.5 text-xl font-bold sm:text-2xl">{{ $stat['value'] }}</p>
                <p class="mt-0.5 text-[11px] sm:text-xs {{ $stat['tone'] ?? 'text-ink-500' }}">{{ $stat['hint'] }}</p>
            </{{ $tag }}>
        @endforeach
    </div>

    @if (isset($stats[4]))
        <a href="{{ $stats[4]['href'] }}" class="card mt-3 flex items-center justify-between gap-3 px-4 py-3 hover:border-ink-300">
            <span class="text-sm text-ink-700">{{ $stats[4]['label'] }}</span>
            <span class="flex items-center gap-2 text-sm font-bold">
                {{ $stats[4]['value'] }}
                <span class="text-xs font-medium text-brand-700">افتح الرسايل ←</span>
            </span>
        </a>
    @endif

    <div class="mt-6 grid gap-6 xl:grid-cols-[1.5fr_1fr]">
        <section class="card overflow-hidden">
            <div class="flex items-center justify-between border-b border-ink-100 px-5 py-4">
                <h2 class="text-sm font-bold">آخر الأوردرات</h2>
                <a href="{{ route('admin.orders.index') }}" class="text-xs text-brand-600 hover:underline">كل الأوردرات</a>
            </div>
            <div class="-mx-px overflow-x-auto">
            <table class="w-full min-w-[34rem] text-sm">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-5 py-2.5 text-start font-medium">الطلب</th>
                        <th class="px-3 py-2.5 text-start font-medium">الحالة</th>
                        <th class="px-3 py-2.5 text-start font-medium">الإجمالي</th>
                        <th class="px-5 py-2.5 text-start font-medium">التاريخ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentOrders as $order)
                        <tr class="border-t border-ink-100">
                            <td class="px-5 py-3"><a href="{{ route('admin.orders.show', $order) }}" class="font-mono text-xs hover:text-brand-600">{{ $order->reference }}</a></td>
                            <td class="px-3 py-3">@include('partials.status', ['status' => $order->status->value])</td>
                            <td class="px-3 py-3"><x-price :minor="$order->total_minor" :currency="$order->currency" :convert="false" /></td>
                            <td class="px-5 py-3 text-xs text-ink-500">{{ $order->created_at->format('m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                @include('admin.partials.empty', [
                                    'icon' => 'receipt',
                                    'title' => 'مفيش أوردرات النهاردة',
                                    'body' => 'الطلبات الجديدة بتظهر هنا أول ما تيجي.',
                                ])
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </section>

        {{-- An empty panel should look empty, not look broken: when there is
             nothing to warn about the card shrinks to one line. --}}
        <section class="card h-fit self-start overflow-hidden">
            <div class="border-b border-ink-100 px-5 py-4">
                <h2 class="text-sm font-bold">مخزون قرب يخلص</h2>
            </div>
            <ul class="divide-y divide-ink-100">
                @forelse ($lowStock as $product)
                    <li class="flex items-center justify-between gap-3 px-5 py-3">
                        <div>
                            <p class="text-sm font-medium">{{ $product->name }}</p>
                            <p class="text-xs text-ink-500">{{ $product->platform }}</p>
                        </div>
                        <span class="badge {{ $product->available_codes_count == 0 ? 'bg-ink-100 text-ink-600' : ($product->available_codes_count <= 2 ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700') }}">
                            {{ $product->available_codes_count }} كود
                        </span>
                    </li>
                @empty
                    <li>
                        @include('admin.partials.empty', [
                            'icon' => 'check',
                            'title' => 'المخزون كله فوق الحد',
                            'body' => 'مفيش منتج قرب يخلص دلوقتي.',
                        ])
                    </li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
