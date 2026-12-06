@props(['steps'])

@php
    $optionalLabel = collect($steps)->slice(3)->contains(fn ($step) => in_array($step['state'], ['current', 'recorded'], true)) ? 'Not needed' : 'If needed';
@endphp

<section aria-labelledby="device-status-progress-heading" class="rounded-md border border-[var(--border-row)] px-3 py-3 sm:px-4">
    <h3 id="device-status-progress-heading" class="hd m-0 text-sm">Device Status Progress</h3>
    <ol role="list" class="m-0 mt-3 grid grid-cols-4 list-none gap-y-3 p-0 lg:grid-cols-8">
        @foreach($steps as $step)
            @php
                $state = $step['state'];
                $previousState = $steps[$loop->index - 1]['state'] ?? null;
                $connector = match (true) {
                    $state === 'recorded' && $previousState === 'recorded' => 'bg-[#2e785f]',
                    $state === 'current' && in_array($previousState, ['recorded', 'optional'], true) => 'bg-[var(--accent-amber)]',
                    default => 'bg-[var(--border-control)]',
                };
            @endphp
            <li data-stage="{{ $step['label'] }}" data-state="{{ $state }}"
                @if($state === 'current') aria-current="step" @endif
                title="{{ $step['date']?->format('M j, Y · g:i A') }}"
                class="relative flex min-w-0 flex-col items-center gap-1 px-0.5 text-center text-[11px] leading-tight sm:px-1 sm:text-xs">
                @unless($loop->first)
                    <span aria-hidden="true" @class([
                        'absolute end-1/2 top-[13px] h-0.5 w-full [li:nth-child(4n+1)>&]:hidden lg:[li:nth-child(4n+1)>&]:block',
                        $connector,
                    ])></span>
                @endunless
                <span aria-hidden="true" @class([
                    'relative z-10 flex size-7 shrink-0 items-center justify-center rounded-full text-sm tabular-nums',
                    'bg-[#2e785f] text-white' => $state === 'recorded',
                    'bg-[var(--accent-amber)] font-semibold text-[#221704]' => $state === 'current',
                    'bg-[var(--status-neutral-bg)] text-[var(--status-neutral-fg)]' => in_array($state, ['unrecorded', 'optional'], true),
                ])>
                    @if($state === 'recorded')
                        <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m3 10 4.5 4.5L17 5" />
                        </svg>
                    @else
                        {{ $state === 'optional' ? '–' : $loop->iteration }}
                    @endif
                </span>
                <span @class([
                    'flex min-h-[2.5em] max-w-[5.25rem] justify-center',
                    'font-semibold text-[var(--link-amber)]' => $state === 'current',
                    'hint' => $state !== 'current',
                ])>{{ $step['label'] }}</span>
                @if($state === 'current')
                    <span class="text-[var(--link-amber)]">Current</span>
                @elseif($state === 'optional')
                    <span class="hint">{{ $optionalLabel }}</span>
                @elseif($state === 'recorded')
                    <span class="sr-only">Recorded</span>
                @else
                    <span class="sr-only">No milestone recorded</span>
                @endif
                @if($step['date'])
                    <time class="sr-only" datetime="{{ $step['date']->toAtomString() }}">{{ $step['date']->format('M j, Y · g:i A') }}</time>
                @endif
            </li>
        @endforeach
    </ol>
</section>
