@extends('layouts.store')

@section('title', $page['title'])

@section('content')
    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold text-ink-900">{{ $page['title'] }}</h1>
        <p class="mt-3 text-base leading-8 text-ink-700">{{ $page['lead'] }}</p>

        <div class="mt-8 space-y-6">
            @foreach ($page['sections'] as [$heading, $body])
                <section class="card p-5">
                    <h2 class="text-base font-bold text-ink-900">{{ $heading }}</h2>
                    <p class="mt-2 text-sm leading-7 text-ink-700">{{ $body }}</p>
                </section>
            @endforeach
        </div>

        <div class="mt-8 flex flex-wrap gap-3 text-sm">
            <a href="{{ route('pages.refunds') }}" class="btn-ghost">سياسة الاسترجاع</a>
            <a href="{{ route('pages.terms') }}" class="btn-ghost">شروط الاستخدام</a>
            <a href="{{ route('pages.privacy') }}" class="btn-ghost">سياسة الخصوصية</a>
            <a href="{{ route('pages.faq') }}" class="btn-ghost">الأسئلة الشائعة</a>
            <a href="{{ route('pages.contact') }}" class="btn-primary">تواصل معنا</a>
        </div>
    </div>
@endsection
