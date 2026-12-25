@extends('layouts.store')

@section('title', 'انتهت صلاحية الصفحة')

@section('content')
    <section class="card mx-auto max-w-xl p-10 text-center">
        <p class="text-5xl font-bold text-brand-600">٤١٩</p>
        <h1 class="mt-4 text-2xl font-bold">الصفحة انتهت صلاحيتها</h1>
        <p class="mt-2 text-sm s-mid">بقيت مفتوحة مدة طويلة. ارجع إلى الصفحة السابقة وأعد الإرسال.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            <a href="{{ route('store.index') }}" class="btn-primary">{{ __('errors.expired_cta') }}</a>
        </div>
    </section>
@endsection
