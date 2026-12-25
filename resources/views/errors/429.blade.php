@extends('layouts.store')

@section('title', 'انتظر قليلًا')

@section('content')
    <section class="card mx-auto max-w-xl p-10 text-center">
        <p class="text-5xl font-bold text-brand-600">٤٢٩</p>
        <h1 class="mt-4 text-2xl font-bold">{{ __('errors.throttled_title') }}</h1>
        <p class="mt-2 text-sm s-mid">هناك محاولات كثيرة في وقت قصير. أعد المحاولة بعد دقيقة.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            <a href="{{ route('store.index') }}" class="btn-primary">{{ __('errors.throttled_cta') }}</a>
        </div>
    </section>
@endsection
