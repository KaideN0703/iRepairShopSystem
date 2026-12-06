<?php

namespace Tests\Feature;

use App\Models\RepairTicket;
use App\Models\ShopSetting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HostedDataUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_preserves_legacy_estimate_prices_and_current_estimates(): void
    {
        Schema::table('repair_quotations', fn (Blueprint $table) => $table->json('quoted_parts')->nullable());
        $ticket = RepairTicket::factory()->create();
        $legacyParts = [[
            'part_id' => 1,
            'code' => 'PART-001',
            'name' => 'Replacement battery',
            'quantity' => 2,
            'unit_price_cents' => 12550,
            'line_total_cents' => 25100,
        ]];
        $legacy = $ticket->quotations()->create(['version' => 1, 'parts_cost' => 251, 'estimated_total' => 251]);
        $current = $ticket->quotations()->create(['version' => 2, 'estimated_parts' => [['part_id' => 2]]]);
        DB::table('repair_quotations')->whereIn('id', [$legacy->id, $current->id])
            ->update(['quoted_parts' => json_encode($legacyParts, JSON_THROW_ON_ERROR)]);

        $migration = require database_path('migrations/2026_12_06_101213_backfill_legacy_quotation_parts.php');
        $migration->up();
        $migration->up();

        $this->assertEquals([[
            'part_id' => 1, 'code' => 'PART-001', 'name' => 'Replacement battery',
            'quantity' => 2, 'unit_price' => 125.50, 'subtotal' => 251,
        ]], $legacy->refresh()->estimated_parts);
        $this->assertSame('251.00', $legacy->estimated_total);
        $this->assertSame([['part_id' => 2]], $current->refresh()->estimated_parts);
    }

    public function test_warranty_policy_upgrade_leaves_issued_warranties_intact(): void
    {
        ShopSetting::setValue('warranty_days', '90');
        $ticket = RepairTicket::factory()->create();
        $warranty = $ticket->warranty()->create([
            'customer_id' => $ticket->customer_id,
            'parts_covered' => 'Repair labor',
            'duration_days' => 90,
            'starts_at' => '2026-12-01',
            'expires_at' => '2027-03-01',
        ]);

        $migration = require database_path('migrations/2026_12_06_101214_apply_one_week_warranty_policy.php');
        $migration->up();

        $this->assertSame('7', ShopSetting::getValue('warranty_days'));
        $this->assertSame(90, $warranty->refresh()->durationDays());
        $this->assertSame('2027-03-01', $warranty->expires_at->toDateString());
    }
}
