@extends('layouts.staff')
@section('title', 'Register repair')
@section('crumb', 'Register repair')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-7 pt-6 pb-10 flex flex-col gap-5">
    <header>
        <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Register repair</h1>
    </header>

    @if($errors->any())
        <div role="alert" tabindex="-1" x-data x-init="$nextTick(() => $el.focus())" class="px-4 py-3 rounded-lg bg-[#FCE8E6] border border-[#9A2A14] text-[#9A2A14] text-sm">
            <ul class="m-0 pl-5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($registeredTickets->isNotEmpty())
        @php
            $cust = $registeredTickets->first()->customer;
        @endphp
        <section class="panel p-6 sm:p-7 flex flex-col gap-4 max-w-[760px]">
            <h2 class="hd text-[26px] leading-tight">Repair registered for {{ $cust?->name }}</h2>
            <p class="m-0 text-sm">
                Give the customer this reference number to track their repair on the customer portal.
            </p>

            <p class="hd text-3xl m-0">{{ $registeredTickets->first()->trackingReference() }}</p>
            <ul class="m-0 p-0 list-none divide-y divide-[var(--border-row)]">
                @foreach($registeredTickets as $job)
                    <li class="flex justify-between items-start gap-3 py-2">
                        <span>{{ $job->deviceSummaryLabel() }}</span>
                        <span class="{{ $job->chipClass() }}">{{ $job->staffStatusLabel() }}</span>
                    </li>
                @endforeach
            </ul>

            <div class="flex gap-4 items-center flex-wrap">
                <svg viewBox="{{ $portalQr['viewBox'] }}" width="120" height="120" role="img" aria-label="QR code for customer portal" class="shrink-0 bg-white rounded p-1">
                    <path d="{{ $portalQr['path'] }}" fill="#111"></path>
                </svg>
                <div class="text-sm">
                    <div class="font-semibold">Customer tracking portal</div>
                    <div class="hint">{{ $portalUrl }}</div>
                    <div class="hint mt-1">The customer tracks their order using this reference number.</div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2.5 no-print">
                @if($order = $registeredTickets->first()->repairOrder)
                    <a href="{{ route('repair-orders.show', $order) }}" class="btn btn-p">View repair order</a>
                    <a href="{{ route('repair-orders.receipt', $order) }}" class="btn btn-q">Print intake receipt</a>
                @else
                    <a href="{{ route('repairs.show', $registeredTickets->first()) }}" class="btn btn-p">View repair job</a>
                @endif
                <a href="{{ route('repairs.create') }}" class="btn btn-q">Register another repair</a>
            </div>
        </section>
    @else
        @php
            $oldIntakeState = [
                'mode' => $oldIntakeInput['customer_mode'] ?? null,
                'name' => $oldIntakeInput['name'] ?? null,
                'mobile' => $oldIntakeInput['mobile'] ?? null,
                'email' => $oldIntakeInput['email'] ?? null,
                'devices' => array_values((array) ($oldIntakeInput['devices'] ?? [])),
            ];
            $inquiryPrefill = $prefillInquiry?->only([
                'customer_name', 'customer_phone', 'customer_email', 'customer_address',
                'device_type', 'device_brand', 'device_model', 'problem_description',
            ]);
        @endphp
        @if(!empty($prefillInquiry))
            <div class="panel px-5 py-3.5 border-l-4 border-l-[#F5A623] bg-[#FFF8EB] flex flex-wrap items-center justify-between gap-2 text-sm">
                <div>
                    <strong>Converting Inquiry {{ $prefillInquiry->reference_number }}</strong>
                    <span class="hint ml-1">({{ $prefillInquiry->deviceFullName() }} — {{ $prefillInquiry->issue_category }}). Confirm customer identity and physical condition before creating the repair ticket.</span>
                </div>
                <a href="{{ route('inquiries.index', ['inquiry' => $prefillInquiry->id]) }}" class="sb">Back to inquiry</a>
            </div>
        @endif

        <form action="{{ route('repairs.store') }}" method="POST" enctype="multipart/form-data"
              x-data="intakeBuilder(@js(route('repairs.intake-customers')), @js($prefillCustomer), @js($oldIntakeState), @js($inquiryPrefill), @js($prefillDeviceId), @js($inquiryCustomerReview), @js($canSelectExistingCustomer))"
              @submit="validateBeforeSubmit($event)"
              @pageshow.window="submitting = false"
              class="workbench-grid">
            @csrf
            <input type="hidden" name="intake_key" value="{{ $oldIntakeInput['intake_key'] ?? $intakeKey }}">
            <input type="hidden" name="inquiry_id" value="{{ $prefillInquiry?->id }}">
            <input type="hidden" name="customer_mode" :value="mode">
            <input type="hidden" name="customer_id" :value="selectedCustomerId">
            <div class="min-w-0 flex flex-col gap-5">
                {{-- 1. CUSTOMER SEARCH / REGISTRATION --}}
                <section class="panel p-5 sm:p-6 flex flex-col gap-3.5">
                    <div>
                        <h2 class="hd h2">Customer information</h2>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if($canSelectExistingCustomer)
                            <button type="button" class="tab-pill" :aria-pressed="(mode === 'existing').toString()" :class="mode === 'existing' ? 'active' : ''" @click="switchMode('existing')">Existing customer</button>
                        @endif
                        <button type="button" class="tab-pill" :aria-pressed="(mode === 'new').toString()" :class="mode === 'new' ? 'active' : ''" @click="switchMode('new')">New customer</button>
                    </div>

                    <div x-show="clientError" x-cloak role="alert" class="px-3 py-2 rounded-md text-xs font-medium bg-[#FCE8E6] border border-[#9A2A14]/40 text-[#9A2A14]" x-text="clientError"></div>

                    @if($prefillInquiry && $inquiryCustomerReview['hasCandidates'] && ! $inquiryCustomerReview['verifiedId'])
                        <p class="hint m-0 text-sm">
                            @if($canSelectExistingCustomer)
                                Review the suggested matches under Existing customer before choosing a record or registering a new customer.
                            @else
                                Confirm the customer’s identity with staff who can review saved customer records.
                            @endif
                        </p>
                    @endif

                    <div x-show="mode === 'existing'" class="flex flex-col gap-3">
                        <div class="fld relative" @click.outside="customerOpen = false">
                            <label for="ic-f">Search existing customer</label>
                            <input class="input-box"
                                   id="ic-f"
                                   type="search"
                                   autocomplete="off"
                                   role="combobox"
                                   aria-autocomplete="list"
                                   :aria-expanded="String(customerOpen)"
                                   aria-controls="ic-f-suggestions"
                                   placeholder="Search by name, mobile, email or customer ID"
                                   maxlength="120"
                                   :aria-activedescendant="customerOpen && customerHighlight >= 0 ? 'customer-option-' + customerHighlight : null"
                                   x-model="searchQuery"
                                   @focus="customerOpen = true; searchCustomers()"
                                   @input="editCustomerSearch()"
                                   @input.debounce.250ms="searchCustomers()"
                                   @keydown.arrow-down.prevent="moveCustomerHighlight(1)"
                                   @keydown.arrow-up.prevent="moveCustomerHighlight(-1)"
                                   @keydown.enter.prevent="if (customerOpen && customerHighlight >= 0 && filteredCustomers[customerHighlight]) pickCustomer(filteredCustomers[customerHighlight])"
                                   @keydown.escape="customerOpen = false">
                            <div id="ic-f-suggestions"
                                 role="listbox"
                                 x-show="customerOpen"
                                 x-cloak
                                 class="absolute left-0 right-0 top-[calc(100%+4px)] z-30 bg-white border border-[#E3DFD5] rounded-lg shadow-lg max-h-60 overflow-y-auto py-1">
                                <template x-for="(cust, cIdx) in filteredCustomers" :key="cust.id">
                                    <button type="button"
                                            role="option"
                                            :id="'customer-option-' + cIdx"
                                            :aria-selected="String(selectedCustomerId === cust.id || customerHighlight === cIdx)"
                                            class="w-full text-left px-3.5 py-2.5 text-sm cursor-pointer border-0 transition-colors flex items-center justify-between gap-2"
                                            :class="(selectedCustomerId === cust.id || customerHighlight === cIdx) ? 'bg-[#FFF3DA] font-semibold text-[#15211D]' : 'bg-transparent text-[#15211D] hover:bg-[#FBF7EC]'"
                                            @mousedown.prevent @click="pickCustomer(cust)">
                                        <span class="truncate" x-text="cust.name"></span>
                                        <span class="hint text-xs" x-text="customerOptionDetails(cust)"></span>
                                    </button>
                                </template>

                            </div>
                            <p x-show="customerOpen && (customerLoading || customerLookupFailed || filteredCustomers.length === 0)" x-cloak role="status" class="hint text-xs m-0"
                               x-text="customerLoading ? 'Searching…' : (customerLookupFailed ? 'Search unavailable. Try again.' : 'No matching customers.')"></p>
                        </div>
                        <div x-show="selectedCustomerId" x-cloak class="px-3 py-2 rounded-md text-xs font-medium border bg-[#DDF0E3] border-[#2E7D4F]/30 text-[#17502F]"
                             x-text="'Selected customer: ' + customerName + ' · ' + customerMobile"></div>
                    </div>

                    <div x-show="mode === 'new'" x-cloak class="fld">
                        <label for="ic-n">Full name</label>
                        <input class="input-box" id="ic-n" name="name" type="text" autocomplete="name" x-model="customerName" @input="clientError = ''" :required="mode === 'new'" placeholder="For example: Marites Dela Cruz">
                    </div>

                    <fieldset class="m-0 min-w-0 border-0 p-0 pt-2 border-t border-[#E6EAE4] flex flex-col gap-3" :disabled="usesSavedContact">
                        <legend class="sr-only">Contact details</legend>
                        <div class="flex gap-3 flex-wrap">
                            <div class="fld flex-[1_1_220px]">
                                <label for="ic-m">Mobile number</label>
                                <input class="input-box" id="ic-m" name="mobile" type="tel" autocomplete="tel" x-model="customerMobile" placeholder="0917 555 1234" required>
                            </div>
                            <div class="fld flex-[1_1_220px]">
                                <label for="ic-e">Email</label>
                                <input class="input-box" id="ic-e" name="email" type="email" autocomplete="email" spellcheck="false" x-model="customerEmail" placeholder="customer@example.com" required>
                            </div>
                        </div>

                        <x-philippine-address-picker
                            id-prefix="intake-addr"
                            :initial="$initialAddress ?? []"
                            :required="true"
                            listen-event="intake-address-hydrate"
                            heading="Customer Address" />
                    </fieldset>

                    @if($prefillInquiry)
                        <div x-show="usesSavedContact && selectedCustomerId" x-cloak class="flex flex-col gap-2 text-sm">
                            <p class="hint m-0">This repair will use the saved customer details.</p>
                            <template x-for="difference in customerDifferences" :key="difference.label">
                                <p class="m-0">
                                    <strong x-text="difference.label"></strong>
                                    <span> · Inquiry </span><span x-text="difference.submitted || '—'"></span>
                                    <span> · Saved </span><span x-text="difference.saved || '—'"></span>
                                </p>
                            </template>
                        </div>
                        <label x-show="needsCustomerConfirmation" x-cloak class="flex items-start gap-2 text-sm">
                            <input type="checkbox" name="confirmed_customer" :value="mode === 'existing' ? selectedCustomerId : 'new'"
                                   :disabled="!needsCustomerConfirmation" :required="needsCustomerConfirmation" x-model="customerConfirmed">
                            I verified the customer’s identity and confirm this selection.
                        </label>
                    @endif
                </section>

                {{-- 2. DEVICES & PREVIOUS REPAIR HISTORY --}}
                <section class="panel p-5 sm:p-6 flex flex-col gap-4">
                    <div>
                        <h2 class="hd h2">Devices for repair</h2>
                    </div>

                    <template x-for="(dev, idx) in devices" :key="dev.key">
                        <details open class="border border-[#E3DFD5] rounded-lg p-4 bg-[#FBFAF7]"
                                 @invalid.capture="$el.open = true; $event.target.closest('details').open = true">
                            <summary class="cursor-pointer font-semibold text-base" x-text="'Device ' + (idx + 1) + (dev.brand_model ? ' · ' + dev.brand_model : '')"></summary>
                            <div class="mt-3 flex flex-col gap-3.5">
                                <button type="button" class="sb self-end" x-show="devices.length > 1" :aria-label="'Remove device ' + (idx + 1)" @click="removeDevice(idx)">Remove</button>
                                <input type="hidden" :name="`devices[${idx}][existing_device_id]`" :value="dev.existing_device_id">

                                <div x-show="mode === 'existing' && selectedCustomerDevices.length > 0" x-cloak class="fld">
                                    <label :for="'ed-' + idx">Returning device (optional)</label>
                                    <select class="input-box" :id="'ed-' + idx" :value="dev.existing_device_id" @change="pickExistingDevice(idx, $event.target.value)">
                                        <option value="">Register as a new device for this customer</option>
                                        <template x-for="existingDev in selectedCustomerDevices" :key="existingDev.id">
                                            <option :value="existingDev.id" :selected="String(existingDev.id) === String(dev.existing_device_id)" x-text="existingDev.brand_model + ' (' + existingDev.type + ')'"></option>
                                        </template>
                                    </select>
                                </div>

                                <input type="hidden" :name="`devices[${idx}][type]`" :value="dev.type">
                                <div class="flex flex-wrap gap-2" role="group" :aria-label="'Device ' + (idx + 1) + ' type'">
                                    <template x-for="tName in ['Phone', 'Tablet', 'Laptop', 'Other']" :key="tName">
                                        <button type="button" class="tab-pill" :aria-pressed="(dev.type === tName).toString()" :class="dev.type === tName ? 'active' : ''" @click="dev.type = tName" x-text="tName"></button>
                                    </template>
                                </div>

                                <div class="fld">
                                    <label :for="'dm-' + idx">Brand and model</label>
                                    <input class="input-box" :id="'dm-' + idx" :name="`devices[${idx}][brand_model]`" type="text" placeholder="For example: Samsung Galaxy A34" x-model="dev.brand_model" required>
                                </div>

                                <div class="fld">
                                    <label :for="'dp-' + idx">Problem reported by the customer</label>
                                    <textarea class="input-box" :id="'dp-' + idx" :name="`devices[${idx}][problem_description]`" x-model="dev.problem_description" required></textarea>
                                </div>

                                <details class="border border-[var(--border-row)] rounded-md px-3.5 py-2.5">
                                    <summary class="font-semibold cursor-pointer">Device condition &amp; notes</summary>
                                    <div class="grid sm:grid-cols-2 gap-3 mt-3">
                                        <div class="fld">
                                            <label :for="'color-' + idx">Device color</label>
                                            <input class="input-box" :id="'color-' + idx" :name="`devices[${idx}][color]`" x-model="dev.color" maxlength="80">
                                        </div>
                                        <div class="fld sm:col-span-2">
                                            <label :for="'intake-notes-' + idx">Additional intake notes</label>
                                            <textarea class="input-box" :id="'intake-notes-' + idx" :name="`devices[${idx}][intake_notes]`" x-model="dev.intake_notes" maxlength="2000"></textarea>
                                        </div>
                                        <div class="fld sm:col-span-2">
                                            <label :for="'condition-' + idx">Physical condition and existing damage</label>
                                            <textarea class="input-box" :id="'condition-' + idx" :name="`devices[${idx}][physical_condition]`" x-model="dev.physical_condition" maxlength="2000"></textarea>
                                        </div>
                                    </div>
                                </details>

                                {{-- PREVIOUS REPAIR HISTORY (CUSTOMER-REPORTED) --}}
                                <div class="border border-[#E3DFD5] rounded-lg p-4 bg-white flex flex-col gap-3">
                                    <div>
                                        <span class="font-semibold text-sm block text-[#15211D]">Has this device been repaired before?</span>
                                    </div>

                                    <input type="hidden" :name="`devices[${idx}][has_previous_repair]`" :value="dev.has_previous_repair">
                                    <div class="flex flex-wrap gap-2" role="group" :aria-label="'Device ' + (idx + 1) + ' previous repair history'">
                                        <button type="button" class="tab-pill" :aria-pressed="(dev.has_previous_repair === 'yes').toString()" :class="dev.has_previous_repair === 'yes' ? 'active' : ''" @click="setPreviousRepairAnswer(idx, 'yes')">Yes</button>
                                        <button type="button" class="tab-pill" :aria-pressed="(dev.has_previous_repair === 'no').toString()" :class="dev.has_previous_repair === 'no' ? 'active' : ''" @click="setPreviousRepairAnswer(idx, 'no')">No</button>
                                        <button type="button" class="tab-pill" :aria-pressed="(dev.has_previous_repair === 'not_sure').toString()" :class="dev.has_previous_repair === 'not_sure' ? 'active' : ''" @click="setPreviousRepairAnswer(idx, 'not_sure')">Not Sure</button>
                                    </div>

                                    <div x-show="dev.has_previous_repair === 'yes'" x-cloak class="flex flex-col gap-3 pt-2 border-t border-[#EEEBE3]">
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                            <div class="fld">
                                                <label :for="'pp-' + idx">1. Previous problem</label>
                                                <input class="input-box" :id="'pp-' + idx" :name="`devices[${idx}][previous_problem]`" type="text" x-model="dev.previous_problem" placeholder="What issue did the device experience before?">
                                            </div>
                                            <div class="fld">
                                                <label :for="'pr-' + idx">2. Previous repair performed</label>
                                                <input class="input-box" :id="'pr-' + idx" :name="`devices[${idx}][previous_repair_performed]`" type="text" x-model="dev.previous_repair_performed" placeholder="What repair or replacement was done?">
                                            </div>
                                            <div class="fld">
                                                <label :for="'pd-' + idx">3. Previous repair date (approx.)</label>
                                                <input class="input-box" :id="'pd-' + idx" :name="`devices[${idx}][previous_repair_date]`" type="text" x-model="dev.previous_repair_date" placeholder="e.g. 6 months ago, Jan 2026">
                                            </div>
                                            <div class="fld">
                                                <label :for="'pv-' + idx">4. Previous repair provider</label>
                                                <input class="input-box" :id="'pv-' + idx" :name="`devices[${idx}][previous_repair_provider]`" type="text" x-model="dev.previous_repair_provider" placeholder="Where was it repaired?">
                                            </div>
                                        </div>
                                        <div class="fld">
                                            <label :for="'ps-' + idx">5. Same problem? Is the current issue related to the previous repair?</label>
                                            <select class="input-box" :id="'ps-' + idx" :name="`devices[${idx}][is_same_problem]`" x-model="dev.is_same_problem">
                                                <option value="">Not specified</option>
                                                <option value="yes">Yes — related to previous repair</option>
                                                <option value="no">No — different issue</option>
                                                <option value="not_sure">Not Sure</option>
                                            </select>
                                        </div>
                                        <div class="fld">
                                            <label :for="'pa-' + idx">6. Additional information (optional)</label>
                                            <textarea class="input-box" :id="'pa-' + idx" :name="`devices[${idx}][additional_info]`" x-model="dev.additional_info" placeholder="Any other details provided by the customer..."></textarea>
                                        </div>
                                    </div>
                                </div>

                                <div class="fld">
                                    <span class="font-semibold text-[13px] block">Photo of device condition (optional)</span>
                                    <div class="flex items-center gap-2.5 flex-wrap">
                                        <input :id="'dh-' + idx" :name="`devices[${idx}][photo]`" type="file" accept="image/*" class="sr-only peer" @change="previewPhoto($event, idx)">
                                        <label :for="'dh-' + idx" class="min-h-[42px] px-3.5 rounded-lg border border-[#B7C0B9] hover:border-[#C77700] peer-focus-visible:outline-2 peer-focus-visible:outline-[#15211D] peer-focus-visible:outline-offset-2 bg-white inline-flex items-center gap-2 text-xs font-semibold text-[#15211D] cursor-pointer transition-colors">
                                            <svg class="w-4 h-4 text-[#8A5200]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                            <span x-text="dev.previewUrl ? 'Change photo' : 'Choose condition photo'"></span>
                                        </label>
                                        <template x-if="dev.previewUrl">
                                            <div class="flex items-center gap-1.5">
                                                <img :src="dev.previewUrl" alt="Device condition preview" class="w-11 h-11 rounded-lg object-cover border border-[#E3DFD5]">
                                                <span class="text-xs font-semibold text-[#17502F]">Attached</span>
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                <details class="border border-[#E3DFD5] rounded-lg px-3.5 py-2.5 bg-white text-sm">
                                    <summary class="font-semibold text-xs text-[#4F5D56] cursor-pointer select-none">
                                        Optional: enter pre-quoted estimate (usually prepared after technician diagnosis)
                                    </summary>
                                    <div class="fld mt-3">
                                        <label :for="'de-' + idx">Initial estimate in pesos (optional)</label>
                                        <input class="input-box" :id="'de-' + idx" :name="`devices[${idx}][agreed_estimate]`" type="number" step="0.01" min="0" placeholder="Leave blank for technician diagnosis" x-model="dev.agreed_estimate">
                                        <div class="flex gap-2 items-center">
                                            <input type="checkbox" :id="'approval-' + idx" :name="`devices[${idx}][estimate_agreed]`" value="1" x-model="dev.estimate_agreed" :disabled="dev.agreed_estimate === ''">
                                            <label :for="'approval-' + idx">Customer approved this estimate in person</label>
                                        </div>
                                    </div>
                                </details>
                            </div>
                        </details>
                    </template>

                    <div>
                        <button type="button" class="btn btn-q" @click="addDevice()" :disabled="devices.length >= 25">Add another device</button>
                    </div>
                </section>
            </div>

            {{-- 3. REGISTER ASIDE --}}
            <aside class="panel flex-[1_1_320px] min-w-0 p-5 sm:p-6 flex flex-col gap-3.5 lg:sticky lg:top-20 self-start">
                <h2 class="hd h2">Register repair order</h2>
                <p class="m-0" x-text="devices.length + (devices.length === 1 ? ' device' : ' devices') + ' under one tracking reference'"></p>
                <p class="hint text-sm m-0">Technicians are assigned to devices individually.</p>
                <button type="submit" class="btn btn-p w-full" :disabled="submitting || (mode === 'existing' && !selectedCustomerId)" x-text="submitting ? 'Registering…' : 'Register repair order'">Register repair order</button>
            </aside>
        </form>
    @endif
</main>
@endsection
