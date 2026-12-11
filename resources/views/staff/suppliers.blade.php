@extends('layouts.staff')
@section('title', 'Suppliers')
@section('crumb', 'Suppliers')

@section('content')
@php
    $canManageSuppliers = auth()->user()->isAdministrator() || auth()->user()->isInventoryStaff();
    $partsForPurchase = ($allParts ?? collect())->map(static fn (\App\Models\Part $p): array => [
        'id' => $p->id,
        'code' => $p->code,
        'name' => $p->name,
        'supplier_name' => $p->supplier_name ?? '',
        'markup_percent' => $p->effectiveMarkupPercent(),
    ])->values();
@endphp
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{
          supplierModal: false,
          purchaseModal: false,
          purchaseParts: @js($partsForPurchase),
          defaultMarkup: {{ (float) ($defaultMarkupPercent ?? 10) }},
          purchasePartId: '',
          purchasePartName: '',
          purchaseSupplier: '',
          purchaseQty: 1,
          purchaseUnitCost: 0,
          purchaseMarkup: {{ (float) ($defaultMarkupPercent ?? 10) }},
          selectPurchasePart() {
              const found = this.purchaseParts.find(p => String(p.id) === String(this.purchasePartId));
              if (!found) return;
              this.purchasePartName = found.name;
              if (found.supplier_name) this.purchaseSupplier = found.supplier_name;
              this.purchaseMarkup = found.markup_percent;
          },
          purchaseTotalCost() {
              const qty = Math.max(1, Number(this.purchaseQty) || 1);
              const unit = Math.max(0, Number(this.purchaseUnitCost) || 0);
              return Math.round(unit * qty * 100) / 100;
          },
          purchaseCustomerPrice() {
              const unit = Math.max(0, Number(this.purchaseUnitCost) || 0);
              const markup = Math.max(0, Number(this.purchaseMarkup) || 0);
              return Math.round(unit * (1 + markup / 100) * 100) / 100;
          },
          formatPeso(val) {
              return '₱' + Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
          }
      }">
    <header class="flex flex-wrap items-center justify-between gap-4 no-print">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="hd text-2xl sm:text-[26px] leading-tight m-0 text-[var(--ink-primary)]">Suppliers</h1>
                @if(! $canManageSuppliers)
                    <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-[var(--surface-subtle)] text-[var(--ink-muted)] border border-[var(--border-panel)]">Read-only</span>
                @endif
            </div>
            <p class="hint text-xs mt-1 mb-0">Who you buy parts from, and every delivery received.</p>
        </div>
        @if($canManageSuppliers)
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn btn-q h-9 px-3.5 text-xs" @click="purchaseModal = true">
                    <x-icon name="truck" class="w-4 h-4 shrink-0" />
                    <span>Record delivery</span>
                </button>
                <button type="button" class="btn btn-p h-9 px-4 text-xs" @click="supplierModal = true">
                    <x-icon name="plus" class="w-4 h-4 shrink-0" />
                    <span>Add supplier</span>
                </button>
            </div>
        @endif
    </header>

    <div class="flex flex-wrap items-center justify-between gap-2 no-print">
        <nav aria-label="Supplier sections" class="flex flex-wrap gap-2">
            @foreach($tabs as $t)
                <a href="{{ route('suppliers.index', array_filter(['tab' => $t, 'q' => $search])) }}"
                   class="tab-pill {{ $tab === $t ? 'active' : '' }}"
                   @if($tab === $t) aria-current="page" @endif>
                    {{ $t === 'Supplier records' ? 'Suppliers' : 'Deliveries' }}
                </a>
            @endforeach
        </nav>
        <form action="{{ route('suppliers.index') }}" method="GET" role="search" class="flex items-center gap-2 w-full sm:w-auto">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label for="suppliers-search" class="visually-hidden">Search suppliers or parts</label>
            <div class="relative flex-1 sm:w-64">
                <x-icon name="search" class="w-4 h-4 text-[var(--ink-muted)] absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input id="suppliers-search" class="input-box h-9 text-xs w-full pl-9" type="search" name="q" placeholder="Search supplier or part" value="{{ $search }}" enterkeyhint="search">
            </div>
            @if($search !== '')
                <a href="{{ route('suppliers.index', ['tab' => $tab]) }}" class="btn btn-q h-9 px-3 text-xs">Clear</a>
            @endif
        </form>
    </div>

    @if($tab === 'Supplier records')
        <section class="panel">
            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="suppliers-records-caption">
                <table class="shop-table min-w-[720px]">
                    <caption id="suppliers-records-caption" class="visually-hidden">Supplier directory</caption>
                    <thead>
                        <tr>
                            <th scope="col">Supplier</th>
                            <th scope="col">Contact</th>
                            <th scope="col" class="hidden md:table-cell">Supplies</th>
                            <th scope="col" class="text-right">Parts</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($suppliers as $sup)
                            <tr>
                                <td class="font-semibold">{{ $sup->name }}</td>
                                <td class="whitespace-nowrap">{{ $sup->contact_number ?: '—' }}</td>
                                <td class="hidden md:table-cell hint">{{ $sup->parts_supplied ?: '—' }}</td>
                                <td class="text-right tabular-nums">{{ $sup->parts->count() }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="p-0"><x-empty-state icon="truck" title="No suppliers found" /></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @elseif($tab === 'Purchase history')
        <section class="panel">
            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="suppliers-purchases-caption">
                <table class="shop-table min-w-[720px]">
                    <caption id="suppliers-purchases-caption" class="visually-hidden">Supplier purchase history</caption>
                    <thead>
                        <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Supplier</th>
                            <th scope="col">Part</th>
                            <th scope="col" class="text-right">Qty</th>
                            <th scope="col" class="text-right hidden md:table-cell">Unit cost</th>
                            <th scope="col" class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($purchases as $pur)
                            @php
                                $unitCostDisplay = (float) $pur->unit_cost > 0
                                    ? (float) $pur->unit_cost
                                    : ($pur->quantity > 0 ? round((float) $pur->total_cost / $pur->quantity, 2) : 0);
                            @endphp
                            <tr>
                                <td class="whitespace-nowrap">{{ $pur->purchase_date }} @if($pur->receipt_reference)<span class="hint block">{{ $pur->receipt_reference }}</span>@endif</td>
                                <td class="font-semibold">{{ $pur->supplier_name }}</td>
                                <td>
                                    {{ $pur->part_name }}
                                    @if($pur->part)
                                        <span class="hint text-xs block">Sells at ₱{{ number_format((float) $pur->part->unit_price, 2) }}</span>
                                    @endif
                                </td>
                                <td class="text-right tabular-nums">{{ $pur->quantity }}</td>
                                <td class="text-right hidden md:table-cell tabular-nums whitespace-nowrap">₱{{ number_format($unitCostDisplay, 2) }}</td>
                                <td class="text-right font-semibold tabular-nums whitespace-nowrap">₱{{ number_format((float) $pur->total_cost, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-6 text-center hint text-xs">No deliveries recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if($canManageSuppliers)
        {{-- ADD SUPPLIER MODAL --}}
        <dialog x-modal="supplierModal"
                @close="supplierModal = false"
                closedby="any"
                aria-labelledby="add-supplier-title"
                class="shop-dialog border-t-4 border-t-[#F5A623]">
            <div class="p-6 flex flex-col gap-3.5">
                <h2 id="add-supplier-title" class="hd text-xl leading-tight m-0 text-[var(--ink-primary)]">Add supplier</h2>
                <form action="{{ route('suppliers.store') }}" method="POST" class="flex flex-col gap-3.5">
                    @csrf
                    <div class="fld">
                        <label for="sp-n">Supplier name</label>
                        <input class="input-box" id="sp-n" name="name" type="text" autocomplete="organization" required>
                    </div>
                    <div class="fld">
                        <label for="sp-c">Phone or email</label>
                        <input class="input-box" id="sp-c" name="contact_number" type="tel" autocomplete="tel" placeholder="0917-800-4411">
                    </div>
                    <div class="fld">
                        <label for="sp-p">What they supply (optional)</label>
                        <input class="input-box" id="sp-p" name="parts_supplied" type="text" placeholder="Displays, batteries, flex cables">
                    </div>
                    <div class="flex gap-2.5 justify-end pt-2 no-print">
                        <button type="button" class="btn btn-q h-9 px-4 text-xs" @click="supplierModal = false">Cancel</button>
                        <button type="submit" class="btn btn-p h-9 px-4 text-xs">Save supplier</button>
                    </div>
                </form>
            </div>
        </dialog>

        {{-- RECORD PURCHASE MODAL --}}
        <dialog x-modal="purchaseModal"
                @close="purchaseModal = false"
                closedby="any"
                aria-labelledby="record-purchase-title"
                class="shop-dialog border-t-4 border-t-[#F5A623]">
            <div class="p-6 flex flex-col gap-3.5">
                <h2 id="record-purchase-title" class="hd text-xl leading-tight m-0 text-[var(--ink-primary)]">Record delivery</h2>
                <form action="{{ route('suppliers.purchases.store') }}" method="POST" class="flex flex-col gap-3.5">
                    @csrf
                    <div class="fld">
                        <label for="pr-part-id">Part received</label>
                        <select id="pr-part-id" name="part_id" class="input-box" x-model="purchasePartId" @change="selectPurchasePart()">
                            <option value="">Not a stocked part (record only)</option>
                            @foreach($allParts ?? [] as $invPart)
                                <option value="{{ $invPart->id }}">{{ $invPart->code }} · {{ $invPart->name }} ({{ $invPart->stock_quantity }} in stock)</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex gap-3 flex-wrap">
                        <div class="fld flex-[1_1_220px]">
                            <label for="pr-s">Supplier</label>
                            <input class="input-box" id="pr-s" name="supplier_name" type="text" list="supplier-names" x-model="purchaseSupplier" placeholder="Supplier name" required>
                            <datalist id="supplier-names">
                                @foreach($suppliers as $sup)
                                    <option value="{{ $sup->name }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                        <div class="fld flex-[1_1_150px]">
                            <label for="pr-d">Delivery date</label>
                            <input class="input-box" id="pr-d" name="purchase_date" type="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required>
                        </div>
                    </div>
                    <div class="fld">
                        <label for="pr-ref">Delivery receipt no.</label>
                        <input class="input-box" id="pr-ref" name="receipt_reference" maxlength="100" :required="purchasePartId !== ''">
                    </div>
                    <div class="fld" x-show="purchasePartId === ''">
                        <label for="pr-p">What was bought</label>
                        <input class="input-box" id="pr-p" name="part_name" type="text" x-model="purchasePartName" :required="purchasePartId === ''" :disabled="purchasePartId !== ''">
                    </div>
                    <div class="grid grid-cols-3 gap-2.5">
                        <div class="fld">
                            <label for="pr-q">Quantity</label>
                            <input class="input-box tabular-nums" id="pr-q" name="quantity" type="number" min="1" x-model.number="purchaseQty" required>
                        </div>
                        <div class="fld">
                            <label for="pr-u">Unit cost (₱)</label>
                            <input class="input-box tabular-nums" id="pr-u" name="unit_cost" type="number" step="0.01" min="0" x-model.number="purchaseUnitCost" required>
                        </div>
                        <div class="fld" x-show="purchasePartId !== ''" x-cloak>
                            <label for="pr-m">Markup (%)</label>
                            <input class="input-box tabular-nums" id="pr-m" name="markup_percent" type="number" step="0.01" min="0" max="500" x-model.number="purchaseMarkup" :disabled="purchasePartId === ''">
                        </div>
                    </div>
                    <div class="p-3 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-row)] text-xs flex flex-wrap justify-between gap-2">
                        <span x-show="purchasePartId !== ''" x-cloak>New selling price: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="formatPeso(purchaseCustomerPrice())"></strong></span>
                        <span>Total cost: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="formatPeso(purchaseTotalCost())"></strong></span>
                    </div>
                    <div class="flex gap-2.5 justify-end pt-2 no-print">
                        <button type="button" class="btn btn-q h-9 px-4 text-xs" @click="purchaseModal = false">Cancel</button>
                        <button type="submit" class="btn btn-p h-9 px-4 text-xs">Save delivery</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif
</main>
@endsection
