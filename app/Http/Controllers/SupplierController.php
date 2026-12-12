<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\Supplier;
use App\Models\SupplierPurchase;
use App\Services\AuditService;
use App\Services\InventoryService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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
        $validTabs = ['Supplier records', 'Purchase history'];
        if (! in_array($tab, $validTabs, true)) {
            $tab = 'Supplier records';
        }

        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $suppliers = Supplier::query()->with('parts')->orderBy('name')->get();
        $purchases = SupplierPurchase::query()->with('part')->latest('id')->get();
        $allParts = Part::query()->orderBy('name')->get();

        if ($searchLower !== '') {
            $suppliers = $suppliers->filter(
                static fn (Supplier $s): bool => str_contains(mb_strtolower($s->name.' '.$s->parts_supplied.' '.$s->contact_number), $searchLower)
            )->values();

            $purchases = $purchases->filter(
                static fn (SupplierPurchase $p): bool => str_contains(mb_strtolower($p->supplier_name.' '.$p->part_name.' '.$p->purchase_date), $searchLower)
            )->values();
        }

        return view('staff.suppliers', [
            'tab' => $tab,
            'tabs' => $validTabs,
            'suppliers' => $suppliers,
            'purchases' => $purchases,
            'allParts' => $allParts,
            'defaultMarkupPercent' => Part::defaultMarkupPercent(),
            'search' => $search,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(($user->isInventoryStaff() || $user->isAdministrator()) && $user->hasModuleAccess('Suppliers'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && Supplier::findByName($value) !== null) {
                    $fail('A supplier with this name already exists.');
                }
            }],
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
            'receipt_reference' => ['required_with:part_id', 'nullable', 'string', 'max:100'],
            'purchase_date' => ['required', 'date', 'before_or_equal:today'],
            'supplier_name' => ['required', 'string', 'max:255'],
            'part_id' => ['nullable', 'integer', 'exists:parts,id'],
            'part_name' => ['required_without:part_id', 'nullable', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'markup_percent' => ['nullable', 'numeric', 'min:0', 'max:500'],
        ], [
            'purchase_date.before_or_equal' => 'The delivery date cannot be in the future.',
        ]);

        $purchase = $this->inventoryService->receivePurchase([
            ...$validated,
            'total_cost' => round((float) $validated['unit_cost'], 2) * (int) $validated['quantity'],
        ], $user);
        $statusMessage = $purchase->part_id
            ? "Delivery {$purchase->receipt_reference} recorded. Added {$purchase->quantity} {$purchase->part_name} to stock."
            : 'Purchase recorded without a stock movement.';

        return redirect()
            ->route('suppliers.index', ['tab' => 'Purchase history'])
            ->with('status_message', $statusMessage);
    }
}
