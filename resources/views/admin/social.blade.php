@extends('layouts.admin')

@section('title', 'الدخول الاجتماعي')
@section('heading', 'الدخول الاجتماعي')
@section('subheading', 'Google وFacebook وApple — المفاتيح مشفّرة، والزرار مش بيظهر للعميل غير بعد اختبار اتصال ناجح')

@section('content')
    <div class="space-y-4">
        @foreach ($rows as $row)
            @php $setting = $row['setting']; @endphp
            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-center gap-3 border-b border-ink-100 px-5 py-4">
                    <div>
                        <p class="text-sm font-bold">الدخول بـ{{ $row['label'] }}</p>
                        <p class="text-xs text-ink-500"><span class="font-mono">{{ $row['key'] }}</span></p>
                    </div>

                    <div class="ms-auto flex flex-wrap items-center gap-2">
                        @if ($setting?->status === 'ok')
                            <span class="badge bg-emerald-50 text-emerald-700">متصل ✓</span>
                        @elseif ($setting?->status === 'failed')
                            <span class="badge bg-rose-50 text-rose-700">{{ __('admin.social.failed') }}</span>
                        @elseif ($setting)
                            <span class="badge bg-amber-50 text-amber-700">متحفظش — محتاج اختبار</span>
                        @else
                            <span class="badge bg-ink-50 text-ink-700">مش متظبط</span>
                        @endif

                        @if ($setting?->last_tested_at)
                            <span class="text-xs text-ink-500">آخر اختبار {{ $setting->last_tested_at->diffForHumans() }}</span>
                        @endif
                    </div>
                </div>

                <div class="grid gap-5 px-5 py-4 lg:grid-cols-[1.6fr_1fr]">
                    <form method="POST" action="{{ route('admin.social.update', $row['key']) }}" class="space-y-3">
                        @csrf
                        @method('PUT')

                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($row['fields'] as $field => $label)
                                <div @class(['sm:col-span-2' => $field === 'private_key'])>
                                    <label class="label" for="{{ $row['key'] }}-{{ $field }}">{{ $label }}</label>
                                    @if ($field === 'private_key')
                                        <textarea
                                            class="input font-mono text-xs"
                                            id="{{ $row['key'] }}-{{ $field }}"
                                            name="credentials[{{ $field }}]"
                                            rows="4"
                                            autocomplete="off"
                                            placeholder="{{ ($setting?->maskedCredentials()[$field] ?? '') ?: '-----BEGIN PRIVATE KEY-----' }}"
                                        ></textarea>
                                    @else
                                        <input
                                            class="input font-mono text-xs"
                                            id="{{ $row['key'] }}-{{ $field }}"
                                            name="credentials[{{ $field }}]"
                                            type="password"
                                            autocomplete="new-password"
                                            placeholder="{{ ($setting?->maskedCredentials()[$field] ?? '') ?: '—' }}"
                                        >
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="enabled" value="1" class="h-4 w-4 accent-brand-600" @checked($setting?->enabled)>
                            فعّل {{ $row['label'] }} على صفحة الدخول
                        </label>

                        <button class="btn-primary">{{ __('admin.social.save') }}</button>
                    </form>

                    <div class="space-y-3">
                        <div>
                            <p class="label">Redirect URL — انسخه في لوحة {{ $row['label'] }}</p>
                            <div class="flex items-center gap-2">
                                <input class="input font-mono text-[11px] text-ink-600" readonly value="{{ $row['redirect_uri'] }}" data-select-on-click>
                                <button
                                    type="button"
                                    class="btn-ghost shrink-0 px-3 text-xs"
                                    data-copy="{{ $row['redirect_uri'] }}"
                                    data-copied="اتنسخ ✓"
                                >{{ __('pages.account.copy') }}</button>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('admin.social.test', $row['key']) }}">
                            @csrf
                            <button class="btn-ghost w-full" @disabled(! $setting)>{{ __('admin.social.test') }}</button>
                        </form>

                        @if ($setting?->last_error)
                            <p class="rounded-xl border border-rose-100 bg-rose-50 px-3 py-2 text-xs text-rose-800">{{ $setting->last_error }}</p>
                        @endif

                        <p class="text-xs leading-5 text-ink-500">
                            الاختبار بيبعت كود وهمي لمزوّد الخدمة: لو رجّع <span class="font-mono">invalid_grant</span> يبقى المفاتيح صح،
                            ولو رجّع <span class="font-mono">invalid_client</span> يبقى فيه مفتاح غلط. الزرار بيفضل مخفي لحد ما الاختبار ينجح.
                        </p>
                    </div>
                </div>
            </section>
        @endforeach

        <section class="card px-5 py-4 text-sm leading-6 text-ink-600">
            <p class="font-bold text-ink-900">قبل ما تفعّل</p>
            <p class="mt-1">
                لازم تسجّل تطبيق عند كل مزوّد وتحط الـ Redirect URL اللي فوق بالحرف. الحساب اللي بيجي من المزوّد بيتحوّل لحساب
                في المتجر، ولو الإيميل موجود بالفعل بيتربط بنفس الحساب مش بيتعمل حساب مكرر. لو المزوّد مش مأكد إنه مالك
                الإيميل، الدخول بيترفض.
            </p>
        </section>
    </div>
@endsection
