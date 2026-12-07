@extends('layouts.staff')
@section('title', $claim->claim_number.' — Warranty Claim')
@section('recent', $claim->claim_number)
@section('recent_note', $claim->customer?->name ?? '')
@section('crumb')
    <a href="{{ route('warranty.index') }}">Warranty Claims</a>
    <x-icon name="chevron-right" class="crumb-sep" />
    <span>{{ $claim->claim_number }}</span>
@endsection

@section('content')
@php
    $user = auth()->user();
    $ticket = $claim->repairTicket;
    $warranty = $claim->warranty;
    $originalRef = $ticket?->trackingReference() ?? '—';
    $originalRepairSummary = $ticket?->approvedQuotation?->recommended_repair
        ?: ($ticket?->work_performed ?: ($ticket?->completion_summary ?: ($ticket?->problem_description ?: 'Original repair')));
    $originalCost = (float) ($ticket?->invoice?->total_due ?? $ticket?->approved_amount ?? 0);
    $submissionDate = $claim->submitted_at ?? $claim->created_at;
    $canViewOriginalTicket = $ticket !== null && $user->can('view', $ticket);
@endphp

<main class="flex-1 min-w-0 w-full max-w-[880px] mx-auto px-4 sm:px-7 pt-5 pb-12 flex flex-col gap-5">

    {{-- TOP BAR --}}
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('warranty.index') }}" class="hint text-xs no-underline hover:underline inline-flex items-center gap-1 mb-1">
                ← Warranty Claims
            </a>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="hd text-[26px] sm:text-[30px] leading-[1.12] m-0">{{ $claim->claim_number }}</h1>
                <span class="{{ $claim->chipClass() }}">{{ $claim->status }}</span>
            </div>
            <p class="hint text-xs sm:text-sm mt-1 mb-0">
                Original repair:
                @if($canViewOriginalTicket)
                    <a href="{{ route('repairs.show', $ticket) }}" class="lk font-semibold">{{ $originalRef }}</a>
                @elseif($ticket?->repairOrder && $user->can('viewAny', \App\Models\Invoice::class))
                    <a href="{{ route('repair-orders.show', $ticket->repairOrder) }}" class="lk font-semibold">{{ $originalRef }}</a>
                @else
                    <span class="font-semibold">{{ $originalRef }}</span>
                @endif
                · {{ $claim->customer?->name ?? 'Customer' }}
                @if($claim->customer?->mobile) · {{ $claim->customer->mobile }} @endif
            </p>
        </div>
    </header>

    @if($errors->any())
        <ul role="alert" class="panel m-0 py-3 pl-9 text-sm text-[var(--status-danger-fg)]">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    {{-- ORIGINAL DEVICE, WARRANTY COVERAGE & COMPLAINT SUMMARY --}}
    <section class="panel p-5 flex flex-col gap-4" aria-label="Warranty claim summary">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="font-semibold text-base text-[var(--ink-primary)]">{{ $claim->deviceLabel() }}</div>
                <div class="hint text-xs mt-0.5">Previous repair: {{ $originalRepairSummary }}</div>
            </div>
            @if($warranty)
                <span class="{{ $claim->is_within_warranty ? 'chip rd' : 'chip dc' }}">
                    {{ $claim->is_within_warranty ? 'Active at submission' : 'Expired at submission' }}
                </span>
            @endif
        </div>

        <dl class="m-0 pt-3 border-t border-[var(--border-row)] grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 text-sm">
            <div class="flex items-baseline justify-between gap-3">
                <dt class="hint">Original repair cost</dt>
                <dd class="m-0 font-semibold tabular-nums">₱{{ number_format($originalCost, 2) }}</dd>
            </div>
            @if($warranty)
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="hint">Warranty period</dt>
                    <dd class="m-0 font-semibold tabular-nums">{{ $warranty->durationDays() }} {{ Str::plural('day', $warranty->durationDays()) }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="hint">Device released</dt>
                    <dd class="m-0 font-semibold tabular-nums">{{ $warranty->starts_at?->format('M j, Y') ?? '—' }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="hint">Warranty expiration</dt>
                    <dd class="m-0 font-semibold tabular-nums">{{ $warranty->expires_at?->format('M j, Y') ?? '—' }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="hint">Claim submitted</dt>
                    <dd class="m-0 font-semibold tabular-nums">{{ $submissionDate?->format('M j, Y') ?? '—' }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="hint">Remaining at submission</dt>
                    <dd class="m-0 font-semibold tabular-nums {{ $claim->is_within_warranty ? 'text-[var(--status-success-fg)]' : 'text-[var(--status-danger-fg)]' }}">
                        {{ $claim->is_within_warranty ? ($claim->remaining_days_at_submission === 0 ? 'Last day (0 days)' : $claim->remaining_days_at_submission.' '.Str::plural('day', $claim->remaining_days_at_submission)) : 'Expired ('.abs($claim->remaining_days_at_submission).'d past)' }}
                    </dd>
                </div>
            @endif
        </dl>

        <div class="pt-3 border-t border-[var(--border-row)] flex flex-col gap-2 text-sm">
            <div>
                <span class="hint text-xs block">Customer complaint</span>
                <p class="m-0 mt-0.5 font-medium">{{ $claim->issue_description }}</p>
            </div>
            @if($claim->physical_condition)
                <div class="pt-1">
                    <span class="hint text-xs block">Physical condition upon return</span>
                    <span class="text-xs">{{ $claim->physical_condition }}</span>
                </div>
            @endif
        </div>
    </section>

    {{-- ======================================================================= --}}
    {{-- MANAGER EXCEPTION / DISPUTE APPROVAL PANEL                              --}}
    {{-- ======================================================================= --}}
    @if($claim->status === \App\Models\WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL && $canManagerReview)
        <section class="panel p-5 flex flex-col gap-4 border-l-4 border-l-[#F5A623]"
                 x-data="{ decision: 'approved', submitting: false }"
                 aria-labelledby="manager-review-heading">
            <div>
                <h2 id="manager-review-heading" class="hd text-lg m-0">Manager Exception &amp; Dispute Review</h2>
                <p class="hint text-xs mt-1 mb-0">
                    @if($claim->is_expired_exception && $claim->inspected_at === null)
                        This claim was submitted after the {{ $warranty?->durationDays() ?? 7 }}-day warranty expired. Approving forwards it to the Technician for technical inspection.
                    @else
                        Escalated by {{ $claim->inspectedBy?->name ?? 'Technician' }} for manager warranty eligibility review.
                    @endif
                </p>
            </div>

            @if($claim->inspection_findings)
                <div class="p-3 rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-row)] text-sm">
                    <span class="hint text-xs block">Technician inspection findings</span>
                    <p class="m-0 mt-1">{{ $claim->inspection_findings }}</p>
                </div>
            @endif

            <form action="{{ route('warranty.claims.manager-decision', $claim) }}"
                  method="POST"
                  class="flex flex-col gap-3.5"
                  @submit="submitting = true">
                @csrf

                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="inline-flex items-center gap-2 cursor-pointer font-medium">
                        <input type="radio" name="decision" value="approved" x-model="decision">
                        <span>{{ $claim->inspected_at === null ? 'Approve expired exception (send to inspection)' : 'Approve warranty coverage' }}</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer font-medium">
                        <input type="radio" name="decision" value="rejected" x-model="decision">
                        <span>Reject claim</span>
                    </label>
                </div>

                <div class="fld" x-show="decision === 'approved'">
                    <label for="mgr-notes">Manager notes (optional)</label>
                    <textarea id="mgr-notes" name="manager_notes" rows="2" class="input-box" placeholder="Document the exception or approval reason…">{{ old('manager_notes') }}</textarea>
                </div>

                <div class="fld" x-show="decision === 'rejected'" x-cloak>
                    <label for="mgr-reject-reason">Rejection reason (required)</label>
                    <textarea id="mgr-reject-reason" name="rejection_reason" rows="2" class="input-box" :required="decision === 'rejected'" placeholder="Explain why the claim or expired exception is not approved…">{{ old('rejection_reason') }}</textarea>
                </div>

                <div>
                    <button type="submit" class="btn btn-p" :disabled="submitting" x-text="submitting ? 'Saving…' : (decision === 'approved' ? 'Approve & Continue' : 'Reject Warranty Claim')">
                        Approve &amp; Continue
                    </button>
                </div>
            </form>
        </section>
    @endif

    {{-- ======================================================================= --}}
    {{-- TECHNICIAN: PENDING INSPECTION -> START INSPECTION                      --}}
    {{-- ======================================================================= --}}
    @if($claim->status === \App\Models\WarrantyClaim::STATUS_PENDING_INSPECTION && $canInspect)
        <section class="panel p-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="hd text-base m-0">Ready for Technical Inspection</h2>
                <p class="hint text-xs mt-1 mb-0">Record when inspection starts, or enter completed findings below.</p>
            </div>
            <form action="{{ route('warranty.claims.start-inspection', $claim) }}" method="POST" class="m-0" x-data="{ submitting: false }" @submit="submitting = true">
                @csrf
                <button type="submit" class="btn btn-p" :disabled="submitting" x-text="submitting ? 'Starting…' : 'Start Technical Inspection'">Start Technical Inspection</button>
            </form>
        </section>
    @endif

    {{-- ======================================================================= --}}
    {{-- TECHNICIAN: UNDER INSPECTION -> FINDINGS & ELIGIBILITY DECISION         --}}
    {{-- ======================================================================= --}}
    @if(in_array($claim->status, [\App\Models\WarrantyClaim::STATUS_PENDING_INSPECTION, \App\Models\WarrantyClaim::STATUS_UNDER_INSPECTION], true) && $canInspect)
        <section class="panel p-5 flex flex-col gap-4"
                 x-data="{ eligibility: @js(old('eligibility_decision', \App\Models\WarrantyClaim::ELIGIBILITY_COVERED)), submitting: false }"
                 aria-labelledby="tech-inspection-heading">
            <h2 id="tech-inspection-heading" class="hd text-lg m-0">Technical inspection</h2>

            <form action="{{ route('warranty.claims.inspect', $claim) }}"
                  method="POST"
                  class="flex flex-col gap-4"
                  @submit="submitting = true">
                @csrf

                <div class="fld">
                    <label for="wc-findings">Inspection findings</label>
                    <textarea id="wc-findings"
                              name="inspection_findings"
                              rows="3"
                              class="input-box"
                              required
                              placeholder="Describe the cause of the device problem…">{{ old('inspection_findings', $claim->inspection_findings) }}</textarea>
                </div>

                <fieldset class="m-0 p-0 border-0 flex flex-col gap-2">
                    <legend class="hint text-xs mb-1">Warranty eligibility</legend>
                    <label class="flex items-center gap-2.5 text-sm cursor-pointer">
                        <input type="radio" name="eligibility_decision" value="{{ \App\Models\WarrantyClaim::ELIGIBILITY_COVERED }}" x-model="eligibility">
                        <span>Covered by warranty</span>
                    </label>
                    <label class="flex items-center gap-2.5 text-sm cursor-pointer">
                        <input type="radio" name="eligibility_decision" value="{{ \App\Models\WarrantyClaim::ELIGIBILITY_NOT_COVERED }}" x-model="eligibility">
                        <span>Not covered by warranty</span>
                    </label>
                    <label class="flex items-center gap-2.5 text-sm cursor-pointer">
                        <input type="radio" name="eligibility_decision" value="{{ \App\Models\WarrantyClaim::ELIGIBILITY_MANAGER_REVIEW }}" x-model="eligibility">
                        <span>Requires manager review</span>
                    </label>
                </fieldset>

                <div class="fld" x-show="eligibility === 'not_covered'" x-cloak>
                    <label for="wc-rejection-reason">Rejection reason (required)</label>
                    <textarea id="wc-rejection-reason"
                              name="rejection_reason"
                              rows="2"
                              class="input-box"
                              :required="eligibility === 'not_covered'"
                              placeholder="e.g. Physical impact crack / liquid damage / unrelated component failure…">{{ old('rejection_reason') }}</textarea>
                </div>

                @if($claim->canStartRepairFromInspection($user))
                    <div x-show="eligibility === 'covered'" class="p-3.5 rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-row)] text-xs">
                        <label class="flex items-center gap-2 font-semibold">
                            <input type="checkbox" name="begin_repair" value="1" @checked(old('begin_repair'))>
                            Start covered repair now
                        </label>
                        <p class="hint m-0 mt-0.5">Proceed with covered repair work without charging the customer for covered parts and labor.</p>
                    </div>
                @endif

                <button type="submit"
                        class="btn btn-p w-full justify-center"
                        :disabled="submitting"
                        x-text="submitting ? 'Submitting…' : (eligibility === 'covered' ? 'Approve warranty repair' : (eligibility === 'not_covered' ? 'Reject warranty claim' : 'Forward for manager review'))">
                    Approve warranty repair
                </button>
            </form>
        </section>
    @endif

    {{-- ======================================================================= --}}
    {{-- TECHNICIAN: APPROVED -> START REPAIR                                    --}}
    {{-- ======================================================================= --}}
    @if($claim->status === \App\Models\WarrantyClaim::STATUS_APPROVED && $canInspect)
        <section class="panel p-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="hd text-base m-0">Warranty Repair Approved</h2>
                <p class="hint text-xs mt-1 mb-0">Start repair work. Parts will only be deducted from inventory when actually consumed.</p>
            </div>
            <form action="{{ route('warranty.claims.start-repair', $claim) }}" method="POST" class="m-0" x-data="{ submitting: false }" @submit="submitting = true">
                @csrf
                <button type="submit" class="btn btn-p" :disabled="submitting" x-text="submitting ? 'Starting…' : 'Start Warranty Repair'">Start Warranty Repair</button>
            </form>
        </section>
    @endif

    {{-- ======================================================================= --}}
    {{-- TECHNICIAN: IN PROGRESS -> REPLACEMENT PARTS & QUALITY CHECKING         --}}
    {{-- ======================================================================= --}}
    @if($claim->status === \App\Models\WarrantyClaim::STATUS_IN_PROGRESS && $canInspect)
        {{-- REPLACEMENT PARTS (ONLY DEDUCTED WHEN CONSUMED, ₱0.00 TO CUSTOMER) --}}
        <section class="panel p-5 flex flex-col gap-3.5" aria-labelledby="wc-parts-heading">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h2 id="wc-parts-heading" class="hd text-base m-0">Replacement parts used</h2>
                    <p class="hint text-xs mt-0.5 mb-0">Optional — deduct stock only when a replacement part is actually installed. Covered parts are ₱0.00 to the customer.</p>
                </div>
            </div>

            @if($claim->partsUsed->isNotEmpty())
                <ul class="m-0 p-0 list-none divide-y divide-[var(--border-row)] text-sm">
                    @foreach($claim->partsUsed as $usedPart)
                        <li class="py-2 flex items-center justify-between gap-3">
                            <div>
                                <span class="font-semibold">{{ $usedPart->part_name }}</span>
                                <span class="hint text-xs ml-1">x{{ $usedPart->quantity }} · Covered (₱0.00)</span>
                            </div>
                            <form action="{{ route('warranty.claims.parts.remove', [$claim, $usedPart]) }}" method="POST" class="m-0">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="sb">Return unused</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif

            <form action="{{ route('warranty.claims.parts.attach', $claim) }}"
                  method="POST"
                  class="flex flex-wrap items-end gap-2.5 pt-2 border-t border-[var(--border-row)]"
                  x-data="{ submitting: false }"
                  @submit="submitting = true">
                @csrf
                <input type="hidden" name="operation_key" value="{{ $partOperationKey }}">
                <div class="fld flex-1 min-w-[220px]">
                    <label for="wc-part-id">Consume part from inventory</label>
                    <select id="wc-part-id" name="part_id" class="input-box" required>
                        <option value="">Select available replacement part…</option>
                        @foreach($availableParts as $p)
                            <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->code }} · {{ $p->stock_quantity }} in stock)</option>
                        @endforeach
                    </select>
                </div>
                <div class="fld w-24">
                    <label for="wc-part-qty">Qty</label>
                    <input id="wc-part-qty" name="quantity" type="number" min="1" max="20" value="1" class="input-box" required>
                </div>
                <button type="submit" class="btn btn-q" :disabled="submitting" x-text="submitting ? 'Adding…' : 'Use part'">Use part</button>
            </form>
        </section>

        {{-- WORK PERFORMED & QUALITY CHECKING --}}
        <section class="panel p-5 flex flex-col gap-4"
                 x-data="{ qcPassed: '1', submitting: false }"
                 aria-labelledby="wc-qc-heading">
            <div>
                <h2 id="wc-qc-heading" class="hd text-base m-0">Repair completion &amp; quality checking</h2>
                <p class="hint text-xs mt-0.5 mb-0">Passing quality checking automatically forwards the device to the Cashier's Ready for Pickup queue.</p>
            </div>

            <form action="{{ route('warranty.claims.quality-check', $claim) }}"
                  method="POST"
                  class="flex flex-col gap-3.5"
                  @submit="submitting = true">
                @csrf

                <div class="fld">
                    <label for="wc-work-performed">Warranty work performed</label>
                    <textarea id="wc-work-performed"
                              name="work_performed"
                              rows="3"
                              class="input-box"
                              required
                              placeholder="Describe the warranty repair performed…">{{ old('work_performed', $claim->work_performed) }}</textarea>
                </div>

                <fieldset class="m-0 p-0 border-0 flex flex-wrap gap-4 text-sm">
                    <legend class="hint text-xs mb-1">Quality checking result</legend>
                    <label class="inline-flex items-center gap-2 cursor-pointer font-medium">
                        <input type="radio" name="qc_passed" value="1" x-model="qcPassed">
                        <span>Passed — Mark Ready for Pickup</span>
                    </label>
                    <label class="inline-flex items-center gap-2 cursor-pointer font-medium">
                        <input type="radio" name="qc_passed" value="0" x-model="qcPassed">
                        <span>Failed — Keep In Progress</span>
                    </label>
                </fieldset>

                <div class="fld">
                    <label for="wc-qc-notes" x-text="qcPassed === '0' ? 'Failure notes (required)' : 'Quality checking notes (optional)'">Quality checking notes (optional)</label>
                    <textarea id="wc-qc-notes"
                              name="qc_notes"
                              rows="2"
                              class="input-box"
                              :required="qcPassed === '0'"
                              placeholder="Touch, display, charging, audio, and original problem verified…">{{ old('qc_notes', $claim->qc_notes) }}</textarea>
                </div>

                <div>
                    <button type="submit"
                            class="btn btn-p w-full justify-center"
                            :disabled="submitting"
                            x-text="submitting ? 'Saving…' : (qcPassed === '1' ? 'Pass Quality Check & Mark Ready for Pickup' : 'Log Failed QC & Return to In Progress')">
                        Pass Quality Check &amp; Mark Ready for Pickup
                    </button>
                </div>
            </form>
        </section>
    @endif

    {{-- ======================================================================= --}}
    {{-- CASHIER: RELEASE WARRANTY DEVICE & CLOSE CLAIM (READY OR REJECTED)      --}}
    {{-- ======================================================================= --}}
    @if($claim->isReadyForRelease() && $canRelease)
        <section class="panel p-5 flex flex-col gap-4"
                 x-data="{
                     c1: false,
                     c2: false,
                     c3: false,
                     submitting: false,
                     get allChecked() { return this.c1 && this.c2 && this.c3; }
                 }"
                 aria-labelledby="release-warranty-heading">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 id="release-warranty-heading" class="hd text-lg m-0">Release Warranty Device</h2>
                    <p class="hint text-xs mt-0.5 mb-0">{{ $claim->claim_number }} · Original repair {{ $originalRef }}</p>
                </div>
                <span class="{{ $claim->chipClass() }}">{{ $claim->status }}</span>
            </div>

            <dl class="m-0 pt-3 border-t border-[var(--border-row)] flex flex-col gap-2 text-sm">
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="hint">Device</dt>
                    <dd class="m-0 font-semibold">{{ $claim->deviceLabel() }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="hint">Assigned technician</dt>
                    <dd class="m-0 font-medium">{{ $claim->assignedTechnician?->name ?? $claim->inspectedBy?->name ?? '—' }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="hint">Warranty decision</dt>
                    <dd class="m-0 font-semibold">{{ $claim->decisionLabel() }}</dd>
                </div>
                <div class="flex items-baseline justify-between gap-3">
                    <dt class="hint">Quality checking</dt>
                    <dd class="m-0 font-semibold {{ $claim->qc_passed ? 'text-[var(--status-success-fg)]' : 'hint' }}">
                        {{ $claim->status === \App\Models\WarrantyClaim::STATUS_REJECTED ? 'Not applicable (Returned unrepaired)' : ($claim->qc_passed ? 'Passed' : 'Pending') }}
                    </dd>
                </div>
            </dl>

            @if($claim->rejection_reason)
                <div class="p-3 rounded-lg bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] text-xs">
                    <div class="font-semibold">Rejection reason</div>
                    <p class="m-0 mt-0.5">{{ $claim->rejection_reason }}</p>
                </div>
            @endif

            <div class="pt-3 border-t border-[var(--border-row)] flex items-baseline justify-between gap-3">
                <div>
                    <div class="font-semibold text-sm">Amount due</div>
                    <p class="hint text-xs m-0 mt-0.5">
                        {{ $claim->status === \App\Models\WarrantyClaim::STATUS_REJECTED ? 'No charge to return device unrepaired.' : 'Covered by the original repair warranty.' }}
                    </p>
                </div>
                <span class="hd text-2xl tabular-nums">₱{{ number_format((float) $claim->amount_due, 2) }}</span>
            </div>

            <form action="{{ route('warranty.claims.release', $claim) }}"
                  method="POST"
                  class="pt-3 border-t border-[var(--border-row)] flex flex-col gap-3.5"
                  @submit="submitting = true">
                @csrf

                <div class="fld">
                    <label for="wc-released-to">Recipient name</label>
                    <input id="wc-released-to"
                           name="released_to_name"
                           type="text"
                           class="input-box"
                           value="{{ old('released_to_name', $claim->customer?->name) }}"
                           required>
                </div>

                <fieldset class="m-0 p-0 border-0 flex flex-col gap-2 text-sm">
                    <legend class="font-semibold text-xs mb-1">Release confirmation</legend>
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="identity_verified" value="1" x-model="c1" required>
                        <span>Customer identity verified</span>
                    </label>
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="accessories_returned" value="1" x-model="c2" required>
                        <span>Device inspected and returned to customer</span>
                    </label>
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="customer_acknowledged" value="1" x-model="c3" required>
                        <span>Customer acknowledges receipt</span>
                    </label>
                </fieldset>

                <button type="submit"
                        class="btn btn-p w-full justify-center"
                        :disabled="submitting || !allChecked"
                        x-text="submitting ? 'Releasing…' : 'Release Device & Close Claim'">
                    Release Device &amp; Close Claim
                </button>
            </form>
        </section>

        {{-- REJECTED CLAIM OPTION: CREATE NEW PAID REPAIR ORDER --}}
        @if($claim->status === \App\Models\WarrantyClaim::STATUS_REJECTED)
            <section class="panel p-5 flex flex-col gap-3"
                     x-data="{ approvedPaid: false, submitting: false }"
                     aria-labelledby="convert-paid-heading">
                <div>
                    <h2 id="convert-paid-heading" class="hd text-base m-0">Or proceed with a new paid repair</h2>
                    <p class="hint text-xs mt-0.5 mb-0">If the customer wants to repair this device under a new paid quotation instead of taking it back unrepaired, create a new repair order below.</p>
                </div>
                <form action="{{ route('warranty.claims.convert-paid', $claim) }}"
                      method="POST"
                      class="flex flex-col gap-3"
                      @submit="submitting = true">
                    @csrf
                    <div class="fld">
                        <label for="wc-paid-notes">Customer request note (optional)</label>
                        <input id="wc-paid-notes" name="notes" type="text" class="input-box" placeholder="e.g. Customer requested paid LCD replacement estimate">
                    </div>
                    <label class="flex items-center gap-2.5 text-sm cursor-pointer">
                        <input type="checkbox" name="customer_approved_paid_repair" value="1" x-model="approvedPaid" required>
                        <span>Customer agreed to proceed with a new paid repair quotation</span>
                    </label>
                    <div>
                        <button type="submit" class="btn btn-q" :disabled="submitting || !approvedPaid" x-text="submitting ? 'Creating…' : 'Create New Paid Repair Order'">
                            Create New Paid Repair Order
                        </button>
                    </div>
                </form>
            </section>
        @endif
    @endif

    {{-- READ-ONLY STATUS CONTEXT FOR ROLES WAITING ON ANOTHER STAGE --}}
    @if(! $claim->isClosed()
        && ! ($claim->status === \App\Models\WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL && $canManagerReview)
        && ! ($claim->isReadyForRelease() && $canRelease)
        && ! (in_array($claim->status, [\App\Models\WarrantyClaim::STATUS_PENDING_INSPECTION, \App\Models\WarrantyClaim::STATUS_UNDER_INSPECTION, \App\Models\WarrantyClaim::STATUS_APPROVED, \App\Models\WarrantyClaim::STATUS_IN_PROGRESS], true) && $canInspect))
        <section class="panel px-5 py-4 text-sm">
            <div class="font-semibold">Current stage: {{ $claim->status }}</div>
            <p class="hint text-xs m-0 mt-1">
                @if($claim->status === \App\Models\WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL)
                    Waiting for Shop Manager approval on this warranty exception or dispute.
                @elseif($claim->isReadyForRelease())
                    Ready at Counter for Cashier release and claim closure.
                @else
                    Handled by Technician in the warranty repair queue.
                @endif
            </p>
        </section>
    @endif

    {{-- TECHNICAL & RESOLUTION DETAILS (WHEN RECORDED) --}}
    @if($claim->inspection_findings || $claim->work_performed || $claim->manager_notes || $claim->isClosed())
        <section class="panel p-5 flex flex-col gap-3 text-sm" aria-label="Technical and closure details">
            <h2 class="hd text-base m-0">Repair &amp; Resolution Summary</h2>
            @if($claim->inspection_findings)
                <div>
                    <span class="hint text-xs block">Technical findings ({{ $claim->inspectedBy?->name ?? 'Technician' }})</span>
                    <p class="m-0 mt-0.5">{{ $claim->inspection_findings }}</p>
                </div>
            @endif
            @if($claim->manager_notes)
                <div>
                    <span class="hint text-xs block">Manager review ({{ $claim->managerDecidedBy?->name ?? 'Manager' }})</span>
                    <p class="m-0 mt-0.5">{{ $claim->manager_notes }}</p>
                </div>
            @endif
            @if($claim->work_performed)
                <div>
                    <span class="hint text-xs block">Warranty work performed</span>
                    <p class="m-0 mt-0.5">{{ $claim->work_performed }}</p>
                </div>
            @endif
            @if($claim->partsUsed->isNotEmpty())
                <div>
                    <span class="hint text-xs block">Covered replacement parts consumed (₱0.00 customer charge)</span>
                    <ul class="m-0 mt-1 pl-5 text-xs">
                        @foreach($claim->partsUsed as $up)
                            <li>{{ $up->part_name }} (x{{ $up->quantity }})</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if($claim->qc_checked_at)
                <div>
                    <span class="hint text-xs block">Quality checking ({{ $claim->qcCheckedBy?->name ?? 'Technician' }} · {{ $claim->qc_checked_at->format('M j, Y g:i a') }})</span>
                    <p class="m-0 mt-0.5">
                        <strong class="{{ $claim->qc_passed ? 'text-[var(--status-success-fg)]' : 'text-[var(--status-danger-fg)]' }}">{{ $claim->qc_passed ? 'Passed' : 'Failed' }}</strong>
                        @if($claim->qc_notes) — {{ $claim->qc_notes }} @endif
                    </p>
                </div>
            @endif
            @if($claim->convertedRepairOrder)
                <div class="p-3 rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-row)] text-xs flex flex-wrap items-center justify-between gap-2">
                    <span>Converted to paid repair order <strong>{{ $claim->convertedRepairOrder->reference_number }}</strong>.</span>
                    @if($claim->convertedRepairTicket && $user->can('view', $claim->convertedRepairTicket))
                        <a href="{{ route('repairs.show', $claim->convertedRepairTicket) }}" class="lk font-semibold">Open paid repair</a>
                    @elseif($user->can('viewAny', \App\Models\Invoice::class))
                        <a href="{{ route('repair-orders.show', $claim->convertedRepairOrder) }}" class="lk font-semibold">View repair order</a>
                    @endif
                </div>
            @endif
            @if($claim->released_at)
                <div class="pt-2 border-t border-[var(--border-row)] text-xs hint">
                    Released to <strong class="text-[var(--ink-primary)]">{{ $claim->released_to_name }}</strong>
                    by {{ $claim->releasedBy?->name ?? 'Cashier' }}
                    on {{ $claim->released_at->format('M j, Y g:i a') }}.
                    Original warranty expiration ({{ $warranty?->expires_at?->format('M j, Y') ?? '—' }}) was not extended.
                </div>
            @endif
        </section>
    @endif

    {{-- CLAIM ACTIVITY LOG --}}
    @if($claim->logs->isNotEmpty())
        <details class="panel px-5 py-3.5">
            <summary class="cursor-pointer text-sm font-semibold">Warranty claim history ({{ $claim->logs->count() }})</summary>
            <ul class="m-0 mt-3 p-0 list-none divide-y divide-[var(--border-row)] text-xs">
                @foreach($claim->logs as $log)
                    <li class="py-2">
                        <div>{{ $log->event_text }}</div>
                        <span class="hint block mt-0.5">{{ $log->actor_name }} · {{ $log->created_at?->format('M j, Y g:i a') }}</span>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
</main>
@endsection
