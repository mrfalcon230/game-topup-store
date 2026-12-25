@extends('layouts.admin')

@section('title', 'التقييمات')
@section('heading', 'تقييمات العملاء')
@section('subheading', 'التقييم بيظهر في صفحة المنتج بعد الموافقة بس، ومتاح للي اشترى المنتج فعلاً')

@section('content')
    <div class="space-y-4">
        <section class="card flex flex-wrap items-center gap-3 px-5 py-4">
            <p class="text-sm font-bold">في انتظار المراجعة: {{ $pendingCount }}</p>
            <div class="ms-auto flex flex-wrap gap-2 text-xs">
                @foreach (['pending' => 'في الانتظار', 'approved' => 'منشورة', 'rejected' => 'مرفوضة', 'all' => 'الكل'] as $key => $label)
                    <a href="{{ route('admin.reviews.index', ['status' => $key]) }}"
                       class="rounded-lg px-3 py-1.5 {{ $status === $key ? 'bg-brand-50 font-medium text-brand-700' : 'text-ink-600 hover:bg-ink-50' }}">{{ $label }}</a>
                @endforeach
            </div>
        </section>

        <section class="card overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-4 py-3 text-start font-medium">المنتج</th>
                        <th class="px-4 py-3 text-start font-medium">العميل</th>
                        <th class="px-4 py-3 text-start font-medium">التقييم</th>
                        <th class="px-4 py-3 text-start font-medium">الرأي</th>
                        <th class="px-4 py-3 text-start font-medium">الحالة</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($reviews as $review)
                        <tr class="border-t border-ink-100 align-top">
                            <td class="px-4 py-3">{{ $review->product?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-xs">
                                <p>{{ $review->user?->name ?? '—' }}</p>
                                <p class="text-ink-500">{{ $review->user?->email }}</p>
                            </td>
                            <td class="px-4 py-3"><bdi dir="ltr">{{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}</bdi></td>
                            <td class="px-4 py-3 text-xs text-ink-600">{{ $review->body ?? '—' }}</td>
                            <td class="px-4 py-3 text-xs">
                                @if ($review->status === 'approved')
                                    <span class="badge bg-emerald-50 text-emerald-700">منشور</span>
                                @elseif ($review->status === 'rejected')
                                    <span class="badge bg-rose-50 text-rose-700">مرفوض</span>
                                @else
                                    <span class="badge bg-ink-100 text-ink-600">في الانتظار</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-end">
                                <div class="flex justify-end gap-2">
                                    @unless ($review->status === 'approved')
                                        <form method="POST" action="{{ route('admin.reviews.approve', $review) }}">@csrf<button class="btn-ghost px-3 text-xs">موافقة</button></form>
                                    @endunless
                                    @unless ($review->status === 'rejected')
                                        <form method="POST" action="{{ route('admin.reviews.reject', $review) }}"
                                              data-confirm="ترفض تقييم {{ $review->user?->name ?? 'العميل' }}؟ مش هيظهر في صفحة المنتج.">@csrf<button class="btn-ghost px-3 text-xs">رفض</button></form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-xs text-ink-500">مفيش تقييمات في القسم ده.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <div>{{ $reviews->links() }}</div>
    </div>
@endsection
