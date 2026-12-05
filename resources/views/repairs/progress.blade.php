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
    $canManageAssignment = $canAssignTechnician && $ticket->hasApprovedQuotation() && ! $ticket->hasPendingRevision() && ! $isPaid && ! $ticket->isFixed();
    $starting = $stage === \App\Models\RepairTicket::STATUS_ASSIGNED;
    $resuming = $stage === \App\Models\RepairTicket::STATUS_ON_HOLD;
    $activities = $ticket->logs->filter(fn ($entry) => str_starts_with($entry->event_text, 'Note: '));
    $canFinishRepair = $canInstallParts || ($canWork && $stage === \App\Models\RepairTicket::STATUS_QUALITY_CHECK);
    $showCounterRelease = $ticket->isReadyForPickup() && $ticket->invoice && $canViewInvoice;
    $canMarkUnrepairable = $canEdit && ! $ticket->hasApprovedQuotation() && $ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_UNREPAIRABLE);
    $canCorrectCompletion = $ticket->isReadyForPickup() && $canWork && $ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_IN_PROGRESS);
    $showActivities = $ticket->work_performed || $ticket->completion_summary || $ticket->quality_checked_at || $activities->isNotEmpty()
        || $canFinishRepair || $showCounterRelease || $canMarkUnrepairable || $canCorrectCompletion;
@endphp

<section aria-labelledby="progress-assignment" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] px-4 py-3.5">
    <div>
        <h3 id="progress-assignment" class="hd m-0 text-sm">Technician assignment</h3>
        <p class="m-0 mt-1 text-sm {{ $ticket->technician ? 'font-semibold' : 'hint' }}">
            {{ $ticket->technician?->name ?? 'No technician assigned yet.' }}
        </p>
        @if(! $ticket->hasApprovedQuotation() || $ticket->hasPendingRevision())
            @unless($ticket->isClosed())
                <p class="hint m-0 mt-1 text-xs">Work can begin after the customer approves the active estimate.</p>
            @endunless
        @endif
    </div>
    @if($canClaimTicket || $canManageAssignment || ($canWork && ($starting || $resuming)))
        <div class="flex flex-wrap items-center gap-2 no-print">
            @if($canClaimTicket)
                <form action="{{ route('repairs.claim', $ticket) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-p">Claim Job</button>
                </form>
            @elseif($canWork && ($starting || $resuming))
                <form action="{{ route('repairs.status', $ticket) }}" method="POST">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_IN_PROGRESS }}">
                    <button type="submit" class="btn btn-p">{{ $starting ? 'Start Repair' : 'Resume Repair' }}</button>
                </form>
            @endif
            @if($canManageAssignment)
                <button type="button" class="btn {{ $ticket->technician_id ? 'btn-q' : 'btn-p' }}" @click="assignModalOpen = true">
                    {{ $ticket->technician_id ? 'Reassign technician' : 'Assign technician' }}
                </button>
            @endif
        </div>
    @endif
</section>

<section aria-labelledby="progress-summary" class="grid gap-4 border-b border-[var(--border-row)] px-1 pb-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end">
    <div class="min-w-0">
        <h3 id="progress-summary" class="hd m-0 text-base">Repair summary</h3>
        <dl class="m-0 mt-3 grid gap-3 text-sm sm:grid-cols-2">
            <div>
                <dt class="hint text-xs">Identified problem</dt>
                <dd class="m-0 mt-1 font-medium wrap-anywhere">{{ $approvedEstimate?->identified_problem ?: ($ticket->findings ?: $ticket->problem_description) }}</dd>
            </div>
            <div>
                <dt class="hint text-xs">Recommended repair</dt>
                <dd class="m-0 mt-1 font-medium wrap-anywhere">{{ $approvedEstimate?->recommended_repair ?: ($ticket->recommended_repair ?: 'Pending diagnosis') }}</dd>
            </div>
        </dl>
    </div>
    <div class="flex flex-wrap items-end justify-between gap-x-4 gap-y-1 border-t border-[var(--border-row)] pt-3 lg:flex-col lg:items-end lg:border-0 lg:pt-0">
        @if($approvedEstimate)
            <div>
                <p class="hint m-0 text-xs">Approved repair amount</p>
                <p class="hd m-0 mt-0.5 text-xl tabular-nums">₱{{ number_format((float) $approvedEstimate->estimated_total, 2) }}</p>
            </div>
        @endif
        <p class="m-0 text-xs {{ $approvedEstimate && ! $pendingQuotation ? 'text-[var(--status-success-fg)]' : 'hint' }}">
            {{ $pendingQuotation ? ($approvedEstimate ? 'Revised estimate awaiting approval' : 'Awaiting customer approval') : ($approvedEstimate ? 'Customer approved' : ($displayQuotation?->isDeclined() ? 'Customer declined' : 'No approved estimate')) }}
        </p>
    </div>
</section>

<section aria-labelledby="progress-parts" class="flex min-w-0 flex-col gap-3 border-b border-[var(--border-row)] px-1 pb-4">
    <h3 id="progress-parts" class="hd m-0 text-base">Replacement parts</h3>
    @if($quotedParts->isEmpty() && filled($approvedEstimate?->parts_summary))
        <p class="hint m-0 text-sm">{{ $approvedEstimate->parts_summary }}</p>
    @endif
    @if($partIds->isNotEmpty())
        <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Replacement part quantities and prices">
            <table class="w-full min-w-[17rem] border-collapse text-left text-sm">
                <thead class="hint border-b border-[var(--border-row)] text-xs">
                    <tr>
                        <th scope="col" class="py-2 pr-2">Part name</th>
                        <th scope="col" class="px-1 py-2 text-center">Needed</th>
                        <th scope="col" class="px-1 py-2 text-right">Unit price</th>
                        <th scope="col" class="py-2 pl-2 text-right">Installed</th>
                    </tr>
                </thead>
                @foreach($partIds as $partId)
                    @php
                        $quoted = $quotedParts->get($partId);
                        $installed = $installedParts->get($partId);
                        $part = $inventoryParts->get($partId);
                        $name = $quoted['name'] ?? $installed?->part_name ?? $part?->name ?? 'Replacement part';
                        $required = (int) ($quoted['quantity'] ?? 0);
                        $remaining = max(0, $required - ($installed?->quantity ?? 0));
                        $installLimit = min($remaining, $part?->stock_quantity ?? 0);
                        $verifyFit = $part && ! $part->matchesDeviceModel($ticket->device?->brand_model);
                    @endphp
                    <tbody class="border-b border-[var(--border-row)] last:border-0">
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
                                            <button type="submit" class="btn btn-q">Record part installed</button>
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
                <button type="button" class="btn btn-q" @click="addPartOpen = !addPartOpen; damagedOpen = false" :aria-expanded="addPartOpen">
                    {{ $quotedParts->isEmpty() ? 'Record a part' : 'Additional or substitute part' }}
                </button>
            @endif
            <button type="button" class="btn btn-q" @click="damagedOpen = !damagedOpen; addPartOpen = false" :aria-expanded="damagedOpen">Report damaged part</button>
        </div>
    @endif
    {{-- EXISTING INVENTORY ADJUSTMENTS --}}
    {{-- ADD PART FORM --}}
    @if($canInstallParts && $hasReplacementWork)
        <form x-show="addPartOpen" x-cloak
              x-data="{ ticketScanCode: '', ticketScanMsg: '', verifyFit: false }"
              action="{{ route('repairs.parts.attach', $ticket) }}" method="POST"
              class="flex flex-col gap-3 border-t border-[var(--border-row)] pt-3 no-print">
            @csrf
            <input type="hidden" name="operation_key" value="{{ Str::uuid() }}">
            <input type="hidden" name="approved_estimate_id" value="{{ $approvedEstimate?->id }}">
            <div class="flex flex-wrap gap-2 items-end">
                <div class="fld flex-[1_1_220px]">
                    <label for="ticket-part-scan">Scan part barcode / SKU (optional)</label>
                    <input id="ticket-part-scan"
                           type="text"
                           x-model="ticketScanCode"
                           @keydown.enter.prevent="
                               if (!ticketScanCode.trim()) return;
                               fetch('{{ route('parts.scan') }}', {
                                   method: 'POST',
                                   headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                                   body: JSON.stringify({ code: ticketScanCode.trim(), mode: 'lookup' })
                               }).then(r => r.json()).then(d => {
                                   if (d.found && d.part) {
                                       const sel = document.getElementById('ap-id');
                                       if (sel) {
                                           sel.value = String(d.part.id);
                                           sel.dispatchEvent(new Event('change'));
                                       }
                                       ticketScanMsg = 'Matched: ' + d.part.name + ' (' + d.part.stock_quantity + ' in stock)';
                                       ticketScanCode = '';
                                   } else {
                                       ticketScanMsg = d.message || 'Part not found.';
                                   }
                               }).catch(() => { ticketScanMsg = 'Lookup failed.'; });
                           "
                           class="input-box font-mono text-xs"
                           placeholder="Scan barcode and press Enter">
                </div>
                <span x-show="ticketScanMsg" x-cloak class="text-xs font-medium text-[var(--status-success-fg)] pb-2" x-text="ticketScanMsg"></span>
            </div>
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
            <button type="submit" class="btn btn-q self-start">Record part installed</button>
        </form>
    
    @endif
    @if($canAdjustStock && $hasReplacementWork)
        <form x-show="damagedOpen" x-cloak action="{{ route('repairs.parts.damaged', $ticket) }}" method="POST"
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

<div @class(['grid gap-4', 'xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] xl:gap-5' => $showActivities])>
    <section aria-labelledby="progress-cost" @class(['px-1', 'border-b border-[var(--border-row)] pb-4 xl:border-b-0 xl:border-r xl:pb-0 xl:pr-5' => $showActivities])>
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
                <div class="col-span-full mt-1 flex items-baseline justify-between gap-2 border-t border-[var(--border-row)] pt-2.5 font-semibold">
                    <dt>Approved total</dt>
                    <dd class="m-0 tabular-nums">₱{{ number_format((float) $approvedEstimate->estimated_total, 2) }}</dd>
                </div>
            </dl>
        @else
            <p class="hint m-0 mt-2 text-sm">The approved estimate will appear here.</p>
        @endif
    </section>

    @if($showActivities)
        <section aria-labelledby="progress-activities" class="flex flex-col gap-3 px-1">
            <h3 id="progress-activities" class="hd m-0 text-base">Repair activities and quality check</h3>
            @if($ticket->work_performed || $ticket->completion_summary)
                <p class="m-0 whitespace-pre-line text-sm">{{ $ticket->work_performed ?: $ticket->completion_summary }}</p>
            @endif
            @if($ticket->quality_checked_at)
                <p class="m-0 text-sm text-[var(--status-success-fg)]">Quality check passed {{ $ticket->quality_checked_at->format('M j, Y g:i a') }}.</p>
            @endif
            @if($activities->isNotEmpty())
                <details class="text-sm">
                    <summary class="lk w-fit cursor-pointer">Bench notes ({{ $activities->count() }})</summary>
                    <ul class="m-0 mt-2 list-none space-y-2 p-0">
                        @foreach($activities as $entry)
                            <li>
                                <p class="m-0 wrap-anywhere">{{ Str::after($entry->event_text, 'Note: ') }}</p>
                                <p class="hint m-0 text-xs">{{ $entry->actor_name }} · {{ $entry->created_at?->format('M j, Y g:i a') }}</p>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
            @if($canInstallParts)
                <details class="no-print">
                    <summary class="lk w-fit cursor-pointer text-sm">Record repair activity</summary>
                    <form action="{{ route('repairs.notes.store', $ticket) }}" method="POST" class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="fld min-w-0 flex-1 basis-60">
                            <label for="progress-note">Internal bench note</label>
                            <textarea id="progress-note" name="note" class="input-box" rows="2" maxlength="1000" required>{{ old('note') }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-q">Save note</button>
                    </form>
                </details>
            @endif
            @if($canFinishRepair)
                <div class="flex flex-wrap items-center gap-2 no-print">
                    @if($stage === \App\Models\RepairTicket::STATUS_IN_PROGRESS)
                        <form action="{{ route('repairs.status', $ticket) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ \App\Models\RepairTicket::STATUS_QUALITY_CHECK }}">
                            <button type="submit" class="btn btn-p">Complete Repair</button>
                        </form>
                        <button type="button" class="btn btn-q" @click="altStatusModal = @js(\App\Models\RepairTicket::STATUS_ON_HOLD)">Put on Hold</button>
                    @else
                        <button type="button" class="btn btn-p" @click="completeModalOpen = true">Finish Quality Check</button>
                        <button type="button" class="btn btn-q" @click="altStatusModal = @js(\App\Models\RepairTicket::STATUS_IN_PROGRESS)">Return to Repair</button>
                    @endif
                </div>
                <details class="text-xs no-print">
                    <summary class="lk w-fit cursor-pointer">Other repair options</summary>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @if($ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_AWAITING_PARTS))
                            <button type="button" class="btn btn-q" @click="altStatusModal = @js(\App\Models\RepairTicket::STATUS_AWAITING_PARTS)">Waiting for parts</button>
                        @endif
                        @if($ticket->canTransitionTo(\App\Models\RepairTicket::STATUS_UNREPAIRABLE))
                            <button type="button" class="btn btn-q" @click="altStatusModal = @js(\App\Models\RepairTicket::STATUS_UNREPAIRABLE)">Mark unrepairable</button>
                        @endif
                    </div>
                </details>
            @elseif($showCounterRelease)
                <a href="{{ $ticket->invoice->counterActionUrl() }}" class="btn btn-q self-start no-print">
                    {{ $isPaid ? 'Release device at counter' : 'Collect payment & release device' }}
                </a>
            @elseif($canMarkUnrepairable)
                <button type="button" class="btn btn-q self-start no-print" @click="altStatusModal = @js(\App\Models\RepairTicket::STATUS_UNREPAIRABLE)">Mark unrepairable</button>
            @endif
            @if($canCorrectCompletion)
                <details class="text-xs no-print">
                    <summary class="lk w-fit cursor-pointer">Correct completion</summary>
                    <button type="button" class="btn btn-q mt-2" @click="altStatusModal = @js(\App\Models\RepairTicket::STATUS_IN_PROGRESS)">Return to Repair</button>
                </details>
            @endif
        </section>
    @endif
</div>
