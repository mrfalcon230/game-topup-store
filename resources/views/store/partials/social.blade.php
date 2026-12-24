@php($socialProviders = \App\Models\SocialProvider::ready())
@if ($socialProviders->isNotEmpty())
    <div class="mt-6">
        <div class="flex items-center gap-3">
            <span class="h-px flex-1 bg-ink-100"></span>
            <span class="text-xs text-ink-500">أو</span>
            <span class="h-px flex-1 bg-ink-100"></span>
        </div>

        <div class="mt-4 grid gap-2">
            @foreach ($socialProviders as $socialProvider)
                <a href="{{ route('social.redirect', $socialProvider->provider) }}"
                   class="flex items-center justify-center gap-2 rounded-xl border border-ink-100 px-4 py-2.5 text-sm font-medium hover:border-brand-500">
                    الدخول بـ{{ $socialProvider->label() }}
                </a>
            @endforeach
        </div>
    </div>
@endif
