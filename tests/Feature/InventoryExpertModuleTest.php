<?php

namespace Tests\Feature;

use App\Models\Part;
use App\Models\PartPriceHistory;
use App\Models\RepairTicket;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
                'name' => 'Charging Port USB-C iPhone 15',
                'category' => Part::CATEGORY_CHARGING_PORT,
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
                'name' => 'Charging Port USB-C iPhone 15 OEM',
                'category' => Part::CATEGORY_CHARGING_PORT,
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

        // Technician can lookup scan, but cannot mutate stock or start stock counts
        $part = Part::query()->firstOrFail();
        $this->actingAs($tech)
            ->postJson(route('parts.scan'), ['code' => $part->code, 'mode' => 'lookup'])
            ->assertOk()
            ->assertJsonPath('found', true);

        $this->actingAs($tech)
            ->postJson(route('parts.scan'), ['code' => $part->code, 'mode' => 'manual_in', 'quantity' => 1])
            ->assertForbidden();

        $this->actingAs($tech)
            ->post(route('parts.stock-counts.store'), ['category_scope' => 'all'])
            ->assertForbidden();
    }
}
