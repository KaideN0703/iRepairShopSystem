<?php

namespace App\Services;

use App\Models\Part;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockCountService
{
    public function __construct(
        public InventoryService $inventoryService,
        public AuditService $auditService,
    ) {}

    public function startCount(User $actor, ?string $categoryScope = null, ?string $notes = null): StockCount
    {
        $cleanCategory = trim((string) ($categoryScope ?? ''));
        if ($cleanCategory === '' || $cleanCategory === 'all') {
            $cleanCategory = null;
        }

        return DB::transaction(function () use ($actor, $cleanCategory, $notes): StockCount {
            $partsQuery = Part::query()->orderBy('category')->orderBy('code');
            if ($cleanCategory !== null) {
                $partsQuery->where('category', $cleanCategory);
            }

            $parts = $partsQuery->get();
            if ($parts->isEmpty()) {
                throw ValidationException::withMessages([
                    'category_scope' => 'No active parts found in that category to start a stock count.',
                ]);
            }

            $count = StockCount::query()->create([
                'reference_number' => $this->generateReferenceNumber(),
                'category_scope' => $cleanCategory,
                'status' => StockCount::STATUS_IN_PROGRESS,
                'notes' => trim((string) ($notes ?? '')) ?: null,
                'conducted_by' => $actor->id,
            ]);

            foreach ($parts as $part) {
                StockCountItem::query()->create([
                    'stock_count_id' => $count->id,
                    'part_id' => $part->id,
                    'system_quantity' => $part->stock_quantity,
                    'counted_quantity' => null,
                    'variance' => 0,
                ]);
            }

            $scopeLabel = $cleanCategory ?? 'All categories';
            $this->auditService->log('inventory', "Physical stock count {$count->reference_number} started ({$scopeLabel}, {$parts->count()} parts).", user: $actor);

            return $count->load('items.part');
        });
    }

    /**
     * @param  array<int, array{counted_quantity?: int|string|null, notes?: ?string}>  $itemsPayload
     */
    public function saveCounts(StockCount $stockCount, array $itemsPayload): StockCount
    {
        if (! $stockCount->isInProgress()) {
            throw ValidationException::withMessages([
                'stock_count' => 'Only in-progress stock counts can be updated.',
            ]);
        }

        return DB::transaction(function () use ($stockCount, $itemsPayload): StockCount {
            $items = $stockCount->items()->get()->keyBy('id');

            foreach ($itemsPayload as $itemId => $entry) {
                $item = $items->get((int) $itemId);
                if (! $item) {
                    continue;
                }

                $rawQty = $entry['counted_quantity'] ?? null;
                $counted = ($rawQty !== '' && $rawQty !== null) ? max(0, (int) $rawQty) : null;
                $variance = $counted !== null ? ($counted - $item->system_quantity) : 0;
                $note = trim((string) ($entry['notes'] ?? '')) ?: null;

                $item->update([
                    'counted_quantity' => $counted,
                    'variance' => $variance,
                    'notes' => $note,
                ]);
            }

            return $stockCount->fresh(['items.part']) ?? $stockCount;
        });
    }

    public function finalizeCount(StockCount $stockCount, User $actor): StockCount
    {
        if (! $stockCount->isInProgress()) {
            throw ValidationException::withMessages([
                'stock_count' => 'This stock count has already been finalized or cancelled.',
            ]);
        }

        return DB::transaction(function () use ($stockCount, $actor): StockCount {
            $items = $stockCount->items()->with('part')->get();
            $adjustedCount = 0;

            foreach ($items as $item) {
                if ($item->counted_quantity === null || $item->part === null) {
                    continue;
                }

                $lockedPart = Part::query()->whereKey($item->part_id)->lockForUpdate()->first();
                if (! $lockedPart) {
                    continue;
                }

                $delta = $item->counted_quantity - $lockedPart->stock_quantity;
                $item->update([
                    'system_quantity' => $lockedPart->stock_quantity,
                    'variance' => $delta,
                ]);

                if ($delta !== 0) {
                    $this->inventoryService->adjustStock(
                        part: $lockedPart,
                        type: StockMovement::TYPE_STOCK_COUNT,
                        quantity: abs($delta),
                        actor: $actor,
                        reason: "Physical stock count {$stockCount->reference_number}",
                        notes: $item->notes,
                        stockCount: $stockCount,
                        direction: $delta > 0 ? 'in' : 'out',
                    );
                    $adjustedCount++;
                }
            }

            $stockCount->update([
                'status' => StockCount::STATUS_FINALIZED,
                'finalized_by' => $actor->id,
                'finalized_at' => now(),
            ]);

            $this->auditService->log(
                category: 'inventory',
                actionText: "Physical stock count {$stockCount->reference_number} finalized ({$adjustedCount} variance adjustments posted).",
                user: $actor,
            );

            return $stockCount->fresh(['items.part', 'conductor', 'finalizer']) ?? $stockCount;
        });
    }

    private function generateReferenceNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "SC-{$year}-";
        $latest = StockCount::query()
            ->where('reference_number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->value('reference_number');

        $nextSeq = 1;
        if (is_string($latest) && preg_match('/SC-\d{4}-(\d+)/', $latest, $matches)) {
            $nextSeq = ((int) $matches[1]) + 1;
        }

        return $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }
}
