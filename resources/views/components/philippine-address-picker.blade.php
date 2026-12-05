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
     class="rounded-xl border border-[var(--border-panel)] bg-[var(--surface-subtle)] p-4 flex flex-col gap-3.5">
    {{-- Hidden structured PSGC inputs submitted to backend --}}
    <input type="hidden" name="region_id" :value="regionId">
    <input type="hidden" name="province_id" :value="provinceApplicable ? provinceId : ''">
    <input type="hidden" name="city_municipality_id" :value="cityMunicipalityId">
    <input type="hidden" name="barangay_id" :value="barangayId">
    <input type="hidden" name="address" :value="submittedAddressSnapshot">

    <div>
        <h3 class="text-sm font-semibold text-[var(--ink-primary)] m-0">{{ $heading }}</h3>
        <p class="hint text-xs m-0 mt-0.5">Search any Philippine city, municipality, or barangay — parent locations fill automatically.</p>
    </div>

    {{-- Legacy plain-text notice when editing an unmigrated or partial customer address --}}
    <div x-show="legacyAddress && (!cityMunicipalityId || !barangayId)"
         x-cloak
         class="px-3 py-2 rounded-lg text-xs border border-[var(--border-panel)] bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)] flex items-start justify-between gap-2">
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
            <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[var(--ink-muted)]" aria-hidden="true">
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
                   :aria-activedescendant="globalOpen && !globalLoading && globalResults[globalHighlight] ? idPrefix + '-global-option-' + globalHighlight : null"
                   placeholder="Search your city, municipality, or barangay"
                   class="input-box bg-[var(--surface-panel)] pl-9 pr-9"
                   x-model="globalQuery"
                   @input="onGlobalInput()"
                   @focus="if (globalQuery.trim().length >= 2) { globalOpen = true; }"
                   @keydown.arrow-down.prevent="moveHighlight('global', 1)"
                   @keydown.arrow-up.prevent="moveHighlight('global', -1)"
                   @keydown.enter="confirmHighlight('global', $event)"
                   @keydown.escape="closeDropdown('global', $event)">
            <button type="button"
                    x-show="globalQuery.length > 0"
                    x-cloak
                    @click="globalQuery = ''; globalResults = []; globalOpen = false; globalSearched = false"
                    aria-label="Clear search query"
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 w-6 h-6 rounded-full flex items-center justify-center text-[var(--ink-muted)] hover:text-[var(--ink-primary)] hover:bg-[var(--surface-muted-pill)] cursor-pointer border-0 bg-transparent">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 6 6 18"/><path d="m6 6 12 12"/>
                </svg>
            </button>
        </div>

        <div id="{{ $idPrefix }}-search-list"
             role="listbox"
             x-show="globalOpen"
             x-cloak
             class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-[var(--surface-panel)] border border-[var(--border-panel)] rounded-xl shadow-xl max-h-64 overflow-y-auto py-1">
            <div x-show="globalLoading" class="px-3.5 py-3 text-xs text-[var(--ink-muted)] flex items-center gap-2">
                <span class="w-3.5 h-3.5 rounded-full border-2 border-[var(--border-control)] border-t-[var(--ink-primary)] animate-spin inline-block"></span>
                <span>Searching locations...</span>
            </div>

            <template x-if="!globalLoading && globalResults.length > 0">
                <div>
                    <template x-for="(item, idx) in globalResults" :key="item.type + '-' + item.id">
                        <button type="button"
                                role="option"
                                tabindex="-1"
                                :id="idPrefix + '-global-option-' + idx"
                                :aria-selected="String(globalHighlight === idx)"
                                class="w-full text-left px-3.5 py-2.5 cursor-pointer border-0 transition-colors flex items-start gap-2.5"
                                :class="globalHighlight === idx ? 'bg-[var(--surface-selected)] text-[var(--ink-primary)]' : 'bg-transparent text-[var(--ink-primary)] hover:bg-[var(--surface-hover)]'"
                                @mousedown.prevent @click="selectGlobalItem(item)">
                            <svg class="w-4 h-4 mt-0.5 shrink-0 text-[var(--ink-muted)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>
                            </svg>
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-semibold text-[var(--ink-primary)] truncate" x-text="item.label"></div>
                                <div class="text-xs text-[var(--ink-muted)] truncate" x-text="item.subtitle"></div>
                            </div>
                            <span class="text-[10px] font-medium uppercase tracking-wide px-1.5 py-0.5 rounded bg-[var(--surface-muted-pill)] text-[var(--ink-muted)] shrink-0 mt-0.5"
                                  x-text="item.type === 'city_municipality' ? (item.classification === 'Mun' ? 'Municipality' : 'City') : (item.type === 'barangay' ? 'Barangay' : (item.type === 'province' ? 'Province' : 'Region'))"></span>
                        </button>
                    </template>
                </div>
            </template>

            <div x-show="!globalLoading && globalSearched && globalResults.length === 0"
                 class="px-3.5 py-3 text-xs text-[var(--ink-muted)]">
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
                      class="text-[11px] font-medium text-[var(--status-success-fg)] inline-flex items-center gap-1">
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
                   :aria-activedescendant="regionOpen && !regionLoading && regionResults[regionHighlight] ? idPrefix + '-region-option-' + regionHighlight : null"
                   placeholder="Search region (e.g. BARMM, NCR, Region XII)"
                   class="input-box bg-[var(--surface-panel)]"
                   x-model="regionQuery"
                   @focus="openRegionDropdown()"
                   @input="onRegionInput()"
                   @keydown.arrow-down.prevent="moveHighlight('region', 1)"
                   @keydown.arrow-up.prevent="moveHighlight('region', -1)"
                   @keydown.enter="confirmHighlight('region', $event)"
                   @keydown.escape="closeDropdown('region', $event)"
                   :required="required && !legacyAddress">
            <div id="{{ $idPrefix }}-region-list"
                 role="listbox"
                 x-show="regionOpen"
                 x-cloak
                 class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-[var(--surface-panel)] border border-[var(--border-panel)] rounded-xl shadow-xl max-h-56 overflow-y-auto py-1">
                <div x-show="regionLoading" class="px-3.5 py-2.5 text-xs text-[var(--ink-muted)]">Searching locations...</div>
                <template x-for="(reg, rIdx) in regionResults" :key="reg.id">
                    <button type="button"
                            role="option"
                            tabindex="-1"
                            :id="idPrefix + '-region-option-' + rIdx"
                            :aria-selected="String(regionHighlight === rIdx)"
                            class="w-full text-left px-3.5 py-2 cursor-pointer border-0 transition-colors flex flex-col"
                            :class="(String(regionId) === String(reg.id) || regionHighlight === rIdx) ? 'bg-[var(--surface-selected)] text-[var(--ink-primary)]' : 'bg-transparent text-[var(--ink-primary)] hover:bg-[var(--surface-hover)]'"
                            @mousedown.prevent @click="selectRegion(reg)">
                        <span class="text-sm font-semibold" x-text="reg.short_name"></span>
                        <span class="text-xs text-[var(--ink-muted)] truncate" x-text="reg.name"></span>
                    </button>
                </template>
                <div x-show="!regionLoading && regionResults.length === 0" class="px-3.5 py-2.5 text-xs text-[var(--ink-muted)]">
                    No matching locations found. Try another keyword.
                </div>
            </div>
            @error('region_id')
                <p class="text-xs text-[var(--status-danger-fg)] mt-1 mb-0">{{ $message }}</p>
            @enderror
        </div>

        {{-- 3. Province (conditional / disabled for independent cities and NCR) --}}
        <div class="fld relative" @click.outside="provinceOpen = false">
            <div class="flex items-center justify-between gap-2">
                <label for="{{ $idPrefix }}-province">Province</label>
                <span x-show="!provinceApplicable"
                      x-cloak
                      class="text-[11px] font-medium text-[var(--ink-muted)]">Not applicable</span>
                <span x-show="provinceApplicable && provinceAutoSelected && provinceId"
                      x-cloak
                      class="text-[11px] font-medium text-[var(--status-success-fg)] inline-flex items-center gap-1">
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
                   :aria-activedescendant="provinceOpen && !provinceLoading && provinceResults[provinceHighlight] ? idPrefix + '-province-option-' + provinceHighlight : null"
                   :disabled="!provinceApplicable || !regionId"
                   :placeholder="!provinceApplicable ? 'Not applicable' : (!regionId ? 'Select a region first' : 'Search province')"
                   class="input-box"
                   :class="(!provinceApplicable || !regionId) ? 'bg-[var(--surface-muted-pill)] text-[var(--ink-muted)] cursor-not-allowed' : 'bg-[var(--surface-panel)]'"
                   x-model="provinceQuery"
                   @focus="openProvinceDropdown()"
                   @input="onProvinceInput()"
                   @keydown.arrow-down.prevent="moveHighlight('province', 1)"
                   @keydown.arrow-up.prevent="moveHighlight('province', -1)"
                   @keydown.enter="confirmHighlight('province', $event)"
                   @keydown.escape="closeDropdown('province', $event)">
            <div id="{{ $idPrefix }}-province-list"
                 role="listbox"
                 x-show="provinceOpen && provinceApplicable && regionId"
                 x-cloak
                 class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-[var(--surface-panel)] border border-[var(--border-panel)] rounded-xl shadow-xl max-h-56 overflow-y-auto py-1">
                <div x-show="provinceLoading" class="px-3.5 py-2.5 text-xs text-[var(--ink-muted)]">Searching locations...</div>
                <template x-for="(prov, pIdx) in provinceResults" :key="prov.id">
                    <button type="button"
                            role="option"
                            tabindex="-1"
                            :id="idPrefix + '-province-option-' + pIdx"
                            :aria-selected="String(provinceHighlight === pIdx)"
                            class="w-full text-left px-3.5 py-2 text-sm cursor-pointer border-0 transition-colors"
                            :class="(String(provinceId) === String(prov.id) || provinceHighlight === pIdx) ? 'bg-[var(--surface-selected)] font-semibold text-[var(--ink-primary)]' : 'bg-transparent text-[var(--ink-primary)] hover:bg-[var(--surface-hover)]'"
                            @mousedown.prevent @click="selectProvince(prov)"
                            x-text="prov.name"></button>
                </template>
                <div x-show="!provinceLoading && provinceResults.length === 0" class="px-3.5 py-2.5 text-xs text-[var(--ink-muted)]">
                    No matching locations found. Try another keyword.
                </div>
            </div>
            @error('province_id')
                <p class="text-xs text-[var(--status-danger-fg)] mt-1 mb-0">{{ $message }}</p>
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
                   :aria-activedescendant="cityOpen && !cityLoading && cityResults[cityHighlight] ? idPrefix + '-city-option-' + cityHighlight : null"
                   placeholder="Search city or municipality"
                   class="input-box bg-[var(--surface-panel)]"
                   x-model="cityQuery"
                   @focus="openCityDropdown()"
                   @input="onCityInput()"
                   @keydown.arrow-down.prevent="moveHighlight('city', 1)"
                   @keydown.arrow-up.prevent="moveHighlight('city', -1)"
                   @keydown.enter="confirmHighlight('city', $event)"
                   @keydown.escape="closeDropdown('city', $event)"
                   :required="required && !legacyAddress">
            <div id="{{ $idPrefix }}-city-list"
                 role="listbox"
                 x-show="cityOpen"
                 x-cloak
                 class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-[var(--surface-panel)] border border-[var(--border-panel)] rounded-xl shadow-xl max-h-56 overflow-y-auto py-1">
                <div x-show="cityLoading" class="px-3.5 py-2.5 text-xs text-[var(--ink-muted)]">Searching locations...</div>
                <div x-show="!cityLoading && !regionId && !provinceId && cityQuery.trim().length < 2"
                     class="px-3.5 py-2.5 text-xs text-[var(--ink-muted)]">
                    Type at least 2 characters or select a region first.
                </div>
                <template x-for="(city, cIdx) in cityResults" :key="city.id">
                    <button type="button"
                            role="option"
                            tabindex="-1"
                            :id="idPrefix + '-city-option-' + cIdx"
                            :aria-selected="String(cityHighlight === cIdx)"
                            class="w-full text-left px-3.5 py-2 cursor-pointer border-0 transition-colors flex flex-col"
                            :class="(String(cityMunicipalityId) === String(city.id) || cityHighlight === cIdx) ? 'bg-[var(--surface-selected)] text-[var(--ink-primary)]' : 'bg-transparent text-[var(--ink-primary)] hover:bg-[var(--surface-hover)]'"
                            @mousedown.prevent @click="selectCity(city)">
                        <span class="text-sm font-semibold" x-text="city.name"></span>
                        <span class="text-xs text-[var(--ink-muted)] truncate" x-text="city.subtitle"></span>
                    </button>
                </template>
                <div x-show="!cityLoading && (regionId || provinceId || cityQuery.trim().length >= 2) && cityResults.length === 0"
                     class="px-3.5 py-2.5 text-xs text-[var(--ink-muted)]">
                    No matching locations found. Try another keyword.
                </div>
            </div>
            @error('city_municipality_id')
                <p class="text-xs text-[var(--status-danger-fg)] mt-1 mb-0">{{ $message }}</p>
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
                   :aria-activedescendant="barangayOpen && !barangayLoading && barangayResults[barangayHighlight] ? idPrefix + '-barangay-option-' + barangayHighlight : null"
                   :disabled="!cityMunicipalityId"
                   :placeholder="cityMunicipalityId ? 'Search barangay (e.g. Bagua I, Poblacion)' : 'Select a city or municipality first.'"
                   class="input-box"
                   :class="!cityMunicipalityId ? 'bg-[var(--surface-muted-pill)] text-[var(--ink-muted)] cursor-not-allowed' : 'bg-[var(--surface-panel)]'"
                   x-model="barangayQuery"
                   @focus="openBarangayDropdown()"
                   @input="onBarangayInput()"
                   @keydown.arrow-down.prevent="moveHighlight('barangay', 1)"
                   @keydown.arrow-up.prevent="moveHighlight('barangay', -1)"
                   @keydown.enter="confirmHighlight('barangay', $event)"
                   @keydown.escape="closeDropdown('barangay', $event)"
                   :required="required && !legacyAddress">
            <div id="{{ $idPrefix }}-barangay-list"
                 role="listbox"
                 x-show="barangayOpen"
                 x-cloak
                 class="absolute left-0 right-0 top-[calc(100%+4px)] z-50 bg-[var(--surface-panel)] border border-[var(--border-panel)] rounded-xl shadow-xl max-h-56 overflow-y-auto py-1">
                <div x-show="!cityMunicipalityId" class="px-3.5 py-2.5 text-xs text-[var(--ink-muted)]">
                    Select a city or municipality first.
                </div>
                <div x-show="cityMunicipalityId && barangayLoading" class="px-3.5 py-2.5 text-xs text-[var(--ink-muted)]">
                    Searching locations...
                </div>
                <template x-for="(brgy, bIdx) in barangayResults" :key="brgy.id">
                    <button type="button"
                            role="option"
                            tabindex="-1"
                            :id="idPrefix + '-barangay-option-' + bIdx"
                            :aria-selected="String(barangayHighlight === bIdx)"
                            class="w-full text-left px-3.5 py-2 cursor-pointer border-0 transition-colors flex flex-col"
                            :class="(String(barangayId) === String(brgy.id) || barangayHighlight === bIdx) ? 'bg-[var(--surface-selected)] text-[var(--ink-primary)]' : 'bg-transparent text-[var(--ink-primary)] hover:bg-[var(--surface-hover)]'"
                            @mousedown.prevent @click="selectBarangay(brgy)">
                        <span class="text-sm font-semibold" x-text="brgy.name"></span>
                        <span class="text-xs text-[var(--ink-muted)] truncate" x-text="brgy.subtitle"></span>
                    </button>
                </template>
                <div x-show="cityMunicipalityId && !barangayLoading && barangayResults.length === 0"
                     class="px-3.5 py-2.5 text-xs text-[var(--ink-muted)]">
                    No matching locations found. Try another keyword.
                </div>
            </div>
            <p x-show="barangayInvalidHint && !barangayId && cityMunicipalityId"
               x-cloak
               class="text-xs text-[var(--status-danger-fg)] mt-1 mb-0">
                Please select a valid barangay.
            </p>
            @error('barangay_id')
                <p class="text-xs text-[var(--status-danger-fg)] mt-1 mb-0">{{ $message }}</p>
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
               class="input-box bg-[var(--surface-panel)]"
               x-model="streetAddress"
               placeholder="House No., Street, Purok, Sitio, Building, or Subdivision">
        @error('street_address')
            <p class="text-xs text-[var(--status-danger-fg)] mt-1 mb-0">{{ $message }}</p>
        @enderror
    </div>

    {{-- Live Complete Address Preview --}}
    <div x-show="completeAddressPreview"
         x-cloak
         class="rounded-lg border border-[var(--border-panel)] bg-[var(--status-success-bg)] px-3.5 py-2.5 flex flex-col gap-0.5">
        <span class="text-[11px] font-semibold uppercase tracking-wide text-[var(--status-success-fg)]">Complete Address</span>
        <span class="text-sm font-medium text-[var(--ink-primary)]" x-text="completeAddressPreview"></span>
    </div>

    @error('address')
        <p class="text-xs text-[var(--status-danger-fg)] m-0">{{ $message }}</p>
    @enderror
</div>
