@extends('layouts.staff')
@section('title', 'Technicians')
@section('crumb', 'Technicians')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{
          techProfileModal: @js((bool) $selectedTech),
          editTechOpen: false
      }">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Technicians</h1>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <search>
                <form action="{{ route('technicians.index') }}" method="GET" class="flex gap-2 flex-wrap">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <label for="technicians-search" class="visually-hidden">Search technicians</label>
                    <input id="technicians-search" class="input-box w-full sm:w-60" type="search" name="q" placeholder="Search technician or specialty" value="{{ $search }}">
                    <button type="submit" class="btn btn-q">Search</button>
                    @if($search !== '')
                        <a href="{{ route('technicians.index', ['tab' => $tab]) }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
            @if(auth()->user()->hasModuleAccess('Users and roles'))
                <a href="{{ route('users.index', ['add' => 'Technician']) }}" class="btn btn-p">Add technician</a>
            @endif
        </div>
    </header>

    <nav aria-label="Technician sections" class="flex flex-wrap gap-2 no-print">
        @foreach($tabs as $t)
            <a href="{{ route('technicians.index', array_filter(['tab' => $t, 'q' => $search])) }}"
               class="tab-pill {{ $tab === $t ? 'active' : '' }}"
               @if($tab === $t) aria-current="page" @endif>
                {{ $t }}
            </a>
        @endforeach
    </nav>

    <section class="grid grid-cols-1 sm:grid-cols-3 gap-3" aria-label="Technician workload summary">
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $totalTechnicians }}</span>
            <span class="font-semibold block mt-1 text-sm">Technicians</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $assignedCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Assigned open repairs</span>
        </div>
        <a href="{{ route('repairs.index', ['status' => 'unassigned']) }}" class="panel px-5 py-4 block no-underline hover:border-[#F5A623] transition-colors">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $unassignedCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Unassigned tickets</span>
        </a>
    </section>

    @if($tab === 'Profiles and workload')
        <section class="panel">
            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="tech-profiles-caption">
                <table class="shop-table min-w-[760px]">
                    <caption id="tech-profiles-caption" class="visually-hidden">Technician profiles and current workload</caption>
                    <thead>
                        <tr>
                            <th scope="col">Technician</th>
                            <th scope="col">Specialty</th>
                            <th scope="col">Contact</th>
                            <th scope="col">Open</th>
                            <th scope="col">Ready</th>
                            <th scope="col"><span class="visually-hidden">Profile</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($technicians as $tech)
                            @php
                                $openJobs = $tech->assignedRepairs->filter(static fn (\App\Models\RepairTicket $t): bool => ! $t->isClosed())->count();
                                $readyJobs = $tech->assignedRepairs->filter(static fn (\App\Models\RepairTicket $t): bool => $t->isReadyForPickup())->count();
                            @endphp
                            <tr>
                                <td class="font-semibold">
                                    <span class="flex items-center gap-2.5">
                                        <span class="av" aria-hidden="true">{{ $tech->initials() }}</span>
                                        <span>{{ $tech->name }}</span>
                                    </span>
                                </td>
                                <td>{{ $tech->specialty ?: 'General Repair' }}</td>
                                <td>{{ $tech->contact_number ?: $tech->email }}</td>
                                <td class="font-semibold tabular-nums">{{ $openJobs }}</td>
                                <td class="tabular-nums">{{ $readyJobs }}</td>
                                <td>
                                    <a href="{{ route('technicians.index', array_filter(['view_tech' => $tech->id, 'tab' => $tab, 'q' => $search])) }}" class="sb">Profile</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-6 hint">No technicians match.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @elseif($tab === 'Assigned jobs')
        <section class="panel">
            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="tech-jobs-caption">
                <table class="shop-table min-w-[760px]">
                    <caption id="tech-jobs-caption" class="visually-hidden">Assigned technician repair jobs</caption>
                    <thead>
                        <tr>
                            <th scope="col">Ticket</th>
                            <th scope="col">Device</th>
                            <th scope="col">Technician</th>
                            <th scope="col">Status</th>
                            <th scope="col">Due</th>
                            <th scope="col"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($assignedJobs as $job)
                            <tr>
                                <td>
                                    <a href="{{ route('technicians.index', ['tab' => 'Assigned jobs', 'ticket' => $job->ticket_number]) }}" class="lkb">{{ $job->ticket_number }}</a>
                                </td>
                                <td class="font-semibold">{{ $job->device?->brand_model ?? '—' }}</td>
                                <td>{{ $job->technician?->name ?? 'Unassigned' }}</td>
                                <td><span class="{{ $job->chipClass() }}">{{ $job->status }}</span></td>
                                <td>{{ $job->formattedDue() }}</td>
                                <td>
                                    <a href="{{ route('repairs.show', $job) }}" class="sb">Workbench</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-6 hint">No assigned open jobs match.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @else
        <section class="panel">
            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="tech-metrics-caption">
                <table class="shop-table min-w-[720px]">
                    <caption id="tech-metrics-caption" class="visually-hidden">Technician completion metrics</caption>
                    <thead>
                        <tr>
                            <th scope="col">Technician</th>
                            <th scope="col">Open repairs</th>
                            <th scope="col">Ready for pickup</th>
                            <th scope="col">Released</th>
                            <th scope="col">Declined / Closed</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($technicians as $tech)
                            <tr>
                                <td class="font-semibold">{{ $tech->name }}</td>
                                <td class="tabular-nums">{{ $tech->assignedRepairs->filter(static fn (\App\Models\RepairTicket $t): bool => ! $t->isClosed())->count() }}</td>
                                <td class="tabular-nums">{{ $tech->assignedRepairs->filter(static fn (\App\Models\RepairTicket $t): bool => $t->isReadyForPickup())->count() }}</td>
                                <td class="tabular-nums">{{ $tech->assignedRepairs->where('status', \App\Models\RepairTicket::STATUS_RELEASED)->count() }}</td>
                                <td class="tabular-nums">{{ $tech->assignedRepairs->filter(static fn (\App\Models\RepairTicket $t): bool => $t->isReturnOutcome())->count() }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-6 hint">No technicians found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    {{-- TECHNICIAN PROFILE MODAL --}}
    @if($selectedTech)
        @php
            $tvOpen = $selectedTech->assignedRepairs->filter(static fn (\App\Models\RepairTicket $t): bool => ! $t->isClosed());
            $tvReadyCount = $selectedTech->assignedRepairs->filter(static fn (\App\Models\RepairTicket $t): bool => $t->isReadyForPickup())->count();
            $tvDoneCount = $selectedTech->assignedRepairs->where('status', \App\Models\RepairTicket::STATUS_RELEASED)->count();
            $loadCount = $tvOpen->count();
            $loadPct = min(100, $loadCount * 25);
            $loadLabel = $loadCount >= 4 ? 'Heavy ('.$loadCount.' active)' : ($loadCount >= 2 ? 'Moderate ('.$loadCount.' active)' : 'Light ('.$loadCount.' active)');
        @endphp
        <dialog x-modal="techProfileModal"
                @close="techProfileModal = false; window.location = @js(route('technicians.index', array_filter(['tab' => $tab, 'q' => $search])))"
                closedby="any"
                aria-labelledby="tech-profile-title"
                class="shop-dialog shop-dialog--wide border-t-4 border-t-[#F5A623]">
            <div class="p-6 flex flex-col gap-3.5">
                <div x-show="!editTechOpen" class="flex flex-col gap-3.5">
                    <div class="flex gap-3.5 items-center">
                        <span class="av w-[60px] h-[60px] text-[22px]" aria-hidden="true">{{ $selectedTech->initials() }}</span>
                        <div>
                            <h2 id="tech-profile-title" class="hd text-[30px] leading-tight m-0">{{ $selectedTech->name }}</h2>
                            <div class="hint">Technician · {{ $selectedTech->specialty ?: 'General Repair' }} · {{ $selectedTech->contact_number ?: $selectedTech->email }}</div>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-2.5">
                        <div class="panel p-3.5">
                            <span class="hd text-[30px] leading-none block">{{ $loadCount }}</span>
                            <span class="hint">Open repairs</span>
                        </div>
                        <div class="panel p-3.5">
                            <span class="hd text-[30px] leading-none block">{{ $tvReadyCount }}</span>
                            <span class="hint">Ready for pickup</span>
                        </div>
                        <div class="panel p-3.5">
                            <span class="hd text-[30px] leading-none block">{{ $tvDoneCount }}</span>
                            <span class="hint">Finished</span>
                        </div>
                    </div>

                    <div>
                        <div class="flex justify-between">
                            <span class="font-semibold">Workload</span>
                            <span class="font-semibold">{{ $loadLabel }}</span>
                        </div>
                        <div class="h-2 rounded bg-[#E3DFD5] mt-1.5 overflow-hidden" aria-hidden="true">
                            <div class="h-full bg-[#F5A623]" style="width: {{ max(8, $loadPct) }}%"></div>
                        </div>
                    </div>

                    <div>
                        <h3 class="font-bold text-xs text-[#4F5D56] mb-1.5">Assigned repair jobs</h3>
                        @forelse($tvOpen as $tj)
                            <div class="flex justify-between items-center gap-2.5 py-1.5 border-t border-[#E6EAE4]">
                                <span>
                                    <a href="{{ route('technicians.index', ['ticket' => $tj->ticket_number]) }}" class="lk">{{ $tj->ticket_number }}</a>
                                    <span class="ml-1">{{ $tj->device?->brand_model }}</span>
                                </span>
                                <span class="hint">{{ $tj->status }} · Due {{ $tj->formattedDue() }}</span>
                            </div>
                        @empty
                            <div class="hint py-1.5 border-t border-[#E6EAE4]">No open repairs assigned.</div>
                        @endforelse
                    </div>

                    <div>
                        <h3 class="font-bold text-xs text-[#4F5D56] mb-1.5">Recent activity</h3>
                        @forelse($selectedTechActivity as $act)
                            <div class="py-1.5 border-t border-[#E6EAE4] text-sm">{{ $act->action_text }}</div>
                        @empty
                            <div class="hint py-1.5 border-t border-[#E6EAE4]">No recent activity recorded.</div>
                        @endforelse
                    </div>

                    <div class="flex justify-end gap-2.5 pt-2 no-print">
                        @if(auth()->user()->isAdministrator())
                            <button type="button" class="btn btn-q" @click="editTechOpen = true">Edit profile</button>
                        @endif
                        <a href="{{ route('technicians.index', array_filter(['tab' => $tab, 'q' => $search])) }}" class="btn btn-q">Close</a>
                    </div>
                </div>

                @if(auth()->user()->isAdministrator())
                    <form x-show="editTechOpen" x-cloak action="{{ route('technicians.update', $selectedTech) }}" method="POST" class="flex flex-col gap-3.5">
                        @csrf
                        @method('PATCH')
                        <h2 class="hd text-[28px] leading-tight m-0">Edit {{ $selectedTech->name }}</h2>
                        <div class="fld">
                            <label for="et-s">Specialty</label>
                            <input class="input-box" id="et-s" name="specialty" type="text" value="{{ $selectedTech->specialty }}">
                        </div>
                        <div class="fld">
                            <label for="et-c">Contact number</label>
                            <input class="input-box" id="et-c" name="contact_number" type="tel" autocomplete="tel" value="{{ $selectedTech->contact_number }}">
                        </div>
                        <div class="flex justify-end gap-2.5 pt-2 no-print">
                            <button type="button" class="btn btn-q" @click="editTechOpen = false">Cancel</button>
                            <button type="submit" class="btn btn-p">Save profile</button>
                        </div>
                    </form>
                @endif
            </div>
        </dialog>
    @endif
</main>
@endsection
