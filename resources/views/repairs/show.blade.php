@extends('layouts.staff')
@section('title', 'Repair ticket ' . $ticket->ticket_number)
@section('crumb')
    <a href="{{ route('repairs.index') }}" class="hint text-sm no-underline hover:underline">Repairs</a>
    <span class="hint" aria-hidden="true">/</span>
    <span>{{ $ticket->ticket_number }}</span>
@endsection

@section('content')
@php
    $user = auth()->user();
    $canEdit = $user->can('update', $ticket);
    $canManageQuotation = $user->can('manageQuotation', $ticket);
    $canPerformRepair = $user->can('performRepair', $ticket);
    $canAssignTechnician = $user->can('assignTechnician', $ticket);
    $canCancelTicket = $user->can('cancel', $ticket);
    $canViewInvoice = ! $user->isTechnician() && $user->hasModuleAccess('Job orders and invoices');
    $isPaid = $ticket->invoice?->isPaid() ?? false;
    $flow = \App\Models\RepairTicket::FLOW;
    $flowGroup = $ticket->statusGroup();
    $flowIndex = array_search($flowGroup, $flow, true);
    $latestQuotation = $ticket->quotations->first();
    $pendingQuotation = $latestQuotation && $latestQuotation->isPending() ? $latestQuotation : null;
    $repairAuthorized = $ticket->hasApprovedQuotation() && ! $ticket->hasPendingRevision() && ! $ticket->isDeclined() && ! $ticket->isCancelled() && $ticket->technician_id !== null;
    $nextQuoteVersion = ($ticket->quotations->max('version') ?? 0) + 1;
    $nextStatus = $ticket->nextStatus();
    if ($nextStatus !== null && in_array($nextStatus, \App\Models\RepairTicket::ASSIGNMENT_REQUIRED_STATUSES, true) && (! $repairAuthorized || ! $canPerformRepair)) {
        $nextStatus = null;
    }
    $nextLabel = $nextStatus ? $ticket->nextActionLabel() : null;
    $history = $ticket->previousRepairHistory;
    $otherDeviceTickets = $ticket->device
        ? $ticket->device->repairTickets->where('id', '!=', $ticket->id)->sortByDesc('id')
        : collect();
    $otherDeviceHistories = $ticket->device
        ? $ticket->device->repairHistories->where('repair_ticket_id', '!=', $ticket->id)->sortByDesc('id')
        : collect();
    $nextStep = $ticket->nextStepInfo();
    $hasQuoteErrors = $errors->hasAny(['identified_problem', 'recommended_repair', 'parts_cost', 'labor_cost', 'service_fee', 'discount', 'revision_reason', 'quotation']);
    $hasPartErrors = $errors->hasAny(['part_id', 'quantity']);
    $hasPhotoErrors = $errors->hasAny(['photo', 'stage']);
    $defaultTab = 'diagnosis';
    if ($hasQuoteErrors || $pendingQuotation || $ticket->statusGroup() === \App\Models\RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL) {
        $defaultTab = 'estimate';
    } elseif ($hasPartErrors || ($ticket->hasApprovedQuotation() && $ticket->technician_id !== null)) {
        $defaultTab = 'repair';
    } elseif ($hasPhotoErrors) {
        $defaultTab = 'media';
    }
@endphp

<div class="flex-1 min-w-0 flex flex-col" x-data="{
    activeTab: @js($defaultTab),
    labelOpen: false,
    slipOpen: false,
    docKind: null,
    docTitles: { job: 'Job order', receipt: 'Repair receipt', invoice: 'Invoice', official: 'Official receipt' },
    docPrefixes: { job: 'JO-', receipt: 'RR-', invoice: 'INV-', official: 'OR-' },
    lightboxPhoto: null,
    addPartOpen: @js($hasPartErrors),
    quoteFormOpen: @js($canManageQuotation && ($ticket->quotations->isEmpty() || $hasQuoteErrors)),
    selectedStatus: @js($ticket->status),
    cancelOpen: false,
    deletePhotoUrl: null,
    deletePhotoLabel: ''
}">
    <main class="flex-1 min-w-0 w-full max-w-[1440px] mx-auto px-4 sm:px-7 pt-5 pb-12 flex flex-col gap-4"
          :class="(labelOpen || slipOpen || docKind !== null || lightboxPhoto !== null || deletePhotoUrl !== null) ? 'no-print' : ''">
        {{-- HEADER --}}
        <header class="flex flex-wrap gap-3 items-center justify-between">
            <div>
                <div class="flex items-center gap-2.5 no-print mb-1">
                    <a href="{{ route('repairs.index') }}" class="hint text-xs no-underline hover:underline inline-flex items-center gap-1">
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
                        Back to repairs
                    </a>
                    @if($user->isManager())
                        <span class="chip ur">Operations Manager</span>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="hd text-[24px] sm:text-[28px] leading-[1.12] m-0">{{ $ticket->ticket_number }}</h1>
                    <span class="{{ $ticket->chipClass() }}">{{ $ticket->status }}</span>
                </div>
                <p class="hint mt-1 mb-0 text-sm">
                    {{ $ticket->deviceSummaryLabel() }} · {{ $ticket->customer?->name ?? 'Customer' }} · Due {{ $ticket->due_date ? $ticket->due_date->format('j M Y') : $ticket->formattedDue() }}
                </p>
            </div>
            <div class="flex gap-2 flex-wrap no-print">
                <button type="button" class="btn btn-q h-9 px-3 text-xs" @click="slipOpen = true">Customer slip</button>
                @if($canViewInvoice && $ticket->invoice)
                    <a href="{{ route('invoices.show', $ticket->invoice) }}" class="btn btn-q h-9 px-3 text-xs">View invoice</a>
                @elseif($canViewInvoice)
                    <a href="{{ route('invoices.for-ticket', $ticket) }}" class="btn btn-q h-9 px-3 text-xs">View invoice</a>
                @endif
            </div>
        </header>

        {{-- COMPACT STEP PROGRESS --}}
        <section aria-label="Repair workflow steps" class="flex flex-wrap items-center gap-1.5 text-xs">
            @foreach($flow as $idx => $stepName)
                @php
                    $isCurrent = $flowGroup === $stepName && ! $ticket->isDeclined() && ! $ticket->isCancelled();
                    $isDone = ! $ticket->isDeclined() && ! $ticket->isCancelled() && $flowIndex !== false && $idx < $flowIndex;
                @endphp
                <div class="px-2.5 py-1.5 rounded-md border {{ $isCurrent ? 'bg-[#111] border-[#111] text-[#F5A623] font-semibold' : ($isDone ? 'bg-[#FFF3DA] border-[#E5D3A8] text-[#15211D]' : 'bg-white border-[#E3DFD5] text-[#7A7467]') }}" @if($isCurrent) aria-current="step" @endif>
                    {{ $idx + 1 }}. {{ $stepName }}
                </div>
            @endforeach
        </section>

        @if($ticket->statusGroup() === \App\Models\RepairTicket::STATUS_ON_HOLD || $ticket->isDeclined() || $ticket->isCancelled())
            <div class="panel px-4 py-2.5 text-sm font-semibold {{ $ticket->statusGroup() === \App\Models\RepairTicket::STATUS_ON_HOLD ? 'bg-[#FFF3DA] text-[#6B4A00]' : 'bg-[#FCE8E6] text-[#9A2A14]' }}">
                @if($ticket->isCancelled())
                    Repair Cancelled{{ $ticket->cancellation_reason ? ': '.$ticket->cancellation_reason : '' }}
                @elseif($ticket->isDeclined())
                    Estimate Declined — Device ready for return without repair charge.
                @else
                    Repair On Hold — Waiting for parts, information, or additional customer approval.
                @endif
            </div>
        @endif

        {{-- GUIDED WORKFLOW NEXT-STEP BANNER --}}
        @if($canEdit || $canAssignTechnician)
            <div class="panel px-4 py-2.5 flex items-center justify-between gap-3 flex-wrap border-l-4 border-l-[#F5A623] text-sm no-print">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-bold">Next step:</span>
                    <span>{{ $nextStep['label'] }}</span>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    @if($canAssignTechnician && $ticket->hasApprovedQuotation() && $ticket->technician_id === null && ! $ticket->isClosed())
                        <a href="#manager-assignment-heading" class="btn btn-p min-h-[36px] text-xs px-3.5">
                            Assign repair technician →
                        </a>
                    @elseif($nextStatus && $nextStatus !== \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP)
                        <form action="{{ route('repairs.status', $ticket) }}" method="POST" class="m-0">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ $nextStatus }}">
                            <input type="hidden" name="notify_customer" value="1">
                            <button type="submit" class="btn btn-p min-h-[36px] text-xs px-3.5">{{ $nextLabel }}</button>
                        </form>
                    @elseif($nextStatus === \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP && $canPerformRepair)
                        <button type="button" @click="activeTab = 'repair'" class="btn btn-p min-h-[36px] text-xs px-3.5">
                            Complete repair &amp; mark Ready for Pickup →
                        </button>
                    @elseif($pendingQuotation)
                        <button type="button" @click="activeTab = 'estimate'" class="btn btn-p min-h-[36px] text-xs px-3.5">
                            Review Estimate v{{ $pendingQuotation->version }} →
                        </button>
                    @elseif($canManageQuotation && ! $ticket->hasApprovedQuotation() && ! $ticket->isDeclined())
                        <button type="button" @click="activeTab = 'estimate'; quoteFormOpen = true" class="btn btn-p min-h-[36px] text-xs px-3.5">
                            Prepare Estimate v{{ $nextQuoteVersion }} →
                        </button>
                    @endif
                </div>
            </div>
        @endif

        {{-- CLEAN WORKBENCH TABS --}}
        <nav aria-label="Workbench sections" class="flex flex-wrap gap-1.5 border-b border-[#E3DFD5] pb-2 no-print">
            <button type="button" @click="activeTab = 'diagnosis'"
                    class="tab-pill" :class="activeTab === 'diagnosis' ? 'active' : ''">
                1. Intake &amp; Diagnosis
            </button>
            <button type="button" @click="activeTab = 'estimate'"
                    class="tab-pill" :class="activeTab === 'estimate' ? 'active' : ''">
                2. Estimate &amp; Approval ({{ $ticket->quotations->count() }})
            </button>
            <button type="button" @click="activeTab = 'repair'"
                    class="tab-pill" :class="activeTab === 'repair' ? 'active' : ''">
                3. Repair &amp; Parts ({{ $ticket->partsUsed->count() }})
            </button>
            <button type="button" @click="activeTab = 'media'"
                    class="tab-pill" :class="activeTab === 'media' ? 'active' : ''">
                4. Photos &amp; Messages ({{ $ticket->photos->count() + $ticket->messages->count() }})
            </button>
        </nav>

        {{-- TWO-COLUMN WORKBENCH --}}
        <div class="workbench-grid">
            {{-- LEFT COLUMN: TABBED WORKSPACE --}}
            <div class="min-w-0 flex flex-col gap-5">

                {{-- TAB 1: INTAKE & DIAGNOSIS --}}
                <div x-show="activeTab === 'diagnosis'" class="flex flex-col gap-5">
                @if($ticket->ticketDevices->isNotEmpty())
                    <section class="panel p-6 flex flex-col gap-4" aria-labelledby="ticket-devices-heading">
                        <div class="flex justify-between items-start gap-3 flex-wrap">
                            <div>
                                <h2 id="ticket-devices-heading" class="hd h2 m-0">
                                    Devices in {{ $ticket->ticket_number }} ({{ $ticket->ticketDevices->count() }})
                                </h2>
                                <p class="hint text-xs mt-1 mb-0">Each device under this reference number tracks its own individual repair status.</p>
                            </div>
                            @if($ticket->ticketDevices->count() > 1)
                                <span class="chip dg">Multi-device repair</span>
                            @endif
                        </div>

                        <div class="flex flex-col gap-3">
                            @foreach($ticket->ticketDevices as $tIdx => $tDev)
                                @php
                                    $devModel = $tDev->device;
                                    $canUpdateThisDevice = $canEdit && ! $ticket->isClosed();
                                @endphp
                                <article class="rounded-lg border border-[#E3DFD5] bg-[#FBFAF7] p-4 flex flex-col gap-3">
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="text-xs font-bold uppercase tracking-wider text-[var(--ink-muted)]">Device {{ $tIdx + 1 }}</span>
                                                <h3 class="hd text-base m-0">{{ $devModel?->brand_model ?? 'Device' }}</h3>
                                                @if($devModel?->type)
                                                    <span class="hint text-xs">({{ $devModel->type }})</span>
                                                @endif
                                            </div>
                                            <div class="hint text-xs mt-0.5">
                                                Serial/IMEI: {{ $devModel?->serial_imei ?: 'Not recorded' }}
                                                · Accessories: {{ $devModel?->accessories ?: 'None' }}
                                            </div>
                                        </div>
                                        <span class="{{ $tDev->chipClass() }}">{{ $tDev->status }}</span>
                                    </div>

                                    <div class="text-sm">
                                        <span class="hint text-xs font-semibold block">Reported problem</span>
                                        <div>{{ $tDev->problem_description }}</div>
                                    </div>

                                    @if($tDev->findings || $tDev->work_performed)
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs bg-white border border-[#E3DFD5] rounded p-3">
                                            @if($tDev->findings)
                                                <div>
                                                    <span class="hint font-semibold block">Findings</span>
                                                    <span>{{ $tDev->findings }}</span>
                                                </div>
                                            @endif
                                            @if($tDev->work_performed)
                                                <div>
                                                    <span class="hint font-semibold block">Work performed</span>
                                                    <span>{{ $tDev->work_performed }}</span>
                                                </div>
                                            @endif
                                        </div>
                                    @endif

                                    @if($canUpdateThisDevice)
                                        <form action="{{ route('repairs.devices.status', [$ticket, $tDev]) }}" method="POST" class="pt-2 border-t border-[#E6EAE4] grid grid-cols-1 sm:grid-cols-[190px_1fr_auto] gap-2 items-end no-print">
                                            @csrf
                                            @method('PATCH')
                                            <div class="fld">
                                                <label for="dev-st-{{ $tDev->id }}">Device status</label>
                                                <select id="dev-st-{{ $tDev->id }}" name="status" class="input-box bg-white h-9 text-xs">
                                                    @foreach([
                                                        \App\Models\RepairTicket::STATUS_DIAGNOSING,
                                                        \App\Models\RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
                                                        \App\Models\RepairTicket::STATUS_ASSIGNED,
                                                        \App\Models\RepairTicket::STATUS_IN_PROGRESS,
                                                        \App\Models\RepairTicket::STATUS_ON_HOLD,
                                                        \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP,
                                                    ] as $devOpt)
                                                        <option value="{{ $devOpt }}" @selected($tDev->status === $devOpt)>{{ $devOpt }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="fld">
                                                <label for="dev-note-{{ $tDev->id }}">Device findings / work note (optional)</label>
                                                <input id="dev-note-{{ $tDev->id }}" name="work_performed" type="text" class="input-box bg-white h-9 text-xs" value="{{ $tDev->work_performed }}" placeholder="e.g. Replaced OLED screen and tested touch">
                                            </div>
                                            <button type="submit" class="btn btn-q h-9 px-3.5 text-xs shrink-0">Update device</button>
                                        </form>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- 1. CUSTOMER-REPORTED PROBLEM & PREVIOUS REPAIR HISTORY --}}
                <section class="panel p-6 flex flex-col gap-4" aria-labelledby="customer-reported-heading">
                    <div class="flex justify-between items-start gap-3 flex-wrap">
                        <div>
                            <h2 id="customer-reported-heading" class="hd h2 m-0">Customer-reported problem &amp; history</h2>
                            @if($ticket->created_at)
                                <p class="hint text-xs mt-1 mb-0">Recorded {{ $ticket->created_at->format('M j, Y g:i a') }}</p>
                            @endif
                        </div>
                        <span class="chip rc">Customer intake</span>
                    </div>

                    <div class="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3 p-3.5 rounded-md bg-[#FBFAF7] border border-[#E3DFD5] text-sm">
                        <div>
                            <div class="hint text-xs">Customer</div>
                            <div class="font-semibold">{{ $ticket->customer?->name ?? '—' }}</div>
                            <div class="hint text-xs">
                                {{ $ticket->customer?->mobile ?? '—' }}{{ $ticket->customer?->email ? ' · '.$ticket->customer->email : '' }}
                            </div>
                        </div>
                        <div>
                            <div class="hint text-xs">Device</div>
                            <div class="font-semibold">{{ $ticket->deviceSummaryLabel() }}</div>
                            <div class="hint text-xs">{{ $ticket->device?->type }}{{ $ticket->device?->serial_imei ? ' · '.$ticket->device->serial_imei : '' }}</div>
                        </div>
                        <div>
                            <div class="hint text-xs">Accessories left</div>
                            <div class="font-semibold">{{ $ticket->device?->accessories ?: 'None recorded' }}</div>
                        </div>
                    </div>

                    <div>
                        <div class="hint text-xs font-semibold">Problem reported by customer</div>
                        <p class="mt-1 mb-0 text-[15px]">{{ $ticket->problem_description }}</p>
                    </div>

                    {{-- PREVIOUS REPAIR HISTORY --}}
                    <div class="pt-3 border-t border-[#E6EAE4] flex flex-col gap-2.5">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <h3 class="font-bold text-sm m-0">Previous repair history (customer-reported)</h3>
                            @if($history)
                                <span class="{{ $history->has_previous_repair === 'yes' ? 'chip wp' : 'chip rc' }}">
                                    Repaired before: {{ $history->answerLabel() }}
                                </span>
                            @else
                                <span class="hint text-xs">Not recorded on this ticket</span>
                            @endif
                        </div>

                        @if($history && $history->has_previous_repair === 'yes')
                            <div class="grid grid-cols-[repeat(auto-fit,minmax(210px,1fr))] gap-3 p-3.5 rounded-md bg-[#FDFBF7] border border-[#E3DFD5] text-sm">
                                <div>
                                    <div class="hint text-xs">Previous problem</div>
                                    <div class="font-medium">{{ $history->previous_problem ?: 'Not provided' }}</div>
                                </div>
                                <div>
                                    <div class="hint text-xs">Previous repair performed</div>
                                    <div class="font-medium">{{ $history->previous_repair_performed ?: 'Not provided' }}</div>
                                </div>
                                <div>
                                    <div class="hint text-xs">Approximate date</div>
                                    <div class="font-medium">{{ $history->previous_repair_date ?: 'Not provided' }}</div>
                                </div>
                                <div>
                                    <div class="hint text-xs">Previous repair provider</div>
                                    <div class="font-medium">{{ $history->previous_repair_provider ?: 'Not provided' }}</div>
                                </div>
                                <div>
                                    <div class="hint text-xs">Related to current issue?</div>
                                    <div class="font-medium">{{ $history->sameProblemLabel() }}</div>
                                </div>
                                <div>
                                    <div class="hint text-xs">Additional information</div>
                                    <div class="font-medium">{{ $history->additional_info ?: 'None provided' }}</div>
                                </div>
                            </div>
                            <p class="hint text-xs m-0">Customer-reported details are informational only and are not treated as confirmed technical findings.</p>
                        @endif

                        @if($otherDeviceTickets->isNotEmpty() || $otherDeviceHistories->isNotEmpty())
                            <div class="pt-2 border-t border-[#E6EAE4]">
                                <div class="hint text-xs font-semibold mb-1.5">Prior shop records for this device (preserved)</div>
                                <div class="flex flex-col gap-1.5 text-sm">
                                    @foreach($otherDeviceTickets as $pastTicket)
                                        <div class="flex items-center justify-between gap-2 py-1 border-b border-[#E6EAE4] last:border-b-0">
                                            <div>
                                                @if($user->can('view', $pastTicket))
                                                    <a href="{{ route('repairs.show', $pastTicket) }}" class="lk">{{ $pastTicket->ticket_number }}</a>
                                                @else
                                                    <span class="font-semibold">{{ $pastTicket->ticket_number }}</span>
                                                @endif
                                                <span class="hint ml-1">{{ $pastTicket->problem_description }}</span>
                                            </div>
                                            <span class="{{ $pastTicket->chipClass() }}">{{ $pastTicket->status }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </section>

                {{-- 2. INITIAL DEVICE INSPECTION & TECHNICAL DIAGNOSIS --}}
                <section class="panel p-6 flex flex-col gap-4" aria-labelledby="diagnosis-heading">
                    <div class="flex justify-between items-start gap-3 flex-wrap">
                        <div>
                            <h2 id="diagnosis-heading" class="hd h2 m-0">Technical inspection &amp; diagnosis</h2>
                            <p class="hint text-xs mt-1 mb-0">Confirmed bench inspection findings by the assigned technician.</p>
                        </div>
                        <span class="chip dg">Technician findings</span>
                    </div>

                    @if($canEdit)
                        <form action="{{ route('repairs.details', $ticket) }}" method="POST" class="flex flex-col gap-4">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="inspection_form" value="1">

                            <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-x-5 gap-y-1">
                                <label class="flex items-center gap-2.5 min-h-[40px] font-medium cursor-pointer text-sm">
                                    <input type="checkbox" name="powers_on" value="1" class="w-[18px] h-[18px] accent-[#C77700]" @checked($ticket->powers_on)>
                                    Powers on
                                </label>
                                <label class="flex items-center gap-2.5 min-h-[40px] font-medium cursor-pointer text-sm">
                                    <input type="checkbox" name="accessories_received" value="1" class="w-[18px] h-[18px] accent-[#C77700]" @checked($ticket->accessories_received)>
                                    Charger and case received
                                </label>
                                <label class="flex items-center gap-2.5 min-h-[40px] font-medium cursor-pointer text-sm">
                                    <input type="checkbox" name="sim_sd_removed" value="1" class="w-[18px] h-[18px] accent-[#C77700]" @checked($ticket->sim_sd_removed)>
                                    SIM and memory card removed
                                </label>
                                <label class="flex items-center gap-2.5 min-h-[40px] font-medium cursor-pointer text-sm">
                                    <input type="checkbox" name="backup_offered" value="1" class="w-[18px] h-[18px] accent-[#C77700]" @checked($ticket->backup_offered)>
                                    Backup offered to customer
                                </label>
                            </div>

                            @php $faultHints = $ticket->suggestedFaults(); @endphp
                            @if(count($faultHints) > 0)
                                <div class="flex flex-wrap gap-2 items-center pt-1">
                                    <span class="hint text-xs">Suggested fault hints:</span>
                                    @foreach($faultHints as $fh)
                                        <span class="chip dg">{{ $fh }}</span>
                                    @endforeach
                                </div>
                            @endif

                            <div class="fld">
                                <label for="find">Initial diagnosis &amp; identified problem</label>
                                <textarea class="input-box" id="find" name="findings" rows="3" placeholder="Confirmed technical findings from bench testing and inspection">{{ $ticket->findings }}</textarea>
                            </div>

                            <div class="fld">
                                <label for="rec-rep">Recommended repair solution</label>
                                <textarea class="input-box" id="rec-rep" name="recommended_repair" rows="2" placeholder="Recommended component replacement or repair procedure">{{ $ticket->recommended_repair }}</textarea>
                            </div>

                            <div class="fld">
                                <label for="plain">Plain explanation (shown to customer on tracking portal)</label>
                                <textarea class="input-box" id="plain" name="customer_explanation" rows="2" placeholder="Everyday language explaining what needs to be fixed">{{ $ticket->customer_explanation }}</textarea>
                            </div>

                            <div class="flex justify-end pt-1">
                                <button type="submit" class="btn btn-p">Save inspection &amp; diagnosis</button>
                            </div>
                        </form>
                    @else
                        {{-- READ-ONLY MONITORING VIEW FOR MANAGER / RELEASED TICKET --}}
                        <div class="flex flex-wrap gap-2 text-xs">
                            <span class="chip {{ $ticket->powers_on ? 'rd' : 'rc' }}">Powers on: {{ $ticket->powers_on ? 'Yes' : 'No' }}</span>
                            <span class="chip {{ $ticket->accessories_received ? 'rd' : 'rc' }}">Accessories: {{ $ticket->accessories_received ? 'Yes' : 'No' }}</span>
                            <span class="chip {{ $ticket->sim_sd_removed ? 'rd' : 'rc' }}">SIM/SD removed: {{ $ticket->sim_sd_removed ? 'Yes' : 'No' }}</span>
                            <span class="chip {{ $ticket->backup_offered ? 'rd' : 'rc' }}">Backup offered: {{ $ticket->backup_offered ? 'Yes' : 'No' }}</span>
                        </div>
                        <div class="grid grid-cols-1 gap-3 text-sm">
                            <div>
                                <div class="hint text-xs font-semibold">Identified technical problem</div>
                                <div class="mt-0.5">{{ $ticket->findings ?: 'No technical findings recorded yet.' }}</div>
                            </div>
                            <div>
                                <div class="hint text-xs font-semibold">Recommended repair</div>
                                <div class="mt-0.5">{{ $ticket->recommended_repair ?: 'Not recorded yet.' }}</div>
                            </div>
                            <div>
                                <div class="hint text-xs font-semibold">Customer explanation</div>
                                <div class="mt-0.5">{{ $ticket->customer_explanation ?: 'Not recorded yet.' }}</div>
                            </div>
                        </div>
                    @endif
                </section>
                </div>

                {{-- TAB 2: ESTIMATE & APPROVAL --}}
                <div x-show="activeTab === 'estimate'" x-cloak class="flex flex-col gap-5">
                {{-- 3. VERSIONED REPAIR QUOTATIONS & CUSTOMER APPROVAL (STEPS 5, 6, 8) --}}
                <section class="panel p-6 flex flex-col gap-4" aria-labelledby="quotations-heading">
                    <div class="flex justify-between items-start gap-3 flex-wrap">
                        <div>
                            <h2 id="quotations-heading" class="hd h2 m-0">Repair quotation &amp; customer approval</h2>
                            <p class="hint text-xs mt-1 mb-0">
                                Every estimate and revision is versioned. Normal repair work requires recorded customer approval.
                            </p>
                        </div>
                        @if($canManageQuotation)
                            <button type="button" class="btn btn-q min-h-[38px] px-3.5 text-xs" @click="quoteFormOpen = !quoteFormOpen">
                                <span x-text="quoteFormOpen ? 'Hide quotation form' : '{{ $ticket->quotations->isEmpty() ? 'Prepare estimate (v1)' : 'Prepare revised quotation (v'.$nextQuoteVersion.')' }}'">
                                    {{ $ticket->quotations->isEmpty() ? 'Prepare estimate (v1)' : 'Prepare revised quotation (v'.$nextQuoteVersion.')' }}
                                </span>
                            </button>
                        @endif
                    </div>

                    {{-- ACTIVE PENDING APPROVAL PROMPT --}}
                    @if($canManageQuotation && $pendingQuotation)
                        <div class="p-4 rounded-lg bg-[#FFF8E8] border-2 border-[#F5A623] flex flex-col gap-3">
                            <div class="flex items-start justify-between gap-2 flex-wrap">
                                <div>
                                    <div class="font-bold text-sm text-[#15211D]">
                                        Customer approval required — Quotation v{{ $pendingQuotation->version }}
                                    </div>
                                    <p class="hint text-xs mt-0.5 mb-0">
                                        Ask the customer: <strong>"Do you agree with the estimated repair cost (₱{{ number_format((float) $pendingQuotation->estimated_total, 2) }}) and the proposed repair?"</strong>
                                        Record their verbal or in-person decision below (no electronic signature required).
                                    </p>
                                </div>
                                <span class="hd text-2xl tabular-nums text-[#15211D]">₱{{ number_format((float) $pendingQuotation->estimated_total, 2) }}</span>
                            </div>

                            <form action="{{ route('repairs.quotations.decision', [$ticket, $pendingQuotation]) }}" method="POST" class="flex flex-col gap-3">
                                @csrf
                                <div class="fld">
                                    <label for="decision-notes">Customer approval / decline notes (optional)</label>
                                    <input id="decision-notes" type="text" name="decision_notes" class="input-box bg-white" placeholder="e.g., Customer agreed in person at the counter">
                                </div>
                                <div class="flex flex-wrap gap-2.5">
                                    <button type="submit" name="decision" value="Approved" class="btn btn-p">
                                        Customer agrees — Approve v{{ $pendingQuotation->version }}
                                    </button>
                                    <button type="submit" name="decision" value="Declined" class="btn btn-q text-[#9A2A14] border-[#9A2A14]">
                                        Customer declines
                                    </button>
                                </div>
                            </form>
                        </div>
                    @endif

                    {{-- PREPARE ESTIMATE OR REVISED QUOTATION FORM --}}
                    @if($canManageQuotation)
                        <form x-show="quoteFormOpen" x-cloak
                              x-data="{
                                  parts: Number(@js(old('parts_cost', number_format($ticket->partsCost(), 2, '.', '')))) || 0,
                                  labor: Number(@js(old('labor_cost', number_format((float) $ticket->labor_cost, 2, '.', '')))) || 0,
                                  disc: Number(@js(old('discount', number_format((float) $ticket->discount, 2, '.', '')))) || 0,
                                  get estimatedTotal() {
                                      return Math.max(0, (Number(this.parts) || 0) + (Number(this.labor) || 0) - (Number(this.disc) || 0));
                                  }
                              }"
                              action="{{ route('repairs.quotations.store', $ticket) }}" method="POST" class="p-4 rounded-lg bg-[#FBFAF7] border border-[#E3DFD5] flex flex-col gap-3.5">
                            @csrf
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <h3 class="font-bold text-sm m-0">
                                    {{ $ticket->quotations->isEmpty() ? 'Prepare initial repair estimate (v1)' : 'Prepare revised quotation (v'.$nextQuoteVersion.')' }}
                                </h3>
                                <span class="hint text-xs">Ref: {{ $ticket->ticket_number }}</span>
                            </div>

                            @if($ticket->quotations->isNotEmpty())
                                <div class="p-3 rounded-md bg-[#FFF3DA] border border-[#E3DFD5] text-xs text-[#6B4A00]">
                                    <strong>Additional repair cost workflow:</strong> Creating a revised quotation pauses additional repair work and moves the ticket to <strong>Awaiting Approval</strong> until the customer agrees. Earlier quotations remain preserved.
                                </div>
                                <div class="fld">
                                    <label for="q-rev-reason">Reason for revised quotation *</label>
                                    <input id="q-rev-reason" name="revision_reason" type="text" class="input-box bg-white" value="{{ old('revision_reason') }}" required placeholder="Explain the newly discovered problem requiring additional cost">
                                </div>
                            @endif

                            <div class="fld">
                                <label for="q-problem">Identified problem *</label>
                                <textarea id="q-problem" name="identified_problem" rows="2" class="input-box bg-white" required placeholder="Confirmed fault explained to the customer">{{ old('identified_problem', $ticket->findings ?: $ticket->problem_description) }}</textarea>
                            </div>

                            <div class="fld">
                                <label for="q-rec">Recommended repair solution *</label>
                                <textarea id="q-rec" name="recommended_repair" rows="2" class="input-box bg-white" required placeholder="Proposed repair work and replacement steps">{{ old('recommended_repair', $ticket->recommended_repair) }}</textarea>
                            </div>

                            <div class="fld">
                                <label for="q-parts-sum">Replacement parts summary (optional)</label>
                                <input id="q-parts-sum" name="parts_summary" type="text" class="input-box bg-white" placeholder="e.g., Original OLED assembly + battery seal" value="{{ old('parts_summary') }}">
                            </div>

                            <div class="grid grid-cols-[repeat(auto-fit,minmax(130px,1fr))] gap-3">
                                <div class="fld">
                                    <label for="q-parts-cost">Parts cost (₱)</label>
                                    <input id="q-parts-cost" name="parts_cost" type="number" step="0.01" min="0" class="input-box bg-white" value="{{ old('parts_cost', number_format($ticket->partsCost(), 2, '.', '')) }}" x-model.number="parts">
                                </div>
                                <div class="fld">
                                    <label for="q-labor-cost">Labor cost (₱) *</label>
                                    <input id="q-labor-cost" name="labor_cost" type="number" step="0.01" min="0" class="input-box bg-white" value="{{ old('labor_cost', number_format((float) $ticket->labor_cost, 2, '.', '')) }}" x-model.number="labor" required>
                                </div>
                                <div class="fld">
                                    <label for="q-discount">Discount (₱)</label>
                                    <input id="q-discount" name="discount" type="number" step="0.01" min="0" class="input-box bg-white" value="{{ old('discount', number_format((float) $ticket->discount, 2, '.', '')) }}" x-model.number="disc">
                                </div>
                            </div>

                            <div class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-md bg-[#111] text-white">
                                <span class="text-xs font-semibold">Calculated quotation total</span>
                                <span class="hd text-xl text-[#F5A623] tabular-nums" x-text="'₱' + estimatedTotal.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span>
                            </div>

                            <div class="flex justify-end gap-2 pt-1">
                                <button type="button" class="btn btn-q" @click="quoteFormOpen = false">Cancel</button>
                                <button type="submit" class="btn btn-p">Save quotation v{{ $nextQuoteVersion }}</button>
                            </div>
                        </form>
                    @endif

                    {{-- QUOTATION HISTORY LIST --}}
                    @forelse($ticket->quotations as $q)
                        <div class="p-4 rounded-md border {{ $q->isApproved() ? 'border-[#2B7A4B] bg-[#F7FBF8]' : ($q->isDeclined() ? 'border-[#9A2A14]/40 bg-[#FDF7F6]' : 'border-[#E3DFD5] bg-white') }} flex flex-col gap-2 text-sm">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-bold">Quotation v{{ $q->version }}</span>
                                    <span class="{{ $q->isApproved() ? 'chip rd' : ($q->isDeclined() ? 'chip dc' : 'chip wp') }}">
                                        {{ $q->approval_status }}
                                    </span>
                                    @if($q->createdBy)
                                        <span class="hint text-xs">Prepared by {{ $q->createdBy->name }} · {{ $q->created_at?->format('M j, g:i a') }}</span>
                                    @endif
                                </div>
                                <span class="hd text-xl tabular-nums">₱{{ number_format((float) $q->estimated_total, 2) }}</span>
                            </div>

                            @if($q->revision_reason)
                                <div class="text-xs px-2.5 py-1.5 rounded bg-[#FFF3DA] text-[#6B4A00]">
                                    <strong>Revision reason:</strong> {{ $q->revision_reason }}
                                </div>
                            @endif

                            <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-2 text-xs">
                                <div><span class="hint">Problem:</span> {{ $q->identified_problem }}</div>
                                <div><span class="hint">Solution:</span> {{ $q->recommended_repair }}</div>
                                @if($q->parts_summary)
                                    <div><span class="hint">Parts:</span> {{ $q->parts_summary }}</div>
                                @endif
                            </div>

                            <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs hint pt-1 border-t border-[#E6EAE4] tabular-nums">
                                <span>Parts: ₱{{ number_format((float) $q->parts_cost, 2) }}</span>
                                <span>Labor: ₱{{ number_format((float) $q->labor_cost, 2) }}</span>
                                @if((float) $q->service_fee > 0)
                                    <span>Service fee: ₱{{ number_format((float) $q->service_fee, 2) }}</span>
                                @endif
                                @if((float) $q->discount > 0)
                                    <span>Discount: −₱{{ number_format((float) $q->discount, 2) }}</span>
                                @endif
                            </div>

                            @if($q->decided_at)
                                <div class="text-xs font-medium {{ $q->isApproved() ? 'text-[#17502F]' : 'text-[#9A2A14]' }}">
                                    {{ $q->approval_status }} on {{ $q->decided_at->format('M j, Y g:i a') }}
                                    @if($q->recordedBy) · recorded by {{ $q->recordedBy->name }} @endif
                                    @if($q->decision_notes) — "{{ $q->decision_notes }}" @endif
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="hint text-sm py-1">No repair quotation prepared yet. Inspect the device and prepare Quotation v1 to ask the customer for approval.</div>
                    @endforelse
                </section>
                </div>

                {{-- TAB 3: REPAIR & PARTS --}}
                <div x-show="activeTab === 'repair'" x-cloak class="flex flex-col gap-5">
                {{-- 4. PARTS USED --}}
                <section class="panel p-6 flex flex-col gap-3.5" aria-labelledby="parts-used-heading">
                    <h2 id="parts-used-heading" class="hd h2">Parts used</h2>

                    @forelse($ticket->partsUsed as $tp)
                        <div class="flex flex-wrap gap-3 items-center justify-between pb-3.5 border-b border-[#E6EAE4]">
                            <div>
                                <div class="font-semibold">{{ $tp->part_name }}</div>
                                <div class="hint">
                                    @if($tp->part)
                                        In stock: {{ $tp->part->stock_quantity }} · Low-stock alert at {{ $tp->part->reorder_level }} ·
                                    @endif
                                    ₱{{ number_format((float) $tp->unit_price, 2) }} each
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="font-semibold tabular-nums">Qty {{ $tp->quantity }} · ₱{{ number_format($tp->lineTotal(), 2) }}</span>
                                @if($canEdit && $canPerformRepair)
                                    <form action="{{ route('repairs.parts.remove', [$ticket, $tp]) }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-q min-h-[36px] h-9 px-3 text-xs">Remove</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="hint py-1">No replacement parts attached to this ticket yet.</div>
                    @endforelse

                    @if($canEdit)
                        @if($canPerformRepair && $repairAuthorized)
                            <div class="flex flex-wrap gap-2" x-data="{ damagedOpen: false, ticketScanCode: '', ticketScanMsg: '' }">
                                <button type="button" class="btn btn-q" @click="addPartOpen = !addPartOpen; if (addPartOpen) damagedOpen = false">
                                    <span x-text="addPartOpen ? 'Cancel' : 'Add part from inventory'">Add part from inventory</span>
                                </button>
                                <button type="button" class="btn btn-q text-[#9A2A14]" @click="damagedOpen = !damagedOpen; if (damagedOpen) addPartOpen = false">
                                    <span x-text="damagedOpen ? 'Cancel' : 'Report damaged / DOA part'">Report damaged / DOA part</span>
                                </button>

                                <form x-show="addPartOpen" x-cloak action="{{ route('repairs.parts.attach', $ticket) }}" method="POST" class="w-full flex flex-col gap-3 p-4 rounded-md bg-[#FBFAF7] border border-[#E3DFD5]">
                                    @csrf
                                    <div class="flex flex-wrap gap-2 items-end">
                                        <div class="fld flex-[1_1_220px]">
                                            <label for="ticket-part-scan">Scan part barcode / SKU (lookup)</label>
                                            <input id="ticket-part-scan"
                                                   type="text"
                                                   x-model="ticketScanCode"
                                                   @keydown.enter.prevent="
                                                       if (!ticketScanCode.trim()) return;
                                                       fetch('{{ route('parts.scan') }}', {
                                                           method: 'POST',
                                                           headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                                                           body: JSON.stringify({ code: ticketScanCode.trim(), mode: 'lookup' })
                                                       }).then(r => r.json()).then(d => {
                                                           if (d.found && d.part) {
                                                               const sel = document.getElementById('ap-id');
                                                               if (sel) sel.value = String(d.part.id);
                                                               ticketScanMsg = 'Matched: ' + d.part.name + ' (' + d.part.stock_quantity + ' in stock)';
                                                               ticketScanCode = '';
                                                           } else {
                                                               ticketScanMsg = d.message || 'Part not found.';
                                                           }
                                                       }).catch(() => { ticketScanMsg = 'Lookup failed.'; });
                                                   "
                                                   class="input-box font-mono text-xs"
                                                   placeholder="Scan barcode and press Enter to select part">
                                        </div>
                                        <span x-show="ticketScanMsg" x-cloak class="text-xs font-semibold text-[#17502F] pb-2" x-text="ticketScanMsg"></span>
                                    </div>
                                    <div class="flex flex-wrap gap-3 items-end">
                                        <div class="fld flex-[1_1_240px]">
                                            <label for="ap-id">Inventory part</label>
                                            <select id="ap-id" name="part_id" class="input-box" required>
                                                @foreach($availableParts as $ap)
                                                    <option value="{{ $ap->id }}" {{ $ap->stock_quantity <= 0 ? 'disabled' : '' }}>
                                                        [{{ $ap->category }}] {{ $ap->name }} ({{ $ap->code }}) — ₱{{ number_format((float) $ap->unit_price, 2) }} · {{ $ap->stock_quantity }} left
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="fld w-24">
                                            <label for="ap-q">Qty</label>
                                            <input id="ap-q" name="quantity" type="number" min="1" max="50" value="1" class="input-box" required>
                                        </div>
                                        <button type="submit" class="btn btn-p">Attach part</button>
                                    </div>
                                </form>

                                <form x-show="damagedOpen" x-cloak action="{{ route('repairs.parts.damaged', $ticket) }}" method="POST" class="w-full flex flex-wrap gap-3 items-end p-4 rounded-md bg-[#FCE8E6]/40 border border-[#9A2A14]/30">
                                    @csrf
                                    <div class="fld flex-[1_1_220px]">
                                        <label for="dp-id">Damaged / DOA part</label>
                                        <select id="dp-id" name="part_id" class="input-box" required>
                                            @foreach($availableParts as $ap)
                                                <option value="{{ $ap->id }}" {{ $ap->stock_quantity <= 0 ? 'disabled' : '' }}>
                                                    [{{ $ap->category }}] {{ $ap->name }} ({{ $ap->code }}) · {{ $ap->stock_quantity }} left
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="fld w-20">
                                        <label for="dp-q">Qty</label>
                                        <input id="dp-q" name="quantity" type="number" min="1" max="50" value="1" class="input-box" required>
                                    </div>
                                    <div class="fld flex-[1_1_200px]">
                                        <label for="dp-reason">Damage reason</label>
                                        <input id="dp-reason" name="reason" type="text" class="input-box" placeholder="e.g. DOA screen / cracked flex" required>
                                    </div>
                                    <button type="submit" class="btn btn-q text-[#9A2A14]">Record damaged</button>
                                    <p class="w-full hint text-xs m-0">Deducts from inventory with audit trail without billing the customer.</p>
                                </form>
                            </div>

                            <p class="hint m-0 text-xs">Adding a part deducts stock from inventory. If extra parts exceed the approved estimate, prepare a revised quotation first.</p>
                        @else
                            <div class="p-3 rounded-md bg-[#FFF3DA] border border-[#E3DFD5] text-xs text-[#6B4A00]">
                                Customer approval of the active quotation is required before attaching replacement parts.
                            </div>
                        @endif
                    @endif
                </section>
                </div>

                {{-- TAB 4: PHOTOS & MESSAGES --}}
                <div x-show="activeTab === 'media'" x-cloak class="flex flex-col gap-5">
                {{-- 5. BENCH PHOTOS --}}
                <section class="panel p-6 flex flex-col gap-3.5" aria-labelledby="photos-heading">
                    <h2 id="photos-heading" class="hd h2">Device condition &amp; repair photos</h2>
                    <p class="hint m-0">Before, during, and after photos visible on the customer tracking portal.</p>

                    @if($hasPhotoErrors)
                        <div role="alert" class="p-3 rounded-md bg-[#FCE8E6] text-[#9A2A14] text-xs font-medium">
                            {{ $errors->first('photo') ?: $errors->first('stage') }}
                        </div>
                    @endif

                    @if($ticket->photos->isNotEmpty())
                        <div class="grid grid-cols-[repeat(auto-fill,minmax(140px,1fr))] gap-3">
                            @foreach($ticket->photos as $photo)
                                <div class="border border-[#E3DFD5] rounded-md p-2 bg-[#FBFAF7] flex flex-col gap-1 relative group">
                                    <div class="relative w-full h-28 rounded overflow-hidden bg-[#EFECE4]">
                                        <button type="button"
                                                class="w-full h-full block p-0 border-0 bg-transparent cursor-zoom-in"
                                                @click="lightboxPhoto = { url: @js($photo->url), label: @js($photo->caption ?: str_replace('_', ' ', $photo->stage)), date: @js($photo->created_at?->format('M j, Y g:i a')) }"
                                                aria-label="Enlarge {{ str_replace('_', ' ', $photo->stage) }} photo">
                                            <img src="{{ $photo->url }}" alt="{{ $photo->caption ?: str_replace('_', ' ', $photo->stage) . ' photo' }}" class="w-full h-full object-cover">
                                        </button>
                                        @if($canEdit)
                                            <button type="button"
                                                    @click="deletePhotoUrl = @js(route('repairs.photos.destroy', [$ticket, $photo])); deletePhotoLabel = @js(str_replace('_', ' ', $photo->stage))"
                                                    class="absolute top-1.5 right-1.5 z-10 w-8 h-8 rounded-full bg-[#15211D]/85 hover:bg-[#9A2A14] text-white flex items-center justify-center transition-colors shadow-md cursor-pointer"
                                                    title="Delete photo"
                                                    aria-label="Delete {{ str_replace('_', ' ', $photo->stage) }} photo">
                                                <svg class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                    <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/>
                                                </svg>
                                            </button>
                                        @endif
                                    </div>
                                    <span class="text-xs font-semibold truncate" title="{{ $photo->caption ?: $photo->stage }}">{{ $photo->caption ?: $photo->stage }}</span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="hint text-sm">No device photos uploaded yet.</div>
                    @endif

                    @if($canEdit)
                        <form action="{{ route('repairs.photos.store', $ticket) }}" method="POST" enctype="multipart/form-data"
                              class="border border-[#E3DFD5] rounded-xl p-4 bg-white flex flex-col gap-3.5"
                              x-data="{
                                fileChosen: false,
                                fileName: '',
                                fileSize: '',
                                previewUrl: null,
                                onFileSelect(e) {
                                    const file = e.target.files[0];
                                    if (file) {
                                        this.fileChosen = true;
                                        this.fileName = file.name;
                                        this.fileSize = (file.size / 1024 / 1024).toFixed(2) + ' MB';
                                        const reader = new FileReader();
                                        reader.onload = (ev) => { this.previewUrl = ev.target.result; };
                                        reader.readAsDataURL(file);
                                    }
                                },
                                clearFile() {
                                    this.fileChosen = false;
                                    this.fileName = '';
                                    this.fileSize = '';
                                    this.previewUrl = null;
                                    this.$refs.photoInput.value = '';
                                }
                              }">
                            @csrf
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-bold text-sm text-[#15211D]">Upload new device photo</span>
                                <span class="text-xs text-[#4F5D56]">Visible to customer on portal</span>
                            </div>

                            <div class="flex flex-wrap gap-3 items-start">
                                <div class="fld flex-[1_1_180px]">
                                    <label for="ph-stage">Repair stage</label>
                                    <select id="ph-stage" name="stage" class="input-box">
                                        <option value="before_front">Before repair, front</option>
                                        <option value="before_back">Before repair, back</option>
                                        <option value="during">During repair</option>
                                        <option value="after">After repair</option>
                                    </select>
                                </div>

                                <div class="flex-[2_1_280px]">
                                    <input id="ph-file" name="photo" type="file" accept="image/*" required class="sr-only peer" x-ref="photoInput" @change="onFileSelect($event)">

                                    <label for="ph-file"
                                           x-show="!fileChosen"
                                           class="w-full border-2 border-dashed border-[#B7C0B9] hover:border-[#C77700] hover:bg-[#FDFBF7] transition-colors rounded-xl p-4 text-center cursor-pointer flex items-center justify-center gap-3 group bg-[#FBFAF7] peer-focus-visible:outline-2 peer-focus-visible:outline-[#15211D] peer-focus-visible:outline-offset-2">
                                        <div class="w-10 h-10 rounded-full bg-[#FFF3DA] text-[#6B4A00] flex items-center justify-center shrink-0">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            </svg>
                                        </div>
                                        <div class="text-left">
                                            <span class="text-sm font-semibold text-[#15211D] block group-hover:text-[#8A5200]">Tap or click to choose photo</span>
                                            <span class="text-xs text-[#4F5D56]">Camera or browse JPG, PNG up to 5MB</span>
                                        </div>
                                    </label>

                                    <div x-show="fileChosen" x-cloak class="border border-[#E3DFD5] bg-[#FDFBF7] rounded-xl p-3 flex flex-wrap items-center justify-between gap-3">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <img :src="previewUrl" alt="Selected photo preview" class="w-12 h-12 object-cover rounded-lg border border-[#E3DFD5]">
                                            <div class="min-w-0">
                                                <div class="text-xs font-semibold text-[#15211D] truncate" x-text="fileName"></div>
                                                <div class="text-xs text-[#4F5D56]" x-text="fileSize"></div>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <button type="button" @click="clearFile()" class="min-h-[36px] text-xs text-[#9A2A14] hover:bg-[#FCE8E6] font-semibold px-3 py-1 rounded cursor-pointer">
                                                Cancel
                                            </button>
                                            <button type="submit" class="btn btn-p min-h-[36px] text-xs py-2 px-3 flex items-center gap-1.5 font-semibold">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                                                Upload photo
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    @endif
                </section>
                </div>
            </div>

            {{-- RIGHT COLUMN: ASSIGNMENT, STATUS WORKFLOW, PAYMENT & DOCUMENTS, MESSAGES, ACTIVITY --}}
            <aside class="flex-[1_1_340px] min-w-0 flex flex-col gap-5">
                {{-- MANAGER / ADMIN TECHNICIAN ASSIGNMENT --}}
                @if($canAssignTechnician)
                    <section class="panel p-6 flex flex-col gap-3.5" aria-labelledby="manager-assignment-heading">
                        <h2 id="manager-assignment-heading" class="hd h2">Technician assignment</h2>

                        @if(! $ticket->hasApprovedQuotation() || $ticket->hasPendingRevision())
                            <div class="p-3 rounded-md bg-[#FFF3DA] border border-[#E3DFD5] text-xs text-[#6B4A00]">
                                Customer estimate approval is required before a repair technician can be assigned.
                            </div>
                        @else
                            <form action="{{ route('repairs.assign', $ticket) }}" method="POST" class="flex flex-col gap-3">
                                @csrf
                                <div class="fld">
                                    <label for="mgr-tech">{{ $ticket->technician_id ? 'Reassign repair technician' : 'Assign repair technician' }}</label>
                                    <select id="mgr-tech" name="technician_id" class="input-box" required>
                                        <option value="">Select technician...</option>
                                        @foreach($technicians as $tech)
                                            @if($tech->id !== $ticket->technician_id)
                                                <option value="{{ $tech->id }}">
                                                    {{ $tech->name }}{{ $tech->specialty ? ' · '.$tech->specialty : '' }} ({{ $tech->active_repairs_count ?? 0 }} active)
                                                </option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>
                                @if($ticket->technician_id !== null)
                                    <div class="fld">
                                        <label for="mgr-reassign-reason">Reassignment reason</label>
                                        <input id="mgr-reassign-reason" name="reason" type="text" class="input-box" placeholder="Required when changing assigned technician" required>
                                    </div>
                                @endif
                                <button type="submit" class="btn btn-p w-full">
                                    {{ $ticket->technician_id ? 'Confirm reassignment' : 'Confirm assignment' }}
                                </button>
                            </form>
                        @endif

                        @if($ticket->assignments->isNotEmpty())
                            <div class="pt-2 border-t border-[#E6EAE4]">
                                <div class="text-xs font-semibold uppercase tracking-wide text-[#7A7467] mb-1.5">Assignment history</div>
                                <ul class="list-none p-0 m-0 flex flex-col gap-1.5 text-xs">
                                    @foreach($ticket->assignments as $asgn)
                                        <li class="text-[#3C4641]">
                                            <strong>{{ $asgn->assignedTechnician?->name }}</strong>
                                            ({{ $asgn->status }})
                                            <span class="hint">· {{ $asgn->assigned_at?->format('M j, g:i A') }} by {{ $asgn->assignedBy?->name }}</span>
                                            @if($asgn->reason)
                                                <div class="hint">Reason: {{ $asgn->reason }}</div>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </section>
                @endif

                @if($canEdit)
                    {{-- SCHEDULE --}}
                    <section class="panel p-6 flex flex-col gap-3.5" aria-labelledby="assignment-heading">
                        <h2 id="assignment-heading" class="hd h2">Schedule &amp; accountability</h2>
                        <div class="flex flex-col gap-1.5 text-sm">
                            <div class="flex justify-between gap-2 py-1 border-b border-[#E6EAE4]">
                                <span class="hint">Received by</span>
                                <span class="font-semibold">{{ $ticket->receivedBy?->name ?? 'Staff' }}</span>
                            </div>
                            <div class="flex justify-between gap-2 py-1 border-b border-[#E6EAE4]">
                                <span class="hint">Diagnosed by</span>
                                <span class="font-semibold">{{ $ticket->diagnosedBy?->name ?? 'Pending' }}</span>
                            </div>
                            <div class="flex justify-between gap-2 py-1 border-b border-[#E6EAE4]">
                                <span class="hint">Assigned repair tech</span>
                                <span class="font-semibold">{{ $ticket->technician?->name ?? 'Awaiting manager' }}</span>
                            </div>
                        </div>
                        <form action="{{ route('repairs.details', $ticket) }}" method="POST" class="flex flex-col gap-3">
                            @csrf
                            @method('PATCH')

                            <div class="fld">
                                <label for="tk-due">Estimated completion</label>
                                <input id="tk-due" name="due_label" type="text" class="input-box" value="{{ $ticket->due_label ?: ($ticket->due_date ? $ticket->formattedDue() : '') }}" placeholder="For example: Oct 30">
                            </div>

                            <button type="submit" class="btn btn-q w-full">Save schedule</button>
                        </form>
                    </section>

                    {{-- UPDATE REPAIR PROGRESS --}}
                    <section class="panel p-6 flex flex-col gap-3.5" aria-labelledby="update-status-heading">
                        <h2 id="update-status-heading" class="hd h2">Update repair progress</h2>

                        @if(! $repairAuthorized)
                            <div class="p-3 rounded-md bg-[#FFF3DA] border border-[#E3DFD5] text-xs text-[#6B4A00]">
                                @if($ticket->isDeclined())
                                    <strong>Customer declined estimate.</strong> Repair work is blocked. Return the device to the customer.
                                @elseif($ticket->hasPendingRevision())
                                    <strong>Revised estimate awaiting approval.</strong> Record customer approval before continuing repair work.
                                @elseif(! $ticket->hasApprovedQuotation())
                                    <strong>Estimate approval required.</strong> Submit an estimate and wait for customer approval.
                                @else
                                    <strong>Awaiting Manager Assignment.</strong> A Manager must assign a repair technician before repair work can start.
                                @endif
                            </div>
                        @elseif(! $canPerformRepair)
                            <div class="p-3 rounded-md bg-[#FFF3DA] border border-[#E3DFD5] text-xs text-[#6B4A00]">
                                <strong>Assigned to {{ $ticket->technician?->name }}.</strong> Only the assigned repair technician can perform repair actions and mark this job ready for pickup.
                            </div>
                        @endif

                        @if($canPerformRepair && $repairAuthorized)
                            <form action="{{ route('repairs.status', $ticket) }}" method="POST" class="flex flex-col gap-3.5">
                                @csrf
                                @method('PATCH')

                                <div class="fld">
                                    <label for="st">Repair status</label>
                                    <select class="input-box" id="st" name="status" x-model="selectedStatus">
                                        @foreach(\App\Models\RepairTicket::TECHNICIAN_ALLOWED_STATUSES as $stOpt)
                                            @php
                                                $needsApprovalOpt = in_array($stOpt, \App\Models\RepairTicket::APPROVAL_REQUIRED_STATUSES, true);
                                                $needsPendingQuoteOpt = $stOpt === \App\Models\RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL && ! $pendingQuotation;
                                            @endphp
                                            <option value="{{ $stOpt }}" @disabled(($needsApprovalOpt && ! $repairAuthorized) || $needsPendingQuoteOpt)>
                                                {{ $stOpt }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="fld" x-show="selectedStatus === 'Ready for Pickup'" x-cloak>
                                    <label for="work_performed">Work performed &amp; completion summary</label>
                                    <textarea class="input-box" id="work_performed" name="work_performed" rows="3" placeholder="Summarize the repair work performed and final test results">{{ old('work_performed', $ticket->work_performed) }}</textarea>
                                </div>

                                <div class="fld">
                                    <label for="note">Progress note</label>
                                    <textarea class="input-box" id="note" name="note" rows="2" placeholder="What repair step was completed?"></textarea>
                                </div>

                                <label class="flex items-center gap-2.5 min-h-[44px] font-medium cursor-pointer text-sm">
                                    <input type="checkbox" name="notify_customer" value="1" checked class="w-[18px] h-[18px] accent-[#C77700]">
                                    Notify customer in system and by email
                                </label>

                                <button type="submit" class="btn btn-p w-full">Save progress update</button>
                            </form>

                            @if(! $ticket->isReadyForPickup())
                                <form action="{{ route('repairs.status', $ticket) }}" method="POST" class="flex flex-col gap-2 pt-3 border-t border-[#E6EAE4]">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP }}">
                                    <input type="hidden" name="notify_customer" value="1">
                                    <div class="fld">
                                        <label for="quick-completion-summary">Completion summary</label>
                                        <textarea id="quick-completion-summary" name="work_performed" rows="2" class="input-box" placeholder="Describe work performed &amp; final check" required>{{ old('work_performed', $ticket->work_performed) }}</textarea>
                                    </div>
                                    <button type="submit" class="btn btn-q w-full">Complete repair &amp; mark Ready for Pickup</button>
                                </form>
                            @endif
                        @endif

                        <p class="hint text-xs m-0">
                            Once marked <strong>Ready for Pickup</strong>, the repair enters the Cashier's payment queue. The Cashier collects payment and releases the device.
                        </p>

                        <form action="{{ route('repairs.resend-email', $ticket) }}" method="POST" class="mt-1">
                            @csrf
                            <button type="submit" class="btn btn-q w-full flex items-center justify-center gap-1.5" title="Send email update to customer">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                                Email status to customer
                            </button>
                        </form>
                    </section>
                @endif

                {{-- CUSTOMER MESSAGES QUICK THREAD --}}
                <section class="panel p-6 flex flex-col gap-3" aria-labelledby="messages-heading">
                    <h2 id="messages-heading" class="hd h2">Customer messages ({{ $ticket->messages->count() }})</h2>
                    <div class="flex flex-col gap-2 max-h-60 overflow-y-auto">
                        @forelse($ticket->messages as $msg)
                            <div class="p-2.5 rounded-lg text-xs {{ $msg->sender_type === 'customer' ? 'bg-[#FFF3DA] text-[#15211D]' : 'bg-[#111] text-white' }}">
                                <div class="opacity-75 mb-0.5">{{ $msg->sender_name }} · {{ $msg->created_at?->format('M j, g:i a') }}</div>
                                @if($msg->rating)
                                    <div class="flex items-center gap-0.5 mb-1 text-[#D98200]" aria-label="Rated {{ $msg->rating }} out of 5 stars">
                                        @for($star = 1; $star <= 5; $star++)
                                            <span class="text-sm leading-none" aria-hidden="true">{{ $star <= $msg->rating ? '★' : '☆' }}</span>
                                        @endfor
                                        <span class="ml-1 text-[11px] font-bold text-[#8A5200]">{{ $msg->rating }}/5</span>
                                    </div>
                                @endif
                                <div>{{ $msg->body }}</div>
                                @if($msg->attachment_path)
                                    <img src="{{ $msg->attachment_path }}" alt="Message attachment" class="mt-2 max-w-[180px] rounded border border-[#E3DFD5]">
                                @endif
                            </div>
                        @empty
                            <div class="hint">No messages yet.</div>
                        @endforelse
                    </div>
                    @if($canEdit)
                        <form action="{{ route('repairs.messages.reply', $ticket) }}" method="POST" class="flex flex-col gap-2 pt-1">
                            @csrf
                            <label for="quick-msg-body" class="visually-hidden">Message to customer</label>
                            <input id="quick-msg-body" type="text" name="body" class="input-box" placeholder="Send update to customer portal..." required>
                            <button type="submit" class="btn btn-q">Send message</button>
                        </form>
                    @endif
                </section>

                {{-- ACTIVITY TIMELINE --}}
                <section class="panel p-6 flex flex-col gap-3.5" aria-labelledby="timeline-heading">
                    <h2 id="timeline-heading" class="hd h2">Activity</h2>
                    @if($canEdit)
                        <form action="{{ route('repairs.notes.store', $ticket) }}" method="POST" class="flex gap-2">
                            @csrf
                            <label for="quick-timeline-note" class="visually-hidden">Add repair note</label>
                            <input id="quick-timeline-note" type="text" name="note" class="input-box flex-1" placeholder="Add bench note..." required>
                            <button type="submit" class="btn btn-q shrink-0">Add</button>
                        </form>
                    @endif
                    @forelse($ticket->logs as $log)
                        <div class="border-l-2 border-[#D8DDD6] pl-3.5 flex flex-col gap-0.5">
                            <span class="font-semibold text-sm">{{ $log->event_text }}</span>
                            <span class="hint text-xs">{{ $log->created_at?->format('j M, g:i a') }} · {{ $log->actor_name }}</span>
                        </div>
                    @empty
                        <div class="hint">No activity logged yet.</div>
                    @endforelse
                </section>
            </aside>
        </div>
    </main>

    {{-- PRINTABLE DEVICE TICKET LABEL MODAL --}}
    <dialog x-modal="labelOpen"
            @close="labelOpen = false"
            closedby="any"
            aria-labelledby="repair-label-title"
            class="shop-dialog shop-dialog--narrow border-t-[6px] border-t-[#F5A623] print:shadow-none print:border print:w-full">
        <div class="p-6 flex flex-col gap-3 items-center text-center">
            <div class="flex gap-2.5 items-center">
                <img src="{{ asset('assets/logo.jpg') }}" alt="" aria-hidden="true" class="w-11 h-11 rounded-full object-cover">
                <h2 id="repair-label-title" class="hd text-xl m-0">{{ $shopSettings['shop_name'] ?? 'iRepair Gadget Service Center' }}</h2>
            </div>
            <div class="hd text-[44px] leading-none">{{ $ticket->ticket_number }}</div>
            <div class="font-semibold">{{ $ticket->customer?->name }} · {{ $ticket->device?->brand_model }}</div>
            <div class="hint">Due {{ $ticket->formattedDue() }} · Tech: {{ $ticket->technician?->name ?? 'Unassigned' }}</div>
            <div class="hint no-print">Attach this tag to the device so the technician can identify it on the bench.</div>
            <div class="flex gap-2.5 pt-2 no-print">
                <button type="button" class="btn btn-q" @click="labelOpen = false">Close</button>
                <button type="button" class="btn btn-p" onclick="window.print()">Print tag</button>
            </div>
        </div>
    </dialog>

    {{-- PRINTABLE CUSTOMER SLIP MODAL --}}
    <dialog x-modal="slipOpen"
            @close="slipOpen = false"
            closedby="any"
            aria-labelledby="workbench-slip-title"
            class="shop-dialog border-t-[6px] border-t-[#F5A623] print:shadow-none print:border print:w-full">
        <div class="p-6 flex flex-col gap-3">
            <div class="flex gap-2.5 items-center">
                <img src="{{ asset('assets/logo.jpg') }}" alt="" class="w-11 h-11 rounded-full object-cover" aria-hidden="true">
                <div>
                    <h2 id="workbench-slip-title" class="hd text-xl m-0">{{ $shopSettings['shop_name'] ?? 'iRepair Gadget Service Center' }}</h2>
                    <div class="hint">Repair slip for {{ $ticket->customer?->name }}</div>
                </div>
            </div>
            <div class="py-2 border-t border-[#E6EAE4]">
                <div class="hint">Your reference number</div>
                <div class="hd text-[32px] leading-tight">{{ $ticket->ticket_number }}</div>
                <div class="font-semibold">{{ $ticket->device?->brand_model }}</div>
                <div class="hint">
                    @if($ticket->approved_amount !== null)
                        Approved estimate ₱{{ number_format((float) $ticket->approved_amount, 2) }}
                    @else
                        Estimate pending diagnosis &amp; approval
                    @endif
                </div>
            </div>
            <div class="bg-[#F1EFEA] rounded-md p-3">
                <div class="font-semibold text-sm">Track your repair</div>
                <ol class="m-0 mt-1.5 pl-5 hint text-xs flex flex-col gap-1">
                    <li>Open {{ $portalUrl }} or scan the QR code below.</li>
                    <li>Enter reference number <strong>{{ $ticket->ticket_number }}</strong>.</li>
                </ol>
            </div>
            <div class="flex justify-center">
                <svg viewBox="{{ $portalQr['viewBox'] }}" width="140" height="140" role="img" aria-label="QR code for customer portal" class="bg-white rounded p-1">
                    <path d="{{ $portalQr['path'] }}" fill="#111"></path>
                </svg>
            </div>
            <div class="hint text-center text-xs">Please keep this slip. Bring it when you collect your device. Payment is made at the shop.</div>
            <div class="flex gap-2.5 justify-end no-print">
                <button type="button" class="btn btn-q" @click="slipOpen = false">Close</button>
                <button type="button" class="btn btn-p" onclick="window.print()">Print slip</button>
            </div>
        </div>
    </dialog>

    {{-- PRINTABLE DOCUMENT PREVIEW MODAL (JOB ORDER, REPAIR RECEIPT, INVOICE, OFFICIAL RECEIPT) --}}
    <dialog x-modal="docKind !== null"
            @close="docKind = null"
            closedby="any"
            aria-labelledby="workbench-doc-title"
            class="shop-dialog shop-dialog--wide border-t-[6px] border-t-[#F5A623] print:shadow-none print:border print:w-full">
        <div class="p-8 flex flex-col gap-4">
            <div class="flex justify-between gap-3 items-start">
                <div class="flex gap-3 items-center">
                    <img src="{{ asset('assets/logo.jpg') }}" alt="" class="w-12 h-12 rounded-full object-cover" aria-hidden="true">
                    <div>
                        <div class="hd text-[22px]">{{ $shopSettings['shop_name'] ?? 'iRepair Gadget Service Center' }}</div>
                        @if(!empty($shopSettings['branch_name']))
                            <div class="hint">{{ $shopSettings['branch_name'] }}</div>
                        @endif
                    </div>
                </div>
                <div class="text-right">
                    <h2 id="workbench-doc-title" class="hd text-[26px] m-0" x-text="docTitles[docKind] || 'Document'"></h2>
                    <div class="hint">No. <span x-text="(docPrefixes[docKind] || 'DOC-') + '{{ substr($ticket->ticket_number, 3) }}'"></span></div>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3 text-sm">
                <div><div class="hint text-xs">Customer</div><div class="font-semibold">{{ $ticket->customer?->name }}</div></div>
                <div><div class="hint text-xs">Device</div><div class="font-semibold">{{ $ticket->device?->brand_model }}</div></div>
                <div><div class="hint text-xs">Reported problem</div><div>{{ $ticket->problem_description }}</div></div>
                <div><div class="hint text-xs">Assigned technician</div><div>{{ $ticket->technician?->name ?? 'Unassigned' }}</div></div>
                <div><div class="hint text-xs">Estimated completion</div><div>{{ $ticket->formattedDue() }}</div></div>
                <div><div class="hint text-xs">Payment status</div><div class="font-semibold">{{ $isPaid ? 'Paid ('.$ticket->invoice->payment_method.')' : 'Unpaid' }}</div></div>
            </div>
            <div class="border-t border-[#E6EAE4]">
                @if($ticket->invoice && $ticket->invoice->items->count() > 0)
                    @foreach($ticket->invoice->items as $item)
                        <div class="flex justify-between py-2 border-b border-[#E6EAE4] text-sm">
                            <span>{{ $item->description }} (x{{ $item->quantity }})</span>
                            <span class="font-semibold tabular-nums">₱{{ number_format((float) $item->amount, 2) }}</span>
                        </div>
                    @endforeach
                @elseif($latestQuotation)
                    @if((float) $latestQuotation->parts_cost > 0)
                        <div class="flex justify-between py-2 border-b border-[#E6EAE4] text-sm">
                            <span>Replacement parts{{ $latestQuotation->parts_summary ? ' ('.$latestQuotation->parts_summary.')' : '' }}</span>
                            <span class="font-semibold tabular-nums">₱{{ number_format((float) $latestQuotation->parts_cost, 2) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between py-2 border-b border-[#E6EAE4] text-sm">
                        <span>Labor ({{ $latestQuotation->recommended_repair }})</span>
                        <span class="font-semibold tabular-nums">₱{{ number_format((float) $latestQuotation->labor_cost, 2) }}</span>
                    </div>
                    @if((float) $latestQuotation->service_fee > 0)
                        <div class="flex justify-between py-2 border-b border-[#E6EAE4] text-sm">
                            <span>Service fee</span>
                            <span class="font-semibold tabular-nums">₱{{ number_format((float) $latestQuotation->service_fee, 2) }}</span>
                        </div>
                    @endif
                    @if((float) $latestQuotation->discount > 0)
                        <div class="flex justify-between py-2 border-b border-[#E6EAE4] text-sm">
                            <span>Discount</span>
                            <span class="font-semibold tabular-nums">−₱{{ number_format((float) $latestQuotation->discount, 2) }}</span>
                        </div>
                    @endif
                @else
                    <div class="flex justify-between py-2 border-b border-[#E6EAE4] text-sm">
                        <span>Estimated cost</span>
                        <span class="font-semibold tabular-nums">{{ $ticket->agreed_estimate !== null ? '₱'.number_format((float) $ticket->agreed_estimate, 2) : 'Pending diagnosis & quotation' }}</span>
                    </div>
                @endif
            </div>
            <div class="flex justify-between items-baseline">
                <span class="hd text-xl">Total</span>
                <span class="hd text-[28px] tabular-nums">
                    ₱{{ number_format((float) ($ticket->invoice?->total_due ?? $ticket->approved_amount ?? $latestQuotation?->estimated_total ?? $ticket->totalCost()), 2) }}
                </span>
            </div>
            <div class="flex gap-2.5 justify-end no-print">
                <button type="button" class="btn btn-q" @click="docKind = null">Close</button>
                <button type="button" class="btn btn-p" onclick="window.print()">Print</button>
            </div>
        </div>
    </dialog>

    {{-- DEVICE PHOTO LIGHTBOX MODAL --}}
    <dialog x-modal="lightboxPhoto !== null"
            @close="lightboxPhoto = null"
            closedby="any"
            aria-labelledby="workbench-photo-lightbox-title"
            class="shop-dialog shop-dialog--wide">
        <div class="p-6 flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 id="workbench-photo-lightbox-title" class="hd text-xl m-0" x-text="lightboxPhoto ? lightboxPhoto.label : 'Repair photo'"></h2>
                    <div class="hint text-xs" x-text="lightboxPhoto && lightboxPhoto.date ? lightboxPhoto.date : ''"></div>
                </div>
                <button type="button" class="btn btn-q" @click="lightboxPhoto = null">Close</button>
            </div>
            <template x-if="lightboxPhoto && lightboxPhoto.url">
                <img :src="lightboxPhoto.url" :alt="lightboxPhoto.label" class="max-h-[70vh] w-auto mx-auto rounded-lg border border-[#E3DFD5] object-contain">
            </template>
        </div>
    </dialog>

    {{-- CONFIRM DELETE PHOTO DIALOG --}}
    @if($canEdit)
        <dialog x-modal="deletePhotoUrl !== null"
                @close="deletePhotoUrl = null"
                closedby="any"
                aria-labelledby="confirm-del-photo-title"
                class="shop-dialog shop-dialog--narrow border-t-4 border-t-[#9A2A14]">
            <div class="p-6 flex flex-col gap-3.5">
                <h2 id="confirm-del-photo-title" class="hd text-xl m-0">Delete repair photo?</h2>
                <p class="hint text-sm m-0">
                    Remove the <strong x-text="deletePhotoLabel"></strong> photo from ticket {{ $ticket->ticket_number }}? This also removes it from the customer portal.
                </p>
                <form :action="deletePhotoUrl || '#'" method="POST" class="flex justify-end gap-2.5 pt-1 no-print">
                    @csrf
                    @method('DELETE')
                    <button type="button" class="btn btn-q" @click="deletePhotoUrl = null">Cancel</button>
                    <button type="submit" class="btn btn-p bg-[#9A2A14] border-[#9A2A14] text-white">Delete photo</button>
                </form>
            </div>
        </dialog>
    @endif
</div>
@endsection
