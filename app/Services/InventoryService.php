<?php

namespace App\Services;

use App\Events\LowStockDetected;
use App\Models\Part;
use App\Models\PartPriceHistory;
use App\Models\RepairTicket;
use App\Models\ShopSetting;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierPurchase;
use App\Models\User;
use App\Models\WarrantyClaim;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(
        public AuditService $auditService,
    ) {}

    /**
     * @param  array{
     *   name: string,
     *   category?: ?string,
     *   compatible_model?: ?string,
     *   bin_location?: ?string,
     *   code?: ?string,
     *   barcode?: ?string,
     *   supplier_name?: ?string,
     *   cost_price?: float|string|null,
     *   markup_percent?: float|string|null,
     *   unit_price?: float|string|null,
     *   is_price_overridden?: bool|int|string|null,
     *   price_override_reason?: ?string,
     *   stock_quantity?: int|string|null,
     *   reorder_level?: int|string|null
     * }  $data
     */
    public function savePart(?Part $part, array $data, User $actor): Part
    {
        return DB::transaction(function () use ($part, $data, $actor): Part {
            $code = trim((string) ($data['code'] ?? ''));
            if ($code === '') {
                $code = $part?->code ?: $this->generateNextCode();
            }

            $barcode = trim((string) ($data['barcode'] ?? ''));
            $barcodeValue = $barcode !== '' ? strtoupper($barcode) : null;

            $category = trim((string) ($data['category'] ?? ''));
            if (! in_array($category, Part::CATEGORIES, true)) {
                $category = stripos($data['name'], 'battery') !== false
                    ? Part::CATEGORY_BATTERY
                    : Part::CATEGORY_LCD;
            }

            $compatibleModel = trim((string) ($data['compatible_model'] ?? ''));
            $binLocation = trim((string) ($data['bin_location'] ?? ''));

            $supplier = $this->resolveSupplier($data['supplier_name'] ?? null, partsSupplied: trim($data['name']));

            $defaultReorder = (int) ShopSetting::getValue('default_reorder_level', 2);

            $hasCostPrice = array_key_exists('cost_price', $data) && $data['cost_price'] !== '' && $data['cost_price'] !== null;
            $hasMarkup = array_key_exists('markup_percent', $data) && $data['markup_percent'] !== '' && $data['markup_percent'] !== null;
            $isOverridden = filter_var($data['is_price_overridden'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $overrideReason = trim((string) ($data['price_override_reason'] ?? '')) ?: null;

            if ($hasCostPrice) {
                $costPrice = max(0.0, (float) $data['cost_price']);
                $markupPercent = $hasMarkup
                    ? max(0.0, (float) $data['markup_percent'])
                    : ($part?->markup_percent !== null ? (float) $part->markup_percent : Part::defaultMarkupPercent());

                if ($isOverridden && array_key_exists('unit_price', $data) && $data['unit_price'] !== '' && $data['unit_price'] !== null) {
                    $unitPrice = round(max(0.0, (float) $data['unit_price']), 2);
                } else {
                    $isOverridden = false;
                    $overrideReason = null;
                    $unitPrice = Part::calculateSellingPrice($costPrice, $markupPercent);
                }
            } else {
                $unitPrice = round(max(0.0, (float) ($data['unit_price'] ?? $part?->unit_price ?? 0)), 2);
                $costPrice = $part ? (float) $part->cost_price : $unitPrice;
                $markupPercent = $hasMarkup ? max(0.0, (float) $data['markup_percent']) : $part?->markup_percent;
            }

            $oldCost = $part ? (float) $part->cost_price : 0.0;
            $oldMarkup = $part?->markup_percent !== null ? (float) $part->markup_percent : null;
            $oldPrice = $part ? (float) $part->unit_price : 0.0;

            $attributes = [
                'name' => trim($data['name']),
                'category' => $category,
                'compatible_model' => $compatibleModel !== '' ? $compatibleModel : null,
                'bin_location' => $binLocation !== '' ? $binLocation : null,
                'code' => strtoupper($code),
                'barcode' => $barcodeValue,
                'supplier_id' => $supplier?->id,
                'supplier_name' => $supplier?->name,
                'cost_price' => $costPrice,
                'markup_percent' => $markupPercent,
                'unit_price' => $unitPrice,
                'is_price_overridden' => $isOverridden,
                'price_override_reason' => $isOverridden ? $overrideReason : null,
                'reorder_level' => array_key_exists('reorder_level', $data) && $data['reorder_level'] !== '' && $data['reorder_level'] !== null
                    ? max(0, (int) $data['reorder_level'])
                    : $defaultReorder,
            ];

            $isNew = $part === null;
            if ($isNew) {
                $initialStock = max(0, (int) ($data['stock_quantity'] ?? 0));
                $attributes['stock_quantity'] = 0;
                $saved = Part::query()->create($attributes);

                if ($initialStock > 0) {
                    $saved = $this->adjustStock(
                        part: $saved,
                        type: StockMovement::TYPE_MANUAL_IN,
                        quantity: $initialStock,
                        actor: $actor,
                        reason: 'Initial opening stock',
                    );
                }
            } else {
                // Never silently overwrite stock_quantity when editing master part details.
                $part->update($attributes);
                $saved = $part->fresh() ?? $part;
            }

            $priceChanged = $isNew
                || round($oldCost, 2) !== round($costPrice, 2)
                || round($oldPrice, 2) !== round($unitPrice, 2)
                || ($oldMarkup !== null ? round($oldMarkup, 2) : null) !== ($markupPercent !== null ? round($markupPercent, 2) : null);

            if ($priceChanged) {
                $this->recordPriceHistory(
                    part: $saved,
                    oldCost: $oldCost,
                    newCost: $costPrice,
                    oldMarkup: $oldMarkup,
                    newMarkup: $markupPercent,
                    oldPrice: $oldPrice,
                    newPrice: $unitPrice,
                    isManualOverride: $isOverridden,
                    source: $isNew ? 'part_create' : ($isOverridden ? 'manual_override' : 'part_edit'),
                    reason: $isOverridden ? ($overrideReason ?: 'Manual selling price override') : ($isNew ? 'Initial part pricing' : 'Master part pricing updated'),
                    actor: $actor,
                );
            }

            $action = $isNew
                ? "{$saved->name} ({$saved->category}) was added to inventory."
                : "{$saved->name} ({$saved->category}) was updated.";
            $this->auditService->log(category: 'inventory', actionText: $action, user: $actor);
            $this->auditService->log(category: 'user', actionText: $action, user: $actor);

            return $saved;
        });
    }

    /**
     * @param  array{supplier_name:string, quantity:int|string, total_cost:float|string, purchase_date:string, part_id?:int|string|null, part_name?:string|null, receipt_reference?:string|null, markup_percent?:float|string|null, notes?:string|null, reason?:string|null}  $data
     */
    public function receivePurchase(array $data, User $actor): SupplierPurchase
    {
        return DB::transaction(function () use ($data, $actor): SupplierPurchase {
            $part = isset($data['part_id']) ? Part::query()->lockForUpdate()->findOrFail($data['part_id']) : null;
            $supplier = $this->resolveSupplier($data['supplier_name'])
                ?? throw ValidationException::withMessages(['supplier_name' => 'Enter the supplier for this delivery.']);
            $quantity = (int) $data['quantity'];
            $unitCost = round((float) $data['total_cost'] / $quantity, 2);
            $reference = isset($data['receipt_reference']) ? mb_strtoupper(trim($data['receipt_reference'])) : null;
            if ($part && $reference !== null && SupplierPurchase::query()->where('part_id', $part->id)
                ->where('supplier_id', $supplier->id)->where('receipt_reference', $reference)->exists()) {
                throw ValidationException::withMessages(['receipt_reference' => 'This supplier delivery has already been received for this part.']);
            }

            $purchase = SupplierPurchase::query()->create([
                'supplier_id' => $supplier->id, 'supplier_name' => $supplier->name,
                'part_id' => $part?->id, 'part_name' => $part?->name ?? $data['part_name'],
                'quantity' => $quantity, 'unit_cost' => $unitCost, 'total_cost' => $data['total_cost'],
                'purchase_date' => Carbon::parse($data['purchase_date'])->format('M j, Y'), 'receipt_reference' => $reference,
            ]);

            if ($part) {
                $oldCost = (float) $part->cost_price;
                $oldMarkup = $part->markup_percent !== null ? (float) $part->markup_percent : null;
                $oldPrice = (float) $part->unit_price;
                $markup = (float) ($data['markup_percent'] ?? $part->effectiveMarkupPercent());
                $price = Part::calculateSellingPrice($unitCost, $markup);
                $reason = $data['reason'] ?? "Delivery {$reference} from {$supplier->name}";
                $part->update([
                    'supplier_id' => $supplier->id, 'supplier_name' => $supplier->name,
                    'cost_price' => $unitCost, 'markup_percent' => $markup, 'unit_price' => $price,
                    'is_price_overridden' => false, 'price_override_reason' => null,
                ]);

                if ($oldCost !== $unitCost || $oldMarkup !== $markup || $oldPrice !== $price) {
                    $this->recordPriceHistory($part, $oldCost, $unitCost, $oldMarkup, $markup, $oldPrice, $price,
                        isManualOverride: false, source: 'supplier_purchase', reason: $reason, actor: $actor);
                }

                $this->adjustStock($part, StockMovement::TYPE_IN, $quantity, $actor,
                    reason: $reason, notes: $data['notes'] ?? null, supplierPurchase: $purchase);
            }

            $this->auditService->log('user', "Purchase recorded from {$supplier->name}.", user: $actor);

            return $purchase;
        }, attempts: 3);
    }

    public function adjustStock(
        Part $part,
        string $type,
        int $quantity,
        User $actor,
        ?RepairTicket $ticket = null,
        ?string $reason = null,
        ?string $notes = null,
        ?SupplierPurchase $supplierPurchase = null,
        ?StockCount $stockCount = null,
        ?string $direction = null,
        bool $allowNegativeException = false,
        ?string $repairOperationKey = null,
        ?WarrantyClaim $warrantyClaim = null,
    ): Part {
        return DB::transaction(function () use (
            $part,
            $type,
            $quantity,
            $actor,
            $ticket,
            $reason,
            $notes,
            $supplierPurchase,
            $stockCount,
            $direction,
            $allowNegativeException,
            $repairOperationKey,
            $warrantyClaim,
        ): Part {
            $lockedPart = Part::query()->whereKey($part->id)->lockForUpdate()->firstOrFail();
            $qty = max(1, $quantity);
            $previousStock = $lockedPart->stock_quantity;

            $isAddition = match ($type) {
                StockMovement::TYPE_IN,
                StockMovement::TYPE_MANUAL_IN,
                StockMovement::TYPE_RETURNED => true,
                StockMovement::TYPE_ADJUSTMENT,
                StockMovement::TYPE_STOCK_COUNT => $direction === 'in',
                default => false,
            };

            if ($isAddition) {
                $newStock = $previousStock + $qty;
                $lockedPart->update([
                    'stock_quantity' => $newStock,
                    'reorder_requested' => $type === StockMovement::TYPE_IN ? false : $lockedPart->reorder_requested,
                ]);
            } else {
                if ($previousStock < $qty) {
                    if (! ($allowNegativeException && $actor->isAdministrator())) {
                        throw ValidationException::withMessages([
                            'quantity' => "{$lockedPart->name} does not have enough stock ({$previousStock} left).",
                        ]);
                    }
                    $newStock = 0;
                } else {
                    $newStock = $previousStock - $qty;
                }

                $lockedPart->update(['stock_quantity' => $newStock]);
            }

            $cleanReason = trim((string) ($reason ?? '')) ?: $this->defaultReasonForType($type, $isAddition);
            $cleanNotes = trim((string) ($notes ?? '')) ?: null;

            StockMovement::query()->create([
                'part_id' => $lockedPart->id,
                'part_name' => $lockedPart->name,
                'repair_ticket_id' => $ticket?->id,
                'warranty_claim_id' => $warrantyClaim?->id,
                'repair_operation_key' => $repairOperationKey,
                'supplier_purchase_id' => $supplierPurchase?->id,
                'stock_count_id' => $stockCount?->id,
                'ticket_number' => $warrantyClaim?->claim_number ?? $ticket?->ticket_number,
                'type' => $type,
                'quantity' => $qty,
                'balance_before' => $previousStock,
                'balance_after' => $newStock,
                'unit_cost' => $supplierPurchase ? $supplierPurchase->unit_cost : $lockedPart->cost_price,
                'unit_price' => $warrantyClaim !== null ? 0.00 : $lockedPart->unit_price,
                'supplier_name' => $supplierPurchase ? $supplierPurchase->supplier_name : $lockedPart->supplier_name,
                'reason' => $cleanReason,
                'notes' => $cleanNotes,
                'user_id' => $actor->id,
            ]);

            $refLabel = $warrantyClaim?->claim_number ?? $ticket?->ticket_number;
            $summary = match ($type) {
                StockMovement::TYPE_IN => "Stock in: +{$qty} x {$lockedPart->name} from {$lockedPart->supplier_name} ({$previousStock} → {$newStock}).",
                StockMovement::TYPE_MANUAL_IN => "Manual stock in: +{$qty} x {$lockedPart->name} ({$previousStock} → {$newStock}). Reason: {$cleanReason}.",
                StockMovement::TYPE_OUT => "Stock out: -{$qty} x {$lockedPart->name} ({$previousStock} → {$newStock}). Reason: {$cleanReason}.",
                StockMovement::TYPE_USED => "{$lockedPart->name} used on {$refLabel} (-{$qty}). Stock now {$newStock}.",
                StockMovement::TYPE_RETURNED => "{$lockedPart->name} returned to stock from {$refLabel} (+{$qty}). Stock now {$newStock}.",
                StockMovement::TYPE_DAMAGED => "Damaged/DOA: -{$qty} x {$lockedPart->name} ({$previousStock} → {$newStock}). Reason: {$cleanReason}.",
                StockMovement::TYPE_ADJUSTMENT => 'Stock adjustment ('.($isAddition ? "+{$qty}" : "-{$qty}")."): {$lockedPart->name} ({$previousStock} → {$newStock}). Reason: {$cleanReason}.",
                StockMovement::TYPE_STOCK_COUNT => 'Physical stock count variance ('.($isAddition ? "+{$qty}" : "-{$qty}")."): {$lockedPart->name} ({$previousStock} → {$newStock}).",
                default => "Inventory updated for {$lockedPart->name} ({$previousStock} → {$newStock}).",
            };

            $this->auditService->log(
                category: 'inventory',
                actionText: $summary,
                ticketNumber: $ticket?->ticket_number,
                user: $actor,
            );
            $this->auditService->log(
                category: 'user',
                actionText: $summary,
                ticketNumber: $ticket?->ticket_number,
                user: $actor,
            );

            $crossedReorderLevel = $previousStock > $lockedPart->reorder_level
                && $newStock <= $lockedPart->reorder_level;
            if (! $isAddition && $crossedReorderLevel) {
                event(new LowStockDetected($lockedPart->fresh() ?? $lockedPart));
            }

            return $lockedPart->fresh() ?? $lockedPart;
        });
    }

    public function recordPriceHistory(
        Part $part,
        float $oldCost,
        float $newCost,
        ?float $oldMarkup,
        ?float $newMarkup,
        float $oldPrice,
        float $newPrice,
        bool $isManualOverride,
        string $source,
        ?string $reason,
        User $actor,
    ): PartPriceHistory {
        return PartPriceHistory::query()->create([
            'part_id' => $part->id,
            'old_cost_price' => round($oldCost, 2),
            'new_cost_price' => round($newCost, 2),
            'old_markup_percent' => $oldMarkup !== null ? round($oldMarkup, 2) : null,
            'new_markup_percent' => $newMarkup !== null ? round($newMarkup, 2) : null,
            'old_unit_price' => round($oldPrice, 2),
            'new_unit_price' => round($newPrice, 2),
            'is_manual_override' => $isManualOverride,
            'source' => $source,
            'reason' => $reason,
            'changed_by' => $actor->id,
        ]);
    }

    public function requestReorder(Part $part, User $actor): Part
    {
        if (! $part->reorder_requested) {
            $part->update(['reorder_requested' => true]);
            $msg = "Reorder requested for {$part->name}.";
            $this->auditService->log(category: 'inventory', actionText: $msg, user: $actor);
            $this->auditService->log(category: 'user', actionText: $msg, user: $actor);
        }

        return $part;
    }

    public function deletePart(Part $part, User $actor): void
    {
        $name = $part->name;
        $part->delete();

        $msg = "{$name} was archived from active inventory.";
        $this->auditService->log(category: 'inventory', actionText: $msg, user: $actor);
        $this->auditService->log(category: 'user', actionText: $msg, user: $actor);
    }

    /**
     * Use the existing supplier whose name matches (ignoring case and spaces), or add one.
     * A blank name means the part has no supplier on record.
     */
    public function resolveSupplier(?string $name, ?string $partsSupplied = null): ?Supplier
    {
        $cleanName = trim((string) $name);
        if ($cleanName === '') {
            return null;
        }

        return Supplier::findByName($cleanName)
            ?? Supplier::query()->create(['name' => $cleanName, 'parts_supplied' => $partsSupplied]);
    }

    public function generateNextCode(): string
    {
        $maxNum = Part::withTrashed()
            ->pluck('code')
            ->map(static function (string $code): int {
                if (preg_match('/(\d+)/', $code, $matches) === 1) {
                    return (int) $matches[1];
                }

                return 0;
            })
            ->max() ?? 0;

        return 'P-'.str_pad((string) ($maxNum + 1), 3, '0', STR_PAD_LEFT);
    }

    private function defaultReasonForType(string $type, bool $isAddition): string
    {
        return match ($type) {
            StockMovement::TYPE_IN => 'Supplier restock',
            StockMovement::TYPE_MANUAL_IN => 'Manual stock addition',
            StockMovement::TYPE_OUT => 'Manual stock deduction',
            StockMovement::TYPE_USED => 'Used in repair',
            StockMovement::TYPE_RETURNED => 'Unused part returned',
            StockMovement::TYPE_DAMAGED => 'Damaged / DOA part',
            StockMovement::TYPE_STOCK_COUNT => 'Physical stock count reconciliation',
            StockMovement::TYPE_ADJUSTMENT => $isAddition ? 'Positive stock adjustment' : 'Negative stock adjustment',
            default => 'Inventory movement',
        };
    }
}
