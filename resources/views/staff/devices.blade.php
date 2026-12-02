@extends('layouts.staff')
@section('title', auth()->user()->isTechnician() ? 'My devices' : 'Devices')
@section('crumb', auth()->user()->isTechnician() ? 'My devices' : 'Devices')

@section('content')
@php
    $user = auth()->user();
    $canCreateRepair = $user->can('create', \App\Models\RepairTicket::class);
@endphp
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            @if($user->isManager())
                <div class="mb-1"><span class="chip dg">Read-only monitoring</span></div>
            @endif
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">{{ $user->isTechnician() ? 'My devices' : 'Devices' }}</h1>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center">
            <search>
                <form action="{{ route('devices.index') }}" method="GET" class="flex gap-2 flex-wrap">
                    <label for="devices-search" class="visually-hidden">Search devices</label>
                    <input id="devices-search" class="input-box w-full sm:w-[260px]" type="search" name="q" value="{{ $search }}" placeholder="Search model, IMEI, owner">
                    <button type="submit" class="btn btn-q">Search</button>
                    @if($search !== '')
                        <a href="{{ route('devices.index') }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
            @if($canCreateRepair)
                <a href="{{ route('repairs.create') }}" class="btn btn-p">Register repair</a>
            @endif
        </div>
    </header>

    <section class="grid grid-cols-1 sm:grid-cols-3 gap-3" aria-label="Device summary">
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $totalDevices }}</span>
            <span class="font-semibold block mt-1 text-sm">Devices registered</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $repairedMultiple }}</span>
            <span class="font-semibold block mt-1 text-sm">With prior repair history</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $withAccessories }}</span>
            <span class="font-semibold block mt-1 text-sm">With accessories left</span>
        </div>
    </section>

    <section class="panel">
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="devices-table-caption">
            <table class="shop-table min-w-[880px]">
                <caption id="devices-table-caption" class="visually-hidden">Registered devices</caption>
                <thead>
                    <tr>
                        <th scope="col">Device</th>
                        <th scope="col">Owner</th>
                        <th scope="col">Serial or IMEI</th>
                        <th scope="col">Accessories left</th>
                        <th scope="col">Shop visits</th>
                        <th scope="col">Latest ticket</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($deviceRows as $row)
                        <tr>
                            <td>
                                <div class="font-semibold">{{ $row['device']->brand_model }}</div>
                                <div class="hint text-xs">
                                    {{ $row['device']->type }}
                                    @if(($row['previous_history_count'] ?? 0) > 0)
                                        · <span class="text-[#8A5200] font-semibold">Reported prior repair</span>
                                    @endif
                                </div>
                            </td>
                            <td>{{ $row['owner'] }}</td>
                            <td class="font-mono text-xs">{{ $row['serial'] }}</td>
                            <td>{{ $row['accessories'] }}</td>
                            <td class="tabular-nums">{{ $row['repairs_count'] }}</td>
                            <td>
                                @if($row['latest_ticket'])
                                    <a href="{{ request()->fullUrlWithQuery(['ticket' => $row['latest_ticket']->ticket_number]) }}" class="lkb">
                                        {{ $row['latest_ticket']->ticket_number }}
                                    </a>
                                @else
                                    -
                                @endif
                            </td>
                            <td>
                                @if($row['latest_ticket'])
                                    <span class="{{ $row['latest_ticket']->chipClass() }}">{{ $row['latest_ticket']->status }}</span>
                                @else
                                    <span class="hint">None</span>
                                @endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                @if($row['latest_ticket'] && $user->can('view', $row['latest_ticket']))
                                    <a href="{{ route('repairs.show', $row['latest_ticket']) }}" class="sb">{{ $user->isManager() ? 'Inspect' : 'Workbench' }}</a>
                                @else
                                    <span class="hint">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-6 hint">Nothing matches this search.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</main>
@endsection
