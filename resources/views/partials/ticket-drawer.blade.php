@if(isset($drawerTicket) && $drawerTicket)
@php
    $drawerUser = auth()->user();
    $canViewDrawerInvoice = ! $drawerUser->isTechnician() && $drawerUser->hasModuleAccess('Job orders and invoices');
    $isPaid = $drawerTicket->invoice?->isPaid() ?? false;
    $drawerHistory = $drawerTicket->previousRepairHistory;
    $nextStep = $drawerTicket->nextStepInfo();
    $displayAmount = $drawerTicket->approved_amount
        ?? $drawerTicket->latestQuotation?->estimated_total
        ?? $drawerTicket->agreed_estimate;
    $remainingQuery = request()->except(['ticket', 'dtab']);
    $closeUrl = count($remainingQuery) > 0
        ? request()->url() . '?' . http_build_query($remainingQuery)
        : request()->url();
@endphp
<div x-data="{
    open: true,
    closing: false,
    closeDrawer() {
        if (this.closing) return;
        this.closing = true;
        this.open = false;
        setTimeout(() => {
            window.location.href = @js($closeUrl);
        }, 200);
    }
}"
@keydown.escape.window="closeDrawer()">
    {{-- BACKDROP OVERLAY --}}
    <div x-show="open"
         x-transition:enter="transition-opacity ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="ticket-drawer-backdrop fixed inset-0 bg-black/40 z-30 no-print"
         @click="closeDrawer()"></div>

    <aside data-ticket-drawer
           role="dialog"
           aria-modal="true"
           aria-labelledby="drawer-ticket-title"
           x-show="open"
           x-transition:leave="transition ease-in duration-200"
           x-transition:leave-start="translate-x-0"
           x-transition:leave-end="translate-x-full"
           class="fixed top-0 right-0 bottom-0 w-[480px] max-w-full bg-white border-l-[3px] border-[#F5A623] shadow-[-8px_0_24px_rgba(0,0,0,0.18)] flex flex-col z-40 no-print">
        {{-- DRAWER HEADER --}}
        <header class="px-6 pt-5 pb-4 border-b border-[#E3DFD5] flex flex-col gap-3">
            <div class="flex justify-between items-start gap-3">
                <div class="min-w-0">
                    <span class="hint text-xs font-semibold uppercase tracking-wider">Quick view</span>
                    <h2 id="drawer-ticket-title" class="hd text-[28px] leading-tight mt-0.5">{{ $drawerTicket->ticket_number }}</h2>
                    <div class="hint text-sm truncate">
                        {{ $drawerTicket->customer?->name ?? 'Customer' }} · {{ $drawerTicket->device?->brand_model ?? 'Device' }}
                    </div>
                </div>
                <a href="{{ $closeUrl }}" @click.prevent="closeDrawer()" class="btn btn-q shrink-0">Close</a>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <span class="{{ $drawerTicket->chipClass() }}">{{ $drawerTicket->status }}</span>
                <span class="{{ $drawerTicket->quotationChipClass() }}">
                    Quotation: {{ $drawerTicket->quotation_status }}
                    @if($drawerTicket->approved_quotation_version)
                        (v{{ $drawerTicket->approved_quotation_version }})
                    @endif
                </span>
                <span class="{{ $isPaid ? 'chip rd' : 'chip wp' }}">{{ $isPaid ? 'Paid' : 'Unpaid' }}</span>
                @if($drawerUser->isManager())
                    <span class="chip dg">Read-only</span>
                @endif
            </div>
        </header>

        {{-- QUICK VIEW BODY (READ-ONLY SUMMARY) --}}
        <div class="tab-content-pane flex-1 overflow-y-auto px-6 py-5 flex flex-col gap-4">
            {{-- ASSIGNMENT, SCHEDULE & NEXT STEP --}}
            <div class="grid grid-cols-2 gap-3 p-3.5 rounded-md bg-[#FBFAF7] border border-[#E3DFD5] text-sm">
                <div>
                    <div class="hint text-xs">Assigned technician</div>
                    <div class="font-semibold">{{ $drawerTicket->technician?->name ?? 'Unassigned' }}</div>
                </div>
                <div>
                    <div class="hint text-xs">Estimated completion</div>
                    <div class="font-semibold">{{ $drawerTicket->formattedDue() }}</div>
                </div>
                <div>
                    <div class="hint text-xs">Next workflow step</div>
                    <div class="font-semibold">{{ $nextStep['label'] }}</div>
                </div>
                <div>
                    <div class="hint text-xs">Intake date</div>
                    <div class="font-semibold">{{ $drawerTicket->created_at?->format('M j, Y') ?? '—' }}</div>
                </div>
            </div>

            {{-- CUSTOMER & DEVICE INFO --}}
            <section class="flex flex-col gap-2 text-sm">
                <h3 class="font-bold text-xs uppercase tracking-wider hint m-0">Customer &amp; device</h3>
                <div class="grid grid-cols-2 gap-x-4 gap-y-2 py-2.5 border-y border-[#E6EAE4]">
                    <div>
                        <div class="hint text-xs">Customer</div>
                        <div class="font-semibold">{{ $drawerTicket->customer?->name ?? '—' }}</div>
                        @if($drawerTicket->customer?->mobile)
                            <div class="hint text-xs">{{ $drawerTicket->customer->mobile }}</div>
                        @endif
                    </div>
                    <div>
                        <div class="hint text-xs">Device</div>
                        <div class="font-semibold">{{ $drawerTicket->device?->brand_model ?? '—' }}</div>
                        <div class="hint text-xs">
                            {{ $drawerTicket->device?->type }}{{ $drawerTicket->device?->serial_imei ? ' · '.$drawerTicket->device->serial_imei : '' }}
                        </div>
                    </div>
                    @if($drawerTicket->device?->accessories)
                        <div class="col-span-2">
                            <span class="hint text-xs">Accessories left:</span>
                            <span class="font-medium text-xs">{{ $drawerTicket->device->accessories }}</span>
                        </div>
                    @endif
                </div>
            </section>

            {{-- PROBLEM & PREVIOUS REPAIR HISTORY --}}
            <section class="flex flex-col gap-2.5 text-sm">
                <div>
                    <h3 class="font-bold text-xs uppercase tracking-wider hint m-0">Problem reported</h3>
                    <p class="mt-1 mb-0">{{ $drawerTicket->problem_description }}</p>
                </div>

                @if($drawerHistory)
                    <div class="p-3 rounded-md bg-[#FBFAF7] border border-[#E3DFD5] text-xs flex flex-col gap-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold">Previous repair history</span>
                            <span class="{{ $drawerHistory->has_previous_repair === 'yes' ? 'chip wp' : 'chip rc' }}">
                                {{ $drawerHistory->answerLabel() }}
                            </span>
                        </div>
                        @if($drawerHistory->has_previous_repair === 'yes')
                            <div>Previous issue: {{ $drawerHistory->previous_problem ?: 'Not provided' }}</div>
                            @if($drawerHistory->previous_repair_performed)
                                <div class="hint">Prior work: {{ $drawerHistory->previous_repair_performed }}</div>
                            @endif
                        @endif
                    </div>
                @endif
            </section>

            {{-- DIAGNOSIS SNAPSHOT (IF RECORDED) --}}
            @if($drawerTicket->findings || $drawerTicket->recommended_repair)
                <section class="flex flex-col gap-2 p-3.5 rounded-md bg-[#FBFAF7] border border-[#E3DFD5] text-sm">
                    <h3 class="font-bold text-xs uppercase tracking-wider hint m-0">Diagnosis summary</h3>
                    @if($drawerTicket->findings)
                        <div>
                            <div class="hint text-xs">Identified technical problem</div>
                            <div>{{ $drawerTicket->findings }}</div>
                        </div>
                    @endif
                    @if($drawerTicket->recommended_repair)
                        <div>
                            <div class="hint text-xs">Recommended repair</div>
                            <div>{{ $drawerTicket->recommended_repair }}</div>
                        </div>
                    @endif
                </section>
            @endif

            {{-- WORKBENCH RECORD COUNTS & AMOUNT --}}
            <div class="flex items-center justify-between px-4 py-3 bg-[#111] text-white rounded-md">
                <div>
                    <div class="text-xs text-[#D9D4C7]">
                        {{ $drawerTicket->approved_amount !== null ? 'Approved quotation' : ($drawerTicket->latestQuotation ? 'Latest estimate' : 'Estimate') }}
                    </div>
                    <div class="text-xs text-[#D9D4C7] mt-0.5">
                        {{ $drawerTicket->parts_used_count ?? 0 }} parts · {{ $drawerTicket->photos_count ?? 0 }} photos · {{ $drawerTicket->messages_count ?? 0 }} messages
                    </div>
                </div>
                <span class="hd text-xl text-[#F5A623] tabular-nums">
                    {{ $displayAmount !== null ? '₱'.number_format((float) $displayAmount, 2) : 'Pending' }}
                </span>
            </div>

            {{-- PORTAL TRACKING REFERENCE --}}
            <div class="px-3.5 py-2.5 rounded-md bg-[#F1EFEA] text-xs flex items-center justify-between gap-2">
                <span>Customer portal tracking: <strong>{{ $drawerTicket->ticket_number }}</strong></span>
            </div>
        </div>

        {{-- STICKY FOOTER CTA --}}
        <footer class="px-6 py-4 border-t border-[#E3DFD5] bg-[#FBFAF7] flex flex-wrap gap-2.5 items-center">
            <a href="{{ route('repairs.show', $drawerTicket) }}" class="btn btn-p flex-1 justify-center">
                Open Repair Workbench
            </a>
            @if($canViewDrawerInvoice && $drawerTicket->invoice)
                <a href="{{ route('invoices.show', $drawerTicket->invoice) }}" class="btn btn-q">
                    View invoice
                </a>
            @endif
        </footer>
    </aside>
</div>
@endif
