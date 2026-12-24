@extends('layouts.store')

@section('title', 'الصفحة انتهت صلاحيتها')

@section('content')
    <section class="card mx-auto max-w-xl p-10 text-center">
        <p class="text-5xl font-bold text-brand-600">٤١٩</p>
        <h1 class="mt-4 text-2xl font-bold">الصفحة انتهت صلاحيتها</h1>
        <p class="mt-2 text-sm text-ink-500">قعدت فترة طويلة مفتوحة. ارجع للصفحة اللي قبل دي وابعت تاني.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            <a href="{{ route('store.index') }}" class="btn-primary">روح للمتجر</a>
        </div>
    </section>
@endsection
