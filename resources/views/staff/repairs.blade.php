@extends('layouts.staff')
@section('title', auth()->user()->isTechnician() ? ($scope === 'diagnoses' ? 'Intake & Diagnoses' : ($scope === 'assigned' ? 'Assigned Repairs' : 'My Repairs')) : 'All Repair Jobs')
@section('crumb', auth()->user()->isTechnician() ? ($scope === 'diagnoses' ? 'Intake & Diagnoses' : ($scope === 'assigned' ? 'Assigned Repairs' : 'My Repairs')) : 'All Repair Jobs')

@section('content')
@php
    $user = auth()->user();
    $canCreateRepair = $user->can('create', \App\Models\RepairTicket::class);
    $claimable = $user->isTechnician() && $scope === 'claimable';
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
        <div class="flex gap-2.5 flex-wrap items-center">
            <search>
                <form action="{{ route('repairs.index') }}" method="GET" class="flex gap-2 flex-wrap items-center">
                    @if($statusFilter !== '')
                        <input type="hidden" name="status" value="{{ $statusFilter }}">
                    @endif
                    @if($scope !== '')
                        <input type="hidden" name="scope" value="{{ $scope }}">
                    @endif
                    @if($filteredTechnician)
                        <input type="hidden" name="technician" value="{{ $filteredTechnician->id }}">
                    @endif
                    <label for="repairs-search" class="visually-hidden">Search repairs</label>
                    <input id="repairs-search" class="input-box w-full sm:w-[250px]" type="search" name="q" value="{{ $search }}" placeholder="Search ticket, customer, device">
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

    <section class="grid grid-cols-2 lg:grid-cols-4 gap-3" aria-label="Repair ticket summary">
        <a href="{{ route('repairs.index', array_filter(['q' => $search ?: null, 'technician' => $filteredTechnician?->id])) }}"
           class="panel px-5 py-4 block no-underline hover:border-[#F5A623] transition-colors">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $openCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Active repairs</span>
            <span class="hint text-xs">{{ $pendingDiagCount }} in intake/diagnosis</span>
        </a>
        <a href="{{ route('repairs.index', array_filter(['status' => 'Awaiting Customer Approval', 'q' => $search ?: null, 'technician' => $filteredTechnician?->id])) }}"
           class="panel px-5 py-4 block no-underline hover:border-[#F5A623] transition-colors">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $awaitingApprovalCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Awaiting approval</span>
            <span class="hint text-xs">{{ $awaitingAssignmentCount }} awaiting assignment</span>
        </a>
        <a href="{{ route('repairs.index', array_filter(['status' => 'ongoing', 'q' => $search ?: null, 'technician' => $filteredTechnician?->id])) }}"
           class="panel px-5 py-4 block no-underline hover:border-[#F5A623] transition-colors">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $inProgressCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Ongoing repairs</span>
            <span class="hint text-xs">Assigned &amp; in progress</span>
        </a>
        <a href="{{ route('repairs.index', array_filter(['status' => 'Ready for Pickup', 'q' => $search ?: null, 'technician' => $filteredTechnician?->id])) }}"
           class="panel px-5 py-4 block no-underline hover:border-[#F5A623] transition-colors">
            <span class="hd text-3xl leading-none block text-[#17502F] tabular-nums">{{ $readyCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Ready for pickup</span>
            <span class="hint text-xs">Counter handover queue</span>
        </a>
    </section>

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
                                    <a href="{{ request()->fullUrlWithQuery(['ticket' => $tk->ticket_number]) }}" class="lkb">{{ $tk->ticket_number }}</a>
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
                                                {{ $td->device?->brand_model }}: <strong>{{ $td->status }}</strong>
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span class="{{ $tk->chipClass() }}">{{ $tk->status }}</span>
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
                                    @if($user->can('assignTechnician', $tk) && $tk->hasApprovedQuotation() && ! $tk->hasPendingRevision() && $tk->technician_id === null && $technicians->isNotEmpty())
                                        <form action="{{ route('repairs.assign', $tk) }}" method="POST" class="m-0">
                                            @csrf
                                            <label for="assign-tech-{{ $tk->id }}" class="visually-hidden">Assign technician for {{ $tk->ticket_number }}</label>
                                            <select id="assign-tech-{{ $tk->id }}" name="technician_id" class="input-box h-9 text-xs py-0 px-2 w-auto min-w-[145px]" onchange="if(this.value){ if(confirm('Assign this repair to ' + this.options[this.selectedIndex].text + '?')){ this.form.submit(); } else { this.value = ''; } }">
                                                <option value="">Assign technician...</option>
                                                @foreach($technicians as $techOpt)
                                                    <option value="{{ $techOpt->id }}">{{ $techOpt->name }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @elseif($tk->technician)
                                        <div class="font-medium text-sm">{{ $tk->technician->name }}</div>
                                        @if($user->can('assignTechnician', $tk) && ! $tk->isReadyForPickup())
                                            <a href="{{ route('repairs.show', $tk) }}" class="hint text-xs no-underline hover:underline">Reassign</a>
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
                                    <a href="{{ route('repairs.show', $tk) }}" class="sb">{{ $user->isManager() ? 'Inspect' : 'Workbench' }}</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $user->isTechnician() ? 7 : 8 }}" class="p-6 hint">Nothing matches this filter or search.</td>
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
