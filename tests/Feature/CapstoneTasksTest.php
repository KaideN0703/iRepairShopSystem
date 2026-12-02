<?php

namespace Tests\Feature;

use App\Mail\InquiryConvertedMail;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\RepairTicket;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CapstoneTasksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_manage_services_and_they_render_on_landing_page(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        $this->actingAs($tech)->get(route('services.index'))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('services.index'))
            ->assertOk()
            ->assertSee('Password / Passcode')
            ->assertSee('Broken LCD');

        $this->actingAs($admin)
            ->post(route('services.store'), [
                'name' => 'Camera Lens Replacement',
                'category' => Service::CATEGORY_REPLACE,
                'description' => 'Replace cracked rear camera glass and refocus sensor',
                'estimated_price' => '1200',
                'is_popular' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('services.index'));

        $service = Service::query()->where('name', 'Camera Lens Replacement')->firstOrFail();
        $this->assertSame(Service::CATEGORY_REPLACE, $service->category);
        $this->assertTrue($service->is_popular);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Camera Lens Replacement')
            ->assertSee('From ₱1,200');

        $this->actingAs($admin)
            ->patch(route('services.update', $service), [
                'name' => 'Rear Camera Glass Swap',
                'category' => Service::CATEGORY_REPLACE,
                'description' => 'Updated camera glass replacement',
                'estimated_price' => '950',
                'is_popular' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('services.index'));

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Rear Camera Glass Swap')
            ->assertDontSee('Camera Lens Replacement');

        $this->actingAs($admin)
            ->delete(route('services.destroy', $service))
            ->assertRedirect(route('services.index'));

        $this->assertDatabaseMissing('services', ['id' => $service->id]);
    }

    public function test_technician_sees_inquiries_in_sidebar_and_can_convert_inquiry_directly_to_repair(): void
    {
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');

        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        // Technician sees Inquiries link in staff navigation
        $this->actingAs($tech)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('inquiries.index'), false);

        // Customer submits inquiry with photo
        $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Elena Cruz',
            'email' => 'elena@example.com',
            'phone' => '09171239999',
            'device_type' => 'Phone',
            'device_brand' => 'Samsung',
            'device_model' => 'Galaxy A54',
            'issue_category' => 'LCD / Screen Problem',
            'problem_description' => 'Screen went black after dropping on concrete.',
            'attachment' => UploadedFile::fake()->image('a54-broken.jpg', 500, 400),
        ])->assertCreated();

        $inquiry = Inquiry::query()->where('customer_email', 'elena@example.com')->firstOrFail();

        // Technician opens inquiries workspace and sees Convert to Repair action
        $this->actingAs($tech)
            ->get(route('inquiries.index', ['inquiry' => $inquiry->id]))
            ->assertOk()
            ->assertSee('Elena Cruz')
            ->assertSee('Convert to Repair');

        // Technician converts inquiry directly with two devices into ONE repair reference number
        $convertResponse = $this->actingAs($tech)
            ->post(route('inquiries.convert.store', $inquiry), [
                'name' => 'Elena Cruz',
                'mobile' => '09171239999',
                'email' => 'elena@example.com',
                'address' => 'Rosary Heights II, Cotabato City',
                'devices' => [
                    [
                        'type' => 'Phone',
                        'brand_model' => 'Samsung Galaxy A54',
                        'problem_description' => 'Screen went black after dropping on concrete.',
                        'physical_condition' => 'Cracked front glass',
                    ],
                    [
                        'type' => 'Tablet',
                        'brand_model' => 'iPad 9th Gen',
                        'problem_description' => 'Charging port loose',
                    ],
                ],
            ]);

        $inquiry->refresh();
        $this->assertSame(Inquiry::STATUS_CONVERTED_TO_REPAIR, $inquiry->status);
        $this->assertNotNull($inquiry->converted_repair_id);

        $ticket = RepairTicket::query()->with(['ticketDevices.device', 'photos'])->findOrFail($inquiry->converted_repair_id);
        $convertResponse->assertRedirect(route('repairs.show', $ticket));

        $this->assertCount(2, $ticket->ticketDevices);
        $this->assertTrue($ticket->photos->isNotEmpty());
        Mail::assertSent(InquiryConvertedMail::class);
    }

    public function test_multiple_devices_share_one_reference_number_with_individual_repair_statuses(): void
    {
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();

        $response = $this->actingAs($tech)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Mark Villanueva',
            'mobile' => '0917-222-3344',
            'email' => 'mark@example.com',
            'addresses' => [
                ['label' => 'Home', 'address' => 'Poblacion I, Cotabato City'],
            ],
            'primary_address_index' => 0,
            'estimate_agreed' => '1',
            'devices' => [
                [
                    'type' => 'Phone',
                    'brand_model' => 'iPhone 13 Pro',
                    'problem_description' => 'Cracked OLED display',
                    'agreed_estimate' => '4200',
                ],
                [
                    'type' => 'Laptop',
                    'brand_model' => 'MacBook Air M1',
                    'problem_description' => 'Battery replacement needed',
                    'agreed_estimate' => '5500',
                ],
            ],
        ]);

        $ticket = RepairTicket::query()->with('ticketDevices.device')->where('ticket_number', 'RS-2042')->firstOrFail();
        $response->assertRedirect(route('repairs.create', ['registered' => 'RS-2042']));
        $this->assertCount(2, $ticket->ticketDevices);

        // Manager assigns technician
        $this->actingAs($manager)
            ->post(route('repairs.assign', $ticket), [
                'technician_id' => $tech->id,
            ])
            ->assertRedirect();

        $deviceOne = $ticket->ticketDevices[0];
        $deviceTwo = $ticket->ticketDevices[1];

        // Technician sets Device 1 -> Ready for Pickup, Device 2 -> In Progress
        $this->actingAs($tech)
            ->patch(route('repairs.devices.status', [$ticket, $deviceOne]), [
                'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
                'work_performed' => 'OLED replaced and tested',
            ])
            ->assertRedirect();

        $this->actingAs($tech)
            ->patch(route('repairs.devices.status', [$ticket, $deviceTwo]), [
                'status' => RepairTicket::STATUS_IN_PROGRESS,
                'work_performed' => 'Battery swap underway',
            ])
            ->assertRedirect();

        $deviceOne->refresh();
        $deviceTwo->refresh();
        $ticket->refresh();

        $this->assertSame(RepairTicket::STATUS_READY_FOR_PICKUP, $deviceOne->status);
        $this->assertSame(RepairTicket::STATUS_IN_PROGRESS, $deviceTwo->status);
        $this->assertSame(RepairTicket::STATUS_IN_PROGRESS, $ticket->status);

        // Customer portal shows both devices under RS-2042 with individual repair statuses
        $this->get(route('portal.track', ['ref' => 'RS-2042']))
            ->assertOk()
            ->assertSee('iPhone 13 Pro')
            ->assertSee('MacBook Air M1')
            ->assertSee(RepairTicket::STATUS_READY_FOR_PICKUP)
            ->assertSee(RepairTicket::STATUS_IN_PROGRESS);

        // Once Device 2 is also Ready for Pickup, overall ticket status moves to Ready for Pickup
        $this->actingAs($tech)
            ->patch(route('repairs.devices.status', [$ticket, $deviceTwo]), [
                'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
                'work_performed' => 'Battery replaced and calibrated',
            ])
            ->assertRedirect();

        $this->assertSame(RepairTicket::STATUS_READY_FOR_PICKUP, $ticket->fresh()->status);
    }

    public function test_standalone_gallery_is_integrated_into_customer_satisfaction_and_review_moderation(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Customer Satisfaction')
            ->assertSee('What Our Customers Say')
            ->assertDontSee('id="showcase"', false);

        $this->actingAs($admin)
            ->get(route('gallery.index'))
            ->assertRedirect(route('reviews.index'));

        $this->actingAs($manager)
            ->get(route('reviews.index'))
            ->assertOk()
            ->assertSee('Customer Satisfaction Reviews')
            ->assertDontSee('Confirm Hide');
    }

    public function test_customer_intake_and_profile_use_municipality_city_and_barangay_address(): void
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        // Intake page shows City / Municipality and Barangay fields without multi-address controls
        $this->actingAs($tech)
            ->get(route('repairs.create'))
            ->assertOk()
            ->assertSee('City / Municipality')
            ->assertSee('Barangay')
            ->assertDontSee('Add another address');

        // Submit new customer with Municipality/City and Barangay
        $this->actingAs($tech)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Jessa Navarro',
            'mobile' => '0917-444-5566',
            'email' => 'jessa@example.com',
            'municipality_city' => 'Cotabato City',
            'barangay' => 'Rosary Heights VII',
            'devices' => [
                [
                    'type' => 'Phone',
                    'brand_model' => 'Oppo Reno 10',
                    'problem_description' => 'Broken LCD screen',
                ],
            ],
        ])->assertRedirect();

        $customer = Customer::query()->where('email', 'jessa@example.com')->firstOrFail();
        $this->assertSame('Rosary Heights VII, Cotabato City', $customer->address);

        $this->actingAs($tech)
            ->get(route('customers.index', ['view_customer' => $customer->id]))
            ->assertOk()
            ->assertSee('Rosary Heights VII, Cotabato City')
            ->assertSee('City / Municipality')
            ->assertSee('Barangay')
            ->assertDontSee('Add another address');

        // Update customer address with Municipality/City and Barangay
        $this->actingAs($admin)
            ->patch(route('customers.update', $customer), [
                'name' => 'Jessa Navarro',
                'mobile' => '0917-444-5566',
                'email' => 'jessa@example.com',
                'municipality_city' => 'Datu Odin Sinsuat',
                'barangay' => 'Awang',
            ])
            ->assertRedirect();

        $this->assertSame('Awang, Datu Odin Sinsuat', $customer->fresh()->address);
    }
}
