@extends('layouts.staff')
@section('title', 'Repair #'.$ticket->trackingReference())
@section('crumb')
    <a href="{{ route('repairs.index') }}" class="hint text-sm no-underline hover:underline">Repairs</a>
    <span class="hint" aria-hidden="true">/</span>
    <span>{{ $ticket->trackingReference() }}</span>
@endsection

@section('content')
@php
    $user = auth()->user();
    $canEdit = $user->can('update', $ticket);
    $canManageQuotation = $user->can('manageQuotation', $ticket);
    $canPerformRepair = $user->can('performRepair', $ticket);
    $canAssignTechnician = $user->can('assignTechnician', $ticket);
    $canClaimTicket = $user->can('claim', $ticket);
    $canCancelTicket = $user->can('cancel', $ticket);
    $canViewInvoice = ! $user->isTechnician() && $user->hasModuleAccess('Job orders and invoices');
    $canViewIntakeReceipt = $order !== null && (! $user->isTechnician() || $order->received_by_user_id === $user->id || $orderJobs->contains(static fn ($j): bool => $j->technician_id === null));
    $isPaid = $ticket->invoice?->isPaid() ?? false;

    $latestQuotation = $ticket->quotations->first();
    $pendingQuotation = $latestQuotation && $latestQuotation->isPending() ? $latestQuotation : null;
    $displayQuotation = $pendingQuotation ?? $ticket->approvedQuotation ?? $latestQuotation;
    $repairAuthorized = $ticket->hasApprovedQuotation() && ! $ticket->hasPendingRevision() && ! $ticket->isDeclined() && ! $ticket->isCancelled() && $ticket->technician_id !== null;
    $nextQuoteVersion = ($ticket->quotations->max('version') ?? 0) + 1;

    $history = $ticket->previousRepairHistory;
    $otherDeviceTickets = $ticket->device
        ? $ticket->device->repairTickets->where('id', '!=', $ticket->id)->sortByDesc('id')
        : collect();
    $otherDeviceHistories = $ticket->device
        ? $ticket->device->repairHistories->where('repair_ticket_id', '!=', $ticket->id)->sortByDesc('id')
        : collect();

    $isMultiDeviceOrder = $order !== null && $orderJobs->count() > 1;
    $deviceCount = $orderSummary ? $orderSummary['devices'] : max($ticket->ticketDevices->count(), 1);
    $completedDeviceCount = $orderSummary
        ? ($orderSummary['ready'] + $orderSummary['released'] + $orderSummary['returned'])
        : ($ticket->isFixed() ? 1 : 0);
    $overallStatus = $orderSummary ? $orderSummary['status'] : \App\Models\RepairTicket::workflowStepLabel($ticket->status);
    $selectedDevicePosition = $isMultiDeviceOrder
        ? ($orderJobs->search(static fn ($j): bool => $j->is($ticket)) + 1)
        : 1;
    $orderHasAnyQuotation = $order !== null && $orderJobs->contains(static fn ($j): bool => $j->latestQuotation !== null || $j->approvedQuotation !== null);
    $customerAddress = $ticket->customer?->address
        ?: ($ticket->customer?->addresses->firstWhere('is_primary', true)?->address ?? $ticket->customer?->addresses->first()?->address);

    $hasQuoteErrors = $errors->hasAny(['identified_problem', 'recommended_repair', 'parts_cost', 'labor_cost', 'service_fee', 'discount', 'revision_reason', 'zero_cost_reason', 'quotation']);
    $hasPartErrors = $errors->hasAny(['part_id', 'quantity']);
    $hasPhotoErrors = $errors->hasAny(['photo', 'stage']);
    $hasCompletionErrors = $errors->hasAny(['work_performed', 'quality_checked']);
    $hasAssignErrors = $errors->hasAny(['technician_id', 'reason']);
    $hasStatusNoteError = $errors->has('note') && filled(old('status'));
    $overallChipClass = match ($overallStatus) {
        'Completed', 'Released', 'Ready for Pickup' => 'chip rd',
        'Cancelled', 'Estimate Declined', 'Unrepairable' => 'chip dc',
        default => $orderSummary ? 'chip wp' : $ticket->chipClass(),
    };

    $defaultTab = 'diagnosis';
    if ($hasQuoteErrors || $pendingQuotation || $ticket->statusGroup() === \App\Models\RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL) {
        $defaultTab = 'quotation';
    } elseif ($hasPartErrors || $hasCompletionErrors || ($ticket->hasApprovedQuotation() && $ticket->technician_id !== null)) {
        $defaultTab = 'repair';
    } elseif ($hasPhotoErrors) {
        $defaultTab = 'media';
    }

    $tabs = [
        ['key' => 'diagnosis', 'label' => 'Intake & Diagnosis'],
        ['key' => 'quotation', 'label' => 'Quotation'],
        ['key' => 'repair', 'label' => 'Repair'],
        ['key' => 'media', 'label' => 'Photos & Messages'],
        ['key' => 'history', 'label' => 'History'],
    ];
    $tabKeys = array_column($tabs, 'key');
@endphp

<div class="flex-1 min-w-0 flex flex-col" x-data="{
    activeTab: @js($defaultTab),
    tabKeys: @js($tabKeys),
    labelOpen: false,
    slipOpen: false,
    assignModalOpen: @js($hasAssignErrors),
    scheduleModalOpen: false,
    completeModalOpen: @js($hasCompletionErrors),
    altStatusModal: @js($hasStatusNoteError ? old('status', \App\Models\RepairTicket::STATUS_UNREPAIRABLE) : null),
    cancelOpen: false,
    lightboxPhoto: null,
    deletePhotoUrl: null,
    deletePhotoLabel: '',
    addPartOpen: @js($hasPartErrors),
    damagedOpen: false,
    uploadPhotoOpen: @js($hasPhotoErrors),
    quoteFormOpen: @js($canManageQuotation && ($ticket->quotations->isEmpty() || $hasQuoteErrors)),
    selectedSubDeviceId: @js($ticket->ticketDevices->first()?->id),
    selectTab(key, focusBtn = false) {
        this.activeTab = key;
        if (focusBtn) {
            this.$nextTick(() => {
                const btn = document.getElementById('repair-tab-' + key);
                if (btn) {
                    btn.focus();
                    btn.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                }
            });
        }
    },
    stepTab(delta) {
        const idx = this.tabKeys.indexOf(this.activeTab);
        const next = (idx + delta + this.tabKeys.length) % this.tabKeys.length;
        this.selectTab(this.tabKeys[next], true);
    }
}">
    <main class="flex-1 min-w-0 w-full px-4 sm:px-7 pt-5 pb-12 flex flex-col gap-5"
          :class="(labelOpen || slipOpen || assignModalOpen || scheduleModalOpen || completeModalOpen || altStatusModal !== null || cancelOpen || lightboxPhoto !== null || deletePhotoUrl !== null) ? 'no-print' : ''">

        {{-- 1. COMPACT REPAIR ORDER HEADER --}}
        <header class="flex flex-col gap-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="hd text-[26px] sm:text-[30px] leading-[1.12] tracking-tight m-0">Repair #{{ $ticket->trackingReference() }}</h1>
                        <span class="{{ $overallChipClass }} shrink-0">{{ $overallStatus }}</span>
                        @if($user->isManager())
                            <span class="chip ur shrink-0">Operations Manager</span>
                        @endif
                    </div>
                    <p class="hint text-sm mt-1 mb-0">
                        {{ $deviceCount }} {{ Str::plural('device', $deviceCount) }}
                        · Due {{ $ticket->due_date ? $ticket->due_date->format('M j, Y') : $ticket->formattedDue() }}
                        @if(! $isMultiDeviceOrder && $ticket->ticket_number !== $ticket->trackingReference())
                            · {{ $ticket->ticket_number }}
                        @endif
                    </p>
                </div>

                <div class="flex items-center gap-2 shrink-0 no-print">
                    {{-- COMPACT DOCUMENTS POPOVER MENU --}}
                    <button type="button"
                            id="repair-docs-trigger"
                            class="btn btn-q h-9 min-h-[36px] px-3 text-xs inline-flex items-center gap-1.5"
                            popovertarget="repair-docs-menu"
                            aria-haspopup="menu">
                        <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></svg>
                        <span>Documents</span>
                        <svg class="w-3 h-3 opacity-70" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd"/></svg>
                    </button>
                    <div id="repair-docs-menu" popover="auto" class="repair-popover-menu" aria-labelledby="repair-docs-trigger">
                        @if($canViewIntakeReceipt)
                            <a href="{{ route('repair-orders.receipt', $order) }}" class="repair-popover-item">Intake receipt</a>
                        @elseif(! $order)
                            <button type="button" class="repair-popover-item" @click="document.getElementById('repair-docs-menu')?.hidePopover(); slipOpen = true">Customer slip</button>
                        @endif
                        @if($orderHasAnyQuotation)
                            <a href="{{ route('repair-orders.quotation', $order) }}" class="repair-popover-item">Consolidated quotation</a>
                        @endif
                        @if($latestQuotation)
                            <a href="{{ route('repairs.quotations.document', [$ticket, $latestQuotation]) }}" class="repair-popover-item">Device quotation (v{{ $latestQuotation->version }})</a>
                        @endif
                        @if($canViewInvoice && $ticket->invoice)
                            <a href="{{ route('invoices.show', $ticket->invoice) }}" class="repair-popover-item">View invoice</a>
                        @elseif($canViewInvoice)
                            <a href="{{ route('invoices.for-ticket', $ticket) }}" class="repair-popover-item">View invoice</a>
                        @endif
                        <button type="button" class="repair-popover-item" @click="document.getElementById('repair-docs-menu')?.hidePopover(); labelOpen = true">Device bench tag</button>
                        @if($canEdit)
                            <hr>
                            <form action="{{ route('repairs.resend-email', $ticket) }}" method="POST" class="m-0">
                                @csrf
                                <button type="submit" class="repair-popover-item">Email status to customer</button>
                            </form>
                        @endif
                    </div>

                    {{-- OVERFLOW ACTIONS POPOVER MENU --}}
                    @if($canEdit || $canCancelTicket || ($order && ($user->isAdministrator() || $user->isCashier())))
                        <button type="button"
                                id="repair-more-trigger"
                                class="btn btn-q h-9 min-h-[36px] w-9 p-0 justify-center"
                                popovertarget="repair-more-menu"
                                aria-label="More repair order actions"
                                aria-haspopup="menu">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.75"/><circle cx="12" cy="12" r="1.75"/><circle cx="19" cy="12" r="1.75"/></svg>
                        </button>
                        <div id="repair-more-menu" popover="auto" class="repair-popover-menu" aria-labelledby="repair-more-trigger">
                            @if($canEdit)
                                <button type="button" class="repair-popover-item" @click="document.getElementById('repair-more-menu')?.hidePopover(); scheduleModalOpen = true">Edit due date</button>
                            @endif
                            @if($order && ($user->isAdministrator() || $user->isCashier()))
                                <a href="{{ route('repair-orders.show', $order) }}" class="repair-popover-item">Payment &amp; partial release</a>
                            @endif
                            @if($canCancelTicket)
                                <hr>
                                <button type="button" class="repair-popover-item repair-popover-item--danger" @click="document.getElementById('repair-more-menu')?.hidePopover(); cancelOpen = true">Cancel this device repair</button>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            {{-- COMPACT 2-COLUMN SUMMARY STRIP --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div class="panel px-4 py-3.5 flex flex-col gap-0.5">
                    <span class="hint text-xs">Customer</span>
                    <div class="font-semibold text-[15px] text-[var(--ink-primary)]">{{ $ticket->customer?->name ?? 'Customer' }}</div>
                    <div class="hint text-xs flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-0.5">
                        @if($ticket->customer?->mobile)
                            <span>{{ $ticket->customer->mobile }}</span>
                        @endif
                        @if($ticket->customer?->email)
                            <span>· {{ $ticket->customer->email }}</span>
                        @endif
                    </div>
                    @if($customerAddress)
                        <div class="hint text-xs truncate mt-0.5" title="{{ $customerAddress }}">{{ $customerAddress }}</div>
                    @endif
                </div>

                <div class="panel px-4 py-3.5 flex flex-col gap-0.5">
                    <span class="hint text-xs">Repair summary</span>
                    <div class="font-semibold text-[15px] text-[var(--ink-primary)]">
                        {{ $completedDeviceCount }} of {{ $deviceCount }} completed
                    </div>
                    <div class="hint text-xs mt-0.5">
                        @if($orderSummary)
                            {{ $orderSummary['ongoing'] }} ongoing
                            · {{ $orderSummary['ready'] }} ready for pickup
                            · {{ $orderSummary['released'] }} released
                            @if($orderSummary['returns_due'])
                                · {{ $orderSummary['returns_due'] }} awaiting return
                            @endif
                            @if($orderSummary['returned'])
                                · {{ $orderSummary['returned'] }} returned
                            @endif
                        @else
                            Current stage: {{ \App\Models\RepairTicket::workflowStepLabel($ticket->status) }}
                            · {{ $isPaid ? 'Paid' : 'Unpaid' }}
                        @endif
                    </div>
                </div>
            </div>
        </header>

        {{-- 2. COMPACT MASTER-DETAIL DEVICE SELECTOR (MULTI-DEVICE ORDERS ONLY) --}}
        @if($isMultiDeviceOrder)
            <section class="flex flex-col gap-2" aria-labelledby="order-devices-heading">
                <div class="flex items-baseline justify-between gap-2">
                    <h2 id="order-devices-heading" class="hd text-base m-0">Devices</h2>
                    <span class="hint text-xs">{{ $orderJobs->count() }} registered devices</span>
                </div>
                <div class="panel overflow-hidden divide-y divide-[var(--border-row)]">
                    @foreach($orderJobs as $job)
                        @php
                            $isSelectedJob = $job->is($ticket);
                            $devType = strtolower((string) ($job->device?->type ?? 'phone'));
                            $jobStatusLabel = $job->isReturnOutcome() && $job->released_at
                                ? 'Returned'
                                : \App\Models\RepairTicket::workflowStepLabel($job->status);
                        @endphp
                        <a href="{{ route('repairs.show', $job) }}"
                           @if($isSelectedJob) aria-current="page" @endif
                           class="flex items-center justify-between gap-3 px-4 py-3 no-underline transition-colors {{ $isSelectedJob ? 'bg-[var(--surface-selected)]/65 border-l-[3px] border-l-[var(--accent-amber)]' : 'hover:bg-[var(--surface-hover)] border-l-[3px] border-l-transparent' }}">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="text-[var(--ink-muted)] shrink-0" aria-hidden="true">
                                    @if(str_contains($devType, 'laptop'))
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M2 20h20"/></svg>
                                    @elseif(str_contains($devType, 'tablet'))
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M12 18h.01"/></svg>
                                    @else
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M12 18h.01"/></svg>
                                    @endif
                                </span>
                                <div class="min-w-0">
                                    <div class="font-semibold text-sm text-[var(--ink-primary)] truncate">{{ $job->deviceSummaryLabel() }}</div>
                                    <div class="hint text-xs truncate">
                                        {{ $job->ticket_number }}
                                        @if($job->device?->type) · {{ $job->device->type }} @endif
                                        · {{ $job->technician?->name ?? 'Unassigned' }}
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="{{ $job->chipClass() }}">{{ $jobStatusLabel }}</span>
                                <svg class="w-4 h-4 text-[var(--ink-muted)]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd"/></svg>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- 3. SELECTED DEVICE WORKSPACE --}}
        <section class="panel p-5 sm:p-6 flex flex-col gap-5" aria-labelledby="selected-device-heading">
            {{-- SELECTED DEVICE HEADER --}}
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 id="selected-device-heading" class="hd text-xl sm:text-[22px] leading-tight m-0">{{ $ticket->deviceSummaryLabel() }}</h2>
                        <span class="{{ $ticket->chipClass() }}">{{ \App\Models\RepairTicket::workflowStepLabel($ticket->status) }}</span>
                    </div>
                    <p class="hint text-xs mt-1 mb-0">
                        @if($isMultiDeviceOrder)
                            Device {{ str_pad((string) $selectedDevicePosition, 2, '0', STR_PAD_LEFT) }} ·
                        @endif
                        {{ $ticket->ticket_number }}
                        @if($ticket->device?->type) · {{ $ticket->device->type }} @endif
                    </p>
                </div>
                <span class="hint text-xs tabular-nums shrink-0">{{ $ticket->progressPercent() }}% progress</span>
            </div>

            {{-- EXCEPTION / HOLD STATUS NOTICE (ONLY WHEN RELEVANT) --}}
            @if($ticket->isDeclined() || $ticket->isCancelled() || $ticket->status === \App\Models\RepairTicket::STATUS_UNREPAIRABLE)
                <div class="px-3.5 py-2.5 rounded-lg text-xs sm:text-sm font-medium bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)]">
                    @if($ticket->isCancelled())
                        Repair Cancelled{{ $ticket->cancellation_reason ? ': '.$ticket->cancellation_reason : '' }}
                        @if($ticket->released_at) · Device returned to customer @else · Ready for customer return @endif
                    @elseif($ticket->status === \App\Models\RepairTicket::STATUS_UNREPAIRABLE)
                        Marked Unrepairable · {{ $ticket->released_at ? 'Device returned to customer' : 'Device ready for return without repair charge' }}
                    @else
                        Estimate Declined · {{ $ticket->released_at ? 'Device returned to customer' : 'Device ready for return without repair charge' }}
                    @endif
                </div>
            @elseif($ticket->statusGroup() === \App\Models\RepairTicket::STATUS_ON_HOLD)
                <div class="px-3 py-2 rounded-md text-xs font-medium bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)]">
                    {{ $ticket->status === \App\Models\RepairTicket::STATUS_AWAITING_PARTS ? 'Waiting for replacement parts before continuing repair.' : 'Repair is currently on hold.' }}
                </div>
            @endif

            {{-- 5 SIMPLIFIED WORKSPACE TABS --}}
            <div role="tablist" aria-label="Device repair sections" class="repair-tabs no-print">
                @foreach($tabs as $tItem)
                    <button type="button"
                            role="tab"
                            id="repair-tab-{{ $tItem['key'] }}"
                            class="repair-tab"
                            aria-selected="{{ $defaultTab === $tItem['key'] ? 'true' : 'false' }}"
                            :aria-selected="(activeTab === '{{ $tItem['key'] }}').toString()"
                            :tabindex="activeTab === '{{ $tItem['key'] }}' ? 0 : -1"
                            @click="selectTab('{{ $tItem['key'] }}')"
                            @keydown.arrow-right.prevent="stepTab(1)"
                            @keydown.arrow-left.prevent="stepTab(-1)"
                            @keydown.home.prevent="selectTab(tabKeys[0], true)"
                            @keydown.end.prevent="selectTab(tabKeys[tabKeys.length - 1], true)">
                        {{ $tItem['label'] }}
                        @if($tItem['key'] === 'quotation' && $ticket->quotations->isNotEmpty())
                            <span class="hint text-xs ml-1 tabular-nums">({{ $ticket->quotations->count() }})</span>
                        @elseif($tItem['key'] === 'repair' && $ticket->partsUsed->isNotEmpty())
                            <span class="hint text-xs ml-1 tabular-nums">({{ $ticket->partsUsed->count() }})</span>
                        @elseif($tItem['key'] === 'media' && ($ticket->photos->count() + $ticket->messages->count()) > 0)
                            <span class="hint text-xs ml-1 tabular-nums">({{ $ticket->photos->count() + $ticket->messages->count() }})</span>
                        @endif
                    </button>
                @endforeach
            </div>

            {{-- TAB 1: INTAKE & DIAGNOSIS --}}
            <div role="tabpanel"
                 id="repair-panel-diagnosis"
                 aria-labelledby="repair-tab-diagnosis"
                 @if($defaultTab !== 'diagnosis') hidden @endif
                 :hidden="activeTab !== 'diagnosis'">
                <div class="flex flex-col gap-5">
                    {{-- REPORTED PROBLEM & INTAKE DETAILS --}}
                    <div class="rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-row)] p-4 flex flex-col gap-3">
                        <div class="flex items-start justify-between gap-3 flex-wrap">
                            <div>
                                <div class="hint text-xs font-medium">Reported problem</div>
                                <p class="m-0 mt-0.5 text-sm font-medium text-[var(--ink-primary)]">{{ $ticket->problem_description }}</p>
                            </div>
                            <span class="hint text-xs shrink-0">Logged {{ $ticket->created_at?->format('M j, Y g:i a') }}</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-2.5 border-t border-[var(--border-row)] text-xs">
                            <div>
                                <span class="hint block">Physical condition</span>
                                <span class="font-medium text-[var(--ink-primary)]">{{ $ticket->physical_condition ?: 'Not recorded' }}</span>
                            </div>
                            <div>
                                <span class="hint block">Color / Notes</span>
                                <span class="font-medium text-[var(--ink-primary)]">{{ trim(($ticket->intake_color ?? '').($ticket->intake_notes ? ' · '.$ticket->intake_notes : ''), ' ·') ?: 'None' }}</span>
                            </div>
                        </div>

                        {{-- PREVIOUS REPAIR HISTORY (EXPANDED WHEN REPORTED YES, COLLAPSED OTHERWISE) --}}
                        @if($history || $otherDeviceTickets->isNotEmpty())
                            <details class="pt-2.5 border-t border-[var(--border-row)]" @if($history && $history->has_previous_repair === 'yes') open @endif>
                                <summary class="cursor-pointer text-xs font-semibold text-[var(--ink-primary)] flex items-center justify-between gap-2">
                                    <span>Previous repair history</span>
                                    @if($history)
                                        <span class="{{ $history->has_previous_repair === 'yes' ? 'chip wp' : 'chip rc' }}">{{ $history->answerLabel() }}</span>
                                    @endif
                                </summary>
                                <div class="mt-3 flex flex-col gap-2.5 text-xs">
                                    @if($history && $history->has_previous_repair === 'yes')
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                            <div><span class="hint block">Previous problem</span><span class="font-medium">{{ $history->previous_problem ?: 'Not provided' }}</span></div>
                                            <div><span class="hint block">Previous repair</span><span class="font-medium">{{ $history->previous_repair_performed ?: 'Not provided' }}</span></div>
                                            <div><span class="hint block">Date &amp; provider</span><span class="font-medium">{{ trim(($history->previous_repair_date ?? '').($history->previous_repair_provider ? ' · '.$history->previous_repair_provider : ''), ' ·') ?: 'Not provided' }}</span></div>
                                            <div><span class="hint block">Related to current issue?</span><span class="font-medium">{{ $history->sameProblemLabel() }}</span></div>
                                        </div>
                                        @if($history->additional_info)
                                            <div><span class="hint block">Additional information</span><span>{{ $history->additional_info }}</span></div>
                                        @endif
                                    @endif
                                    @if($otherDeviceTickets->isNotEmpty())
                                        <div class="pt-2 border-t border-[var(--border-row)] flex flex-col gap-1">
                                            <span class="hint font-semibold">Prior shop visits for this device</span>
                                            @foreach($otherDeviceTickets as $pastTicket)
                                                <div class="flex items-center justify-between gap-2 py-1">
                                                    <span>
                                                        @if($user->can('view', $pastTicket))
                                                            <a href="{{ route('repairs.show', $pastTicket) }}" class="lk">{{ $pastTicket->ticket_number }}</a>
                                                        @else
                                                            <span class="font-semibold">{{ $pastTicket->ticket_number }}</span>
                                                        @endif
                                                        <span class="hint ml-1">{{ $pastTicket->problem_description }}</span>
                                                    </span>
                                                    <span class="{{ $pastTicket->chipClass() }}">{{ $pastTicket->status }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </details>
                        @endif
                    </div>

                    {{-- LEGACY MULTI-DEVICE TICKET SUB-DEVICE SELECTOR (ONE EDITABLE AT A TIME) --}}
                    @if($ticket->ticketDevices->count() > 1)
                        <div class="rounded-lg border border-[var(--border-row)] p-4 flex flex-col gap-3">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <span class="font-semibold text-sm">Sub-devices on this legacy ticket ({{ $ticket->ticketDevices->count() }})</span>
                                <span class="hint text-xs">Select one device to update</span>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($ticket->ticketDevices as $tDev)
                                    <button type="button"
                                            class="tab-pill text-xs"
                                            :class="selectedSubDeviceId === {{ $tDev->id }} ? 'active' : ''"
                                            @click="selectedSubDeviceId = {{ $tDev->id }}">
                                        {{ $tDev->device?->brand_model ?? 'Device' }} · {{ $tDev->status }}
                                    </button>
                                @endforeach
                            </div>
                            @foreach($ticket->ticketDevices as $tDev)
                                <div x-show="selectedSubDeviceId === {{ $tDev->id }}" x-cloak class="pt-2 border-t border-[var(--border-row)] flex flex-col gap-2.5 text-sm">
                                    <div class="flex justify-between gap-2 flex-wrap">
                                        <div>
                                            <strong>{{ $tDev->device?->brand_model ?? 'Device' }}</strong>
                                            <div class="hint text-xs">{{ $tDev->problem_description }}</div>
                                        </div>
                                        <span class="{{ $tDev->chipClass() }}">{{ $tDev->status }}</span>
                                    </div>
                                    @if($canEdit && ! $ticket->isClosed())
                                        <form action="{{ route('repairs.devices.status', [$ticket, $tDev]) }}" method="POST" class="grid grid-cols-1 sm:grid-cols-[200px_1fr_auto] gap-2 items-end no-print">
                                            @csrf
                                            @method('PATCH')
                                            <div class="fld">
                                                <label for="dev-st-{{ $tDev->id }}">Sub-device status</label>
                                                <select id="dev-st-{{ $tDev->id }}" name="status" class="input-box h-9 text-xs">
                                                    @foreach([
                                                        \App\Models\RepairTicket::STATUS_RECEIVED,
                                                        \App\Models\RepairTicket::STATUS_DIAGNOSING,
                                                        \App\Models\RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
                                                        \App\Models\RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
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
                                                <label for="dev-note-{{ $tDev->id }}">Work note (optional)</label>
                                                <input id="dev-note-{{ $tDev->id }}" name="work_performed" type="text" class="input-box h-9 text-xs" value="{{ $tDev->work_performed }}" placeholder="Optional note for this device">
                                            </div>
                                            <button type="submit" class="btn btn-q h-9 px-3 text-xs">Update</button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    {{-- TECHNICAL INSPECTION & DIAGNOSIS --}}
                    @if($canEdit)
                        <form action="{{ route('repairs.details', $ticket) }}" method="POST" class="flex flex-col gap-4">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="inspection_form" value="1">

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs">
                                <label class="flex items-center gap-2 min-h-[36px] cursor-pointer">
                                    <input type="checkbox" name="powers_on" value="1" class="w-4 h-4 accent-[#C77700]" @checked($ticket->powers_on)>
                                    <span>Powers on</span>
                                </label>
                                <label class="flex items-center gap-2 min-h-[36px] cursor-pointer">
                                    <input type="checkbox" name="sim_sd_removed" value="1" class="w-4 h-4 accent-[#C77700]" @checked($ticket->sim_sd_removed)>
                                    <span>SIM/SD removed</span>
                                </label>
                                <label class="flex items-center gap-2 min-h-[36px] cursor-pointer">
                                    <input type="checkbox" name="backup_offered" value="1" class="w-4 h-4 accent-[#C77700]" @checked($ticket->backup_offered)>
                                    <span>Backup offered</span>
                                </label>
                            </div>

                            @php $faultHints = $ticket->suggestedFaults(); @endphp
                            @if(count($faultHints) > 0)
                                <div class="flex flex-wrap gap-1.5 items-center text-xs">
                                    <span class="hint">Hints:</span>
                                    @foreach($faultHints as $fh)
                                        <span class="chip dg">{{ $fh }}</span>
                                    @endforeach
                                </div>
                            @endif

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                                <div class="fld">
                                    <label for="find">Technical findings</label>
                                    <textarea class="input-box" id="find" name="findings" rows="3" placeholder="Confirmed bench findings">{{ $ticket->findings }}</textarea>
                                </div>
                                <div class="fld">
                                    <label for="rec-rep">Recommended repair</label>
                                    <textarea class="input-box" id="rec-rep" name="recommended_repair" rows="3" placeholder="Component replacement or repair procedure">{{ $ticket->recommended_repair }}</textarea>
                                </div>
                            </div>

                            <div class="fld">
                                <label for="plain">Customer-friendly explanation (shown on tracking portal)</label>
                                <textarea class="input-box" id="plain" name="customer_explanation" rows="2" placeholder="Plain-language summary for the customer">{{ $ticket->customer_explanation }}</textarea>
                            </div>

                            <div class="flex justify-end">
                                <button type="submit" class="btn btn-q">Save inspection &amp; diagnosis</button>
                            </div>
                        </form>
                    @else
                        <div class="flex flex-col gap-3 text-sm">
                            <div class="flex flex-wrap gap-1.5 text-xs">
                                <span class="chip {{ $ticket->powers_on ? 'rd' : 'rc' }}">Powers on: {{ $ticket->powers_on ? 'Yes' : 'No' }}</span>
                                <span class="chip {{ $ticket->sim_sd_removed ? 'rd' : 'rc' }}">SIM/SD removed: {{ $ticket->sim_sd_removed ? 'Yes' : 'No' }}</span>
                                <span class="chip {{ $ticket->backup_offered ? 'rd' : 'rc' }}">Backup offered: {{ $ticket->backup_offered ? 'Yes' : 'No' }}</span>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <div class="hint text-xs">Technical findings</div>
                                    <div class="mt-0.5">{{ $ticket->findings ?: 'No technical findings recorded yet.' }}</div>
                                </div>
                                <div>
                                    <div class="hint text-xs">Recommended repair</div>
                                    <div class="mt-0.5">{{ $ticket->recommended_repair ?: 'Not recorded yet.' }}</div>
                                </div>
                            </div>
                            @if($ticket->customer_explanation)
                                <div>
                                    <div class="hint text-xs">Customer explanation</div>
                                    <div class="mt-0.5">{{ $ticket->customer_explanation }}</div>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            {{-- TAB 2: QUOTATION --}}
            <div role="tabpanel"
                 id="repair-panel-quotation"
                 aria-labelledby="repair-tab-quotation"
                 @if($defaultTab !== 'quotation') hidden @endif
                 :hidden="activeTab !== 'quotation'">
                <div class="flex flex-col gap-4">
                    {{-- ACTIVE QUOTATION SUMMARY CARD (CLEAN BREAKDOWN) --}}
                    @if($displayQuotation)
                        <div class="rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-4 sm:p-5 flex flex-col gap-3.5">
                            <div class="flex items-start justify-between gap-3 flex-wrap">
                                <div>
                                    <h3 class="hd text-base m-0">Repair quotation</h3>
                                    <p class="hint text-xs mt-0.5 mb-0">
                                        Quotation #{{ $displayQuotation->version }}
                                        @if($displayQuotation->createdBy) · Prepared by {{ $displayQuotation->createdBy->name }} @endif
                                        · {{ $displayQuotation->created_at?->format('M j, Y') }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="{{ $displayQuotation->isApproved() ? 'chip rd' : ($displayQuotation->isDeclined() ? 'chip dc' : 'chip wp') }}">
                                        {{ $displayQuotation->approval_status }}
                                    </span>
                                    @if($canManageQuotation)
                                        <button type="button" class="btn btn-q h-8 min-h-[32px] px-2.5 text-xs no-print" @click="quoteFormOpen = !quoteFormOpen">
                                            <span x-text="quoteFormOpen ? 'Close form' : 'Revise (v{{ $nextQuoteVersion }})'">Revise (v{{ $nextQuoteVersion }})</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                            @if($displayQuotation->revision_reason)
                                <div class="px-3 py-2 rounded-md bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)] text-xs">
                                    <strong>Revision reason:</strong> {{ $displayQuotation->revision_reason }}
                                </div>
                            @endif

                            <div class="divide-y divide-[var(--border-row)] text-sm">
                                <div class="py-2 flex items-center justify-between gap-3">
                                    <div>
                                        <span class="text-[var(--ink-primary)]">Replacement parts</span>
                                        @if($displayQuotation->parts_summary)
                                            <span class="hint text-xs block">{{ $displayQuotation->parts_summary }}</span>
                                        @endif
                                    </div>
                                    <span class="font-medium tabular-nums">₱{{ number_format((float) $displayQuotation->parts_cost, 2) }}</span>
                                </div>
                                <div class="py-2 flex items-center justify-between gap-3">
                                    <div>
                                        <span class="text-[var(--ink-primary)]">Labor fee</span>
                                        @if($displayQuotation->recommended_repair)
                                            <span class="hint text-xs block">{{ $displayQuotation->recommended_repair }}</span>
                                        @endif
                                    </div>
                                    <span class="font-medium tabular-nums">₱{{ number_format((float) $displayQuotation->labor_cost, 2) }}</span>
                                </div>
                                @if((float) $displayQuotation->service_fee > 0)
                                    <div class="py-2 flex items-center justify-between gap-3">
                                        <span>Service charge</span>
                                        <span class="font-medium tabular-nums">₱{{ number_format((float) $displayQuotation->service_fee, 2) }}</span>
                                    </div>
                                @endif
                                @if((float) $displayQuotation->discount > 0)
                                    <div class="py-2 flex items-center justify-between gap-3 text-[var(--status-success-fg)]">
                                        <span>Discount</span>
                                        <span class="font-medium tabular-nums">−₱{{ number_format((float) $displayQuotation->discount, 2) }}</span>
                                    </div>
                                @endif
                            </div>

                            <div class="flex items-baseline justify-between gap-3 pt-2.5 border-t border-[var(--border-panel)]">
                                <span class="font-semibold text-sm">Total estimate</span>
                                <span class="hd text-xl tabular-nums">₱{{ number_format((float) $displayQuotation->estimated_total, 2) }}</span>
                            </div>

                            @if($displayQuotation->diagnosis_notes)
                                <p class="hint text-xs m-0">{{ $displayQuotation->diagnosis_notes }}</p>
                            @endif

                            @if($displayQuotation->decided_at)
                                <p class="text-xs m-0 {{ $displayQuotation->isApproved() ? 'text-[var(--status-success-fg)]' : 'text-[var(--status-danger-fg)]' }}">
                                    {{ $displayQuotation->approval_status }} on {{ $displayQuotation->decided_at->format('M j, Y g:i a') }}
                                    @if($displayQuotation->recordedBy) · recorded by {{ $displayQuotation->recordedBy->name }} @endif
                                    @if($displayQuotation->decision_notes) — “{{ $displayQuotation->decision_notes }}” @endif
                                </p>
                            @endif
                        </div>
                    @else
                        <div class="rounded-lg border border-dashed border-[var(--border-control)] p-4 flex items-center justify-between gap-3 flex-wrap">
                            <div>
                                <div class="font-semibold text-sm">No quotation prepared yet</div>
                                <div class="hint text-xs mt-0.5">Prepare an itemized estimate for this device to request customer approval.</div>
                            </div>
                            @if($canManageQuotation)
                                <button type="button" class="btn btn-q text-xs no-print" @click="quoteFormOpen = !quoteFormOpen">
                                    <span x-text="quoteFormOpen ? 'Hide form' : 'Prepare estimate (v1)'">Prepare estimate (v1)</span>
                                </button>
                            @endif
                        </div>
                    @endif

                    {{-- PENDING CUSTOMER APPROVAL DECISION PANEL --}}
                    @if($canManageQuotation && $pendingQuotation)
                        <div class="rounded-lg bg-[var(--status-warn-bg)] border border-[var(--accent-amber)]/45 p-4 flex flex-col gap-3 no-print">
                            <div>
                                <div class="font-semibold text-sm text-[var(--ink-primary)]">
                                    Record customer decision — Quotation v{{ $pendingQuotation->version }} (₱{{ number_format((float) $pendingQuotation->estimated_total, 2) }})
                                </div>
                                <p class="hint text-xs mt-0.5 mb-0">Customers can also approve or decline online via their tracking link.</p>
                            </div>
                            <form action="{{ route('repairs.quotations.decision', [$ticket, $pendingQuotation]) }}" method="POST" class="flex flex-col gap-2.5">
                                @csrf
                                <div class="fld">
                                    <label for="decision-notes">Decision notes (optional)</label>
                                    <input id="decision-notes" type="text" name="decision_notes" class="input-box" placeholder="e.g., Customer agreed in person at the counter">
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button type="submit" name="decision" value="Approved" class="btn btn-p text-xs">Approve v{{ $pendingQuotation->version }}</button>
                                    <button type="submit" name="decision" value="Declined" class="btn btn-q text-xs text-[var(--status-danger-fg)]">Decline v{{ $pendingQuotation->version }}</button>
                                </div>
                            </form>
                        </div>
                    @endif

                    {{-- PREPARE / REVISE QUOTATION FORM --}}
                    @if($canManageQuotation)
                        <form x-show="quoteFormOpen" x-cloak
                              x-data="{
                                  parts: Number(@js(old('parts_cost', number_format($ticket->partsCost(), 2, '.', '')))) || 0,
                                  labor: Number(@js(old('labor_cost', number_format((float) $ticket->labor_cost, 2, '.', '')))) || 0,
                                  fee: Number(@js(old('service_fee', number_format((float) $ticket->service_fee, 2, '.', '')))) || 0,
                                  disc: Number(@js(old('discount', number_format((float) $ticket->discount, 2, '.', '')))) || 0,
                                  get estimatedTotal() {
                                      return Math.max(0, (Number(this.parts) || 0) + (Number(this.labor) || 0) + (Number(this.fee) || 0) - (Number(this.disc) || 0));
                                  }
                              }"
                              action="{{ route('repairs.quotations.store', $ticket) }}" method="POST"
                              class="rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-4 flex flex-col gap-3.5 no-print">
                            @csrf
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="font-semibold text-sm m-0">
                                    {{ $ticket->quotations->isEmpty() ? 'Prepare estimate (v1)' : 'Prepare revised quotation (v'.$nextQuoteVersion.')' }}
                                </h3>
                                <span class="hint text-xs">{{ $ticket->ticket_number }}</span>
                            </div>

                            @if($ticket->quotations->isNotEmpty())
                                <div class="px-3 py-2 rounded-md bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)] text-xs">
                                    Creating a revised quotation requires renewed customer approval before continuing repair work.
                                </div>
                                <div class="fld">
                                    <label for="q-rev-reason">Reason for revision *</label>
                                    <input id="q-rev-reason" name="revision_reason" type="text" class="input-box" value="{{ old('revision_reason') }}" required placeholder="Explain the newly discovered issue or cost change">
                                </div>
                            @endif

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div class="fld">
                                    <label for="q-problem">Identified problem *</label>
                                    <textarea id="q-problem" name="identified_problem" rows="2" class="input-box" required placeholder="Confirmed fault">{{ old('identified_problem', $ticket->findings ?: $ticket->problem_description) }}</textarea>
                                </div>
                                <div class="fld">
                                    <label for="q-rec">Recommended repair *</label>
                                    <textarea id="q-rec" name="recommended_repair" rows="2" class="input-box" required placeholder="Proposed repair work">{{ old('recommended_repair', $ticket->recommended_repair) }}</textarea>
                                </div>
                            </div>

                            <div class="fld">
                                <label for="q-parts-sum">Replacement parts summary (optional — leave blank for labor-only repairs)</label>
                                <input id="q-parts-sum" name="parts_summary" type="text" class="input-box" placeholder="e.g., Original OLED assembly" value="{{ old('parts_summary') }}">
                            </div>

                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <div class="fld">
                                    <label for="q-parts-cost">Parts (₱)</label>
                                    <input id="q-parts-cost" name="parts_cost" type="number" step="0.01" min="0" class="input-box" value="{{ old('parts_cost', number_format($ticket->partsCost(), 2, '.', '')) }}" x-model.number="parts">
                                </div>
                                <div class="fld">
                                    <label for="q-labor-cost">Labor (₱) *</label>
                                    <input id="q-labor-cost" name="labor_cost" type="number" step="0.01" min="0" class="input-box" value="{{ old('labor_cost', number_format((float) $ticket->labor_cost, 2, '.', '')) }}" x-model.number="labor" required>
                                </div>
                                <div class="fld">
                                    <label for="q-service-fee">Service fee (₱)</label>
                                    <input id="q-service-fee" name="service_fee" type="number" step="0.01" min="0" class="input-box" value="{{ old('service_fee', number_format((float) $ticket->service_fee, 2, '.', '')) }}" x-model.number="fee">
                                </div>
                                <div class="fld">
                                    <label for="q-discount">Discount (₱)</label>
                                    <input id="q-discount" name="discount" type="number" step="0.01" min="0" class="input-box" value="{{ old('discount', number_format((float) $ticket->discount, 2, '.', '')) }}" x-model.number="disc">
                                </div>
                            </div>

                            <div class="fld" x-show="estimatedTotal <= 0" x-cloak>
                                <label for="q-zero-reason">Zero-cost repair justification *</label>
                                <input id="q-zero-reason" name="zero_cost_reason" type="text" class="input-box" value="{{ old('zero_cost_reason') }}" :required="estimatedTotal <= 0" placeholder="e.g., Warranty coverage, goodwill re-seating, or complimentary check">
                            </div>

                            <div class="flex items-center justify-between gap-3 pt-2 border-t border-[var(--border-row)]">
                                <div class="text-sm">
                                    <span class="hint mr-2">Calculated total</span>
                                    <strong class="hd text-lg tabular-nums" x-text="'₱' + estimatedTotal.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></strong>
                                </div>
                                <div class="flex gap-2">
                                    <button type="button" class="btn btn-q text-xs" @click="quoteFormOpen = false">Cancel</button>
                                    <button type="submit" class="btn btn-p text-xs">Save quotation v{{ $nextQuoteVersion }}</button>
                                </div>
                            </div>
                        </form>
                    @endif

                    {{-- QUOTATION VERSION HISTORY --}}
                    @if($ticket->quotations->count() > 1)
                        <details class="rounded-lg border border-[var(--border-row)] px-4 py-3">
                            <summary class="cursor-pointer text-xs font-semibold text-[var(--ink-primary)]">Quotation version history ({{ $ticket->quotations->count() }})</summary>
                            <div class="mt-3 divide-y divide-[var(--border-row)] text-xs">
                                @foreach($ticket->quotations as $q)
                                    <div class="py-2.5 flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <strong>v{{ $q->version }}</strong>
                                            <span class="ml-1.5 {{ $q->isApproved() ? 'chip rd' : ($q->isDeclined() ? 'chip dc' : 'chip wp') }}">{{ $q->approval_status }}</span>
                                            <span class="hint ml-1.5">{{ $q->created_at?->format('M j, Y g:i a') }}</span>
                                            @if($q->revision_reason)
                                                <div class="hint mt-0.5">Reason: {{ $q->revision_reason }}</div>
                                            @endif
                                        </div>
                                        <div class="flex items-center gap-3">
                                            <span class="font-semibold tabular-nums">₱{{ number_format((float) $q->estimated_total, 2) }}</span>
                                            <a href="{{ route('repairs.quotations.document', [$ticket, $q]) }}" class="lk">Print</a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </div>
            </div>

            {{-- TAB 3: REPAIR & PARTS --}}
            <div role="tabpanel"
                 id="repair-panel-repair"
                 aria-labelledby="repair-tab-repair"
                 @if($defaultTab !== 'repair') hidden @endif
                 :hidden="activeTab !== 'repair'">
                <div class="flex flex-col gap-4">
                    {{-- WORK PERFORMED / COMPLETION SUMMARY IF RECORDED --}}
                    @if($ticket->work_performed || $ticket->completion_summary)
                        <div class="rounded-lg bg-[var(--status-success-bg)] border border-[var(--status-success-fg)]/20 p-4 text-sm">
                            <div class="text-xs font-semibold text-[var(--status-success-fg)]">Work performed</div>
                            <p class="m-0 mt-1 text-[var(--ink-primary)]">{{ $ticket->work_performed ?: $ticket->completion_summary }}</p>
                            @if($ticket->quality_checked_at)
                                <div class="hint text-xs mt-1">Quality check passed {{ $ticket->quality_checked_at->format('M j, Y g:i a') }}</div>
                            @endif
                        </div>
                    @endif

                    {{-- PARTS CONSUMED --}}
                    <div class="flex flex-col gap-3">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <div>
                                <h3 class="hd text-base m-0">Parts consumed</h3>
                                <p class="hint text-xs m-0 mt-0.5">Inventory is deducted only when replacement parts are attached to this device.</p>
                            </div>
                            @if($canEdit && $canPerformRepair && $repairAuthorized)
                                <div class="flex items-center gap-2 no-print">
                                    <button type="button" class="btn btn-q h-8 min-h-[32px] px-3 text-xs" @click="addPartOpen = !addPartOpen; if (addPartOpen) damagedOpen = false">
                                        <span x-text="addPartOpen ? 'Cancel' : 'Add part'">Add part</span>
                                    </button>
                                    <button type="button" class="btn btn-q h-8 min-h-[32px] px-3 text-xs text-[var(--status-danger-fg)]" @click="damagedOpen = !damagedOpen; if (damagedOpen) addPartOpen = false">
                                        <span x-text="damagedOpen ? 'Cancel' : 'Report DOA part'">Report DOA part</span>
                                    </button>
                                </div>
                            @endif
                        </div>

                        @if($ticket->partsUsed->isNotEmpty())
                            <div class="divide-y divide-[var(--border-row)] border-y border-[var(--border-row)]">
                                @foreach($ticket->partsUsed as $tp)
                                    <div class="py-2.5 flex flex-wrap items-center justify-between gap-2 text-sm">
                                        <div>
                                            <div class="font-medium">{{ $tp->part_name }}</div>
                                            <div class="hint text-xs">
                                                ₱{{ number_format((float) $tp->unit_price, 2) }} each
                                                @if($tp->part) · {{ $tp->part->stock_quantity }} remaining in stock @endif
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-3">
                                            <span class="font-semibold tabular-nums">×{{ $tp->quantity }} · ₱{{ number_format($tp->lineTotal(), 2) }}</span>
                                            @if($canEdit && $canPerformRepair && $repairAuthorized && ! $isPaid && ! $ticket->isClosed())
                                                <form action="{{ route('repairs.parts.remove', [$ticket, $tp]) }}" method="POST" class="m-0 no-print">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="sb text-xs">Remove</button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="hint text-xs m-0 py-2">No replacement parts attached. Labor-only repairs and existing-component fixes do not require part deductions.</p>
                        @endif

                        @if($canEdit && ! ($canPerformRepair && $repairAuthorized))
                            <div class="px-3.5 py-2.5 rounded-md bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)] text-xs">
                                @if(! $ticket->hasApprovedQuotation() || $ticket->hasPendingRevision())
                                    Customer approval on the active quotation is required before attaching parts or starting repair work.
                                @elseif($ticket->technician_id === null)
                                    Assign or claim a technician to begin repair work and attach replacement parts.
                                @else
                                    Assigned to {{ $ticket->technician?->name }}. Only the assigned technician can consume parts or advance repair work.
                                @endif
                            </div>
                        @endif

                        {{-- ADD PART FORM --}}
                        @if($canEdit && $canPerformRepair && $repairAuthorized)
                            <form x-show="addPartOpen" x-cloak
                                  x-data="{ ticketScanCode: '', ticketScanMsg: '' }"
                                  action="{{ route('repairs.parts.attach', $ticket) }}" method="POST"
                                  class="rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-4 flex flex-col gap-3 no-print">
                                @csrf
                                <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                                <div class="flex flex-wrap gap-2 items-end">
                                    <div class="fld flex-[1_1_220px]">
                                        <label for="ticket-part-scan">Scan part barcode / SKU (optional)</label>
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
                                               placeholder="Scan barcode and press Enter">
                                    </div>
                                    <span x-show="ticketScanMsg" x-cloak class="text-xs font-medium text-[var(--status-success-fg)] pb-2" x-text="ticketScanMsg"></span>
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
                                    <button type="submit" class="btn btn-p text-xs">Attach part</button>
                                </div>
                            </form>

                            <form x-show="damagedOpen" x-cloak action="{{ route('repairs.parts.damaged', $ticket) }}" method="POST"
                                  class="rounded-lg border border-[var(--status-danger-fg)]/30 bg-[var(--status-danger-bg)]/40 p-4 flex flex-wrap gap-3 items-end no-print">
                                @csrf
                                <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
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
                                <button type="submit" class="btn btn-q text-xs text-[var(--status-danger-fg)]">Record damaged</button>
                            </form>
                        @endif
                    </div>

                    {{-- ALTERNATIVE WORKFLOW TRANSITIONS (HOLD, WAITING PARTS, REWORK, UNREPAIRABLE) --}}
                    @if($canEdit && ! $ticket->isClosed())
                        @php
                            $altActions = [];
                            if ($canPerformRepair && $repairAuthorized) {
                                if ($ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_ON_HOLD)) {
                                    $altActions[] = ['status' => \App\Models\RepairTicket::STATUS_ON_HOLD, 'label' => 'Put on hold', 'danger' => false];
                                }
                                if ($ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_AWAITING_PARTS)) {
                                    $altActions[] = ['status' => \App\Models\RepairTicket::STATUS_AWAITING_PARTS, 'label' => 'Waiting for parts', 'danger' => false];
                                }
                                if (in_array($ticket->status, [\App\Models\RepairTicket::STATUS_QUALITY_CHECK, \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP], true) && ! $isPaid && $ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_IN_PROGRESS)) {
                                    $altActions[] = ['status' => \App\Models\RepairTicket::STATUS_IN_PROGRESS, 'label' => 'Return to In Progress', 'danger' => false];
                                }
                            }
                            if ($ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_UNREPAIRABLE) && ($canPerformRepair || ! $ticket->hasApprovedQuotation())) {
                                $altActions[] = ['status' => \App\Models\RepairTicket::STATUS_UNREPAIRABLE, 'label' => 'Mark unrepairable', 'danger' => true];
                            }
                        @endphp
                        @if($altActions !== [])
                            <div class="pt-3 border-t border-[var(--border-row)] flex flex-wrap items-center justify-between gap-2 no-print">
                                <span class="hint text-xs">Other status actions</span>
                                <div class="flex flex-wrap gap-2">
                                    @foreach($altActions as $act)
                                        <button type="button"
                                                class="btn btn-q h-8 min-h-[32px] px-3 text-xs {{ $act['danger'] ? 'text-[var(--status-danger-fg)]' : '' }}"
                                                @click="altStatusModal = @js($act['status'])">
                                            {{ $act['label'] }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endif
                </div>
            </div>

            {{-- TAB 4: PHOTOS & MESSAGES --}}
            <div role="tabpanel"
                 id="repair-panel-media"
                 aria-labelledby="repair-tab-media"
                 @if($defaultTab !== 'media') hidden @endif
                 :hidden="activeTab !== 'media'">
                <div class="flex flex-col gap-5">
                    {{-- PHOTOS --}}
                    <div class="flex flex-col gap-3">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <div>
                                <h3 class="hd text-base m-0">Device photos</h3>
                                <p class="hint text-xs m-0 mt-0.5">Visible to the customer on the tracking portal.</p>
                            </div>
                            @if($canEdit)
                                <button type="button" class="btn btn-q h-8 min-h-[32px] px-3 text-xs no-print" @click="uploadPhotoOpen = !uploadPhotoOpen">
                                    <span x-text="uploadPhotoOpen ? 'Cancel upload' : 'Upload photo'">Upload photo</span>
                                </button>
                            @endif
                        </div>

                        @if($hasPhotoErrors)
                            <div role="alert" class="px-3 py-2 rounded-md bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] text-xs font-medium">
                                {{ $errors->first('photo') ?: $errors->first('stage') }}
                            </div>
                        @endif

                        @if($ticket->photos->isNotEmpty())
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                @foreach($ticket->photos as $photo)
                                    <div class="border border-[var(--border-row)] rounded-lg p-2 bg-[var(--surface-subtle)] flex flex-col gap-1.5 relative">
                                        <div class="relative w-full h-28 rounded overflow-hidden bg-[var(--surface-muted-pill)]">
                                            <button type="button"
                                                    class="w-full h-full block p-0 border-0 bg-transparent cursor-zoom-in"
                                                    @click="lightboxPhoto = { url: @js($photo->url), label: @js($photo->caption ?: str_replace('_', ' ', $photo->stage)), date: @js($photo->created_at?->format('M j, Y g:i a')) }"
                                                    aria-label="Enlarge {{ str_replace('_', ' ', $photo->stage) }} photo">
                                                <img src="{{ $photo->url }}" alt="{{ $photo->caption ?: str_replace('_', ' ', $photo->stage) }}" class="w-full h-full object-cover">
                                            </button>
                                            @if($canEdit)
                                                <button type="button"
                                                        @click="deletePhotoUrl = @js(route('repairs.photos.destroy', [$ticket, $photo])); deletePhotoLabel = @js(str_replace('_', ' ', $photo->stage))"
                                                        class="absolute top-1.5 right-1.5 z-10 w-7 h-7 rounded-full bg-[#15211D]/85 hover:bg-[#9A2A14] text-white flex items-center justify-center border-0 cursor-pointer no-print"
                                                        aria-label="Delete {{ str_replace('_', ' ', $photo->stage) }} photo">
                                                    <svg class="w-3.5 h-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                                                </button>
                                            @endif
                                        </div>
                                        <span class="text-xs font-medium truncate">{{ $photo->caption ?: str_replace('_', ' ', $photo->stage) }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="hint text-xs m-0">No device photos uploaded yet.</p>
                        @endif

                        @if($canEdit)
                            <form x-show="uploadPhotoOpen" x-cloak action="{{ route('repairs.photos.store', $ticket) }}" method="POST" enctype="multipart/form-data"
                                  class="rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-4 flex flex-wrap gap-3 items-end no-print">
                                @csrf
                                <div class="fld flex-[1_1_180px]">
                                    <label for="ph-stage">Stage</label>
                                    <select id="ph-stage" name="stage" class="input-box">
                                        <option value="before_front">Before repair, front</option>
                                        <option value="before_back">Before repair, back</option>
                                        <option value="during">During repair</option>
                                        <option value="after">After repair</option>
                                    </select>
                                </div>
                                <div class="fld flex-[2_1_240px]">
                                    <label for="ph-file">Photo (JPG/PNG, max 5 MB)</label>
                                    <input id="ph-file" name="photo" type="file" accept="image/*" required class="input-box py-2 text-xs">
                                </div>
                                <button type="submit" class="btn btn-p text-xs">Upload</button>
                            </form>
                        @endif
                    </div>

                    {{-- CUSTOMER MESSAGES --}}
                    <div class="pt-4 border-t border-[var(--border-row)] flex flex-col gap-3">
                        <h3 class="hd text-base m-0">Customer messages ({{ $ticket->messages->count() }})</h3>
                        <div class="flex flex-col gap-2 max-h-72 overflow-y-auto">
                            @forelse($ticket->messages as $msg)
                                <div class="p-3 rounded-lg text-xs max-w-[85%] {{ $msg->sender_type === 'customer' ? 'self-start bg-[var(--status-warn-bg)] text-[var(--ink-primary)]' : 'self-end bg-[#111] text-white' }}">
                                    <div class="opacity-75 mb-1">{{ $msg->sender_name }} · {{ $msg->created_at?->format('M j, g:i a') }}</div>
                                    <div class="whitespace-pre-wrap">{{ $msg->body }}</div>
                                    @if($msg->attachmentUrl())
                                        <img src="{{ $msg->attachmentUrl() }}" alt="Message attachment" class="mt-2 max-w-[180px] rounded border border-[var(--border-panel)]">
                                    @endif
                                </div>
                            @empty
                                <p class="hint text-xs m-0">No messages with the customer yet.</p>
                            @endforelse
                        </div>
                        @if($canEdit)
                            <form action="{{ route('repairs.messages.reply', $ticket) }}" method="POST" class="flex gap-2 no-print">
                                @csrf
                                <label for="quick-msg-body" class="visually-hidden">Message to customer</label>
                                <input id="quick-msg-body" type="text" name="body" class="input-box flex-1" placeholder="Send update to customer portal..." required>
                                <button type="submit" class="btn btn-q shrink-0">Send</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>

            {{-- TAB 5: HISTORY --}}
            <div role="tabpanel"
                 id="repair-panel-history"
                 aria-labelledby="repair-tab-history"
                 @if($defaultTab !== 'history') hidden @endif
                 :hidden="activeTab !== 'history'">
                <div class="flex flex-col gap-4">
                    {{-- ACCOUNTABILITY STRIP --}}
                    <dl class="grid grid-cols-2 sm:grid-cols-4 gap-3 m-0 p-3.5 rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-row)] text-xs">
                        <div><dt class="hint">Received by</dt><dd class="m-0 font-semibold mt-0.5">{{ $ticket->receivedBy?->name ?? 'Staff' }}</dd></div>
                        <div><dt class="hint">Diagnosed by</dt><dd class="m-0 font-semibold mt-0.5">{{ $ticket->diagnosedBy?->name ?? 'Pending' }}</dd></div>
                        <div><dt class="hint">Assigned technician</dt><dd class="m-0 font-semibold mt-0.5">{{ $ticket->technician?->name ?? 'Unassigned' }}</dd></div>
                        <div><dt class="hint">Completed by</dt><dd class="m-0 font-semibold mt-0.5">{{ $ticket->completedBy?->name ?? 'Pending' }}</dd></div>
                    </dl>

                    @if($ticket->assignments->isNotEmpty())
                        <details class="rounded-lg border border-[var(--border-row)] px-4 py-3">
                            <summary class="cursor-pointer text-xs font-semibold">Assignment history ({{ $ticket->assignments->count() }})</summary>
                            <ul class="list-none p-0 m-0 mt-2.5 divide-y divide-[var(--border-row)] text-xs">
                                @foreach($ticket->assignments as $asgn)
                                    <li class="py-2">
                                        <strong>{{ $asgn->assignedTechnician?->name }}</strong> ({{ $asgn->status }})
                                        <span class="hint">· {{ $asgn->assigned_at?->format('M j, Y g:i A') }} by {{ $asgn->assignedBy?->name }}</span>
                                        @if($asgn->reason)
                                            <div class="hint mt-0.5">Reason: {{ $asgn->reason }}</div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif

                    @if($canEdit)
                        <form action="{{ route('repairs.notes.store', $ticket) }}" method="POST" class="flex gap-2 no-print">
                            @csrf
                            <label for="quick-timeline-note" class="visually-hidden">Add bench note</label>
                            <input id="quick-timeline-note" type="text" name="note" class="input-box flex-1" placeholder="Add internal bench note..." required>
                            <button type="submit" class="btn btn-q shrink-0">Add note</button>
                        </form>
                    @endif

                    <div class="flex flex-col gap-2.5">
                        @forelse($ticket->logs as $log)
                            <div class="border-l-2 border-[var(--border-control)] pl-3 flex flex-col gap-0.5">
                                <span class="text-sm font-medium">{{ $log->event_text }}</span>
                                <span class="hint text-xs">{{ $log->created_at?->format('M j, Y g:i a') }} · {{ $log->actor_name }}</span>
                            </div>
                        @empty
                            <p class="hint text-xs m-0">No activity recorded yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- COMPACT ASSIGNED TECHNICIAN ROW & SINGLE CONTEXTUAL PRIMARY ACTION --}}
            <footer class="pt-4 border-t border-[var(--border-row)] flex flex-col gap-3.5 no-print">
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <div>
                        <div class="hint text-xs">Assigned technician</div>
                        <div class="font-semibold text-sm text-[var(--ink-primary)] mt-0.5">
                            {{ $ticket->technician?->name ?? ($ticket->hasApprovedQuotation() ? 'Unassigned — ready for assignment' : 'Assigned after customer approval') }}
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        @if($canAssignTechnician && $ticket->hasApprovedQuotation() && ! $ticket->hasPendingRevision() && ! $ticket->isClosed())
                            <button type="button" class="text-xs font-semibold text-[var(--link-amber)] hover:underline bg-transparent border-0 p-1 cursor-pointer" @click="assignModalOpen = true">
                                {{ $ticket->technician_id ? 'Reassign' : 'Assign technician' }}
                            </button>
                        @elseif($canClaimTicket)
                            <form action="{{ route('repairs.claim', $ticket) }}" method="POST" class="m-0">
                                @csrf
                                <button type="submit" class="btn btn-q h-8 min-h-[32px] px-3 text-xs">Claim job</button>
                            </form>
                        @endif
                    </div>
                </div>

                {{-- ONE CLEAR CONTEXTUAL PRIMARY ACTION --}}
                @if(! $ticket->isClosed())
                    @if($ticket->statusGroup() === \App\Models\RepairTicket::STATUS_RECEIVED && $canEdit)
                        <form action="{{ route('repairs.status', $ticket) }}" method="POST" class="m-0">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_DIAGNOSING }}">
                            <input type="hidden" name="notify_customer" value="1">
                            <button type="submit" class="btn btn-p w-full justify-center">Start diagnosing</button>
                        </form>
                    @elseif($ticket->statusGroup() === \App\Models\RepairTicket::STATUS_DIAGNOSING && $canManageQuotation)
                        <button type="button" class="btn btn-p w-full justify-center" @click="selectTab('quotation'); quoteFormOpen = true">
                            Prepare quotation (v{{ $nextQuoteVersion }})
                        </button>
                    @elseif($pendingQuotation && $canManageQuotation)
                        <button type="button" class="btn btn-p w-full justify-center" @click="selectTab('quotation')">
                            Record customer approval (v{{ $pendingQuotation->version }})
                        </button>
                    @elseif($ticket->statusGroup() === \App\Models\RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT && $canAssignTechnician)
                        <button type="button" class="btn btn-p w-full justify-center" @click="assignModalOpen = true">
                            Assign repair technician
                        </button>
                    @elseif($canClaimTicket)
                        <form action="{{ route('repairs.claim', $ticket) }}" method="POST" class="m-0">
                            @csrf
                            <button type="submit" class="btn btn-p w-full justify-center">Claim &amp; assign to me</button>
                        </form>
                    @elseif($ticket->status === \App\Models\RepairTicket::STATUS_ASSIGNED && $canPerformRepair && $repairAuthorized)
                        <form action="{{ route('repairs.status', $ticket) }}" method="POST" class="m-0">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_IN_PROGRESS }}">
                            <input type="hidden" name="notify_customer" value="1">
                            <button type="submit" class="btn btn-p w-full justify-center">Start repair</button>
                        </form>
                    @elseif($ticket->statusGroup() === \App\Models\RepairTicket::STATUS_ON_HOLD && $canPerformRepair && $repairAuthorized)
                        <form action="{{ route('repairs.status', $ticket) }}" method="POST" class="m-0">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_IN_PROGRESS }}">
                            <input type="hidden" name="notify_customer" value="1">
                            <button type="submit" class="btn btn-p w-full justify-center">Resume repair</button>
                        </form>
                    @elseif($ticket->statusGroup() === \App\Models\RepairTicket::STATUS_IN_PROGRESS && $canPerformRepair && $repairAuthorized)
                        <div class="flex flex-col sm:flex-row gap-2">
                            <form action="{{ route('repairs.status', $ticket) }}" method="POST" class="m-0 flex-1">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_QUALITY_CHECK }}">
                                <input type="hidden" name="notify_customer" value="1">
                                <button type="submit" class="btn btn-p w-full justify-center">Move to Quality Checking</button>
                            </form>
                            <button type="button" class="btn btn-q justify-center shrink-0" @click="completeModalOpen = true">Mark Ready for Pickup</button>
                        </div>
                    @elseif($ticket->status === \App\Models\RepairTicket::STATUS_QUALITY_CHECK && $canPerformRepair && $repairAuthorized)
                        <button type="button" class="btn btn-p w-full justify-center" @click="completeModalOpen = true">
                            Complete &amp; mark Ready for Pickup
                        </button>
                    @elseif($ticket->isReadyForPickup() && $canViewInvoice)
                        <a href="{{ $order ? route('repair-orders.show', $order) : ($ticket->invoice ? route('invoices.show', $ticket->invoice) : route('invoices.for-ticket', $ticket)) }}"
                           class="btn btn-p w-full justify-center no-underline">
                            {{ $isPaid ? 'Release device at counter' : 'Collect payment & release device' }}
                        </a>
                    @endif
                @endif

                {{-- COMPACT FOOTER QUICK LINKS --}}
                <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 pt-1 text-xs">
                    @if($latestQuotation)
                        <a href="{{ route('repairs.quotations.document', [$ticket, $latestQuotation]) }}" class="hint hover:text-[var(--ink-primary)] no-underline inline-flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                            <span>Print quotation</span>
                        </a>
                    @endif
                    @if($canViewIntakeReceipt)
                        <a href="{{ route('repair-orders.receipt', $order) }}" class="hint hover:text-[var(--ink-primary)] no-underline inline-flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>
                            <span>Intake receipt</span>
                        </a>
                    @elseif(! $order)
                        <button type="button" class="hint hover:text-[var(--ink-primary)] bg-transparent border-0 p-0 cursor-pointer inline-flex items-center gap-1.5" @click="slipOpen = true">
                            <span>Customer slip</span>
                        </button>
                    @endif
                    <button type="button" class="hint hover:text-[var(--ink-primary)] bg-transparent border-0 p-0 cursor-pointer inline-flex items-center gap-1.5" @click="selectTab('media')">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        <span>Messages ({{ $ticket->messages->count() }})</span>
                    </button>
                </div>
            </footer>
        </section>

        @if($ticket->warranty)
            @php
                $latestWarrantyClaim = $ticket->warranty->claims->first();
            @endphp
            <div class="flex flex-col gap-2">
                @include('partials.warranty-card', [
                    'warranty' => $ticket->warranty,
                    'deviceLabel' => $ticket->deviceSummaryLabel(),
                    'repairLabel' => $ticket->approvedQuotation?->recommended_repair ?: $ticket->warranty->parts_covered,
                ])
                @if($latestWarrantyClaim && $user->hasModuleAccess('Warranty'))
                    <div class="panel px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="font-semibold">{{ $latestWarrantyClaim->claim_number }}</span>
                            <span class="{{ $latestWarrantyClaim->chipClass() }}">{{ $latestWarrantyClaim->status }}</span>
                        </div>
                        <a href="{{ route('warranty.claims.show', $latestWarrantyClaim) }}" class="btn btn-q h-8 min-h-[32px] px-3 text-xs no-underline">View warranty claim</a>
                    </div>
                @endif
            </div>
        @endif
    </main>

    {{-- MODAL: TECHNICIAN ASSIGNMENT / REASSIGNMENT --}}
    @if($canAssignTechnician)
        <dialog x-modal="assignModalOpen"
                @close="assignModalOpen = false"
                closedby="any"
                aria-labelledby="assign-modal-title"
                class="shop-dialog shop-dialog--narrow">
            <div class="p-6 flex flex-col gap-4">
                <div>
                    <h2 id="assign-modal-title" class="hd text-lg m-0">Technician assignment</h2>
                    <p class="hint text-xs mt-1 mb-0">
                        {{ $ticket->deviceSummaryLabel() }} ({{ $ticket->ticket_number }})
                        @if($ticket->diagnosedBy) · Diagnosed by {{ $ticket->diagnosedBy->name }} @endif
                    </p>
                </div>

                @if(! $ticket->hasApprovedQuotation() || $ticket->hasPendingRevision())
                    <p class="hint text-sm m-0">Customer approval on the active quotation is required before assigning a technician.</p>
                    <div class="flex justify-end">
                        <button type="button" class="btn btn-q" @click="assignModalOpen = false">Close</button>
                    </div>
                @else
                    <form action="{{ route('repairs.assign', $ticket) }}" method="POST" class="flex flex-col gap-3.5">
                        @csrf
                        @if($hasAssignErrors)
                            <div role="alert" class="px-3 py-2 rounded-md bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] text-xs font-medium">
                                {{ $errors->first('technician_id') ?: $errors->first('reason') }}
                            </div>
                        @endif
                        <div class="fld">
                            <label for="mgr-tech">{{ $ticket->technician_id ? 'Reassign repair technician' : 'Assign repair technician' }}</label>
                            <select id="mgr-tech" name="technician_id" class="input-box" required autofocus>
                                <option value="">Select technician...</option>
                                @foreach($technicians as $tech)
                                    @if($tech->id !== $ticket->technician_id)
                                        <option value="{{ $tech->id }}" @selected($ticket->technician_id === null && $ticket->diagnosed_by_user_id === $tech->id)>
                                            {{ $tech->name }}{{ $ticket->diagnosed_by_user_id === $tech->id ? ' (Diagnosed device)' : '' }}{{ $tech->specialty ? ' · '.$tech->specialty : '' }} ({{ $tech->active_repairs_count ?? 0 }} active)
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        @if($ticket->technician_id !== null)
                            <div class="fld">
                                <label for="mgr-reassign-reason">Reassignment reason *</label>
                                <input id="mgr-reassign-reason" name="reason" type="text" class="input-box" value="{{ old('reason') }}" placeholder="Required when changing assigned technician" required>
                            </div>
                        @endif
                        <div class="flex justify-end gap-2 pt-1">
                            <button type="button" class="btn btn-q" @click="assignModalOpen = false">Cancel</button>
                            <button type="submit" class="btn btn-p">{{ $ticket->technician_id ? 'Confirm reassignment' : 'Confirm assignment' }}</button>
                        </div>
                    </form>
                @endif
            </div>
        </dialog>
    @endif

    {{-- MODAL: SCHEDULE & DUE DATE --}}
    @if($canEdit)
        <dialog x-modal="scheduleModalOpen"
                @close="scheduleModalOpen = false"
                closedby="any"
                aria-labelledby="schedule-modal-title"
                class="shop-dialog shop-dialog--narrow">
            <div class="p-6 flex flex-col gap-4">
                <h2 id="schedule-modal-title" class="hd text-lg m-0">Schedule &amp; accountability</h2>
                <form action="{{ route('repairs.details', $ticket) }}" method="POST" class="flex flex-col gap-3.5">
                    @csrf
                    @method('PATCH')
                    <div class="fld">
                        <label for="tk-due-date">Estimated completion date</label>
                        <input id="tk-due-date" name="due_date" type="date" class="input-box" value="{{ old('due_date', $ticket->due_date?->format('Y-m-d')) }}" autofocus>
                    </div>
                    <div class="fld">
                        <label for="tk-due">Display note (optional)</label>
                        <input id="tk-due" name="due_label" type="text" class="input-box" value="{{ old('due_label', $ticket->due_label) }}" placeholder="e.g., Afternoon pickup">
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-q" @click="scheduleModalOpen = false">Cancel</button>
                        <button type="submit" class="btn btn-p">Save schedule</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif

    {{-- MODAL: COMPLETE REPAIR & MARK READY FOR PICKUP --}}
    @if($canPerformRepair && $repairAuthorized && ! $ticket->isReadyForPickup() && $ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_READY_FOR_PICKUP))
        <dialog x-modal="completeModalOpen"
                @close="completeModalOpen = false"
                closedby="any"
                aria-labelledby="complete-modal-title"
                class="shop-dialog shop-dialog--narrow">
            <div class="p-6 flex flex-col gap-4">
                <div>
                    <h2 id="complete-modal-title" class="hd text-lg m-0">Mark Ready for Pickup</h2>
                    <p class="hint text-xs mt-1 mb-0">Once ready, this device enters the counter queue for payment and customer handover.</p>
                </div>
                <form action="{{ route('repairs.status', $ticket) }}" method="POST" class="flex flex-col gap-3.5">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP }}">
                    @if($hasCompletionErrors)
                        <div role="alert" class="px-3 py-2 rounded-md bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] text-xs font-medium">
                            {{ $errors->first('work_performed') ?: $errors->first('quality_checked') }}
                        </div>
                    @endif
                    <div class="fld">
                        <label for="complete-work-performed">Work performed &amp; final test summary *</label>
                        <textarea id="complete-work-performed" name="work_performed" rows="3" class="input-box" placeholder="Describe completed repair work and quality checks" required autofocus>{{ old('work_performed', $ticket->work_performed) }}</textarea>
                    </div>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="quality_checked" value="1" class="w-4 h-4 accent-[#C77700]" required>
                        <span>Device passed quality checks</span>
                    </label>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="notify_customer" value="1" checked class="w-4 h-4 accent-[#C77700]">
                        <span>Notify customer by email</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" class="btn btn-q" @click="completeModalOpen = false">Cancel</button>
                        <button type="submit" class="btn btn-p">Mark Ready for Pickup</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif

    {{-- MODAL: ALTERNATIVE STATUS (ON HOLD, WAITING FOR PARTS, UNREPAIRABLE, REWORK) --}}
    @if($canEdit && ! $ticket->isClosed())
        <dialog x-modal="altStatusModal !== null"
                @close="altStatusModal = null"
                closedby="any"
                aria-labelledby="alt-status-title"
                class="shop-dialog shop-dialog--narrow">
            <div class="p-6 flex flex-col gap-4">
                <h2 id="alt-status-title" class="hd text-lg m-0" x-text="'Update status: ' + (altStatusModal || '')">Update status</h2>
                <form action="{{ route('repairs.status', $ticket) }}" method="POST" class="flex flex-col gap-3.5">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" :value="altStatusModal || ''">
                    <div class="fld">
                        <label for="alt-status-note" x-text="altStatusModal === 'Unrepairable' ? 'Reason device cannot be repaired *' : 'Note for log & customer (optional)'">Note</label>
                        <textarea id="alt-status-note" name="note" rows="3" class="input-box" :required="altStatusModal === 'Unrepairable'" placeholder="Add concise context"></textarea>
                    </div>
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" name="notify_customer" value="1" checked class="w-4 h-4 accent-[#C77700]">
                        <span>Notify customer by email</span>
                    </label>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-q" @click="altStatusModal = null">Cancel</button>
                        <button type="submit" class="btn btn-p">Confirm update</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif

    {{-- MODAL: CANCEL REPAIR --}}
    @if($canCancelTicket)
        <dialog x-modal="cancelOpen"
                @close="cancelOpen = false"
                closedby="any"
                aria-labelledby="cancel-ticket-title"
                class="shop-dialog shop-dialog--narrow">
            <div class="p-6 flex flex-col gap-4">
                <div>
                    <h2 id="cancel-ticket-title" class="hd text-lg m-0">Cancel device repair?</h2>
                    <p class="hint text-xs mt-1 mb-0">Cancelling {{ $ticket->ticket_number }} marks this device available for return without repair charge.</p>
                </div>
                <form action="{{ route('repairs.cancel', $ticket) }}" method="POST" class="flex flex-col gap-3.5">
                    @csrf
                    <div class="fld">
                        <label for="cancel-reason">Cancellation reason *</label>
                        <input id="cancel-reason" name="reason" type="text" class="input-box" placeholder="e.g., Customer requested return" required autofocus>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-q" @click="cancelOpen = false">Keep active</button>
                        <button type="submit" class="btn btn-p">Confirm cancellation</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif

    {{-- MODAL: PRINTABLE DEVICE BENCH TAG --}}
    <dialog x-modal="labelOpen"
            @close="labelOpen = false"
            closedby="any"
            aria-labelledby="repair-label-title"
            class="shop-dialog shop-dialog--narrow border-t-[6px] border-t-[#F5A623] print:shadow-none print:border print:w-full">
        <div class="p-6 flex flex-col gap-3 items-center text-center">
            <div class="flex gap-2.5 items-center">
                <img src="{{ asset('assets/logo.jpg') }}" alt="" aria-hidden="true" class="w-10 h-10 rounded-full object-cover">
                <h2 id="repair-label-title" class="hd text-lg m-0">{{ $shopSettings['shop_name'] ?? 'iRepair Gadget Service Center' }}</h2>
            </div>
            <div class="hd text-[38px] leading-none">{{ $ticket->ticket_number }}</div>
            <div class="font-semibold text-sm">{{ $ticket->customer?->name }} · {{ $ticket->device?->brand_model }}</div>
            <div class="hint text-xs">Due {{ $ticket->formattedDue() }} · Tech: {{ $ticket->technician?->name ?? 'Unassigned' }}</div>
            <div class="flex gap-2 pt-2 no-print">
                <button type="button" class="btn btn-q" @click="labelOpen = false">Close</button>
                <button type="button" class="btn btn-p" onclick="window.print()">Print tag</button>
            </div>
        </div>
    </dialog>

    {{-- MODAL: LEGACY PRINTABLE CUSTOMER SLIP --}}
    @unless($order)
        <dialog x-modal="slipOpen"
                @close="slipOpen = false"
                closedby="any"
                aria-labelledby="workbench-slip-title"
                class="shop-dialog border-t-[6px] border-t-[#F5A623] print:shadow-none print:border print:w-full">
            <div class="p-6 flex flex-col gap-3">
                <div class="flex gap-2.5 items-center">
                    <img src="{{ asset('assets/logo.jpg') }}" alt="" class="w-10 h-10 rounded-full object-cover" aria-hidden="true">
                    <div>
                        <h2 id="workbench-slip-title" class="hd text-lg m-0">{{ $shopSettings['shop_name'] ?? 'iRepair Gadget Service Center' }}</h2>
                        <div class="hint text-xs">Repair slip for {{ $ticket->customer?->name }}</div>
                    </div>
                </div>
                <div class="py-2 border-t border-[var(--border-row)]">
                    <div class="hint text-xs">Your reference number</div>
                    <div class="hd text-[30px] leading-tight">{{ $ticket->trackingReference() }}</div>
                    <div class="font-semibold">{{ $ticket->device?->brand_model }}</div>
                    <div class="hint text-xs">
                        @if($ticket->approved_amount !== null)
                            Approved estimate ₱{{ number_format((float) $ticket->approved_amount, 2) }}
                        @else
                            Estimate pending diagnosis &amp; approval
                        @endif
                    </div>
                </div>
                <div class="bg-[var(--surface-subtle)] rounded-md p-3">
                    <div class="font-semibold text-xs">Track your repair</div>
                    <ol class="m-0 mt-1 pl-5 hint text-xs flex flex-col gap-1">
                        <li>Open {{ $portalUrl }} or scan the QR code below.</li>
                        <li>Enter reference number <strong>{{ $ticket->trackingReference() }}</strong>.</li>
                    </ol>
                </div>
                <div class="flex justify-center">
                    <svg viewBox="{{ $portalQr['viewBox'] }}" width="140" height="140" role="img" aria-label="QR code for customer portal" class="bg-white rounded p-1">
                        <path d="{{ $portalQr['path'] }}" fill="#111"></path>
                    </svg>
                </div>
                <div class="flex gap-2 justify-end no-print">
                    <button type="button" class="btn btn-q" @click="slipOpen = false">Close</button>
                    <button type="button" class="btn btn-p" onclick="window.print()">Print slip</button>
                </div>
            </div>
        </dialog>
    @endunless

    {{-- MODAL: PHOTO LIGHTBOX --}}
    <dialog x-modal="lightboxPhoto !== null"
            @close="lightboxPhoto = null"
            closedby="any"
            aria-labelledby="workbench-photo-lightbox-title"
            class="shop-dialog shop-dialog--wide">
        <div class="p-6 flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 id="workbench-photo-lightbox-title" class="hd text-lg m-0" x-text="lightboxPhoto ? lightboxPhoto.label : 'Repair photo'"></h2>
                    <div class="hint text-xs" x-text="lightboxPhoto && lightboxPhoto.date ? lightboxPhoto.date : ''"></div>
                </div>
                <button type="button" class="btn btn-q" @click="lightboxPhoto = null">Close</button>
            </div>
            <template x-if="lightboxPhoto && lightboxPhoto.url">
                <img :src="lightboxPhoto.url" :alt="lightboxPhoto.label" class="max-h-[70vh] w-auto mx-auto rounded-lg border border-[var(--border-panel)] object-contain">
            </template>
        </div>
    </dialog>

    {{-- MODAL: CONFIRM DELETE PHOTO --}}
    @if($canEdit)
        <dialog x-modal="deletePhotoUrl !== null"
                @close="deletePhotoUrl = null; deletePhotoLabel = ''"
                closedby="any"
                aria-labelledby="delete-photo-dialog-title"
                class="shop-dialog shop-dialog--narrow">
            <div class="p-6 flex flex-col gap-4">
                <div>
                    <h2 id="delete-photo-dialog-title" class="hd text-lg m-0">Delete repair photo?</h2>
                    <p class="hint text-sm mt-1 mb-0">This permanently removes the <span class="font-semibold" x-text="deletePhotoLabel"></span> photo from the repair record and customer portal.</p>
                </div>
                <form :action="deletePhotoUrl || '#'" method="POST" class="flex justify-end gap-2">
                    @csrf
                    @method('DELETE')
                    <button type="button" class="btn btn-q" @click="deletePhotoUrl = null; deletePhotoLabel = ''" autofocus>Cancel</button>
                    <button type="submit" class="btn btn-p">Delete photo</button>
                </form>
            </div>
        </dialog>
    @endif
</div>
@endsection
