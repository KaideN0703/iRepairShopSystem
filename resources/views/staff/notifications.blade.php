@extends('layouts.staff')
@section('title', 'Notifications')
@section('crumb', 'Notifications')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Notifications</h1>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <search>
                <form action="{{ route('notifications.index') }}" method="GET" class="flex gap-2 flex-wrap">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <label for="notifications-search" class="visually-hidden">Search notifications</label>
                    <input id="notifications-search" class="input-box w-full sm:w-60" type="search" name="q" placeholder="Search notifications" value="{{ $search }}">
                    <button type="submit" class="btn btn-q">Search</button>
                    @if($search !== '')
                        <a href="{{ route('notifications.index', ['tab' => $tab]) }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
            <form action="{{ route('notifications.read-all') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-p">Mark all as read</button>
            </form>
        </div>
    </header>

    <nav aria-label="Notification filter tabs" class="flex flex-wrap gap-2 no-print">
        @foreach($tabs as $t)
            <a href="{{ route('notifications.index', array_filter(['tab' => $t, 'q' => $search])) }}"
               class="tab-pill {{ $tab === $t ? 'active' : '' }}"
               @if($tab === $t) aria-current="page" @endif>
                {{ $t }}
            </a>
        @endforeach
    </nav>

    <section class="grid grid-cols-1 sm:grid-cols-3 gap-3" aria-label="Notification summary">
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $sentCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Notifications sent</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $pickupCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Ready-for-pickup alerts</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $lowStockAlertsCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Low inventory alerts</span>
        </div>
    </section>

    <section class="panel">
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="notifications-table-caption">
            <table class="shop-table min-w-[760px]">
                <caption id="notifications-table-caption" class="visually-hidden">Notifications log</caption>
                <thead>
                    <tr>
                        <th scope="col">When</th>
                        <th scope="col">Type</th>
                        <th scope="col">Channel</th>
                        <th scope="col">Message</th>
                        <th scope="col">State</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @php $navUser = auth()->user(); @endphp
                    @forelse($notifications as $notif)
                        @php $isNotifRead = $notif->isReadBy($navUser); @endphp
                        <tr class="{{ ! $isNotifRead ? 'bg-[#FFFDF6] border-l-4 border-l-[#F5A623]' : '' }}">
                            <td class="hint whitespace-nowrap">{{ $notif->created_at?->diffForHumans() ?? 'Recently' }}</td>
                            <td class="font-semibold">{{ $notif->type }}</td>
                            <td>{{ $notif->channel }}</td>
                            <td>{{ $notif->message }}</td>
                            <td>
                                <span class="{{ $isNotifRead ? 'chip cp' : 'chip dg' }}">
                                    {{ $isNotifRead ? 'Read' : 'Unread' }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap">
                                @if($navUser?->isCashier() && $notif->repairTicket?->invoice)
                                    <a href="{{ route('invoices.show', $notif->repairTicket->invoice) }}" class="sb">
                                        {{ $notif->repairTicket->invoice->payment_status === 'Paid' ? 'View invoice →' : 'Collect payment →' }}
                                    </a>
                                @elseif($notif->repairTicket && $navUser?->can('view', $notif->repairTicket))
                                    <a href="{{ route('repairs.show', $notif->repairTicket) }}" class="sb">Open ticket →</a>
                                @elseif($notif->type === 'Low inventory alert' && $navUser?->hasModuleAccess('Parts inventory'))
                                    <a href="{{ route('parts.index', ['status' => 'low']) }}" class="sb">View low stock →</a>
                                @elseif(in_array($notif->type, ['Customer Inquiry', 'Inquiry Reply'], true) && $navUser?->hasModuleAccess('Inquiries'))
                                    <a href="{{ route('inquiries.index') }}" class="sb">Open inquiries →</a>
                                @elseif(str_starts_with($notif->type, 'Warranty') && $navUser?->hasModuleAccess('Warranty'))
                                    <a href="{{ route('warranty.index') }}" class="sb">Open warranty →</a>
                                @else
                                    <span class="hint">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-6 hint">No notifications match this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex justify-between items-center gap-3 px-4 py-3 border-t border-[#E3DFD5] bg-[#FBFAF7]">
            <span class="hint">Showing {{ $notifications->count() }} of {{ $poolTotal }}</span>
        </div>
    </section>
</main>
@endsection
