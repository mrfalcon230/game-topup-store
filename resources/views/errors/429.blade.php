@extends('layouts.store')

@section('title', 'استنى شوية')

@section('content')
    <section class="card mx-auto max-w-xl p-10 text-center">
        <p class="text-5xl font-bold text-brand-600">٤٢٩</p>
        <h1 class="mt-4 text-2xl font-bold">استنى شوية</h1>
        <p class="mt-2 text-sm text-ink-500">فيه محاولات كتير في وقت قصير. جرّب تاني بعد دقيقة.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            <a href="{{ route('store.index') }}" class="btn-primary">ارجع للمتجر</a>
        </div>
    </section>
@endsection
