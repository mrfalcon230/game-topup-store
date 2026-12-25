@extends('layouts.store')

@section('title', 'باسورد جديد')

@section('content')
    <div class="mx-auto max-w-md">
        <div class="card p-7">
            <h1 class="text-xl font-bold">اختار باسورد جديد</h1>
            <p class="mt-1 text-sm text-ink-500">اللينك ده بيستخدم مرة واحدة، وبعد الحفظ كل الأجهزة التانية هتخرج من الحساب.</p>

            <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div>
                    <label class="label" for="email">البريد الإلكتروني</label>
                    <input class="input" id="email" type="email" name="email" value="{{ old('email', $email) }}" required>
                    @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password">الباسورد الجديد</label>
                    <input class="input" id="password" type="password" name="password" required autofocus>
                    @error('password')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password_confirmation">تأكيد الباسورد</label>
                    <input class="input" id="password_confirmation" type="password" name="password_confirmation" required>
                </div>
                <button class="btn-primary w-full" data-busy>احفظ الباسورد</button>
            </form>
        </div>
    </div>
@endsection
