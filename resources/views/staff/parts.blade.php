@extends('layouts.staff')
@section('title', 'Parts inventory')
@section('crumb', 'Parts inventory')

@section('content')
@php
    $user = auth()->user();
    $canManageParts = $user->can('create', \App\Models\Part::class);
    $isTech = $user->isTechnician();
    $labelCategories = $allParts->pluck('category')->unique()->sort()->values();
    $searchLooksLikeCode = $search !== '' && ! str_contains($search, ' ');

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
        'canManage' => $canManageParts,
        'showValuation' => ! $isTech,
        'defaultMarkupPercent' => (float) $defaultMarkupPercent,
        'partsMap' => $initialPartsMap,
    ];
@endphp

<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 pb-12 flex flex-col gap-5"
      x-data="{
          ...inventoryWorkbench(@js($workbenchConfig)),
          deletePartModal: false,
          deletePartUrl: '',
          deletePartName: '',
          stockCountsOpen: {{ $activeStockCount ? 'true' : 'false' }},
          openDeletePart(url, name) {
              this.deletePartUrl = url;
              this.deletePartName = name;
              this.deletePartModal = true;
          }
      }">

    <x-page-header title="Parts inventory"
                   :description="$canManageParts ? 'Scan a label or search, then click a part to receive or correct its stock.' : 'Scan a label or search to check stock and shelf location.'">
        @unless($canManageParts)
            <x-slot:meta><span class="chip cp">Read-only</span></x-slot:meta>
        @endunless
        @if($canManageParts)
            <x-slot:actions class="grid grid-cols-2 w-full sm:flex sm:w-auto">
                <x-button icon="clipboard-check" x-on:click="stockCountsOpen = !stockCountsOpen" x-bind:aria-expanded="stockCountsOpen">Stock counts</x-button>
                <x-button icon="scan-barcode" x-on:click="openLabels()">Print barcodes</x-button>
                <x-button variant="primary" icon="plus" class="col-span-2 order-first sm:order-none" x-on:click="openAdd()">Add part</x-button>
            </x-slot:actions>
        @endif
    </x-page-header>

    <section class="stat-grid no-print" aria-label="Inventory summary">
        <x-stat-card label="Tracked parts" :value="number_format($totalTracked)"
                     :description="number_format($totalUnits).' '.Str::plural('unit', $totalUnits).' on hand'" />
        <x-stat-card label="Low or out of stock" :value="number_format($lowCount)"
                     :description="$outCount > 0 ? number_format($outCount).' out of stock' : 'No parts out of stock'"
                     :tone="$outCount > 0 ? 'warn' : null" />
        @unless($isTech)
            <x-stat-card label="Cost valuation" :value="'₱'.number_format($costValuation, 2)" description="Purchase cost of stock on hand" />
        @endunless
    </section>

    {{-- COLLAPSIBLE PHYSICAL STOCK COUNTS PANEL --}}
    @if($canManageParts)
        <section x-show="stockCountsOpen" x-cloak class="panel p-5 flex flex-col gap-3.5 no-print" aria-labelledby="stock-count-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="stock-count-heading" class="hd text-base m-0 text-[var(--ink-primary)]">Stock count</h2>
                    <p class="hint text-xs m-0 mt-0.5">Count what is on the shelves. When you finish, stock is corrected to match your counts.</p>
                </div>
                @if(! $activeStockCount)
                    <form action="{{ route('parts.stock-counts.store') }}" method="POST" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <select name="category_scope" aria-label="Parts to count" class="input-box h-9 text-xs w-44">
                            <option value="all">All categories</option>
                            @foreach($categories as $catOption)
                                <option value="{{ $catOption }}">{{ $catOption }}</option>
                            @endforeach
                        </select>
                        <x-button variant="primary" type="submit">Start count</x-button>
                    </form>
                @else
                    <span class="chip dg">Counting · {{ $activeStockCount->reference_number }}</span>
                @endif
            </div>

            @if($activeStockCount)
                @php
                    $countedPartIds = $activeStockCount->items->pluck('part_id');
                    $stockCountScanConfig = [
                        'items' => $activeStockCount->items->map(fn ($scItem) => [
                            'id' => $scItem->id,
                            'code' => $scItem->part?->code,
                            'barcode' => $scItem->part?->barcode,
                            'name' => $scItem->part?->name ?? 'Part',
                        ])->values(),
                        'outsideParts' => $allParts->whereNotIn('id', $countedPartIds)->map(fn ($outsidePart) => [
                            'code' => $outsidePart->code,
                            'barcode' => $outsidePart->barcode,
                            'name' => $outsidePart->name,
                        ])->values(),
                        'counts' => $activeStockCount->items->mapWithKeys(fn ($scItem) => [$scItem->id => $scItem->counted_quantity ?? '']),
                    ];
                @endphp
                <div class="flex flex-col gap-3" x-data="stockCountScanner(@js($stockCountScanConfig))">
                    <div class="fld max-w-md">
                        <label for="stock-count-scan">Scan labels to count</label>
                        <input id="stock-count-scan"
                               data-scan-target="2"
                               type="text"
                               x-model="countScanCode"
                               @keydown.enter="if (!$event.isComposing) { $event.preventDefault(); countScan(); }"
                               autocomplete="off"
                               autocorrect="off"
                               autocapitalize="characters"
                               spellcheck="false"
                               enterkeyhint="done"
                               placeholder="Each scan adds 1 to that part's count"
                               class="input-box font-mono text-sm">
                    </div>
                    <p x-show="countScanMessage" x-cloak role="status" aria-live="polite"
                       class="m-0 px-3 py-2 rounded-md text-xs font-semibold" :class="countScanMessageClass" x-text="countScanMessage"></p>
                    {{-- Enter in a field (a scanner ends each code with Enter) must never finalize the count. --}}
                    <form action="{{ route('parts.stock-counts.finalize', $activeStockCount) }}" method="POST" class="flex flex-col gap-3"
                          @keydown.enter="if ($event.target.tagName === 'INPUT') { $event.preventDefault(); }">
                        @csrf
                        <div class="table-scroll-wrap">
                            <table class="shop-table min-w-[640px]">
                                <thead>
                                    <tr>
                                        <th scope="col">Part</th>
                                        <th scope="col">Location</th>
                                        <th scope="col" class="text-right">In system</th>
                                        <th scope="col">Counted</th>
                                        <th scope="col">Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($activeStockCount->items as $scItem)
                                        <tr id="stock-count-row-{{ $scItem->id }}" :class="lastCountedItemId === {{ $scItem->id }} && 'bg-[var(--status-success-bg)]'">
                                            <td class="font-semibold">{{ $scItem->part?->name ?? 'Part' }} <span class="hint font-mono text-xs">{{ $scItem->part?->code }}</span></td>
                                            <td class="hint text-xs">{{ $scItem->part?->bin_location ?? '—' }}</td>
                                            <td class="text-right tabular-nums font-semibold">{{ $scItem->system_quantity }}</td>
                                            <td>
                                                <input type="number"
                                                       name="items[{{ $scItem->id }}][counted_quantity]"
                                                       x-model="counts[{{ $scItem->id }}]"
                                                       value="{{ $scItem->counted_quantity }}"
                                                       min="0"
                                                       max="99999"
                                                       placeholder="Not counted"
                                                       aria-label="Counted quantity for {{ $scItem->part?->name ?? 'part' }}"
                                                       class="input-box h-9 w-28 text-xs tabular-nums">
                                            </td>
                                            <td>
                                                <input type="text"
                                                       name="items[{{ $scItem->id }}][notes]"
                                                       value="{{ $scItem->notes }}"
                                                       class="input-box h-9 text-xs"
                                                       placeholder="Note (optional)">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="flex flex-wrap items-center justify-end gap-2">
                            <p class="hint text-xs m-0 mr-auto" x-show="uncountedCount > 0" x-cloak
                               x-text="uncountedCount + ' of ' + countItems.length + (countItems.length === 1 ? ' part' : ' parts') + ' not counted yet. Those keep their current stock.'"></p>
                            <x-button type="submit" :formaction="route('parts.stock-counts.update', $activeStockCount)" name="_method" value="PATCH">Save draft</x-button>
                            <x-button variant="primary" type="submit">Finish count and update stock</x-button>
                        </div>
                    </form>
                </div>
            @endif
        </section>
    @endif

    {{-- PARTS TABLE. The search box takes typing and USB scans; an exact SKU or barcode opens that part. --}}
    <section class="panel flex flex-col no-print" aria-labelledby="parts-table-heading">
        <h2 id="parts-table-heading" class="visually-hidden">Parts</h2>
        <form action="{{ route('parts.index') }}" method="GET" role="search"
              class="p-3 sm:p-4 border-b border-[var(--border-row)] flex flex-wrap items-center gap-2"
              @submit="openScannedPart($event)">
            <input type="hidden" name="remember" value="1">
            <label for="parts-search" class="visually-hidden">Scan a label or search parts</label>
            <div class="relative w-full sm:w-72 lg:w-80">
                <x-icon name="search" class="w-4 h-4 text-[var(--ink-muted)] absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input id="parts-search"
                       data-scan-target="1"
                       data-scan-submit="form"
                       type="search"
                       name="q"
                       value="{{ $search }}"
                       autocomplete="off"
                       autocorrect="off"
                       spellcheck="false"
                       enterkeyhint="search"
                       placeholder="Scan or search parts"
                       class="input-box h-9 text-xs w-full pl-9">
            </div>

            <label for="parts-cat-filter" class="visually-hidden">Category</label>
            <select id="parts-cat-filter" name="category" onchange="this.form.submit()" class="input-box h-9 text-xs w-auto">
                <option value="all" @selected($categoryFilter === 'all')>All categories</option>
                @foreach($categories as $catOption)
                    <option value="{{ $catOption }}" @selected($categoryFilter === $catOption)>{{ $catOption }}</option>
                @endforeach
            </select>

            <label for="parts-status-filter" class="visually-hidden">Stock status</label>
            <select id="parts-status-filter" name="status" onchange="this.form.submit()" class="input-box h-9 text-xs w-auto">
                <option value="all" @selected($statusFilter === 'all')>Any stock</option>
                <option value="in_stock" @selected($statusFilter === 'in_stock')>In stock</option>
                <option value="reorder" @selected($statusFilter === 'reorder')>Low or out of stock</option>
                <option value="low" @selected($statusFilter === 'low')>Low stock only</option>
                <option value="out" @selected($statusFilter === 'out')>Out of stock only</option>
            </select>

            <label for="parts-sort" class="visually-hidden">Sort</label>
            <select id="parts-sort" name="sort" onchange="this.form.submit()" class="input-box h-9 text-xs w-auto">
                <option value="code" @selected($sort === 'code')>Sort by SKU</option>
                <option value="name" @selected($sort === 'name')>Sort by name</option>
                <option value="stock_asc" @selected($sort === 'stock_asc')>Lowest stock first</option>
                <option value="stock_desc" @selected($sort === 'stock_desc')>Highest stock first</option>
                @unless($isTech)
                    <option value="cost_desc" @selected($sort === 'cost_desc')>Highest cost first</option>
                @endunless
                <option value="price_desc" @selected($sort === 'price_desc')>Highest price first</option>
            </select>

            @if($search !== '' || $categoryFilter !== 'all' || $statusFilter !== 'all' || $sort !== 'code')
                <x-button :href="route('parts.index', ['reset' => 1])">Clear</x-button>
            @endif

            <span class="hint text-xs tabular-nums ml-auto">{{ number_format($parts->total()) }} {{ \Illuminate\Support\Str::plural('part', $parts->total()) }}</span>
        </form>

        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="parts-table-heading">
            <table class="shop-table">
                <thead>
                    <tr>
                        <th scope="col">Part</th>
                        <th scope="col" class="hidden md:table-cell">Category</th>
                        <th scope="col" class="hidden lg:table-cell">Location</th>
                        <th scope="col" class="text-right">Stock</th>
                        @unless($isTech)
                            <th scope="col" class="text-right hidden lg:table-cell">Cost</th>
                        @endunless
                        <th scope="col" class="text-right hidden sm:table-cell">Price</th>
                        <th scope="col">Status</th>
                        @if($canManageParts)
                            <th scope="col" class="text-right hidden sm:table-cell"><span class="visually-hidden">Actions</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($parts as $pt)
                        <tr>
                            <td class="min-w-[11rem]">
                                <button type="button"
                                        class="bg-transparent border-0 p-0 text-left text-sm font-semibold text-[var(--ink-primary)] cursor-pointer hover:underline underline-offset-2 focus-visible:underline"
                                        @click="openDetail(partsMap[{{ $pt->id }}])">{{ $pt->name }}</button>
                                <div class="hint text-xs mt-0.5">
                                    <span class="font-mono">{{ $pt->code }}</span>@if($pt->compatible_model) · {{ $pt->compatible_model }}@endif
                                </div>
                            </td>
                            <td class="hidden md:table-cell text-xs text-[var(--ink-primary)] whitespace-nowrap">{{ $pt->category }}</td>
                            <td class="hidden lg:table-cell text-xs hint whitespace-nowrap">{{ $pt->bin_location ?: '—' }}</td>
                            <td class="text-right whitespace-nowrap">
                                <span class="tabular-nums font-bold text-sm text-[var(--ink-primary)]"
                                      x-text="partsMap[{{ $pt->id }}] ? partsMap[{{ $pt->id }}].stock_quantity : {{ $pt->stock_quantity }}">{{ $pt->stock_quantity }}</span>
                                <div class="hint text-[11px] tabular-nums">min {{ $pt->reorder_level }}</div>
                            </td>
                            @unless($isTech)
                                <td class="text-right hidden lg:table-cell tabular-nums text-xs text-[var(--ink-muted)] whitespace-nowrap">₱{{ number_format((float) $pt->cost_price, 2) }}</td>
                            @endunless
                            <td class="text-right hidden sm:table-cell tabular-nums text-sm font-semibold text-[var(--ink-primary)] whitespace-nowrap">₱{{ number_format((float) $pt->unit_price, 2) }}</td>
                            <td class="whitespace-nowrap">
                                <span :class="partsMap[{{ $pt->id }}] ? partsMap[{{ $pt->id }}].chip_class : '{{ $pt->chipClass() }}'"
                                      x-text="partsMap[{{ $pt->id }}] ? partsMap[{{ $pt->id }}].status_label : '{{ $pt->statusLabel() }}'">
                                    {{ $pt->statusLabel() }}
                                </span>
                            </td>
                            @if($canManageParts)
                                <td class="text-right whitespace-nowrap hidden sm:table-cell">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if($pt->isLowStock() || $pt->reorder_requested)
                                            @include('partials.part-reorder-action', ['part' => $pt])
                                        @endif
                                        <x-icon-button icon="pencil" label="Edit {{ $pt->name }}" tip="Edit"
                                                       x-on:click="openEdit({{ Js::from($initialPartsMap[$pt->id]) }})" />
                                        <x-icon-button icon="trash-2" label="Delete {{ $pt->name }}" tip="Delete" danger
                                                       x-on:click="openDeletePart({{ Js::from(route('parts.destroy', $pt)) }}, {{ Js::from($pt->name) }})" />
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ ($isTech ? 5 : 6) + ($canManageParts ? 1 : 0) }}" class="p-0">
                                <x-empty-state icon="package" title="No parts found" description="Try another search, or clear the filters.">
                                    @if($canManageParts && $searchLooksLikeCode)
                                        <x-button variant="primary" x-on:click="openAdd({{ Js::from($search) }})">Add part with barcode {{ $search }}</x-button>
                                    @endif
                                    <x-button :href="route('parts.index', ['reset' => 1])">Clear filters</x-button>
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($parts->hasPages())
            <div class="px-4 py-3 border-t border-[var(--border-row)]">{{ $parts->links() }}</div>
        @endif
    </section>

    {{-- RECENT STOCK MOVEMENTS --}}
    <section class="panel no-print" aria-labelledby="parts-usage-heading">
        <div class="ph">
            <h2 id="parts-usage-heading" class="hd text-base m-0 text-[var(--ink-primary)]">Recent stock changes</h2>
        </div>
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="parts-usage-heading">
            <table class="shop-table">
                <thead>
                    <tr>
                        <th scope="col">When</th>
                        <th scope="col">Part</th>
                        <th scope="col" class="hidden sm:table-cell">Change</th>
                        <th scope="col" class="text-right">Qty</th>
                        <th scope="col" class="hidden md:table-cell">Stock</th>
                        <th scope="col" class="hidden lg:table-cell">Reason</th>
                        <th scope="col" class="hidden md:table-cell">By</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($usageHistory as $usage)
                        <tr>
                            <td class="hint text-xs whitespace-nowrap tabular-nums">{{ $usage->created_at?->format('M j, g:i A') }}</td>
                            <td class="text-xs font-medium text-[var(--ink-primary)]">
                                {{ $usage->part_name }}
                                <span class="block sm:hidden hint text-[11px] font-normal">{{ $usage->typeLabel() }}</span>
                            </td>
                            <td class="hidden sm:table-cell text-xs whitespace-nowrap text-[var(--ink-primary)]">{{ $usage->typeLabel() }}</td>
                            <td class="text-right tabular-nums font-semibold text-xs">{{ $usage->quantity }}</td>
                            <td class="hidden md:table-cell tabular-nums text-xs hint whitespace-nowrap">
                                @if($usage->balance_before !== null && $usage->balance_after !== null)
                                    {{ $usage->balance_before }} &rarr; <strong class="text-[var(--ink-primary)]">{{ $usage->balance_after }}</strong>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="hidden lg:table-cell text-xs">
                                @if($usage->reason || $usage->ticket_number)
                                    {{ $usage->reason }}
                                    @if($usage->ticket_number)
                                        <span class="font-mono font-semibold text-[var(--link-amber)] {{ $usage->reason ? 'ml-1' : '' }}">{{ $usage->ticket_number }}</span>
                                    @endif
                                @else
                                    <span class="hint">—</span>
                                @endif
                            </td>
                            <td class="hidden md:table-cell hint text-xs whitespace-nowrap">{{ $usage->user?->name ?? 'System' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 text-center hint text-xs">No stock changes yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- STOCK OPERATION (RECEIVE / ADJUST / DAMAGED), WITH A CHECK-AND-SAVE STEP --}}
    <x-dialog model="opModal">
        <x-slot:title x-text="opStep === 'form' ? opTitle() : 'Check and save'"></x-slot:title>
        <div class="flex flex-col gap-4" x-show="opPart">
            <div class="p-3 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-row)] flex items-center justify-between gap-3 text-xs">
                <div class="min-w-0">
                    <div class="font-semibold text-[var(--ink-primary)] truncate" x-text="opPart?.name"></div>
                    <div class="hint font-mono" x-text="opPart?.code + (opPart?.barcode ? ' · ' + opPart.barcode : '')"></div>
                </div>
                <div class="text-right shrink-0">
                    <span class="hint block">In stock now</span>
                    <strong class="text-sm tabular-nums text-[var(--ink-primary)]" x-text="opPart?.stock_quantity"></strong>
                </div>
            </div>

            <div x-show="opError" x-cloak role="alert" class="px-3 py-2 rounded-md bg-[var(--status-danger-bg)] text-[var(--status-danger-fg)] text-xs font-semibold" x-text="opError"></div>

            <form :action="opFormAction()" method="POST" class="flex flex-col gap-3.5">
                @csrf
                <input type="hidden" name="type" :value="opBackendType()">

                {{-- STEP 1: OPERATION-SPECIFIC FIELDS --}}
                <div x-show="opStep === 'form'" class="flex flex-col gap-3">
                    <template x-if="opType === 'receive'">
                        <div class="flex flex-col gap-3">
                            <x-field label="Supplier" name="supplier_name" id="op-supplier" list="parts-supplier-options" x-model="opSupplier" placeholder="Supplier name" required />
                            <x-field label="Delivery receipt no." name="receipt_reference" id="op-receipt-reference" x-model="opReceiptReference" maxlength="100" required />
                            <div class="grid grid-cols-3 gap-2.5">
                                <x-field label="Quantity" name="quantity" id="op-qty-r" type="number" control-class="tabular-nums" min="1" max="999" x-model.number="opQty" required />
                                <x-field label="Unit cost (₱)" name="unit_cost" id="op-cost" type="number" control-class="tabular-nums" step="0.01" min="0" x-model.number="opUnitCost" required />
                                <x-field label="Markup (%)" name="markup_percent" id="op-markup" type="number" control-class="tabular-nums" step="0.01" min="0" max="500" x-model.number="opMarkup" required />
                            </div>
                            <div class="p-3 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-row)] text-xs flex flex-wrap justify-between gap-2">
                                <span>New selling price: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(opReceiveSellingPrice())"></strong></span>
                                <span>Total cost: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(opReceiveTotalCost())"></strong></span>
                            </div>
                            <x-field label="Notes (optional)" name="notes" id="op-notes-r" x-model="opNotes" placeholder="Delivery notes" />
                        </div>
                    </template>

                    <template x-if="opType === 'damaged'">
                        <div class="flex flex-col gap-3">
                            <x-field label="Quantity" name="quantity" id="op-qty-d" type="number" class="w-32" control-class="tabular-nums" min="1" max="999" x-model.number="opQty" required />
                            <x-field label="What is wrong with it" name="reason" id="op-reason-d" x-model="opReason" placeholder="e.g. DOA screen, cracked flex cable, swollen battery" required />
                            <x-field label="Notes (optional)" name="notes" id="op-notes-d" x-model="opNotes" placeholder="e.g. Returned to supplier" />
                        </div>
                    </template>

                    <template x-if="opType === 'adjust'">
                        <div class="flex flex-col gap-3">
                            <div class="grid grid-cols-2 gap-3">
                                <x-field as="select" label="Add or remove" name="direction" id="op-dir" x-model="opDirection">
                                    <option value="in">Add to stock</option>
                                    <option value="out">Remove from stock</option>
                                </x-field>
                                <x-field label="Quantity" name="quantity" id="op-qty-a" type="number" control-class="tabular-nums" min="1" max="999" x-model.number="opQty" required />
                            </div>
                            <x-field label="Reason" name="reason" id="op-reason-a" x-model="opReason" placeholder="e.g. Shelf recount correction" required />
                            <x-field label="Notes (optional)" name="notes" id="op-notes-a" x-model="opNotes" placeholder="Anything the next person should know" />
                        </div>
                    </template>

                    <div class="dialog-footer">
                        <x-button x-on:click="opModal = false">Cancel</x-button>
                        <x-button variant="primary" x-ref="opContinue"
                                  x-on:click="if ($el.form.reportValidity()) { advanceToConfirm(); if (opStep === 'confirm') $nextTick(() => $refs.opSave.focus()); }">Continue</x-button>
                    </div>
                </div>

                {{-- STEP 2: FINAL CONFIRMATION --}}
                <div x-show="opStep === 'confirm'" x-cloak class="flex flex-col gap-3.5">
                    <div class="p-4 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-panel)] flex flex-col gap-2 text-xs">
                        <div class="flex justify-between"><span class="hint">Action</span><strong class="text-[var(--ink-primary)]" x-text="opTitle()"></strong></div>
                        <div class="flex justify-between"><span class="hint">Quantity</span><strong class="tabular-nums text-[var(--ink-primary)]" x-text="opQty"></strong></div>
                        <div class="flex justify-between"><span class="hint">Stock</span><strong class="tabular-nums text-[var(--ink-primary)]" x-text="(opPart?.stock_quantity ?? 0) + ' → ' + opPredictedStock()"></strong></div>
                        <template x-if="opReason">
                            <div class="flex justify-between gap-4"><span class="hint">Reason</span><strong class="text-[var(--ink-primary)] text-right" x-text="opReason"></strong></div>
                        </template>
                        <template x-if="opType === 'receive'">
                            <div class="flex justify-between"><span class="hint">New selling price</span><strong class="tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(opReceiveSellingPrice())"></strong></div>
                        </template>
                    </div>

                    <div class="dialog-footer">
                        <x-button x-on:click="opStep = 'form'; $nextTick(() => $refs.opContinue.focus())">Back</x-button>
                        <x-button variant="primary" type="submit" x-ref="opSave">Save</x-button>
                    </div>
                </div>
            </form>
        </div>
    </x-dialog>

    {{-- PART DIALOG: opened from a row or an exact scan. The one place for a part's stock actions. --}}
    <x-dialog model="detailModal">
        <x-slot:title x-text="detailPart?.name"></x-slot:title>
        <x-slot:description class="font-mono" x-text="detailPart?.code + (detailPart?.barcode ? ' · ' + detailPart.barcode : '')"></x-slot:description>
        <div class="flex flex-col gap-4" x-show="detailPart">
            <dl class="grid grid-cols-2 gap-3 text-xs m-0">
                <div><dt class="hint">In stock</dt><dd class="m-0 font-bold tabular-nums text-sm text-[var(--ink-primary)]"><span x-text="detailPart?.stock_quantity"></span> <span :class="detailPart?.chip_class" x-text="detailPart?.status_label"></span></dd></div>
                <div><dt class="hint">Minimum stock</dt><dd class="m-0 font-medium tabular-nums text-[var(--ink-primary)]" x-text="detailPart?.reorder_level"></dd></div>
                <div><dt class="hint">Shelf location</dt><dd class="m-0 font-medium text-[var(--ink-primary)]" x-text="detailPart?.bin_location || 'Unassigned'"></dd></div>
                <div><dt class="hint">Category</dt><dd class="m-0 font-medium text-[var(--ink-primary)]" x-text="detailPart?.category"></dd></div>
                <div><dt class="hint">Fits</dt><dd class="m-0 font-medium text-[var(--ink-primary)]" x-text="detailPart?.compatible_model || 'General'"></dd></div>
                <div><dt class="hint">Supplier</dt><dd class="m-0 font-medium text-[var(--ink-primary)]" x-text="detailPart?.supplier_name || '—'"></dd></div>
                @unless($isTech)
                    <div><dt class="hint">Purchase cost</dt><dd class="m-0 font-medium tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(detailPart?.cost_price)"></dd></div>
                @endunless
                <div><dt class="hint">Selling price</dt><dd class="m-0 font-bold tabular-nums text-[var(--ink-primary)]" x-text="formatCurrency(detailPart?.unit_price)"></dd></div>
            </dl>
            <div class="flex flex-wrap items-center gap-2 pt-4 border-t border-[var(--border-row)]">
                @if($canManageParts)
                    <x-button variant="primary" x-on:click="openOperation('receive', detailPart)">Receive stock</x-button>
                    <x-button x-on:click="openOperation('adjust', detailPart)">Adjust</x-button>
                    <x-button class="text-[var(--status-danger-fg)]" x-on:click="openOperation('damaged', detailPart)">Mark damaged</x-button>
                @endif
                <div class="flex items-center gap-2 sm:ml-auto">
                    <x-button x-on:click="openHistory(detailPart)">History</x-button>
                    @if($canManageParts)
                        <x-button x-on:click="openLabels(detailPart.id)">Label</x-button>
                        <x-button x-on:click="openEdit(detailPart)">Edit</x-button>
                    @endif
                </div>
            </div>
        </div>
    </x-dialog>

    {{-- PER-PART MOVEMENT HISTORY --}}
    <x-dialog model="historyModal" size="wide">
        <x-slot:title x-text="historyPart?.name"></x-slot:title>
        <x-slot:description x-text="'Stock history · ' + (historyPart?.code ?? '')"></x-slot:description>
        <div class="flex flex-col gap-3" x-show="historyPart">
            <div class="table-scroll-wrap">
                <table class="shop-table min-w-[540px]">
                    <thead>
                        <tr>
                            <th scope="col">When</th>
                            <th scope="col">Change</th>
                            <th scope="col" class="text-right">Qty</th>
                            <th scope="col">Stock</th>
                            <th scope="col">Reason</th>
                            <th scope="col">By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-if="historyLoading">
                            <tr><td colspan="6" class="p-5 text-center hint text-xs" role="status">Loading…</td></tr>
                        </template>
                        <template x-if="!historyLoading && historyError">
                            <tr><td colspan="6" class="p-5 text-center text-xs text-[var(--status-danger-fg)]" role="alert" x-text="historyError"></td></tr>
                        </template>
                        <template x-if="!historyLoading && !historyError && !historyMovements.length">
                            <tr><td colspan="6" class="p-5 text-center hint text-xs">No stock changes for this part yet.</td></tr>
                        </template>
                        <template x-for="(mv, i) in historyMovements" :key="i">
                            <tr>
                                <td class="hint text-xs whitespace-nowrap tabular-nums" x-text="mv.when"></td>
                                <td class="text-xs" x-text="mv.type"></td>
                                <td class="text-right tabular-nums text-xs font-semibold" x-text="mv.qty"></td>
                                <td class="text-xs tabular-nums hint" x-text="(mv.before !== null && mv.after !== null) ? (mv.before + ' → ' + mv.after) : '—'"></td>
                                <td class="text-xs" x-text="[mv.reason, mv.ticket].filter(Boolean).join(' · ') || '—'"></td>
                                <td class="hint text-xs" x-text="mv.user"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <p class="hint text-xs m-0" x-show="historyHasMore">Showing the latest 25 changes.</p>
        </div>
    </x-dialog>

    @if($canManageParts)
        {{-- ADD / EDIT PART --}}
        <x-dialog model="partModal">
            <x-slot:title x-text="editPart ? 'Edit part' : 'Add part'">Add part</x-slot:title>
            <form :action="editPart ? `/parts/${editPart.id}` : '{{ route('parts.store') }}'" method="POST" class="flex flex-col gap-3.5">
                @csrf
                <template x-if="editPart"><input type="hidden" name="_method" value="PATCH"></template>

                <x-field label="Part name" name="name" id="f-pn" ::value="editPart ? editPart.name : ''" placeholder="e.g. Battery iPhone 13 or LCD Samsung A54 OLED" required />
                <x-field label="Fits which device" name="compatible_model" id="f-pm" ::value="editPart ? (editPart.compatible_model || '') : ''" placeholder="e.g. iPhone 13 / A2633" />

                <div class="grid grid-cols-2 gap-3">
                    <x-field as="select" label="Category" name="category" id="f-pcat" x-model="draftCategory" required>
                        @foreach($categories as $catOption)
                            <option value="{{ $catOption }}">{{ $catOption }}</option>
                        @endforeach
                    </x-field>
                    <x-field label="Shelf location" name="bin_location" id="f-pb" ::value="editPart ? (editPart.bin_location || '') : ''" placeholder="e.g. Rack B-02" />
                </div>

                <div class="flex gap-3 flex-wrap">
                    <x-field label="SKU" name="code" id="f-pc" class="flex-[1_1_160px]" control-class="font-mono" x-model="draftCode" autocorrect="off" autocapitalize="characters" spellcheck="false" placeholder="Leave blank to auto-fill" />
                    <x-field label="Barcode" name="barcode" id="f-pbc" class="flex-[1_1_180px]" control-class="font-mono" x-model="draftBarcode" autocorrect="off" autocapitalize="characters" spellcheck="false" placeholder="Scan or type barcode" />
                </div>

                <x-field label="Supplier" name="supplier_name" id="f-ps" list="parts-supplier-options" ::value="editPart ? (editPart.supplier_name || '') : ''" placeholder="Pick or type a supplier">
                    <datalist id="parts-supplier-options">
                        @foreach($supplierNames as $supplierOption)
                            <option value="{{ $supplierOption }}"></option>
                        @endforeach
                    </datalist>
                </x-field>

                {{-- PRICING & MARKUP --}}
                <div class="p-3.5 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-row)] flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-[var(--ink-primary)]">Pricing</span>
                        <label class="flex items-center gap-1.5 text-xs font-medium cursor-pointer select-none text-[var(--ink-muted)]">
                            <input type="checkbox" name="is_price_overridden" value="1" x-model="draftPriceOverridden" @change="if (draftPriceOverridden && !draftOverridePrice) draftOverridePrice = calculatedSellingPrice()" class="w-4 h-4 accent-[#F5A623]">
                            Set price manually
                        </label>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <x-field label="Cost (₱)" name="cost_price" id="f-pcost" type="number" control-class="tabular-nums" step="0.01" min="0" x-model.number="draftCostPrice" required />
                        <x-field label="Markup (%)" name="markup_percent" id="f-pmarkup" type="number" control-class="tabular-nums" step="0.01" min="0" max="500" x-model.number="draftMarkupPercent" required />
                        {{-- Read-only calculated price or a manual price; the label text changes with the mode. --}}
                        <div class="fld">
                            <label for="f-pp" x-text="draftPriceOverridden ? 'Selling price (₱)' : 'Selling price'">Selling price</label>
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
                        <span>Profit per unit: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="(calculatedMarkupAmount() >= 0 ? '+' : '') + formatCurrency(calculatedMarkupAmount())"></strong></span>
                        <span>Profit margin: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="calculatedProfitMargin() + '%'"></strong></span>
                    </div>

                    <x-field label="Why this price" name="price_override_reason" id="f-por" x-show="draftPriceOverridden" x-cloak x-model="draftOverrideReason" placeholder="e.g. Promotional pricing or market adjustment" />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="fld">
                        <label for="f-pl" x-text="editPart ? 'In stock' : 'Starting stock'">Starting stock</label>
                        <input class="input-box tabular-nums"
                               :class="editPart ? 'bg-[var(--surface-subtle)] opacity-75' : ''"
                               id="f-pl"
                               name="stock_quantity"
                               type="number"
                               min="0"
                               aria-describedby="f-pl-hint"
                               :readonly="Boolean(editPart)"
                               :value="editPart ? editPart.stock_quantity : '0'">
                    </div>
                    <x-field label="Minimum stock" name="reorder_level" id="f-pa" type="number" control-class="tabular-nums" min="0" ::value="editPart ? editPart.reorder_level : '2'" />
                </div>
                <p id="f-pl-hint" x-show="editPart" x-cloak class="fld-hint -mt-2">
                    To change stock, open the part and use Receive stock or Adjust.
                </p>

                <div class="dialog-footer no-print">
                    <x-button x-on:click="partModal = false">Cancel</x-button>
                    <x-button variant="primary" type="submit">Save part</x-button>
                </div>
            </form>
        </x-dialog>

        {{-- BARCODE LABEL SHEET --}}
        <x-dialog model="labelsModal" size="wide" title="Print barcode labels" description="Stick these on shelf bins. The scanner reads the barcode.">
            <div class="flex flex-col gap-3.5">
                <div class="no-print">
                    <label for="label-filter" class="visually-hidden">Labels to print</label>
                    <select id="label-filter" class="input-box w-auto min-w-[160px]"
                            :value="labelFilter"
                            @change="selectedLabelId = null; labelFilter = $event.target.value">
                        <option value="single" x-show="selectedLabelId !== null" :disabled="selectedLabelId === null">Selected part</option>
                        <option value="all">All categories</option>
                        @foreach($labelCategories as $labelCategory)
                            <option value="{{ $labelCategory }}">{{ $labelCategory }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-[repeat(auto-fill,minmax(215px,1fr))] gap-3">
                    @foreach($allParts as $labelPart)
                        @php $lbc = $barcodeMap[$labelPart->id]; @endphp
                        <div x-show="shouldShowLabel({{ $labelPart->id }}, '{{ $labelPart->category }}')"
                             class="barcode-label rounded-md p-3.5 flex flex-col items-center gap-2 text-center break-inside-avoid">
                            <div class="w-full flex items-center justify-between gap-2 text-[11px]">
                                <span class="font-semibold">{{ $labelPart->category }}</span>
                                <span class="barcode-label-muted">{{ $labelPart->bin_location ?: 'Shelf Bin' }}</span>
                            </div>
                            <span class="font-bold text-sm leading-snug">{{ $labelPart->name }}</span>
                            @if($labelPart->compatible_model)
                                <span class="barcode-label-muted text-[11px] leading-tight">{{ $labelPart->compatible_model }}</span>
                            @endif
                            <span class="hd text-base leading-none">{{ $labelPart->code }}</span>
                            <svg viewBox="{{ $lbc['viewBox'] }}" class="w-full max-w-[195px] h-12 mt-0.5" role="img" aria-label="Code 128 barcode for {{ $lbc['value'] }}">
                                <path d="{{ $lbc['path'] }}" fill="currentColor"></path>
                            </svg>
                            <span class="font-mono text-xs tracking-wider font-semibold">{{ $lbc['value'] }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="dialog-footer no-print">
                    <x-button variant="primary" onclick="window.print()">Print</x-button>
                </div>
            </div>
        </x-dialog>

        {{-- DELETE PART CONFIRMATION --}}
        <x-dialog model="deletePartModal" size="narrow" title="Delete part?">
            <p class="m-0 text-sm text-[var(--ink-primary)] leading-relaxed">
                <strong x-text="deletePartName"></strong> will be removed from the parts list. Its stock history and repair records are kept.
            </p>
            <div class="dialog-footer pt-4">
                <x-button x-on:click="deletePartModal = false">Cancel</x-button>
                <form :action="deletePartUrl" method="POST" class="m-0">
                    @csrf
                    @method('DELETE')
                    <x-button variant="danger" type="submit">Delete part</x-button>
                </form>
            </div>
        </x-dialog>
    @endif
</main>
@endsection
