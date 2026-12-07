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
          purchaseQty: 5,
          purchaseTotalCost: 0,
          purchaseMarkup: {{ (float) ($defaultMarkupPercent ?? 10) }},
          selectPurchasePart() {
              const found = this.purchaseParts.find(p => String(p.id) === String(this.purchasePartId));
              if (!found) return;
              this.purchasePartName = found.name;
              if (found.supplier_name) this.purchaseSupplier = found.supplier_name;
              this.purchaseMarkup = found.markup_percent;
          },
          purchaseUnitCost() {
              const qty = Math.max(1, Number(this.purchaseQty) || 1);
              const total = Math.max(0, Number(this.purchaseTotalCost) || 0);
              return Math.round((total / qty) * 100) / 100;
          },
          purchaseCustomerPrice() {
              const unit = this.purchaseUnitCost();
              const markup = Math.max(0, Number(this.purchaseMarkup) || 0);
              return Math.round(unit * (1 + markup / 100) * 100) / 100;
          },
          formatPeso(val) {
              return '₱' + Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
          }
      }">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            @if(! $canManageSuppliers)
                <div class="mb-1"><span class="chip dg">Read-only monitoring</span></div>
            @endif
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Suppliers</h1>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <search>
                <form action="{{ route('suppliers.index') }}" method="GET" class="flex gap-2 flex-wrap">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <label for="suppliers-search" class="visually-hidden">Search suppliers</label>
                    <input id="suppliers-search" class="input-box w-full sm:w-60" type="search" name="q" placeholder="Search supplier or part" value="{{ $search }}">
                    <button type="submit" class="btn btn-q">Search</button>
                    @if($search !== '')
                        <a href="{{ route('suppliers.index', ['tab' => $tab]) }}" class="btn btn-q">Clear</a>
                    @endif
                </form>
            </search>
            @if($canManageSuppliers)
                <button type="button" class="btn btn-q" @click="purchaseModal = true">Record supplier delivery</button>
                <button type="button" class="btn btn-p" @click="supplierModal = true">Add supplier</button>
            @endif
        </div>
    </header>

    <div class="flex flex-wrap gap-2 items-center no-print">
        <nav aria-label="Supplier directory sections" class="flex flex-wrap gap-2">
            @foreach($tabs as $t)
                <a href="{{ route('suppliers.index', array_filter(['tab' => $t, 'q' => $search])) }}"
                   class="tab-pill {{ $tab === $t ? 'active' : '' }}"
                   @if($tab === $t) aria-current="page" @endif>
                    {{ $t }}
                </a>
            @endforeach
        </nav>
    </div>

    <section class="grid grid-cols-1 sm:grid-cols-3 gap-3" aria-label="Supplier summary">
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $suppliersCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Suppliers</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $partsCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Parts tracked</span>
        </div>
        <div class="panel px-5 py-4">
            <span class="hd text-3xl leading-none block tabular-nums">{{ $restocksCount }}</span>
            <span class="font-semibold block mt-1 text-sm">Restock entries</span>
        </div>
    </section>

    @if($tab === 'Supplier records')
        <section class="panel">
            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="suppliers-records-caption">
                <table class="shop-table min-w-[720px]">
                    <caption id="suppliers-records-caption" class="visually-hidden">Supplier directory</caption>
                    <thead>
                        <tr>
                            <th scope="col">Supplier</th>
                            <th scope="col">Contact</th>
                            <th scope="col">Parts supplied</th>
                            <th scope="col">Linked parts</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($suppliers as $sup)
                            <tr>
                                <td class="font-semibold">{{ $sup->name }}</td>
                                <td>{{ $sup->contact_number ?: '—' }}</td>
                                <td>{{ $sup->parts_supplied ?: 'General parts' }}</td>
                                <td>{{ $sup->parts->count() }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="p-0"><x-empty-state icon="truck" title="No suppliers match this search" /></td>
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
                            <th scope="col">Quantity</th>
                            <th scope="col">Unit cost</th>
                            <th scope="col">Total cost</th>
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
                                        <span class="hint text-xs block">Sell: ₱{{ number_format((float) $pur->part->unit_price, 2) }}</span>
                                    @endif
                                </td>
                                <td class="tabular-nums">{{ $pur->quantity }}</td>
                                <td class="tabular-nums">₱{{ number_format($unitCostDisplay, 2) }}</td>
                                <td class="font-semibold tabular-nums">₱{{ number_format((float) $pur->total_cost, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-6 hint">No purchase orders recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @else
        <section class="panel">
            <div class="table-scroll-wrap" tabindex="0" role="region" aria-labelledby="suppliers-restocks-caption">
                <table class="shop-table min-w-[720px]">
                    <caption id="suppliers-restocks-caption" class="visually-hidden">Restock log</caption>
                    <thead>
                        <tr>
                            <th scope="col">When</th>
                            <th scope="col">Code</th>
                            <th scope="col">Part</th>
                            <th scope="col">Supplier</th>
                            <th scope="col">Added</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($restocks as $rs)
                            <tr>
                                <td class="hint whitespace-nowrap">{{ $rs->created_at?->format('M j, g:i a') }}</td>
                                <td class="font-mono text-xs font-semibold">{{ $rs->part?->code ?? '—' }}</td>
                                <td class="font-semibold">{{ $rs->part_name }}</td>
                                <td>{{ $rs->supplier_name ?: '—' }}</td>
                                <td><span class="chip rd">+{{ $rs->quantity }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-6 hint">No restocking entries match.</td>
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
                <h2 id="add-supplier-title" class="hd text-[30px] leading-tight m-0">Add supplier</h2>
                <form action="{{ route('suppliers.store') }}" method="POST" class="flex flex-col gap-3.5">
                    @csrf
                    <div class="fld">
                        <label for="sp-n">Supplier name</label>
                        <input class="input-box" id="sp-n" name="name" type="text" autocomplete="organization" required>
                    </div>
                    <div class="fld">
                        <label for="sp-c">Contact number or email</label>
                        <input class="input-box" id="sp-c" name="contact_number" type="tel" autocomplete="tel" placeholder="0917-800-4411">
                    </div>
                    <div class="fld">
                        <label for="sp-p">Parts supplied</label>
                        <input class="input-box" id="sp-p" name="parts_supplied" type="text" placeholder="Displays, batteries, flex cables">
                    </div>
                    <div class="flex gap-2.5 justify-end pt-2 no-print">
                        <button type="button" class="btn btn-q" @click="supplierModal = false">Cancel</button>
                        <button type="submit" class="btn btn-p">Save supplier</button>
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
                <h2 id="record-purchase-title" class="hd text-[30px] leading-tight m-0">Record supplier delivery</h2>
                <form action="{{ route('suppliers.purchases.store') }}" method="POST" class="flex flex-col gap-3.5">
                    @csrf
                    <div class="fld">
                        <label for="pr-part-id">Received inventory part</label>
                        <select id="pr-part-id" name="part_id" class="input-box" x-model="purchasePartId" @change="selectPurchasePart()">
                            <option value="">Purchase record only (no stock change)</option>
                            @foreach($allParts ?? [] as $invPart)
                                <option value="{{ $invPart->id }}">{{ $invPart->code }} · {{ $invPart->name }} ({{ $invPart->stock_quantity }} in stock)</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex gap-3 flex-wrap">
                        <div class="fld flex-[1_1_150px]">
                            <label for="pr-d">Purchase date</label>
                            <input class="input-box" id="pr-d" name="purchase_date" type="text" value="{{ now()->format('M j, Y') }}" required>
                        </div>
                        <div class="fld flex-[1_1_220px]">
                            <label for="pr-s">Supplier</label>
                            <input class="input-box" id="pr-s" name="supplier_name" type="text" list="supplier-names" x-model="purchaseSupplier" required>
                            <datalist id="supplier-names">
                                @foreach($suppliers as $sup)
                                    <option value="{{ $sup->name }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                    </div>
                    <div class="fld">
                        <label for="pr-ref">Supplier delivery reference <span class="hint">(required for inventory)</span></label>
                        <input class="input-box" id="pr-ref" name="receipt_reference" maxlength="100" :required="purchasePartId !== ''">
                    </div>
                    <div class="fld">
                        <label for="pr-p">Part purchased</label>
                        <input class="input-box" id="pr-p" name="part_name" type="text" x-model="purchasePartName" required>
                    </div>
                    <div class="flex gap-3 flex-wrap">
                        <div class="fld flex-[1_1_110px]">
                            <label for="pr-q">Quantity</label>
                            <input class="input-box tabular-nums" id="pr-q" name="quantity" type="number" min="1" x-model.number="purchaseQty" required>
                        </div>
                        <div class="fld flex-[1_1_150px]">
                            <label for="pr-t">Total cost (₱)</label>
                            <input class="input-box tabular-nums" id="pr-t" name="total_cost" type="number" step="0.01" min="0" x-model.number="purchaseTotalCost" placeholder="0.00" required>
                        </div>
                        <div class="fld flex-[0_1_110px]" x-show="purchasePartId !== ''" x-cloak>
                            <label for="pr-m">Markup (%)</label>
                            <input class="input-box tabular-nums" id="pr-m" name="markup_percent" type="number" step="0.01" min="0" max="500" x-model.number="purchaseMarkup">
                        </div>
                    </div>
                    <div x-show="purchasePartId !== '' && purchaseTotalCost > 0" x-cloak class="px-3.5 py-2.5 rounded-lg bg-[var(--surface-subtle)] border border-[var(--border-panel)] text-xs flex flex-wrap items-center justify-between gap-2">
                        <span>Unit supplier cost: <strong class="tabular-nums" x-text="formatPeso(purchaseUnitCost())"></strong></span>
                        <span>Customer price (+<span x-text="purchaseMarkup"></span>%): <strong class="text-[#17502F] tabular-nums" x-text="formatPeso(purchaseCustomerPrice())"></strong></span>
                    </div>
                    <div class="flex gap-2.5 justify-end pt-2 no-print">
                        <button type="button" class="btn btn-q" @click="purchaseModal = false">Cancel</button>
                        <button type="submit" class="btn btn-p">Record delivery</button>
                    </div>
                </form>
            </div>
        </dialog>
    @endif
</main>
@endsection
