@extends('layouts.admin')

@section('title', 'رسايل العملاء')
@section('heading', 'رسايل العملاء')
@section('subheading', 'اللي بيتكتب في صفحة «تواصل معنا»')

@section('content')
    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        <a href="{{ route('admin.messages.index') }}" class="rounded-lg border px-3 py-1.5 {{ $filter === '' ? 'border-brand-600 bg-brand-50 text-brand-700' : 'border-ink-200 text-ink-700' }}">الكل</a>
        <a href="{{ route('admin.messages.index', ['status' => 'new']) }}" class="rounded-lg border px-3 py-1.5 {{ $filter === 'new' ? 'border-brand-600 bg-brand-50 text-brand-700' : 'border-ink-200 text-ink-700' }}">جديدة ({{ $newCount }})</a>
        <a href="{{ route('admin.messages.index', ['status' => 'answered']) }}" class="rounded-lg border px-3 py-1.5 {{ $filter === 'answered' ? 'border-brand-600 bg-brand-50 text-brand-700' : 'border-ink-200 text-ink-700' }}">اترد عليها</a>
    </div>

    @if ($messages->isEmpty())
        <div class="card p-8 text-center text-sm text-ink-500">مفيش رسايل في القسم ده.</div>
    @else
        <div class="space-y-3">
            @foreach ($messages as $message)
                <article class="card p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-sm font-bold text-ink-900">{{ $message->name }}</p>
                            <p class="mt-1 text-xs text-ink-500" dir="ltr">{{ $message->email }}</p>
                        </div>
                        <div class="flex items-center gap-2 text-xs">
                            @if ($message->status === \App\Models\ContactMessage::STATUS_NEW)
                                <span class="badge bg-amber-50 text-amber-800">{{ __('admin.messages.new') }}</span>
                            @else
                                <span class="badge bg-emerald-50 text-emerald-800">اترد عليها</span>
                            @endif
                            <span class="text-ink-500">{{ $message->created_at->format('Y-m-d H:i') }}</span>
                        </div>
                    </div>

                    @if ($message->order_reference)
                        <p class="mt-3 text-xs text-ink-500">رقم الأوردر: <span class="font-mono" dir="ltr">{{ $message->order_reference }}</span></p>
                    @endif

                    <p class="mt-3 whitespace-pre-line text-sm leading-7 text-ink-800">{{ $message->message }}</p>

                    <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-ink-100 pt-3 text-xs">
                        <a href="mailto:{{ $message->email }}" class="btn-ghost">رد بالإيميل</a>

                        <form method="POST" action="{{ route('admin.messages.update', $message) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ $message->status === \App\Models\ContactMessage::STATUS_NEW ? 'answered' : 'new' }}">
                            <button class="btn-ghost">
                                {{ $message->status === \App\Models\ContactMessage::STATUS_NEW ? 'علّمها اترد عليها' : 'رجّعها جديدة' }}
                            </button>
                        </form>

                        <form method="POST" action="{{ route('admin.messages.destroy', $message) }}" data-confirm="تمسح الرسالة؟">
                            @csrf
                            @method('DELETE')
                            <button class="rounded-lg border border-rose-200 px-3 py-1.5 text-rose-700 hover:bg-rose-50">امسح</button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="mt-6">{{ $messages->links() }}</div>
    @endif
@endsection
