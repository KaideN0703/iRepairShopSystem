<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerTrackingTimelineTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('legacyReferences')]
    public function test_legacy_reference_requires_phone_confirmation_before_exposing_repair_details(bool $migrated): void
    {
        $ticket = RepairTicket::factory()->create(['problem_description' => 'Private fault description']);
        if ($migrated) {
            $order = RepairOrder::query()->create([
                'customer_id' => $ticket->customer_id,
                'reference_number' => $ticket->ticket_number,
            ]);
            DB::table('repair_tickets')->where('id', $ticket->id)->update(['repair_order_id' => $order->id]);
        }
        $route = route('portal.track', ['ref' => $ticket->ticket_number]);

        $oldAccessKey = 'repair_access_'.hash('sha256', $ticket->ticket_number.':'.$ticket->customer_id.':'.$ticket->customer->mobile);
        $this->withSession([$oldAccessKey => now()->addHour()->timestamp])->get($route)
            ->assertOk()
            ->assertSee('Confirm your repair')
            ->assertDontSee('Private fault description');
        $this->post(route('portal.messages.store'), ['ref' => $ticket->ticket_number, 'body' => 'Unverified message'])
            ->assertSessionHas('portal_error');
        $this->assertDatabaseMissing('customer_messages', ['body' => 'Unverified message']);
        $this->post(route('portal.access.verify'), ['ref' => $ticket->ticket_number, 'phone' => '0000'])
            ->assertSessionHasErrors('phone');
        $this->get($route)->assertDontSee('Private fault description');
        $this->post(route('portal.access.verify'), ['ref' => $ticket->ticket_number, 'phone' => $ticket->customer->mobile])
            ->assertRedirect($route);
        $this->get($route)->assertSee('Private fault description');
    }

    public function test_estimated_completion_is_hidden_once_the_device_will_not_be_repaired(): void
    {
        $ticket = RepairTicket::factory()->create([
            'status' => RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
            'due_date' => now()->addDays(2),
        ]);
        $this->verifyRepairTracking($ticket);
        $route = route('portal.track', ['ref' => $ticket->trackingReference()]);

        $this->get($route)->assertSee('Estimated completion');

        $ticket->update(['status' => RepairTicket::STATUS_ESTIMATE_DECLINED]);

        $this->get($route)->assertOk()->assertDontSee('Estimated completion');
    }

    public static function legacyReferences(): array
    {
        return ['standalone ticket' => [false], 'migrated order' => [true]];
    }

    #[DataProvider('trackingStages')]
    public function test_tracking_displays_the_device_stage_and_recorded_dates(string $status, string $label, bool $paid, bool $released): void
    {
        $ticket = RepairTicket::factory()->create([
            'status' => $status,
            'quotation_status' => 'Approved',
            'approved_amount' => 1200,
            'released_at' => $released ? now() : null,
        ]);
        $log = $ticket->logs()->create(['new_status' => $status, 'actor_name' => 'Staff', 'event_text' => 'Private repair log']);
        if ($paid) {
            $ticket->invoice()->create([
                'customer_id' => $ticket->customer_id, 'invoice_number' => 'TEST-RECEIPT',
                'total_due' => 1200, 'payment_status' => 'Paid', 'paid_at' => now(),
            ]);
        }

        $this->verifyRepairTracking($ticket);
        $page = $this->get(route('portal.track', ['ref' => $ticket->ticket_number]))->assertOk();
        $page->assertViewHas('tracking', fn (array $tracking): bool => $tracking['current']['label'] === $label)
            ->assertSee('aria-current="step"', false)
            ->assertSee($log->created_at->toAtomString())
            ->assertDontSee('Private repair log')
            ->assertDontSee('role="progressbar"', false);
        if ($released) {
            $page->assertSee('TEST-RECEIPT');
        } else {
            $page->assertDontSee('TEST-RECEIPT');
        }
    }

    public static function trackingStages(): array
    {
        return [
            ['Received', 'Received', false, false],
            ['Diagnosing', 'Diagnosing', false, false],
            ['Waiting for parts', 'Waiting for Parts', false, false],
            ['In Progress', 'Under Repair', false, false],
            ['Testing', 'Testing', false, false],
            ['Ready for Pickup', 'Ready for Pickup', false, false],
            ['Ready for Pickup', 'Completed', true, false],
            ['Released', 'Released', true, true],
        ];
    }

    public function test_waiting_for_parts_preserves_the_recorded_start_of_repair(): void
    {
        $ticket = RepairTicket::factory()->create(['status' => RepairTicket::STATUS_AWAITING_PARTS]);
        $started = now()->subHour()->startOfSecond();
        $this->travelTo($started);
        $ticket->logs()->create(['new_status' => RepairTicket::STATUS_IN_PROGRESS, 'actor_name' => 'Staff', 'event_text' => 'Repair started']);
        $this->travelBack();
        $ticket->logs()->create(['new_status' => RepairTicket::STATUS_AWAITING_PARTS, 'actor_name' => 'Staff', 'event_text' => 'Waiting for a part']);

        $this->verifyRepairTracking($ticket);
        $this->get(route('portal.track', ['ref' => $ticket->ticket_number]))
            ->assertOk()
            ->assertViewHas('tracking', function (array $tracking) use ($started): bool {
                $repair = collect($tracking['steps'])->firstWhere('label', 'Under Repair');

                return $tracking['current']['label'] === 'Waiting for Parts'
                    && $repair['state'] === 'complete' && $repair['date']->equalTo($started);
            });
    }

    public function test_device_selection_uses_its_own_history_and_keeps_payment_at_order_level(): void
    {
        $customer = Customer::factory()->create();
        $order = RepairOrder::begin($customer);
        $phone = RepairTicket::factory()->for($customer)->for($order)->create([
            'status' => 'Ready for Pickup', 'quality_checked_at' => now(), 'quotation_status' => 'Approved', 'approved_amount' => 800,
        ]);
        $tablet = RepairTicket::factory()->for($customer)->for($order)->create([
            'status' => 'Waiting for parts', 'quotation_status' => 'Approved', 'approved_amount' => 450,
        ]);
        $stranger = RepairTicket::factory()->create();

        $this->get(route('portal.track', ['ref' => $order->reference_number, 'device' => $tablet->id]))
            ->assertOk()
            ->assertViewHas('tracking', fn (array $tracking): bool => $tracking['current']['label'] === 'Waiting for Parts')
            ->assertViewHas('payment', fn (array $payment): bool => $payment['approved'] === 125000 && $payment['due'] === 80000);
        $this->get(route('portal.track', ['ref' => $order->reference_number, 'device' => $phone->id]))
            ->assertOk()->assertViewHas('tracking', fn (array $tracking): bool => ! in_array('Waiting for Parts', array_column($tracking['steps'], 'label')));
        $this->get(route('portal.track', ['ref' => $order->reference_number, 'device' => $stranger->id]))->assertNotFound();
    }
}
