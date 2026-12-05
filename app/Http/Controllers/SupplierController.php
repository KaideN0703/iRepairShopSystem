<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierPurchase;
use App\Services\AuditService;
use App\Services\InventoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierController extends Controller
{
    public function __construct(
        public AuditService $auditService,
        public InventoryService $inventoryService,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->hasModuleAccess('Suppliers'), 403);

        $tab = (string) $request->query('tab', 'Supplier records');
        $validTabs = ['Supplier records', 'Purchase history', 'Restocking records'];
        if (! in_array($tab, $validTabs, true)) {
            $tab = 'Supplier records';
        }

        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $suppliers = Supplier::query()->with('parts')->orderBy('name')->get();
        $purchases = SupplierPurchase::query()->with('part')->latest('id')->get();
        $restocks = StockMovement::query()->where('type', 'in')->latest('id')->get();
        $allParts = Part::query()->orderBy('name')->get();
        $partsCount = $allParts->count();

        if ($searchLower !== '') {
            $suppliers = $suppliers->filter(
                static fn (Supplier $s): bool => str_contains(mb_strtolower($s->name.' '.$s->parts_supplied.' '.$s->contact_number), $searchLower)
            )->values();

            $purchases = $purchases->filter(
                static fn (SupplierPurchase $p): bool => str_contains(mb_strtolower($p->supplier_name.' '.$p->part_name.' '.$p->purchase_date), $searchLower)
            )->values();

            $restocks = $restocks->filter(
                static fn (StockMovement $m): bool => str_contains(mb_strtolower($m->part_name.' '.$m->supplier_name), $searchLower)
            )->values();
        }

        return view('staff.suppliers', [
            'tab' => $tab,
            'tabs' => $validTabs,
            'suppliers' => $suppliers,
            'purchases' => $purchases,
            'restocks' => $restocks,
            'suppliersCount' => Supplier::query()->count(),
            'partsCount' => $partsCount,
            'allParts' => $allParts,
            'defaultMarkupPercent' => Part::defaultMarkupPercent(),
            'restocksCount' => StockMovement::query()->where('type', 'in')->count(),
            'search' => $search,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(($user->isInventoryStaff() || $user->isAdministrator()) && $user->hasModuleAccess('Suppliers'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:100'],
            'parts_supplied' => ['nullable', 'string', 'max:500'],
        ]);

        $supplier = Supplier::query()->create([
            'name' => trim($validated['name']),
            'contact_number' => trim((string) ($validated['contact_number'] ?? '')) ?: null,
            'parts_supplied' => trim((string) ($validated['parts_supplied'] ?? '')) ?: null,
        ]);

        $this->auditService->log('user', "Supplier {$supplier->name} was added.", user: $request->user());

        return redirect()
            ->route('suppliers.index')
            ->with('status_message', "Supplier {$supplier->name} added.");
    }

    public function storePurchase(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(($user->isInventoryStaff() || $user->isAdministrator()) && $user->hasModuleAccess('Suppliers'), 403);

        $validated = $request->validate([
            'purchase_date' => ['required', 'string', 'max:100'],
            'supplier_name' => ['required', 'string', 'max:255'],
            'part_id' => ['nullable', 'integer', 'exists:parts,id'],
            'part_name' => ['required_without:part_id', 'nullable', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1'],
            'total_cost' => ['required', 'numeric', 'min:0'],
            'markup_percent' => ['nullable', 'numeric', 'min:0', 'max:500'],
        ]);

        $statusMessage = DB::transaction(function () use ($validated, $user): string {
            $supplier = Supplier::query()->firstOrCreate(['name' => trim($validated['supplier_name'])]);
            $quantity = (int) $validated['quantity'];
            $totalCost = (float) $validated['total_cost'];
            $unitCost = round($totalCost / max(1, $quantity), 2);

            $linkedPart = ! empty($validated['part_id'])
                ? Part::query()->whereKey((int) $validated['part_id'])->lockForUpdate()->first()
                : null;

            $partName = trim((string) ($validated['part_name'] ?? '')) ?: ($linkedPart?->name ?? 'Part');

            $purchase = SupplierPurchase::query()->create([
                'supplier_id' => $supplier->id,
                'part_id' => $linkedPart?->id,
                'supplier_name' => $supplier->name,
                'part_name' => $partName,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'total_cost' => $totalCost,
                'purchase_date' => trim($validated['purchase_date']),
            ]);

            $message = 'Purchase recorded.';

            if ($linkedPart !== null) {
                $oldCost = (float) $linkedPart->cost_price;
                $oldMarkup = $linkedPart->markup_percent !== null ? (float) $linkedPart->markup_percent : null;
                $oldPrice = (float) $linkedPart->unit_price;

                $markupPercent = array_key_exists('markup_percent', $validated) && $validated['markup_percent'] !== null && $validated['markup_percent'] !== ''
                    ? max(0.0, (float) $validated['markup_percent'])
                    : $linkedPart->effectiveMarkupPercent();

                $sellingPrice = Part::calculateSellingPrice($unitCost, $markupPercent);

                $linkedPart->update([
                    'supplier_id' => $supplier->id,
                    'supplier_name' => $supplier->name,
                    'cost_price' => $unitCost,
                    'markup_percent' => $markupPercent,
                    'unit_price' => $sellingPrice,
                    'is_price_overridden' => false,
                    'price_override_reason' => null,
                ]);

                if (round($oldCost, 2) !== round($unitCost, 2) || round($oldPrice, 2) !== round($sellingPrice, 2) || ($oldMarkup !== null ? round($oldMarkup, 2) : null) !== round($markupPercent, 2)) {
                    $this->inventoryService->recordPriceHistory(
                        part: $linkedPart,
                        oldCost: $oldCost,
                        newCost: $unitCost,
                        oldMarkup: $oldMarkup,
                        newMarkup: $markupPercent,
                        oldPrice: $oldPrice,
                        newPrice: $sellingPrice,
                        isManualOverride: false,
                        source: 'supplier_purchase',
                        reason: "Supplier purchase from {$supplier->name} ({$purchase->purchase_date})",
                        actor: $user,
                    );
                }

                $this->inventoryService->adjustStock(
                    part: $linkedPart,
                    type: StockMovement::TYPE_IN,
                    quantity: $quantity,
                    actor: $user,
                    reason: "Supplier purchase from {$supplier->name}",
                    supplierPurchase: $purchase,
                );

                $formattedCost = number_format($unitCost, 2);
                $formattedSell = number_format($sellingPrice, 2);
                $formattedMarkup = rtrim(rtrim(number_format($markupPercent, 2), '0'), '.');
                $message = "Purchase recorded. {$linkedPart->name} restocked (+{$quantity}) at ₱{$formattedCost} cost → ₱{$formattedSell} customer price (+{$formattedMarkup}% markup).";
            }

            $this->auditService->log('user', "Purchase recorded from {$supplier->name}.", user: $user);

            return $message;
        }, attempts: 3);

        return redirect()
            ->route('suppliers.index', ['tab' => 'Purchase history'])
            ->with('status_message', $statusMessage);
    }
}
