@php
    $approvedEstimate = $ticket->approvedQuotation;
    $stage = $ticket->statusGroup();
    $canWork = $canPerformRepair && $repairAuthorized && ! $isPaid && ! $ticket->isClosed();
    $canInstallParts = $canWork && $stage === \App\Models\RepairTicket::STATUS_IN_PROGRESS;
    $canAdjustStock = $canWork && in_array($stage, [
        \App\Models\RepairTicket::STATUS_IN_PROGRESS,
        \App\Models\RepairTicket::STATUS_ON_HOLD,
        \App\Models\RepairTicket::STATUS_QUALITY_CHECK,
    ], true);
    $quotedParts = collect($approvedEstimate?->estimated_parts)->keyBy('part_id');
    $installedParts = $ticket->partsUsed->keyBy('part_id');
    $partIds = $quotedParts->keys()->merge($installedParts->keys())->unique();
    $hasReplacementWork = $partIds->isNotEmpty() || (float) $approvedEstimate?->parts_cost > 0 || filled($approvedEstimate?->parts_summary) || $approvedEstimate === null;
    $inventoryParts = $availableParts->keyBy('id');
    $partRows = $partIds->mapWithKeys(function ($partId) use ($quotedParts, $installedParts, $inventoryParts, $ticket) {
        $quoted = $quotedParts->get($partId);
        $installed = $installedParts->get($partId);
        $part = $inventoryParts->get($partId);
        $required = (int) ($quoted['quantity'] ?? 0);
        $remaining = max(0, $required - ($installed?->quantity ?? 0));

        return [$partId => [
            'quoted' => $quoted,
            'installed' => $installed,
            'part' => $part,
            'name' => $quoted['name'] ?? $installed?->part_name ?? $part?->name ?? 'Replacement part',
            'required' => $required,
            'remaining' => $remaining,
            'installLimit' => min($remaining, $part?->stock_quantity ?? 0),
            'verifyFit' => $part && ! $part->matchesDeviceModel($ticket->device?->brand_model),
        ]];
    });
    $estimatedPartRows = $partRows->filter(fn (array $row): bool => $row['required'] > 0);
    $partScanConfig = [
        'parts' => $availableParts->map(fn ($scanPart) => [
            'id' => $scanPart->id,
            'code' => $scanPart->code,
            'barcode' => $scanPart->barcode,
            'name' => $scanPart->name,
            'stock' => $scanPart->stock_quantity,
        ])->values(),
        'quoted' => $estimatedPartRows->map(fn (array $row): array => [
            'remaining' => $row['remaining'],
            'installLimit' => $row['installLimit'],
        ]),
        'neededNames' => $estimatedPartRows->filter(fn (array $row): bool => $row['remaining'] > 0)->pluck('name')->values(),
    ];
    $canManageAssignment = $canAssignTechnician && $ticket->hasApprovedQuotation() && ! $ticket->hasPendingRevision() && ! $isPaid && ! $ticket->isFixed();
    $starting = $stage === \App\Models\RepairTicket::STATUS_ASSIGNED;
    $resuming = $stage === \App\Models\RepairTicket::STATUS_ON_HOLD;
    $activities = $ticket->logs->filter(fn ($entry) => str_starts_with($entry->event_text, 'Note: '));
    $isTesting = $stage === \App\Models\RepairTicket::STATUS_QUALITY_CHECK;
    $hasUninstalledParts = $ticket->hasUninstalledQuotedParts();
    $requiredQuantity = $quotedParts->sum('quantity');
    $installedQuantity = $quotedParts->sum(fn ($part) => min((int) $part['quantity'], $installedParts->get($part['part_id'])?->quantity ?? 0));
    $canWaitForParts = $canWork && $ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_AWAITING_PARTS);
    $holdNote = $resuming ? $ticket->logs->first(fn ($entry) => $entry->new_status === $ticket->status && str_contains($entry->event_text, ' — ')) : null;
    $showCounterRelease = $ticket->isReadyForPickup() && $ticket->invoice && $canViewInvoice;
    $canMarkUnrepairable = $ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_UNREPAIRABLE)
        && (($canEdit && ! $ticket->hasApprovedQuotation()) || ($canWork && ($canInstallParts || $isTesting)));
    $canCorrectCompletion = $ticket->isReadyForPickup() && $canWork && $ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_IN_PROGRESS);
@endphp

<section aria-labelledby="progress-summary" class="rounded-md bg-[var(--surface-subtle)] px-3 py-3 sm:px-4">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <h3 id="progress-summary" class="hd m-0 text-base">Repair summary</h3>
        <p class="m-0 text-xs {{ $approvedEstimate && ! $pendingQuotation ? 'text-[var(--status-success-fg)]' : 'hint' }}">
            {{ $pendingQuotation ? ($approvedEstimate ? 'Revised estimate awaiting approval' : 'Awaiting customer approval') : ($approvedEstimate ? 'Customer approved' : ($displayQuotation?->isDeclined() ? 'Customer declined' : 'No approved estimate')) }}
        </p>
    </div>
    <dl class="m-0 mt-2 grid gap-2 text-sm sm:grid-cols-2 sm:gap-4">
        <div>
            <dt class="hint text-xs">Identified problem</dt>
            <dd class="m-0 mt-0.5 font-medium wrap-anywhere">{{ $approvedEstimate?->identified_problem ?: ($ticket->findings ?: $ticket->problem_description) }}</dd>
        </div>
        <div>
            <dt class="hint text-xs">Recommended repair</dt>
            <dd class="m-0 mt-0.5 font-medium wrap-anywhere">{{ $approvedEstimate?->recommended_repair ?: ($ticket->recommended_repair ?: 'Pending diagnosis') }}</dd>
        </div>
    </dl>
</section>

@if($holdNote)
    <p class="hint m-0 text-sm wrap-anywhere">{{ Str::after($holdNote->event_text, ' — ') }}</p>
@endif

@if($isTesting)
    <section aria-labelledby="progress-testing" class="border-t border-[var(--border-row)] pt-4">
        <h3 id="progress-testing" class="hd m-0 text-base">Quality checks</h3>
        @if($canWork)
            <form action="{{ route('repairs.status', $ticket) }}" method="POST" class="mt-3 flex flex-col gap-3">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP }}">
                <input type="hidden" name="workspace_tab" value="repair">
                <div class="fld">
                    <label for="progress-test-results">Work performed and test results</label>
                    <textarea id="progress-test-results" name="work_performed" rows="3" maxlength="3000" class="input-box"
                              placeholder="Describe the repair and the quality checks you ran…"
                              @error('work_performed') aria-invalid="true" aria-describedby="progress-test-results-error" @enderror
                              required>{{ old('work_performed', $ticket->work_performed) }}</textarea>
                    @error('work_performed')
                        <p id="progress-test-results-error" role="alert" class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $message }}</p>
                    @enderror
                </div>
                <label class="flex w-fit items-center gap-2 text-sm">
                    <input type="checkbox" name="quality_checked" value="1" class="size-4" @checked(old('quality_checked'))
                           @error('quality_checked') aria-invalid="true" aria-describedby="progress-quality-error" @enderror required>
                    Device passed quality checks
                </label>
                @error('quality_checked')
                    <p id="progress-quality-error" role="alert" class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $message }}</p>
                @enderror
                <input type="hidden" name="notify_customer" value="0">
                <label class="flex w-fit items-center gap-2 text-sm">
                    <input type="checkbox" name="notify_customer" value="1" class="size-4" @checked(old('notify_customer', true))>
                    Notify customer by email
                </label>
                @error('status')
                    <p role="alert" class="m-0 text-sm text-[var(--status-danger-fg)]">{{ $message }}</p>
                @enderror
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="btn btn-q" @click="altStatusModal = @js(\App\Models\RepairTicket::STATUS_IN_PROGRESS)">Return to Repair</button>
                    <button type="submit" class="btn btn-p">Complete Repair</button>
                </div>
            </form>
        @elseif($ticket->work_performed)
            <p class="m-0 mt-2 whitespace-pre-line text-sm wrap-anywhere">{{ $ticket->work_performed }}</p>
        @endif
    </section>
@endif

<div class="grid items-start gap-4 lg:grid-cols-[minmax(0,13fr)_minmax(0,7fr)] lg:gap-5">
    <div class="flex min-w-0 flex-col gap-4">
        <section aria-labelledby="progress-parts" class="flex min-w-0 flex-col gap-3" x-data="repairPartScanner(@js($partScanConfig))">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h3 id="progress-parts" class="hd m-0 text-base">Replacement parts</h3>
                @if($requiredQuantity > 0)
                    <span class="hint text-xs tabular-nums">{{ $installedQuantity }} of {{ $requiredQuantity }} installed</span>
                @endif
            </div>
            @if($canInstallParts && $hasReplacementWork)
                <div class="flex flex-col gap-2 no-print">
                    <div class="fld max-w-md">
                        <label for="repair-part-scan">Scan the part you are installing</label>
                        <input id="repair-part-scan"
                               data-scan-target="1"
                               type="text"
                               x-model="partScanCode"
                               @keydown.enter="if (!$event.isComposing) { $event.preventDefault(); partScan(); }"
                               autocomplete="off"
                               autocorrect="off"
                               autocapitalize="characters"
                               spellcheck="false"
                               enterkeyhint="done"
                               placeholder="Scan the part label"
                               class="input-box font-mono text-sm">
                    </div>
                    <div x-show="partScanMessage" x-cloak class="flex flex-wrap items-center gap-2 px-3 py-2 rounded-md text-xs font-semibold" :class="partScanMessageClass">
                        <p class="m-0" role="status" aria-live="polite" x-text="partScanMessage"></p>
                        <button type="button" class="lk text-xs" x-show="offeredPartId" @click="openAddPartFor(offeredPartId)">Record as substitute or additional part</button>
                    </div>
                </div>
            @endif
            @if($quotedParts->isEmpty() && filled($approvedEstimate?->parts_summary))
                <p class="hint m-0 text-sm">{{ $approvedEstimate->parts_summary }}</p>
            @endif
            @if($partIds->isNotEmpty())
                <div class="overflow-x-auto rounded-md border border-[var(--border-row)] px-3" tabindex="0" role="region" aria-label="Replacement part quantities and prices">
                    <table class="w-full min-w-[17rem] border-collapse text-left text-sm">
                        <thead class="hint border-b border-[var(--border-row)] text-xs">
                            <tr>
                                <th scope="col" class="py-2 pr-2">Part name</th>
                                <th scope="col" class="px-1 py-2 text-center">Needed</th>
                                <th scope="col" class="px-1 py-2 text-right">Unit price</th>
                                <th scope="col" class="py-2 pl-2 text-right">Installed</th>
                            </tr>
                        </thead>
                        @foreach($partRows as $partId => $row)
                            @php
                                ['quoted' => $quoted, 'installed' => $installed, 'part' => $part, 'name' => $name, 'required' => $required,
                                    'remaining' => $remaining, 'installLimit' => $installLimit, 'verifyFit' => $verifyFit] = $row;
                            @endphp
                            <tbody class="border-b border-[var(--border-row)] last:border-0"
                                   :class="highlightedPartId === @js((string) $partId) && 'bg-[var(--status-success-bg)]'">
                                <tr>
                                    <th scope="row" class="py-2.5 pr-2 align-top font-medium wrap-anywhere">
                                        {{ $name }}
                                        <span class="hint block text-xs font-normal">{{ $part ? $part->stock_quantity.' in stock' : 'Unavailable in inventory' }}</span>
                                        @if($verifyFit && $remaining > 0 && ! $canInstallParts && ($canClaimTicket || $starting))
                                            <span class="block text-xs font-normal text-[var(--status-warn-fg)]">Fit needs verification</span>
                                        @endif
                                    </th>
                                    <td class="px-1 py-2.5 text-center align-top tabular-nums">{{ $required ?: '—' }}</td>
                                    <td class="whitespace-nowrap px-1 py-2.5 text-right align-top tabular-nums">₱{{ number_format((float) ($quoted['unit_price'] ?? $installed?->unit_price ?? 0), 2) }}</td>
                                    <td class="whitespace-nowrap py-2.5 pl-2 text-right align-top tabular-nums">{{ $installed?->quantity ?? 0 }}{{ $required ? ' of '.$required : '' }}</td>
                                </tr>
                                @if(($canInstallParts && $remaining > 0) || ($canAdjustStock && $installed))
                                    <tr>
                                        <td colspan="4" class="pb-3">
                                            @if($canInstallParts && $installLimit > 0)
                                                <form action="{{ route('repairs.parts.attach', $ticket) }}" method="POST" class="flex flex-wrap items-end gap-2.5 no-print" aria-label="Install {{ $name }}">
                                                    @csrf
                                                    <input type="hidden" name="approved_estimate_id" value="{{ $approvedEstimate->id }}">
                                                    <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                                                    <input type="hidden" name="part_id" value="{{ $partId }}">
                                                    <input type="hidden" name="part_scope" value="quoted">
                                                    @if($verifyFit)
                                                        <div class="w-full rounded-md bg-[var(--status-warn-bg)] p-2.5 text-xs text-[var(--status-warn-fg)]">
                                                            <p class="m-0 mb-2">{{ filled($part->compatible_model) ? 'Inventory lists '.$part->compatible_model.' for this part.' : 'Inventory has no compatible model listed.' }}</p>
                                                            <label class="flex items-center gap-2 font-medium">
                                                                <input type="checkbox" name="compatibility_confirmed" value="1" required>
                                                                I verified this part fits the device
                                                            </label>
                                                        </div>
                                                    @endif
                                                    <div class="fld w-24">
                                                        <label for="install-quantity-{{ $partId }}">Qty installed</label>
                                                        <input id="install-quantity-{{ $partId }}" class="input-box" type="number" name="quantity" min="1" max="{{ $installLimit }}" value="{{ $installLimit }}" required>
                                                    </div>
                                                    <button type="submit" class="btn btn-q">Install Part</button>
                                                </form>
                                            @elseif($canInstallParts && $remaining > 0)
                                                <p class="hint m-0 text-xs">No stock available to install.</p>
                                            @endif
                                            @if($installed)
                                                <details class="mt-2 text-xs no-print">
                                                    <summary class="lk w-fit cursor-pointer">Return unused stock</summary>
                                                    <form action="{{ route('repairs.parts.remove', [$ticket, $installed]) }}" method="POST" class="mt-2">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-q">Return {{ $installed->quantity }} to stock</button>
                                                    </form>
                                                </details>
                                            @endif
                                        </td>
                                    </tr>
                                @endif
                            </tbody>
                        @endforeach
                    </table>
                </div>
                @if($stage === \App\Models\RepairTicket::STATUS_ASSIGNED && $canWork)
                    <p class="hint m-0 text-xs">Start the repair to record parts installed.</p>
                @endif
            @elseif(! $hasReplacementWork)
                <p class="hint m-0 text-sm">Labor only. No replacement parts on the approved estimate.</p>
            @elseif(blank($approvedEstimate?->parts_summary))
                <p class="hint m-0 text-sm">No itemized replacement parts.</p>
            @endif

            @if($canAdjustStock && $hasReplacementWork)
                <div class="flex flex-wrap gap-2 no-print">
                    @if($canInstallParts)
                        <button type="button" class="btn btn-q" @click="addPartOpen = !addPartOpen; damagedOpen = false" aria-controls="progress-add-part" :aria-expanded="addPartOpen">
                            Change or Add Part
                        </button>
                    @endif
                    <button type="button" class="btn btn-q" @click="damagedOpen = !damagedOpen; addPartOpen = false" aria-controls="progress-report-damage" :aria-expanded="damagedOpen">Report Damage</button>
                </div>
            @endif
            {{-- EXISTING INVENTORY ADJUSTMENTS --}}
            {{-- ADD PART FORM --}}
            @if($canInstallParts && $hasReplacementWork)
                <form id="progress-add-part" x-show="addPartOpen" x-cloak
                      x-data="{ verifyFit: false }"
                      action="{{ route('repairs.parts.attach', $ticket) }}" method="POST"
                      class="flex flex-col gap-3 border-t border-[var(--border-row)] pt-3 no-print">
                    @csrf
                    <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                    <input type="hidden" name="approved_estimate_id" value="{{ $approvedEstimate?->id }}">
                    <x-part-usage-purpose prefix="ap" />
                    <div class="flex flex-wrap gap-3 items-end">
                        <div class="fld flex-[1_1_240px]">
                            <label for="ap-id">Inventory part</label>
                            <select id="ap-id" name="part_id" class="input-box" required
                                    @change="verifyFit = $event.target.selectedOptions[0]?.dataset.verifyFit === '1'; $refs.additionalFit.checked = false">
                                <option value="">Choose a part</option>
                                @foreach($availableParts as $ap)
                                    <option value="{{ $ap->id }}" @disabled($ap->stock_quantity <= 0)
                                        data-verify-fit="{{ $ap->matchesDeviceModel($ticket->device?->brand_model) ? '0' : '1' }}">
                                        [{{ $ap->category }}] {{ $ap->name }} ({{ $ap->code }}) — ₱{{ number_format((float) $ap->unit_price, 2) }} · {{ $ap->stock_quantity }} left
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="fld w-24">
                            <label for="ap-q">Qty</label>
                            <input id="ap-q" name="quantity" type="number" min="1" max="50" value="1" class="input-box" required>
                        </div>
                    </div>
                    <label x-show="verifyFit" x-cloak class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="compatibility_confirmed" value="1" x-ref="additionalFit" :required="verifyFit" :disabled="!verifyFit">
                        I verified that this part fits the device
                    </label>
                    <button type="submit" class="btn btn-q self-start">Install Part</button>
                </form>

            @endif
            @if($canAdjustStock && $hasReplacementWork)
                <form id="progress-report-damage" x-show="damagedOpen" x-cloak action="{{ route('repairs.parts.damaged', $ticket) }}" method="POST"
                      class="flex flex-wrap items-end gap-3 border-t border-[var(--border-row)] pt-3 no-print">
                    @csrf
                    <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
                    <div class="fld flex-[1_1_220px]">
                        <label for="dp-id">Damaged / DOA part</label>
                        <select id="dp-id" name="part_id" class="input-box" required>
                            @foreach($availableParts as $ap)
                                <option value="{{ $ap->id }}" {{ $ap->stock_quantity <= 0 ? 'disabled' : '' }}>
                                    [{{ $ap->category }}] {{ $ap->name }} ({{ $ap->code }}) · {{ $ap->stock_quantity }} left
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="fld w-20">
                        <label for="dp-q">Qty</label>
                        <input id="dp-q" name="quantity" type="number" min="1" max="50" value="1" class="input-box" required>
                    </div>
                    <div class="fld flex-[1_1_200px]">
                        <label for="dp-reason">Damage reason</label>
                        <input id="dp-reason" name="reason" type="text" class="input-box" placeholder="e.g. DOA screen / cracked flex" required>
                    </div>
                    <button type="submit" class="btn btn-q text-xs text-[var(--status-danger-fg)]">Record damaged</button>
                </form>
            @endif
        </section>

        @if($canInstallParts || $activities->isNotEmpty())
            <section aria-labelledby="progress-notes-heading" class="border-t border-[var(--border-row)] pt-3">
                <h3 id="progress-notes-heading" class="hd m-0 text-base">Repair notes</h3>
                @if($canInstallParts)
                    <form action="{{ route('repairs.notes.store', $ticket) }}" method="POST" class="mt-2 flex flex-wrap items-end gap-2 no-print">
                        @csrf
                        <div class="fld min-w-0 flex-1 basis-56">
                            <label for="progress-note" class="sr-only">New repair note</label>
                            <textarea id="progress-note" name="note" class="input-box" rows="2" maxlength="1000" placeholder="Record repair activity or additional findings…" required>{{ old('note') }}</textarea>
                            @error('note')
                                @unless(filled(old('status')))
                                    <p role="alert" class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $message }}</p>
                                @endunless
                            @enderror
                        </div>
                        <button type="submit" class="btn btn-q">Save note</button>
                    </form>
                @endif
                @if($activities->isNotEmpty())
                    <details class="mt-2 text-sm">
                        <summary class="lk w-fit cursor-pointer">Saved repair notes ({{ $activities->count() }})</summary>
                        <ul role="list" class="m-0 mt-2 list-none space-y-2 p-0">
                            @foreach($activities as $entry)
                                <li>
                                    <p class="m-0 wrap-anywhere">{{ Str::after($entry->event_text, 'Note: ') }}</p>
                                    <p class="hint m-0 text-xs">{{ $entry->actor_name }} · {{ $entry->created_at?->format('M j, Y g:i a') }}</p>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>
        @endif
    </div>
    <section aria-labelledby="progress-cost" class="rounded-md border border-[var(--border-row)] p-3 sm:p-4">
        <h3 id="progress-cost" class="hd m-0 text-base">Repair cost</h3>
        @if($approvedEstimate)
            <dl class="m-0 mt-3 grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-2 text-sm">
                <dt class="hint">Replacement parts</dt>
                <dd class="m-0 text-right tabular-nums">₱{{ number_format((float) $approvedEstimate->parts_cost, 2) }}</dd>
                <dt class="hint">Labor fee</dt>
                <dd class="m-0 text-right tabular-nums">₱{{ number_format((float) $approvedEstimate->labor_cost, 2) }}</dd>
                @if((float) $approvedEstimate->service_fee > 0)
                    <dt class="hint">Additional charges</dt>
                    <dd class="m-0 text-right tabular-nums">₱{{ number_format((float) $approvedEstimate->service_fee, 2) }}</dd>
                @endif
                @if((float) $approvedEstimate->discount > 0)
                    <dt class="hint">Discount</dt>
                    <dd class="m-0 text-right tabular-nums">−₱{{ number_format((float) $approvedEstimate->discount, 2) }}</dd>
                @endif
                <div class="col-span-full mt-1 border-t border-[var(--border-row)] pt-3">
                    <dt class="hint text-xs">Approved total</dt>
                    <dd class="hd m-0 mt-1 text-xl tabular-nums">₱{{ number_format((float) $approvedEstimate->estimated_total, 2) }}</dd>
                </div>
            </dl>
        @else
            <p class="hint m-0 mt-2 text-sm">The approved estimate will appear here.</p>
        @endif
    </section>
</div>

@if(! $isTesting && ($ticket->work_performed || $ticket->completion_summary || $ticket->quality_checked_at))
    <section aria-labelledby="progress-results" class="border-t border-[var(--border-row)] pt-3">
        <h3 id="progress-results" class="hd m-0 text-base">Completed repair</h3>
        @if($ticket->work_performed || $ticket->completion_summary)
            <p class="m-0 mt-2 whitespace-pre-line text-sm wrap-anywhere">{{ $ticket->work_performed ?: $ticket->completion_summary }}</p>
        @endif
        @if($ticket->completion_notes)
            <p class="hint m-0 mt-2 whitespace-pre-line text-sm wrap-anywhere">{{ $ticket->completion_notes }}</p>
        @endif
        @if($ticket->quality_checked_at)
            <p class="m-0 mt-2 text-sm text-[var(--status-success-fg)]">Quality check passed <time datetime="{{ $ticket->quality_checked_at->toAtomString() }}">{{ $ticket->quality_checked_at->format('M j, Y · g:i A') }}</time>.</p>
        @endif
    </section>
@endif

@if($errors->has('status') && ! $isTesting)
    <p role="alert" class="m-0 text-sm text-[var(--status-danger-fg)]">{{ $errors->first('status') }}</p>
@endif

@if($canInstallParts || $canClaimTicket || $canManageAssignment || ($canWork && ($starting || $resuming)) || $showCounterRelease || $canMarkUnrepairable || $canCorrectCompletion || $canWaitForParts)
    <footer class="flex flex-wrap items-center justify-between gap-2.5 border-t border-[var(--border-row)] pt-3 no-print">
        <div class="flex flex-wrap items-center gap-2">
            @if($canWaitForParts || $canMarkUnrepairable || $canCorrectCompletion)
                <details class="text-sm">
                    <summary class="lk w-fit cursor-pointer">Other repair options</summary>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @if($canWaitForParts)
                            <button type="button" class="btn btn-q" @click="altStatusModal = @js(\App\Models\RepairTicket::STATUS_AWAITING_PARTS)">Waiting for Parts</button>
                        @endif
                        @if($canMarkUnrepairable)
                            <button type="button" class="btn btn-q" @click="altStatusModal = @js(\App\Models\RepairTicket::STATUS_UNREPAIRABLE)">Mark unrepairable</button>
                        @endif
                        @if($canCorrectCompletion)
                            <button type="button" class="btn btn-q" @click="altStatusModal = @js(\App\Models\RepairTicket::STATUS_IN_PROGRESS)">Return to Repair</button>
                        @endif
                    </div>
                </details>
            @endif
            @if($canManageAssignment)
                <button type="button" class="btn btn-q" @click="assignModalOpen = true">
                    {{ $ticket->technician_id ? 'Reassign technician' : 'Assign technician' }}
                </button>
            @endif
            @if($canInstallParts && $hasUninstalledParts)
                <span id="progress-installation-pending" class="hint text-xs">Install all required parts to start testing.</span>
            @endif
        </div>
        <div class="ms-auto flex flex-wrap items-center justify-end gap-2">
            @if($canInstallParts)
                <button type="button" class="btn btn-q" @click="altStatusModal = @js(\App\Models\RepairTicket::STATUS_ON_HOLD)">Put on Hold</button>
                <form action="{{ route('repairs.status', $ticket) }}" method="POST">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_QUALITY_CHECK }}">
                    <input type="hidden" name="workspace_tab" value="repair">
                    <button type="submit" class="btn btn-p disabled:cursor-not-allowed disabled:opacity-60" @disabled($hasUninstalledParts)
                            @if($hasUninstalledParts) aria-describedby="progress-installation-pending" @endif>Start Testing</button>
                </form>
            @elseif($canClaimTicket)
                <form action="{{ route('repairs.claim', $ticket) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-p">Claim Job</button>
                </form>
            @elseif($canWork && ($starting || $resuming))
                <form action="{{ route('repairs.status', $ticket) }}" method="POST">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_IN_PROGRESS }}">
                    <input type="hidden" name="workspace_tab" value="repair">
                    <button type="submit" class="btn btn-p">{{ $starting ? 'Start Repair' : 'Resume Repair' }}</button>
                </form>
            @elseif($showCounterRelease)
                <a href="{{ $ticket->invoice->counterActionUrl() }}" class="btn btn-q">
                    {{ $isPaid ? 'Release device at counter' : 'Collect payment & release device' }}
                </a>
            @endif
        </div>
    </footer>
@endif
