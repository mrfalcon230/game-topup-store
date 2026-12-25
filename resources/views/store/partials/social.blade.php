@php($socialProviders = \App\Models\SocialProvider::ready())
@if ($socialProviders->isNotEmpty())
    <div class="mt-6">
        <div class="flex items-center gap-3">
            <span class="h-px flex-1 s-sunken"></span>
            <span class="text-xs s-mid">أو</span>
            <span class="h-px flex-1 s-sunken"></span>
        </div>

        <div class="mt-4 grid gap-2">
            @foreach ($socialProviders as $socialProvider)
                <a href="{{ route('social.redirect', $socialProvider->provider) }}"
                   class="flex items-center justify-center gap-2 rounded-xl border s-line px-4 py-2.5 text-sm font-medium s-brand-line-hover">
                    الدخول بـ{{ $socialProvider->label() }}
                </a>
            @endforeach
        </div>
    </div>
@endif
