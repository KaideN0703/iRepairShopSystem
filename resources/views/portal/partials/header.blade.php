@php $active = $active ?? 'track'; @endphp

<a href="#portal-main" class="lp-skip-link visually-hidden">Skip to main content</a>

<header class="topbar-surface border-b-[2px] border-b-[var(--border-panel)] px-4 sm:px-6 lg:px-8 py-3">
    <div class="w-full flex items-center justify-between gap-3">
        <a href="{{ route('home') }}" class="flex items-center gap-3 no-underline group min-h-[44px]">
            <img src="{{ asset('assets/logo.jpg') }}" alt="iRepair Gadget Service Center logo" class="w-10 h-10 rounded-full object-cover shadow-[0_0_0_2px_var(--accent-amber)]">
            <span>
                <span class="hd text-[20px] leading-none text-[var(--ink-primary)] block group-hover:text-[var(--link-amber)] transition-colors">iRepair</span>
                <span class="text-xs text-[var(--ink-muted)] block mt-0.5">Gadget Service Center</span>
            </span>
        </a>

        <nav aria-label="Portal navigation" class="flex items-center gap-2">
            <a href="{{ route('home') }}" class="btn btn-q text-xs sm:text-sm min-h-[40px] px-4 rounded-lg inline-flex items-center gap-2 no-underline">
                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/></svg>
                <span>Home</span>
            </a>
        </nav>
    </div>
</header>
