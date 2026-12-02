{{-- TOP LOADING BAR --}}
<div class="top-loading-bar no-print" aria-hidden="true">
    <div class="top-loading-bar-fill"></div>
</div>

{{-- CUSTOMER PORTAL SKELETON --}}
<div class="portal-skeleton-layer w-full px-4 sm:px-6 lg:px-8 pt-6 pb-12 flex-col gap-5 no-print"
     role="status"
     aria-live="polite"
     aria-busy="true"
     aria-label="Loading repair tracker">
    <span class="sr-only">Loading repair details, please wait...</span>

    <div class="panel p-5 sm:p-6 flex flex-col gap-4">
        <div class="flex flex-col gap-2">
            <div class="sk h-3.5 w-24 rounded"></div>
            <div class="sk h-7 w-56 rounded"></div>
            <div class="sk h-3.5 w-48 rounded"></div>
        </div>
        <div class="flex flex-col gap-2.5">
            <div class="sk h-2.5 w-full rounded-full"></div>
            <div class="sk h-3.5 w-44 rounded"></div>
        </div>
    </div>

    <div class="flex gap-2 border-b border-[var(--border-panel)] pb-2">
        <div class="sk h-9 flex-1 rounded"></div>
        <div class="sk h-9 flex-1 rounded"></div>
        <div class="sk h-9 flex-1 rounded"></div>
    </div>

    <div class="panel p-5 flex flex-col gap-3">
        <div class="sk h-6 w-36 rounded"></div>
        <div class="grid grid-cols-2 gap-2">
            @for($i = 0; $i < 6; $i++)
                <div class="sk h-9 w-full rounded-md"></div>
            @endfor
        </div>
    </div>

    <div class="panel p-5 flex flex-col gap-3">
        <div class="sk h-6 w-40 rounded"></div>
        <div class="sk h-4 w-full rounded"></div>
        <div class="sk h-4 w-4/5 rounded"></div>
        <div class="sk h-12 w-full rounded-md mt-1"></div>
    </div>
</div>

{{-- SLOW CONNECTION STATUS PILL (permanently hidden) --}}
<div class="slow-net-toast hidden" style="display: none !important;"
     role="status"
     aria-live="polite">
    <span class="w-2 h-2 rounded-full bg-[#F5A623]"></span>
    <span>Slow connection — loading repair status...</span>
</div>
