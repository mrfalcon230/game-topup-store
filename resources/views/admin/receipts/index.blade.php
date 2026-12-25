@extends('layouts.admin')

@section('title', __('admin.receipts.title'))
@section('heading', __('admin.receipts.heading'))
@section('subheading', __('admin.receipts.subheading'))

@section('content')
    <div class="space-y-4">
        @if (session('status'))
            <p class="rounded-xl bg-brand-50 px-4 py-3 text-sm text-brand-700">{{ session('status') }}</p>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-ink-500">{{ __('admin.receipts.pending_count', ['count' => $pendingCount]) }}</p>

            <div class="flex flex-wrap gap-2">
                @foreach ([
                    'pending' => __('admin.receipts.filter_pending'),
                    'approved' => __('admin.receipts.filter_approved'),
                    'rejected' => __('admin.receipts.filter_rejected'),
                    'all' => __('admin.receipts.filter_all'),
                ] as $key => $label)
                    <a href="{{ route('admin.receipts.index', $key === 'all' ? [] : ['status' => $key]) }}"
                       class="chip {{ $filter === $key ? 'chip--on' : '' }}">{{ $label }}</a>
                @endforeach
            </div>
        </div>

        <section class="card overflow-hidden overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-ink-50 text-caption text-ink-500">
                    <tr>
                        <th class="px-5 py-3 text-start font-medium">{{ __('admin.receipts.col_order') }}</th>
                        <th class="px-3 py-3 text-start font-medium">{{ __('admin.receipts.col_customer') }}</th>
                        <th class="px-3 py-3 text-start font-medium">{{ __('admin.receipts.col_method') }}</th>
                        <th class="px-3 py-3 text-start font-medium">{{ __('admin.receipts.col_amount') }}</th>
                        <th class="px-3 py-3 text-start font-medium">{{ __('admin.receipts.col_reference') }}</th>
                        <th class="px-3 py-3 text-start font-medium">{{ __('admin.receipts.col_receipt') }}</th>
                        <th class="px-3 py-3 text-start font-medium">{{ __('admin.receipts.col_status') }}</th>
                        <th class="px-5 py-3 text-start font-medium">{{ __('admin.receipts.col_time') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($receipts as $receipt)
                        <tr class="border-t border-ink-100 align-top">
                            <td class="px-5 py-3.5">
                                <a href="{{ route('admin.orders.show', $receipt->order) }}" class="font-mono text-xs font-medium hover:text-brand-600">{{ $receipt->order->reference }}</a>
                            </td>
                            <td class="px-3 py-3.5 text-xs">
                                <p>{{ $receipt->order->user->name }}</p>
                                <p class="text-ink-500">{{ $receipt->order->user->email }}</p>
                            </td>
                            <td class="px-3 py-3.5 text-xs">{{ $receipt->method_name }}</td>
                            <td class="px-3 py-3.5 text-xs">
                                <x-price :minor="$receipt->order->total_minor" :currency="$receipt->order->currency" :convert="false" />
                            </td>
                            <td class="px-3 py-3.5 font-mono text-xs text-ink-500">{{ $receipt->reference ?: '—' }}</td>
                            <td class="px-3 py-3.5 text-xs">
                                @if ($receipt->isImage())
                                    <a href="{{ $receipt->url() }}" target="_blank" rel="noopener" class="font-medium hover:text-brand-600">{{ __('admin.receipts.receipt_view') }}</a>
                                @endif
                                <a href="{{ $receipt->url() }}" download class="ms-2 font-medium hover:text-brand-600">{{ __('admin.receipts.receipt_download') }}</a>
                            </td>
                            <td class="px-3 py-3.5 text-xs">
                                <p class="font-medium">{{ $receipt->status->label() }}</p>
                                @if ($receipt->reviewed_at !== null)
                                    <p class="text-ink-500">
                                        {{ $receipt->status === \App\Enums\ReceiptStatus::Approved
                                            ? __('admin.receipts.approved_by', ['name' => $receipt->reviewer?->name ?? '—', 'time' => $receipt->reviewed_at->format('d-m-Y H:i')])
                                            : __('admin.receipts.rejected_by', ['name' => $receipt->reviewer?->name ?? '—', 'time' => $receipt->reviewed_at->format('d-m-Y H:i')]) }}
                                    </p>
                                @endif
                                @if ($receipt->rejection_reason !== null)
                                    <p class="text-ink-500">{{ $receipt->rejection_reason }}</p>
                                @endif

                                @if ($receipt->status === \App\Enums\ReceiptStatus::Pending)
                                    <div class="mt-2 flex flex-wrap items-start gap-2">
                                        <form method="POST" action="{{ route('admin.receipts.approve', $receipt) }}"
                                              data-confirm="{{ __('admin.receipts.approve_confirm', ['reference' => $receipt->order->reference]) }}">
                                            @csrf
                                            <button class="btn-primary text-xs">{{ __('admin.receipts.approve_action') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.receipts.reject', $receipt) }}" class="flex items-start gap-2">
                                            @csrf
                                            <input name="reason" required maxlength="500" class="input w-48 text-xs"
                                                   placeholder="{{ __('admin.receipts.reject_reason_placeholder') }}">
                                            <button class="chip">{{ __('admin.receipts.reject_action') }}</button>
                                        </form>
                                    </div>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-xs text-ink-500">{{ $receipt->created_at->format('d-m-Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                @include('admin.partials.empty', [
                                    'icon' => 'receipt',
                                    'title' => __('admin.receipts.title'),
                                    'body' => __('admin.receipts.subheading'),
                                ])
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        {{ $receipts->links() }}
    </div>
@endsection
