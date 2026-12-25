@extends('layouts.admin')

@section('title', 'بوابات الدفع')
@section('heading', 'بوابات الدفع')
@section('subheading', 'المفاتيح بتتخزن مشفّرة، والبوابة مش بتظهر للعميل غير بعد اختبار اتصال ناجح')

@section('content')
    <div class="space-y-4">
        @foreach ($rows as $row)
            @php $setting = $row['setting']; @endphp
            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-center gap-3 border-b border-ink-100 px-5 py-4">
                    <div>
                        <p class="text-sm font-bold">{{ $row['label'] }}</p>
                        <p class="text-xs text-ink-500"><span class="font-mono">{{ $row['key'] }}</span></p>
                    </div>

                    <div class="ms-auto flex items-center gap-2">
                        @if (! $row['implemented'])
                            <span class="badge bg-ink-100 text-ink-500">درايفر لسه مش منفّذ</span>
                        @elseif ($setting?->status === 'ok')
                            <span class="badge bg-emerald-50 text-emerald-700">متصل ✓</span>
                        @elseif ($setting?->status === 'failed')
                            <span class="badge bg-rose-50 text-rose-700">فشل الاتصال</span>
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

                {{-- The step nobody guesses: keys saved from this screen are not
                     offered at checkout until they pass a connection test. --}}
                @if ($row['implemented'] && $setting && $setting->status !== 'ok')
                    <p class="border-b border-amber-100 bg-amber-50 px-5 py-3 text-xs text-amber-800">
                        البوابة لا تظهر في صفحة الدفع قبل اختبار الاتصال. اضغط «اختبار الاتصال» بعد حفظ المفاتيح.
                    </p>
                @endif

                @if ($row['implemented'] && $row['fields'] !== [])
                    <div class="grid gap-5 px-5 py-4 lg:grid-cols-[1.6fr_1fr]">
                        <form method="POST" action="{{ route('admin.payments.update', $row['key']) }}" class="space-y-3">
                            @csrf
                            @method('PUT')

                            <div class="grid gap-3 sm:grid-cols-2">
                                @foreach ($row['fields'] as $field => $label)
                                    <div>
                                        <label class="label" for="{{ $row['key'] }}-{{ $field }}">{{ $label }}</label>
                                        <input
                                            class="input font-mono text-xs"
                                            id="{{ $row['key'] }}-{{ $field }}"
                                            name="credentials[{{ $field }}]"
                                            type="password"
                                            autocomplete="new-password"
                                            placeholder="{{ $setting?->maskedCredentials()[$field] ?? '' ?: '—' }}"
                                        >
                                    </div>
                                @endforeach
                            </div>

                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="enabled" value="1" class="h-4 w-4 accent-brand-600" @checked($setting?->enabled)>
                                مفعّلة
                            </label>

                            <div class="flex gap-2">
                                <button class="btn-primary">حفظ المفاتيح</button>
                            </div>
                            <p class="text-xs text-ink-500">الحقول الفاضية بتحتفظ بالقيمة القديمة. المفاتيح مش بترجع للواجهة أبدًا.</p>
                        </form>

                        <div class="space-y-3 rounded-xl bg-ink-50 p-4">
                            <p class="text-xs text-ink-700">اختبار الاتصال بيتحقق من المفاتيح عند البوابة نفسها. البوابة مش هتظهر في الدفع غير بعد نجاحه.</p>

                            @if ($setting?->last_error)
                                <p class="rounded-lg bg-rose-50 p-2 text-xs text-rose-700">{{ $setting->last_error }}</p>
                            @endif

                            <form method="POST" action="{{ route('admin.payments.test', $row['key']) }}">
                                @csrf
                                <button class="btn-ghost w-full">اختبار الاتصال</button>
                            </form>

                            <p class="text-xs text-ink-500">Webhook: <span class="font-mono">/api/v1/webhooks/payments/{{ $row['key'] }}</span></p>
                        </div>
                    </div>
                @elseif (! $row['implemented'])
                    <p class="px-5 py-4 text-xs text-ink-500">البوابة دي مسجّلة في الجرد بس الدرايفر بتاعها لسه مش منفّذ — الكود بيرفض يشغّلها بدل ما يشتغل بمفاتيح وهمية.</p>
                @elseif ($row['fields'] === [])
                    <p class="px-5 py-4 text-xs text-ink-500">البوابة دي مسجّلة في الجرد بس مفيش ليها درايفر شغّال — مش هتظهر في الدفع.</p>
                @endif
            </section>
        @endforeach
    </div>
@endsection
