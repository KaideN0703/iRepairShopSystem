@php
    $canSaveDiagnosis = $canManageQuotation && ! $isPaid;
    $questions = [
        'powers_on' => 'Does the device power on?',
        'sim_sd_removed' => 'SIM/SD card removed?',
        'backup_offered' => 'Backup offered to customer?',
    ];
    $inspectionOptions = \App\Models\RepairTicket::INSPECTION_OPTIONS;
    $inspectionResults = $ticket->deviceInspectionResults();
    $possibleIssues = blank($ticket->findings) ? $ticket->suggestedFaults() : [];
    $correctingIntake = old('intake_correction') && $errors->hasAny(['physical_condition', 'intake_color', 'intake_notes']);
@endphp

<div class="flex w-full min-w-0 flex-col gap-3">
    <section class="flex flex-col gap-3 rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-3 sm:p-4" aria-labelledby="intake-summary">
        <h3 id="intake-summary" class="hd m-0 text-sm">Device intake</h3>
        <dl class="m-0 text-sm">
            <dt class="hint text-xs">Customer-reported problem</dt>
            <dd class="m-0 mt-1 whitespace-pre-line font-medium wrap-anywhere">{{ $ticket->problem_description }}</dd>
        </dl>

        <dl class="m-0 grid grid-cols-2 gap-x-4 gap-y-3 border-t border-[var(--border-row)] pt-3 text-sm">
            <div>
                <dt class="hint text-xs">Physical condition</dt>
                <dd class="m-0 mt-0.5 wrap-anywhere">{{ $ticket->physical_condition ?: 'Not recorded' }}</dd>
            </div>
            <div>
                <dt class="hint text-xs">Color / Notes</dt>
                <dd class="m-0 mt-0.5 wrap-anywhere">{{ implode(' · ', array_filter([$ticket->intake_color, $ticket->intake_notes], 'filled')) ?: 'None' }}</dd>
            </div>
            <div>
                <dt class="hint text-xs">Previous repairs</dt>
                <dd class="m-0 mt-0.5">{{ $history?->answerLabel() ?? 'No recorded repairs' }}</dd>
            </div>
            <div>
                <dt class="hint text-xs">Date received</dt>
                <dd class="m-0 mt-0.5"><time datetime="{{ $ticket->created_at?->toDateString() }}">{{ $ticket->created_at?->format('M j, Y') }}</time></dd>
            </div>
        </dl>

        @if($history?->has_previous_repair === 'yes' || $otherDeviceTickets->isNotEmpty())
            <details class="border-t border-[var(--border-row)] pt-2 text-sm">
                <summary class="lk w-fit cursor-pointer">Previous repair details</summary>
                @if($history?->has_previous_repair === 'yes')
                    <dl class="m-0 mt-2 grid gap-2 sm:grid-cols-2">
                        <div><dt class="hint text-xs">Previous problem</dt><dd class="m-0">{{ $history->previous_problem ?: 'Not provided' }}</dd></div>
                        <div><dt class="hint text-xs">Previous repair</dt><dd class="m-0">{{ $history->previous_repair_performed ?: 'Not provided' }}</dd></div>
                        <div><dt class="hint text-xs">Date and provider</dt><dd class="m-0">{{ implode(' · ', array_filter([$history->previous_repair_date, $history->previous_repair_provider], 'filled')) ?: 'Not provided' }}</dd></div>
                        <div><dt class="hint text-xs">Related to current issue?</dt><dd class="m-0">{{ $history->sameProblemLabel() }}</dd></div>
                    </dl>
                    @if($history->additional_info)
                        <p class="m-0 mt-2">{{ $history->additional_info }}</p>
                    @endif
                @endif
                @if($otherDeviceTickets->isNotEmpty())
                    <ul class="m-0 mt-2 list-none divide-y divide-[var(--border-row)] p-0">
                        @foreach($otherDeviceTickets as $pastTicket)
                            <li class="flex flex-wrap justify-between gap-2 py-1.5">
                                <span>
                                    @can('view', $pastTicket)
                                        <a href="{{ route('repairs.show', $pastTicket) }}" class="lk">{{ $pastTicket->ticket_number }}</a>
                                    @else
                                        <span class="font-medium">{{ $pastTicket->ticket_number }}</span>
                                    @endcan
                                    <span class="hint">{{ $pastTicket->problem_description }}</span>
                                </span>
                                <span class="hint">{{ $pastTicket->staffStatusLabel() }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </details>
        @endif

        @if($canEdit && ! $isPaid)
            <details class="text-sm no-print" @if($correctingIntake) open @endif>
                <summary class="lk w-fit cursor-pointer">Correct intake details</summary>
                <form action="{{ route('repairs.details', $ticket) }}" method="POST" class="mt-3 flex flex-col gap-3">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="intake_correction" value="1">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="fld">
                            <label for="intake-correction-condition">Physical condition</label>
                            <textarea id="intake-correction-condition" name="physical_condition" class="input-box" rows="2" maxlength="2000">{{ old('physical_condition', $ticket->physical_condition) }}</textarea>
                            @error('physical_condition') <p class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $message }}</p> @enderror
                        </div>
                        <div class="fld">
                            <label for="intake-correction-color">Color</label>
                            <input id="intake-correction-color" name="intake_color" class="input-box" maxlength="80" value="{{ old('intake_color', $ticket->intake_color) }}">
                            @error('intake_color') <p class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div class="fld">
                        <label for="intake-correction-notes">Intake notes</label>
                        <textarea id="intake-correction-notes" name="intake_notes" class="input-box" rows="2" maxlength="2000">{{ old('intake_notes', $ticket->intake_notes) }}</textarea>
                        @error('intake_notes') <p class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="btn btn-q self-start">Save intake corrections</button>
                </form>
            </details>
        @endif
    </section>
    {{-- LEGACY MULTI-DEVICE TICKET SUB-DEVICE SELECTOR (ONE EDITABLE AT A TIME) --}}
    @if($ticket->ticketDevices->count() > 1)
        <div class="rounded-lg border border-[var(--border-row)] p-4 flex flex-col gap-3">
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <span class="font-semibold text-sm">Sub-devices on this legacy ticket ({{ $ticket->ticketDevices->count() }})</span>
                <span class="hint text-xs">Select a device to view its details</span>
            </div>
            <div class="flex flex-wrap gap-1.5">
                @foreach($ticket->ticketDevices as $tDev)
                    <button type="button"
                            class="tab-pill text-xs"
                            :class="selectedSubDeviceId === {{ $tDev->id }} ? 'active' : ''"
                            @click="selectedSubDeviceId = {{ $tDev->id }}">
                        {{ $tDev->device?->brand_model ?? 'Device' }}
                    </button>
                @endforeach
            </div>
            @foreach($ticket->ticketDevices as $tDev)
                <div x-show="selectedSubDeviceId === {{ $tDev->id }}" x-cloak class="pt-2 border-t border-[var(--border-row)] flex flex-col gap-2.5 text-sm">
                    <div class="flex justify-between gap-2 flex-wrap">
                        <div>
                            <strong>{{ $tDev->device?->brand_model ?? 'Device' }}</strong>
                            <div class="hint text-xs">{{ $tDev->problem_description }}</div>
                        </div>
                        @unless($ticket->isClosed())
                            <span class="{{ $tDev->chipClass() }}">{{ $tDev->staffStatusLabel() }}</span>
                        @endunless
                    </div>
                    @if($canEdit && ! $ticket->isClosed())
                        <form action="{{ route('repairs.devices.status', [$ticket, $tDev]) }}" method="POST" x-data="{ stage: @js(\App\Models\RepairTicket::canonicalStatus($tDev->status)) }" class="grid grid-cols-1 sm:grid-cols-[200px_1fr_auto] gap-2 items-end no-print">
                            @csrf
                            @method('PATCH')
                            <div class="fld">
                                <label for="dev-st-{{ $tDev->id }}">Sub-device status</label>
                                <select id="dev-st-{{ $tDev->id }}" name="status" x-model="stage" class="input-box h-9 text-xs">
                                    @foreach([
                                        \App\Models\RepairTicket::STATUS_RECEIVED,
                                        \App\Models\RepairTicket::STATUS_DIAGNOSING,
                                        \App\Models\RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
                                        \App\Models\RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
                                        \App\Models\RepairTicket::STATUS_ASSIGNED,
                                        \App\Models\RepairTicket::STATUS_IN_PROGRESS,
                                        \App\Models\RepairTicket::STATUS_ON_HOLD,
                                        \App\Models\RepairTicket::STATUS_QUALITY_CHECK,
                                        \App\Models\RepairTicket::STATUS_READY_FOR_PICKUP,
                                    ] as $devOpt)
                                        <option value="{{ $devOpt }}" @selected($tDev->status === $devOpt)>{{ \App\Models\RepairTicket::workflowStepLabel($devOpt) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="fld">
                                <label for="dev-note-{{ $tDev->id }}">Work performed</label>
                                <input id="dev-note-{{ $tDev->id }}" name="work_performed" :required="stage === 'Ready for Pickup'" type="text" class="input-box h-9 text-xs" value="{{ $tDev->work_performed }}" placeholder="Describe the work on this device">
                            </div>
                            <label class="sm:col-span-full" x-show="stage === 'Ready for Pickup'" x-cloak>
                                <input type="checkbox" name="quality_checked" value="1" :required="stage === 'Ready for Pickup'">
                                This device passed quality checks
                            </label>
                            <button type="submit" class="btn btn-q h-9 px-3 text-xs">Update</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if($canSaveDiagnosis)
        <form action="{{ route('repairs.details', $ticket) }}" method="POST" class="flex flex-col gap-3">
            @csrf
            @method('PATCH')
            <input type="hidden" name="inspection_form" value="1">

            <section class="rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-3 sm:p-4" aria-labelledby="device-inspection">
                <h3 id="device-inspection" class="hd m-0 text-sm">Device Inspection</h3>
                <div class="mt-2 divide-y divide-[var(--border-row)]">
                    @foreach($questions as $field => $question)
                        <div class="py-2.5 last:pb-0">
                            <fieldset class="min-w-0">
                                <legend class="text-sm font-medium">{{ $question }}</legend>
                                <div class="mt-1 flex flex-wrap gap-x-4 text-sm">
                                    @foreach($inspectionOptions as $value => $label)
                                        <label class="inline-flex min-h-9 cursor-pointer items-center gap-2">
                                            <input type="radio" name="inspection_results[{{ $field }}]" value="{{ $value }}"
                                                   @checked(old('inspection_results.'.$field, $inspectionResults[$field]) === $value)
                                                   @if($value === 'not_applicable') aria-label="{{ $label }}" @endif
                                                   class="accent-[var(--accent-amber-deep)]">
                                            {{ $value === 'not_applicable' ? 'N/A' : $label }}
                                        </label>
                                    @endforeach
                                </div>
                                @error('inspection_results.'.$field)
                                    <p class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $message }}</p>
                                @enderror
                            </fieldset>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="flex flex-col gap-3 rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-3 sm:p-4" aria-labelledby="diagnosis-heading">
                <h3 id="diagnosis-heading" class="hd m-0 text-sm">Diagnosis</h3>
                @if($possibleIssues !== [])
                    <p class="m-0 rounded-md bg-[var(--status-warn-bg)] px-3 py-2 text-xs text-[var(--status-warn-fg)]">
                        <strong>{{ count($possibleIssues) === 1 ? 'Possible issue' : 'Possible issues' }}</strong>
                        · {{ implode(' · ', $possibleIssues) }} (unconfirmed)
                    </p>
                @endif

                <div class="fld">
                    <label for="find">Identified Problem *</label>
                    <textarea class="input-box" id="find" name="findings" rows="2" maxlength="3000" required>{{ old('findings', $ticket->findings) }}</textarea>
                    @error('findings') <p class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $message }}</p> @enderror
                </div>
                <div class="fld">
                    <label for="rec-rep">Recommended Repair *</label>
                    <textarea class="input-box" id="rec-rep" name="recommended_repair" rows="2" maxlength="3000" required>{{ old('recommended_repair', $ticket->recommended_repair) }}</textarea>
                    @error('recommended_repair') <p class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $message }}</p> @enderror
                </div>
                <p class="hint m-0 text-xs">The identified problem and recommended repair appear on the customer’s estimate.</p>

                <details class="text-sm" @if(filled(old('customer_explanation', $ticket->customer_explanation)) || $errors->has('customer_explanation')) open @endif>
                    <summary class="lk w-fit cursor-pointer">Message to Customer (optional)</summary>
                    <div class="fld mt-2">
                        <label for="plain" class="sr-only">Message to Customer</label>
                        <textarea class="input-box" id="plain" name="customer_explanation" rows="2" maxlength="3000"
                                  aria-describedby="diagnosis-customer-message-help">{{ old('customer_explanation', $ticket->customer_explanation) }}</textarea>
                        <p id="diagnosis-customer-message-help" class="hint m-0 text-xs">The customer can read this on the tracking page.</p>
                        @error('customer_explanation') <p class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $message }}</p> @enderror
                    </div>
                </details>
            </section>
            <button type="submit" class="btn btn-p self-end">Save &amp; Continue to Estimate</button>
        </form>
    @else
        <section class="rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-3 sm:p-4" aria-labelledby="device-inspection">
            <h3 id="device-inspection" class="hd m-0 text-sm">Device Inspection</h3>
            <dl class="m-0 mt-2 grid gap-2.5 text-sm sm:grid-cols-3">
                @foreach($questions as $field => $question)
                    <div>
                        <dt class="hint text-xs">{{ $question }}</dt>
                        <dd class="m-0 mt-0.5">{{ $inspectionOptions[$inspectionResults[$field]] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
        <section class="rounded-lg border border-[var(--border-row)] bg-[var(--surface-subtle)] p-3 sm:p-4" aria-labelledby="diagnosis-heading">
            <h3 id="diagnosis-heading" class="hd m-0 text-sm">Diagnosis</h3>
            <dl class="m-0 mt-2 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="hint text-xs">Identified Problem</dt><dd class="m-0 mt-0.5 whitespace-pre-line">{{ $ticket->findings ?: 'Not recorded' }}</dd></div>
                <div><dt class="hint text-xs">Recommended Repair</dt><dd class="m-0 mt-0.5 whitespace-pre-line">{{ $ticket->recommended_repair ?: 'Not recorded' }}</dd></div>
                @if($ticket->customer_explanation)
                    <div class="sm:col-span-2"><dt class="hint text-xs">Message to Customer</dt><dd class="m-0 mt-0.5 whitespace-pre-line">{{ $ticket->customer_explanation }}</dd></div>
                @endif
            </dl>
        </section>
    @endif
</div>
