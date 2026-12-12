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
    <x-page-header title="Suppliers" description="Who you buy parts from, and every delivery received.">
        @unless($canManageSuppliers)
            <x-slot:meta><span class="chip cp">Read-only</span></x-slot:meta>
        @endunless
        @if($canManageSuppliers)
            <x-slot:actions>
                <x-button icon="truck" x-on:click="purchaseModal = true">Record delivery</x-button>
                <x-button variant="primary" icon="plus" x-on:click="supplierModal = true">Add supplier</x-button>
            </x-slot:actions>
        @endif
    </x-page-header>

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
                <x-button :href="route('suppliers.index', ['tab' => $tab])">Clear</x-button>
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
                                <td colspan="6" class="p-0"><x-empty-state icon="package" title="No deliveries recorded yet" /></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if($canManageSuppliers)
        <x-dialog model="supplierModal" title="Add supplier">
            <form action="{{ route('suppliers.store') }}" method="POST" class="flex flex-col gap-3.5">
                @csrf
                <x-field label="Supplier name" name="name" id="sp-n" autocomplete="organization" required />
                <x-field label="Phone or email" name="contact_number" id="sp-c" type="tel" autocomplete="tel" placeholder="0917-800-4411" />
                <x-field label="What they supply (optional)" name="parts_supplied" id="sp-p" placeholder="Displays, batteries, flex cables" />
                <div class="dialog-footer no-print">
                    <x-button x-on:click="supplierModal = false">Cancel</x-button>
                    <x-button variant="primary" type="submit">Save supplier</x-button>
                </div>
            </form>
        </x-dialog>

        <x-dialog model="purchaseModal" title="Record delivery">
            <form action="{{ route('suppliers.purchases.store') }}" method="POST" class="flex flex-col gap-3.5">
                @csrf
                <x-field as="select" label="Part received" name="part_id" id="pr-part-id" x-model="purchasePartId" x-on:change="selectPurchasePart()">
                    <option value="">Not a stocked part (record only)</option>
                    @foreach($allParts ?? [] as $invPart)
                        <option value="{{ $invPart->id }}">{{ $invPart->code }} · {{ $invPart->name }} ({{ $invPart->stock_quantity }} in stock)</option>
                    @endforeach
                </x-field>
                <div class="flex gap-3 flex-wrap">
                    <x-field label="Supplier" name="supplier_name" id="pr-s" class="flex-[1_1_220px]" list="supplier-names" x-model="purchaseSupplier" placeholder="Supplier name" required>
                        <datalist id="supplier-names">
                            @foreach($suppliers as $sup)
                                <option value="{{ $sup->name }}"></option>
                            @endforeach
                        </datalist>
                    </x-field>
                    <x-field label="Delivery date" name="purchase_date" id="pr-d" type="date" class="flex-[1_1_150px]" :value="now()->toDateString()" :max="now()->toDateString()" required />
                </div>
                <x-field label="Delivery receipt no." name="receipt_reference" id="pr-ref" maxlength="100" ::required="purchasePartId !== ''" />
                <x-field label="What was bought" name="part_name" id="pr-p" x-show="purchasePartId === ''" x-model="purchasePartName" ::required="purchasePartId === ''" ::disabled="purchasePartId !== ''" />
                <div class="grid grid-cols-3 gap-2.5">
                    <x-field label="Quantity" name="quantity" id="pr-q" type="number" control-class="tabular-nums" min="1" x-model.number="purchaseQty" required />
                    <x-field label="Unit cost (₱)" name="unit_cost" id="pr-u" type="number" control-class="tabular-nums" step="0.01" min="0" x-model.number="purchaseUnitCost" required />
                    <x-field label="Markup (%)" name="markup_percent" id="pr-m" type="number" control-class="tabular-nums" step="0.01" min="0" max="500" x-show="purchasePartId !== ''" x-cloak x-model.number="purchaseMarkup" ::disabled="purchasePartId === ''" />
                </div>
                <div class="p-3 rounded-md bg-[var(--surface-subtle)] border border-[var(--border-row)] text-xs flex flex-wrap justify-between gap-2">
                    <span x-show="purchasePartId !== ''" x-cloak>New selling price: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="formatPeso(purchaseCustomerPrice())"></strong></span>
                    <span>Total cost: <strong class="tabular-nums text-[var(--ink-primary)]" x-text="formatPeso(purchaseTotalCost())"></strong></span>
                </div>
                <div class="dialog-footer no-print">
                    <x-button x-on:click="purchaseModal = false">Cancel</x-button>
                    <x-button variant="primary" type="submit">Save delivery</x-button>
                </div>
            </form>
        </x-dialog>
    @endif
</main>
@endsection
