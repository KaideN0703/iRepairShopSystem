@extends('layouts.staff')
@section('title', auth()->user()->isTechnician() ? ($scope === 'diagnoses' ? 'Intake & Diagnoses' : ($scope === 'assigned' ? 'Assigned Repairs' : 'My Repairs')) : 'All Repair Jobs')
@section('crumb', auth()->user()->isTechnician() ? ($scope === 'diagnoses' ? 'Intake & Diagnoses' : ($scope === 'assigned' ? 'Assigned Repairs' : 'My Repairs')) : 'All Repair Jobs')

@section('content')
@php
    $user = auth()->user();
    $canCreateRepair = $user->can('create', \App\Models\RepairTicket::class);
    $claimable = $user->isTechnician() && $scope === 'claimable';
    $statusFilterOptions = [
        '' => 'All repairs ('.$totalCount.')',
        'received_today' => 'Received today ('.$receivedTodayCount.')',
        'active' => 'Active repairs ('.$openCount.')',
        'diagnosis' => 'Intake & diagnosis ('.$pendingDiagCount.')',
        \App\Models\RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL => 'Awaiting customer approval ('.$awaitingApprovalCount.')',
        \App\Models\RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT => 'Awaiting technician assignment ('.$awaitingAssignmentCount.')',
        'ongoing' => 'Ongoing repairs ('.$inProgressCount.')',
        \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP => 'Ready for pickup ('.$readyCount.')',
        'overdue' => 'Overdue repairs ('.$overdueCount.')',
        'unassigned' => 'Unassigned ('.$unassignedCount.')',
        'history' => 'Completed & closed',
    ];
    if ($statusFilter !== '' && ! array_key_exists($statusFilter, $statusFilterOptions)) {
        $statusFilterOptions[$statusFilter] = \App\Models\RepairTicket::workflowStepLabel($statusFilter);
    }
@endphp
<main class="flex-1 min-w-0 px-4 sm:px-7 pt-6 pb-10 flex flex-col gap-5">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            @if($user->isManager())
                <div class="mb-1"><span class="chip ur">Operations Manager</span></div>
            @endif
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">
                @if($user->isTechnician())
                    {{ $claimable ? 'Available to claim' : ($scope === 'diagnoses' ? 'Intake & Diagnoses' : ($scope === 'assigned' ? 'Assigned Repairs' : 'My Repairs')) }}
                @else
                    All Repair Jobs
                @endif
            </h1>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center min-w-0 w-full sm:w-auto">
            <search class="w-full sm:w-auto min-w-0">
                <form action="{{ route('repairs.index') }}" method="GET" class="flex gap-2 flex-wrap items-center search-form--stack">
                    @if($scope !== '')
                        <input type="hidden" name="scope" value="{{ $scope }}">
                    @endif
                    @if($filteredTechnician)
                        <input type="hidden" name="technician" value="{{ $filteredTechnician->id }}">
                    @endif
                    <label for="repairs-search" class="visually-hidden">Search repairs</label>
                    <input id="repairs-search" class="input-box w-full sm:w-[230px]" type="search" name="q" value="{{ $search }}" placeholder="Search ticket, customer, device">
                    <label for="repairs-status-filter" class="visually-hidden">Filter by status</label>
                    <select id="repairs-status-filter"
                            name="status"
                            class="input-box w-full sm:w-auto sm:min-w-[200px]"
                            onchange="this.form.requestSubmit()">
                        @foreach($statusFilterOptions as $optValue => $optLabel)
                            <option value="{{ $optValue }}" @selected($statusFilter === $optValue)>{{ $optLabel }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-q">Search</button>
                    @if($search !== '' || $statusFilter !== '' || $scope !== '' || $filteredTechnician)
                        <a href="{{ route('repairs.index') }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
            @if($user->isTechnician())
                <a href="{{ route('repairs.index', $claimable ? [] : ['scope' => 'claimable']) }}" class="btn btn-q">{{ $claimable ? 'My repairs' : 'Available to claim' }}</a>
            @endif
            @if($user->isManager())
                <a href="{{ route('assignments.index') }}" class="btn btn-p">Technician Assignments</a>
            @elseif($canCreateRepair)
                <a href="{{ route('repairs.create') }}" class="btn btn-p">{{ $user->isTechnician() ? 'Device intake' : 'New repair' }}</a>
            @endif
        </div>
    </header>

    @if($filteredTechnician)
        <div class="panel px-4 py-2.5 flex items-center justify-between gap-3 flex-wrap text-sm">
            <span>Showing repairs assigned to <strong>{{ $filteredTechnician->name }}</strong></span>
            <a href="{{ route('repairs.index', array_filter(['status' => $statusFilter ?: null, 'q' => $search ?: null])) }}" class="sb">Show all technicians</a>
        </div>
    @endif

    <section class="panel">
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="repairs-table-caption">
            <table class="shop-table min-w-[920px]">
                <caption id="repairs-table-caption" class="visually-hidden">Repair tickets</caption>
                <thead>
                    <tr>
                        <th scope="col">Ticket</th>
                        <th scope="col">Customer &amp; device</th>
                        <th scope="col">Repair status &amp; next step</th>
                        <th scope="col">Quotation</th>
                        <th scope="col">Payment</th>
                        @unless($user->isTechnician())
                            <th scope="col">Technician</th>
                        @endunless
                        <th scope="col">Due</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tickets as $tk)
                        @php $nextStep = $tk->nextStepInfo(); @endphp
                        <tr>
                            <td>
                                @if($claimable)
                                    <strong>{{ $tk->ticket_number }}</strong>
                                @else
                                    <a href="{{ route('repairs.show', $tk) }}" class="lkb" aria-label="Open workbench for {{ $tk->ticket_number }}">{{ $tk->ticket_number }}</a>
                                @endif
                                @if($tk->repairOrder)
                                    <div class="hint text-xs">{{ $tk->trackingReference() }}</div>
                                @endif
                            </td>
                            <td>
                                @unless($claimable)<div class="font-semibold">{{ $tk->customer?->name }}</div>@endunless
                                <div class="font-medium">{{ $tk->deviceSummaryLabel() }}</div>
                                <div class="hint text-sm">{{ Str::limit($tk->problem_description, 100) }}</div>
                                <div class="hint text-xs">Received {{ $tk->created_at->format('M j, Y') }}@if($user->isTechnician()) · {{ $tk->technician?->name ?? 'Unassigned' }}@endif</div>
                                @if($tk->ticketDevices->count() > 1)
                                    <div class="flex flex-wrap gap-1 mt-1">
                                        @foreach($tk->ticketDevices as $td)
                                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-[#F1EFEA] text-[#4F5D56]">
                                                {{ $td->device?->brand_model }}: <strong>{{ $td->staffStatusLabel() }}</strong>
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span class="{{ $tk->chipClass() }}">{{ $tk->staffStatusLabel() }}</span>
                                <div class="hint text-xs mt-1">{{ $nextStep['label'] }}</div>
                            </td>
                            <td>
                                <span class="{{ $tk->quotationChipClass() }}">{{ $tk->quotation_status }}</span>
                                @if($tk->approved_amount !== null)
                                    <div class="hint text-xs tabular-nums mt-0.5">v{{ $tk->approved_quotation_version }} · ₱{{ number_format((float) $tk->approved_amount, 2) }}</div>
                                @elseif($tk->latestQuotation)
                                    <div class="hint text-xs tabular-nums mt-0.5">v{{ $tk->latestQuotation->version }} · ₱{{ number_format((float) $tk->latestQuotation->estimated_total, 2) }}</div>
                                @endif
                            </td>
                            <td>
                                <span class="{{ $tk->invoice?->isPaid() ? 'chip rd' : 'chip wp' }}">{{ $tk->invoice?->isPaid() ? 'Paid' : 'Unpaid' }}</span>
                            </td>
                            @unless($user->isTechnician())
                                <td>
                                    @if($user->can('assignTechnician', $tk) && $tk->hasApprovedQuotation() && ! $tk->hasPendingRevision() && $tk->technician_id === null)
                                        <a href="{{ route('assignments.index', ['q' => $tk->ticket_number]) }}#assign-tech-{{ $tk->id }}" class="sb">Assign technician</a>
                                    @elseif($tk->technician)
                                        <div class="font-medium text-sm">{{ $tk->technician->name }}</div>
                                        @if($user->can('assignTechnician', $tk) && ! $tk->isReadyForPickup())
                                            <a href="{{ route('assignments.index', ['tab' => 'assigned', 'q' => $tk->ticket_number]) }}#assign-tech-{{ $tk->id }}" class="hint text-xs no-underline hover:underline">Reassign</a>
                                        @endif
                                    @elseif(! $tk->hasApprovedQuotation())
                                        <span class="hint text-xs">Awaiting customer approval</span>
                                    @else
                                        <span class="hint text-xs">Unassigned</span>
                                    @endif
                                </td>
                            @endunless
                            <td>{{ $tk->formattedDue() }}</td>
                            <td>
                                @if($claimable)
                                    <form method="POST" action="{{ route('repairs.claim', $tk) }}">
                                        @csrf
                                        <button class="sb" type="submit">Claim device</button>
                                    </form>
                                @else
                                    <a href="{{ request()->fullUrlWithQuery(['ticket' => $tk->ticket_number]) }}" class="sb" aria-label="Preview {{ $tk->ticket_number }}">Preview</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $user->isTechnician() ? 7 : 8 }}" class="p-0"><x-empty-state icon="wrench" title="No repairs match this filter or search" /></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex justify-between items-center gap-3 px-4 py-3 border-t border-[#E3DFD5] bg-[#FBFAF7]">
            <span class="hint">Showing {{ $tickets->count() }} of {{ $tickets->total() }}</span>
        </div>
        <div class="px-4 py-2">{{ $tickets->links() }}</div>
    </section>
</main>
@endsection
