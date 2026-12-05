@php
    /** @var \App\Models\Warranty $warranty */
    $asOfDate = $asOf ?? null;
    $isActive = $warranty->isActive($asOfDate);
    $duration = $warranty->durationDays();
    $remainingLabel = $warranty->remainingDaysLabel($asOfDate);
    $progressPercent = $warranty->coverageProgressPercent($asOfDate);
    $deviceTitle = $deviceLabel ?? ($warranty->device?->brand_model ?? $warranty->repairTicket?->deviceSummaryLabel() ?? 'Device');
    $subtitleText = $repairLabel ?? ($warranty->parts_covered ?: 'Repair labor and service');
    $remainingCaption = $asOfDate ? 'Remaining coverage at submission' : 'Remaining coverage';
@endphp

<section class="panel p-5 flex flex-col gap-4" aria-label="Repair Warranty">
    <div class="flex items-start justify-between gap-3">
        <div class="flex items-start gap-2.5 min-w-0">
            <span class="w-8 h-8 rounded-lg inline-flex items-center justify-center shrink-0 {{ $isActive ? 'bg-[var(--status-success-bg)] text-[var(--status-success-fg)]' : 'bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)]' }}" aria-hidden="true">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M8.5 12l2.5 2.5L16 9.5"/></svg>
            </span>
            <div class="min-w-0">
                <h3 class="hd text-base m-0 leading-snug">Repair Warranty</h3>
                <p class="hint text-xs m-0 mt-0.5 truncate">{{ $deviceTitle }} · {{ $subtitleText }}</p>
            </div>
        </div>
        <span class="{{ $warranty->chipClass($asOfDate) }} shrink-0">{{ $warranty->statusLabel($asOfDate) }}</span>
    </div>

    <dl class="m-0 pt-3 border-t border-[var(--border-row)] flex flex-col gap-2 text-sm">
        <div class="flex items-baseline justify-between gap-3">
            <dt class="hint">Warranty duration</dt>
            <dd class="m-0 font-semibold tabular-nums">{{ $duration }} {{ Str::plural('day', $duration) }}</dd>
        </div>
        <div class="flex items-baseline justify-between gap-3">
            <dt class="hint">Device released</dt>
            <dd class="m-0 font-semibold tabular-nums">{{ $warranty->starts_at?->format('F j, Y') ?? '—' }}</dd>
        </div>
        <div class="flex items-baseline justify-between gap-3">
            <dt class="hint">Warranty expiration</dt>
            <dd class="m-0 font-semibold tabular-nums">{{ $warranty->expires_at?->format('F j, Y') ?? '—' }}</dd>
        </div>
    </dl>

    <div class="pt-3 border-t border-[var(--border-row)] flex flex-col gap-2">
        <div class="flex items-baseline justify-between gap-3 text-sm">
            <span class="hint">{{ $remainingCaption }}</span>
            <span class="font-semibold tabular-nums {{ $isActive ? 'text-[var(--status-success-fg)]' : 'text-[var(--status-danger-fg)]' }}">{{ $remainingLabel }}</span>
        </div>
        <div class="h-1.5 w-full rounded-full bg-[var(--surface-muted-pill)] overflow-hidden"
             role="progressbar"
             aria-valuenow="{{ $progressPercent }}"
             aria-valuemin="0"
             aria-valuemax="100"
             aria-label="Warranty coverage remaining: {{ $remainingLabel }}">
            <div class="h-full rounded-full {{ $isActive ? 'bg-[var(--status-success-fg)]' : 'bg-[var(--status-danger-fg)]' }}" style="width: {{ $progressPercent }}%"></div>
        </div>
    </div>
</section>
