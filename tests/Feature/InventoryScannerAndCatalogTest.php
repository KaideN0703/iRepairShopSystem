<?php

namespace Tests\Feature;

use App\Models\Part;
use App\Models\RepairTicket;
use App\Models\User;
use App\Services\BarcodeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryScannerAndCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_seeded_inventory_only_contains_batteries_and_lcds_with_scanner_fields(): void
    {
        $parts = Part::query()->get();

        $this->assertGreaterThanOrEqual(10, $parts->count());
        $this->assertTrue($parts->every(static fn (Part $part): bool => in_array($part->category, Part::CATEGORIES, true)));
        $this->assertGreaterThan(0, $parts->where('category', Part::CATEGORY_BATTERY)->count());
        $this->assertGreaterThan(0, $parts->where('category', Part::CATEGORY_LCD)->count());
        $this->assertTrue($parts->every(static fn (Part $part): bool => ! empty($part->barcode) && ! empty($part->bin_location)));
    }

    public function test_barcode_service_generates_valid_code128_svg(): void
    {
        $svg = app(BarcodeService::class)->generateCode128Svg('8901000001028');

        $this->assertSame('8901000001028', $svg['value']);
        $this->assertNotEmpty($svg['path']);
        // 10 quiet + 11 StartB + (13 * 11) chars + 11 checksum + 13 stop + 10 quiet = 198
        $this->assertSame(198, $svg['width']);
        $this->assertSame('0 0 198 40', $svg['viewBox']);
    }

    public function test_inventory_page_filters_by_battery_and_lcd_categories_and_renders_dual_labels(): void
    {
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();

        $batteryResponse = $this->actingAs($inventory)
            ->get(route('parts.index', ['category' => Part::CATEGORY_BATTERY]))
            ->assertOk();
        $batteryParts = $batteryResponse->viewData('parts');
        $this->assertTrue($batteryParts->isNotEmpty());
        $this->assertTrue($batteryParts->every(static fn (Part $p): bool => $p->category === Part::CATEGORY_BATTERY));

        $lcdResponse = $this->actingAs($inventory)
            ->get(route('parts.index', ['category' => Part::CATEGORY_LCD]))
            ->assertOk();
        $lcdParts = $lcdResponse->viewData('parts');
        $this->assertTrue($lcdParts->isNotEmpty());
        $this->assertTrue($lcdParts->every(static fn (Part $p): bool => $p->category === Part::CATEGORY_LCD));

        $searchResponse = $this->actingAs($inventory)
            ->get(route('parts.index', ['q' => '8902000002025']))
            ->assertOk()
            ->assertSee('Code 128 barcode for 8902000002025');
        $searchParts = $searchResponse->viewData('parts');
        $this->assertCount(1, $searchParts);
        $this->assertSame('P-005', $searchParts->first()->code);
    }

    public function test_inventory_staff_can_create_and_update_battery_or_lcd_with_barcode_and_bin(): void
    {
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();

        $this->actingAs($inventory)
            ->post(route('parts.store'), [
                'name' => 'LCD iPhone 13 Pro OLED',
                'category' => Part::CATEGORY_LCD,
                'compatible_model' => 'iPhone 13 Pro (A2483)',
                'bin_location' => 'Rack L-09',
                'code' => 'P-099',
                'barcode' => '8902000009991',
                'supplier_name' => 'MetroTech Parts PH',
                'unit_price' => 4500,
                'stock_quantity' => 3,
                'reorder_level' => 2,
            ])
            ->assertRedirect(route('parts.index'));

        $created = Part::query()->where('code', 'P-099')->firstOrFail();
        $this->assertSame(Part::CATEGORY_LCD, $created->category);
        $this->assertSame('8902000009991', $created->barcode);
        $this->assertSame('iPhone 13 Pro (A2483)', $created->compatible_model);
        $this->assertSame('Rack L-09', $created->bin_location);

        // Reject invalid category outside Battery / LCD
        $this->actingAs($inventory)
            ->post(route('parts.store'), [
                'name' => 'Random SSD',
                'category' => 'Storage',
            ])
            ->assertSessionHasErrors('category');

        // Reject duplicate barcode
        $this->actingAs($inventory)
            ->post(route('parts.store'), [
                'name' => 'Battery Duplicate Barcode',
                'category' => Part::CATEGORY_BATTERY,
                'barcode' => '8902000009991',
            ])
            ->assertSessionHasErrors('barcode');
    }

    public function test_ajax_scanner_endpoint_supports_qr_and_1d_barcodes_and_updates_stock(): void
    {
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();
        $battery = Part::query()->where('code', 'P-002')->firstOrFail();
        $initialStock = $battery->stock_quantity;

        // 1. Lookup by 1D barcode
        $this->actingAs($inventory)
            ->postJson(route('parts.scan'), [
                'code' => $battery->barcode,
                'mode' => 'lookup',
            ])
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('updated', false)
            ->assertJsonPath('part.code', 'P-002')
            ->assertJsonPath('part.category', Part::CATEGORY_BATTERY);

        // 2. Stock in using QR PART: prefix
        $this->actingAs($inventory)
            ->postJson(route('parts.scan'), [
                'code' => 'PART:p-002',
                'mode' => 'in',
                'quantity' => 4,
            ])
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('updated', true)
            ->assertJsonPath('part.stock_quantity', $initialStock + 4);

        $this->assertSame($initialStock + 4, $battery->fresh()->stock_quantity);

        // 3. Stock out using barcode
        $this->actingAs($inventory)
            ->postJson(route('parts.scan'), [
                'code' => $battery->barcode,
                'mode' => 'out',
                'quantity' => 2,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
        $this->assertSame($initialStock + 4, $battery->fresh()->stock_quantity);

        $this->actingAs($inventory)
            ->postJson(route('parts.scan'), [
                'code' => $battery->barcode,
                'mode' => 'out',
                'quantity' => 2,
                'reason' => 'Shelf recount correction',
            ])
            ->assertOk()
            ->assertJsonPath('updated', true)
            ->assertJsonPath('part.stock_quantity', $initialStock + 2);

        // 4. Prevent stock out beyond available quantity
        $this->actingAs($inventory)
            ->postJson(route('parts.scan'), [
                'code' => $battery->barcode,
                'mode' => 'out',
                'quantity' => 99,
                'reason' => 'Shelf recount correction',
            ])
            ->assertStatus(422)
            ->assertJsonPath('found', true)
            ->assertJsonPath('updated', false);

        // 5. Unknown code returns 404 with scanned_code for quick add
        $this->actingAs($inventory)
            ->postJson(route('parts.scan'), [
                'code' => '8999999999999',
                'mode' => 'lookup',
            ])
            ->assertStatus(404)
            ->assertJsonPath('found', false)
            ->assertJsonPath('scanned_code', '8999999999999');
    }

    public function test_global_scan_lookup_also_resolves_1d_barcode_and_enforces_roles(): void
    {
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();

        $lcd = Part::query()->where('code', 'P-005')->firstOrFail();
        $initialStock = $lcd->stock_quantity;

        // Global /scan resolves a 1D barcode to the part but never changes stock on a blind scan
        $this->actingAs($inventory)
            ->post(route('scan.lookup'), [
                'code' => $lcd->barcode,
                'mode' => 'in',
                'qty' => 2,
            ])
            ->assertRedirect(route('parts.index', ['q' => $lcd->code]));

        $this->assertSame($initialStock, $lcd->fresh()->stock_quantity);

        // Technician and Manager can lookup via /parts/scan but cannot stock in/out
        $this->actingAs($tech)
            ->postJson(route('parts.scan'), ['code' => $lcd->barcode, 'mode' => 'lookup'])
            ->assertOk()
            ->assertJsonPath('found', true);

        $this->actingAs($tech)
            ->postJson(route('parts.scan'), ['code' => $lcd->barcode, 'mode' => 'in', 'quantity' => 1])
            ->assertForbidden();

        $this->actingAs($manager)
            ->postJson(route('parts.scan'), ['code' => $lcd->barcode, 'mode' => 'out', 'quantity' => 1])
            ->assertForbidden();

        // Cashier cannot access /parts/scan at all
        $this->actingAs($cashier)
            ->postJson(route('parts.scan'), ['code' => $lcd->barcode, 'mode' => 'lookup'])
            ->assertForbidden();
    }

    public function test_inventory_and_supplier_purchase_automatically_apply_ten_percent_markup_for_customers(): void
    {
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        // 1. Adding a Battery with supplier cost ₱500 automatically marks it up by 10% -> ₱550.00 customer price
        $this->actingAs($inventory)
            ->post(route('parts.store'), [
                'name' => 'Battery iPhone 11 Pro Max',
                'category' => Part::CATEGORY_BATTERY,
                'compatible_model' => 'iPhone 11 Pro Max',
                'bin_location' => 'Rack B-10',
                'code' => 'P-110',
                'supplier_name' => 'PEÑA Parts',
                'cost_price' => 500,
                'stock_quantity' => 2,
                'reorder_level' => 2,
            ])
            ->assertRedirect(route('parts.index'));

        $battery = Part::query()->where('code', 'P-110')->firstOrFail();
        $this->assertEquals(500.00, (float) $battery->cost_price);
        $this->assertEquals(10.00, (float) $battery->markup_percent);
        $this->assertEquals(550.00, (float) $battery->unit_price);

        // 2. Recording a supplier purchase of 5 batteries for ₱3,000 (₱600 each) restocks +5 and auto-marks up to ₱660.00
        $this->actingAs($inventory)
            ->post(route('suppliers.purchases.store'), [
                'purchase_date' => 'Nov 28, 2026',
                'receipt_reference' => 'delivery-12',
                'supplier_name' => 'PEÑA Parts',
                'part_id' => $battery->id,
                'part_name' => $battery->name,
                'quantity' => 5,
                'total_cost' => 3000,
            ])
            ->assertRedirect(route('suppliers.index', ['tab' => 'Purchase history']));

        $battery->refresh();
        $this->assertSame(7, $battery->stock_quantity);
        $this->assertEquals(600.00, (float) $battery->cost_price);
        $this->assertEquals(660.00, (float) $battery->unit_price);

        $this->actingAs($inventory)->post(route('parts.stock', $battery), [
            'type' => 'in', 'quantity' => 5, 'unit_cost' => 600,
            'supplier_name' => 'Peña Parts', 'receipt_reference' => 'DELIVERY-12',
        ])->assertSessionHasErrors('receipt_reference');
        $this->assertSame(7, $battery->fresh()->stock_quantity);

        // 3. Attaching that battery to a customer repair ticket charges the marked-up ₱660.00 customer price
        $ticket = RepairTicket::query()->firstOrFail();
        $ticket->update(['technician_id' => $tech->id, 'status' => RepairTicket::STATUS_IN_PROGRESS]);

        $this->actingAs($tech)
            ->post(route('repairs.parts.attach', $ticket), [
                'part_id' => $battery->id,
                'quantity' => 1,
            ])
            ->assertRedirect();

        $attached = $ticket->partsUsed()->where('part_id', $battery->id)->firstOrFail();
        $this->assertEquals(660.00, (float) $attached->unit_price);
    }

    public function test_parts_filter_choices_are_remembered_until_reset(): void
    {
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();

        $this->actingAs($inventory)
            ->get(route('parts.index', ['remember' => 1, 'q' => '', 'category' => Part::CATEGORY_LCD, 'status' => 'all', 'sort' => 'name']))
            ->assertOk()
            ->assertViewHas('categoryFilter', Part::CATEGORY_LCD);

        $this->actingAs($inventory)
            ->get(route('parts.index'))
            ->assertViewHas('categoryFilter', Part::CATEGORY_LCD)
            ->assertViewHas('sort', 'name');

        $this->actingAs($inventory)
            ->get(route('parts.index', ['status' => 'low']))
            ->assertViewHas('categoryFilter', 'all')
            ->assertViewHas('statusFilter', 'low');

        $this->actingAs($inventory)
            ->get(route('parts.index', ['reset' => 1]))
            ->assertViewHas('categoryFilter', 'all')
            ->assertViewHas('sort', 'code');

        $this->actingAs($inventory)
            ->get(route('parts.index'))
            ->assertViewHas('categoryFilter', 'all');
    }
}
