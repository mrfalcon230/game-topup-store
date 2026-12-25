@extends('layouts.admin')

@section('title', 'العملات')
@section('heading', 'العملات وأسعار الصرف')
@section('subheading', 'كل الأسعار في المتجر بتتحول من العملة الأساسية بسعر محفوظ، والـcheckout بيقرا السعر المحفوظ مش الإنترنت')

@section('content')
    <div class="space-y-4">
        <section class="card flex flex-wrap items-center gap-3 px-5 py-4 overflow-x-auto">
            <div>
                <p class="text-sm font-bold">{{ __('admin.settings.rates_link') }}</p>
                <p class="text-xs text-ink-500">
                    @if ($lastUpdated)
                        آخر تحديث {{ \Illuminate\Support\Carbon::parse($lastUpdated)->diffForHumans() }}
                    @else
                        لسه ماتحدّثتش من المصدر — الأسعار دي تقديرية لحد أول تحديث
                    @endif
                </p>
            </div>

            <form method="POST" action="{{ route('admin.currencies.refresh') }}" class="ms-auto">
                @csrf
                <button class="btn-ghost">{{ __('admin.currencies.refresh') }}</button>
            </form>
        </section>

        <section class="card overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-4 py-3 text-start font-medium">{{ __('validation.attributes.currency') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.currencies.col_symbol') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.currencies.col_places') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.currencies.col_rate') }}</th>
                        <th class="px-4 py-3 text-start font-medium">الحالة</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr class="border-t border-ink-100 align-middle">
                            <td class="px-4 py-3">
                                <p class="font-medium">{{ $row->code->nameAr() }}</p>
                                <p class="text-xs text-ink-500 font-mono">{{ $row->code->value }}</p>
                            </td>
                            <td class="px-4 py-3"><bdi dir="ltr">{{ $row->code->symbol() }}</bdi></td>
                            <td class="px-4 py-3">{{ $row->code->exponent() }}</td>
                            <td class="px-4 py-3">
                                <form method="POST" action="{{ route('admin.currencies.update', $row->code->value) }}" class="flex items-center gap-2">
                                    @csrf
                                    @method('PUT')
                                    <input class="input w-32 font-mono text-xs" name="rate" value="{{ $row->rate }}" @readonly($row->is_base)>
                                    <select class="input w-24 text-xs" name="margin_type" @disabled($row->is_base)>
                                        <option value="none" @selected($row->margin_type === 'none')>{{ __('admin.currencies.margin_none') }}</option>
                                        <option value="percent" @selected($row->margin_type === 'percent')>{{ __('admin.currencies.margin_percent') }}</option>
                                        <option value="fixed" @selected($row->margin_type === 'fixed')>{{ __('admin.currencies.margin_fixed') }}</option>
                                    </select>
                                    <input class="input w-20 font-mono text-xs" name="margin_value" value="{{ (float) $row->margin_value }}" @readonly($row->is_base)>
                                    <label class="flex items-center gap-1.5 text-xs">
                                        <input type="checkbox" name="enabled" value="1" class="h-4 w-4 accent-brand-600" @checked($row->enabled)>
                                        {{ __('admin.payments.enabled') }}
                                    </label>
                                    @unless ($row->is_base)
                                        <label class="flex items-center gap-1.5 text-xs text-ink-500">
                                            <input type="checkbox" name="is_base" value="1" class="h-4 w-4 accent-brand-600">
                                            {{ __('admin.currencies.base') }}
                                        </label>
                                    @endunless
                                    <button class="btn-ghost px-3 text-xs">{{ __('admin.users.save') }}</button>
                                </form>
                            </td>
                            <td class="px-4 py-3">
                                @if ($row->is_base)
                                    <span class="badge bg-brand-50 text-brand-700">{{ __('admin.currencies.is_base') }}</span>
                                @elseif ($row->enabled)
                                    <span class="badge bg-emerald-50 text-emerald-700">{{ __('admin.currencies.visible') }}</span>
                                @else
                                    <span class="badge bg-ink-100 text-ink-500">{{ __('admin.currencies.locked') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-ink-500">
                                {{ $row->rates_updated_at?->diffForHumans() ?? '—' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="card px-5 py-4 text-sm leading-6 text-ink-600">
            <p class="font-bold text-ink-900">إزاي الأسعار بتتحوّل</p>
            <p class="mt-1">
                الهامش بيتحسب قبل ما السعر يظهر للعميل: نسبة % بتتضاف على سعر الصرف، والمبلغ الثابت بيتضاف على السعر النهائي بالعملة اللي العميل شايفها.
            </p>
            <p class="mt-1">
                سعر المنتج محفوظ بالعملة الأساسية. العميل لما يختار عملة، السعر بيتحول بسعر الصرف المحفوظ
                وبيتقرّب بعدد منازل العملة نفسها — ٢ للجنيه والريال والدولار، و٣ للدينار الكويتي والبحريني والريال العماني.
                الأوردر بيخزّن العملة وسعر الصرف اللي العميل شافه، فتحديث الأسعار بعد كده مش بيغيّر فاتورة قديمة.
            </p>
        </section>
    </div>
@endsection
