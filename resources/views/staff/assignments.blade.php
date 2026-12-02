@extends('layouts.staff')
@section('title', 'Technician Assignments')
@section('crumb', 'Technician Assignments')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-7 pt-6 pb-10 flex flex-col gap-5">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Technician Assignments</h1>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center">
            <search>
                <form action="{{ route('assignments.index') }}" method="GET" class="flex gap-2 flex-wrap items-center">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <label for="assignments-search" class="visually-hidden">Search assignments</label>
                    <input id="assignments-search" class="input-box w-full sm:w-[250px]" type="search" name="q" value="{{ $search }}" placeholder="Search ticket, customer, device, tech">
                    <button type="submit" class="btn btn-q">Search</button>
                    @if($search !== '')
                        <a href="{{ route('assignments.index', ['tab' => $tab]) }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
        </div>
    </header>

    <nav aria-label="Assignment views" class="flex flex-wrap gap-2">
        <a href="{{ route('assignments.index', array_filter(['tab' => 'awaiting', 'q' => $search ?: null])) }}"
           class="tab-pill {{ $tab === 'awaiting' ? 'active' : '' }}"
           @if($tab === 'awaiting') aria-current="page" @endif>
            Awaiting assignment ({{ $awaitingTickets->count() }})
        </a>
        <a href="{{ route('assignments.index', array_filter(['tab' => 'assigned', 'q' => $search ?: null])) }}"
           class="tab-pill {{ $tab === 'assigned' ? 'active' : '' }}"
           @if($tab === 'assigned') aria-current="page" @endif>
            Active assignments ({{ $assignedTickets->count() }})
        </a>
        <a href="{{ route('assignments.index', array_filter(['tab' => 'history', 'q' => $search ?: null])) }}"
           class="tab-pill {{ $tab === 'history' ? 'active' : '' }}"
           @if($tab === 'history') aria-current="page" @endif>
            Assignment history
        </a>
    </nav>

    <div class="workbench-grid">
        <div class="min-w-0 flex flex-col gap-4">
            @if($tab === 'awaiting')
                <section class="panel" aria-labelledby="awaiting-assign-heading">
                    <div class="ph">
                        <div>
                            <h2 id="awaiting-assign-heading" class="hd h2">Approved repairs awaiting technician</h2>
                            <div class="hint mt-0.5">Customers have approved these estimates. Select a repair technician to begin work.</div>
                        </div>
                    </div>

                    <div class="divide-y divide-[#ECE8DF]">
                        @forelse($awaitingTickets as $ticket)
                            <article class="p-5 flex flex-col gap-4">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <div class="flex items-center gap-2.5 flex-wrap">
                                            <a href="{{ route('repairs.show', $ticket) }}" class="hd text-lg no-underline hover:underline">{{ $ticket->ticket_number }}</a>
                                            <span class="{{ $ticket->chipClass() }}">{{ $ticket->status }}</span>
                                            <span class="chip rd">Approved v{{ $ticket->approved_quotation_version ?? 1 }} · ₱{{ number_format((float) ($ticket->approved_amount ?? 0), 2) }}</span>
                                        </div>
                                        <div class="text-sm font-semibold mt-1">
                                            {{ $ticket->device?->brand_model ?? 'Device' }}
                                            <span class="hint font-normal">· Customer: {{ $ticket->customer?->name ?? 'Customer' }}</span>
                                        </div>
                                    </div>
                                    <a href="{{ route('repairs.show', $ticket) }}" class="btn btn-q h-9 px-3 text-xs">View ticket</a>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm bg-[#FAF8F4] border border-[#E5E0D5] rounded-xl p-3.5">
                                    <div>
                                        <div class="text-xs font-semibold uppercase tracking-wide text-[#7A7467]">Reported issue</div>
                                        <div class="mt-0.5">{{ $ticket->problem_description }}</div>
                                    </div>
                                    <div>
                                        <div class="text-xs font-semibold uppercase tracking-wide text-[#7A7467]">
                                            Diagnosis ({{ $ticket->diagnosedBy?->name ?? $ticket->receivedBy?->name ?? 'Staff' }})
                                        </div>
                                        <div class="mt-0.5">{{ $ticket->findings ?: ($ticket->approvedQuotation?->identified_problem ?: 'See ticket details') }}</div>
                                        @if($ticket->approvedQuotation?->parts_summary)
                                            <div class="hint text-xs mt-1">Parts: {{ $ticket->approvedQuotation->parts_summary }}</div>
                                        @endif
                                    </div>
                                </div>

                                <form action="{{ route('repairs.assign', $ticket) }}" method="POST" class="flex flex-wrap items-end gap-3">
                                    @csrf
                                    <div class="flex-1 min-w-[220px]">
                                        <label for="assign-tech-{{ $ticket->id }}" class="block text-xs font-semibold mb-1">Assign repair technician</label>
                                        <select id="assign-tech-{{ $ticket->id }}" name="technician_id" class="input-box w-full" required>
                                            <option value="">Select technician...</option>
                                            @foreach($technicians as $tech)
                                                <option value="{{ $tech->id }}">
                                                    {{ $tech->name }} ({{ $tech->specialty ?: 'General' }} · {{ $tech->active_repairs_count }} active)
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn-p h-10 px-4">Confirm assignment</button>
                                </form>
                            </article>
                        @empty
                            <div class="p-8 text-center hint">
                                No approved repairs are waiting for technician assignment right now.
                            </div>
                        @endforelse
                    </div>
                </section>

            @elseif($tab === 'assigned')
                <section class="panel" aria-labelledby="active-assign-heading">
                    <div class="ph">
                        <div>
                            <h2 id="active-assign-heading" class="hd h2">Active repair assignments</h2>
                            <div class="hint mt-0.5">Reassign a repair if a technician is unavailable or overloaded. A reason is required.</div>
                        </div>
                    </div>

                    <div class="divide-y divide-[#ECE8DF]">
                        @forelse($assignedTickets as $ticket)
                            <article class="p-5 flex flex-col gap-3">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <div class="flex items-center gap-2.5 flex-wrap">
                                            <a href="{{ route('repairs.show', $ticket) }}" class="hd text-lg no-underline hover:underline">{{ $ticket->ticket_number }}</a>
                                            <span class="{{ $ticket->chipClass() }}">{{ $ticket->status }}</span>
                                        </div>
                                        <div class="text-sm font-semibold mt-1">
                                            {{ $ticket->device?->brand_model ?? 'Device' }}
                                            <span class="hint font-normal">· {{ $ticket->customer?->name ?? 'Customer' }}</span>
                                        </div>
                                        <div class="hint text-xs mt-1">
                                            Assigned to <strong>{{ $ticket->technician?->name ?? 'Unassigned' }}</strong>
                                            @if($ticket->diagnosedBy && $ticket->diagnosedBy->id !== $ticket->technician_id)
                                                · Diagnosed by {{ $ticket->diagnosedBy->name }}
                                            @endif
                                            @if($ticket->activeAssignment)
                                                · Assigned {{ $ticket->activeAssignment->assigned_at->diffForHumans() }} by {{ $ticket->activeAssignment->assignedBy?->name ?? 'Manager' }}
                                            @endif
                                        </div>
                                    </div>
                                    <a href="{{ route('repairs.show', $ticket) }}" class="btn btn-q h-9 px-3 text-xs">Open ticket</a>
                                </div>

                                @if(! $ticket->isReadyForPickup())
                                    <form action="{{ route('repairs.assign', $ticket) }}" method="POST" class="flex flex-wrap items-end gap-2.5 pt-2 border-t border-[#F0ECE2]">
                                        @csrf
                                        <div class="min-w-[200px] flex-1">
                                            <label for="reassign-tech-{{ $ticket->id }}" class="block text-xs font-semibold mb-1">Reassign to</label>
                                            <select id="reassign-tech-{{ $ticket->id }}" name="technician_id" class="input-box w-full" required>
                                                <option value="">Select new technician...</option>
                                                @foreach($technicians as $tech)
                                                    @if($tech->id !== $ticket->technician_id)
                                                        <option value="{{ $tech->id }}">
                                                            {{ $tech->name }} ({{ $tech->active_repairs_count }} active)
                                                        </option>
                                                    @endif
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="min-w-[220px] flex-1">
                                            <label for="reassign-reason-{{ $ticket->id }}" class="block text-xs font-semibold mb-1">Reassignment reason</label>
                                            <input id="reassign-reason-{{ $ticket->id }}" type="text" name="reason" class="input-box w-full" placeholder="e.g. Specialist needed / workload balance" required>
                                        </div>
                                        <button type="submit" class="btn btn-q h-10 px-4">Reassign</button>
                                    </form>
                                @endif
                            </article>
                        @empty
                            <div class="p-8 text-center hint">No active technician assignments found.</div>
                        @endforelse
                    </div>
                </section>

            @else
                <section class="panel" aria-labelledby="history-assign-heading">
                    <div class="ph">
                        <div>
                            <h2 id="history-assign-heading" class="hd h2">Assignment history</h2>
                            <div class="hint mt-0.5">Complete audit log of technician assignments and reassignments.</div>
                        </div>
                    </div>
                    <div class="table-scroll-wrap" tabindex="0">
                        <table class="shop-table min-w-[760px]">
                            <thead>
                                <tr>
                                    <th scope="col">Ticket</th>
                                    <th scope="col">Previous</th>
                                    <th scope="col">Assigned to</th>
                                    <th scope="col">Manager</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Reason</th>
                                    <th scope="col">Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($assignmentHistory as $row)
                                    <tr>
                                        <td>
                                            @if($row->repairTicket)
                                                <a href="{{ route('repairs.show', $row->repairTicket) }}" class="font-semibold no-underline hover:underline">{{ $row->repairTicket->ticket_number }}</a>
                                                <div class="hint text-xs">{{ $row->repairTicket->device?->brand_model }}</div>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td>{{ $row->previousTechnician?->name ?? 'None' }}</td>
                                        <td class="font-semibold">{{ $row->assignedTechnician?->name ?? '—' }}</td>
                                        <td>{{ $row->assignedBy?->name ?? '—' }}</td>
                                        <td><span class="chip {{ $row->status === 'Active' ? 'ur' : ($row->status === 'Completed' ? 'rd' : 'wp') }}">{{ $row->status }}</span></td>
                                        <td class="text-xs">{{ $row->reason ?: 'Initial assignment' }}</td>
                                        <td class="text-xs hint">{{ $row->assigned_at?->format('M j, Y g:i A') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="p-6 text-center hint">No assignment records yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        <aside class="flex flex-col gap-4">
            <section class="panel" aria-labelledby="workload-aside-heading">
                <div class="ph">
                    <h2 id="workload-aside-heading" class="hd h2">Technician availability</h2>
                </div>
                <div class="divide-y divide-[#ECE8DF]">
                    @forelse($technicians as $tech)
                        <div class="px-5 py-3.5 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-semibold text-sm truncate">{{ $tech->name }}</div>
                                <div class="hint text-xs truncate">{{ $tech->specialty ?: 'General Repair' }}</div>
                            </div>
                            <span class="chip {{ $tech->active_repairs_count >= 5 ? 'wp' : 'rd' }} shrink-0">
                                {{ $tech->active_repairs_count }} active
                            </span>
                        </div>
                    @empty
                        <div class="p-5 hint text-sm">No active technicians found.</div>
                    @endforelse
                </div>
            </section>
        </aside>
    </div>
</main>
@endsection
