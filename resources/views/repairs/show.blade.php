@extends('layouts.staff')
@section('title', ($order ?? null ? 'Repair order ' : 'Repair ').$ticket->trackingReference())
@section('recent', $ticket->ticket_number.($ticket->device?->brand_model ? ' · '.$ticket->device->brand_model : ''))
@section('recent_note', $ticket->customer?->name ?? '')
@section('crumb')
    <a href="{{ route('repairs.index') }}">Repairs</a>
    <x-icon name="chevron-right" class="crumb-sep" />
    <span>{{ $ticket->trackingReference() }}</span>
@endsection

@section('content')
@php
    $user = auth()->user();
    $canEdit = $user->can('update', $ticket);
    $canManageQuotation = $user->can('manageQuotation', $ticket);
    $canRecordCustomerDecision = $user->can('recordCustomerDecision', $ticket);
    $canPerformRepair = $user->can('performRepair', $ticket);
    $canAssignTechnician = $user->can('assignTechnician', $ticket);
    $canClaimTicket = $user->can('claim', $ticket);
    $canCancelTicket = $user->can('cancel', $ticket);
    $canViewInvoice = ! $user->isTechnician() && $user->hasModuleAccess('Job orders and invoices');
    $isPaid = $ticket->invoice?->isPaid() ?? false;
    $currentMilestone = collect($deviceProgress)->firstWhere('state', 'current');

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
    $customerAddress = $ticket->customer?->address
        ?: ($ticket->customer?->addresses->firstWhere('is_primary', true)?->address ?? $ticket->customer?->addresses->first()?->address);

    $hasQuoteErrors = $errors->any() && old('estimate_version') !== null;
    $hasDecisionErrors = $errors->hasAny(['decision', 'decision_method', 'decision_notes', 'quotation']) && old('estimate_version') === null;
    $hasPartErrors = $errors->hasAny(['part_id', 'quantity', 'part_scope', 'part_reason', 'compatibility_confirmed']);
    $hasPhotoErrors = $errors->hasAny(['photo', 'stage']);
    $hasCompletionErrors = $errors->hasAny(['work_performed', 'quality_checked', 'completion_notes']);
    $hasAssignErrors = $errors->hasAny(['technician_id', 'reason']);
    $hasStatusNoteError = $errors->has('note') && filled(old('status'));
    $overallChipClass = match ($overallStatus) {
        'Completed', 'Released', 'Ready for Pickup' => 'chip rd',
        'Cancelled', 'Estimate Declined', 'Unrepairable' => 'chip dc',
        default => $orderSummary ? 'chip wp' : $ticket->chipClass(),
    };

    $requestedTab = (string) request()->query('tab', '');
    $defaultTab = 'diagnosis';
    if (in_array($requestedTab, ['diagnosis', 'quotation', 'repair', 'media', 'history'], true)) {
        $defaultTab = $requestedTab;
    } elseif ($hasQuoteErrors || $hasDecisionErrors || $pendingQuotation || $ticket->statusGroup() === \App\Models\RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL) {
        $defaultTab = 'quotation';
    } elseif ($hasPartErrors || $hasCompletionErrors || $ticket->hasApprovedQuotation()) {
        $defaultTab = 'repair';
    } elseif ($hasPhotoErrors) {
        $defaultTab = 'media';
    }

    $tabs = [
        ['key' => 'diagnosis', 'label' => 'Intake & Diagnosis'],
        ['key' => 'quotation', 'label' => 'Repair Estimate'],
        ['key' => 'repair', 'label' => 'Repair Progress'],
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
    altStatusModal: @js($hasStatusNoteError ? old('status', \App\Models\RepairTicket::STATUS_UNREPAIRABLE) : null),
    cancelOpen: false,
    lightboxPhoto: null,
    deletePhotoUrl: null,
    deletePhotoLabel: '',
    addPartOpen: @js($hasPartErrors && old('part_scope') !== 'quoted'),
    damagedOpen: @js($hasPartErrors && filled(old('reason'))),
    uploadPhotoOpen: @js($hasPhotoErrors),
    quoteFormOpen: @js($canManageQuotation && ($ticket->quotations->isEmpty() || $hasQuoteErrors)),
    selectedSubDeviceId: @js($ticket->ticketDevices->first()?->id),
    selectTab(key, focusBtn = false) {
        this.activeTab = key;
        const url = new URL(window.location.href);
        url.searchParams.set('tab', key);
        window.history.replaceState(window.history.state, '', url);
        this.$nextTick(() => this.revealTab(focusBtn));
    },
    revealTab(focusBtn = false) {
        const btn = document.getElementById('repair-tab-' + this.activeTab);
        const tablist = this.$refs.tablist;
        if (!btn || !tablist) return;
        if (focusBtn) btn.focus({ preventScroll: true });
        const tab = btn.getBoundingClientRect();
        const row = tablist.getBoundingClientRect();
        if (tab.left < row.left || tab.right > row.right) {
            tablist.scrollBy({ left: tab.left - row.left });
        }
    },
    stepTab(delta) {
        const idx = this.tabKeys.indexOf(this.activeTab);
        const next = (idx + delta + this.tabKeys.length) % this.tabKeys.length;
        this.selectTab(this.tabKeys[next], true);
    }
}">
    <main class="flex-1 min-w-0 w-full px-4 sm:px-7 pt-5 pb-12 flex flex-col gap-5"
          :class="(labelOpen || slipOpen || assignModalOpen || scheduleModalOpen || altStatusModal !== null || cancelOpen || lightboxPhoto !== null || deletePhotoUrl !== null) ? 'no-print' : ''">

        {{-- 1. COMPACT REPAIR ORDER HEADER --}}
        <header class="flex flex-col gap-4">
            <x-repair-order-heading :reference="$ticket->trackingReference()" :status="$overallStatus" :chip-class="$overallChipClass" :label="$order ? 'Repair order' : 'Repair'">
                <x-slot:badges>
                    @if($user->isManager())
                        <span class="chip ur shrink-0">Operations Manager</span>
                    @endif
                </x-slot:badges>

                {{ $deviceCount }} {{ Str::plural('device', $deviceCount) }}
                · Due {{ $ticket->due_date ? $ticket->due_date->format('M j, Y') : $ticket->formattedDue() }}
                @if(! $isMultiDeviceOrder && $ticket->ticket_number !== $ticket->trackingReference())
                    · {{ $ticket->ticket_number }}
                @endif

                <x-slot:actions>
                    <div class="flex items-center gap-2 no-print">
                        <x-repair-documents :links="$documentLinks">
                            @if(! $order)
                                <button type="button" class="repair-popover-item" @click="document.getElementById('repair-documents')?.hidePopover(); slipOpen = true">Customer slip</button>
                            @endif
                            @if($latestQuotation)
                                <a href="{{ route('repairs.quotations.document', [$ticket, $latestQuotation]) }}" class="repair-popover-item">Device repair estimate (v{{ $latestQuotation->version }})</a>
                            @endif
                            @if($ticket->invoice && $user->can('view', $ticket->invoice))
                                <a href="{{ route('invoices.show', $ticket->invoice) }}" class="repair-popover-item">{{ $ticket->invoice->isPaid() ? 'Device payment receipt' : 'Device invoice' }}</a>
                            @elseif(! $ticket->invoice && $user->isAdministrator() && $ticket->hasApprovedQuotation())
                                <form action="{{ route('invoices.recover', $ticket) }}" method="POST" class="m-0">
                                    @csrf
                                    <button type="submit" class="repair-popover-item">Generate missing invoice</button>
                                </form>
                            @endif
                            <button type="button" class="repair-popover-item" @click="document.getElementById('repair-documents')?.hidePopover(); labelOpen = true">Device bench tag</button>
                        </x-repair-documents>
                        {{-- OVERFLOW ACTIONS POPOVER MENU --}}
                        @if($canEdit || $canCancelTicket || ($order && ($user->isAdministrator() || $user->isCashier())))
                            <button type="button"
                                    id="repair-more-trigger"
                                    class="btn btn-q min-h-[44px] w-11 p-0 justify-center"
                                    popovertarget="repair-more-menu"
                                    aria-label="More repair order actions">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.75"/><circle cx="12" cy="12" r="1.75"/><circle cx="19" cy="12" r="1.75"/></svg>
                            </button>
                            <div id="repair-more-menu" popover="auto" class="repair-popover-menu" aria-labelledby="repair-more-trigger">
                                @if($canEdit)
                                    <form action="{{ route('repairs.resend-email', $ticket) }}" method="POST" class="m-0">
                                        @csrf
                                        <button type="submit" class="repair-popover-item">Email status to customer</button>
                                    </form>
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
                </x-slot:actions>
            </x-repair-order-heading>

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
                            <x-order-stage-counts :counts="$orderSummary['stage_counts']" />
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
                                @if($isSelectedJob)
                                    <span class="hint text-xs">Selected</span>
                                @else
                                    <span class="{{ $job->chipClass() }}">{{ $jobStatusLabel }}</span>
                                @endif
                                <svg class="w-4 h-4 text-[var(--ink-muted)]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd"/></svg>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- 3. SELECTED DEVICE WORKSPACE --}}
        <section class="panel min-w-0 p-4 sm:p-5 flex flex-col gap-4" aria-labelledby="selected-device-heading">
            {{-- SELECTED DEVICE HEADER --}}
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 id="selected-device-heading" class="hd text-xl sm:text-[22px] leading-tight m-0">{{ $ticket->deviceSummaryLabel() }}</h2>
                        <span class="{{ $ticket->chipClass() }}">{{ $currentMilestone['label'] ?? \App\Models\RepairTicket::workflowStepLabel($ticket->status) }}</span>
                    </div>
                    <p class="hint text-xs mt-1 mb-0">
                        @if($isMultiDeviceOrder)
                            Device {{ str_pad((string) $selectedDevicePosition, 2, '0', STR_PAD_LEFT) }} ·
                        @endif
                        {{ $ticket->ticket_number }}
                        @if($ticket->device?->type) · {{ $ticket->device->type }} @endif
                        · {{ $ticket->technician ? 'Technician: '.$ticket->technician->name : 'Technician unassigned' }}
                    </p>
                </div>
            </div>

            <x-device-status-progress :steps="$deviceProgress" />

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
            @elseif($ticket->status === \App\Models\RepairTicket::STATUS_ON_HOLD)
                <div class="px-3 py-2 rounded-md text-xs font-medium bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)]">
                    Repair is currently on hold.
                </div>
            @endif

            {{-- 5 SIMPLIFIED WORKSPACE TABS --}}
            <div role="tablist" aria-label="Device repair sections" class="repair-tabs no-print"
                 x-ref="tablist" x-init="$nextTick(() => revealTab())">
                @foreach($tabs as $tItem)
                    <button type="button"
                            role="tab"
                            id="repair-tab-{{ $tItem['key'] }}"
                            aria-controls="repair-panel-{{ $tItem['key'] }}"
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
                @include('repairs.diagnosis')
            </div>

            {{-- TAB 2: QUOTATION --}}
            <div role="tabpanel"
                 id="repair-panel-quotation"
                 aria-labelledby="repair-tab-quotation"
                 @if($defaultTab !== 'quotation') hidden @endif
                 :hidden="activeTab !== 'quotation'">
                <div class="flex w-full min-w-0 flex-col gap-3">
                    {{-- ACTIVE QUOTATION SUMMARY CARD (CLEAN BREAKDOWN) --}}
                    @if($displayQuotation)
                        <div class="rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-4 sm:p-5 flex flex-col gap-3.5">
                            <div class="flex items-start justify-between gap-3 flex-wrap">
                                <div>
                                    <h3 class="hd text-base m-0">Repair Estimate</h3>
                                    <p class="hint text-xs mt-0.5 mb-0">
                                        Repair Estimate #{{ $displayQuotation->version }}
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

                            @if(! empty($displayQuotation->estimated_parts))
                                <div class="overflow-x-auto rounded-md border border-[var(--border-row)] bg-[var(--surface-panel)]">
                                    <table class="w-full text-xs border-collapse">
                                        <thead>
                                            <tr class="border-b border-[var(--border-row)] text-[var(--ink-muted)] text-left">
                                                <th scope="col" class="py-2 px-3 font-semibold">Part name</th>
                                                <th scope="col" class="py-2 px-2 font-semibold text-center">Qty</th>
                                                <th scope="col" class="py-2 px-2 font-semibold text-right">Unit price</th>
                                                <th scope="col" class="py-2 px-3 font-semibold text-right">Subtotal</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-[var(--border-row)]">
                                            @foreach($displayQuotation->estimated_parts as $estPart)
                                                <tr>
                                                    <td class="py-2 px-3 font-medium text-[var(--ink-primary)]">{{ $estPart['name'] ?? 'Part' }}</td>
                                                    <td class="py-2 px-2 text-center tabular-nums">{{ (int) ($estPart['quantity'] ?? 1) }}</td>
                                                    <td class="py-2 px-2 text-right tabular-nums">₱{{ number_format((float) ($estPart['unit_price'] ?? 0), 2) }}</td>
                                                    <td class="py-2 px-3 text-right font-semibold tabular-nums">₱{{ number_format((float) ($estPart['subtotal'] ?? 0), 2) }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif

                            <div class="divide-y divide-[var(--border-row)] text-sm">
                                <div class="py-2 flex items-center justify-between gap-3">
                                    <div>
                                        <span class="text-[var(--ink-primary)]">Replacement parts</span>
                                        @if(empty($displayQuotation->estimated_parts) && $displayQuotation->parts_summary)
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
                                    @if($displayQuotation->decision_method) · {{ $displayQuotation->decision_method }} @endif
                                    @if($displayQuotation->recordedBy) · recorded by {{ $displayQuotation->recordedBy->name }} @endif
                                    @if($displayQuotation->decision_notes) — “{{ $displayQuotation->decision_notes }}” @endif
                                </p>
                            @endif
                        </div>
                    @else
                        <div @if($canManageQuotation) x-show="!quoteFormOpen" x-cloak @endif
                             class="rounded-lg border border-dashed border-[var(--border-control)] p-4 flex items-center justify-between gap-3 flex-wrap">
                            <div>
                                <div class="font-semibold text-sm">No repair estimate prepared yet</div>
                                <div class="hint text-xs mt-0.5">Prepare an itemized estimate for this device to request customer approval.</div>
                            </div>
                            @if($canManageQuotation)
                                <button type="button" class="btn btn-q text-xs no-print" @click="quoteFormOpen = !quoteFormOpen">
                                    Prepare repair estimate
                                </button>
                            @endif
                        </div>
                    @endif

                    @if($canRecordCustomerDecision && $pendingQuotation && ! $ticket->isClosed() && ! $isPaid)
                        <form x-show="!quoteFormOpen" x-cloak action="{{ route('repairs.quotations.decision', [$ticket, $pendingQuotation]) }}"
                              method="POST" class="rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-4 no-print">
                            @csrf
                            <x-repair-customer-decision :restore-input="$hasDecisionErrors" />
                        </form>
                    @endif

                    {{-- PREPARE / REVISE REPAIR ESTIMATE FORM --}}
                    @if($canManageQuotation)
                        @php
                            $quotationCatalogParts = $availableParts->map(static fn (\App\Models\Part $p): array => [
                                'id' => $p->id,
                                'code' => $p->code,
                                'name' => $p->name,
                                'unit_price' => round((float) $p->unit_price, 2),
                                'stock_quantity' => (int) $p->stock_quantity,
                                'compatible' => $ticket->acceptsQuotedPart($p),
                                'option_label' => $p->name.' ('.$p->code.') — ₱'.number_format((float) $p->unit_price, 2)
                                    .($p->stock_quantity <= 0 ? ' · Out of stock' : ''),
                            ])->values();

                            $initialEstimatedParts = collect((array) old('estimated_parts', []))
                                ->map(static function ($entry) use ($availableParts): ?array {
                                    $partId = (int) ($entry['part_id'] ?? 0);
                                    $part = $availableParts->firstWhere('id', $partId);
                                    if (! $part) {
                                        return null;
                                    }

                                    return [
                                        'id' => $part->id,
                                        'code' => $part->code,
                                        'name' => $part->name,
                                        'unit_price' => round((float) $part->unit_price, 2),
                                        'stock_quantity' => (int) $part->stock_quantity,
                                        'quantity' => max(1, min(50, (int) ($entry['quantity'] ?? 1))),
                                    ];
                                })
                                ->filter()
                                ->values();

                            $diagProblem = trim((string) old('identified_problem', $ticket->findings));
                            $diagRecommended = trim((string) old('recommended_repair', $ticket->recommended_repair ?? ''));
                            $initialRepairType = old('repair_type', 'parts');
                        @endphp
                        <form x-show="quoteFormOpen" x-cloak
                              x-init="if (@js(filled(old('estimated_parts')))) syncAttachedParts()"
                              x-data="{
                                  catalogParts: @js($quotationCatalogParts),
                                  repairType: @js($initialRepairType),
                                  selectedPartId: '',
                                  selectedPartQty: 1,
                                  partError: '',
                                  partsConfirmed: false,
                                  attachedParts: @js($initialEstimatedParts),
                                  parts: Number(@js(old('parts_cost', number_format($ticket->partsCost(), 2, '.', '')))) || 0,
                                  labor: Number(@js(old('labor_cost', number_format((float) $ticket->labor_cost, 2, '.', '')))) || 0,
                                  fee: Number(@js(old('service_fee', number_format((float) $ticket->service_fee, 2, '.', '')))) || 0,
                                  disc: Number(@js(old('discount', number_format((float) $ticket->discount, 2, '.', '')))) || 0,
                                  formatMoney(val) {
                                      return '₱' + (Number(val) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                  },
                                  selectedPart() {
                                      const id = Number(this.selectedPartId);
                                      if (!id) return null;
                                      return this.catalogParts.find(p => Number(p.id) === id) || null;
                                  },
                                  switchRepairType(type) {
                                      this.partsConfirmed = false;
                                      this.repairType = type;
                                      this.partError = '';
                                      if (type === 'labor') {
                                          this.attachedParts = [];
                                          this.parts = 0;
                                      } else {
                                          this.syncAttachedParts();
                                      }
                                  },
                                  syncAttachedParts() {
                                      this.partsConfirmed = false;
                                      if (this.repairType === 'labor' || this.attachedParts.length === 0) {
                                          this.parts = 0;
                                          return;
                                      }
                                      let sum = 0;
                                      for (const item of this.attachedParts) {
                                          const maxAllowed = Math.max(1, Math.min(50, Number(item.stock_quantity) || 1));
                                          const qty = Math.max(1, Math.min(maxAllowed, parseInt(item.quantity, 10) || 1));
                                          item.quantity = qty;
                                          const lineTotal = Math.round(item.unit_price * qty * 100) / 100;
                                          sum += lineTotal;
                                      }
                                      this.parts = Math.round(sum * 100) / 100;
                                  },
                                  addEstimatedPart() {
                                      this.partError = '';
                                      const found = this.selectedPart();
                                      if (!found) return;
                                      const qty = Math.max(1, parseInt(this.selectedPartQty, 10) || 1);
                                      const existing = this.attachedParts.find(item => Number(item.id) === Number(found.id));
                                      const totalRequested = (existing ? (parseInt(existing.quantity, 10) || 0) : 0) + qty;
                                      if (found.stock_quantity <= 0) {
                                          this.partError = found.name + ' is currently out of stock (0 available).';
                                          return;
                                      }
                                      if (totalRequested > found.stock_quantity) {
                                          this.partError = 'Only ' + found.stock_quantity + ' unit(s) of ' + found.name + ' available in inventory.';
                                          return;
                                      }
                                      if (existing) {
                                          existing.quantity = totalRequested;
                                      } else {
                                          this.attachedParts.push({
                                              id: found.id,
                                              code: found.code,
                                              name: found.name,
                                              unit_price: found.unit_price,
                                              stock_quantity: found.stock_quantity,
                                              quantity: qty,
                                          });
                                      }
                                      this.selectedPartId = '';
                                      this.selectedPartQty = 1;
                                      this.syncAttachedParts();
                                  },
                                  guardPartsBeforeSubmit(event) {
                                      if (this.repairType !== 'parts') return;
                                      const pending = this.selectedPart();
                                      if (pending) {
                                          event.preventDefault();
                                          this.partError = pending.name + ' is selected but not added yet. Click “Add part” to include it, or clear the selection.';
                                          this.$nextTick(() => document.getElementById('q-part-picker')?.focus());
                                          return;
                                      }
                                      if (this.attachedParts.length === 0 && !(Number(this.parts) > 0)) {
                                          event.preventDefault();
                                          this.partError = 'Add at least one replacement part, or choose “Labor only”.';
                                          this.$nextTick(() => document.getElementById('q-part-picker')?.focus());
                                      }
                                  },
                                  removeEstimatedPart(idx) {
                                      this.attachedParts.splice(idx, 1);
                                      this.partError = '';
                                      this.syncAttachedParts();
                                  },
                                  get estimatedTotal() {
                                      const partsVal = this.repairType === 'labor' ? 0 : (Number(this.parts) || 0);
                                      return Math.max(0, partsVal + (Number(this.labor) || 0) + (Number(this.fee) || 0) - (Number(this.disc) || 0));
                                  }
                              }"
                              @submit="guardPartsBeforeSubmit($event)"
                              action="{{ route('repairs.quotations.store', $ticket) }}" method="POST"
                              class="flex min-w-0 flex-col gap-3 no-print">
                            @csrf
                            <input type="hidden" name="estimate_version" value="{{ $nextQuoteVersion }}">
                            <input type="hidden" name="approved_total" :value="estimatedTotal.toFixed(2)">
                            <input type="hidden" name="repair_type" :value="repairType">
                            <input type="hidden" name="parts_cost" :value="(repairType === 'labor' ? 0 : (Number(parts) || 0)).toFixed(2)">

                            @if($ticket->quotations->isNotEmpty())
                                <div class="rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-4 flex flex-col gap-2.5">
                                    <div class="px-3 py-2 rounded-md bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)] text-xs">
                                        Preparing revised repair estimate v{{ $nextQuoteVersion }}. Customer approval is required before continuing work.
                                    </div>
                                    <div class="fld">
                                        <label for="q-rev-reason">Reason for revision *</label>
                                        <input id="q-rev-reason" name="revision_reason" type="text" class="input-box" value="{{ old('revision_reason') }}" required placeholder="Explain the newly discovered issue or cost change">
                                    </div>
                                </div>
                            @endif

                            <section class="flex flex-col gap-2.5 rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-3 sm:p-4" aria-labelledby="estimate-diagnosis">
                                <h3 id="estimate-diagnosis" class="hd m-0 text-sm">Diagnosis summary</h3>
                                @if($diagProblem === '' || $diagRecommended === '' || ($hasQuoteErrors && $errors->hasAny(['identified_problem', 'recommended_repair'])))
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div class="fld">
                                            <label for="q-problem">Identified problem *</label>
                                            <textarea id="q-problem" name="identified_problem" rows="2" class="input-box" maxlength="3000" @input="partsConfirmed = false" required>{{ $diagProblem }}</textarea>
                                        </div>
                                        <div class="fld">
                                            <label for="q-rec">Recommended repair *</label>
                                            <textarea id="q-rec" name="recommended_repair" rows="2" class="input-box" maxlength="3000" @input="partsConfirmed = false" required>{{ $diagRecommended }}</textarea>
                                        </div>
                                    </div>
                                @else
                                    <input type="hidden" name="identified_problem" value="{{ $diagProblem }}">
                                    <input type="hidden" name="recommended_repair" value="{{ $diagRecommended }}">
                                    <dl class="m-0 grid grid-cols-1 gap-2.5 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt class="hint text-xs">Identified problem</dt>
                                            <dd class="m-0 mt-0.5 font-semibold wrap-anywhere">{{ $diagProblem }}</dd>
                                        </div>
                                        <div>
                                            <dt class="hint text-xs">Recommended repair</dt>
                                            <dd class="m-0 mt-0.5 font-semibold wrap-anywhere">{{ $diagRecommended }}</dd>
                                        </div>
                                    </dl>
                                @endif
                            </section>

                            <section class="@container flex min-w-0 flex-col gap-3 rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-3 sm:p-4" aria-labelledby="estimate-parts">
                                <fieldset class="min-w-0">
                                    <legend id="estimate-parts" class="hd mb-1 text-sm">Replacement parts</legend>
                                    <div class="flex flex-wrap gap-x-4 text-sm">
                                        <label class="inline-flex min-h-9 cursor-pointer items-center gap-2 font-medium">
                                            <input type="radio"
                                                   name="repair_type_choice"
                                                   value="parts"
                                                   class="accent-[var(--accent-amber-deep)]"
                                                   :checked="repairType === 'parts'"
                                                   @change="switchRepairType('parts')">
                                            <span>Parts replacement</span>
                                        </label>
                                        <label class="inline-flex min-h-9 cursor-pointer items-center gap-2 font-medium">
                                            <input type="radio"
                                                   name="repair_type_choice"
                                                   value="labor"
                                                   class="accent-[var(--accent-amber-deep)]"
                                                   :checked="repairType === 'labor'"
                                                   @change="switchRepairType('labor')">
                                            <span>Labor only</span>
                                        </label>
                                    </div>
                                </fieldset>

                                <div x-show="repairType === 'parts'" class="flex min-w-0 flex-col gap-2.5 border-t border-[var(--border-row)] pt-3">
                                    <div class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2 @min-[24rem]:grid-cols-[minmax(0,1fr)_4rem_auto]">
                                        <div class="fld col-span-full min-w-0 @min-[24rem]:col-span-1">
                                            <label for="q-part-picker" class="text-xs">Select inventory part</label>
                                            <select id="q-part-picker" x-model="selectedPartId" @change="partError = ''" class="input-box text-sm">
                                                <option value="">Choose a replacement part…</option>
                                                <template x-for="p in catalogParts" :key="p.id">
                                                    <option :value="p.id"
                                                            :disabled="p.stock_quantity <= 0"
                                                            x-text="p.option_label + (p.compatible ? '' : ' · Verify fit')"></option>
                                                </template>
                                            </select>
                                        </div>
                                        <div class="fld w-16">
                                            <label for="q-part-qty" class="text-xs">Qty</label>
                                            <input id="q-part-qty"
                                                   type="number"
                                                   min="1"
                                                   :max="selectedPart() ? Math.max(1, selectedPart().stock_quantity) : 50"
                                                   x-model.number="selectedPartQty"
                                                   class="input-box tabular-nums text-sm">
                                        </div>
                                        <button type="button"
                                                class="btn btn-q justify-self-end"
                                                :disabled="!selectedPartId"
                                                @click="addEstimatedPart()">
                                            Add part
                                        </button>
                                    </div>

                                    <div x-show="selectedPart()" x-cloak class="text-xs"
                                         :class="selectedPart() && selectedPart().stock_quantity > 0 ? 'hint' : 'text-[var(--status-danger-fg)] font-semibold'"
                                         x-text="selectedPart() ? (selectedPart().stock_quantity + (selectedPart().stock_quantity === 1 ? ' unit available' : ' units available')) : ''"></div>

                                    <div x-show="partError" x-cloak role="alert" class="px-3 py-2 rounded-md bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] text-xs font-medium" x-text="partError"></div>

                                    <div x-show="attachedParts.length > 0" x-cloak class="overflow-x-auto"
                                         tabindex="0" role="region" aria-label="Selected replacement parts">
                                        <table class="w-full min-w-[16rem] border-collapse text-xs @min-[24rem]:min-w-[18rem]">
                                            <thead>
                                                <tr class="border-b border-[var(--border-row)] text-[var(--ink-muted)] text-left">
                                                    <th scope="col" class="px-1.5 py-2 font-semibold">Part name</th>
                                                    <th scope="col" class="px-1.5 py-2 text-center font-semibold">Qty</th>
                                                    <th scope="col" class="hidden px-1.5 py-2 text-right font-semibold @min-[24rem]:table-cell">Unit price</th>
                                                    <th scope="col" class="px-1.5 py-2 text-right font-semibold">Subtotal</th>
                                                    <th scope="col" class="w-10 py-2"><span class="sr-only">Remove</span></th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-[var(--border-row)]">
                                                <template x-for="(item, idx) in attachedParts" :key="item.id">
                                                    <tr>
                                                        <td class="px-1.5 py-2">
                                                            <input type="hidden" :name="'estimated_parts[' + idx + '][part_id]'" :value="item.id">
                                                            <input type="hidden" :name="'estimated_parts[' + idx + '][quantity]'" :value="item.quantity">
                                                            <div class="font-semibold text-[var(--ink-primary)]" x-text="item.name"></div>
                                                            <div class="hint hidden text-[11px] tabular-nums @min-[24rem]:block" x-text="item.code + ' · ' + item.stock_quantity + ' in stock'"></div>
                                                            <div class="hint text-[11px] tabular-nums @min-[24rem]:hidden" x-text="formatMoney(item.unit_price) + ' each'"></div>
                                                        </td>
                                                        <td class="px-1.5 py-2 text-center">
                                                            <label class="sr-only" :for="'q-est-qty-' + item.id" x-text="'Quantity for ' + item.name"></label>
                                                            <input :id="'q-est-qty-' + item.id"
                                                                   type="number"
                                                                   min="1"
                                                                   :max="Math.max(1, item.stock_quantity)"
                                                                   x-model.number="item.quantity"
                                                                   @input="syncAttachedParts()"
                                                                   class="input-box mx-auto h-8 w-12 text-center text-xs tabular-nums">
                                                        </td>
                                                        <td class="hidden px-1.5 py-2 text-right tabular-nums @min-[24rem]:table-cell" x-text="formatMoney(item.unit_price)"></td>
                                                        <td class="px-1.5 py-2 text-right font-semibold tabular-nums text-[var(--ink-primary)]" x-text="formatMoney(item.unit_price * item.quantity)"></td>
                                                        <td class="py-2 text-right">
                                                            <button type="button"
                                                                    class="inline-flex h-8 w-8 items-center justify-center rounded text-[var(--ink-muted)] hover:bg-[var(--status-danger-bg)] hover:text-[var(--status-danger-fg)] bg-transparent border-0 cursor-pointer"
                                                                    :aria-label="'Remove ' + item.name"
                                                                    @click="removeEstimatedPart(idx)">
                                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                        </table>
                                    </div>

                                    <div class="flex items-center justify-between text-sm font-semibold pt-1">
                                        <span>Parts subtotal</span>
                                        <span class="tabular-nums" x-text="formatMoney(parts)"></span>
                                    </div>
                                    <label class="flex items-start gap-2 text-sm" x-show="attachedParts.length > 0 || parts > 0" x-cloak>
                                        <input type="checkbox" name="parts_confirmed" value="1" class="mt-1" x-model="partsConfirmed">
                                        I verified that these parts fit the device and are needed for the diagnosed problem.
                                    </label>
                                    @error('parts_confirmed')
                                        <p role="alert" class="m-0 text-sm text-[var(--status-danger-fg)]">{{ $message }}</p>
                                    @enderror
                                    @error('estimated_parts')
                                        <p role="alert" class="m-0 text-sm text-[var(--status-danger-fg)]">{{ $message }}</p>
                                    @enderror
                                </div>

                                <div class="fld border-t border-[var(--border-row)] pt-3">
                                    <label for="q-labor-cost">Labor fee (₱) *</label>
                                    <input id="q-labor-cost" name="labor_cost" type="number" step="0.01" min="0" class="input-box tabular-nums" x-model.number="labor" required>
                                </div>
                                <details class="text-xs" @if((float) old('service_fee', $ticket->service_fee) > 0 || (float) old('discount', $ticket->discount) > 0 || $errors->hasAny(['service_fee', 'discount'])) open @endif>
                                    <summary class="lk w-fit cursor-pointer">Additional charges or discount</summary>
                                    <div class="mt-2 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                        <div class="fld">
                                            <label for="q-service-fee">Additional charges (₱)</label>
                                            <input id="q-service-fee" name="service_fee" type="number" step="0.01" min="0" class="input-box tabular-nums" x-model.number="fee">
                                        </div>
                                        <div class="fld">
                                            <label for="q-discount">Discount (₱)</label>
                                            <input id="q-discount" name="discount" type="number" step="0.01" min="0" class="input-box tabular-nums" x-model.number="disc">
                                        </div>
                                    </div>
                                </details>
                            </section>

                            <section class="flex flex-col gap-3 rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-3 sm:p-4" aria-labelledby="estimate-cost-summary">
                                <div class="flex flex-col gap-2">
                                    <h3 id="estimate-cost-summary" class="hd m-0 text-sm">Repair cost summary</h3>
                                    <dl class="m-0 flex flex-col gap-1.5 text-sm">
                                        <div class="flex items-center justify-between gap-3" x-show="repairType === 'parts' || parts > 0">
                                            <dt class="hint">Replacement parts</dt>
                                            <dd class="m-0 font-medium tabular-nums" x-text="formatMoney(repairType === 'labor' ? 0 : parts)"></dd>
                                        </div>
                                        <div class="flex items-center justify-between gap-3">
                                            <dt class="hint">Labor fee</dt>
                                            <dd class="m-0 font-medium tabular-nums" x-text="formatMoney(labor)"></dd>
                                        </div>
                                        <div class="flex items-center justify-between gap-3" x-show="fee > 0" x-cloak>
                                            <dt class="hint">Additional charges</dt>
                                            <dd class="m-0 font-medium tabular-nums" x-text="formatMoney(fee)"></dd>
                                        </div>
                                        <div class="flex items-center justify-between gap-3 text-[var(--status-success-fg)]" x-show="disc > 0" x-cloak>
                                            <dt>Discount</dt>
                                            <dd class="m-0 font-medium tabular-nums" x-text="'−' + formatMoney(disc)"></dd>
                                        </div>
                                    </dl>
                                    <div class="flex items-baseline justify-between gap-3 pt-2.5 mt-1 border-t border-[var(--border-panel)]">
                                        <span class="font-semibold text-sm">Total repair estimate</span>
                                        <output class="hd text-2xl tabular-nums text-[var(--link-amber)]" aria-label="Total repair estimate" x-text="formatMoney(estimatedTotal)"></output>
                                    </div>
                                </div>

                                <div class="border-t border-[var(--border-row)] pt-3.5">
                                    @if($canRecordCustomerDecision)
                                        <x-repair-customer-decision :new-estimate="true" :restore-input="$hasQuoteErrors" />
                                    @else
                                        <input type="hidden" name="decision" value="Pending">
                                        <button type="submit" class="btn estimate-submit">Save &amp; Await Approval</button>
                                    @endif
                                </div>
                            </section>
                        </form>
                    @endif

                    {{-- QUOTATION VERSION HISTORY --}}
                    @if($ticket->quotations->count() > 1)
                        <details class="rounded-lg border border-[var(--border-row)] px-4 py-3">
                            <summary class="cursor-pointer text-xs font-semibold text-[var(--ink-primary)]">Repair estimate version history ({{ $ticket->quotations->count() }})</summary>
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
                    @include('repairs.progress')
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

                    @if($canEdit && $ticket->statusGroup() !== \App\Models\RepairTicket::STATUS_IN_PROGRESS)
                        <form action="{{ route('repairs.notes.store', $ticket) }}" method="POST" class="flex flex-wrap items-end gap-2 no-print">
                            @csrf
                            <div class="fld min-w-0 flex-1 basis-60">
                                <label for="quick-timeline-note">Internal bench note</label>
                                <input id="quick-timeline-note" type="text" name="note" class="input-box" maxlength="1000" required>
                            </div>
                            <button type="submit" class="btn btn-q">Add note</button>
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

            @if(! $ticket->isClosed())
                <footer x-show="activeTab !== 'repair' && (activeTab !== 'diagnosis' || ! @js($canManageQuotation && ! $isPaid))"
                        x-cloak class="flex justify-end border-t border-[var(--border-row)] pt-4 no-print">
                    @if($ticket->statusGroup() === \App\Models\RepairTicket::STATUS_RECEIVED && $canEdit)
                        <form action="{{ route('repairs.status', $ticket) }}" method="POST" class="m-0">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_DIAGNOSING }}">
                            <input type="hidden" name="notify_customer" value="1">
                            <button type="submit" class="btn btn-p w-full justify-center">Start diagnosing</button>
                        </form>
                    @elseif($pendingQuotation && $canRecordCustomerDecision && ! $isPaid)
                        <button type="button" class="btn btn-p w-full justify-center" x-show="activeTab !== 'quotation'" @click="selectTab('quotation'); quoteFormOpen = false">
                            Record customer decision
                        </button>
                    @elseif($ticket->isReadyForPickup() && $ticket->invoice && $canViewInvoice)
                        <a href="{{ $ticket->invoice->counterActionUrl() }}"
                           class="btn btn-p w-full justify-center no-underline">
                            {{ $isPaid ? 'Release device at counter' : 'Collect payment & release device' }}
                        </a>
                    @endif
                </footer>
            @endif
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
                    <p class="hint text-sm m-0">Customer approval on the active repair estimate is required before assigning a technician.</p>
                    <div class="flex justify-end">
                        <button type="button" class="btn btn-q" @click="assignModalOpen = false">Close</button>
                    </div>
                @else
                    <x-repair-assignment-form :ticket="$ticket" :technicians="$technicians" :in-dialog="true">
                        <button type="button" class="btn btn-q" @click="assignModalOpen = false">Cancel</button>
                    </x-repair-assignment-form>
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
