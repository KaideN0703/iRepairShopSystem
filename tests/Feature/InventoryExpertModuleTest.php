<?php

namespace Tests\Feature;

use App\Events\LowStockDetected;
use App\Models\Part;
use App\Models\PartPriceHistory;
use App\Models\RepairTicket;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class InventoryExpertModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_editing_part_cannot_silently_overwrite_stock_and_records_price_history(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        // Create new part with opening stock of 5 and 10% markup
        $this->actingAs($admin)
            ->post(route('parts.store'), [
                'name' => 'LCD iPhone 15',
                'category' => Part::CATEGORY_LCD,
                'compatible_model' => 'iPhone 15',
                'bin_location' => 'Bin C-01',
                'barcode' => '8909990001112',
                'supplier_name' => 'MetroTech Parts PH',
                'cost_price' => 500,
                'markup_percent' => 10,
                'stock_quantity' => 5,
                'reorder_level' => 2,
            ])
            ->assertRedirect(route('parts.index'));

        $part = Part::query()->where('barcode', '8909990001112')->firstOrFail();
        $this->assertSame(5, $part->stock_quantity);
        $this->assertEquals(550.00, (float) $part->unit_price);

        // Opening stock created an audited manual_in movement
        $openingMovement = StockMovement::query()
            ->where('part_id', $part->id)
            ->where('type', StockMovement::TYPE_MANUAL_IN)
            ->first();
        $this->assertNotNull($openingMovement);
        $this->assertSame(0, $openingMovement->balance_before);
        $this->assertSame(5, $openingMovement->balance_after);

        // Attempt to silently overwrite stock_quantity to 99 during edit + apply manual price override
        $this->actingAs($admin)
            ->patch(route('parts.update', $part), [
                'name' => 'LCD iPhone 15 OEM',
                'category' => Part::CATEGORY_LCD,
                'cost_price' => 500,
                'markup_percent' => 10,
                'is_price_overridden' => true,
                'unit_price' => 620,
                'price_override_reason' => 'Premium OEM batch',
                'stock_quantity' => 99,
                'reorder_level' => 3,
            ])
            ->assertRedirect(route('parts.index'));

        $part->refresh();
        // Stock must remain 5 (not silently overwritten to 99!)
        $this->assertSame(5, $part->stock_quantity);
        $this->assertTrue($part->is_price_overridden);
        $this->assertEquals(620.00, (float) $part->unit_price);
        $this->assertSame('Premium OEM batch', $part->price_override_reason);

        // Price history recorded both creation and manual override
        $this->assertSame(2, PartPriceHistory::query()->where('part_id', $part->id)->count());

        // Soft-deleting (archiving) preserves historical movements & price history
        $this->actingAs($admin)
            ->delete(route('parts.destroy', $part))
            ->assertRedirect(route('parts.index'));

        $this->assertSoftDeleted('parts', ['id' => $part->id]);
        $this->assertSame($part->id, $openingMovement->fresh()->part_id);
    }

    public function test_manual_stock_changes_require_a_reason_and_cannot_be_attributed_to_a_repair(): void
    {
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();
        $part = Part::query()->where('stock_quantity', '>', 2)->firstOrFail();
        $ticket = RepairTicket::query()->firstOrFail();
        $stock = $part->stock_quantity;

        foreach (['out', 'damaged', 'returned', 'adjustment'] as $type) {
            $this->actingAs($inventory)
                ->post(route('parts.stock', $part), ['type' => $type, 'quantity' => 1, 'direction' => 'in'])
                ->assertSessionHasErrors('reason');
        }
        $this->assertSame($stock, $part->fresh()->stock_quantity);

        $this->post(route('parts.stock', $part), [
            'type' => 'returned', 'quantity' => 1, 'reason' => 'Unused part found on bench', 'repair_ticket_id' => $ticket->id,
        ])->assertSessionHasNoErrors();

        $movement = StockMovement::query()->where('part_id', $part->id)->latest('id')->firstOrFail();
        $this->assertSame($stock + 1, $part->fresh()->stock_quantity);
        $this->assertSame('Unused part found on bench', $movement->reason);
        $this->assertNull($movement->repair_ticket_id);
    }

    public function test_physical_stock_count_posts_audited_variance_movements(): void
    {
        $inventoryStaff = User::query()->where('role', 'Inventory Staff')->firstOrFail();
        $part = Part::query()->orderBy('id')->firstOrFail();
        $initialStock = $part->stock_quantity;

        $this->actingAs($inventoryStaff)
            ->post(route('parts.stock-counts.store'), [
                'category_scope' => $part->category,
                'notes' => 'Monthly cycle count',
            ])
            ->assertRedirect(route('parts.index'));

        $count = StockCount::query()->latest('id')->firstOrFail();
        $this->assertSame(StockCount::STATUS_IN_PROGRESS, $count->status);

        $item = $count->items()->where('part_id', $part->id)->firstOrFail();
        $countedQty = $initialStock + 2;

        $this->actingAs($inventoryStaff)
            ->post(route('parts.stock-counts.finalize', $count), [
                'items' => [
                    $item->id => [
                        'counted_quantity' => $countedQty,
                        'notes' => 'Found 2 extra sealed units on top shelf',
                    ],
                ],
            ])
            ->assertRedirect(route('parts.index'));

        $count->refresh();
        $part->refresh();
        $this->assertSame(StockCount::STATUS_FINALIZED, $count->status);
        $this->assertSame($countedQty, $part->stock_quantity);

        $movement = StockMovement::query()
            ->where('part_id', $part->id)
            ->where('type', StockMovement::TYPE_STOCK_COUNT)
            ->where('stock_count_id', $count->id)
            ->first();
        $this->assertNotNull($movement);
        $this->assertSame(2, $movement->quantity);
        $this->assertSame($initialStock, $movement->balance_before);
        $this->assertSame($countedQty, $movement->balance_after);
    }

    public function test_repair_part_cost_snapshot_and_damaged_part_reporting(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        $ticket = RepairTicket::query()
            ->where('technician_id', $tech->id)
            ->where('status', RepairTicket::STATUS_IN_PROGRESS)
            ->first();

        if (! $ticket) {
            $ticket = RepairTicket::query()->firstOrFail();
            $ticket->update([
                'technician_id' => $tech->id,
                'status' => RepairTicket::STATUS_IN_PROGRESS,
                'quotation_status' => 'Approved',
            ]);
            $ticket->quotations()->create([
                'version' => 1,
                'diagnosis_summary' => 'Screen replacement',
                'recommended_repair' => 'Replace LCD',
                'parts_cost' => 1500,
                'labor_cost' => 500,
                'estimated_total' => 2000,
                'approval_status' => 'Approved',
                'created_by_user_id' => $tech->id,
                'responded_at' => now(),
            ]);
        }

        $part = Part::query()->where('stock_quantity', '>=', 3)->firstOrFail();
        $startingStock = $part->stock_quantity;
        $originalCost = (float) $part->cost_price;
        $originalPrice = (float) $part->unit_price;

        // Technician attaches 1 part -> snapshots unit_cost & unit_price
        $this->actingAs($tech)
            ->post(route('repairs.parts.attach', $ticket), [
                'part_id' => $part->id,
                'quantity' => 1,
                'part_scope' => 'substitute',
                'part_reason' => 'Original supplier component discontinued.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('stock_movements', [
            'repair_ticket_id' => $ticket->id, 'part_id' => $part->id,
            'reason' => 'Substitute part', 'notes' => 'Original supplier component discontinued.',
        ]);
        $ticketPart = $ticket->partsUsed()->where('part_id', $part->id)->firstOrFail();
        $this->assertEquals($originalCost, (float) $ticketPart->unit_cost);
        $this->assertEquals($originalPrice, (float) $ticketPart->unit_price);
        $this->assertSame($startingStock - 1, $part->fresh()->stock_quantity);

        // Technician reports 1 damaged/DOA part -> deducts stock, does NOT increase billable ticket parts
        $this->actingAs($tech)
            ->post(route('repairs.parts.damaged', $ticket), [
                'part_id' => $part->id,
                'quantity' => 1,
                'reason' => 'DOA display — dead touch digitizer',
            ])
            ->assertRedirect();

        $this->assertSame($startingStock - 2, $part->fresh()->stock_quantity);
        $this->assertSame(1, $ticketPart->fresh()->quantity);

        $damagedMovement = StockMovement::query()
            ->where('part_id', $part->id)
            ->where('repair_ticket_id', $ticket->id)
            ->where('type', StockMovement::TYPE_DAMAGED)
            ->first();
        $this->assertNotNull($damagedMovement);
        $this->assertSame('DOA display — dead touch digitizer', $damagedMovement->reason);

        // Later part cost/price increase does NOT alter existing ticketPart snapshot
        $this->actingAs($admin)
            ->patch(route('parts.update', $part), [
                'name' => $part->name,
                'category' => $part->category,
                'cost_price' => $originalCost + 500,
                'markup_percent' => 20,
            ])
            ->assertRedirect();

        $ticketPart->refresh();
        $this->assertEquals($originalCost, (float) $ticketPart->unit_cost);
        $this->assertEquals($originalPrice, (float) $ticketPart->unit_price);
    }

    public function test_all_eight_inventory_reports_and_rbac_restrictions(): void
    {
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $cashier = User::query()->where('role', 'Cashier')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        $reportTabs = [
            'Inventory',
            'Low-stock parts',
            'Stock movements',
            'Parts usage per repair',
            'Best-selling parts',
            'Damaged & returned parts',
            'Inventory valuation',
            'Cost & selling prices',
        ];

        foreach ($reportTabs as $tab) {
            $this->actingAs($manager)
                ->get(route('reports.index', ['tab' => $tab]))
                ->assertOk();

            $this->actingAs($manager)
                ->get(route('reports.export', ['tab' => $tab]))
                ->assertOk();
        }

        // Cashier cannot access parts inventory or scanner
        $this->actingAs($cashier)->get(route('parts.index'))->assertForbidden();
        $this->actingAs($cashier)->postJson(route('parts.scan'), ['code' => 'P-001', 'mode' => 'lookup'])->assertForbidden();

        // Technician can lookup scan, but cannot start stock counts
        $part = Part::query()->firstOrFail();
        $this->actingAs($tech)
            ->postJson(route('parts.scan'), ['code' => $part->code, 'mode' => 'lookup'])
            ->assertOk()
            ->assertJsonPath('found', true);

        $this->actingAs($tech)
            ->post(route('parts.stock-counts.store'), ['category_scope' => 'all'])
            ->assertForbidden();
    }

    public function test_parts_list_next_page_link_keeps_the_category_filter(): void
    {
        Part::factory()
            ->count(16)
            ->sequence(fn (Sequence $sequence): array => ['code' => 'P-8'.str_pad((string) $sequence->index, 2, '0', STR_PAD_LEFT)])
            ->create(['category' => Part::CATEGORY_LCD]);

        $response = $this->actingAs($this->inventoryStaff())
            ->get(route('parts.index', ['category' => Part::CATEGORY_LCD]));

        $response->assertOk();
        $response->assertSee('rel="next"', false);
        $response->assertSee(route('parts.index', ['category' => Part::CATEGORY_LCD, 'page' => 2]));
    }

    public function test_part_movement_history_includes_movements_older_than_recent_shop_activity(): void
    {
        $inventory = $this->inventoryStaff();
        $quietPart = Part::factory()->create(['code' => 'P-901', 'stock_quantity' => 0]);
        $busyPart = Part::factory()->create(['code' => 'P-902', 'stock_quantity' => 0]);
        $this->receiveManually($quietPart, $inventory, 'Opening shelf stock', quantity: 3);
        foreach (range(1, 40) as $i) {
            $this->receiveManually($busyPart, $inventory, "Bench return {$i}");
        }

        $response = $this->actingAs($inventory)->getJson(route('parts.movements', $quietPart));

        $response->assertOk()
            ->assertJsonCount(1, 'movements')
            ->assertJsonPath('movements.0.reason', 'Opening shelf stock')
            ->assertJsonPath('movements.0.before', 0)
            ->assertJsonPath('movements.0.after', 3)
            ->assertJsonPath('has_more', false);
    }

    public function test_part_movement_history_returns_the_latest_25_and_flags_older_ones(): void
    {
        $inventory = $this->inventoryStaff();
        $part = Part::factory()->create(['code' => 'P-901', 'stock_quantity' => 0]);
        foreach (range(1, 26) as $i) {
            $this->receiveManually($part, $inventory, "Restock {$i}");
        }

        $response = $this->actingAs($inventory)->getJson(route('parts.movements', $part));

        $response->assertOk()
            ->assertJsonCount(25, 'movements')
            ->assertJsonPath('movements.0.reason', 'Restock 26')
            ->assertJsonPath('has_more', true);
    }

    public function test_cashier_cannot_view_part_movement_history(): void
    {
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $part = Part::factory()->create(['code' => 'P-901']);

        $this->actingAs($cashier)->getJson(route('parts.movements', $part))->assertForbidden();
    }

    public function test_stock_count_does_not_restore_stock_used_after_the_shelf_was_counted(): void
    {
        $inventory = $this->inventoryStaff();
        $part = Part::factory()->create(['code' => 'P-901', 'category' => Part::CATEGORY_LCD, 'stock_quantity' => 5, 'reorder_level' => 1]);
        $count = $this->startLcdStockCount($inventory);
        $itemId = $count->items()->where('part_id', $part->id)->value('id');
        $this->actingAs($inventory)->patch(route('parts.stock-counts.update', $count), [
            'items' => [$itemId => ['counted_quantity' => 5]],
        ])->assertSessionHasNoErrors();
        $this->actingAs($inventory)->post(route('parts.stock', $part), [
            'type' => 'out', 'quantity' => 1, 'reason' => 'Used for bench test',
        ])->assertSessionHasNoErrors();

        $this->actingAs($inventory)->post(route('parts.stock-counts.finalize', $count))->assertSessionHasNoErrors();

        $this->assertSame(4, $part->fresh()->stock_quantity);
        $this->assertDatabaseMissing('stock_movements', ['part_id' => $part->id, 'type' => StockMovement::TYPE_STOCK_COUNT]);
    }

    public function test_stock_count_entered_after_stock_was_used_compares_against_stock_at_that_time(): void
    {
        $inventory = $this->inventoryStaff();
        $part = Part::factory()->create(['code' => 'P-901', 'category' => Part::CATEGORY_LCD, 'stock_quantity' => 5, 'reorder_level' => 1]);
        $count = $this->startLcdStockCount($inventory);
        $itemId = $count->items()->where('part_id', $part->id)->value('id');
        $this->actingAs($inventory)->post(route('parts.stock', $part), [
            'type' => 'out', 'quantity' => 1, 'reason' => 'Used for bench test',
        ])->assertSessionHasNoErrors();

        $this->actingAs($inventory)->post(route('parts.stock-counts.finalize', $count), [
            'items' => [$itemId => ['counted_quantity' => 4]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(4, $part->fresh()->stock_quantity);
        $this->assertDatabaseMissing('stock_movements', ['part_id' => $part->id, 'type' => StockMovement::TYPE_STOCK_COUNT]);
    }

    public function test_stock_count_finalized_with_parts_left_blank_keeps_their_stock(): void
    {
        $inventory = $this->inventoryStaff();
        $part = Part::factory()->create(['code' => 'P-901', 'category' => Part::CATEGORY_LCD, 'stock_quantity' => 5, 'reorder_level' => 1]);
        $count = $this->startLcdStockCount($inventory);
        $itemId = $count->items()->where('part_id', $part->id)->value('id');

        $this->actingAs($inventory)->post(route('parts.stock-counts.finalize', $count), [
            'items' => [$itemId => ['counted_quantity' => '', 'notes' => '']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(5, $part->fresh()->stock_quantity);
        $this->assertNull($count->items()->whereKey($itemId)->value('counted_quantity'));
        $this->assertDatabaseMissing('stock_movements', ['part_id' => $part->id, 'type' => StockMovement::TYPE_STOCK_COUNT]);
    }

    public function test_low_stock_alert_is_raised_once_when_stock_first_reaches_reorder_level(): void
    {
        Event::fake([LowStockDetected::class]);
        $inventory = $this->inventoryStaff();
        $part = Part::factory()->create(['code' => 'P-901', 'stock_quantity' => 4, 'reorder_level' => 2]);

        foreach (range(1, 3) as $i) {
            $this->actingAs($inventory)->post(route('parts.stock', $part), [
                'type' => 'out', 'quantity' => 1, 'reason' => 'Shelf correction',
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(1, $part->fresh()->stock_quantity);
        Event::assertDispatchedTimes(LowStockDetected::class, 1);
    }

    public function test_low_stock_alert_is_not_raised_when_the_stock_change_rolls_back(): void
    {
        Event::fake([LowStockDetected::class]);
        $inventory = $this->inventoryStaff();
        $part = Part::factory()->create(['code' => 'P-901', 'stock_quantity' => 3, 'reorder_level' => 2]);

        try {
            DB::transaction(function () use ($part, $inventory): void {
                app(InventoryService::class)->adjustStock($part, StockMovement::TYPE_OUT, 1, $inventory, reason: 'Shelf correction');

                throw new RuntimeException('Later step failed.');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(3, $part->fresh()->stock_quantity);
        Event::assertNotDispatched(LowStockDetected::class);
    }

    public function test_parts_can_only_be_batteries_or_lcds(): void
    {
        $inventory = $this->inventoryStaff();

        $this->actingAs($inventory)->post(route('parts.store'), [
            'name' => 'Rear Camera iPhone 14',
            'category' => 'Camera',
            'code' => 'P-901',
            'cost_price' => 300,
        ])->assertSessionHasErrors('category');

        $this->assertDatabaseMissing('parts', ['code' => 'P-901']);
    }

    public function test_part_saved_without_a_supplier_has_no_supplier_on_record(): void
    {
        $inventory = $this->inventoryStaff();
        $supplierCount = Supplier::query()->count();

        $this->actingAs($inventory)->post(route('parts.store'), [
            'name' => 'Battery iPhone 14',
            'category' => Part::CATEGORY_BATTERY,
            'code' => 'P-901',
            'cost_price' => 300,
        ])->assertRedirect(route('parts.index'));

        $part = Part::query()->where('code', 'P-901')->firstOrFail();
        $this->assertNull($part->supplier_id);
        $this->assertNull($part->supplier_name);
        $this->assertSame($supplierCount, Supplier::query()->count());
    }

    public function test_part_supplier_name_reuses_the_existing_supplier_ignoring_case(): void
    {
        $inventory = $this->inventoryStaff();
        $metroTech = Supplier::query()->where('name', 'MetroTech Parts PH')->firstOrFail();
        $supplierCount = Supplier::query()->count();

        $this->actingAs($inventory)->post(route('parts.store'), [
            'name' => 'Battery iPhone 14',
            'category' => Part::CATEGORY_BATTERY,
            'code' => 'P-901',
            'supplier_name' => '  metrotech parts ph ',
            'cost_price' => 300,
        ])->assertRedirect(route('parts.index'));

        $part = Part::query()->where('code', 'P-901')->firstOrFail();
        $this->assertSame($metroTech->id, $part->supplier_id);
        $this->assertSame('MetroTech Parts PH', $part->supplier_name);
        $this->assertSame($supplierCount, Supplier::query()->count());
    }

    public function test_adding_a_supplier_whose_name_differs_only_in_case_is_rejected(): void
    {
        $inventory = $this->inventoryStaff();
        $supplierCount = Supplier::query()->count();

        $this->actingAs($inventory)
            ->post(route('suppliers.store'), ['name' => 'METROTECH PARTS PH'])
            ->assertSessionHasErrors(['name' => 'A supplier with this name already exists.']);

        $this->assertSame($supplierCount, Supplier::query()->count());
    }

    public function test_supplier_delivery_stores_the_total_from_unit_cost_and_a_readable_date(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $inventory = $this->inventoryStaff();
        $part = Part::factory()->create(['code' => 'P-901', 'stock_quantity' => 1]);

        $this->actingAs($inventory)->post(route('suppliers.purchases.store'), [
            'part_id' => $part->id,
            'supplier_name' => 'MetroTech Parts PH',
            'receipt_reference' => 'DR-5501',
            'purchase_date' => '2026-12-01',
            'quantity' => 4,
            'unit_cost' => 250.5,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('supplier_purchases', [
            'part_id' => $part->id,
            'purchase_date' => 'Dec 1, 2026',
            'quantity' => 4,
            'total_cost' => 1002.00,
        ]);
        $this->assertSame(5, $part->fresh()->stock_quantity);
    }

    public function test_supplier_delivery_dated_in_the_future_is_rejected(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $inventory = $this->inventoryStaff();
        $part = Part::factory()->create(['code' => 'P-901', 'stock_quantity' => 1]);

        $this->actingAs($inventory)->post(route('suppliers.purchases.store'), [
            'part_id' => $part->id,
            'supplier_name' => 'MetroTech Parts PH',
            'receipt_reference' => 'DR-5502',
            'purchase_date' => '2026-12-11',
            'quantity' => 4,
            'unit_cost' => 250,
        ])->assertSessionHasErrors(['purchase_date' => 'The delivery date cannot be in the future.']);

        $this->assertSame(1, $part->fresh()->stock_quantity);
        $this->assertDatabaseMissing('supplier_purchases', ['receipt_reference' => 'DR-5502']);
    }

    private function inventoryStaff(): User
    {
        return User::query()->where('email', 'inventory@irepair.com')->firstOrFail();
    }

    private function receiveManually(Part $part, User $actor, string $reason, int $quantity = 1): void
    {
        app(InventoryService::class)->adjustStock($part, StockMovement::TYPE_MANUAL_IN, $quantity, $actor, reason: $reason);
    }

    private function startLcdStockCount(User $actor): StockCount
    {
        $this->actingAs($actor)
            ->post(route('parts.stock-counts.store'), ['category_scope' => Part::CATEGORY_LCD])
            ->assertSessionHasNoErrors();

        return StockCount::query()->latest('id')->firstOrFail();
    }
}
