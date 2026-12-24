@extends('layouts.admin')

@section('title', 'الإعدادات')
@section('heading', 'إعدادات المتجر')
@section('subheading', 'البيانات اللي بتظهر للعميل واللي بتحكم تشغيل المتجر')

@section('content')
    @if (session('status'))
        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('admin.settings.update') }}" class="grid max-w-4xl gap-5">
        @csrf
        @method('PUT')

        <section class="card p-6">
            <h2 class="text-sm font-bold text-ink-900">بيانات المتجر</h2>
            <p class="mt-1 text-xs text-ink-500">الاسم والإيميل اللي بيشوفهم العميل في الفوتر وصفحة التواصل.</p>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="store_name">اسم المتجر</label>
                    <input class="input" id="store_name" name="store_name" value="{{ old('store_name', $settings['store_name']) }}" required>
                    @error('store_name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="support_email">إيميل الدعم <span class="text-ink-500">(اختياري)</span></label>
                    <input class="input" id="support_email" type="email" dir="ltr" name="support_email" value="{{ old('support_email', $settings['support_email']) }}">
                    @error('support_email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="low_stock_threshold">حد التنبيه للمخزون</label>
                    <input class="input" id="low_stock_threshold" type="number" min="1" max="50" name="low_stock_threshold" value="{{ old('low_stock_threshold', $settings['low_stock_threshold']) }}" required>
                    @error('low_stock_threshold')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="delivery_note">ملاحظة التسليم</label>
                    <input class="input" id="delivery_note" name="delivery_note" value="{{ old('delivery_note', $settings['delivery_note']) }}">
                    @error('delivery_note')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="card p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-ink-900">العملة</h2>
                    <p class="mt-1 text-xs text-ink-500">العملة اللي بتتحسب بيها الأسعار الافتراضية. أسعار الصرف نفسها بتتظبط من صفحة العملات.</p>
                </div>
                <a href="{{ route('admin.currencies.index') }}" class="btn-ghost text-xs">أسعار الصرف</a>
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="default_currency">العملة الافتراضية</label>
                    <select class="input" id="default_currency" name="default_currency">
                        @foreach ($currencies as $currency)
                            <option value="{{ $currency->value }}" @selected(old('default_currency', $settings['default_currency']) === $currency->value)>
                                {{ $currency->value }}
                            </option>
                        @endforeach
                    </select>
                    @error('default_currency')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="card p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-ink-900">بوابات الدفع</h2>
                    <p class="mt-1 text-xs text-ink-500">فعّل اللي بتستخدمه بس. مفاتيح كل بوابة بتتكتب في صفحة بوابات الدفع.</p>
                </div>
                <a href="{{ route('admin.payments.index') }}" class="btn-ghost text-xs">مفاتيح البوابات</a>
            </div>

            @error('gateways')<p class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ $message }}</p>@enderror

            @php
                $checkedKeys = old('gateways', collect($gateways)->where('enabled', true)->pluck('key')->all());
            @endphp
            <div class="mt-4 grid gap-2 sm:grid-cols-2">
                @forelse ($gateways as $gateway)
                    <label class="flex items-center justify-between gap-3 rounded-xl border border-ink-100 px-4 py-3">
                        <span class="flex items-center gap-2">
                            <input type="checkbox" name="gateways[]" value="{{ $gateway['key'] }}"
                                   class="h-4 w-4 rounded border-ink-300"
                                   @checked(in_array($gateway['key'], $checkedKeys, true))>
                            <span class="text-sm text-ink-900">{{ $gateway['label'] }}</span>
                        </span>
                        @if ($gateway['configured'])
                            <span class="badge bg-emerald-50 text-emerald-700">متظبطة</span>
                        @else
                            <span class="badge bg-amber-50 text-amber-700">محتاجة مفاتيح</span>
                        @endif
                    </label>
                @empty
                    <p class="text-xs text-ink-500">مفيش بوابات معرّفة في إعدادات المشروع.</p>
                @endforelse
            </div>
        </section>

        <section class="card p-6">
            <h2 class="text-sm font-bold text-ink-900">وضع الصيانة</h2>
            <p class="mt-1 text-xs text-ink-500">لما يكون شغال، الزائر بيشوف صفحة «المتجر مغلق مؤقتاً». انت كأدمن بتفضل شايف المتجر عادي عشان تقدر ترجّعه.</p>

            <label class="mt-4 flex items-center gap-3 rounded-xl border border-ink-100 px-4 py-3">
                <input type="checkbox" name="maintenance_mode" value="1" class="h-4 w-4 rounded border-ink-300"
                       @checked(old('maintenance_mode', $settings['maintenance_mode']) === '1')>
                <span class="text-sm text-ink-900">اقفل المتجر مؤقتاً</span>
            </label>

            <div class="mt-4">
                <label class="label" for="maintenance_message">الرسالة اللي بتظهر للزائر</label>
                <input class="input" id="maintenance_message" name="maintenance_message" value="{{ old('maintenance_message', $settings['maintenance_message']) }}">
                @error('maintenance_message')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="card p-6">
            <h2 class="text-sm font-bold text-ink-900">الشروط والسياسة</h2>
            <p class="mt-1 text-xs text-ink-500">أي حاجة بتكتبها هنا بتتضاف كقسم زيادة في آخر صفحة الشروط أو الخصوصية. الأساسي مكتوب في الكود ومش بيتغير من هنا.</p>

            <div class="mt-4 grid gap-4">
                <div>
                    <label class="label" for="terms_note">إضافة على شروط الاستخدام</label>
                    <textarea class="input" id="terms_note" name="terms_note" rows="3" placeholder="مثال: الشحن للقاهرة والجيزة في نفس اليوم.">{{ old('terms_note', $settings['terms_note']) }}</textarea>
                    @error('terms_note')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="privacy_note">إضافة على سياسة الخصوصية</label>
                    <textarea class="input" id="privacy_note" name="privacy_note" rows="3" placeholder="مثال: بنحفظ سجل الطلبات ٥ سنين لأغراض المحاسبة.">{{ old('privacy_note', $settings['privacy_note']) }}</textarea>
                    @error('privacy_note')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <div class="flex items-center gap-3">
            <button class="btn-primary">حفظ الإعدادات</button>
            <a href="{{ route('admin.dashboard') }}" class="btn-ghost">رجوع</a>
        </div>
    </form>
@endsection
