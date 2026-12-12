<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\RepairTicket;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceHistoryListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_history_searches_released_paid_invoices_by_customer_name(): void
    {
        $this->releasedPaidInvoice('INV-HIST-1', 'Marites Dalisay', now());
        $this->releasedPaidInvoice('INV-HIST-2', 'Rogelio Bautista', now());
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();

        $this->actingAs($cashier)
            ->get(route('invoices.index', ['tab' => 'history', 'q' => 'Marites']))
            ->assertOk()
            ->assertSee('INV-HIST-1')
            ->assertDontSee('INV-HIST-2');
    }

    public function test_history_pages_through_25_invoices_and_today_filter_skips_older_payments(): void
    {
        foreach (range(1, 26) as $number) {
            $this->releasedPaidInvoice(sprintf('INV-PAGE-%02d', $number), 'Paging Customer', now()->subDays(3));
        }
        $this->releasedPaidInvoice('INV-TODAY', 'Paging Customer', now());
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();

        $this->actingAs($cashier)
            ->get(route('invoices.index', ['tab' => 'history', 'q' => 'Paging']))
            ->assertOk()
            ->assertSee('INV-TODAY')
            ->assertSee('INV-PAGE-03')
            ->assertDontSee('INV-PAGE-02');

        $this->actingAs($cashier)
            ->get(route('invoices.index', ['tab' => 'history', 'when' => 'today', 'q' => 'Paging']))
            ->assertOk()
            ->assertSee('INV-TODAY')
            ->assertDontSee('INV-PAGE-26');
    }

    private function releasedPaidInvoice(string $number, string $customerName, \DateTimeInterface $paidAt): Invoice
    {
        $ticket = RepairTicket::factory()->create(['status' => RepairTicket::STATUS_RELEASED, 'released_at' => $paidAt]);
        $ticket->customer->update(['name' => $customerName]);

        return Invoice::query()->create([
            'invoice_number' => $number,
            'repair_ticket_id' => $ticket->id,
            'customer_id' => $ticket->customer_id,
            'payment_status' => 'Paid',
            'payment_method' => 'Cash',
            'total_due' => 1500,
            'amount_received' => 1500,
            'paid_at' => $paidAt,
        ]);
    }
}
