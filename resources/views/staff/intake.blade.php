@extends('layouts.staff')
@section('title', 'Register repair')
@section('crumb', 'Register repair')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-7 pt-6 pb-10 flex flex-col gap-5">
    <header>
        <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Register repair</h1>
    </header>

    @if($errors->any())
        <div role="alert" class="px-4 py-3 rounded-lg bg-[#FCE8E6] border border-[#9A2A14] text-[#9A2A14] text-sm">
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

            <div class="flex flex-col gap-3">
                @foreach($registeredTickets as $regTk)
                    <div class="flex justify-between items-center gap-3 px-4 py-3.5 bg-[#111] rounded-lg flex-wrap">
                        <span class="hd text-3xl leading-none text-[#F5A623]">{{ $regTk->ticket_number }}</span>
                        <div class="text-right">
                            <span class="text-white font-semibold block">{{ $regTk->deviceSummaryLabel() }}</span>
                            <span class="text-xs text-[#D9D4C7]">Overall status: {{ $regTk->status }} &middot; Quotation: {{ $regTk->quotation_status }}</span>
                        </div>
                    </div>
                    @if($regTk->ticketDevices->isNotEmpty())
                        <div class="border border-[#E3DFD5] rounded-lg divide-y divide-[#E3DFD5] bg-[#FBFAF7]">
                            @foreach($regTk->ticketDevices as $tDev)
                                <div class="px-4 py-2.5 flex items-center justify-between gap-2 text-sm flex-wrap">
                                    <div>
                                        <span class="font-semibold">{{ $tDev->device?->brand_model ?? 'Device' }}</span>
                                        <span class="hint text-xs ml-1">{{ $tDev->problem_description }}</span>
                                    </div>
                                    <span class="{{ $tDev->chipClass() }}">{{ $tDev->status }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </div>

            <div class="flex gap-4 items-center flex-wrap">
                <svg viewBox="{{ $portalQr['viewBox'] }}" width="120" height="120" role="img" aria-label="QR code for customer portal" class="shrink-0 bg-white rounded p-1">
                    <path d="{{ $portalQr['path'] }}" fill="#111"></path>
                </svg>
                <div class="text-sm">
                    <div class="font-semibold">Customer tracking portal</div>
                    <div class="hint">{{ $portalUrl }}</div>
                    <div class="hint mt-1">Next step: open the repair workbench to inspect, diagnose, and prepare the repair quotation for customer approval.</div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2.5 no-print">
                <a href="{{ route('repairs.show', $registeredTickets->first()) }}" class="btn btn-p">Inspect &amp; diagnose ticket</a>
                <button type="button" class="btn btn-q" onclick="window.print()">Print customer slip</button>
                <a href="{{ route('repairs.create') }}" class="btn btn-q">Register another repair</a>
            </div>
        </section>
    @else
        @php
            $oldIntakeState = [
                'mode' => old('customer_mode'),
                'customer_id' => old('customer_id'),
                'name' => old('name'),
                'mobile' => old('mobile'),
                'email' => old('email'),
            ];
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
              x-data="intakeBuilder(@js($customers), {{ $nextNumeric }}, @js($prefillCustomer), @js($oldIntakeState), @js($prefillInquiry ?? null))"
              @submit="validateBeforeSubmit($event)"
              class="workbench-grid">
            @csrf
            <input type="hidden" name="inquiry_id" value="{{ old('inquiry_id', $prefillInquiry?->id) }}">
            <input type="hidden" name="customer_mode" :value="mode">
            <input type="hidden" name="customer_id" :value="selectedCustomerId">
            @unless(auth()->user()->isTechnician())
                <input type="hidden" name="technician_id" :value="technicianId">
            @endunless

            <div class="min-w-0 flex flex-col gap-5">
                {{-- 1. CUSTOMER SEARCH / REGISTRATION --}}
                <section class="panel p-5 sm:p-6 flex flex-col gap-3.5">
                    <div>
                        <h2 class="hd h2">1. Customer</h2>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="tab-pill" :aria-pressed="(mode === 'existing').toString()" :class="mode === 'existing' ? 'active' : ''" @click="switchMode('existing')">Search existing customer</button>
                        <button type="button" class="tab-pill" :aria-pressed="(mode === 'new').toString()" :class="mode === 'new' ? 'active' : ''" @click="switchMode('new')">Register new customer</button>
                    </div>

                    <div x-show="clientError" x-cloak role="alert" class="px-3 py-2 rounded-md text-xs font-medium bg-[#FCE8E6] border border-[#9A2A14]/40 text-[#9A2A14]" x-text="clientError"></div>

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
                                   placeholder="Type customer name, mobile number, or email"
                                   x-model="searchQuery"
                                   @focus="customerOpen = true"
                                   @input="customerOpen = true; customerHighlight = -1"
                                   @keydown.arrow-down.prevent="moveCustomerHighlight(1)"
                                   @keydown.arrow-up.prevent="moveCustomerHighlight(-1)"
                                   @keydown.enter="if (customerOpen && customerHighlight >= 0 && filteredCustomers[customerHighlight]) { $event.preventDefault(); pickCustomer(filteredCustomers[customerHighlight]); }"
                                   @keydown.escape="customerOpen = false">
                            <div id="ic-f-suggestions"
                                 role="listbox"
                                 x-show="customerOpen"
                                 x-cloak
                                 class="absolute left-0 right-0 top-[calc(100%+4px)] z-30 bg-white border border-[#E3DFD5] rounded-lg shadow-lg max-h-60 overflow-y-auto py-1">
                                <template x-for="(cust, cIdx) in filteredCustomers" :key="cust.id">
                                    <button type="button"
                                            role="option"
                                            :aria-selected="String(selectedCustomerId === cust.id || customerHighlight === cIdx)"
                                            class="w-full text-left px-3.5 py-2.5 text-sm cursor-pointer border-0 transition-colors flex items-center justify-between gap-2"
                                            :class="(selectedCustomerId === cust.id || customerHighlight === cIdx) ? 'bg-[#FFF3DA] font-semibold text-[#15211D]' : 'bg-transparent text-[#15211D] hover:bg-[#FBF7EC]'"
                                            @mousedown.prevent="pickCustomer(cust)">
                                        <span class="truncate" x-text="cust.name"></span>
                                        <span class="hint text-xs shrink-0" x-text="(cust.mobile || 'no mobile') + (cust.devices && cust.devices.length ? ' · ' + cust.devices.length + ' device' + (cust.devices.length > 1 ? 's' : '') : '')"></span>
                                    </button>
                                </template>
                                <div x-show="filteredCustomers.length === 0" class="px-3.5 py-2.5 text-xs hint">
                                    No matching customer found.
                                </div>
                            </div>
                        </div>
                        <div x-show="selectedCustomerId" x-cloak class="px-3 py-2 rounded-md text-xs font-medium border bg-[#DDF0E3] border-[#2E7D4F]/30 text-[#17502F]"
                             x-text="'Selected customer: ' + customerName + ' · ' + customerMobile"></div>
                    </div>

                    <div x-show="mode === 'new'" x-cloak class="fld">
                        <label for="ic-n">Full name</label>
                        <input class="input-box" id="ic-n" name="name" type="text" autocomplete="name" x-model="customerName" @input="clientError = ''" :required="mode === 'new'" placeholder="For example: Marites Dela Cruz">
                    </div>

                    <div class="pt-2 border-t border-[#E6EAE4] flex flex-col gap-3">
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
                    </div>
                </section>

                {{-- 2. DEVICES & PREVIOUS REPAIR HISTORY --}}
                <section class="panel p-5 sm:p-6 flex flex-col gap-4">
                    <div>
                        <h2 class="hd h2">2. Device details &amp; previous repair history</h2>
                    </div>

                    <template x-for="(dev, idx) in devices" :key="idx">
                        <div class="border border-[#E3DFD5] rounded-lg p-4 flex flex-col gap-3.5 bg-[#FBFAF7]">
                            <div class="flex justify-between items-center">
                                <span class="font-semibold text-base" x-text="'Device ' + (idx + 1)"></span>
                                <button type="button" class="sb" x-show="devices.length > 1" @click="removeDevice(idx)">Remove</button>
                            </div>

                            <input type="hidden" :name="`devices[${idx}][existing_device_id]`" :value="dev.existing_device_id">

                            <div x-show="mode === 'existing' && selectedCustomerDevices.length > 0" x-cloak class="fld">
                                <label :for="'ed-' + idx">Returning device (optional)</label>
                                <select class="input-box" :id="'ed-' + idx" @change="pickExistingDevice(idx, $event.target.value)">
                                    <option value="">Register as a new device for this customer</option>
                                    <template x-for="existingDev in selectedCustomerDevices" :key="existingDev.id">
                                        <option :value="existingDev.id" x-text="existingDev.brand_model + ' (' + existingDev.type + (existingDev.serial_imei ? ' · ' + existingDev.serial_imei : '') + ')'"></option>
                                    </template>
                                </select>
                            </div>

                            <input type="hidden" :name="`devices[${idx}][type]`" :value="dev.type">
                            <div class="flex flex-wrap gap-2" role="group" :aria-label="'Device ' + (idx + 1) + ' type'">
                                <template x-for="tName in ['Phone', 'Tablet', 'Laptop']" :key="tName">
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
                                </div>
                            </details>
                        </div>
                    </template>

                    <div>
                        <button type="button" class="btn btn-q" @click="addDevice()">Add another device</button>
                    </div>
                </section>
            </div>

            {{-- 3. REGISTER ASIDE --}}
            <aside class="panel flex-[1_1_320px] min-w-0 p-5 sm:p-6 flex flex-col gap-3.5">
                <h2 class="hd h2">3. Register ticket</h2>

                @if(auth()->user()->isTechnician())
                    <div class="p-3.5 rounded-md bg-[#FBFAF7] border border-[#E3DFD5]">
                        <div class="hint">Assigned technician</div>
                        <div class="font-semibold mt-0.5">{{ auth()->user()->name }} (your account)</div>
                    </div>
                @else
                    <div class="fld">
                        <span class="font-semibold text-[13px]">Assign a technician</span>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="tab-pill" :aria-pressed="(technicianId === '').toString()" :class="technicianId === '' ? 'active' : ''" @click="technicianId = ''">Unassigned</button>
                            @foreach($technicians as $tech)
                                <button type="button" class="tab-pill" :aria-pressed="(technicianId === '{{ $tech->id }}').toString()" :class="technicianId === '{{ $tech->id }}' ? 'active' : ''" @click="technicianId = '{{ $tech->id }}'">{{ $tech->name }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif

                <template x-if="devices.some(d => d.agreed_estimate !== '' && Number(d.agreed_estimate) > 0)">
                    <label class="flex gap-2.5 items-center min-h-[44px] font-semibold cursor-pointer text-sm">
                        <input type="checkbox" name="estimate_agreed" value="1" class="w-[18px] h-[18px] accent-[#C77700]" x-model="estimateAgreed">
                        Customer already approved the pre-quoted estimate
                    </label>
                </template>

                <div class="bg-[#F1EFEA] rounded-md p-3.5">
                    <div class="hint">Reference number to be created</div>
                    <div class="hd text-2xl mt-0.5" x-text="refsPreview"></div>
                    <div class="hint text-xs mt-1" x-text="devices.length + ' device' + (devices.length === 1 ? '' : 's') + ' (individual repair status per device)'"></div>
                </div>

                <button type="submit" class="btn btn-p w-full" :disabled="mode === 'existing' && !selectedCustomerId">Register repair</button>
            </aside>
        </form>
    @endif
</main>
@endsection
