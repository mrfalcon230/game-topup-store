@extends('layouts.store')

@section('title', 'حصل خطأ')

@section('content')
    <section class="card mx-auto max-w-xl p-10 text-center">
        <p class="text-5xl font-bold text-brand-600">٥٠٠</p>
        <h1 class="mt-4 text-2xl font-bold">حصل خطأ عندنا</h1>
        <p class="mt-2 text-sm text-ink-500">المشكلة اتسجلت وهنراجعها. جرّب تاني بعد شوية، ولو فضلت كلّمنا.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            <a href="{{ route('store.index') }}" class="btn-primary">ارجع للمتجر</a>
        </div>
    </section>
@endsection
