<section class="panel p-4 sm:p-5" aria-labelledby="portal-device-heading">
    <h2 id="portal-device-heading" class="hd text-xl m-0 wrap-anywhere">{{ $ticket->deviceSummaryLabel() }}</h2>
    <dl class="mt-3 mb-0 grid gap-x-6 gap-y-3 sm:grid-cols-2 text-sm">
        <div class="sm:col-span-2">
            <dt class="hint">Reported problem</dt>
            <dd class="m-0 max-w-prose wrap-anywhere">{{ $ticket->problem_description }}</dd>
        </div>
        <div><dt class="hint">Assigned technician</dt><dd class="m-0">{{ $ticket->technician?->name ?? 'Not assigned yet' }}</dd></div>
        @unless(in_array($ticket->status, [...\App\Models\RepairTicket::RETURN_STATUSES, \App\Models\RepairTicket::STATUS_RELEASED], true))
            <div><dt class="hint">Estimated completion</dt><dd class="m-0">{{ $ticket->due_date?->format('M j, Y') ?? ($ticket->due_label ?: 'To be confirmed') }}</dd></div>
        @endunless
    </dl>
    @if($ticket->ticketDevices->count() > 1)
        <ul class="mt-3 mb-0 list-none p-0 divide-y divide-[var(--border-row)] text-sm" role="list" aria-label="Devices in this repair">
            @foreach($ticket->ticketDevices as $device)
                <li class="flex flex-wrap justify-between gap-x-3 py-1.5">
                    <span>{{ $device->device?->brand_model ?? 'Device' }}</span>
                    <span class="hint">{{ \App\Models\RepairTicket::customerLabelForStatus($ticket->statusForDevice($device)) }}</span>
                </li>
            @endforeach
        </ul>
    @endif
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-md bg-[var(--status-warn-bg)] px-4 py-3 text-[var(--status-warn-fg)]">
        <div>
            <p class="m-0 font-semibold">{{ $tracking['current']['label'] }}</p>
            <p class="m-0 mt-0.5 text-sm">{{ $tracking['current']['description'] }}</p>
        </div>
        @if($pendingQuote)
            <a class="btn btn-p" href="{{ route('portal.track', ['ref' => $ref, 'device' => $order ? $ticket->id : null, 'tab' => 'progress']) }}#estimate-heading">Review estimate</a>
        @endif
    </div>
</section>

<div class="grid items-start gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,min(40%,28rem))]">
    <section class="panel p-4 sm:p-5" aria-labelledby="portal-timeline-heading">
        <h2 id="portal-timeline-heading" class="hd text-lg m-0">Repair tracking timeline</h2>
        <ol class="m-0 mt-4 list-none p-0" role="list">
            @foreach($tracking['steps'] as $step)
                <li @if($step['state'] === 'current') aria-current="step" @endif class="relative flex gap-3 pb-3.5 last:pb-0">
                    @unless($loop->last)
                        <span class="absolute start-[5px] top-3 bottom-0 w-px bg-[var(--border-control)]" aria-hidden="true"></span>
                    @endunless
                    <span @class([
                        'relative mt-[5px] w-[11px] h-[11px] shrink-0 rounded-full',
                        'bg-[var(--status-success-fg)]' => $step['state'] === 'complete',
                        'bg-[var(--accent-amber-deep)]' => $step['state'] === 'current',
                        'border border-[var(--border-control)] bg-[var(--surface-panel)]' => $step['state'] === 'upcoming',
                    ]) aria-hidden="true"></span>
                    <div class="min-w-0">
                        <p @class(['m-0 text-sm', 'font-bold' => $step['state'] === 'current', 'hint' => $step['state'] === 'upcoming'])>
                            {{ $step['label'] }}
                            <span class="{{ $step['state'] === 'current' ? 'text-xs text-[var(--status-warn-fg)] ms-1' : 'sr-only' }}">
                                {{ match ($step['state']) { 'current' => 'Current', 'complete' => 'Stage passed', default => 'Upcoming' } }}
                            </span>
                        </p>
                        @if($step['date'])
                            <time class="hint block text-xs" datetime="{{ $step['date']->toAtomString() }}">{{ $step['date']->format('M j, Y · g:i A') }}</time>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    <aside class="flex min-w-0 flex-col gap-4" aria-label="Payment and updates">
        <section class="panel p-4 sm:p-5" aria-labelledby="portal-payment-heading">
            <h2 id="portal-payment-heading" class="hd text-lg m-0">{{ $order ? 'Order payment summary' : 'Payment summary' }}</h2>
            <dl class="m-0 mt-2 divide-y divide-[var(--border-row)] text-sm">
                @foreach(['Approved repair cost' => $payment['approved'], 'Amount paid' => $payment['paid'], 'Remaining balance' => $payment['balance']] as $label => $amount)
                    <div class="flex flex-wrap justify-between items-baseline gap-x-3 py-2">
                        <dt class="hint">{{ $label }}</dt>
                        <dd class="m-0 font-semibold tabular-nums">{{ $amount === null ? '—' : '₱'.number_format($amount / 100, 2) }}</dd>
                    </div>
                @endforeach
                <div class="pt-2">
                    <dt class="hint">Payment status</dt>
                    <dd class="m-0 font-semibold">{{ $payment['status'] }}</dd>
                </div>
            </dl>
            <p class="hint m-0 mt-1 text-sm">{{ $payment['note'] }}</p>
        </section>
        @if(($shopSettings['notification_channel'] ?? 'Email') === 'Email' && filter_var($ticket->customer?->email, FILTER_VALIDATE_EMAIL))
            <section class="panel px-4 py-3 sm:px-5" aria-labelledby="portal-notifications-heading">
                <h2 id="portal-notifications-heading" class="hd text-base m-0">Notifications</h2>
                <p class="hint m-0 mt-1 text-sm">We send important repair updates by email.</p>
            </section>
        @endif
    </aside>
</div>
