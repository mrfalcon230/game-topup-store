@extends('layouts.store')

@section('title', __('pages.track.title'))

@section('content')
    <div class="mx-auto max-w-2xl">
        <h1 class="text-2xl font-bold">{{ __('pages.track.heading') }}</h1>
        <p class="mt-1 text-sm s-mid">{{ __('pages.track.lead') }}</p>

        <form method="POST" action="{{ route('track.lookup') }}" class="card mt-6 grid gap-3 p-6 md:grid-cols-[1fr_1fr_auto]">
            @csrf
            <label class="text-xs s-mid">{{ __('pages.track.reference') }}
                <input name="reference" value="{{ old('reference', $reference ?? '') }}" class="input mt-1 w-full font-mono" placeholder="ORD-XXXXXXXXXX">
            </label>
            <label class="text-xs s-mid">{{ __('pages.track.contact') }}
                <input name="contact" value="{{ old('contact') }}" class="input mt-1 w-full" placeholder="you@example.com">
            </label>
            <div class="self-end">
                <button class="btn-primary w-full">{{ __('pages.track.submit') }}</button>
            </div>
        </form>

        @if (session('error'))
            <p class="mt-4 rounded-xl border s-off-line s-off-soft px-4 py-3 text-sm s-off">{{ session('error') }}</p>
        @endif

        @if (isset($error))
            <p class="mt-4 rounded-xl border s-off-line s-off-soft px-4 py-3 text-sm s-off">{{ $error }}</p>
        @endif

        @error('reference')
            <p class="mt-4 rounded-xl border s-off-line s-off-soft px-4 py-3 text-sm s-off">{{ $message }}</p>
        @enderror
        @error('contact')
            <p class="mt-4 rounded-xl border s-off-line s-off-soft px-4 py-3 text-sm s-off">{{ $message }}</p>
        @enderror

        @if ($order)
            <section class="card mt-6 overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b s-line px-5 py-4">
                    <div>
                        <p class="font-mono text-sm font-medium">{{ $order->reference }}</p>
                        <p class="mt-1 text-xs s-mid">{{ $order->created_at->format('Y-m-d H:i') }}</p>
                    </div>
                    @include('partials.status', ['status' => $order->status->value])
                </div>

                <ol class="px-5 py-4">
                    @foreach ($order->statusEvents as $event)
                        <li class="flex gap-3 border-s-2 s-brand-line pb-4 ps-4 last:pb-0">
                            <div>
                                <p class="text-sm font-medium">{{ $event->labelAr() }}</p>
                                <p class="mt-1 text-xs s-mid">{{ $event->happened_at->format('Y-m-d H:i') }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>

                <div class="border-t s-line px-5 py-4 text-sm">
                    <p class="text-xs s-mid">{{ __('pages.track.products') }}</p>
                    <ul class="mt-2 space-y-1">
                        @foreach ($order->items as $item)
                            <li class="flex justify-between gap-3">
                                <span>{{ $item->product_name }} × {{ $item->quantity }}</span>
                                <span><x-price :minor="$item->line_total_minor" :currency="$order->currency" :convert="false" /></span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 flex justify-between border-t s-line pt-3 font-bold">
                        <span>{{ __('pages.track.total') }}</span>
                        <x-price :minor="$order->total_minor" :currency="$order->currency" :convert="false" />
                    </p>
                </div>
            </section>

            @auth
                @if (auth()->id() === $order->user_id)
                    <a href="{{ route('orders.show', $order) }}" class="btn-ghost mt-4 w-full">{{ __('pages.track.open_full') }}</a>
                @endif
            @endauth
        @endif
    </div>
@endsection
