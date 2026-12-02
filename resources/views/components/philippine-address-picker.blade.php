@props([
    'idPrefix' => 'ph-addr',
    'initial' => [],
    'required' => true,
    'listenEvent' => '',
    'heading' => 'Customer Address',
])

@php
    $endpoints = [
        'search' => route('addresses.search'),
        'regions' => route('addresses.regions'),
        'provinces' => route('addresses.provinces'),
        'cities' => route('addresses.cities'),
        'barangays' => route('addresses.barangays'),
    ];

    $pickerConfig = [
        'idPrefix' => $idPrefix,
        'required' => (bool) $required,
        'listenEvent' => $listenEvent,
        'endpoints' => $endpoints,
        'initial' => is_array($initial) ? $initial : [],
    ];
@endphp

<div x-data="philippineAddressPicker(@js($pickerConfig))"
     class="rounded-xl border border-[#E3DFD5] bg-[#FCFBF8] p-4 flex flex-col gap-3.5">
    {{-- Hidden structured PSGC inputs submitted to backend --}}
    <input type="hidden" name="region_id" :value="regionId">
    <input type="hidden" name="province_id" :value="provinceApplicable ? provinceId : ''">
    <input type="hidden" name="city_municipality_id" :value="cityMunicipalityId">
    <input type="hidden" name="barangay_id" :value="barangayId">
    <input type="hidden" name="address" :value="submittedAddressSnapshot">

    <div class="flex items-center justify-between gap-2 flex-wrap">
        <div>
            <h3 class="text-sm font-semibold text-[#15211D] m-0">{{ $heading }}</h3>
            <p class="hint text-xs m-0 mt-0.5">Search any Philippine city, municipality, or barangay — parent locations fill automatically.</p>
        </div>
        <button type="button"
                x-show="hasAnyInput"
                x-cloak
                @click="clearAll()"
                class="text-xs font-medium text-[#4F5D56] hover:text-[#15211D] underline underline-offset-2 cursor-pointer bg-transparent border-0 p-1">
            Clear address
        </button>
    </div>

    {{-- Legacy plain-text notice when editing an unmigrated or partial customer address --}}
    <div x-show="legacyAddress && (!cityMunicipalityId || !barangayId)"
         x-cloak
         class="px-3 py-2 rounded-lg text-xs border border-[#E5C88B] bg-[#FFF9EB] text-[#6B4E16] flex items-start justify-between gap-2">
        <div>
            <span class="font-semibold">Recorded address on file:</span>
            <span x-text="legacyAddress"></span>
            <span class="block text-[11px] opacity-85 mt-0.5">Select the official PSGC location below to verify or update this address.</span>
        </div>
    </div>

    {{-- 1. Global Search Address Autocomplete --}}
    <div class="fld relative" @click.outside="globalOpen = false">
        <label for="{{ $idPrefix }}-search">Search Address</label>
        <div class="relative">
            <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[#64716B]" aria-hidden="true">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                </svg>
            </span>
            <input id="{{ $idPrefix }}-search"
                   type="text"
                   autocomplete="off"
                   role="combobox"
                   aria-autocomplete="list"
                   :aria-expanded="String(globalOpen)"
                   aria-controls="{{ $idPrefix }}-search-list"
                   placeholder="Search your city, municipality, or barangay"
                   class="input-box bg-white pl-9 pr-9"
                   x-model="globalQuery"
                   @input="onGlobalInput()"
                   @focus="if (globalQuery.trim().length >= 2) { globalOpen = true; }"
                   @keydown.arrow-down.prevent="moveHighlight('global', 1)"
                   @keydown.arrow-up.prevent="moveHighlight('global', -1)"
                   @keydown.enter="confirmHighlight('global', $event)"
                   @keydown.escape="globalOpen = false">
            <button type="button"
                    x-show="globalQuery.length > 0"
                    x-cloak
                    @click="globalQuery = ''; globalResults = []; globalOpen = false; globalSearched = false"
                    aria-label="Clear search query"
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 w-6 h-6 rounded-full flex items-center justify-center text-[#64716B] hover:text-[#15211D] hover:bg-[#F1EFEA] cursor-pointer border-0 bg-transparent">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6 6 18"/><path d="m6 6 12 12"/>
                </svg>
            </button>
        </div>

        <div id="{{ $idPrefix }}-search-list"
             role="listbox"
             x-show="globalOpen"
             x-cloak
             class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-white border border-[#DCD7CC] rounded-xl shadow-xl max-h-64 overflow-y-auto py-1">
            <div x-show="globalLoading" class="px-3.5 py-3 text-xs text-[#4F5D56] flex items-center gap-2">
                <span class="w-3.5 h-3.5 rounded-full border-2 border-[#D6D2C7] border-t-[#15211D] animate-spin inline-block"></span>
                <span>Searching locations...</span>
            </div>

            <template x-if="!globalLoading && globalResults.length > 0">
                <div>
                    <template x-for="(item, idx) in globalResults" :key="item.type + '-' + item.id">
                        <button type="button"
                                role="option"
                                :aria-selected="String(globalHighlight === idx)"
                                class="w-full text-left px-3.5 py-2.5 cursor-pointer border-0 transition-colors flex items-start gap-2.5"
                                :class="globalHighlight === idx ? 'bg-[#FFF3DA] text-[#15211D]' : 'bg-transparent text-[#15211D] hover:bg-[#FBF7EC]'"
                                @mousedown.prevent="selectGlobalItem(item)">
                            <svg class="w-4 h-4 mt-0.5 shrink-0 text-[#64716B]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>
                            </svg>
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-semibold text-[#15211D] truncate" x-text="item.label"></div>
                                <div class="text-xs text-[#4F5D56] truncate" x-text="item.subtitle"></div>
                            </div>
                            <span class="text-[10px] font-medium uppercase tracking-wide px-1.5 py-0.5 rounded bg-[#F2EFE8] text-[#4F5D56] shrink-0 mt-0.5"
                                  x-text="item.type === 'city_municipality' ? (item.classification === 'Mun' ? 'Municipality' : 'City') : (item.type === 'barangay' ? 'Barangay' : (item.type === 'province' ? 'Province' : 'Region'))"></span>
                        </button>
                    </template>
                </div>
            </template>

            <div x-show="!globalLoading && globalSearched && globalResults.length === 0"
                 class="px-3.5 py-3 text-xs text-[#4F5D56]">
                No matching locations found. Try another keyword.
            </div>
        </div>
    </div>

    {{-- Structured Cascading Fields Grid --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        {{-- 2. Region --}}
        <div class="fld relative" @click.outside="regionOpen = false">
            <div class="flex items-center justify-between gap-2">
                <label for="{{ $idPrefix }}-region">Region</label>
                <span x-show="regionAutoSelected && regionId"
                      x-cloak
                      class="text-[11px] font-medium text-[#1D6B42] inline-flex items-center gap-1">
                    <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                    Automatically selected
                </span>
            </div>
            <input id="{{ $idPrefix }}-region"
                   type="text"
                   autocomplete="off"
                   role="combobox"
                   aria-autocomplete="list"
                   :aria-expanded="String(regionOpen)"
                   aria-controls="{{ $idPrefix }}-region-list"
                   placeholder="Search region (e.g. BARMM, NCR, Region XII)"
                   class="input-box bg-white"
                   x-model="regionQuery"
                   @focus="openRegionDropdown()"
                   @input="onRegionInput()"
                   @keydown.arrow-down.prevent="moveHighlight('region', 1)"
                   @keydown.arrow-up.prevent="moveHighlight('region', -1)"
                   @keydown.enter="confirmHighlight('region', $event)"
                   @keydown.escape="regionOpen = false"
                   :required="required && !legacyAddress">
            <div id="{{ $idPrefix }}-region-list"
                 role="listbox"
                 x-show="regionOpen"
                 x-cloak
                 class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-white border border-[#DCD7CC] rounded-xl shadow-xl max-h-56 overflow-y-auto py-1">
                <div x-show="regionLoading" class="px-3.5 py-2.5 text-xs text-[#4F5D56]">Searching locations...</div>
                <template x-for="(reg, rIdx) in regionResults" :key="reg.id">
                    <button type="button"
                            role="option"
                            :aria-selected="String(String(regionId) === String(reg.id) || regionHighlight === rIdx)"
                            class="w-full text-left px-3.5 py-2 cursor-pointer border-0 transition-colors flex flex-col"
                            :class="(String(regionId) === String(reg.id) || regionHighlight === rIdx) ? 'bg-[#FFF3DA] text-[#15211D]' : 'bg-transparent text-[#15211D] hover:bg-[#FBF7EC]'"
                            @mousedown.prevent="selectRegion(reg)">
                        <span class="text-sm font-semibold" x-text="reg.short_name"></span>
                        <span class="text-xs text-[#4F5D56] truncate" x-text="reg.name"></span>
                    </button>
                </template>
                <div x-show="!regionLoading && regionResults.length === 0" class="px-3.5 py-2.5 text-xs text-[#4F5D56]">
                    No matching locations found. Try another keyword.
                </div>
            </div>
            @error('region_id')
                <p class="text-xs text-[#9A2A14] mt-1 mb-0">{{ $message }}</p>
            @enderror
        </div>

        {{-- 3. Province (conditional / disabled for independent cities and NCR) --}}
        <div class="fld relative" @click.outside="provinceOpen = false">
            <div class="flex items-center justify-between gap-2">
                <label for="{{ $idPrefix }}-province">Province</label>
                <span x-show="!provinceApplicable"
                      x-cloak
                      class="text-[11px] font-medium text-[#64716B]">Not applicable</span>
                <span x-show="provinceApplicable && provinceAutoSelected && provinceId"
                      x-cloak
                      class="text-[11px] font-medium text-[#1D6B42] inline-flex items-center gap-1">
                    <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                    Auto-filled
                </span>
            </div>
            <input id="{{ $idPrefix }}-province"
                   type="text"
                   autocomplete="off"
                   role="combobox"
                   aria-autocomplete="list"
                   :aria-expanded="String(provinceOpen)"
                   aria-controls="{{ $idPrefix }}-province-list"
                   :disabled="!provinceApplicable || !regionId"
                   :placeholder="!provinceApplicable ? 'Not applicable' : (!regionId ? 'Select a region first' : 'Search province')"
                   class="input-box"
                   :class="(!provinceApplicable || !regionId) ? 'bg-[#F1EFEA] text-[#64716B] cursor-not-allowed' : 'bg-white'"
                   x-model="provinceQuery"
                   @focus="openProvinceDropdown()"
                   @input="onProvinceInput()"
                   @keydown.arrow-down.prevent="moveHighlight('province', 1)"
                   @keydown.arrow-up.prevent="moveHighlight('province', -1)"
                   @keydown.enter="confirmHighlight('province', $event)"
                   @keydown.escape="provinceOpen = false">
            <div id="{{ $idPrefix }}-province-list"
                 role="listbox"
                 x-show="provinceOpen && provinceApplicable && regionId"
                 x-cloak
                 class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-white border border-[#DCD7CC] rounded-xl shadow-xl max-h-56 overflow-y-auto py-1">
                <div x-show="provinceLoading" class="px-3.5 py-2.5 text-xs text-[#4F5D56]">Searching locations...</div>
                <template x-for="(prov, pIdx) in provinceResults" :key="prov.id">
                    <button type="button"
                            role="option"
                            :aria-selected="String(String(provinceId) === String(prov.id) || provinceHighlight === pIdx)"
                            class="w-full text-left px-3.5 py-2 text-sm cursor-pointer border-0 transition-colors"
                            :class="(String(provinceId) === String(prov.id) || provinceHighlight === pIdx) ? 'bg-[#FFF3DA] font-semibold text-[#15211D]' : 'bg-transparent text-[#15211D] hover:bg-[#FBF7EC]'"
                            @mousedown.prevent="selectProvince(prov)"
                            x-text="prov.name"></button>
                </template>
                <div x-show="!provinceLoading && provinceResults.length === 0" class="px-3.5 py-2.5 text-xs text-[#4F5D56]">
                    No matching locations found. Try another keyword.
                </div>
            </div>
            @error('province_id')
                <p class="text-xs text-[#9A2A14] mt-1 mb-0">{{ $message }}</p>
            @enderror
        </div>

        {{-- 4. City / Municipality --}}
        <div class="fld relative" @click.outside="cityOpen = false">
            <label for="{{ $idPrefix }}-city">City / Municipality</label>
            <input id="{{ $idPrefix }}-city"
                   type="text"
                   autocomplete="off"
                   role="combobox"
                   aria-autocomplete="list"
                   :aria-expanded="String(cityOpen)"
                   aria-controls="{{ $idPrefix }}-city-list"
                   placeholder="Search city or municipality"
                   class="input-box bg-white"
                   x-model="cityQuery"
                   @focus="openCityDropdown()"
                   @input="onCityInput()"
                   @keydown.arrow-down.prevent="moveHighlight('city', 1)"
                   @keydown.arrow-up.prevent="moveHighlight('city', -1)"
                   @keydown.enter="confirmHighlight('city', $event)"
                   @keydown.escape="cityOpen = false"
                   :required="required && !legacyAddress">
            <div id="{{ $idPrefix }}-city-list"
                 role="listbox"
                 x-show="cityOpen"
                 x-cloak
                 class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-white border border-[#DCD7CC] rounded-xl shadow-xl max-h-56 overflow-y-auto py-1">
                <div x-show="cityLoading" class="px-3.5 py-2.5 text-xs text-[#4F5D56]">Searching locations...</div>
                <div x-show="!cityLoading && !regionId && !provinceId && cityQuery.trim().length < 2"
                     class="px-3.5 py-2.5 text-xs text-[#4F5D56]">
                    Type at least 2 characters or select a region first.
                </div>
                <template x-for="(city, cIdx) in cityResults" :key="city.id">
                    <button type="button"
                            role="option"
                            :aria-selected="String(String(cityMunicipalityId) === String(city.id) || cityHighlight === cIdx)"
                            class="w-full text-left px-3.5 py-2 cursor-pointer border-0 transition-colors flex flex-col"
                            :class="(String(cityMunicipalityId) === String(city.id) || cityHighlight === cIdx) ? 'bg-[#FFF3DA] text-[#15211D]' : 'bg-transparent text-[#15211D] hover:bg-[#FBF7EC]'"
                            @mousedown.prevent="selectCity(city)">
                        <span class="text-sm font-semibold" x-text="city.name"></span>
                        <span class="text-xs text-[#4F5D56] truncate" x-text="city.subtitle"></span>
                    </button>
                </template>
                <div x-show="!cityLoading && (regionId || provinceId || cityQuery.trim().length >= 2) && cityResults.length === 0"
                     class="px-3.5 py-2.5 text-xs text-[#4F5D56]">
                    No matching locations found. Try another keyword.
                </div>
            </div>
            @error('city_municipality_id')
                <p class="text-xs text-[#9A2A14] mt-1 mb-0">{{ $message }}</p>
            @enderror
        </div>

        {{-- 5. Barangay --}}
        <div class="fld relative" @click.outside="barangayOpen = false">
            <label for="{{ $idPrefix }}-barangay">Barangay</label>
            <input id="{{ $idPrefix }}-barangay"
                   type="text"
                   autocomplete="off"
                   role="combobox"
                   aria-autocomplete="list"
                   :aria-expanded="String(barangayOpen)"
                   aria-controls="{{ $idPrefix }}-barangay-list"
                   :disabled="!cityMunicipalityId"
                   :placeholder="cityMunicipalityId ? 'Search barangay (e.g. Bagua I, Poblacion)' : 'Select a city or municipality first.'"
                   class="input-box"
                   :class="!cityMunicipalityId ? 'bg-[#F1EFEA] text-[#64716B] cursor-not-allowed' : 'bg-white'"
                   x-model="barangayQuery"
                   @focus="openBarangayDropdown()"
                   @input="onBarangayInput()"
                   @keydown.arrow-down.prevent="moveHighlight('barangay', 1)"
                   @keydown.arrow-up.prevent="moveHighlight('barangay', -1)"
                   @keydown.enter="confirmHighlight('barangay', $event)"
                   @keydown.escape="barangayOpen = false"
                   :required="required && !legacyAddress">
            <div id="{{ $idPrefix }}-barangay-list"
                 role="listbox"
                 x-show="barangayOpen"
                 x-cloak
                 class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-white border border-[#DCD7CC] rounded-xl shadow-xl max-h-56 overflow-y-auto py-1">
                <div x-show="!cityMunicipalityId" class="px-3.5 py-2.5 text-xs text-[#4F5D56]">
                    Select a city or municipality first.
                </div>
                <div x-show="cityMunicipalityId && barangayLoading" class="px-3.5 py-2.5 text-xs text-[#4F5D56]">
                    Searching locations...
                </div>
                <template x-for="(brgy, bIdx) in barangayResults" :key="brgy.id">
                    <button type="button"
                            role="option"
                            :aria-selected="String(String(barangayId) === String(brgy.id) || barangayHighlight === bIdx)"
                            class="w-full text-left px-3.5 py-2 cursor-pointer border-0 transition-colors flex flex-col"
                            :class="(String(barangayId) === String(brgy.id) || barangayHighlight === bIdx) ? 'bg-[#FFF3DA] text-[#15211D]' : 'bg-transparent text-[#15211D] hover:bg-[#FBF7EC]'"
                            @mousedown.prevent="selectBarangay(brgy)">
                        <span class="text-sm font-semibold" x-text="brgy.name"></span>
                        <span class="text-xs text-[#4F5D56] truncate" x-text="brgy.subtitle"></span>
                    </button>
                </template>
                <div x-show="cityMunicipalityId && !barangayLoading && barangayResults.length === 0"
                     class="px-3.5 py-2.5 text-xs text-[#4F5D56]">
                    No matching locations found. Try another keyword.
                </div>
            </div>
            <p x-show="barangayInvalidHint && !barangayId && cityMunicipalityId"
               x-cloak
               class="text-xs text-[#9A2A14] mt-1 mb-0">
                Please select a valid barangay.
            </p>
            @error('barangay_id')
                <p class="text-xs text-[#9A2A14] mt-1 mb-0">{{ $message }}</p>
            @enderror
        </div>
    </div>

    {{-- 6. Street / Purok / Sitio / House Number --}}
    <div class="fld">
        <label for="{{ $idPrefix }}-street">Street / Purok / Sitio / House Number <span class="hint font-normal">(optional)</span></label>
        <input id="{{ $idPrefix }}-street"
               name="street_address"
               type="text"
               maxlength="255"
               class="input-box bg-white"
               x-model="streetAddress"
               placeholder="House No., Street, Purok, Sitio, Building, or Subdivision">
        @error('street_address')
            <p class="text-xs text-[#9A2A14] mt-1 mb-0">{{ $message }}</p>
        @enderror
    </div>

    {{-- Live Complete Address Preview --}}
    <div x-show="completeAddressPreview"
         x-cloak
         class="rounded-lg border border-[#D8E2DC] bg-[#F3F8F5] px-3.5 py-2.5 flex flex-col gap-0.5">
        <span class="text-[11px] font-semibold uppercase tracking-wide text-[#2D5E44]">Complete Address</span>
        <span class="text-sm font-medium text-[#15211D]" x-text="completeAddressPreview"></span>
    </div>

    @error('address')
        <p class="text-xs text-[#9A2A14] m-0">{{ $message }}</p>
    @enderror
</div>
