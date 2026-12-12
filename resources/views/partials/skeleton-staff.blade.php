{{-- TOP LOADING BAR --}}
<div class="top-loading-bar no-print" aria-hidden="true">
    <div class="top-loading-bar-fill"></div>
</div>

{{-- STAFF WORKSPACE CONTEXTUAL SKELETONS --}}
<div class="staff-skeleton-layer flex-1 min-w-0 px-8 pt-7 pb-10 flex-col gap-5 no-print"
     role="status"
     aria-live="polite"
     aria-busy="true"
     aria-label="Loading workspace content">
    <span class="sr-only">Loading page content, please wait...</span>

    {{-- VARIANT 1: DASHBOARD SKELETON --}}
    <div class="sk-variant sk-variant-dashboard flex-col gap-5">
        <div class="flex flex-wrap justify-between items-start gap-4">
            <div class="flex flex-col gap-2.5">
                <div class="sk h-10 w-56 rounded-md"></div>
                <div class="sk h-4 w-80 max-w-full rounded"></div>
            </div>
            <div class="flex gap-2.5">
                <div class="sk h-11 w-36 rounded-[5px]"></div>
                <div class="sk h-11 w-32 rounded-[5px]"></div>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3.5">
            @for($i = 0; $i < 4; $i++)
                <div class="panel px-5 py-4 border-l-4 border-l-[#F5A623]/55 flex flex-col gap-2.5">
                    <div class="sk h-9 w-20 rounded"></div>
                    <div class="sk h-4 w-36 rounded"></div>
                    <div class="sk h-3 w-28 rounded"></div>
                </div>
            @endfor
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-[1.65fr_1fr] gap-5">
            <div class="panel overflow-hidden">
                <div class="ph">
                    <div class="sk h-6 w-44 rounded"></div>
                    <div class="sk h-8 w-24 rounded"></div>
                </div>
                <div class="p-4 flex flex-col gap-3.5">
                    @for($r = 0; $r < 5; $r++)
                        <div class="flex items-center justify-between gap-4 py-2 border-b border-[var(--border-panel)] last:border-b-0">
                            <div class="flex items-center gap-3 min-w-0 flex-1">
                                <div class="sk w-9 h-9 rounded-full shrink-0"></div>
                                <div class="flex flex-col gap-2 flex-1 max-w-[260px]">
                                    <div class="sk h-4 w-3/4 rounded"></div>
                                    <div class="sk h-3 w-1/2 rounded"></div>
                                </div>
                            </div>
                            <div class="sk h-6 w-28 rounded-full hidden sm:block"></div>
                            <div class="sk h-8 w-20 rounded"></div>
                        </div>
                    @endfor
                </div>
            </div>

            <div class="flex flex-col gap-5">
                <div class="panel p-5 flex flex-col gap-3.5">
                    <div class="sk h-6 w-40 rounded"></div>
                    @for($c = 0; $c < 3; $c++)
                        <div class="flex items-center justify-between gap-3 py-2 border-t border-[var(--border-panel)]">
                            <div class="flex flex-col gap-1.5 flex-1">
                                <div class="sk h-4 w-40 rounded"></div>
                                <div class="sk h-3 w-24 rounded"></div>
                            </div>
                            <div class="sk h-6 w-16 rounded-full"></div>
                        </div>
                    @endfor
                </div>
                <div class="panel p-5 flex flex-col gap-3">
                    <div class="sk h-6 w-36 rounded"></div>
                    <div class="sk h-4 w-full rounded"></div>
                    <div class="sk h-4 w-4/5 rounded"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- VARIANT 2: TABLE / LIST MODULE SKELETON --}}
    <div class="sk-variant sk-variant-table flex-col gap-5">
        <div class="flex flex-wrap justify-between items-start gap-4">
            <div class="flex flex-col gap-2.5">
                <div class="sk h-10 w-64 rounded-md"></div>
                <div class="sk h-4 w-96 max-w-full rounded"></div>
            </div>
            <div class="flex gap-2.5 flex-wrap">
                <div class="sk h-11 w-56 rounded-[5px]"></div>
                <div class="sk h-11 w-36 rounded-[5px]"></div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach(['w-20', 'w-28', 'w-24', 'w-32', 'w-24'] as $pillWidth)
                <div class="sk h-10 {{ $pillWidth }} rounded-full"></div>
            @endforeach
        </div>

        <div class="panel overflow-hidden">
            <div class="px-4 py-3.5 bg-[var(--surface-subtle)] border-b border-[var(--border-panel)] grid grid-cols-5 gap-4">
                <div class="sk h-3.5 w-20 rounded"></div>
                <div class="sk h-3.5 w-28 rounded"></div>
                <div class="sk h-3.5 w-24 rounded"></div>
                <div class="sk h-3.5 w-20 rounded"></div>
                <div class="sk h-3.5 w-16 rounded justify-self-end"></div>
            </div>
            <div class="divide-y divide-[var(--border-row)]">
                @for($row = 0; $row < 6; $row++)
                    <div class="px-4 py-4 grid grid-cols-1 sm:grid-cols-5 gap-4 items-center">
                        <div class="flex flex-col gap-2">
                            <div class="sk h-4 w-24 rounded"></div>
                            <div class="sk h-3 w-16 rounded"></div>
                        </div>
                        <div class="flex items-center gap-2.5">
                            <div class="sk w-8 h-8 rounded-full shrink-0"></div>
                            <div class="flex flex-col gap-1.5 flex-1">
                                <div class="sk h-4 w-32 rounded"></div>
                                <div class="sk h-3 w-24 rounded"></div>
                            </div>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <div class="sk h-4 w-36 rounded"></div>
                            <div class="sk h-3 w-20 rounded"></div>
                        </div>
                        <div>
                            <div class="sk h-6 w-28 rounded-full"></div>
                        </div>
                        <div class="flex justify-end gap-2">
                            <div class="sk h-9 w-20 rounded-[5px]"></div>
                        </div>
                    </div>
                @endfor
            </div>
        </div>
    </div>

    {{-- VARIANT 3: DETAIL WORKSPACE SKELETON (FULL TICKET / COUNTER INVOICE) --}}
    <div class="sk-variant sk-variant-detail flex-col gap-5">
        <div class="flex flex-wrap justify-between items-start gap-4">
            <div class="flex flex-col gap-2.5">
                <div class="sk h-4 w-32 rounded"></div>
                <div class="sk h-10 w-72 rounded-md"></div>
                <div class="sk h-4 w-64 rounded"></div>
            </div>
            <div class="flex gap-2.5">
                <div class="sk h-11 w-32 rounded-[5px]"></div>
                <div class="sk h-11 w-40 rounded-[5px]"></div>
            </div>
        </div>

        <div class="panel p-5 flex flex-wrap gap-2.5">
            @for($s = 0; $s < 6; $s++)
                <div class="sk h-10 flex-1 min-w-[120px] rounded-[5px]"></div>
            @endfor
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-[1.5fr_1fr] gap-5">
            <div class="flex flex-col gap-5">
                <div class="panel p-6 flex flex-col gap-4">
                    <div class="sk h-6 w-48 rounded"></div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="sk h-11 w-full rounded-[5px]"></div>
                        <div class="sk h-11 w-full rounded-[5px]"></div>
                    </div>
                    <div class="sk h-24 w-full rounded-[5px]"></div>
                    <div class="sk h-11 w-40 rounded-[5px]"></div>
                </div>
                <div class="panel p-6 flex flex-col gap-3.5">
                    <div class="sk h-6 w-44 rounded"></div>
                    <div class="sk h-12 w-full rounded"></div>
                    <div class="sk h-12 w-full rounded"></div>
                </div>
            </div>
            <div class="flex flex-col gap-5">
                <div class="panel p-6 flex flex-col gap-3.5">
                    <div class="sk h-6 w-40 rounded"></div>
                    <div class="sk h-14 w-full rounded-md"></div>
                    <div class="sk h-4 w-full rounded"></div>
                    <div class="sk h-4 w-3/4 rounded"></div>
                    <div class="sk h-11 w-full rounded-[5px] mt-2"></div>
                </div>
                <div class="panel p-6 flex flex-col gap-3">
                    <div class="sk h-6 w-36 rounded"></div>
                    @for($tl = 0; $tl < 3; $tl++)
                        <div class="flex flex-col gap-1.5 py-2 border-t border-[var(--border-panel)]">
                            <div class="sk h-3 w-28 rounded"></div>
                            <div class="sk h-4 w-4/5 rounded"></div>
                        </div>
                    @endfor
                </div>
            </div>
        </div>
    </div>

    {{-- VARIANT 4: FORM / INTAKE / SETTINGS SKELETON --}}
    <div class="sk-variant sk-variant-form flex-col gap-5">
        <div class="flex flex-wrap justify-between items-start gap-4">
            <div class="flex flex-col gap-2.5">
                <div class="sk h-10 w-60 rounded-md"></div>
                <div class="sk h-4 w-96 max-w-full rounded"></div>
            </div>
            <div class="sk h-11 w-36 rounded-[5px]"></div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-[1.4fr_1fr] gap-5">
            <div class="panel p-6 flex flex-col gap-4">
                <div class="sk h-6 w-48 rounded"></div>
                <div class="flex gap-2">
                    <div class="sk h-10 w-36 rounded-full"></div>
                    <div class="sk h-10 w-36 rounded-full"></div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                    @for($f = 0; $f < 4; $f++)
                        <div class="flex flex-col gap-2">
                            <div class="sk h-3.5 w-28 rounded"></div>
                            <div class="sk h-11 w-full rounded-[5px]"></div>
                        </div>
                    @endfor
                </div>
                <div class="flex flex-col gap-2">
                    <div class="sk h-3.5 w-36 rounded"></div>
                    <div class="sk h-24 w-full rounded-[5px]"></div>
                </div>
                <div class="sk h-11 w-44 rounded-[5px] mt-1"></div>
            </div>

            <div class="panel p-6 flex flex-col gap-4">
                <div class="sk h-6 w-40 rounded"></div>
                <div class="sk h-20 w-full rounded-md"></div>
                <div class="sk h-4 w-full rounded"></div>
                <div class="sk h-4 w-5/6 rounded"></div>
                <div class="sk h-11 w-full rounded-[5px] mt-2"></div>
            </div>
        </div>
    </div>
</div>

{{-- SLIDE-OVER TICKET DRAWER SKELETON --}}
<aside class="drawer-skeleton-layer fixed top-0 right-0 bottom-0 w-[580px] max-w-full bg-[var(--surface-panel)] border-l-[3px] border-[#F5A623] shadow-[-8px_0_24px_rgba(0,0,0,0.18)] flex-col z-50 no-print"
       aria-hidden="true">
    <div class="px-6 pt-5 pb-4 border-b border-[var(--border-panel)] flex flex-col gap-3.5">
        <div class="flex justify-between items-start gap-3">
            <div class="flex flex-col gap-2">
                <div class="sk h-8 w-36 rounded"></div>
                <div class="sk h-4 w-56 rounded"></div>
            </div>
            <div class="sk h-11 w-20 rounded-[5px]"></div>
        </div>
        <div class="flex items-center gap-2.5">
            <div class="sk h-6 w-28 rounded-full"></div>
            <div class="sk h-4 w-44 rounded"></div>
        </div>
        <div class="flex flex-wrap gap-2">
            @for($dt = 0; $dt < 5; $dt++)
                <div class="sk h-10 w-24 rounded-full"></div>
            @endfor
        </div>
    </div>
    <div class="flex-1 overflow-hidden px-6 py-5 flex flex-col gap-4">
        <div class="flex flex-col gap-2">
            <div class="sk h-3.5 w-44 rounded"></div>
            <div class="flex gap-2">
                <div class="sk h-11 flex-1 rounded-[5px]"></div>
                <div class="sk h-11 w-20 rounded-[5px]"></div>
            </div>
        </div>
        <div class="flex flex-wrap gap-2 py-1">
            <div class="sk h-10 w-28 rounded-full"></div>
            <div class="sk h-10 w-28 rounded-full"></div>
            <div class="sk h-10 w-28 rounded-full"></div>
        </div>
        <div class="flex flex-col gap-2">
            @for($st = 0; $st < 5; $st++)
                <div class="sk h-9 w-full rounded-[5px]"></div>
            @endfor
        </div>
        <div class="sk h-11 w-full rounded-[5px] mt-1"></div>
    </div>
</aside>

{{-- SLOW CONNECTION STATUS PILL (permanently hidden) --}}
<div class="slow-net-toast hidden" style="display: none !important;"
     role="status"
     aria-live="polite">
    <span class="w-2 h-2 rounded-full bg-[#F5A623]"></span>
    <span>Slow connection — loading placeholders...</span>
</div>
