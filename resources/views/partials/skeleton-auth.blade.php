{{-- TOP LOADING BAR --}}
<div class="top-loading-bar no-print" aria-hidden="true">
    <div class="top-loading-bar-fill"></div>
</div>

{{-- AUTH CARD SKELETON --}}
<div class="auth-skeleton-layer flex-1 items-center justify-center px-4 pt-6 pb-16 w-full"
     role="status"
     aria-live="polite"
     aria-busy="true"
     aria-label="Loading authentication screen">
    <span class="sr-only">Loading sign-in screen, please wait...</span>

    <div class="w-full max-w-[400px] p-8 rounded-xl border flex flex-col gap-5"
         style="background: var(--auth-card); border-color: var(--auth-border);">
        <div class="sk-auth w-20 h-20 rounded-full mx-auto"></div>
        <div class="flex flex-col items-center gap-2">
            <div class="sk-auth h-7 w-36 rounded"></div>
            <div class="sk-auth h-4 w-56 rounded"></div>
        </div>
        <div class="flex flex-col gap-2 mt-1">
            <div class="sk-auth h-4 w-16 rounded"></div>
            <div class="sk-auth h-11 w-full rounded-lg"></div>
        </div>
        <div class="flex flex-col gap-2">
            <div class="sk-auth h-4 w-20 rounded"></div>
            <div class="sk-auth h-11 w-full rounded-lg"></div>
        </div>
        <div class="flex justify-between items-center">
            <div class="sk-auth h-4 w-28 rounded"></div>
            <div class="sk-auth h-4 w-28 rounded"></div>
        </div>
        <div class="sk-auth h-11 w-full rounded-lg"></div>
    </div>
</div>

{{-- SLOW CONNECTION STATUS PILL (permanently hidden) --}}
<div class="slow-net-toast hidden" style="display: none !important;"
     role="status"
     aria-live="polite">
    <span class="w-2 h-2 rounded-full bg-[#F59E0B]"></span>
    <span>Slow connection — loading...</span>
</div>
