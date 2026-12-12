<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        foreach (range(1, 35) as $number) {
            AuditLog::query()->create([
                'category' => 'user',
                'actor_name' => 'Counter',
                'action_text' => sprintf('Alpha entry %02d', $number),
            ]);
        }
        AuditLog::query()->create(['category' => 'user', 'actor_name' => 'Counter', 'action_text' => 'Beta entry']);
    }

    public function test_search_filters_entries_and_shows_thirty_per_page(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $response = $this->actingAs($admin)
            ->get(route('audit.index', ['tab' => 'User activity', 'q' => 'Alpha']))
            ->assertOk()
            ->assertSee('Alpha entry 35')
            ->assertSee('Alpha entry 06')
            ->assertDontSee('Alpha entry 05')
            ->assertDontSee('Beta entry');

        $this->assertSame(35, $response->viewData('totalRows'));
    }

    public function test_export_contains_every_matching_entry_and_is_logged(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $csv = $this->actingAs($admin)
            ->get(route('audit.export', ['tab' => 'User activity', 'q' => 'Alpha']))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->streamedContent();

        $this->assertSame(36, substr_count($csv, "\n") + 1);
        $this->assertStringContainsString('Alpha entry 01', $csv);
        $this->assertStringNotContainsString('Beta entry', $csv);
        $this->assertDatabaseHas('audit_logs', ['category' => 'system', 'action_text' => 'Exported User activity audit log CSV (35 rows, filter: Alpha).']);
    }

    public function test_staff_without_audit_access_cannot_export(): void
    {
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();

        $this->actingAs($cashier)->get(route('audit.export'))->assertForbidden();
    }
}
