@extends('layouts.admin')

@section('title', __('admin.manual_payments.title'))
@section('heading', __('admin.manual_payments.heading'))
@section('subheading', __('admin.manual_payments.subheading'))

@section('content')
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-ink-500">{{ __('admin.manual_payments.empty') }}</p>
            <a href="{{ route('admin.manual-payments.create') }}" class="btn-primary">{{ __('admin.manual_payments.new') }}</a>
        </div>

        @if (session('status'))
            <p class="rounded-xl bg-brand-50 px-4 py-3 text-sm text-brand-700">{{ session('status') }}</p>
        @endif

        @error('method')
            <p class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700">{{ $message }}</p>
        @enderror

        <section class="card overflow-hidden overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-ink-50 text-caption text-ink-500">
                    <tr>
                        <th class="px-5 py-3 text-start font-medium">{{ __('admin.manual_payments.col_method') }}</th>
                        <th class="px-3 py-3 text-start font-medium">{{ __('admin.manual_payments.col_currency') }}</th>
                        <th class="px-3 py-3 text-start font-medium">{{ __('admin.manual_payments.col_limits') }}</th>
                        <th class="px-3 py-3 text-start font-medium">{{ __('admin.manual_payments.col_fee') }}</th>
                        <th class="px-3 py-3 text-start font-medium">{{ __('admin.manual_payments.col_status') }}</th>
                        <th class="px-3 py-3 text-start font-medium">{{ __('admin.manual_payments.col_order') }}</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($methods as $method)
                        <tr class="border-t border-ink-100">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-3">
                                    @if ($method->logoUrl())
                                        <img src="{{ $method->logoUrl() }}" alt="" width="32" height="32" class="h-8 w-8 rounded-lg object-contain">
                                    @endif
                                    <div>
                                        <p class="font-medium">{{ $method->name }}</p>
                                        <p class="font-mono text-xs text-ink-500">{{ $method->account_number }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-3.5 font-mono text-xs">{{ $method->currency->value }}</td>
                            <td class="px-3 py-3.5 text-xs text-ink-500">
                                {{ $method->min_amount_minor === null ? '—' : number_format($method->min_amount_minor / 100, 2) }}
                                <span class="text-ink-300">/</span>
                                {{ $method->max_amount_minor === null ? '—' : number_format($method->max_amount_minor / 100, 2) }}
                            </td>
                            <td class="px-3 py-3.5 text-xs">
                                @if ($method->fee_type === \App\Models\PaymentMethod::FEE_NONE)
                                    {{ __('admin.manual_payments.fee_none') }}
                                @elseif ($method->fee_type === \App\Models\PaymentMethod::FEE_PERCENT)
                                    {{ rtrim(rtrim((string) $method->fee_value, '0'), '.') }}%
                                @else
                                    {{ number_format((float) $method->fee_value, 2) }}
                                @endif
                            </td>
                            <td class="px-3 py-3.5 text-xs">
                                {{ $method->is_active ? __('admin.manual_payments.enabled') : __('admin.manual_payments.disabled') }}
                            </td>
                            <td class="px-3 py-3.5 font-mono text-xs text-ink-500">{{ $method->sort }}</td>
                            <td class="px-5 py-3.5 text-end">
                                <div class="flex items-center justify-end gap-3">
                                    <a href="{{ route('admin.manual-payments.edit', $method) }}" class="text-xs font-medium hover:text-brand-600">{{ __('admin.manual_payments.editing', ['name' => $method->name]) }}</a>
                                    <form method="POST" action="{{ route('admin.manual-payments.destroy', $method) }}"
                                          data-confirm="{{ __('admin.manual_payments.delete_confirm', ['name' => $method->name]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="text-xs text-red-600">{{ __('admin.manual_payments.delete_action') }}</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                @include('admin.partials.empty', [
                                    'icon' => 'wallet',
                                    'title' => __('admin.manual_payments.empty'),
                                    'body' => __('admin.manual_payments.subheading'),
                                ])
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <p class="text-xs text-ink-500">{{ __('admin.manual_payments.delete_note') }}</p>

        {{ $methods->links() }}
    </div>
@endsection
