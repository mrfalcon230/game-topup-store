@extends('layouts.admin')

@section('title', 'الأوردرات')
@section('heading', 'الأوردرات')
@section('subheading', 'كل الطلبات وحالتها')

@section('content')
    <section class="card overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-xs text-ink-500">
                <tr>
                    <th class="px-5 py-3 text-start font-medium">الطلب</th>
                    <th class="px-3 py-3 text-start font-medium">العميل</th>
                    <th class="px-3 py-3 text-start font-medium">الحالة</th>
                    <th class="px-3 py-3 text-start font-medium">الإجمالي</th>
                    <th class="px-5 py-3 text-start font-medium">التاريخ</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr class="border-t border-ink-100 hover:bg-ink-50/60">
                        <td class="px-5 py-3.5">
                            <a href="{{ route('admin.orders.show', $order) }}" class="font-mono text-xs font-medium hover:text-brand-600">{{ $order->reference }}</a>
                        </td>
                        <td class="px-3 py-3.5">{{ $order->user->name }}</td>
                        <td class="px-3 py-3.5">@include('partials.status', ['status' => $order->status->value])</td>
                        <td class="px-3 py-3.5"><x-price :minor="$order->total_minor" :currency="$order->currency" :convert="false" /></td>
                        <td class="px-5 py-3.5 text-xs text-ink-500">{{ $order->created_at->format('Y-m-d H:i') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            @include('admin.partials.empty', [
                                'icon' => 'receipt',
                                'title' => 'مفيش أوردرات لسه',
                                'body' => 'أول ما حد يشتري، الطلب هيظهر هنا بحالته وإجماليه.',
                            ])
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-ink-500">
            عرض {{ $orders->firstItem() ?? 0 }}–{{ $orders->lastItem() ?? 0 }} من {{ $orders->total() }} أوردر
        </p>
        {{ $orders->links() }}
    </div>
@endsection
