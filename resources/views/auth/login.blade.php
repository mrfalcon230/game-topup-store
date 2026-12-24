@extends('layouts.store')

@section('title', 'دخول')

@section('content')
    <div class="mx-auto max-w-md">
        <div class="card p-7">
            <h1 class="text-xl font-bold">تسجيل الدخول</h1>
            <p class="mt-1 text-sm text-ink-500">ادخل عشان تتابع أوردراتك.</p>

            <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="label" for="email">البريد الإلكتروني</label>
                    <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
                    @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password">كلمة المرور</label>
                    <input class="input" id="password" type="password" name="password" required>
                    @error('password')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <button class="btn-primary w-full">دخول</button>
            </form>

            @include('store.partials.social')

            <p class="mt-4 text-center text-xs text-ink-500">
                مش عندك حساب؟ <a href="{{ route('register') }}" class="text-brand-600 hover:underline">سجّل</a>
            </p>
            <div class="mt-5 rounded-xl bg-ink-50 p-3 text-xs text-ink-500">
                للتجربة: <span class="font-mono">customer@topup.test</span> / <span class="font-mono">password</span><br>
                آدمن: <span class="font-mono">admin@topup.test</span> / <span class="font-mono">password</span>
            </div>
        </div>
    </div>
@endsection
