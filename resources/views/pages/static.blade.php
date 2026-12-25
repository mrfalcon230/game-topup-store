@extends('layouts.store')

@section('title', $page['title'])

@section('content')
    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold text-ink-900">{{ $page['title'] }}</h1>
        <p class="mt-3 text-base leading-8 text-ink-700">{{ $page['lead'] }}</p>

        <div class="mt-8 space-y-6">
            @if ($slug === 'faq')
                {{-- Ten answers open at once is not a page you read, it is a wall
                     you scroll. <details> needs no JavaScript and the browser
                     already handles the keyboard and the screen reader. --}}
                @foreach ($page['sections'] as $section)
                    <details class="tu-faq">
                        <summary class="tu-faq__q">
                            <span>{{ $section['heading'] }}</span>
                            <svg class="tu-faq__chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                        </summary>
                        <p class="tu-faq__a">{{ $section['body'] }}</p>
                    </details>
                @endforeach
            @else
                @foreach ($page['sections'] as $section)
                    <section class="card p-5">
                        <h2 class="text-base font-bold text-ink-900">{{ $section['heading'] }}</h2>
                        <p class="mt-2 text-sm leading-7 text-ink-700">{{ $section['body'] }}</p>
                    </section>
                @endforeach
            @endif
        </div>

        <div class="mt-8 flex flex-wrap gap-3 text-sm">
            <a href="{{ route('pages.refunds') }}" class="btn-ghost">{{ __('pages.static.links.refunds') }}</a>
            <a href="{{ route('pages.terms') }}" class="btn-ghost">{{ __('pages.static.links.terms') }}</a>
            <a href="{{ route('pages.privacy') }}" class="btn-ghost">{{ __('pages.static.links.privacy') }}</a>
            <a href="{{ route('pages.faq') }}" class="btn-ghost">{{ __('pages.static.links.faq') }}</a>
            <a href="{{ route('pages.contact') }}" class="btn-primary">{{ __('pages.static.links.contact') }}</a>
        </div>
    </div>
@endsection
