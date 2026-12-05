@extends('layouts.staff')
@section('title', 'Parts inventory')
@section('crumb', 'Parts inventory')

@section('content')
@php
    $user = auth()->user();
    $canManageParts = $user->can('create', \App\Models\Part::class);
    $isTech = $user->isTechnician();
    $canUseForRepair = ($isTech || $user->isAdministrator()) && $activeRepairTickets->isNotEmpty();

    $initialPartsMap = [];
    foreach ($allParts as $p) {
        $initialPartsMap[$p->id] = [
            'id' => $p->id,
            'code' => $p->code,
            'barcode' => $p->barcode,
            'primary_barcode' => $p->primaryBarcodeValue(),
            'name' => $p->name,
            'category' => $p->category,
            'category_chip_class' => $p->categoryChipClass(),
            'compatible_model' => $p->compatible_model,
            'bin_location' => $p->bin_location,
            'supplier_name' => $p->supplier_name,
            'cost_price' => $isTech ? null : (float) $p->cost_price,
            'markup_percent' => $isTech ? null : $p->effectiveMarkupPercent(),
            'unit_price' => (float) $p->unit_price,
            'is_price_overridden' => (bool) $p->is_price_overridden,
            'price_override_reason' => $isTech ? null : $p->price_override_reason,
            'stock_quantity' => $p->stock_quantity,
            'reorder_level' => $p->reorder_level,
            'status_label' => $p->statusLabel(),
            'chip_class' => $p->chipClass(),
            'is_low_stock' => $p->isLowStock(),
            'inventory_value' => $isTech ? null : $p->costInventoryValue(),
        ];
    }

    $workbenchConfig = [
        'scanUrl' => route('parts.scan'),
        'csrfToken' => csrf_token(),
        'canManage' => $canManageParts,
        'showValuation' => ! $isTech,
        'defaultMarkupPercent' => (float) $defaultMarkupPercent,
        'partsMap' => $initialPartsMap,
        'partMovementsMap' => $partMovementsMap,
        'summary' => [
            'total_tracked' => $totalTracked,
            'total_units' => $totalUnits,
            'battery_units' => $batteryUnits,
            'lcd_units' => $lcdUnits,
            'low_count' => $lowCount,
            'out_count' => $outCount,
            'valuation' => $isTech ? 0 : (float) $costValuation,
        ],
    ];
@endphp

<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 pb-12 flex flex-col gap-5"
      @click.window="closeRowMenu()"
      x-data="{
          ...inventoryWorkbench(@js($workbenchConfig)),
          deletePartModal: false,
          deletePartUrl: '',
          deletePartName: '',
          stockCountsOpen: {{ $activeStockCount ? 'true' : 'false' }},
          openDeletePart(url, name) {
              this.closeRowMenu();
              this.deletePartUrl = url;
              this.deletePartName = name;
              this.deletePartModal = true;
          }
      }">

    {{-- PAGE HEADER --}}
    <header class="flex flex-wrap items-center justify-between gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="hd text-2xl sm:text-[26px] leading-tight m-0 text-[var(--ink-primary)]">
                    {{ $isTech ? 'Parts Catalog' : 'Inventory Management' }}
                </h1>
                @if(! $canManageParts)
                    <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-[var(--surface-subtle)] text-[var(--ink-muted)] border border-[var(--border-panel)]">Read-only</span>
                @endif
            </div>
            <p class="hint text-xs mt-1 mb-0">
                {{ $isTech ? 'Scan or search spare parts to check real-time shelf availability.' : 'Track spare parts, scan barcodes, manage stock movements, and monitor purchase-cost valuation.' }}
            </p>
        </div>

        @if($canManageParts)
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn btn-q h-9 px-3.5 text-xs" @click="stockCountsOpen = !stockCountsOpen">
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/></svg>
                    <span>Stock counts</span>
                </button>
                <button type="button" class="btn btn-q h-9 px-3.5 text-xs" @click="openLabels(null, 'all')">
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5v14M7 5v14M11 5v14M15 5v14M19 5v14M21 5v14"/></svg>
                    <span>Print barcodes</span>
                </button>
                <button type="button" class="btn btn-p h-9 px-4 text-xs" @click="openAdd()">
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    <span>Add part</span>
                </button>
            </div>
        @endif
    </header>

    {{-- MINIMALIST KPI STRIP --}}
    <section class="grid grid-cols-2 sm:grid-cols-3 {{ $isTech ? 'lg:grid-cols-4' : 'lg:grid-cols-5' }} gap-3 no-print" aria-label="Inventory summary">
        <a href="{{ route('parts.index') }}" class="panel px-4 py-3.5 block no-underline hover:border-[var(--accent-amber)] transition-colors">
            <span class="hint text-[11px] font-semibold uppercase tracking-wider block">Total SKUs</span>
            <span class="hd text-2xl leading-tight block mt-1 tabular-nums text-[var(--ink-primary)]" x-text="summary.total_tracked">{{ $totalTracked }}</span>
            <span class="hint text-xs tabular-nums" x-text="summary.total_units + ' units on hand'">{{ $totalUnits }} units on hand</span>
        </a>
        <a href="{{ route('parts.index', ['status' => 'in_stock']) }}" class="panel px-4 py-3.5 block no-underline hover:border-[var(--accent-amber)] transition-colors">
            <span class="hint text-[11px] font-semibold uppercase tracking-wider block">Healthy Stock</span>
            <span class="hd text-2xl leading-tight block mt-1 tabular-nums text-[var(--status-success-fg)]">{{ max(0, $totalTracked - $lowCount) }}</span>
            <span class="hint text-xs">Above reorder level</span>
        </a>
        <a href="{{ route('parts.index', ['status' => 'low']) }}" class="panel px-4 py-3.5 block no-underline hover:border-[var(--accent-amber)] transition-colors">
            <span class="hint text-[11px] font-semibold uppercase tracking-wider block">Low Stock</span>
            <span class="hd text-2xl leading-tight block mt-1 tabular-nums text-[var(--status-warn-fg)]" x-text="Math.max(0, summary.low_count - summary.out_count)">{{ max(0, $lowCount - $outCount) }}</span>
            <span class="hint text-xs">At or below minimum</span>
        </a>
        <a href="{{ route('parts.index', ['status' => 'out']) }}" class="panel px-4 py-3.5 block no-underline hover:border-[var(--accent-amber)] transition-colors">
            <span class="hint text-[11px] font-semibold uppercase tracking-wider block">Out of Stock</span>
            <span class="hd text-2xl leading-tight block mt-1 tabular-nums text-[var(--status-danger-fg)]" x-text="summary.out_count">{{ $outCount }}</span>
            <span class="hint text-xs">Needs immediate order</span>
        </a>
        @unless($isTech)
            <div class="panel col-span-2 sm:col-span-1 px-4 py-3.5">
                <span class="hint text-[11px] font-semibold uppercase tracking-wider block">Cost Valuation</span>
                <span class="hd text-2xl leading-tight block mt-1 tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(summary.valuation)">₱{{ number_format($costValuation, 2) }}</span>
                <span class="hint text-xs">Purchase cost &times; qty</span>
            </div>
        @endunless
    </section>

    {{-- BARCODE SCANNER WORKBENCH (SCAN -> IDENTIFY -> SELECT OPERATION -> REVIEW -> CONFIRM) --}}
    <section class="panel p-5 flex flex-col gap-4 no-print" aria-labelledby="scanner-workbench-heading">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 id="scanner-workbench-heading" class="hd text-base m-0 text-[var(--ink-primary)]">Barcode Scanner</h2>
                <p class="hint text-xs m-0 mt-0.5">Scan with a USB barcode scanner or enter a SKU/barcode. Scanning looks up the item without changing stock.</p>
            </div>
        </div>

        <div class="flex flex-wrap items-end gap-3">
            <div class="fld flex-1 min-w-[240px]">
                <label for="inv-scan-code" class="text-xs">Barcode or SKU</label>
                <div class="flex gap-2 items-center">
                    <div class="relative flex-1 min-w-0">
                        <svg class="w-4 h-4 text-[var(--ink-muted)] absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5v14M7 5v14M11 5v14M15 5v14M19 5v14"/></svg>
                        <input id="inv-scan-code"
                               x-ref="scanInput"
                               x-model="scanCode"
                               @keydown.enter="if (!$event.isComposing) { $event.preventDefault(); submitScan('lookup'); }"
                               type="text"
                               autocorrect="off"
                               autocapitalize="characters"
                               spellcheck="false"
                               enterkeyhint="search"
                               placeholder="Scan barcode or type SKU (e.g. P-001) and press Enter"
                               class="input-box w-full pl-9 font-mono text-sm">
                    </div>
                    <button type="button"
                            class="btn btn-p h-[42px] px-4 text-xs shrink-0"
                            :disabled="scanning || !scanCode.trim()"
                            @click="submitScan('lookup')">
                        <span x-text="scanning ? 'Searching…' : 'Lookup'">Lookup</span>
                    </button>
                </div>
            </div>

            <label for="inv-keep-focus" class="flex items-center gap-2 min-h-[42px] text-xs font-medium text-[var(--ink-muted)] cursor-pointer select-none">
                <input id="inv-keep-focus" type="checkbox" x-model="continuousFocus" class="w-4 h-4 accent-[#F5A623]">
                Keep scanner focused
            </label>
        </div>

        {{-- SKELETON LOADING STATE DURING SCAN --}}
        <div x-show="scanning" x-cloak class="p-4 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-panel)] animate-pulse flex items-center justify-between gap-4" aria-hidden="true">
            <div class="flex flex-col gap-2 flex-1">
                <div class="h-4 w-48 rounded bg-[var(--border-panel)]"></div>
                <div class="h-3 w-72 rounded bg-[var(--border-row)]"></div>
            </div>
            <div class="h-10 w-24 rounded bg-[var(--border-panel)]"></div>
        </div>

        {{-- FEEDBACK BANNER & SCANNED PRODUCT CARD --}}
        <div role="status" aria-live="polite" class="flex flex-col gap-3 empty:hidden">
            <template x-if="statusMessage && !scanning">
                <div class="px-3.5 py-2.5 rounded-md text-xs font-semibold flex flex-wrap items-center justify-between gap-3 border"
                     :class="{
                         'bg-[var(--status-success-bg)] text-[var(--status-success-fg)] border-[var(--border-panel)]': statusTone === 'success',
                         'bg-[var(--surface-subtle)] text-[var(--ink-primary)] border-[var(--border-panel)]': statusTone === 'info',
                         'bg-[var(--status-warn-bg)] text-[var(--status-warn-fg)] border-[var(--border-panel)]': statusTone === 'warning',
                         'bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] border-[var(--border-panel)]': statusTone === 'error'
                     }">
                    <span x-text="statusMessage"></span>
                    <div class="flex items-center gap-2">
                        @if($canManageParts)
                            <template x-if="notFoundCode">
                                <button type="button" class="btn btn-p h-8 px-3 text-xs" @click="openAdd(notFoundCode)">
                                    Register new part (<span class="font-mono" x-text="notFoundCode"></span>)
                                </button>
                            </template>
                        @endif
                        <button type="button" class="text-xs underline bg-transparent border-0 cursor-pointer text-current" @click="statusMessage = ''; notFoundCode = ''">Dismiss</button>
                    </div>
                </div>
            </template>

            {{-- SCANNED PRODUCT RESULT CARD --}}
            <template x-if="lastResult && !scanning">
                <div class="rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-panel)] p-4 flex flex-col gap-4">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="flex flex-col gap-1.5 min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-[var(--surface-panel)] border border-[var(--border-panel)] text-[var(--ink-primary)]" x-text="lastResult.code"></span>
                                <span class="text-xs font-medium px-2 py-0.5 rounded bg-[var(--surface-panel)] border border-[var(--border-row)] text-[var(--ink-muted)]" x-text="lastResult.category"></span>
                                <span :class="lastResult.chip_class" x-text="lastResult.status_label"></span>
                            </div>
                            <h3 class="hd text-lg m-0 text-[var(--ink-primary)]" x-text="lastResult.name"></h3>
                            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-x-4 gap-y-2 text-xs m-0 pt-1">
                                <div>
                                    <dt class="hint">Barcode</dt>
                                    <dd class="m-0 font-mono font-medium text-[var(--ink-primary)]" x-text="lastResult.barcode || 'Internal SKU'"></dd>
                                </div>
                                <div>
                                    <dt class="hint">Storage Location</dt>
                                    <dd class="m-0 font-medium text-[var(--ink-primary)]" x-text="lastResult.bin_location || 'Unassigned'"></dd>
                                </div>
                                <div>
                                    <dt class="hint">Supplier</dt>
                                    <dd class="m-0 font-medium text-[var(--ink-primary)]" x-text="lastResult.supplier_name || '—'"></dd>
                                </div>
                                <div>
                                    <dt class="hint">Compatible Model</dt>
                                    <dd class="m-0 font-medium text-[var(--ink-primary)]" x-text="lastResult.compatible_model || 'General'"></dd>
                                </div>
                            </dl>
                        </div>

                        <div class="flex items-stretch gap-3 shrink-0">
                            <div class="px-4 py-2.5 rounded-md bg-[var(--surface-panel)] border border-[var(--border-panel)] text-center min-w-[96px]">
                                <span class="hint text-[11px] block">Available</span>
                                <span class="hd text-2xl leading-tight tabular-nums block text-[var(--ink-primary)]" x-text="lastResult.stock_quantity"></span>
                                <span class="hint text-[11px] tabular-nums" x-text="'Min ' + lastResult.reorder_level"></span>
                            </div>
                            <div class="px-4 py-2.5 rounded-md bg-[var(--surface-panel)] border border-[var(--border-panel)] text-right min-w-[120px] flex flex-col justify-center">
                                @unless($isTech)
                                    <span class="hint text-[11px]">Cost <strong class="tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(lastResult.cost_price)"></strong></span>
                                @endunless
                                <span class="hint text-[11px] mt-0.5">Selling Price</span>
                                <span class="hd text-base tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(lastResult.unit_price)"></span>
                            </div>
                        </div>
                    </div>

                    {{-- EXPLICIT OPERATION SELECTOR BAR --}}
                    <div class="pt-3 border-t border-[var(--border-row)] flex flex-wrap items-center justify-between gap-2">
                        <span class="hint text-xs font-medium">Select an operation:</span>
                        <div class="flex flex-wrap items-center gap-2">
                            @if($canManageParts)
                                <button type="button" class="btn btn-p h-9 px-3 text-xs" @click="openOperation('receive', lastResult)">Receive Stock</button>
                            @endif
                            @if($canUseForRepair)
                                <button type="button" class="btn btn-q h-9 px-3 text-xs" @click="openOperation('repair', lastResult)">Use for Repair</button>
                            @endif
                            @if($canManageParts)
                                <button type="button" class="btn btn-q h-9 px-3 text-xs" @click="openOperation('return', lastResult)">Return Unused</button>
                                <button type="button" class="btn btn-q h-9 px-3 text-xs text-[var(--status-danger-fg)]" @click="openOperation('damaged', lastResult)">Mark Damaged</button>
                                <button type="button" class="btn btn-q h-9 px-3 text-xs" @click="openOperation('adjust', lastResult)">Stock Adjustment</button>
                                <button type="button" class="btn btn-q h-9 px-3 text-xs" @click="openLabels(lastResult.id)">Print Barcode</button>
                            @endif
                            <button type="button" class="btn btn-q h-9 px-3 text-xs" @click="openHistory(lastResult)">History</button>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </section>

    {{-- COLLAPSIBLE PHYSICAL STOCK COUNTS PANEL --}}
    @if($canManageParts)
        <section x-show="stockCountsOpen" x-cloak class="panel p-5 flex flex-col gap-3.5 no-print" aria-labelledby="stock-count-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="stock-count-heading" class="hd text-base m-0 text-[var(--ink-primary)]">Physical Stock Counts</h2>
                    <p class="hint text-xs m-0 mt-0.5">Compare physical shelf counts against system stock and post audited variance adjustments.</p>
                </div>
                @if(! $activeStockCount)
                    <form action="{{ route('parts.stock-counts.store') }}" method="POST" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <select name="category_scope" aria-label="Stock count category scope" class="input-box h-9 text-xs w-44">
                            <option value="all">All categories</option>
                            @foreach($categories as $catOption)
                                <option value="{{ $catOption }}">{{ $catOption }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-p h-9 px-3.5 text-xs">Start count session</button>
                    </form>
                @else
                    <span class="chip dg">Active session: {{ $activeStockCount->reference_number }}</span>
                @endif
            </div>

            @if($activeStockCount)
                <form action="{{ route('parts.stock-counts.finalize', $activeStockCount) }}" method="POST" class="flex flex-col gap-3">
                    @csrf
                    <div class="table-scroll-wrap">
                        <table class="shop-table min-w-[640px]">
                            <thead>
                                <tr>
                                    <th scope="col">Part</th>
                                    <th scope="col">Location</th>
                                    <th scope="col">System Qty</th>
                                    <th scope="col">Counted Qty</th>
                                    <th scope="col">Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($activeStockCount->items as $scItem)
                                    <tr>
                                        <td class="font-semibold">{{ $scItem->part?->name ?? 'Part' }} <span class="hint font-mono text-xs">{{ $scItem->part?->code }}</span></td>
                                        <td class="hint text-xs">{{ $scItem->part?->bin_location ?? '—' }}</td>
                                        <td class="tabular-nums font-semibold">{{ $scItem->system_quantity }}</td>
                                        <td>
                                            <input type="number"
                                                   name="items[{{ $scItem->id }}][counted_quantity]"
                                                   value="{{ $scItem->counted_quantity ?? $scItem->system_quantity }}"
                                                   min="0"
                                                   max="99999"
                                                   class="input-box h-9 w-24 text-xs tabular-nums">
                                        </td>
                                        <td>
                                            <input type="text"
                                                   name="items[{{ $scItem->id }}][notes]"
                                                   value="{{ $scItem->notes }}"
                                                   class="input-box h-9 text-xs"
                                                   placeholder="Variance note (optional)">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <button type="submit"
                                formaction="{{ route('parts.stock-counts.update', $activeStockCount) }}"
                                name="_method"
                                value="PATCH"
                                class="btn btn-q h-9 px-4 text-xs">
                            Save draft
                        </button>
                        <button type="submit" class="btn btn-p h-9 px-4 text-xs">
                            Finalize &amp; post variances
                        </button>
                    </div>
                </form>
            @endif
        </section>
    @endif

    {{-- INVENTORY CATALOG TABLE WITH TOOLBAR, FILTERS, SORTING, ACTION MENU & PAGINATION --}}
    <section class="panel flex flex-col no-print" aria-labelledby="parts-table-heading">
        <div class="p-4 border-b border-[var(--border-row)] flex flex-wrap items-center justify-between gap-3">
            <h2 id="parts-table-heading" class="hd text-base m-0 text-[var(--ink-primary)]">
                Parts Catalog
                <span class="hint text-xs font-normal ml-1 tabular-nums">({{ $parts->total() }} {{ \Illuminate\Support\Str::plural('item', $parts->total()) }})</span>
            </h2>

            <form action="{{ route('parts.index') }}" method="GET" class="flex flex-wrap items-center gap-2 flex-1 justify-end min-w-[260px]">
                <label for="parts-search" class="visually-hidden">Search inventory</label>
                <input id="parts-search"
                       type="search"
                       name="q"
                       value="{{ $search }}"
                       placeholder="Search SKU, barcode, product, supplier…"
                       class="input-box h-9 text-xs w-full sm:w-56">

                <label for="parts-cat-filter" class="visually-hidden">Filter by category</label>
                <select id="parts-cat-filter" name="category" onchange="this.form.submit()" class="input-box h-9 text-xs w-auto min-w-[130px]">
                    <option value="all" {{ $categoryFilter === 'all' ? 'selected' : '' }}>All categories</option>
                    @foreach($categories as $catOption)
                        <option value="{{ $catOption }}" {{ $categoryFilter === $catOption ? 'selected' : '' }}>{{ $catOption }}</option>
                    @endforeach
                </select>

                <label for="parts-status-filter" class="visually-hidden">Filter by stock status</label>
                <select id="parts-status-filter" name="status" onchange="this.form.submit()" class="input-box h-9 text-xs w-auto min-w-[120px]">
                    <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>All statuses</option>
                    <option value="in_stock" {{ $statusFilter === 'in_stock' ? 'selected' : '' }}>In stock</option>
                    <option value="low" {{ $statusFilter === 'low' ? 'selected' : '' }}>Low stock</option>
                    <option value="out" {{ $statusFilter === 'out' ? 'selected' : '' }}>Out of stock</option>
                </select>

                <label for="parts-sort" class="visually-hidden">Sort inventory</label>
                <select id="parts-sort" name="sort" onchange="this.form.submit()" class="input-box h-9 text-xs w-auto min-w-[135px]">
                    <option value="code" {{ $sort === 'code' ? 'selected' : '' }}>Sort: SKU</option>
                    <option value="name" {{ $sort === 'name' ? 'selected' : '' }}>Sort: Product A–Z</option>
                    <option value="stock_asc" {{ $sort === 'stock_asc' ? 'selected' : '' }}>Sort: Stock low–high</option>
                    <option value="stock_desc" {{ $sort === 'stock_desc' ? 'selected' : '' }}>Sort: Stock high–low</option>
                    @unless($isTech)
                        <option value="cost_desc" {{ $sort === 'cost_desc' ? 'selected' : '' }}>Sort: Highest cost</option>
                    @endunless
                    <option value="price_desc" {{ $sort === 'price_desc' ? 'selected' : '' }}>Sort: Highest price</option>
                </select>

                <button type="submit" class="btn btn-q h-9 px-3 text-xs">Filter</button>
                @if($search !== '' || $categoryFilter !== 'all' || $statusFilter !== 'all' || $sort !== 'code')
                    <a href="{{ route('parts.index') }}" class="text-xs lk px-1">Reset</a>
                @endif
            </form>
        </div>

        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="parts-table-heading">
            <table class="shop-table {{ $isTech ? 'min-w-[820px]' : 'min-w-[1040px]' }}">
                <thead>
                    <tr>
                        <th scope="col">SKU / Barcode</th>
                        <th scope="col">Product</th>
                        <th scope="col">Category</th>
                        <th scope="col">Supplier / Location</th>
                        <th scope="col" class="text-right">Available</th>
                        <th scope="col" class="text-right">Min Stock</th>
                        @unless($isTech)
                            <th scope="col" class="text-right">Purchase Cost</th>
                        @endunless
                        <th scope="col" class="text-right">Selling Price</th>
                        <th scope="col">Status</th>
                        @if($canManageParts)
                            <th scope="col" class="text-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($parts as $pt)
                        @php
                            $ptPayload = $initialPartsMap[$pt->id];
                        @endphp
                        <tr :class="lastResult && lastResult.id === {{ $pt->id }} ? 'is-selected' : ''">
                            <td class="whitespace-nowrap">
                                <div class="font-mono text-xs font-bold text-[var(--ink-primary)]">{{ $pt->code }}</div>
                                <div class="font-mono text-[11px] hint mt-0.5">{{ $pt->barcode ?: '—' }}</div>
                            </td>
                            <td>
                                <div class="font-semibold text-sm text-[var(--ink-primary)]">{{ $pt->name }}</div>
                                @if($pt->compatible_model)
                                    <div class="hint text-xs mt-0.5">{{ $pt->compatible_model }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                <span class="text-xs font-medium px-2 py-0.5 rounded bg-[var(--surface-subtle)] border border-[var(--border-row)] text-[var(--ink-primary)]">
                                    {{ $pt->category }}
                                </span>
                            </td>
                            <td>
                                <div class="text-xs font-medium text-[var(--ink-primary)]">{{ $pt->supplier_name ?: '—' }}</div>
                                <div class="hint text-[11px] mt-0.5">{{ $pt->bin_location ?: 'Unassigned bin' }}</div>
                            </td>
                            <td class="text-right tabular-nums font-bold text-sm text-[var(--ink-primary)]"
                                x-text="partsMap[{{ $pt->id }}] ? partsMap[{{ $pt->id }}].stock_quantity : {{ $pt->stock_quantity }}">
                                {{ $pt->stock_quantity }}
                            </td>
                            <td class="text-right tabular-nums text-xs hint">
                                {{ $pt->reorder_level }}
                            </td>
                            @unless($isTech)
                                <td class="text-right tabular-nums text-xs text-[var(--ink-muted)] whitespace-nowrap">
                                    ₱{{ number_format((float) $pt->cost_price, 2) }}
                                </td>
                            @endunless
                            <td class="text-right tabular-nums text-sm font-semibold text-[var(--ink-primary)] whitespace-nowrap">
                                ₱{{ number_format((float) $pt->unit_price, 2) }}
                                @unless($isTech)
                                    @php
                                        $markupVal = $pt->effectiveMarkupPercent();
                                        $markupLabel = rtrim(rtrim(number_format($markupVal, 2), '0'), '.');
                                    @endphp
                                    <div class="hint text-[11px] font-normal">
                                        {{ $pt->is_price_overridden ? 'Override' : "+{$markupLabel}%" }}
                                    </div>
                                @endunless
                            </td>
                            <td class="whitespace-nowrap">
                                <span :class="partsMap[{{ $pt->id }}] ? partsMap[{{ $pt->id }}].chip_class : '{{ $pt->chipClass() }}'"
                                      x-text="partsMap[{{ $pt->id }}] ? partsMap[{{ $pt->id }}].status_label : '{{ $pt->statusLabel() }}'">
                                    {{ $pt->statusLabel() }}
                                </span>
                            </td>
                            @if($canManageParts)
                                <td class="text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1.5 whitespace-nowrap">
                                        <button type="button"
                                                class="sb h-8 px-2.5 text-xs"
                                                @click="openEdit(@js($ptPayload))">
                                            Edit
                                        </button>
                                        <button type="button"
                                                class="sb h-8 px-2.5 text-xs text-[var(--status-danger-fg)]"
                                                @click="openDeletePart(@js(route('parts.destroy', $pt)), @js($pt->name))">
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ ($isTech ? 8 : 9) + ($canManageParts ? 1 : 0) }}" class="p-10 text-center">
                                <p class="font-semibold text-sm text-[var(--ink-primary)] m-0">No parts match your current filters.</p>
                                <p class="hint text-xs mt-1 mb-3">Try clearing your search or switching the category/status filter.</p>
                                <a href="{{ route('parts.index') }}" class="btn btn-q h-9 px-3.5 text-xs">Reset filters</a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- PAGINATION BAR --}}
        @if($parts->hasPages())
            <div class="px-4 py-3 border-t border-[var(--border-row)] flex flex-wrap items-center justify-between gap-3 text-xs">
                <span class="hint tabular-nums">
                    Showing {{ $parts->firstItem() }}–{{ $parts->lastItem() }} of {{ $parts->total() }} parts
                </span>
                <div class="flex items-center gap-1.5">
                    @if($parts->onFirstPage())
                        <span class="sb h-8 px-3 opacity-50 pointer-events-none">Previous</span>
                    @else
                        <a href="{{ $parts->previousPageUrl() }}" class="sb h-8 px-3 no-underline">Previous</a>
                    @endif
                    <span class="px-2.5 hint tabular-nums">Page {{ $parts->currentPage() }} of {{ $parts->lastPage() }}</span>
                    @if($parts->hasMorePages())
                        <a href="{{ $parts->nextPageUrl() }}" class="sb h-8 px-3 no-underline">Next</a>
                    @else
                        <span class="sb h-8 px-3 opacity-50 pointer-events-none">Next</span>
                    @endif
                </div>
            </div>
        @endif
    </section>

    {{-- RECENT STOCK MOVEMENTS LEDGER --}}
    <section class="panel no-print" aria-labelledby="parts-usage-heading">
        <div class="ph">
            <h2 id="parts-usage-heading" class="hd text-base m-0 text-[var(--ink-primary)]">Recent Stock Movements</h2>
            <span class="hint text-xs">Immutable audit ledger</span>
        </div>
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="parts-usage-heading">
            <table class="shop-table min-w-[760px]">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Operation</th>
                        <th scope="col">Part</th>
                        <th scope="col" class="text-right">Qty</th>
                        <th scope="col">Balance</th>
                        <th scope="col">Reason / Ticket</th>
                        <th scope="col">User</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($usageHistory as $usage)
                        <tr>
                            <td class="hint text-xs whitespace-nowrap tabular-nums">{{ $usage->created_at?->format('M j, g:i A') }}</td>
                            <td class="text-xs font-semibold whitespace-nowrap text-[var(--ink-primary)]">{{ $usage->typeLabel() }}</td>
                            <td class="text-xs font-medium text-[var(--ink-primary)]">{{ $usage->part_name }}</td>
                            <td class="text-right tabular-nums font-semibold text-xs">{{ $usage->quantity }}</td>
                            <td class="tabular-nums text-xs hint whitespace-nowrap">
                                @if($usage->balance_before !== null && $usage->balance_after !== null)
                                    {{ $usage->balance_before }} &rarr; <strong class="text-[var(--ink-primary)]">{{ $usage->balance_after }}</strong>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="text-xs">
                                {{ $usage->reason ?? '—' }}
                                @if($usage->ticket_number)
                                    <span class="font-mono font-semibold text-[var(--link-amber)] ml-1">{{ $usage->ticket_number }}</span>
                                @endif
                            </td>
                            <td class="hint text-xs whitespace-nowrap">{{ $usage->user?->name ?? 'System' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 text-center hint text-xs">No stock movements recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- DEDICATED OPERATION MODAL (RECEIVE / REPAIR / DAMAGED / RETURN / ADJUST WITH REVIEW -> CONFIRM) --}}
    <dialog x-modal="opModal"
            @close="opModal = false"
            closedby="any"
            aria-labelledby="op-modal-title"
            class="shop-dialog border-t-4 border-t-[#F5A623]">
        <div class="p-6 flex flex-col gap-4" x-show="opPart">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="hint text-[11px] font-semibold uppercase tracking-wider" x-text="opStep === 'form' ? 'Step 1 of 2 · Enter Details' : 'Step 2 of 2 · Review & Confirm'"></span>
                    <h2 id="op-modal-title" class="hd text-xl leading-tight m-0 mt-0.5 text-[var(--ink-primary)]" x-text="opTitle()"></h2>
                </div>
                <button type="button" class="sb h-8 w-8 p-0" @click="opModal = false" aria-label="Close modal">&times;</button>
            </div>

            <div class="p-3 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-row)] flex items-center justify-between gap-3 text-xs">
                <div class="min-w-0">
                    <div class="font-semibold text-[var(--ink-primary)] truncate" x-text="opPart?.name"></div>
                    <div class="hint font-mono" x-text="opPart?.code + (opPart?.barcode ? ' · ' + opPart.barcode : '')"></div>
                </div>
                <div class="text-right shrink-0">
                    <span class="hint block">Current stock</span>
                    <strong class="text-sm tabular-nums text-[var(--ink-primary)]" x-text="opPart?.stock_quantity"></strong>
                </div>
            </div>

            <div x-show="opError" x-cloak role="alert" class="px-3 py-2 rounded-md bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] text-xs font-semibold" x-text="opError"></div>

            <form :action="opFormAction()" method="POST" class="flex flex-col gap-3.5">
                @csrf
                <template x-if="opType !== 'repair'">
                    <input type="hidden" name="type" :value="opBackendType()">
                </template>
                <template x-if="opType === 'repair'">
                    <input type="hidden" name="part_id" :value="opPart?.id">
                </template>

                {{-- STEP 1: OPERATION-SPECIFIC FIELDS --}}
                <div x-show="opStep === 'form'" class="flex flex-col gap-3">
                    <template x-if="opType === 'receive'">
                        <div class="flex flex-col gap-3">
                            <div class="fld">
                                <label for="op-supplier">Supplier</label>
                                <input id="op-supplier" name="supplier_name" type="text" list="parts-supplier-options" x-model="opSupplier" class="input-box" placeholder="Supplier name" required>
                            </div>
                            <div class="grid grid-cols-3 gap-2.5">
                                <div class="fld">
                                    <label for="op-qty-r">Quantity</label>
                                    <input id="op-qty-r" name="quantity" type="number" min="1" max="999" x-model.number="opQty" class="input-box tabular-nums" required>
                                </div>
                                <div class="fld">
                                    <label for="op-cost">Purchase Cost (₱)</label>
                                    <input id="op-cost" name="unit_cost" type="number" step="0.01" min="0" x-model.number="opUnitCost" class="input-box tabular-nums" required>
                                </div>
                                <div class="fld">
                                    <label for="op-markup">Markup (%)</label>
                                    <input id="op-markup" name="markup_percent" type="number" step="0.01" min="0" max="500" x-model.number="opMarkup" class="input-box tabular-nums" required>
                                </div>
                            </div>
                            <div class="p-3 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-row)] text-xs flex flex-wrap justify-between gap-2">
                                <span>New Selling Price: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(opReceiveSellingPrice())"></strong></span>
                                <span>Total Purchase Cost: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(opReceiveTotalCost())"></strong></span>
                            </div>
                            <div class="fld">
                                <label for="op-notes-r">Notes (optional)</label>
                                <input id="op-notes-r" name="notes" type="text" x-model="opNotes" class="input-box" placeholder="Invoice / delivery receipt reference">
                            </div>
                        </div>
                    </template>

                    <template x-if="opType === 'repair'">
                        <div class="flex flex-col gap-3">
                            <input type="hidden" name="operation_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <div class="fld">
                                <label for="op-ticket">Active Approved Repair Ticket</label>
                                <select id="op-ticket" x-model="opTicketId" class="input-box" required>
                                    <option value="">Select repair ticket…</option>
                                    @foreach($activeRepairTickets as $rt)
                                        <option value="{{ $rt->ticket_number }}">{{ $rt->ticket_number }} — {{ $rt->device?->brand_model ?? 'Device' }} ({{ $rt->customer?->name }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="fld w-32">
                                <label for="op-qty-rep">Quantity</label>
                                <input id="op-qty-rep" name="quantity" type="number" min="1" max="50" x-model.number="opQty" class="input-box tabular-nums" required>
                            </div>
                        </div>
                    </template>

                    <template x-if="opType === 'damaged'">
                        <div class="flex flex-col gap-3">
                            <div class="fld w-32">
                                <label for="op-qty-d">Damaged Qty</label>
                                <input id="op-qty-d" name="quantity" type="number" min="1" max="999" x-model.number="opQty" class="input-box tabular-nums" required>
                            </div>
                            <div class="fld">
                                <label for="op-reason-d">Damage / Defect Reason</label>
                                <input id="op-reason-d" name="reason" type="text" x-model="opReason" class="input-box" placeholder="e.g. DOA screen, cracked flex cable, swollen battery" required>
                            </div>
                            <div class="fld">
                                <label for="op-notes-d">Notes (optional)</label>
                                <input id="op-notes-d" name="notes" type="text" x-model="opNotes" class="input-box" placeholder="Supplier RMA or technician notes">
                            </div>
                        </div>
                    </template>

                    <template x-if="opType === 'return'">
                        <div class="flex flex-col gap-3">
                            <div class="fld w-32">
                                <label for="op-qty-ret">Returned Qty</label>
                                <input id="op-qty-ret" name="quantity" type="number" min="1" max="999" x-model.number="opQty" class="input-box tabular-nums" required>
                            </div>
                            <div class="fld">
                                <label for="op-reason-ret">Return Reason</label>
                                <input id="op-reason-ret" name="reason" type="text" x-model="opReason" class="input-box" placeholder="e.g. Unused part returned from bench / wrong model pulled" required>
                            </div>
                        </div>
                    </template>

                    <template x-if="opType === 'adjust'">
                        <div class="flex flex-col gap-3">
                            <div class="grid grid-cols-2 gap-3">
                                <div class="fld">
                                    <label for="op-dir">Adjustment Type</label>
                                    <select id="op-dir" name="direction" x-model="opDirection" class="input-box">
                                        <option value="in">Add stock (+)</option>
                                        <option value="out">Deduct stock (−)</option>
                                    </select>
                                </div>
                                <div class="fld">
                                    <label for="op-qty-a">Quantity</label>
                                    <input id="op-qty-a" name="quantity" type="number" min="1" max="999" x-model.number="opQty" class="input-box tabular-nums" required>
                                </div>
                            </div>
                            <div class="fld">
                                <label for="op-reason-a">Adjustment Reason</label>
                                <input id="op-reason-a" name="reason" type="text" x-model="opReason" class="input-box" placeholder="e.g. Shelf recount correction" required>
                            </div>
                            <div class="fld">
                                <label for="op-notes-a">Audit Notes (optional)</label>
                                <input id="op-notes-a" name="notes" type="text" x-model="opNotes" class="input-box" placeholder="Additional context for audit log">
                            </div>
                        </div>
                    </template>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="btn btn-q h-9 px-4 text-xs" @click="opModal = false">Cancel</button>
                        <button type="button" class="btn btn-p h-9 px-4 text-xs" @click="advanceToConfirm()">Review &amp; Continue</button>
                    </div>
                </div>

                {{-- STEP 2: FINAL CONFIRMATION --}}
                <div x-show="opStep === 'confirm'" x-cloak class="flex flex-col gap-3.5">
                    <div class="p-4 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-panel)] flex flex-col gap-2 text-xs">
                        <div class="flex justify-between"><span class="hint">Operation</span><strong class="text-[var(--ink-primary)]" x-text="opTitle()"></strong></div>
                        <div class="flex justify-between"><span class="hint">Quantity</span><strong class="tabular-nums text-[var(--ink-primary)]" x-text="opQty"></strong></div>
                        <div class="flex justify-between"><span class="hint">Stock Balance</span><strong class="tabular-nums text-[var(--ink-primary)]" x-text="(opPart?.stock_quantity ?? 0) + ' → ' + opPredictedStock()"></strong></div>
                        <template x-if="opReason">
                            <div class="flex justify-between gap-4"><span class="hint">Reason</span><strong class="text-[var(--ink-primary)] text-right" x-text="opReason"></strong></div>
                        </template>
                        <template x-if="opType === 'receive'">
                            <div class="flex justify-between"><span class="hint">New Selling Price</span><strong class="tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(opReceiveSellingPrice())"></strong></div>
                        </template>
                    </div>

                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" class="btn btn-q h-9 px-4 text-xs" @click="opStep = 'form'">Back</button>
                        <button type="submit" class="btn btn-p h-9 px-4 text-xs">Confirm &amp; Save</button>
                    </div>
                </div>
            </form>
        </div>
    </dialog>

    {{-- VIEW PRODUCT DETAILS MODAL --}}
    <dialog x-modal="detailModal"
            @close="detailModal = false"
            closedby="any"
            aria-labelledby="detail-modal-title"
            class="shop-dialog border-t-4 border-t-[#F5A623]">
        <div class="p-6 flex flex-col gap-4" x-show="detailPart">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="font-mono text-xs hint" x-text="detailPart?.code + (detailPart?.barcode ? ' · ' + detailPart.barcode : '')"></span>
                    <h2 id="detail-modal-title" class="hd text-xl m-0 mt-0.5 text-[var(--ink-primary)]" x-text="detailPart?.name"></h2>
                </div>
                <button type="button" class="sb h-8 w-8 p-0" @click="detailModal = false" aria-label="Close details">&times;</button>
            </div>
            <dl class="grid grid-cols-2 gap-3 text-xs m-0 p-4 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-row)]">
                <div><dt class="hint">Category</dt><dd class="m-0 font-semibold text-[var(--ink-primary)]" x-text="detailPart?.category"></dd></div>
                <div><dt class="hint">Status</dt><dd class="m-0 font-semibold text-[var(--ink-primary)]" x-text="detailPart?.status_label"></dd></div>
                <div><dt class="hint">Available Stock</dt><dd class="m-0 font-bold tabular-nums text-[var(--ink-primary)]" x-text="detailPart?.stock_quantity + ' (Min ' + detailPart?.reorder_level + ')'"></dd></div>
                <div><dt class="hint">Storage Location</dt><dd class="m-0 font-medium text-[var(--ink-primary)]" x-text="detailPart?.bin_location || 'Unassigned'"></dd></div>
                <div><dt class="hint">Supplier</dt><dd class="m-0 font-medium text-[var(--ink-primary)]" x-text="detailPart?.supplier_name || '—'"></dd></div>
                <div><dt class="hint">Compatible Model</dt><dd class="m-0 font-medium text-[var(--ink-primary)]" x-text="detailPart?.compatible_model || 'General'"></dd></div>
                @unless($isTech)
                    <div><dt class="hint">Purchase Cost</dt><dd class="m-0 font-semibold tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(detailPart?.cost_price)"></dd></div>
                @endunless
                <div><dt class="hint">Selling Price</dt><dd class="m-0 font-bold tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(detailPart?.unit_price)"></dd></div>
            </dl>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-q h-9 px-4 text-xs" @click="detailModal = false">Close</button>
            </div>
        </div>
    </dialog>

    {{-- PER-PART MOVEMENT HISTORY MODAL --}}
    <dialog x-modal="historyModal"
            @close="historyModal = false"
            closedby="any"
            aria-labelledby="history-modal-title"
            class="shop-dialog shop-dialog--wide border-t-4 border-t-[#F5A623]">
        <div class="p-6 flex flex-col gap-4" x-show="historyPart">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="hint text-xs font-mono" x-text="historyPart?.code"></span>
                    <h2 id="history-modal-title" class="hd text-xl m-0 mt-0.5 text-[var(--ink-primary)]" x-text="'Movement History — ' + (historyPart?.name || '')"></h2>
                </div>
                <button type="button" class="sb h-8 w-8 p-0" @click="historyModal = false" aria-label="Close history">&times;</button>
            </div>
            <div class="table-scroll-wrap">
                <table class="shop-table min-w-[540px]">
                    <thead>
                        <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Operation</th>
                            <th scope="col" class="text-right">Qty</th>
                            <th scope="col">Balance</th>
                            <th scope="col">Reason</th>
                            <th scope="col">User</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-if="!(partMovementsMap[historyPart?.id] || []).length">
                            <tr><td colspan="6" class="p-5 text-center hint text-xs">No recorded stock movements for this part yet.</td></tr>
                        </template>
                        <template x-for="(mv, i) in (partMovementsMap[historyPart?.id] || [])" :key="i">
                            <tr>
                                <td class="hint text-xs whitespace-nowrap tabular-nums" x-text="mv.when"></td>
                                <td class="text-xs font-semibold" x-text="mv.type"></td>
                                <td class="text-right tabular-nums text-xs font-semibold" x-text="mv.qty"></td>
                                <td class="text-xs tabular-nums hint" x-text="(mv.before !== null && mv.after !== null) ? (mv.before + ' → ' + mv.after) : '—'"></td>
                                <td class="text-xs" x-text="mv.reason + (mv.ticket ? ' (' + mv.ticket + ')' : '')"></td>
                                <td class="hint text-xs" x-text="mv.user"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div class="flex justify-end">
                <button type="button" class="btn btn-q h-9 px-4 text-xs" @click="historyModal = false">Close</button>
            </div>
        </div>
    </dialog>

    @if($canManageParts)
        {{-- ADD / EDIT PART MODAL --}}
        <dialog x-modal="partModal"
                @close="partModal = false"
                closedby="any"
                aria-labelledby="part-modal-title"
                class="shop-dialog border-t-4 border-t-[#F5A623]">
            <div class="p-6 flex flex-col gap-3.5">
                <h2 id="part-modal-title" class="hd text-2xl leading-tight m-0 text-[var(--ink-primary)]" x-text="editPart ? 'Edit Product' : 'Add Product'"></h2>
                <form :action="editPart ? `/parts/${editPart.id}` : '{{ route('parts.store') }}'" method="POST" class="flex flex-col gap-3.5">
                    @csrf
                    <template x-if="editPart"><input type="hidden" name="_method" value="PATCH"></template>

                    <div class="fld">
                        <label for="f-pcat">Category</label>
                        <select id="f-pcat" name="category" x-model="draftCategory" class="input-box" required>
                            @foreach($categories as $catOption)
                                <option value="{{ $catOption }}">{{ $catOption }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="fld">
                        <label for="f-pn">Product name</label>
                        <input class="input-box" id="f-pn" name="name" type="text" :value="editPart ? editPart.name : ''" placeholder="e.g. Battery iPhone 13 or LCD Samsung A54 OLED" required>
                    </div>

                    <div class="flex gap-3 flex-wrap">
                        <div class="fld flex-[1_1_200px]">
                            <label for="f-pm">Compatible device / model</label>
                            <input class="input-box" id="f-pm" name="compatible_model" type="text" :value="editPart ? (editPart.compatible_model || '') : ''" placeholder="e.g. iPhone 13 / A2633">
                        </div>
                        <div class="fld flex-[0_1_140px]">
                            <label for="f-pb">Storage location</label>
                            <input class="input-box" id="f-pb" name="bin_location" type="text" :value="editPart ? (editPart.bin_location || '') : ''" placeholder="e.g. Rack B-02">
                        </div>
                    </div>

                    <div class="flex gap-3 flex-wrap">
                        <div class="fld flex-[1_1_160px]">
                            <label for="f-pc">SKU (blank to auto-generate)</label>
                            <input class="input-box font-mono" id="f-pc" name="code" type="text" x-model="draftCode" autocorrect="off" autocapitalize="characters" spellcheck="false" placeholder="e.g. P-011">
                        </div>
                        <div class="fld flex-[1_1_180px]">
                            <label for="f-pbc">Barcode (EAN / UPC / Code 128)</label>
                            <input class="input-box font-mono" id="f-pbc" name="barcode" type="text" x-model="draftBarcode" autocorrect="off" autocapitalize="characters" spellcheck="false" placeholder="Scan or type barcode">
                        </div>
                    </div>

                    <div class="fld">
                        <label for="f-ps">Supplier</label>
                        <input class="input-box" id="f-ps" name="supplier_name" type="text" list="parts-supplier-options" :value="editPart ? (editPart.supplier_name || '') : ''" placeholder="Select or type supplier name">
                        <datalist id="parts-supplier-options">
                            @foreach($supplierNames as $supplierOption)
                                <option value="{{ $supplierOption }}"></option>
                            @endforeach
                        </datalist>
                    </div>

                    {{-- PRICING & MARKUP SECTION --}}
                    <div class="p-3.5 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-row)] flex flex-col gap-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-[var(--ink-primary)]">Markup &amp; Pricing</span>
                            <label class="flex items-center gap-1.5 text-xs font-medium cursor-pointer select-none text-[var(--ink-muted)]">
                                <input type="checkbox" name="is_price_overridden" value="1" x-model="draftPriceOverridden" @change="if (draftPriceOverridden && !draftOverridePrice) draftOverridePrice = calculatedSellingPrice()" class="w-4 h-4 accent-[#F5A623]">
                                Manual price override
                            </label>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <div class="fld">
                                <label for="f-pcost">Purchase Cost (₱)</label>
                                <input class="input-box tabular-nums" id="f-pcost" name="cost_price" type="number" step="0.01" min="0" x-model.number="draftCostPrice" required>
                            </div>
                            <div class="fld">
                                <label for="f-pmarkup">Markup (%)</label>
                                <input class="input-box tabular-nums" id="f-pmarkup" name="markup_percent" type="number" step="0.01" min="0" max="500" x-model.number="draftMarkupPercent" required>
                            </div>
                            <div class="fld">
                                <label for="f-pp" x-text="draftPriceOverridden ? 'Selling Price (Override ₱)' : 'Selling Price (Auto)'">Selling Price (Auto)</label>
                                <template x-if="!draftPriceOverridden">
                                    <input class="input-box tabular-nums font-bold bg-[var(--surface-panel)]" id="f-pp" type="text" :value="formatCurrency(calculatedSellingPrice())" readonly tabindex="-1">
                                </template>
                                <template x-if="draftPriceOverridden">
                                    <input class="input-box tabular-nums font-bold" id="f-pp" type="number" step="0.01" min="0" x-model.number="draftOverridePrice" required>
                                </template>
                                <input type="hidden" name="unit_price" :value="effectiveSellingPrice()">
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs hint">
                            <span>Expected markup: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="(calculatedMarkupAmount() >= 0 ? '+' : '') + formatCurrency(calculatedMarkupAmount())"></strong></span>
                            <span>Profit margin: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="calculatedProfitMargin() + '%'"></strong></span>
                        </div>

                        <div class="fld" x-show="draftPriceOverridden" x-cloak>
                            <label for="f-por">Override reason</label>
                            <input class="input-box text-xs" id="f-por" name="price_override_reason" type="text" x-model="draftOverrideReason" placeholder="e.g. Promotional pricing or market adjustment">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="fld">
                            <label for="f-pl" x-text="editPart ? 'Available Stock (locked)' : 'Opening Stock'">Opening Stock</label>
                            <input class="input-box tabular-nums"
                                   :class="editPart ? 'bg-[var(--surface-subtle)] opacity-75' : ''"
                                   id="f-pl"
                                   name="stock_quantity"
                                   type="number"
                                   min="0"
                                   :readonly="Boolean(editPart)"
                                   :value="editPart ? editPart.stock_quantity : '0'">
                        </div>
                        <div class="fld">
                            <label for="f-pa">Minimum Stock Level</label>
                            <input class="input-box tabular-nums" id="f-pa" name="reorder_level" type="number" min="0" :value="editPart ? editPart.reorder_level : '2'">
                        </div>
                    </div>
                    <p x-show="editPart" x-cloak class="hint text-xs -mt-2 m-0">
                        Use Receive Stock, Stock Adjustment, or Physical Stock Counts to change stock quantities with an audit trail.
                    </p>

                    <div class="flex gap-2 justify-end pt-2 no-print">
                        <button type="button" class="btn btn-q h-9 px-4 text-xs" @click="partModal = false">Cancel</button>
                        <button type="submit" class="btn btn-p h-9 px-4 text-xs">Save Product</button>
                    </div>
                </form>
            </div>
        </dialog>

        {{-- BARCODE LABELS PRINT SHEET MODAL --}}
        <dialog x-modal="labelsModal"
                @close="labelsModal = false"
                closedby="any"
                aria-labelledby="part-labels-title"
                class="shop-dialog shop-dialog--wide border-t-[6px] border-t-[#F5A623]">
            <div class="p-6 flex flex-col gap-3.5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="part-labels-title" class="hd text-2xl leading-tight m-0 text-[var(--ink-primary)]">Barcode Bin Labels</h2>
                    <div class="flex flex-wrap gap-1.5 no-print" role="group" aria-label="Filter labels to print">
                        <button type="button" class="tab-pill" :class="labelFilter === 'all' ? 'active' : ''" @click="selectedLabelId = null; labelFilter = 'all'">All</button>
                        <button type="button" class="tab-pill" :class="labelFilter === 'Battery' ? 'active' : ''" @click="selectedLabelId = null; labelFilter = 'Battery'">Batteries</button>
                        <button type="button" class="tab-pill" :class="labelFilter === 'LCD' ? 'active' : ''" @click="selectedLabelId = null; labelFilter = 'LCD'">LCDs</button>
                    </div>
                </div>
                <p class="hint m-0 text-xs no-print">Each label includes a scannable <strong>Code 128 barcode</strong> ready for USB barcode scanners.</p>
                <div class="grid grid-cols-[repeat(auto-fill,minmax(215px,1fr))] gap-3">
                    @foreach($allParts as $labelPart)
                        @php $lbc = $barcodeMap[$labelPart->id]; @endphp
                        <div x-show="shouldShowLabel({{ $labelPart->id }}, '{{ $labelPart->category }}')"
                             class="border border-dashed border-[var(--border-control)] rounded-md p-3.5 bg-white text-[#111111] flex flex-col items-center gap-2 text-center break-inside-avoid">
                            <div class="w-full flex items-center justify-between gap-2 text-[11px]">
                                <span class="font-semibold">{{ $labelPart->category }}</span>
                                <span class="text-[#4F5D56]">{{ $labelPart->bin_location ?: 'Shelf Bin' }}</span>
                            </div>
                            <span class="font-bold text-sm leading-snug">{{ $labelPart->name }}</span>
                            @if($labelPart->compatible_model)
                                <span class="text-[11px] text-[#4F5D56] leading-tight">{{ $labelPart->compatible_model }}</span>
                            @endif
                            <span class="hd text-base leading-none">{{ $labelPart->code }}</span>
                            <svg viewBox="{{ $lbc['viewBox'] }}" class="w-full max-w-[195px] h-12 bg-white mt-0.5" role="img" aria-label="Code 128 barcode for {{ $lbc['value'] }}">
                                <path d="{{ $lbc['path'] }}" fill="#111"></path>
                            </svg>
                            <span class="font-mono text-xs tracking-wider font-semibold">{{ $lbc['value'] }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="flex gap-2 justify-end no-print">
                    <button type="button" class="btn btn-q h-9 px-4 text-xs" @click="labelsModal = false">Close</button>
                    <button type="button" class="btn btn-p h-9 px-4 text-xs" onclick="window.print()">Print Labels</button>
                </div>
            </div>
        </dialog>

        {{-- DELETE PART CONFIRMATION MODAL --}}
        <dialog x-modal="deletePartModal"
                @close="deletePartModal = false"
                closedby="any"
                aria-labelledby="delete-part-title"
                class="shop-dialog border-t-4 border-t-[#9A2A14]">
            <div class="p-6 flex flex-col gap-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="delete-part-title" class="hd text-xl leading-tight m-0 text-[var(--status-danger-fg)]">Delete Product</h2>
                    <button type="button" class="sb h-8 w-8 p-0" @click="deletePartModal = false" aria-label="Close confirmation">&times;</button>
                </div>
                <p class="m-0 text-sm text-[var(--ink-primary)] leading-relaxed">
                    Delete <strong x-text="deletePartName"></strong> from active inventory? Historical stock movements and repair records will be safely preserved.
                </p>
                <div class="flex gap-2 justify-end pt-1">
                    <button type="button" class="btn btn-q h-9 px-4 text-xs" @click="deletePartModal = false">Cancel</button>
                    <form :action="deletePartUrl" method="POST" class="m-0">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn h-9 px-4 text-xs bg-[#9A2A14] hover:bg-[#7A1E0D] text-white border-[#9A2A14]">Delete Product</button>
                    </form>
                </div>
            </div>
        </dialog>
    @endif
</main>
@endsection
