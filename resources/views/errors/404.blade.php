@extends('layouts.store')

@section('title', 'الصفحة مش موجودة')

@section('content')
    <section class="card mx-auto max-w-xl p-10 text-center">
        <p class="text-5xl font-bold text-brand-600">٤٠٤</p>
        <h1 class="mt-4 text-2xl font-bold">الصفحة مش موجودة</h1>
        <p class="mt-2 text-sm text-ink-500">اللينك اللي فتحته مش موجود، أو المنتج اتشال من المتجر.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            <a href="{{ route('store.index') }}" class="btn-primary">اتفرج على المنتجات</a>
            <a href="{{ route('cart.index') }}" class="btn-ghost">السلة</a>
        </div>
    </section>
@endsection
