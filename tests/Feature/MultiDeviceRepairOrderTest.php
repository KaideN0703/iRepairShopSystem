<?php

namespace Tests\Feature;

use App\Mail\RepairOrderUpdateMail;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\RepairOrderService;
use App\Services\ReportAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MultiDeviceRepairOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();
        Storage::fake('local');
    }

    public function test_intake_rolls_back_failed_device_selection_and_replays_the_same_order_once(): void
    {
        $technician = $this->staff('jun');
        $existingDevice = Device::query()->firstOrFail();
        $before = [Customer::count(), Device::count(), RepairOrder::count(), RepairTicket::count()];
        $payload = $this->intakePayload();
        $payload['devices'][1]['existing_device_id'] = $existingDevice->id;

        $this->actingAs($technician)->post(route('repairs.store'), $payload)
            ->assertSessionHasErrors();
        $this->assertSame($before, [Customer::count(), Device::count(), RepairOrder::count(), RepairTicket::count()]);

        unset($payload['devices'][1]['existing_device_id']);
        $payload['devices'][0]['photo'] = UploadedFile::fake()->image('screen.jpg');
        $payload['devices'][1]['brand_model'] = $payload['devices'][0]['brand_model'];

        $first = $this->post(route('repairs.store'), $payload)->assertSessionHasNoErrors();
        $customer = Customer::query()->where('email', $payload['email'])->sole();
        $order = $customer->repairOrders()->sole();
        $first->assertRedirect(route('repairs.create', ['registered' => $order->reference_number]));
        $this->post(route('repairs.store'), $payload)
            ->assertRedirect(route('repairs.create', ['registered' => $order->reference_number]));
        $this->assertCount(3, $order->jobs);
        $this->assertCount(3, $order->jobs->pluck('ticket_number')->unique());
        $this->assertCount(3, $order->jobs->pluck('device_id')->unique());
        $this->assertSame(1, $customer->repairOrders()->count());
        Mail::assertSent(RepairOrderUpdateMail::class, 1);

        $receipt = $this->get(route('repair-orders.receipt', $order))->assertOk()
            ->assertSee($order->reference_number)->assertSee('Cracked screen')->assertSee('Battery drains');
        $receipt->assertDontSee('SECRET-IMEI');

        $order->jobs[0]->update(['problem_description' => 'Corrected wording']);
        $this->get(route('repair-orders.receipt', $order))->assertSee('Cracked screen')->assertDontSee('Corrected wording');
        $this->getJson(route('repairs.intake-customers', ['q' => $customer->id]))
            ->assertOk()->assertJsonFragment(['id' => $customer->id]);

        $payload['intake_key'] = (string) Str::uuid();
        $payload['customer_mode'] = 'existing';
        $payload['customer_id'] = $customer->id;
        $payload['devices'] = [$payload['devices'][2]];
        $this->post(route('repairs.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(2, $customer->repairOrders()->count());
        $this->assertCount(3, $order->fresh()->jobs);
    }

    public function test_verified_tracking_scopes_decisions_photos_and_reviews_to_the_selected_device(): void
    {
        [$order, $phone, $tablet, $laptop] = $this->registerOrder();
        $technician = $this->staff('jun');
        $otherOrder = $this->registerOrder('other-order@example.com')[0];
        $photo = $phone->photos()->sole();

        $this->actingAs($technician)->post(route('repairs.quotations.store', $phone), [
            'identified_problem' => 'Damaged glass',
            'recommended_repair' => 'Replace screen',
            'labor_cost' => '450.00',
        ])->assertSessionHasNoErrors();
        $this->post(route('repairs.quotations.store', $tablet), [
            'identified_problem' => 'Battery fault',
            'recommended_repair' => 'Replace battery',
            'labor_cost' => '300.25',
        ])->assertSessionHasNoErrors();

        auth()->logout();
        $this->get(route('repairs.photos.view', $photo))->assertForbidden();
        $this->get(route('portal.track', ['ref' => $order->reference_number]))
            ->assertOk()
            ->assertSee('Cracked screen')
            ->assertDontSee('@if')
            ->assertDontSee('@endif')
            ->assertDontSee('Last four digits');

        $this->get(route('portal.track', ['ref' => $order->reference_number, 'device' => $otherOrder->jobs->first()->id]))
            ->assertNotFound();
        $this->get(route('portal.track', ['ref' => $phone->ticket_number]))->assertDontSee('Cracked screen');
        $this->get(route('repairs.photos.view', $photo))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('portal.track', ['ref' => $order->reference_number, 'device' => $tablet->id]))
            ->assertOk()->assertSee('Battery fault')->assertDontSee('Repair timeline')->assertDontSee('SECRET-IMEI');

        $this->post(route('portal.quotations.decision', $phone->fresh()->latestQuotation), [
            'ref' => $order->reference_number, 'decision' => 'Approved',
        ])->assertSessionHasNoErrors();
        $this->post(route('portal.quotations.decision', $tablet->fresh()->latestQuotation), [
            'ref' => $order->reference_number, 'decision' => 'Declined',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Customer Portal', $phone->fresh()->latestQuotation->decision_method);
        $this->assertSame(RepairTicket::STATUS_ESTIMATE_DECLINED, $tablet->fresh()->status);
        $this->assertSame(RepairTicket::STATUS_RECEIVED, $laptop->fresh()->status);
        $this->assertSame(45000, app(RepairOrderService::class)->summary($order->fresh())['approved']);

        $this->post(route('portal.reviews.store'), [
            'ref' => $order->reference_number, 'device' => $tablet->id, 'rating' => 4,
        ])->assertSessionHasErrors('rating');
    }

    public function test_receipts_carry_accessories_counter_cash_and_shop_details(): void
    {
        [$order, $phone, $tablet] = $this->registerOrder(approved: true);
        foreach ([$phone, $tablet] as $job) {
            $this->actingAs($this->staff('lea'))->post(route('repairs.assign', $job), ['technician_id' => $this->staff('jun')->id]);
            $this->completeDevice($job, $this->staff('jun'));
        }
        $cashier = $this->staff('cashier');

        $this->actingAs($this->staff('admin'))->get(route('repair-orders.receipt', $order))
            ->assertOk()->assertSee('Accessories left: Charger, black case')->assertSee('0976 066 6634');

        $this->actingAs($cashier)->post(route('repair-orders.pay', $order), [
            'devices' => [$phone->id, $tablet->id], 'payment_method' => 'Cash', 'amount_received' => '1500.00',
        ])->assertSessionHasNoErrors();
        $payment = $order->payments()->sole();
        Mail::assertSent(RepairOrderUpdateMail::class, function (RepairOrderUpdateMail $mail) use ($payment): bool {
            if ($mail->heading !== 'Payment received') {
                return false;
            }
            foreach (['Multi Device Owner', $payment->created_at->format('M j, Y g:i a'), 'Cash', '₱1,500.00', '₱500.00'] as $value) {
                $mail->assertSeeInHtml($value)->assertSeeInText($value);
            }

            return true;
        });
        $this->get(route('repair-orders.payment-receipt', [$order, $payment]))
            ->assertOk()->assertSee('Customer Multi Device Owner')->assertSee('Cashier '.$cashier->name)->assertSee('0976 066 6634');
        $this->get(route('invoices.show', $phone->fresh()->invoice))
            ->assertOk()->assertSee('for all devices on '.$payment->receiptNumber())->assertSee('1,500.00')->assertSee('500.00')
            ->assertSee('value="Charger, black case"', false);

        $this->post(route('repair-orders.release', $order), [
            'devices' => [$phone->id], 'recipient' => 'Verified owner', 'identity_confirmed' => '1',
            'returned_accessories' => [$phone->id => 'Charger only'],
        ])->assertSessionHasNoErrors();
        $this->get(route('repair-orders.release-receipt', [$order, $order->releases()->sole()]))
            ->assertOk()->assertSee('Accessories returned: Charger only')->assertSee('Recipient signature');
    }

    public function test_an_electronic_reference_cannot_pay_twice(): void
    {
        [$order, $phone, $tablet] = $this->registerOrder(approved: true);
        foreach ([$phone, $tablet] as $job) {
            $this->actingAs($this->staff('lea'))->post(route('repairs.assign', $job), ['technician_id' => $this->staff('jun')->id]);
            $this->completeDevice($job, $this->staff('jun'));
        }
        $gcash = ['payment_method' => 'GCash', 'amount_received' => '500.00', 'payment_verified' => '1'];
        $this->actingAs($this->staff('cashier'))->post(route('repair-orders.pay', $order), [
            ...$gcash, 'devices' => [$phone->id], 'payment_reference' => 'GC 100-200',
        ])->assertSessionHasNoErrors();

        $this->post(route('repair-orders.pay', $order), [...$gcash, 'devices' => [$tablet->id], 'payment_reference' => 'gc100200'])
            ->assertSessionHasErrors('payment_reference');
        $this->post(route('invoices.pay', $tablet->fresh()->invoice), [...$gcash, 'payment_method' => 'Bank transfer', 'payment_reference' => 'GC100200'])
            ->assertSessionHasErrors('payment_reference');

        $this->assertSame(1, $order->payments()->count());
        $this->assertFalse($tablet->fresh()->invoice->isPaid());

        $this->post(route('invoices.pay', $tablet->fresh()->invoice), [...$gcash, 'payment_reference' => 'GC100201'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($tablet->fresh()->invoice->isPaid());
    }

    public function test_payment_allocations_and_partial_handover_are_atomic_and_keep_siblings_independent(): void
    {
        [$order, $phone, $tablet, $laptop] = $this->registerOrder(approved: true);
        $technician = $this->staff('jun');
        $manager = $this->staff('lea');
        $cashier = $this->staff('cashier');
        $otherTechnician = User::factory()->create(['role' => 'Technician', 'is_active' => true]);

        $this->actingAs($technician)->post(route('repairs.claim', $phone))->assertSessionHasNoErrors();
        $this->actingAs($otherTechnician)->post(route('repairs.claim', $phone))->assertSessionHasErrors('technician_id');
        $this->actingAs($manager)->post(route('repairs.assign', $tablet), ['technician_id' => $otherTechnician->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($technician->id, $phone->fresh()->technician_id);
        $this->assertSame($otherTechnician->id, $tablet->fresh()->technician_id);

        $this->completeDevice($phone, $technician);
        $this->assertSame('Partially Ready', app(RepairOrderService::class)->summary($order->fresh())['status']);

        $paymentData = ['devices' => [$phone->id], 'payment_method' => 'Cash', 'amount_received' => '600.00'];
        $this->actingAs($technician)->post(route('repair-orders.pay', $order), $paymentData)->assertForbidden();
        $this->actingAs($cashier)->get(route('invoices.index', ['q' => $order->reference_number]))
            ->assertOk()->assertSee(route('repair-orders.show', $order))->assertSee('View order');
        $this->get(route('dashboard', ['pickup' => 'unpaid', 'q' => $order->reference_number]))
            ->assertOk()->assertSee('Pickup &amp; payment queue', false)
            ->assertSee('Pixel 8')->assertSee('Collect Payment')->assertDontSee('Paperwhite');
        $this->get(route('repair-orders.show', $order))->assertOk()->assertSee('Confirm payment')
            ->assertSee('Approved ₱'.number_format((float) $phone->fresh()->approvedQuotation->estimated_total, 2))
            ->assertDontSee('Approved ₱0.00');

        $releaseData = ['devices' => [$phone->id], 'recipient' => 'Verified owner', 'identity_confirmed' => '1'];
        $this->post(route('repair-orders.release', $order), $releaseData)->assertSessionHasErrors('release');
        $this->post(route('repair-orders.pay', $order), [...$paymentData, 'devices' => [$phone->id, $tablet->id]])
            ->assertSessionHasErrors();
        $this->assertSame(0, $order->payments()->count());

        $this->travel(8)->days();
        $this->post(route('repair-orders.pay', $order), [...$paymentData, 'payment_method' => 'GCash'])
            ->assertSessionHasErrors(['payment_reference', 'payment_verified']);
        $this->post(route('repair-orders.pay', $order), [
            ...$paymentData, 'payment_method' => 'GCash', 'payment_reference' => 'TEST-GC-1', 'payment_verified' => '1',
        ])->assertSessionHasErrors('amount_received');
        $this->assertSame(0, $order->payments()->count());
        $this->post(route('repair-orders.pay', $order), $paymentData)->assertSessionHasNoErrors();
        $this->get(route('dashboard', ['pickup' => 'paid', 'q' => $phone->invoice->invoice_number]))
            ->assertOk()->assertSee('Completed')->assertSee('Release Device')->assertDontSee('Collect Payment')
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics["Today's Collections"][0] === '₱500.00');
        $paidProgress = collect($phone->fresh()->workspaceProgress());
        $this->assertSame('Completed', $paidProgress->firstWhere('state', 'current')['label']);
        $this->assertSame('unrecorded', $paidProgress->firstWhere('label', 'Released')['state']);
        $this->assertSame('unrecorded', $paidProgress->firstWhere('label', 'Testing')['state']);
        $this->assertSame('unrecorded', collect($tablet->fresh()->workspaceProgress())->firstWhere('label', 'Completed')['state']);
        $payment = $order->payments()->sole();
        $this->assertSame(100.0, (float) $payment->change_given);
        $this->assertSame($phone->id, $payment->invoices()->sole()->repair_ticket_id);
        $this->post(route('repair-orders.pay', $order), $paymentData)->assertSessionHasErrors();
        $this->get(route('repair-orders.payment-receipt', [$order, $payment]))->assertOk()->assertSee('500.00')->assertDontSee('Paperwhite');

        $this->post(route('repair-orders.release', $order), $releaseData)->assertSessionHasNoErrors();
        $releasedProgress = collect($phone->fresh()->workspaceProgress());
        $this->assertSame('Released', $releasedProgress->firstWhere('state', 'current')['label']);
        $this->assertSame('recorded', $releasedProgress->firstWhere('label', 'Completed')['state']);
        $release = $order->releases()->sole();
        $this->assertSame($phone->id, $release->jobs()->sole()->id);
        $this->assertNotNull($phone->fresh()->warranty);
        $this->get(route('repair-orders.release-receipt', [$order, $release]))
            ->assertOk()->assertSee('Verified owner')->assertSee('7 days from release')->assertDontSee('Paperwhite');
        $this->get(route('dashboard', ['pickup' => 'released', 'when' => 'today', 'q' => $order->reference_number]))
            ->assertOk()->assertSee('View receipt')->assertSee($release->acknowledgmentNumber())
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics['Released Today'][0] === 1);
        $this->post(route('repair-orders.release', $order), $releaseData)->assertSessionHasErrors('release');
        $this->assertSame('Partially Released', app(RepairOrderService::class)->summary($order->fresh())['status']);
        $this->verifyRepairTracking($phone);
        $this->post(route('portal.reviews.store'), [
            'ref' => $order->reference_number, 'device' => $phone->id, 'rating' => 5,
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($phone->fresh()->review);
        $this->assertNull($tablet->fresh()->review);

        $this->completeDevice($tablet, $otherTechnician);
        $this->actingAs($manager)->post(route('repairs.assign', $laptop), ['technician_id' => $technician->id])->assertSessionHasNoErrors();
        $this->completeDevice($laptop, $technician);
        $this->actingAs($cashier)->post(route('repair-orders.pay', $order), [
            ...$paymentData, 'devices' => [$tablet->id, $laptop->id], 'amount_received' => '1000.00',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, $order->payments()->first()->invoices()->count());

        $this->post(route('repair-orders.release', $order), [
            ...$releaseData, 'devices' => [$tablet->id, $laptop->id],
        ])->assertSessionHasNoErrors();
        $summary = app(RepairOrderService::class)->summary($order->fresh());
        $this->assertSame('Completed', $summary['status']);
        $this->assertSame(150000, $summary['paid']);
        $this->assertSame(0, $summary['balance']);
        $this->assertSame(0, StockMovement::query()->whereIn('repair_ticket_id', [$phone->id, $tablet->id, $laptop->id])->count());
    }

    public function test_stock_retries_use_one_movement_and_cancelled_devices_stay_open_until_returned(): void
    {
        $reportBefore = collect(app(ReportAnalyticsService::class)->buildReportTab('Repairs')['tiles'])->pluck('n', 'label');
        [$order, $phone, $tablet, $laptop] = $this->registerOrder(approved: true);
        $technician = $this->staff('jun');
        $manager = $this->staff('lea');
        $this->actingAs($technician)->post(route('repairs.claim', $phone))->assertSessionHasNoErrors();
        $this->patch(route('repairs.status', $phone), ['status' => RepairTicket::STATUS_IN_PROGRESS])->assertSessionHasNoErrors();
        $part = Part::query()->where('stock_quantity', '>=', 2)->firstOrFail();
        $quantityBefore = $part->stock_quantity;
        $stock = ['part_id' => $part->id, 'quantity' => 1, 'operation_key' => (string) Str::uuid()];
        for ($retry = 0; $retry < 2; $retry++) {
            $this->post(route('repairs.parts.attach', $phone), $stock)->assertSessionHasNoErrors();
        }
        $this->assertSame($quantityBefore - 1, $part->fresh()->stock_quantity);
        $this->assertSame(1, $phone->partsUsed()->sole()->quantity);
        $this->assertSame(1, StockMovement::query()->where('repair_ticket_id', $phone->id)->where('type', 'used')->count());

        $this->delete(route('repairs.parts.remove', [$phone, $phone->partsUsed()->sole()]))->assertSessionHasNoErrors();
        $this->assertSame($quantityBefore, $part->fresh()->stock_quantity);

        foreach ([$phone, $tablet, $laptop] as $job) {
            $this->actingAs($manager)->post(route('repairs.cancel', $job), ['reason' => 'Customer will collect device'])->assertSessionHasNoErrors();
        }
        $this->assertSame('Available for return', app(RepairOrderService::class)->summary($order->fresh())['status']);
        $this->actingAs($this->staff('cashier'))->post(route('repair-orders.release', $order), [
            'devices' => [$phone->id, $tablet->id, $laptop->id], 'recipient' => 'Verified owner', 'identity_confirmed' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Cancelled', app(RepairOrderService::class)->summary($order->fresh())['status']);
        $this->assertSame(RepairTicket::STATUS_CANCELLED, $phone->fresh()->status);
        $this->assertNotNull($phone->fresh()->released_at);
        $this->assertNull($phone->fresh()->warranty);

        $report = app(ReportAnalyticsService::class)->buildReportTab('Repairs');
        $this->assertContains(['n' => $reportBefore['Repair orders received'] + 1, 'label' => 'Repair orders received'], $report['tiles']);
        $this->assertContains(['n' => $reportBefore['Devices received'] + 3, 'label' => 'Devices received'], $report['tiles']);
    }

    private function completeDevice(RepairTicket $job, User $technician): void
    {
        $this->actingAs($technician)->patch(route('repairs.status', $job), [
            'status' => RepairTicket::STATUS_IN_PROGRESS,
        ])->assertSessionHasNoErrors();

        $completion = ['status' => RepairTicket::STATUS_READY_FOR_PICKUP, 'work_performed' => 'Repair completed and tested'];
        $this->patch(route('repairs.status', $job), $completion)->assertSessionHasErrors('quality_checked');
        $this->patch(route('repairs.status', $job), [...$completion, 'quality_checked' => '1'])->assertSessionHasNoErrors();
    }

    /** @return array{RepairOrder, RepairTicket, RepairTicket, RepairTicket} */
    private function registerOrder(string $email = 'multidevice@example.com', bool $approved = false): array
    {
        $payload = $this->intakePayload($email);
        $payload['devices'][0]['photo'] = UploadedFile::fake()->image('screen.jpg');
        if ($approved) {
            foreach ($payload['devices'] as &$device) {
                $device['estimate_agreed'] = '1';
                $device['agreed_estimate'] = '500.00';
            }
            unset($device);
        }
        $this->actingAs($this->staff('jun'))->post(route('repairs.store'), $payload)->assertSessionHasNoErrors();
        $order = Customer::query()->where('email', $email)->sole()->repairOrders()->sole();

        return [$order, ...$order->jobs()->get()->all()];
    }

    /** @return array<string, mixed> */
    private function intakePayload(string $email = 'multidevice@example.com'): array
    {
        return [
            'intake_key' => (string) Str::uuid(),
            'customer_mode' => 'new',
            'name' => 'Multi Device Owner',
            'email' => $email,
            'mobile' => $email === 'other-order@example.com' ? '09170004567' : '09170006789',
            'address' => 'Cotabato City',
            'devices' => [
                ['type' => 'Phone', 'brand_model' => 'Pixel 8', 'problem_description' => 'Cracked screen', 'serial_imei' => 'SECRET-IMEI', 'accessories' => 'Charger, black case'],
                ['type' => 'Tablet', 'brand_model' => 'Paperwhite', 'problem_description' => 'Battery drains'],
                ['type' => 'Laptop', 'brand_model' => 'ThinkPad', 'problem_description' => 'Loose port'],
            ],
        ];
    }

    private function staff(string $name): User
    {
        return User::query()->where('email', $name.'@irepair.com')->sole();
    }
}
