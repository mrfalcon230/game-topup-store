@extends('layouts.store')

@section('title', 'تسجيل الدخول لحسابك')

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
                    <a href="{{ route('password.request') }}" class="mt-2 inline-block text-xs text-brand-600 hover:underline">نسيت الباسورد؟</a>
                </div>
                <button class="btn-primary w-full">دخول</button>
            </form>

            @include('store.partials.social')

            @if (session('status'))
                <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
            @endif

            <p class="mt-4 text-center text-xs text-ink-500">
                مش عندك حساب؟ <a href="{{ route('register') }}" class="text-brand-600 hover:underline">سجّل</a>
            </p>
        </div>
    </div>
@endsection
