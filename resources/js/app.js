import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.data('signaturePad', (initialPath = '') => ({
    drawing: false,
    sigPath: initialPath || '',
    pointFromEvent(e) {
        const rect = e.currentTarget.getBoundingClientRect();
        const x = Math.round(((e.clientX - rect.left) * 520) / (rect.width || 520));
        const y = Math.round(((e.clientY - rect.top) * 120) / (rect.height || 120));
        return `${x} ${y}`;
    },
    startDraw(e) {
        this.drawing = true;
        const pt = this.pointFromEvent(e);
        this.sigPath = `${this.sigPath} M${pt}`.trim();
    },
    moveDraw(e) {
        if (!this.drawing) {
            return;
        }
        const pt = this.pointFromEvent(e);
        this.sigPath = `${this.sigPath} L${pt}`;
    },
    endDraw() {
        this.drawing = false;
    },
    clearPad() {
        this.sigPath = '';
        if (typeof window.toast === 'function') {
            window.toast('Customer signature cleared.', 'info', 'Signature Cleared');
        }
    },
}));

function playScanTone(ok = true) {
    try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) {
            return;
        }
        const ctx = new AudioCtx();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = ok ? 'sine' : 'triangle';
        osc.frequency.value = ok ? 920 : 280;
        gain.gain.value = 0.05;
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + (ok ? 0.09 : 0.16));
        osc.onended = () => ctx.close().catch(() => {});
    } catch (_) {
        // Ignore audio restrictions
    }
}

/**
 * Same normalization as Part::findByScanCode(): trim, drop the QR "PART:" prefix, uppercase.
 */
function normalizeScanCode(raw) {
    let code = String(raw ?? '').trim();
    if (code.toUpperCase().startsWith('PART:')) {
        code = code.slice(5).trim();
    }
    return code.toUpperCase();
}

function partMatchesScan(part, code) {
    return code !== ''
        && (String(part.code ?? '').toUpperCase() === code || String(part.barcode ?? '').toUpperCase() === code);
}

const scanMessageClasses = {
    success: 'bg-[var(--status-success-bg)] text-[var(--status-success-fg)]',
    warning: 'bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)]',
    error: 'bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)]',
};

/**
 * Physical stock count by scanner: each scan of a part label adds one to that part's count.
 * Nothing is saved until staff select Save draft or Finalize.
 */
Alpine.data('stockCountScanner', (config = {}) => ({
    countItems: config.items || [],
    countOutsideParts: config.outsideParts || [],
    counts: config.counts || {},
    countScanCode: '',
    countScanMessage: '',
    countScanTone: 'success',
    lastCountedItemId: null,
    get uncountedCount() {
        return this.countItems.filter((item) => String(this.counts[item.id] ?? '').trim() === '').length;
    },
    countScan() {
        const code = normalizeScanCode(this.countScanCode);
        this.countScanCode = '';
        if (code === '') {
            return;
        }

        const item = this.countItems.find((candidate) => partMatchesScan(candidate, code));
        if (!item) {
            const outside = this.countOutsideParts.find((candidate) => partMatchesScan(candidate, code));
            this.lastCountedItemId = null;
            this.reportCountScan(outside ? `${outside.name} (${outside.code}) is not part of this count.` : `No part matches "${code}".`, 'error');
            return;
        }

        const current = parseInt(this.counts[item.id], 10);
        this.counts[item.id] = (Number.isNaN(current) ? 0 : current) + 1;
        this.lastCountedItemId = item.id;
        this.reportCountScan(`Counted ${item.name} (${item.code}): ${this.counts[item.id]}`, 'success');
        this.$nextTick(() => document.getElementById(`stock-count-row-${item.id}`)?.scrollIntoView({ block: 'nearest' }));
    },
    reportCountScan(message, tone) {
        this.countScanMessage = message;
        this.countScanTone = tone;
        playScanTone(tone === 'success');
    },
    get countScanMessageClass() {
        return scanMessageClasses[this.countScanTone];
    },
}));

/**
 * Repair ticket part scanning: the technician scans the part in hand. A part on the approved
 * estimate gets its install quantity filled in; any other part is flagged before it is recorded.
 * Installing still needs the Install Part button.
 */
Alpine.data('repairPartScanner', (config = {}) => ({
    scanParts: config.parts || [],
    quotedParts: config.quoted || {},
    neededPartNames: config.neededNames || [],
    partScanCode: '',
    partScanMessage: '',
    partScanTone: 'success',
    scannedQuantities: {},
    highlightedPartId: null,
    offeredPartId: null,
    partScan() {
        const code = normalizeScanCode(this.partScanCode);
        this.partScanCode = '';
        this.offeredPartId = null;
        this.highlightedPartId = null;
        if (code === '') {
            return;
        }

        const part = this.scanParts.find((candidate) => partMatchesScan(candidate, code));
        if (!part) {
            this.reportPartScan(`No part matches "${code}".`, 'error');
            return;
        }

        const quoted = this.quotedParts[part.id];
        if (quoted) {
            this.matchQuotedPart(part, quoted);
            return;
        }

        if (part.stock <= 0) {
            this.reportPartScan(`${part.name} (${part.code}) has no stock.`, 'error');
            return;
        }

        if (Object.keys(this.quotedParts).length > 0) {
            this.offeredPartId = part.id;
            const needed = this.neededPartNames.length ? ` This repair needs: ${this.neededPartNames.join(', ')}.` : '';
            this.reportPartScan(`${part.name} (${part.code}) is not on the approved estimate.${needed}`, 'warning');
            return;
        }

        this.openAddPartFor(part.id);
        this.reportPartScan(`Selected ${part.name} (${part.code}). Choose how it relates to the estimate, then select Install Part.`, 'success');
    },
    matchQuotedPart(part, quoted) {
        if (quoted.remaining <= 0) {
            this.reportPartScan(`${part.name} is already fully installed on this repair.`, 'warning');
            return;
        }
        if (quoted.installLimit <= 0) {
            this.reportPartScan(`${part.name} is on the estimate, but none is in stock.`, 'error');
            return;
        }

        const previous = this.scannedQuantities[part.id] || 0;
        if (previous >= quoted.installLimit) {
            this.highlightedPartId = String(part.id);
            this.reportPartScan(`All ${quoted.installLimit} ${part.name} already scanned. Select Install Part to record them.`, 'warning');
            return;
        }

        const quantity = previous + 1;
        this.scannedQuantities[part.id] = quantity;
        this.highlightedPartId = String(part.id);
        const input = document.getElementById(`install-quantity-${part.id}`);
        if (input) {
            input.value = quantity;
            input.scrollIntoView({ block: 'nearest' });
        }
        this.reportPartScan(`Matched ${part.name}: ${quantity} of ${quoted.remaining} needed. Select Install Part to record it.`, 'success');
    },
    openAddPartFor(partId) {
        this.offeredPartId = null;
        this.addPartOpen = true;
        this.damagedOpen = false;
        this.$nextTick(() => {
            const select = document.getElementById('ap-id');
            if (select) {
                select.value = String(partId);
                select.dispatchEvent(new Event('change'));
            }
            document.getElementById('ap-scope')?.focus();
        });
    },
    reportPartScan(message, tone) {
        this.partScanMessage = message;
        this.partScanTone = tone;
        playScanTone(tone === 'success');
    },
    get partScanMessageClass() {
        return scanMessageClasses[this.partScanTone];
    },
}));

Alpine.data('barcodeScanner', () => ({
    codeInput: '',
}));

Alpine.data('inventoryWorkbench', (config = {}) => ({
    canManage: Boolean(config.canManage),
    showValuation: Boolean(config.showValuation),
    defaultMarkupPercent: Number(config.defaultMarkupPercent ?? 10),
    partsMap: config.partsMap || {},
    partModal: false,
    editPart: null,
    draftCategory: 'Battery',
    draftCode: '',
    draftBarcode: '',
    draftCostPrice: 0,
    draftMarkupPercent: Number(config.defaultMarkupPercent ?? 10),
    draftPriceOverridden: false,
    draftOverridePrice: 0,
    draftOverrideReason: '',
    labelsModal: false,
    labelFilter: 'all',
    selectedLabelId: null,
    // Stock operation dialog (enter details -> review -> confirm)
    opModal: false,
    opType: 'receive',
    opStep: 'form',
    opPart: null,
    opQty: 1,
    opSupplier: '',
    opUnitCost: 0,
    opMarkup: Number(config.defaultMarkupPercent ?? 10),
    opDirection: 'in',
    opReason: '',
    opNotes: '',
    opReceiptReference: '',
    opError: '',
    // Part dialog (details + stock actions) and movement history dialog
    detailModal: false,
    detailPart: null,
    historyModal: false,
    historyPart: null,
    historyMovements: [],
    historyHasMore: false,
    historyLoading: false,
    historyError: '',
    /**
     * The search box doubles as the scanner input: an exact SKU or barcode match opens that
     * part's dialog; anything else submits the search and filters the table.
     */
    openScannedPart(event) {
        const input = event.target.elements.q;
        const code = normalizeScanCode(input?.value);
        const part = code === '' ? null : Object.values(this.partsMap).find((candidate) => partMatchesScan(candidate, code));
        if (!part) {
            return;
        }
        event.preventDefault();
        input.value = '';
        playScanTone(true);
        this.openDetail(part);
    },
    leaveDetailThen(open) {
        if (!this.detailModal) {
            open();
            return;
        }
        this.detailModal = false;
        this.$nextTick(open);
    },
    openDetail(part) {
        this.detailPart = this.partsMap[part.id] || part;
        this.detailModal = true;
    },
    openHistory(part) {
        this.leaveDetailThen(() => this.loadHistory(part));
    },
    async loadHistory(part) {
        this.historyPart = this.partsMap[part.id] || part;
        this.historyMovements = [];
        this.historyHasMore = false;
        this.historyError = '';
        this.historyLoading = true;
        this.historyModal = true;

        const partId = this.historyPart.id;
        try {
            const response = await fetch(`/parts/${partId}/movements`, {
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            const data = await response.json();
            if (this.historyPart?.id === partId) {
                this.historyMovements = data.movements || [];
                this.historyHasMore = Boolean(data.has_more);
            }
        } catch (_) {
            if (this.historyPart?.id === partId) {
                this.historyError = 'Could not load the movement history. Close and try again.';
            }
        } finally {
            if (this.historyPart?.id === partId) {
                this.historyLoading = false;
            }
        }
    },
    openOperation(type, part) {
        this.leaveDetailThen(() => {
            const live = this.partsMap[part.id] || part;
            this.opType = type;
            this.opStep = 'form';
            this.opPart = live;
            this.opQty = 1;
            this.opSupplier = live.supplier_name || '';
            this.opUnitCost = Number(live.cost_price ?? 0);
            this.opMarkup = Number(live.markup_percent ?? this.defaultMarkupPercent);
            this.opDirection = 'in';
            this.opReason = '';
            this.opNotes = '';
            this.opReceiptReference = '';
            this.opError = '';
            this.opModal = true;
        });
    },
    opTitle() {
        return {
            receive: 'Receive stock',
            damaged: 'Mark damaged / DOA',
            adjust: 'Stock adjustment',
        }[this.opType] || 'Inventory operation';
    },
    opPredictedStock() {
        if (!this.opPart) return 0;
        const current = Number(this.opPart.stock_quantity || 0);
        const qty = Math.max(1, parseInt(this.opQty, 10) || 1);
        const isAdd = this.opType === 'receive' || (this.opType === 'adjust' && this.opDirection === 'in');
        return isAdd ? current + qty : current - qty;
    },
    opReceiveSellingPrice() {
        const cost = Math.max(0, Number(this.opUnitCost) || 0);
        const markup = Math.max(0, Number(this.opMarkup) || 0);
        return Math.round(cost * (1 + markup / 100) * 100) / 100;
    },
    opReceiveTotalCost() {
        const cost = Math.max(0, Number(this.opUnitCost) || 0);
        const qty = Math.max(1, parseInt(this.opQty, 10) || 1);
        return Math.round(cost * qty * 100) / 100;
    },
    opFormAction() {
        return this.opPart ? `/parts/${this.opPart.id}/stock` : '#';
    },
    opBackendType() {
        return {
            receive: 'in',
            damaged: 'damaged',
            adjust: 'adjustment',
        }[this.opType] || 'in';
    },
    advanceToConfirm() {
        this.opError = '';
        const qty = parseInt(this.opQty, 10) || 0;
        if (qty < 1) {
            this.opError = 'Quantity must be at least 1.';
            return;
        }
        if ((this.opType === 'damaged' || this.opType === 'adjust') && !this.opReason.trim()) {
            this.opError = 'Please enter a reason for this stock movement.';
            return;
        }
        if (this.opPredictedStock() < 0) {
            this.opError = `Cannot deduct ${qty} — only ${this.opPart.stock_quantity} available in stock.`;
            return;
        }
        this.opStep = 'confirm';
    },
    calculatedSellingPrice() {
        const cost = Math.max(0, Number(this.draftCostPrice) || 0);
        const markup = Math.max(0, Number(this.draftMarkupPercent) || 0);
        return Math.round(cost * (1 + markup / 100) * 100) / 100;
    },
    effectiveSellingPrice() {
        if (this.draftPriceOverridden) {
            return Math.max(0, Math.round((Number(this.draftOverridePrice) || 0) * 100) / 100);
        }
        return this.calculatedSellingPrice();
    },
    calculatedMarkupAmount() {
        const cost = Math.max(0, Number(this.draftCostPrice) || 0);
        return Math.round((this.effectiveSellingPrice() - cost) * 100) / 100;
    },
    calculatedProfitMargin() {
        const sell = this.effectiveSellingPrice();
        if (sell <= 0) {
            return 0;
        }
        const cost = Math.max(0, Number(this.draftCostPrice) || 0);
        return Math.round(((sell - cost) / sell) * 1000) / 10;
    },
    openAdd(prefillCode = '') {
        this.editPart = null;
        this.draftCategory = 'Battery';
        this.draftCode = '';
        this.draftBarcode = prefillCode ? String(prefillCode).toUpperCase() : '';
        this.draftCostPrice = 0;
        this.draftMarkupPercent = this.defaultMarkupPercent;
        this.draftPriceOverridden = false;
        this.draftOverridePrice = 0;
        this.draftOverrideReason = '';
        this.partModal = true;
    },
    openEdit(part) {
        this.leaveDetailThen(() => this.showEditForm(part));
    },
    showEditForm(part) {
        this.editPart = part;
        this.draftCategory = part.category || 'LCD';
        this.draftCode = part.code || '';
        this.draftBarcode = part.barcode || '';
        this.draftCostPrice = Number(part.cost_price ?? part.unit_price ?? 0);
        this.draftMarkupPercent = part.markup_percent !== null && part.markup_percent !== undefined
            ? Number(part.markup_percent)
            : this.defaultMarkupPercent;
        this.draftPriceOverridden = Boolean(part.is_price_overridden);
        this.draftOverridePrice = Number(part.unit_price ?? this.calculatedSellingPrice());
        this.draftOverrideReason = part.price_override_reason || '';
        this.partModal = true;
    },
    openLabels(partId = null) {
        this.leaveDetailThen(() => {
            this.selectedLabelId = partId;
            this.labelFilter = partId !== null ? 'single' : 'all';
            this.labelsModal = true;
        });
    },
    shouldShowLabel(partId, category) {
        if (this.labelFilter === 'single') {
            return this.selectedLabelId === partId;
        }
        return this.labelFilter === 'all' || category === this.labelFilter;
    },
    formatCurrency(val) {
        const num = Number(val || 0);
        return `₱${num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    },
}));

const createEmptyIntakeDevice = () => ({
    existing_device_id: '',
    type: 'Phone',
    brand_model: '',
    physical_condition: '',
    color: '',
    intake_notes: '',
    problem_description: '',
    agreed_estimate: '',
    previewUrl: '',
    has_previous_repair: 'no',
    previous_problem: '',
    previous_repair_performed: '',
    previous_repair_date: '',
    previous_repair_provider: '',
    is_same_problem: '',
    additional_info: '',
});

const formatPhilippineAddressPreview = ({
    streetAddress = '',
    barangayName = '',
    cityMunicipalityName = '',
    cityIsIndependent = false,
    provinceName = '',
    regionShortName = '',
}) => {
    const isPlaceholder = (val) => ['n/a', 'na', 'null', 'undefined', 'none', 'not applicable'].includes(String(val || '').trim().toLowerCase());
    const parts = [];

    const cleanStreet = String(streetAddress || '').replace(/\s+/g, ' ').trim().replace(/,+\s*$/, '');
    if (cleanStreet && !isPlaceholder(cleanStreet)) {
        parts.push(cleanStreet);
    }

    const cleanBrgy = String(barangayName || '').trim();
    if (cleanBrgy && !isPlaceholder(cleanBrgy)) {
        if (/^(barangay|brgy\.?)\b/i.test(cleanBrgy)) {
            parts.push(cleanBrgy.replace(/^brgy\.?\s+/i, 'Barangay '));
        } else {
            parts.push(`Barangay ${cleanBrgy}`);
        }
    }

    const cleanCity = String(cityMunicipalityName || '').trim();
    if (cleanCity && !isPlaceholder(cleanCity)) {
        parts.push(cleanCity);
    }

    const cleanProvince = String(provinceName || '').trim();
    if (cleanProvince && !cityIsIndependent && !isPlaceholder(cleanProvince) && cleanProvince.toLowerCase() !== cleanCity.toLowerCase()) {
        parts.push(cleanProvince);
    }

    const cleanRegion = String(regionShortName || '').trim();
    if (cleanRegion && !isPlaceholder(cleanRegion)) {
        parts.push(cleanRegion);
    }

    if (parts.length > 0) {
        parts.push('Philippines');
    }

    const deduped = [];
    let prev = '';
    for (const part of parts) {
        const cleaned = part.replace(/^[,\s]+|[,\s]+$/g, '');
        if (!cleaned || isPlaceholder(cleaned)) {
            continue;
        }
        const lower = cleaned.toLowerCase();
        if (lower === prev) {
            continue;
        }
        deduped.push(cleaned);
        prev = lower;
    }

    return deduped.join(', ');
};

const extractCustomerAddressState = (customer) => {
    if (!customer || typeof customer !== 'object') {
        return {
            region_id: null,
            region_name: '',
            region_short_name: '',
            province_id: null,
            province_name: '',
            province_applicable: true,
            city_municipality_id: null,
            city_municipality_name: '',
            city_is_independent: false,
            barangay_id: null,
            barangay_name: '',
            street_address: '',
            formatted_address: '',
            address_needs_review: false,
        };
    }

    const region = customer.region || null;
    const province = customer.province || null;
    const city = customer.city_municipality || customer.cityMunicipality || null;
    const barangay = customer.barangay || null;
    const cityIsIndep = Boolean(city?.is_independent);
    const regionShort = region?.short_name || region?.name || '';
    const provinceApplicable = city
        ? (!cityIsIndep && Boolean(province || customer.province_id))
        : (regionShort !== 'NCR');

    const primaryAddr = Array.isArray(customer.addresses) && customer.addresses.length > 0
        ? (customer.addresses.find((a) => Boolean(a.is_primary))?.address || customer.addresses[0]?.address || '')
        : '';

    return {
        region_id: customer.region_id ?? region?.id ?? null,
        region_name: region?.name || '',
        region_short_name: regionShort,
        province_id: cityIsIndep ? null : (customer.province_id ?? province?.id ?? null),
        province_name: cityIsIndep ? '' : (province?.name || ''),
        province_applicable: provinceApplicable,
        city_municipality_id: customer.city_municipality_id ?? city?.id ?? null,
        city_municipality_name: city?.name || '',
        city_is_independent: cityIsIndep,
        barangay_id: customer.barangay_id ?? barangay?.id ?? null,
        barangay_name: barangay?.name || '',
        street_address: customer.street_address || '',
        formatted_address: customer.address || primaryAddr || '',
        address_needs_review: Boolean(customer.address_needs_review),
    };
};

Alpine.data('philippineAddressPicker', (config = {}) => {
    const endpoints = config.endpoints || {};
    const initial = config.initial || {};
    const listenEvent = config.listenEvent || '';
    const idPrefix = config.idPrefix || 'ph-addr';

    return {
        idPrefix,
        required: config.required !== false,
        endpoints,

        // Selected PSGC IDs (submitted to backend)
        regionId: initial.region_id || '',
        provinceId: initial.province_id || '',
        cityMunicipalityId: initial.city_municipality_id || '',
        barangayId: initial.barangay_id || '',

        // Displayed labels / search inputs
        globalQuery: '',
        regionQuery: initial.region_short_name || initial.region_name || '',
        regionFullName: initial.region_name || '',
        regionShortName: initial.region_short_name || initial.region_name || '',
        provinceQuery: initial.province_name || '',
        cityQuery: initial.city_municipality_name || '',
        barangayQuery: initial.barangay_name || '',
        streetAddress: initial.street_address || '',

        // State flags
        regionAutoSelected: false,
        provinceAutoSelected: false,
        provinceApplicable: initial.province_applicable !== false,
        cityIsIndependent: Boolean(initial.city_is_independent),
        legacyAddress: initial.formatted_address || '',
        addressNeedsReview: Boolean(initial.address_needs_review),
        barangayInvalidHint: false,

        // Dropdown open / loading / results / highlight states
        globalOpen: false,
        globalLoading: false,
        globalResults: [],
        globalHighlight: -1,
        globalSearched: false,

        regionOpen: false,
        regionLoading: false,
        regionResults: [],
        regionHighlight: -1,

        provinceOpen: false,
        provinceLoading: false,
        provinceResults: [],
        provinceHighlight: -1,

        cityOpen: false,
        cityLoading: false,
        cityResults: [],
        cityHighlight: -1,

        barangayOpen: false,
        barangayLoading: false,
        barangayResults: [],
        barangayHighlight: -1,

        // Debounce timers, abort controllers, and sequence tokens for stale-response protection
        _timers: {},
        _controllers: {},
        _seq: { global: 0, region: 0, province: 0, city: 0, barangay: 0 },
        _hydrateHandler: null,

        init() {
            if (listenEvent) {
                this._hydrateHandler = (event) => {
                    this.hydrate(event?.detail || {});
                };
                window.addEventListener(listenEvent, this._hydrateHandler);
            }
        },

        destroy() {
            if (listenEvent && this._hydrateHandler) {
                window.removeEventListener(listenEvent, this._hydrateHandler);
            }
            Object.values(this._timers).forEach((t) => clearTimeout(t));
            Object.values(this._controllers).forEach((c) => c?.abort());
        },

        get completeAddressPreview() {
            if (!this.regionId && !this.cityMunicipalityId && !this.barangayId) {
                return '';
            }
            return formatPhilippineAddressPreview({
                streetAddress: this.streetAddress,
                barangayName: this.barangayId ? this.barangayQuery : '',
                cityMunicipalityName: this.cityMunicipalityId ? this.cityQuery : '',
                cityIsIndependent: this.cityIsIndependent,
                provinceName: (this.provinceApplicable && this.provinceId) ? this.provinceQuery : '',
                regionShortName: this.regionId ? (this.regionShortName || this.regionQuery) : '',
            });
        },

        get submittedAddressSnapshot() {
            return this.completeAddressPreview || this.legacyAddress || '';
        },

        hydrate(state = {}) {
            this.closeAllDropdowns();
            this.globalQuery = '';
            this.globalResults = [];
            this.globalSearched = false;
            this.regionId = state.region_id || '';
            this.regionFullName = state.region_name || '';
            this.regionShortName = state.region_short_name || state.region_name || '';
            this.regionQuery = this.regionShortName;
            this.cityIsIndependent = Boolean(state.city_is_independent);
            this.provinceApplicable = state.province_applicable !== false && !this.cityIsIndependent;
            this.provinceId = this.provinceApplicable ? (state.province_id || '') : '';
            this.provinceQuery = this.provinceApplicable ? (state.province_name || '') : '';
            this.cityMunicipalityId = state.city_municipality_id || '';
            this.cityQuery = state.city_municipality_name || '';
            this.barangayId = state.barangay_id || '';
            this.barangayQuery = state.barangay_name || '';
            this.streetAddress = state.street_address || '';
            this.legacyAddress = state.formatted_address || '';
            this.addressNeedsReview = Boolean(state.address_needs_review);
            this.regionAutoSelected = false;
            this.provinceAutoSelected = false;
            this.barangayInvalidHint = false;
        },

        closeAllDropdowns(except = '') {
            if (except !== 'global') this.globalOpen = false;
            if (except !== 'region') this.regionOpen = false;
            if (except !== 'province') this.provinceOpen = false;
            if (except !== 'city') this.cityOpen = false;
            if (except !== 'barangay') this.barangayOpen = false;
        },

        _debounce(key, fn, delay = 280) {
            if (this._timers[key]) {
                clearTimeout(this._timers[key]);
            }
            this._timers[key] = setTimeout(fn, delay);
        },

        async _fetchJson(key, url) {
            if (this._controllers[key]) {
                this._controllers[key].abort();
            }
            const controller = new AbortController();
            this._controllers[key] = controller;
            this._seq[key] = (this._seq[key] || 0) + 1;
            const currentSeq = this._seq[key];

            try {
                const res = await fetch(url, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: controller.signal,
                });
                if (!res.ok) {
                    return null;
                }
                const payload = await res.json();
                if (currentSeq !== this._seq[key]) {
                    return null;
                }
                return payload;
            } catch (err) {
                if (err?.name === 'AbortError') {
                    return null;
                }
                return null;
            }
        },

        // --- 1. Global Search Address ---
        onGlobalInput() {
            this.globalHighlight = -1;
            const q = String(this.globalQuery || '').trim();
            if (q.length < 2) {
                this.globalResults = [];
                this.globalLoading = false;
                this.globalSearched = false;
                this.globalOpen = false;
                return;
            }
            this.closeAllDropdowns('global');
            this.globalOpen = true;
            this.globalLoading = true;
            this._debounce('global', () => this.fetchGlobalResults(q), 280);
        },

        async fetchGlobalResults(query) {
            if (!this.endpoints.search) {
                this.globalLoading = false;
                return;
            }
            const params = new URLSearchParams({ q: query, limit: '12' });
            const json = await this._fetchJson('global', `${this.endpoints.search}?${params.toString()}`);
            if (json === null) {
                return;
            }
            this.globalResults = Array.isArray(json.data) ? json.data : [];
            this.globalLoading = false;
            this.globalSearched = true;
            this.globalHighlight = this.globalResults.length > 0 ? 0 : -1;
        },

        selectGlobalItem(item) {
            if (!item) {
                return;
            }
            this.globalOpen = false;
            this.globalHighlight = -1;
            this.globalQuery = item.label || '';
            this.barangayInvalidHint = false;
            this.addressNeedsReview = false;

            // Always populate region
            this.regionId = item.region_id || '';
            this.regionFullName = item.region_name || '';
            this.regionShortName = item.region_short_name || item.region_name || '';
            this.regionQuery = this.regionShortName;
            this.regionAutoSelected = item.type !== 'region';

            if (item.type === 'region') {
                this.cityIsIndependent = false;
                this.provinceApplicable = item.province_applicable !== false;
                this.provinceId = '';
                this.provinceQuery = '';
                this.provinceAutoSelected = false;
                this.cityMunicipalityId = '';
                this.cityQuery = '';
                this.barangayId = '';
                this.barangayQuery = '';
                this.$nextTick(() => {
                    const nextId = this.provinceApplicable ? `${this.idPrefix}-province` : `${this.idPrefix}-city`;
                    document.getElementById(nextId)?.focus();
                });
                return;
            }

            if (item.type === 'province') {
                this.cityIsIndependent = false;
                this.provinceApplicable = true;
                this.provinceId = item.province_id || '';
                this.provinceQuery = item.province_name || '';
                this.provinceAutoSelected = false;
                this.cityMunicipalityId = '';
                this.cityQuery = '';
                this.barangayId = '';
                this.barangayQuery = '';
                this.$nextTick(() => {
                    document.getElementById(`${this.idPrefix}-city`)?.focus();
                });
                return;
            }

            if (item.type === 'city_municipality') {
                this.cityIsIndependent = Boolean(item.city_is_independent);
                this.provinceApplicable = !this.cityIsIndependent && Boolean(item.province_id);
                this.provinceId = this.provinceApplicable ? (item.province_id || '') : '';
                this.provinceQuery = this.provinceApplicable ? (item.province_name || '') : '';
                this.provinceAutoSelected = this.provinceApplicable;
                this.cityMunicipalityId = item.city_municipality_id || '';
                this.cityQuery = item.city_municipality_name || item.label || '';
                this.barangayId = '';
                this.barangayQuery = '';
                this.$nextTick(() => {
                    document.getElementById(`${this.idPrefix}-barangay`)?.focus();
                    this.openBarangayDropdown();
                });
                return;
            }

            if (item.type === 'barangay') {
                this.cityIsIndependent = Boolean(item.city_is_independent);
                this.provinceApplicable = !this.cityIsIndependent && Boolean(item.province_id);
                this.provinceId = this.provinceApplicable ? (item.province_id || '') : '';
                this.provinceQuery = this.provinceApplicable ? (item.province_name || '') : '';
                this.provinceAutoSelected = this.provinceApplicable;
                this.cityMunicipalityId = item.city_municipality_id || '';
                this.cityQuery = item.city_municipality_name || '';
                this.barangayId = item.barangay_id || '';
                this.barangayQuery = item.barangay_name || item.label || '';
                this.$nextTick(() => {
                    document.getElementById(`${this.idPrefix}-street`)?.focus();
                });
            }
        },

        // --- 2. Region Combobox ---
        openRegionDropdown() {
            this.closeAllDropdowns('region');
            this.regionOpen = true;
            this.fetchRegions(this.regionId ? '' : this.regionQuery);
        },

        onRegionInput() {
            this.regionId = '';
            this.regionFullName = '';
            this.regionShortName = '';
            this.regionAutoSelected = false;
            this.regionHighlight = -1;
            this.closeAllDropdowns('region');
            this.regionOpen = true;
            this._debounce('region', () => this.fetchRegions(this.regionQuery), 220);
        },

        async fetchRegions(query = '') {
            if (!this.endpoints.regions) {
                return;
            }
            this.regionLoading = true;
            const params = new URLSearchParams();
            if (String(query || '').trim()) {
                params.set('q', String(query).trim());
            }
            const json = await this._fetchJson('region', `${this.endpoints.regions}?${params.toString()}`);
            if (json === null) {
                return;
            }
            this.regionResults = Array.isArray(json.data) ? json.data : [];
            this.regionLoading = false;
            this.regionHighlight = this.regionResults.length > 0 ? 0 : -1;
        },

        selectRegion(region) {
            if (!region) {
                return;
            }
            const changed = String(this.regionId) !== String(region.id);
            this.regionId = region.id;
            this.regionFullName = region.name || '';
            this.regionShortName = region.short_name || region.name || '';
            this.regionQuery = this.regionShortName;
            this.regionAutoSelected = false;
            this.regionOpen = false;
            this.regionHighlight = -1;

            if (changed) {
                this.cityIsIndependent = false;
                this.provinceApplicable = region.has_provinces !== false;
                this.provinceId = '';
                this.provinceQuery = '';
                this.provinceAutoSelected = false;
                this.cityMunicipalityId = '';
                this.cityQuery = '';
                this.barangayId = '';
                this.barangayQuery = '';
                this.barangayInvalidHint = false;
            }
        },

        // --- 3. Province Combobox ---
        openProvinceDropdown() {
            if (!this.provinceApplicable || !this.regionId) {
                return;
            }
            this.closeAllDropdowns('province');
            this.provinceOpen = true;
            this.fetchProvinces(this.provinceId ? '' : this.provinceQuery);
        },

        onProvinceInput() {
            if (!this.provinceApplicable || !this.regionId) {
                return;
            }
            this.provinceId = '';
            this.provinceAutoSelected = false;
            this.provinceHighlight = -1;
            this.closeAllDropdowns('province');
            this.provinceOpen = true;
            this._debounce('province', () => this.fetchProvinces(this.provinceQuery), 220);
        },

        async fetchProvinces(query = '') {
            if (!this.endpoints.provinces || !this.regionId) {
                return;
            }
            this.provinceLoading = true;
            const params = new URLSearchParams({ region_id: String(this.regionId) });
            if (String(query || '').trim()) {
                params.set('q', String(query).trim());
            }
            const json = await this._fetchJson('province', `${this.endpoints.provinces}?${params.toString()}`);
            if (json === null) {
                return;
            }
            this.provinceResults = Array.isArray(json.data) ? json.data : [];
            if (json.meta && json.meta.province_applicable === false) {
                this.provinceApplicable = false;
            }
            this.provinceLoading = false;
            this.provinceHighlight = this.provinceResults.length > 0 ? 0 : -1;
        },

        selectProvince(province) {
            if (!province) {
                return;
            }
            const changed = String(this.provinceId) !== String(province.id);
            this.provinceId = province.id;
            this.provinceQuery = province.name || '';
            this.provinceAutoSelected = false;
            this.provinceApplicable = true;
            this.provinceOpen = false;
            this.provinceHighlight = -1;

            if (changed) {
                this.cityIsIndependent = false;
                this.cityMunicipalityId = '';
                this.cityQuery = '';
                this.barangayId = '';
                this.barangayQuery = '';
                this.barangayInvalidHint = false;
            }
        },

        // --- 4. City / Municipality Combobox ---
        openCityDropdown() {
            this.closeAllDropdowns('city');
            this.cityOpen = true;
            this.fetchCities(this.cityMunicipalityId ? '' : this.cityQuery);
        },

        onCityInput() {
            this.cityMunicipalityId = '';
            this.cityIsIndependent = false;
            this.barangayId = '';
            this.barangayQuery = '';
            this.barangayResults = [];
            this.barangayInvalidHint = false;
            this.cityHighlight = -1;
            this.closeAllDropdowns('city');
            this.cityOpen = true;
            this._debounce('city', () => this.fetchCities(this.cityQuery), 240);
        },

        async fetchCities(query = '') {
            if (!this.endpoints.cities) {
                return;
            }
            const trimmed = String(query || '').trim();
            if (!this.regionId && !this.provinceId && trimmed.length < 2) {
                this.cityResults = [];
                this.cityLoading = false;
                return;
            }
            this.cityLoading = true;
            const params = new URLSearchParams();
            if (this.regionId) {
                params.set('region_id', String(this.regionId));
            }
            if (this.provinceId && this.provinceApplicable) {
                params.set('province_id', String(this.provinceId));
            }
            if (trimmed) {
                params.set('q', trimmed);
            }
            const json = await this._fetchJson('city', `${this.endpoints.cities}?${params.toString()}`);
            if (json === null) {
                return;
            }
            this.cityResults = Array.isArray(json.data) ? json.data : [];
            this.cityLoading = false;
            this.cityHighlight = this.cityResults.length > 0 ? 0 : -1;
        },

        selectCity(city) {
            if (!city) {
                return;
            }
            const changed = String(this.cityMunicipalityId) !== String(city.id);
            this.cityMunicipalityId = city.id;
            this.cityQuery = city.name || '';
            this.cityIsIndependent = Boolean(city.is_independent);
            this.cityOpen = false;
            this.cityHighlight = -1;

            // Auto-populate parent Region & Province (or disable Province for independent cities / NCR)
            if (city.region_id) {
                const regionWasEmpty = !this.regionId;
                this.regionId = city.region_id;
                this.regionFullName = city.region_name || '';
                this.regionShortName = city.region_short_name || city.region_name || '';
                this.regionQuery = this.regionShortName;
                if (regionWasEmpty) {
                    this.regionAutoSelected = true;
                }
            }

            if (this.cityIsIndependent || !city.province_id) {
                this.provinceApplicable = false;
                this.provinceId = '';
                this.provinceQuery = '';
                this.provinceAutoSelected = false;
            } else {
                const provWasEmpty = !this.provinceId;
                this.provinceApplicable = true;
                this.provinceId = city.province_id;
                this.provinceQuery = city.province_name || '';
                if (provWasEmpty) {
                    this.provinceAutoSelected = true;
                }
            }

            if (changed) {
                this.barangayId = '';
                this.barangayQuery = '';
                this.barangayInvalidHint = false;
                this.$nextTick(() => {
                    document.getElementById(`${this.idPrefix}-barangay`)?.focus();
                    this.openBarangayDropdown();
                });
            }
        },

        // --- 5. Barangay Combobox ---
        openBarangayDropdown() {
            if (!this.cityMunicipalityId) {
                this.barangayOpen = true;
                return;
            }
            this.closeAllDropdowns('barangay');
            this.barangayOpen = true;
            this.fetchBarangays(this.barangayId ? '' : this.barangayQuery);
        },

        onBarangayInput() {
            this.barangayId = '';
            this.barangayHighlight = -1;
            this.barangayInvalidHint = Boolean(String(this.barangayQuery || '').trim());
            if (!this.cityMunicipalityId) {
                this.barangayOpen = true;
                return;
            }
            this.closeAllDropdowns('barangay');
            this.barangayOpen = true;
            this._debounce('barangay', () => this.fetchBarangays(this.barangayQuery), 220);
        },

        async fetchBarangays(query = '') {
            if (!this.endpoints.barangays || !this.cityMunicipalityId) {
                this.barangayResults = [];
                this.barangayLoading = false;
                return;
            }
            this.barangayLoading = true;
            const params = new URLSearchParams({
                city_municipality_id: String(this.cityMunicipalityId),
            });
            if (String(query || '').trim()) {
                params.set('q', String(query).trim());
            }
            const json = await this._fetchJson('barangay', `${this.endpoints.barangays}?${params.toString()}`);
            if (json === null) {
                return;
            }
            this.barangayResults = Array.isArray(json.data) ? json.data : [];
            this.barangayLoading = false;
            this.barangayHighlight = this.barangayResults.length > 0 ? 0 : -1;
        },

        selectBarangay(barangay) {
            if (!barangay) {
                return;
            }
            this.barangayId = barangay.id;
            this.barangayQuery = barangay.name || '';
            this.barangayInvalidHint = false;
            this.addressNeedsReview = false;
            this.barangayOpen = false;
            this.barangayHighlight = -1;

            // Keep Manila SubMun synchronized if parent Manila city was initially selected
            if (barangay.city_municipality_id && String(barangay.city_municipality_id) !== String(this.cityMunicipalityId)) {
                this.cityMunicipalityId = barangay.city_municipality_id;
                this.cityQuery = barangay.city_municipality_name || this.cityQuery;
            }
        },

        // --- Keyboard navigation helpers ---
        closeDropdown(field, event) {
            const openKey = `${field}Open`;
            if (this[openKey]) {
                event.preventDefault();
                this[openKey] = false;
            }
        },

        moveHighlight(field, delta) {
            const resultsKey = `${field}Results`;
            const highlightKey = `${field}Highlight`;
            const openKey = `${field}Open`;
            const list = this[resultsKey] || [];
            if (this[`${field}Loading`] || !list.length) {
                this[highlightKey] = -1;
                return;
            }
            this[openKey] = true;
            const next = this[highlightKey] + delta;
            this[highlightKey] = next < 0 ? list.length - 1 : (next >= list.length ? 0 : next);
            this.$nextTick(() => {
                document.getElementById(`${this.idPrefix}-${field}-option-${this[highlightKey]}`)
                    ?.scrollIntoView({ block: 'nearest' });
            });
        },

        confirmHighlight(field, event) {
            const resultsKey = `${field}Results`;
            const highlightKey = `${field}Highlight`;
            const openKey = `${field}Open`;
            const list = this[resultsKey] || [];
            if (!this[openKey]) {
                return;
            }
            event.preventDefault();
            if (this[`${field}Loading`] || !list.length) {
                return;
            }
            const idx = this[highlightKey] >= 0 ? this[highlightKey] : 0;
            const item = list[idx];
            if (!item) {
                return;
            }
            if (field === 'global') this.selectGlobalItem(item);
            if (field === 'region') this.selectRegion(item);
            if (field === 'province') this.selectProvince(item);
            if (field === 'city') this.selectCity(item);
            if (field === 'barangay') this.selectBarangay(item);
        },
    };
});

Alpine.data('intakeBuilder', (customerLookupUrl, prefillCustomer, oldState, prefillInquiry, prefillDeviceId, inquiryReview, canSelectExistingCustomer) => {
    const restoredMode = !canSelectExistingCustomer || oldState.mode === 'new' || (prefillInquiry && !prefillCustomer && oldState.mode !== 'existing')
        ? 'new'
        : 'existing';
    const restoreContactInput = !prefillInquiry || restoredMode === 'new';
    const inquiryAddress = { ...extractCustomerAddressState(null), formatted_address: prefillInquiry?.customer_address || '' };
    const compareText = (value) => String(value || '').trim().replace(/\s+/g, ' ').toLowerCase();
    const compareMobile = (value) => {
        const digits = String(value || '').replace(/\D/g, '');
        if (/^09\d{9}$/.test(digits)) return '63' + digits.slice(1);
        if (/^9\d{9}$/.test(digits)) return '63' + digits;
        return digits;
    };
    let customerSearchRequest;

    const initialDevice = createEmptyIntakeDevice();
    if (prefillInquiry) {
        initialDevice.type = ['Phone', 'Tablet', 'Laptop', 'Other'].includes(prefillInquiry.device_type)
            ? prefillInquiry.device_type
            : 'Phone';
        initialDevice.brand_model = [prefillInquiry.device_brand, prefillInquiry.device_model]
            .filter(Boolean)
            .join(' ')
            .trim();
        initialDevice.problem_description = prefillInquiry.problem_description || '';
    }

    const returningDevice = prefillCustomer?.devices?.find((device) => device.id === prefillDeviceId);
    if (returningDevice && !prefillInquiry) {
        initialDevice.existing_device_id = returningDevice.id;
        initialDevice.type = returningDevice.type;
        initialDevice.brand_model = returningDevice.brand_model;
    }

    let nextDeviceKey = 0;
    const makeDevice = (values = {}) => ({
        ...createEmptyIntakeDevice(),
        ...values,
        agreed_estimate: values.agreed_estimate ?? '',
        estimate_agreed: String(values.estimate_agreed ?? '') === '1',
        key: ++nextDeviceKey,
    });

    return {
        mode: restoredMode,
        searchQuery: '',
        clientError: '',
        selectedCustomerId: restoredMode === 'existing' ? (prefillCustomer?.id ?? '') : '',
        selectedCustomerDevices: restoredMode === 'existing' ? (prefillCustomer?.devices ?? []) : [],
        customerName: (restoreContactInput ? oldState.name : null) ?? prefillCustomer?.name ?? prefillInquiry?.customer_name ?? '',
        customerMobile: (restoreContactInput ? oldState.mobile : null) ?? prefillCustomer?.mobile ?? (prefillCustomer ? '' : prefillInquiry?.customer_phone ?? ''),
        customerEmail: (restoreContactInput ? oldState.email : null) ?? prefillCustomer?.email ?? (prefillCustomer ? '' : prefillInquiry?.customer_email ?? ''),
        savedCustomerAddress: extractCustomerAddressState(prefillCustomer).formatted_address,
        customerConfirmed: false,
        submitting: false,
        customers: [],
        customerLoading: false,
        customerLookupFailed: false,
        devices: oldState?.devices?.length ? oldState.devices.map(makeDevice) : [makeDevice(initialDevice)],
        get usesSavedContact() {
            return Boolean(prefillInquiry) && this.mode === 'existing';
        },
        get needsCustomerConfirmation() {
            if (!prefillInquiry) return false;
            if (this.mode === 'new') return inquiryReview.hasCandidates;
            return Boolean(this.selectedCustomerId) && String(this.selectedCustomerId) !== String(inquiryReview.verifiedId);
        },
        get customerDifferences() {
            if (!this.usesSavedContact || !this.selectedCustomerId) return [];
            return [
                ['Full name', prefillInquiry.customer_name, this.customerName, compareText],
                ['Mobile', prefillInquiry.customer_phone, this.customerMobile, compareMobile],
                ['Email', prefillInquiry.customer_email, this.customerEmail, compareText],
                ['Address', prefillInquiry.customer_address, this.savedCustomerAddress, compareText],
            ].filter(([, submitted, saved, normalize]) => normalize(submitted) !== '' && normalize(submitted) !== normalize(saved))
                .map(([label, submitted, saved]) => ({ label, submitted, saved }));
        },
        customerOptionDetails(customer) {
            const devices = customer.devices?.length || 0;
            return [
                customer.mobile || 'no mobile',
                prefillInquiry ? customer.email : (devices ? devices + (devices === 1 ? ' device' : ' devices') : ''),
            ].filter(Boolean).join(' · ');
        },
        get filteredCustomers() {
            return this.customers;
        },
        async searchCustomers() {
            customerSearchRequest?.abort();
            const search = this.searchQuery.trim();
            if (!search && inquiryReview.candidates.length > 0) {
                this.customers = inquiryReview.candidates;
                this.customerLoading = false;
                this.customerLookupFailed = false;
                return;
            }
            const request = new AbortController();
            customerSearchRequest = request;
            this.customerLookupFailed = false;
            this.customerLoading = true;
            try {
                const url = new URL(customerLookupUrl, window.location.origin);
                if (search) url.searchParams.set('q', search);
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
                if (!response.ok) throw new Error('Customer lookup failed');
                const customers = await response.json();
                if (this.searchQuery.trim() === search && this.customerOpen) this.customers = customers;
            } catch (error) {
                if (!request.signal.aborted) this.customerLookupFailed = true;
            } finally {
                if (customerSearchRequest === request) this.customerLoading = false;
            }
        },
        customerOpen: false,
        customerHighlight: -1,
        editCustomerSearch() {
            customerSearchRequest?.abort();
            this.customerOpen = true;
            this.customerHighlight = -1;
            this.customers = [];
            if (prefillInquiry && this.selectedCustomerId) {
                this.clearCustomerSelection();
                this.customerName = '';
                this.customerMobile = '';
                this.customerEmail = '';
                window.dispatchEvent(new CustomEvent('intake-address-hydrate', {
                    detail: extractCustomerAddressState(null),
                }));
            }
        },
        clearCustomerSelection() {
            this.customerConfirmed = false;
            this.selectedCustomerId = '';
            this.selectedCustomerDevices = [];
            this.savedCustomerAddress = '';
            this.devices.forEach((device, index) => {
                if (prefillInquiry && device.existing_device_id) {
                    device.type = index === 0 ? initialDevice.type : 'Phone';
                    device.brand_model = index === 0 ? initialDevice.brand_model : '';
                }
                device.existing_device_id = '';
            });
        },
        moveCustomerHighlight(delta) {
            const list = this.filteredCustomers;
            if (!list.length) {
                this.customerHighlight = -1;
                return;
            }
            this.customerOpen = true;
            const next = this.customerHighlight + delta;
            if (next < 0) {
                this.customerHighlight = list.length - 1;
            } else if (next >= list.length) {
                this.customerHighlight = 0;
            } else {
                this.customerHighlight = next;
            }
            this.$nextTick(() => document.getElementById('customer-option-' + this.customerHighlight)?.scrollIntoView({ block: 'nearest' }));
        },
        pickCustomer(cust) {
            this.clientError = '';
            this.customerOpen = false;
            this.customerHighlight = -1;
            this.searchQuery = cust.name;
            this.clearCustomerSelection();
            this.selectedCustomerId = cust.id;
            this.selectedCustomerDevices = Array.isArray(cust.devices) ? cust.devices : [];
            this.customerName = cust.name;
            this.customerMobile = cust.mobile || '';
            this.customerEmail = cust.email || '';
            const address = extractCustomerAddressState(cust);
            this.savedCustomerAddress = address.formatted_address;
            window.dispatchEvent(new CustomEvent('intake-address-hydrate', {
                detail: address,
            }));
            if (typeof window.toast === 'function') {
                window.toast(`Customer selected: ${cust.name}`, 'info', 'Customer Selected');
            }
        },
        pickExistingDevice(idx, devId) {
            const target = this.devices[idx];
            if (!target) {
                return;
            }
            if (!devId) {
                target.existing_device_id = '';
                return;
            }
            const found = this.selectedCustomerDevices.find((d) => String(d.id) === String(devId));
            if (found) {
                target.existing_device_id = found.id;
                target.type = found.type || 'Phone';
                target.brand_model = found.brand_model || '';
            }
        },
        setPreviousRepairAnswer(idx, answer) {
            const target = this.devices[idx];
            if (!target) {
                return;
            }
            target.has_previous_repair = answer;
            if (answer !== 'yes') {
                target.previous_problem = '';
                target.previous_repair_performed = '';
                target.previous_repair_date = '';
                target.previous_repair_provider = '';
                target.is_same_problem = '';
                target.additional_info = '';
            }
        },
        switchMode(newMode) {
            if (this.mode === newMode) return;
            this.clientError = '';
            this.mode = newMode;
            this.clearCustomerSelection();
            customerSearchRequest?.abort();
            this.customerOpen = false;
            this.customerHighlight = -1;
            this.searchQuery = '';
            this.customers = [];
            const inquiry = newMode === 'new' ? prefillInquiry : null;
            this.customerName = inquiry?.customer_name || '';
            this.customerMobile = inquiry?.customer_phone || '';
            this.customerEmail = inquiry?.customer_email || '';
            window.dispatchEvent(new CustomEvent('intake-address-hydrate', {
                detail: inquiry ? inquiryAddress : extractCustomerAddressState(null),
            }));
        },
        validateBeforeSubmit(event) {
            if (this.submitting) {
                event.preventDefault();
                return;
            }
            this.clientError = '';
            if (this.mode === 'existing' && !this.selectedCustomerId) {
                event.preventDefault();
                this.clientError = 'Select an existing customer above, or switch to New customer.';
                const searchInput = document.getElementById('ic-f');
                if (searchInput) {
                    searchInput.focus();
                }
                return;
            }
            if (this.mode === 'new' && !String(this.customerName || '').trim()) {
                event.preventDefault();
                this.clientError = 'Enter the new customer\'s full name, or switch to Existing customer.';
                const nameInput = document.getElementById('ic-n');
                if (nameInput) {
                    nameInput.focus();
                }
                return;
            }
            this.submitting = true;
        },
        addDevice() {
            if (this.devices.length >= 25) return;
            this.devices.push(makeDevice());
            this.$nextTick(() => document.getElementById('dm-' + (this.devices.length - 1))?.focus());
            if (typeof window.toast === 'function') {
                window.toast('Added another device row to intake.', 'info', 'Device Added');
            }
        },
        removeDevice(index) {
            if (this.devices.length > 1) {
                this.devices.splice(index, 1);
                if (typeof window.toast === 'function') {
                    window.toast('Device removed from intake.', 'delete', 'Device Removed');
                }
            }
        },
        previewPhoto(event, index) {
            const device = this.devices[index];
            const file = event.target.files && event.target.files[0];
            if (!file) {
                device.previewUrl = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = (e) => {
                device.previewUrl = e.target.result;
            };
            reader.readAsDataURL(file);
        },
    };
});

Alpine.data('paymentCalculator', (initialBalance = 0, initialDiscount = 0, subtotal = 0) => ({
    method: 'Cash',
    discount: Number(initialDiscount) || 0,
    subtotal: Number(subtotal) || 0,
    amountReceived: Number(initialBalance) > 0 ? Number(initialBalance).toFixed(2) : '',
    get effectiveBalance() {
        return Math.max(0, this.subtotal - (Number(this.discount) || 0));
    },
    get changeToGive() {
        const received = parseFloat(String(this.amountReceived).replace(/[^0-9.]/g, '')) || 0;
        return Math.max(0, received - this.effectiveBalance);
    },
    formatPeso(val) {
        return '₱' + (Number(val) || 0).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    },
}));

/**
 * Global Toast Notification Helper & Manager
 */
window.toast = function (message, type = 'success', title = '') {
    window.dispatchEvent(
        new CustomEvent('app-toast', {
            detail: { message, type, title },
        })
    );
};

Alpine.data('toastManager', (initialToasts = []) => ({
    toasts: [],
    liveAnnouncement: '',
    priorFocus: null,
    init() {
        if (Array.isArray(initialToasts)) {
            initialToasts.forEach((t) => this.pushToast(t));
        }

        window.addEventListener('app-toast', (e) => {
            if (e.detail && e.detail.message) {
                this.pushToast(e.detail);
            }
        });
    },
    announceToast(toast) {
        const text = `${toast.title ? `${toast.title}: ` : ''}${toast.message}`;
        if (typeof document.ariaNotify === 'function') {
            document.ariaNotify(text);
            return;
        }
        this.liveAnnouncement = '';
        setTimeout(() => {
            this.liveAnnouncement = text;
        }, 40);
    },
    pushToast({ message, type = 'success', title = '', duration = 4500 }) {
        const id = 't_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7);

        const toast = {
            id,
            type,
            title,
            message,
            duration: Number(duration) || 4500,
            progress: 100,
            paused: false,
            interval: null,
        };

        this.toasts.push(toast);
        this.announceToast(toast);
        this.startCountdown(toast);
    },
    removeToast(id, fromKeyboardClick = false) {
        const idx = this.toasts.findIndex((t) => t.id === id);
        if (idx === -1) {
            return;
        }

        const container = document.getElementById('toast-container');
        const wasFocusedInside = Boolean(fromKeyboardClick && container && container.contains(document.activeElement));

        const t = this.toasts[idx];
        if (t.interval) {
            clearInterval(t.interval);
        }
        this.toasts.splice(idx, 1);

        if (wasFocusedInside) {
            this.$nextTick(() => {
                const nextBtn = container?.querySelector('button[data-toast-close]');
                if (nextBtn) {
                    nextBtn.focus();
                } else if (this.priorFocus && typeof this.priorFocus.focus === 'function' && document.contains(this.priorFocus)) {
                    this.priorFocus.focus();
                    this.priorFocus = null;
                }
            });
        }
    },
    captureFocusBeforeToast() {
        const container = document.getElementById('toast-container');
        if (!this.priorFocus && document.activeElement && (!container || !container.contains(document.activeElement))) {
            this.priorFocus = document.activeElement;
        }
    },
    pauseToast(toast) {
        toast.paused = true;
    },
    resumeToast(toast) {
        toast.paused = false;
    },
    startCountdown(toast) {
        const total = toast.duration || 4500;
        let remaining = total;
        const step = 50;

        toast.interval = setInterval(() => {
            if (!toast.paused) {
                remaining -= step;
                toast.progress = Math.max(0, (remaining / total) * 100);

                if (remaining <= 0) {
                    clearInterval(toast.interval);
                    this.removeToast(toast.id);
                }
            }
        }, step);
    },
}));

/**
 * Contextual Skeleton & Slow-Network Controller
 */
(function initSkeletonLoader() {
    const root = document.documentElement;
    let slowTimer = null;
    let safetyTimer = null;

    function resolveVariant(pathname) {
        const p = pathname || '/';
        if (p === '/dashboard') {
            return 'dashboard';
        }
        if (p === '/repairs/create' || p === '/settings' || p === '/backups') {
            return 'form';
        }
        if ((p.startsWith('/repairs/') && p !== '/repairs/create') || p.startsWith('/invoices/')) {
            return 'detail';
        }
        if (p.startsWith('/track')) {
            return 'portal';
        }
        if (document.documentElement.getAttribute('data-skeleton-variant') === 'auth' || p === '/login' || p === '/forgot-password') {
            return 'auth';
        }
        return 'table';
    }

    function isSlowConnection() {
        const conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
        return Boolean(conn && (conn.saveData || /^(slow-2g|2g|3g)$/.test(conn.effectiveType || '')));
    }

    function stopAllSkeletons() {
        if (slowTimer) {
            clearTimeout(slowTimer);
            slowTimer = null;
        }
        if (safetyTimer) {
            clearTimeout(safetyTimer);
            safetyTimer = null;
        }
        root.classList.remove(
            'is-skeleton-active',
            'is-skeleton-navigating',
            'is-drawer-loading',
            'is-bar-loading',
            'is-slow-network'
        );
        root.removeAttribute('data-has-ticket');
    }

    function armTimers(enableSlow = false) {
        if (slowTimer) {
            clearTimeout(slowTimer);
            slowTimer = null;
        }
        if (safetyTimer) {
            clearTimeout(safetyTimer);
            safetyTimer = null;
        }
        if (enableSlow) {
            const delay = isSlowConnection() ? 250 : 950;
            slowTimer = setTimeout(() => {
                root.classList.add('is-slow-network');
            }, delay);
        }
        safetyTimer = setTimeout(stopAllSkeletons, 12000);
    }

    function activatePageSkeleton(targetUrl, clickedLink = null) {
        root.setAttribute('data-skeleton-variant', resolveVariant(targetUrl.pathname));
        const nextParams = new URLSearchParams(targetUrl.search);
        if (nextParams.has('ticket')) {
            root.setAttribute('data-has-ticket', '1');
        } else {
            root.removeAttribute('data-has-ticket');
        }

        if (clickedLink && clickedLink.classList.contains('ni')) {
            document.querySelectorAll('.side .ni.on').forEach((el) => el.classList.remove('on'));
            clickedLink.classList.add('on');
        }

        root.classList.remove('is-drawer-loading', 'is-bar-loading');
        root.classList.add('is-skeleton-navigating');
        armTimers(false);
    }

    function activateDrawerSkeleton() {
        root.classList.remove('is-skeleton-navigating', 'is-bar-loading');
        root.classList.add('is-drawer-loading');
        armTimers(false);
    }

    function activateBarOnly(enableSlow = false) {
        root.classList.remove('is-skeleton-navigating', 'is-drawer-loading');
        root.classList.add('is-bar-loading');
        armTimers(enableSlow);
    }

    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
            return;
        }

        const link = e.target.closest('a[href]');
        if (!link) {
            return;
        }

        if (
            link.hasAttribute('download') ||
            link.hasAttribute('data-no-skeleton') ||
            (link.target && link.target !== '_self')
        ) {
            return;
        }

        const rawHref = (link.getAttribute('href') || '').trim();
        if (
            !rawHref ||
            rawHref.startsWith('#') ||
            rawHref.startsWith('javascript:') ||
            rawHref.startsWith('mailto:') ||
            rawHref.startsWith('tel:')
        ) {
            return;
        }

        let targetUrl;
        try {
            targetUrl = new URL(link.href, window.location.origin);
        } catch (_) {
            return;
        }

        if (targetUrl.origin !== window.location.origin) {
            return;
        }

        if (
            targetUrl.pathname.endsWith('/reports/export') ||
            /\/backups\/\d+\/download$/.test(targetUrl.pathname) ||
            link.hasAttribute('download')
        ) {
            return;
        }

        if (
            targetUrl.pathname === window.location.pathname &&
            targetUrl.search === window.location.search &&
            targetUrl.hash
        ) {
            return;
        }

        const curParams = new URLSearchParams(window.location.search);
        const nextParams = new URLSearchParams(targetUrl.search);

        if (targetUrl.pathname === window.location.pathname && (nextParams.has('ticket') || curParams.has('ticket'))) {
            activateBarOnly(false);
            return;
        }

        activatePageSkeleton(targetUrl, link);
    });

    document.addEventListener('submit', (e) => {
        if (e.defaultPrevented) {
            return;
        }

        const form = e.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
            return;
        }

        if (form.hasAttribute('data-lock-submit')) {
            if (form.dataset.isSubmitting === '1') {
                e.preventDefault();
                return;
            }
            form.dataset.isSubmitting = '1';
            form.querySelectorAll('button[type="submit"], button:not([type])').forEach((btn) => {
                btn.disabled = true;
            });
        }

        if (
            form.hasAttribute('data-no-skeleton') ||
            (form.target && form.target !== '_self')
        ) {
            return;
        }

        // Form submissions (including email dispatch, backups, and ticket replies)
        // should only display the top loading bar without replacing live content with
        // skeleton placeholders or triggering slow-network warning banners.
        activateBarOnly(false);
    });

    window.addEventListener('pageshow', () => {
        stopAllSkeletons();
        document.querySelectorAll('form[data-lock-submit]').forEach((form) => {
            delete form.dataset.isSubmitting;
            form.querySelectorAll('button[type="submit"], button:not([type])').forEach((btn) => {
                btn.disabled = false;
            });
        });
    });
    window.addEventListener('popstate', stopAllSkeletons);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            stopAllSkeletons();
        }
    });

    // Shimmer placeholder for slow-loading images
    document.addEventListener('DOMContentLoaded', () => {
        stopAllSkeletons();

        document.querySelectorAll('img').forEach((img) => {
            if (!img.complete) {
                img.classList.add('img-loading-shimmer');
                const clearImgShimmer = () => img.classList.remove('img-loading-shimmer');
                img.addEventListener('load', clearImgShimmer, { once: true });
                img.addEventListener('error', clearImgShimmer, { once: true });
            }
        });
    });
})();

/**
 * Native <dialog> synchronization directive (x-modal="expr")
 * Bridges Alpine boolean state with showModal(), close(), and returnValue reset.
 */
/**
 * showModal() focuses the first focusable element. In <x-dialog> that can be the close button when the
 * body renders a tick later. Enter on it (a barcode scanner ends every code with Enter) would close the
 * dialog, so move focus to the first visible field, or to the dialog itself when it has no fields.
 */
function moveInitialFocusOffCloseButton(dialog) {
    if (!dialog.open || !document.activeElement?.matches('[data-dialog-close]')) {
        return;
    }

    const field = [...dialog.querySelectorAll('input:not([type="hidden"]):not([readonly]), select, textarea')]
        .find((element) => element.offsetParent !== null && !element.disabled);

    if (field) {
        field.focus();
    } else {
        dialog.setAttribute('tabindex', '-1');
        dialog.focus();
    }
}

Alpine.directive('modal', (el, { expression }, { evaluateLater, effect }) => {
    if (!(el instanceof HTMLDialogElement)) {
        return;
    }

    const getOpen = evaluateLater(expression);

    effect(() => {
        getOpen((shouldOpen) => {
            if (shouldOpen && !el.open) {
                el.showModal();
                Alpine.nextTick(() => moveInitialFocusOffCloseButton(el));
            } else if (!shouldOpen && el.open) {
                el.close();
            }
        });
    });

    el.addEventListener('close', () => {
        el.returnValue = '';
    });
});

/**
 * Safari fallback for <dialog closedby="any"> & global returnValue cleanup
 */
function initNativeShopDialogs() {
    const supportsClosedBy = typeof HTMLDialogElement !== 'undefined' && 'closedBy' in HTMLDialogElement.prototype;

    const isOutsideDialog = (e, dialog) => {
        const rect = dialog.getBoundingClientRect();
        return (
            e.clientX < rect.left ||
            e.clientX > rect.right ||
            e.clientY < rect.top ||
            e.clientY > rect.bottom
        );
    };

    document.querySelectorAll('dialog').forEach((dialog) => {
        if (!dialog.dataset.returnClearBound) {
            dialog.dataset.returnClearBound = '1';
            dialog.addEventListener('close', () => {
                dialog.returnValue = '';
            });
        }

        if (!supportsClosedBy && dialog.getAttribute('closedby') === 'any' && !dialog.dataset.closedbyBound) {
            dialog.dataset.closedbyBound = '1';
            let pressedOutside = false;
            dialog.addEventListener('pointerdown', (e) => {
                pressedOutside = isOutsideDialog(e, dialog);
            });
            dialog.addEventListener('pointerup', (e) => {
                if (pressedOutside && isOutsideDialog(e, dialog)) {
                    dialog.close();
                }
                pressedOutside = false;
            });
        }
    });
}

/**
 * Keyboard arrow navigation & roving tabindex for [role="tablist"]
 */
function initAccessibleTablists() {
    const syncTabindex = (tablist) => {
        const tabs = [...tablist.querySelectorAll('[role="tab"]')].filter((t) => !t.disabled);
        tabs.forEach((tab) => {
            const selected = tab.getAttribute('aria-selected') === 'true';
            tab.setAttribute('tabindex', selected ? '0' : '-1');
        });
    };

    document.querySelectorAll('[role="tablist"]').forEach((tablist) => {
        syncTabindex(tablist);
        if (tablist.dataset.tablistBound === '1') {
            return;
        }
        tablist.dataset.tablistBound = '1';

        tablist.addEventListener('click', () => {
            requestAnimationFrame(() => syncTabindex(tablist));
        });

        tablist.addEventListener('keydown', (e) => {
            if (e.defaultPrevented) {
                return;
            }
            const tabs = [...tablist.querySelectorAll('[role="tab"]')].filter(
                (t) => !t.disabled && t.offsetParent !== null
            );
            if (tabs.length < 2) {
                return;
            }
            const currentIdx = tabs.indexOf(document.activeElement);
            if (currentIdx === -1) {
                return;
            }

            let nextIdx = -1;
            if (e.key === 'ArrowRight') {
                nextIdx = (currentIdx + 1) % tabs.length;
            } else if (e.key === 'ArrowLeft') {
                nextIdx = (currentIdx - 1 + tabs.length) % tabs.length;
            } else if (e.key === 'Home') {
                nextIdx = 0;
            } else if (e.key === 'End') {
                nextIdx = tabs.length - 1;
            }

            if (nextIdx !== -1) {
                e.preventDefault();
                const target = tabs[nextIdx];
                target.click();
                target.focus();
                target.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                requestAnimationFrame(() => syncTabindex(tablist));
            }
        });
    });
}

function initThemeToggle() {
    const btn = document.getElementById('theme-toggle');
    const meta = document.querySelector('meta[name="color-scheme"]');
    if (!btn || !meta) {
        return;
    }

    const darkQuery = window.matchMedia('(prefers-color-scheme: dark)');
    const getSystemScheme = () => (darkQuery.matches ? 'dark' : 'light');
    const getRenderedScheme = () =>
        meta.content === 'dark' || meta.content === 'light' ? meta.content : getSystemScheme();

    const syncThemeTitle = () => {
        const next = getRenderedScheme() === 'dark' ? 'light' : 'dark';
        btn.setAttribute('title', `Switch to ${next} theme`);
        btn.setAttribute('aria-label', `Switch to ${next} theme`);
    };

    const applyThemeWithTransition = (target) => {
        const update = () => {
            meta.content = target;
            try {
                localStorage.setItem('color-scheme', target);
            } catch (_) {}
            syncThemeTitle();
        };

        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (!reducedMotion && typeof document.startViewTransition === 'function') {
            document.startViewTransition(update);
            return;
        }

        if (!reducedMotion) {
            document.documentElement.classList.add('theme-transitioning');
            update();
            window.setTimeout(() => {
                document.documentElement.classList.remove('theme-transitioning');
            }, 260);
            return;
        }

        update();
    };

    if (!btn.dataset.themeBound) {
        btn.dataset.themeBound = '1';
        btn.addEventListener('click', () => {
            const target = getRenderedScheme() === 'dark' ? 'light' : 'dark';
            applyThemeWithTransition(target);
        });
    }

    window.addEventListener('storage', (e) => {
        if (e.key === 'color-scheme') {
            meta.content = e.newValue === 'dark' ? 'dark' : 'light';
            syncThemeTitle();
        }
    });

    darkQuery.addEventListener('change', syncThemeTitle);
    syncThemeTitle();
}

/**
 * Staff shell: sidebar collapse (persisted) and the mobile navigation sheet.
 */
const DESKTOP_SIDEBAR_QUERY = '(min-width: 1024px)';

Alpine.data('staffShell', () => ({
    scanOpen: false,
    navOpen: false,
    collapsed: document.documentElement.dataset.sidebar === 'collapsed',

    init() {
        window.matchMedia(DESKTOP_SIDEBAR_QUERY).addEventListener('change', (e) => {
            if (e.matches) {
                this.navOpen = false;
            }
        });
    },

    toggleSidebar() {
        if (!window.matchMedia(DESKTOP_SIDEBAR_QUERY).matches) {
            this.navOpen = !this.navOpen;
            return;
        }
        this.collapsed = !this.collapsed;
        if (this.collapsed) {
            document.documentElement.dataset.sidebar = 'collapsed';
        } else {
            delete document.documentElement.dataset.sidebar;
        }
        try {
            localStorage.setItem('sidebar-collapsed', this.collapsed ? '1' : '0');
        } catch (_) {}
    },

    openPalette() {
        window.dispatchEvent(new CustomEvent('palette-open'));
    },
}));

/**
 * Disclosure dropdown (notifications, account menu): toggles, closes on outside click / Escape,
 * returns focus to its button, and moves between [data-menu-item] rows with the arrow keys.
 */
Alpine.data('dropdown', () => ({
    open: false,

    init() {
        this.$watch('open', (isOpen) => {
            if (isOpen) {
                this.$nextTick(() => this.items()[0]?.focus());
            }
        });
        document.addEventListener('click', (e) => {
            if (this.open && !this.$el.contains(e.target)) {
                this.open = false;
            }
        });
    },

    items() {
        return [...this.$refs.panel.querySelectorAll('[data-menu-item]')].filter((el) => el.offsetParent !== null);
    },

    toggle() {
        this.open = !this.open;
    },

    close(returnFocus = false) {
        this.open = false;
        if (returnFocus) {
            this.$refs.button.focus();
        }
    },

    onPanelKeydown(e) {
        const items = this.items();
        const index = items.indexOf(document.activeElement);
        if (e.key === 'Escape') {
            e.preventDefault();
            this.close(true);
        } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            const step = e.key === 'ArrowDown' ? 1 : -1;
            items[(index + step + items.length) % items.length]?.focus();
        } else if (e.key === 'Home' || e.key === 'End') {
            e.preventDefault();
            (e.key === 'Home' ? items[0] : items[items.length - 1])?.focus();
        } else if (e.key === 'Tab') {
            this.open = false;
        }
    },
}));

/**
 * Command palette: recently viewed records (per user, this browser only), quick actions,
 * pages from the role's sidebar and permission-filtered record search from the server.
 */
Alpine.data('commandPalette', (config) => ({
    open: false,
    query: '',
    active: 0,
    loading: false,
    failed: false,
    remote: [],
    recent: [],
    searchedFor: '',
    timer: null,
    controller: null,

    init() {
        this.recent = this.readRecent();
        if (config.current) {
            this.remember(config.current);
        }
        this.$watch('query', () => this.queueSearch());
    },

    readRecent() {
        try {
            const stored = JSON.parse(localStorage.getItem(config.storageKey) || '[]');
            return Array.isArray(stored) ? stored.filter((r) => r && r.url && r.title).slice(0, 6) : [];
        } catch (_) {
            return [];
        }
    },

    remember(record) {
        const list = [record, ...this.readRecent().filter((r) => r.url !== record.url)].slice(0, 6);
        try {
            localStorage.setItem(config.storageKey, JSON.stringify(list));
        } catch (_) {}
        this.recent = list.filter((r) => r.url !== window.location.origin + window.location.pathname);
    },

    show() {
        this.query = '';
        this.remote = [];
        this.failed = false;
        this.active = 0;
        this.open = true;
        this.$nextTick(() => this.$refs.input.focus());
    },

    queueSearch() {
        this.active = 0;
        clearTimeout(this.timer);
        this.controller?.abort();
        const q = this.query.trim();
        if (q.length < 2) {
            this.remote = [];
            this.loading = false;
            this.failed = false;
            this.searchedFor = '';
            return;
        }
        this.loading = true;
        this.timer = setTimeout(() => this.search(q), 200);
    },

    async search(q) {
        this.controller = new AbortController();
        try {
            const response = await fetch(`${config.searchUrl}?q=${encodeURIComponent(q)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: this.controller.signal,
            });
            if (!response.ok) {
                throw new Error(String(response.status));
            }
            const data = await response.json();
            if (q !== this.query.trim()) {
                return;
            }
            this.remote = Array.isArray(data.groups) ? data.groups : [];
            this.failed = false;
            this.searchedFor = q;
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }
            this.remote = [];
            this.failed = true;
            this.searchedFor = q;
        } finally {
            if (q === this.query.trim()) {
                this.loading = false;
            }
        }
    },

    get sections() {
        const terms = this.query.trim().toLowerCase().split(/\s+/).filter(Boolean);
        const matches = (...fields) => {
            const haystack = fields.filter(Boolean).join(' ').toLowerCase();
            return terms.every((t) => haystack.includes(t));
        };
        const sections = [];
        const add = (label, items) => {
            if (items.length) {
                sections.push({ label, items });
            }
        };

        add('Recently viewed', this.recent
            .filter((r) => matches(r.title, r.subtitle))
            .map((r) => ({ label: r.title, sub: r.subtitle, url: r.url, icon: r.icon || 'clock' })));

        if (terms.length) {
            this.remote.forEach((group) => add(group.label, (group.items || []).map((i) => ({
                label: i.title, sub: i.subtitle, url: i.url, icon: i.icon,
            }))));
        }

        add('Quick actions', config.actions
            .filter((a) => matches(a.label, a.keywords))
            .map((a) => ({ label: a.label, url: a.url, action: a.action, icon: a.icon })));

        add('Go to', config.pages
            .filter((p) => matches(p.label, p.group))
            .map((p) => ({ label: p.label, sub: p.group, url: p.url, icon: p.icon })));

        add('Account', config.account
            .filter((a) => matches(a.label, a.keywords))
            .map((a) => ({ label: a.label, url: a.url, action: a.action, icon: a.icon, external: a.external })));

        let idx = 0;
        sections.forEach((section) => {
            section.items = section.items.map((item) => ({ ...item, idx: idx++, key: `${section.label}|${item.url || item.action}|${item.label}` }));
        });
        return sections;
    },

    get flat() {
        return this.sections.flatMap((s) => s.items);
    },

    get emptyText() {
        const q = this.query.trim();
        if (!q || this.loading || this.flat.length) {
            return '';
        }
        if (this.failed) {
            return 'Search is not available right now. Check your connection and try again.';
        }
        return q.length < 2 ? 'Keep typing to search records.' : `No results for “${q}”.`;
    },

    get liveText() {
        if (!this.open || this.loading || !this.query.trim()) {
            return '';
        }
        const count = this.flat.length;
        return count ? `${count} ${count === 1 ? 'result' : 'results'}` : this.emptyText;
    },

    icon(name) {
        const inner = config.icons[name] || config.icons['file-text'];
        return `<svg class="lucide" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">${inner}</svg>`;
    },

    move(step) {
        const count = this.flat.length;
        if (!count) {
            return;
        }
        this.active = (this.active + step + count) % count;
        this.$nextTick(() => document.getElementById(`cmd-opt-${this.active}`)?.scrollIntoView({ block: 'nearest' }));
    },

    onInputKeydown(e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            this.move(e.key === 'ArrowDown' ? 1 : -1);
        } else if (e.key === 'Enter' && !e.isComposing) {
            e.preventDefault();
            const item = this.flat[this.active];
            if (item) {
                this.run(item);
            }
        }
    },

    run(item) {
        this.open = false;
        if (item.url) {
            if (item.external) {
                window.open(item.url, '_blank', 'noopener');
            } else {
                window.location.assign(item.url);
            }
            return;
        }
        if (item.action === 'scan') {
            window.dispatchEvent(new CustomEvent('shell-scan'));
        } else if (item.action === 'theme') {
            document.getElementById('theme-toggle')?.click();
        } else if (item.action === 'logout') {
            document.getElementById('logout-form')?.requestSubmit();
        }
    },
}));

/**
 * One shared tooltip for [data-tip] controls. data-tip-when="collapsed" limits it to the
 * icon-only sidebar, where the visible label is hidden.
 */
function initTooltips() {
    if (document.getElementById('ui-tooltip')) {
        return;
    }
    const tip = document.createElement('div');
    tip.id = 'ui-tooltip';
    tip.className = 'ui-tooltip';
    tip.setAttribute('role', 'tooltip');
    tip.hidden = true;
    document.body.appendChild(tip);

    let timer = null;
    let current = null;
    const canHover = window.matchMedia('(hover: hover)');

    const applies = (el) => {
        if (el.dataset.tipWhen !== 'collapsed') {
            return true;
        }
        return document.documentElement.dataset.sidebar === 'collapsed'
            && window.matchMedia(DESKTOP_SIDEBAR_QUERY).matches
            && el.closest('#staff-sidebar') !== null;
    };

    const hide = () => {
        clearTimeout(timer);
        current = null;
        tip.hidden = true;
    };

    const show = (el) => {
        current = el;
        tip.textContent = el.dataset.tip;
        tip.hidden = false;
        const rect = el.getBoundingClientRect();
        const tipRect = tip.getBoundingClientRect();
        let top;
        let left;
        if (el.closest('#staff-sidebar')) {
            top = rect.top + rect.height / 2 - tipRect.height / 2;
            left = rect.right + 8;
        } else {
            top = rect.bottom + 6;
            left = rect.left + rect.width / 2 - tipRect.width / 2;
        }
        left = Math.max(8, Math.min(left, window.innerWidth - tipRect.width - 8));
        tip.style.top = `${Math.round(top)}px`;
        tip.style.left = `${Math.round(left)}px`;
    };

    const schedule = (el, delay) => {
        clearTimeout(timer);
        if (!el || !applies(el) || el.getAttribute('aria-expanded') === 'true') {
            hide();
            return;
        }
        timer = setTimeout(() => show(el), delay);
    };

    document.addEventListener('pointerover', (e) => {
        if (!canHover.matches) {
            return;
        }
        const el = e.target.closest?.('[data-tip]');
        if (el !== current) {
            schedule(el, current ? 0 : 300);
        }
    });
    document.addEventListener('pointerout', (e) => {
        const el = e.target.closest?.('[data-tip]');
        if (el && !el.contains(e.relatedTarget)) {
            hide();
        }
    });
    document.addEventListener('focusin', (e) => {
        const el = e.target.closest?.('[data-tip]');
        if (el && el.matches(':focus-visible')) {
            schedule(el, 0);
        } else {
            hide();
        }
    });
    document.addEventListener('focusout', hide);
    document.addEventListener('pointerdown', hide);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            hide();
        }
    });
    window.addEventListener('scroll', hide, true);
}

/**
 * A USB barcode scanner types its code very fast and ends with Enter, into whatever has focus.
 * When no field has focus, send that burst to the page's scan box ([data-scan-target]) so a scan
 * works without clicking the box first. People type far slower, so normal typing never matches.
 * The highest data-scan-target value wins when a page has more than one visible scan box.
 */
function initScannerCapture() {
    const maxGapBetweenKeysMs = 50;
    const minimumCodeLength = 3;
    let buffer = '';
    let lastKeyAt = 0;

    const isEditable = (element) => element instanceof HTMLElement
        && (element.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(element.tagName));

    const visibleScanTarget = () => [...document.querySelectorAll('[data-scan-target]')]
        .filter((element) => element.offsetParent !== null && !element.disabled)
        .sort((a, b) => Number(b.dataset.scanTarget || 0) - Number(a.dataset.scanTarget || 0))[0] ?? null;

    document.addEventListener('keydown', (event) => {
        if (event.ctrlKey || event.metaKey || event.altKey || isEditable(event.target) || document.querySelector('dialog[open]')) {
            buffer = '';
            return;
        }

        const now = performance.now();
        if (now - lastKeyAt > maxGapBetweenKeysMs) {
            buffer = '';
        }
        lastKeyAt = now;

        if (event.key !== 'Enter') {
            if (event.key.length === 1) {
                buffer += event.key;
            }
            return;
        }

        const code = buffer;
        buffer = '';
        const target = code.length >= minimumCodeLength ? visibleScanTarget() : null;
        if (!target) {
            return;
        }

        event.preventDefault();
        target.focus();
        target.value = code;
        target.dispatchEvent(new Event('input', { bubbles: true }));
        if (target.dataset.scanSubmit === 'form' && target.form) {
            target.form.requestSubmit();
        } else {
            target.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        }
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initNativeShopDialogs();
    initAccessibleTablists();
    initThemeToggle();
    initTooltips();
    initScannerCapture();
});

Alpine.start();
