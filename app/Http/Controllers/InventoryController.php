<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\RepairTicket;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierPurchase;
use App\Services\AuditService;
use App\Services\BarcodeService;
use App\Services\InventoryService;
use App\Services\StockCountService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function __construct(
        public InventoryService $inventoryService,
        public BarcodeService $barcodeService,
        public StockCountService $stockCountService,
        public AuditService $auditService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Part::class);

        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);
        $categoryFilter = trim((string) $request->query('category', 'all'));
        if (! in_array($categoryFilter, ['all', ...Part::CATEGORIES], true)) {
            $categoryFilter = 'all';
        }
        $lowOnly = $request->boolean('low');
        $statusFilter = trim((string) $request->query('status', $lowOnly ? 'low' : 'all'));
        if (! in_array($statusFilter, ['all', 'in_stock', 'low', 'out'], true)) {
            $statusFilter = 'all';
        }
        $sort = trim((string) $request->query('sort', 'code'));
        if (! in_array($sort, ['code', 'name', 'stock_asc', 'stock_desc', 'cost_desc', 'price_desc'], true)) {
            $sort = 'code';
        }

        $allParts = Part::query()->orderBy('category')->orderBy('code')->get();
        $lowCount = $allParts->filter(static fn (Part $p): bool => $p->isLowStock())->count();
        $outCount = $allParts->where('stock_quantity', 0)->count();
        $totalUnits = (int) $allParts->sum('stock_quantity');
        $costValuation = $allParts->sum(static fn (Part $p): float => $p->costInventoryValue());
        $valuation = $costValuation;

        $batteryParts = $allParts->where('category', Part::CATEGORY_BATTERY);
        $lcdParts = $allParts->where('category', Part::CATEGORY_LCD);

        $filtered = $allParts->filter(static function (Part $p) use ($categoryFilter, $statusFilter, $searchLower): bool {
            if ($categoryFilter !== 'all' && $p->category !== $categoryFilter) {
                return false;
            }

            if ($statusFilter === 'in_stock' && $p->isLowStock()) {
                return false;
            }
            if ($statusFilter === 'low' && (! $p->isLowStock() || $p->stock_quantity === 0)) {
                return false;
            }
            if ($statusFilter === 'out' && $p->stock_quantity > 0) {
                return false;
            }

            if ($searchLower !== '') {
                $hay = mb_strtolower(implode(' ', array_filter([
                    $p->code,
                    $p->barcode,
                    $p->name,
                    $p->category,
                    $p->compatible_model,
                    $p->bin_location,
                    $p->supplier_name,
                ])));

                return str_contains($hay, $searchLower);
            }

            return true;
        });

        $filtered = match ($sort) {
            'name' => $filtered->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'stock_asc' => $filtered->sortBy('stock_quantity')->values(),
            'stock_desc' => $filtered->sortByDesc('stock_quantity')->values(),
            'cost_desc' => $filtered->sortByDesc(static fn (Part $p): float => (float) $p->cost_price)->values(),
            'price_desc' => $filtered->sortByDesc(static fn (Part $p): float => (float) $p->unit_price)->values(),
            default => $filtered->sortBy('code', SORT_NATURAL | SORT_FLAG_CASE)->values(),
        };

        $perPage = 15;
        $currentPage = max(1, (int) $request->query('page', 1));
        $paginatedParts = new LengthAwarePaginator(
            $filtered->forPage($currentPage, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $barcodeMap = [];
        foreach ($allParts as $part) {
            $barcodeMap[$part->id] = $this->barcodeService->generateCode128Svg($part->primaryBarcodeValue());
        }

        $usageHistory = StockMovement::query()
            ->with(['part', 'user'])
            ->latest('id')
            ->limit(40)
            ->get();

        $partMovementsMap = [];
        foreach ($usageHistory as $mv) {
            if (! $mv->part_id) {
                continue;
            }
            $partMovementsMap[$mv->part_id] ??= [];
            if (count($partMovementsMap[$mv->part_id]) < 10) {
                $partMovementsMap[$mv->part_id][] = [
                    'when' => $mv->created_at?->format('M j, Y g:i A') ?? '—',
                    'type' => $mv->typeLabel(),
                    'qty' => $mv->quantity,
                    'before' => $mv->balance_before,
                    'after' => $mv->balance_after,
                    'reason' => $mv->reason ?? '—',
                    'ticket' => $mv->ticket_number,
                    'user' => $mv->user?->name ?? 'System',
                ];
            }
        }

        $stockCounts = StockCount::query()
            ->with(['items.part', 'conductor', 'finalizer'])
            ->latest('id')
            ->limit(5)
            ->get();

        $activeStockCount = $stockCounts->first(static fn (StockCount $sc): bool => $sc->isInProgress());

        $user = $request->user();
        $activeRepairTickets = collect();
        if ($user->isTechnician() || $user->isAdministrator()) {
            $ticketQuery = RepairTicket::query()
                ->with(['device', 'customer'])
                ->whereNotNull('technician_id')
                ->where('quotation_status', 'Approved')
                ->whereNotIn('status', [
                    RepairTicket::STATUS_READY_FOR_PICKUP,
                    RepairTicket::STATUS_RELEASED,
                    RepairTicket::STATUS_ESTIMATE_DECLINED,
                    RepairTicket::STATUS_CANCELLED,
                    RepairTicket::STATUS_UNREPAIRABLE,
                    'Ready for pickup',
                    'Completed',
                    'Declined / Closed',
                ])
                ->latest('id');

            if ($user->isTechnician()) {
                $ticketQuery->where('technician_id', $user->id);
            }

            $activeRepairTickets = $ticketQuery->limit(30)->get();
        }

        $supplierNames = Supplier::query()->orderBy('name')->pluck('name');

        return view('staff.parts', [
            'parts' => $paginatedParts,
            'allParts' => $allParts,
            'categories' => Part::CATEGORIES,
            'barcodeMap' => $barcodeMap,
            'totalTracked' => $allParts->count(),
            'totalUnits' => $totalUnits,
            'batteryCount' => $batteryParts->count(),
            'batteryUnits' => $batteryParts->sum('stock_quantity'),
            'lcdCount' => $lcdParts->count(),
            'lcdUnits' => $lcdParts->sum('stock_quantity'),
            'lowCount' => $lowCount,
            'outCount' => $outCount,
            'valuation' => $valuation,
            'costValuation' => $costValuation,
            'usageHistory' => $usageHistory->take(20),
            'partMovementsMap' => $partMovementsMap,
            'stockCounts' => $stockCounts,
            'activeStockCount' => $activeStockCount,
            'activeRepairTickets' => $activeRepairTickets,
            'supplierNames' => $supplierNames,
            'search' => $search,
            'categoryFilter' => $categoryFilter,
            'statusFilter' => $statusFilter,
            'sort' => $sort,
            'lowOnly' => $lowOnly,
            'defaultMarkupPercent' => Part::defaultMarkupPercent(),
        ]);
    }

    public function scan(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Part::class);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'mode' => ['nullable', 'string', 'in:lookup,in,manual_in,out,damaged,adjustment'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'reason' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'direction' => ['nullable', 'string', 'in:in,out'],
        ]);

        $rawCode = trim($validated['code']);
        $mode = $validated['mode'] ?? 'lookup';
        $qty = max(1, (int) ($validated['quantity'] ?? 1));
        $reason = trim((string) ($validated['reason'] ?? '')) ?: null;
        $notes = trim((string) ($validated['notes'] ?? '')) ?: null;
        $direction = $validated['direction'] ?? null;

        if ($mode !== 'lookup' && ! $request->user()->can('create', Part::class)) {
            abort(403, 'You do not have permission to adjust inventory stock.');
        }

        $part = Part::findByScanCode($rawCode);
        if (! $part) {
            return response()->json([
                'found' => false,
                'updated' => false,
                'scanned_code' => strtoupper($rawCode),
                'message' => "No inventory part matches barcode or code '{$rawCode}'.",
            ], 404);
        }

        if ($mode !== 'lookup') {
            Gate::authorize('update', $part);

            $isDeduction = in_array($mode, ['out', 'damaged'], true)
                || ($mode === 'adjustment' && $direction !== 'in');

            if ($isDeduction && $part->stock_quantity < $qty) {
                return response()->json([
                    'found' => true,
                    'updated' => false,
                    'mode' => $mode,
                    'message' => "Cannot deduct {$qty} — only {$part->stock_quantity} left for {$part->name}.",
                    'part' => $this->serializePart($part, $request),
                ], 422);
            }

            $updated = $this->inventoryService->adjustStock(
                part: $part,
                type: $mode,
                quantity: $qty,
                actor: $request->user(),
                reason: $reason,
                notes: $notes,
                direction: $direction,
            );

            $verb = match ($mode) {
                'in', 'manual_in' => 'Stocked in',
                'damaged' => 'Recorded damaged',
                'adjustment' => $direction === 'in' ? 'Adjusted (+)' : 'Adjusted (-)',
                default => 'Stocked out',
            };

            return response()->json([
                'found' => true,
                'updated' => true,
                'mode' => $mode,
                'quantity' => $qty,
                'message' => "{$verb} {$qty} x {$updated->name}. Now {$updated->stock_quantity} in stock.",
                'part' => $this->serializePart($updated, $request),
                'summary' => $this->summaryPayload($request),
            ]);
        }

        return response()->json([
            'found' => true,
            'updated' => false,
            'mode' => 'lookup',
            'message' => "Found {$part->name} ({$part->code}).",
            'part' => $this->serializePart($part, $request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Part::class);

        $validated = $this->validatePartPayload($request);
        $part = $this->inventoryService->savePart(null, $validated, $request->user());

        return redirect()
            ->route('parts.index')
            ->with('status_message', "{$part->name} ({$part->code}) added to inventory.");
    }

    public function update(Request $request, Part $part): RedirectResponse
    {
        Gate::authorize('update', $part);

        $validated = $this->validatePartPayload($request, $part);
        $this->inventoryService->savePart($part, $validated, $request->user());

        return redirect()
            ->route('parts.index')
            ->with('status_message', "{$part->name} updated.");
    }

    public function destroy(Request $request, Part $part): RedirectResponse
    {
        Gate::authorize('delete', $part);

        $this->inventoryService->deletePart($part, $request->user());

        return redirect()
            ->route('parts.index')
            ->with('status_message', 'Part deleted from inventory.');
    }

    public function adjustStock(Request $request, Part $part): RedirectResponse
    {
        Gate::authorize('update', $part);

        $validated = $request->validate([
            'type' => ['required', 'in:in,manual_in,out,damaged,returned,adjustment'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'direction' => ['nullable', 'in:in,out'],
            'reason' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'markup_percent' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'repair_ticket_id' => ['nullable', 'integer', 'exists:repair_tickets,id'],
        ]);

        $qty = (int) $validated['quantity'];
        $type = $validated['type'];
        $direction = $validated['direction'] ?? null;
        $isDeduction = in_array($type, ['out', 'damaged'], true)
            || ($type === 'adjustment' && $direction !== 'in');

        if ($isDeduction && $part->stock_quantity < $qty) {
            return back()->with('error_message', "Cannot deduct {$qty} — only {$part->stock_quantity} left for {$part->name}.");
        }

        $linkedTicket = ! empty($validated['repair_ticket_id'])
            ? RepairTicket::query()->find((int) $validated['repair_ticket_id'])
            : null;

        if ($type === 'in' && array_key_exists('unit_cost', $validated) && $validated['unit_cost'] !== null && $validated['unit_cost'] !== '') {
            $updated = DB::transaction(function () use ($part, $validated, $qty, $request): Part {
                $supplierName = trim((string) ($validated['supplier_name'] ?? '')) ?: ($part->supplier_name ?: 'MetroTech Parts PH');
                $supplier = Supplier::query()->firstOrCreate(['name' => $supplierName]);
                $unitCost = round(max(0.0, (float) $validated['unit_cost']), 2);
                $totalCost = round($unitCost * $qty, 2);

                $purchase = SupplierPurchase::query()->create([
                    'supplier_id' => $supplier->id,
                    'part_id' => $part->id,
                    'supplier_name' => $supplier->name,
                    'part_name' => $part->name,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'total_cost' => $totalCost,
                    'purchase_date' => now()->format('Y-m-d'),
                ]);

                $oldCost = (float) $part->cost_price;
                $oldMarkup = $part->markup_percent !== null ? (float) $part->markup_percent : null;
                $oldPrice = (float) $part->unit_price;
                $markupPercent = array_key_exists('markup_percent', $validated) && $validated['markup_percent'] !== null && $validated['markup_percent'] !== ''
                    ? max(0.0, (float) $validated['markup_percent'])
                    : $part->effectiveMarkupPercent();
                $sellingPrice = Part::calculateSellingPrice($unitCost, $markupPercent);

                $part->update([
                    'supplier_id' => $supplier->id,
                    'supplier_name' => $supplier->name,
                    'cost_price' => $unitCost,
                    'markup_percent' => $markupPercent,
                    'unit_price' => $sellingPrice,
                    'is_price_overridden' => false,
                    'price_override_reason' => null,
                ]);

                if (round($oldCost, 2) !== round($unitCost, 2) || round($oldPrice, 2) !== round($sellingPrice, 2)) {
                    $this->inventoryService->recordPriceHistory(
                        part: $part,
                        oldCost: $oldCost,
                        newCost: $unitCost,
                        oldMarkup: $oldMarkup,
                        newMarkup: $markupPercent,
                        oldPrice: $oldPrice,
                        newPrice: $sellingPrice,
                        isManualOverride: false,
                        source: 'supplier_purchase',
                        reason: $validated['reason'] ?? "Stock received from {$supplier->name}",
                        actor: $request->user(),
                    );
                }

                return $this->inventoryService->adjustStock(
                    part: $part,
                    type: StockMovement::TYPE_IN,
                    quantity: $qty,
                    actor: $request->user(),
                    reason: $validated['reason'] ?? "Received from {$supplier->name}",
                    notes: $validated['notes'] ?? null,
                    supplierPurchase: $purchase,
                );
            });

            return back()->with('status_message', "Received +{$qty} {$updated->name}. Stock is now {$updated->stock_quantity}.");
        }

        $updated = $this->inventoryService->adjustStock(
            part: $part,
            type: $type,
            quantity: $qty,
            actor: $request->user(),
            ticket: $linkedTicket,
            reason: $validated['reason'] ?? null,
            notes: $validated['notes'] ?? null,
            direction: $direction,
        );

        return back()->with('status_message', "Updated {$updated->name}: {$updated->stock_quantity} in stock.");
    }

    public function requestReorder(Request $request, Part $part): RedirectResponse
    {
        Gate::authorize('update', $part);

        $this->inventoryService->requestReorder($part, $request->user());

        return back()->with('status_message', "Reorder requested for {$part->name}.");
    }

    public function startStockCount(Request $request): RedirectResponse
    {
        Gate::authorize('create', Part::class);

        $validated = $request->validate([
            'category_scope' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $count = $this->stockCountService->startCount(
            actor: $request->user(),
            categoryScope: $validated['category_scope'] ?? null,
            notes: $validated['notes'] ?? null,
        );

        return redirect()
            ->route('parts.index')
            ->with('status_message', "Physical stock count {$count->reference_number} started.");
    }

    public function saveStockCount(Request $request, StockCount $stockCount): RedirectResponse
    {
        Gate::authorize('create', Part::class);

        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*.counted_quantity' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $this->stockCountService->saveCounts($stockCount, $validated['items']);

        $this->auditService->log(
            category: 'inventory',
            actionText: "{$request->user()->name} saved draft counts for physical stock count {$stockCount->reference_number}.",
            user: $request->user(),
        );

        return redirect()
            ->route('parts.index')
            ->with('status_message', "Saved physical counts for {$stockCount->reference_number}.");
    }

    public function finalizeStockCount(Request $request, StockCount $stockCount): RedirectResponse
    {
        Gate::authorize('create', Part::class);

        if ($request->has('items') && is_array($request->input('items'))) {
            $validated = $request->validate([
                'items' => ['array'],
                'items.*.counted_quantity' => ['nullable', 'integer', 'min:0', 'max:99999'],
                'items.*.notes' => ['nullable', 'string', 'max:255'],
            ]);
            $this->stockCountService->saveCounts($stockCount, $validated['items']);
        }

        $finalized = $this->stockCountService->finalizeCount($stockCount, $request->user());

        return redirect()
            ->route('parts.index')
            ->with('status_message', "Finalized {$finalized->reference_number} and posted variance adjustments.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePartPayload(Request $request, ?Part $part = null): array
    {
        $normalizedCode = trim((string) $request->input('code', ''));
        $normalizedBarcode = trim((string) $request->input('barcode', ''));

        $request->merge([
            'code' => $normalizedCode !== '' ? strtoupper($normalizedCode) : null,
            'barcode' => $normalizedBarcode !== '' ? strtoupper($normalizedBarcode) : null,
        ]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(Part::CATEGORIES)],
            'compatible_model' => ['nullable', 'string', 'max:255'],
            'bin_location' => ['nullable', 'string', 'max:64'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('parts', 'code')->ignore($part?->id)],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('parts', 'barcode')->ignore($part?->id)],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'markup_percent' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'is_price_overridden' => ['nullable', 'boolean'],
            'price_override_reason' => ['nullable', 'string', 'max:255'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePart(Part $part, Request $request): array
    {
        $payload = [
            'id' => $part->id,
            'code' => $part->code,
            'barcode' => $part->barcode,
            'primary_barcode' => $part->primaryBarcodeValue(),
            'name' => $part->name,
            'category' => $part->category,
            'category_chip_class' => $part->categoryChipClass(),
            'compatible_model' => $part->compatible_model,
            'bin_location' => $part->bin_location,
            'supplier_name' => $part->supplier_name,
            'unit_price' => (float) $part->unit_price,
            'stock_quantity' => $part->stock_quantity,
            'reorder_level' => $part->reorder_level,
            'status_label' => $part->statusLabel(),
            'chip_class' => $part->chipClass(),
            'is_low_stock' => $part->isLowStock(),
        ];

        if (! $request->user()->isTechnician()) {
            $payload['cost_price'] = (float) $part->cost_price;
            $payload['markup_percent'] = $part->effectiveMarkupPercent();
            $payload['inventory_value'] = $part->costInventoryValue();
            $payload['retail_value'] = $part->retailInventoryValue();
        }

        return $payload;
    }

    /**
     * @return array<string, int|float>
     */
    private function summaryPayload(Request $request): array
    {
        $allParts = Part::query()->get(['category', 'stock_quantity', 'reorder_level', 'cost_price', 'unit_price']);
        $batteries = $allParts->where('category', Part::CATEGORY_BATTERY);
        $lcds = $allParts->where('category', Part::CATEGORY_LCD);

        $summary = [
            'total_tracked' => $allParts->count(),
            'total_units' => (int) $allParts->sum('stock_quantity'),
            'battery_units' => (int) $batteries->sum('stock_quantity'),
            'lcd_units' => (int) $lcds->sum('stock_quantity'),
            'low_count' => $allParts->filter(static fn (Part $p): bool => $p->isLowStock())->count(),
            'out_count' => $allParts->where('stock_quantity', 0)->count(),
        ];

        if (! $request->user()->isTechnician()) {
            $summary['valuation'] = (float) $allParts->sum(static fn (Part $p): float => $p->costInventoryValue());
        }

        return $summary;
    }
}
