<?php

namespace Tests\Feature;

use App\Mail\InquiryConvertedMail;
use App\Mail\InquiryOtpMail;
use App\Mail\InquiryReplyMail;
use App\Mail\InquirySubmittedMail;
use App\Models\Inquiry;
use App\Models\InquiryMessageAttachment;
use App\Models\RepairTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InquiryManagementSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_end_to_end_customer_inquiry_staff_reply_follow_up_and_repair_conversion(): void
    {
        Mail::fake();
        Storage::fake('local');

        $initialTicketCount = RepairTicket::query()->count();

        // 1. Customer submits inquiry from landing page with optional device photo
        $photo = UploadedFile::fake()->image('samsung-a15-lcd.jpg', 640, 480);

        $submitResponse = $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Maria Santos',
            'email' => 'maria@email.com',
            'phone' => '09171234567',
            'device_brand' => 'Samsung',
            'device_model' => 'A15',
            'issue_category' => 'Replace',
            'problem_description' => 'My phone accidentally fell, and now the screen is completely black.',
            'attachment' => $photo,
        ]);

        $submitResponse->assertCreated()
            ->assertJsonPath('status', Inquiry::STATUS_NEW);

        // Business rule: Submitting an inquiry must NOT create a RepairTicket
        $this->assertSame($initialTicketCount, RepairTicket::query()->count());

        $inquiry = Inquiry::query()->where('customer_email', 'maria@email.com')->firstOrFail();
        $this->assertStringStartsWith('INQ-', $inquiry->reference_number);
        $this->assertNull($inquiry->converted_repair_id);

        $conversationUrl = (string) $submitResponse->json('conversation_url');
        $this->assertNotEmpty($conversationUrl);

        Mail::assertSent(InquirySubmittedMail::class, static function (InquirySubmittedMail $mail) use ($inquiry): bool {
            return $mail->hasTo('maria@email.com') && $mail->inquiry->id === $inquiry->id;
        });

        // 2. Customer opens secure conversation link without logging in
        $conversation = $this->get($conversationUrl)
            ->assertOk()
            ->assertSee($inquiry->reference_number)
            ->assertSee('Samsung A15');
        $this->assertSame(1, substr_count($conversation->getContent(), $inquiry->problem_description));

        // 3. Invalid token cannot access conversation
        $this->get(route('inquiry.conversation', ['token' => 'invalid-token-123']))
            ->assertNotFound();

        // 4. Inventory Staff without Inquiries permission is blocked (403), while Technician has Inquiries access
        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();
        $this->actingAs($inventory)
            ->get(route('inquiries.index'))
            ->assertForbidden();

        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
        $this->actingAs($tech)
            ->get(route('inquiries.index'))
            ->assertOk();

        // 5. Authorized Shop Manager opens Inquiry Inbox -> stays NEW & marks read for Manager
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();

        $this->actingAs($manager)
            ->get(route('inquiries.index', ['inquiry' => $inquiry->id]))
            ->assertOk()
            ->assertSee('Maria Santos')
            ->assertSee('Samsung')
            ->assertSee('A15');

        $inquiry->refresh();
        $this->assertSame(Inquiry::STATUS_NEW, $inquiry->status);
        $this->assertFalse($inquiry->isUnreadForUser($manager));

        // 6. Manager replies -> status becomes WAITING FOR CUSTOMER & InquiryReplyMail sent
        $replyText = 'Good day, Ma\'am! Yes, we can inspect your Samsung A15. Please bring your device to our shop so our technician can properly diagnose the issue and provide an accurate repair quotation.';
        $this->actingAs($manager)
            ->post(route('inquiries.messages.store', $inquiry), [
                'message' => $replyText,
            ])
            ->assertRedirect(route('inquiries.index', ['inquiry' => $inquiry->id]));

        $inquiry->refresh();
        $this->assertSame(Inquiry::STATUS_WAITING_FOR_CUSTOMER, $inquiry->status);

        Mail::assertSent(InquiryReplyMail::class, static function (InquiryReplyMail $mail) use ($inquiry): bool {
            return $mail->hasTo('maria@email.com') && $mail->inquiry->id === $inquiry->id;
        });

        // 7. Customer reads staff reply (shown as iRepairShop Staff) and sends follow-up with photo
        $this->get($conversationUrl)
            ->assertOk()
            ->assertSee('iRepairShop Staff')
            ->assertSee($replyText);

        $followUpPhoto = UploadedFile::fake()->image('back-glass.png', 320, 240);
        $this->post(route('inquiry.conversation.reply', ['token' => basename(parse_url($conversationUrl, PHP_URL_PATH))]), [
            'message' => 'Thank you! I will bring it tomorrow morning around 10 AM.',
            'attachment' => $followUpPhoto,
        ])->assertRedirect();

        $inquiry->refresh();
        $this->assertSame(Inquiry::STATUS_WAITING_FOR_STAFF, $inquiry->status);
        $this->assertTrue($inquiry->isUnreadForUser($admin));

        // 8. Customer arrives at shop -> Authorized Administrator converts inquiry via existing repair intake workflow
        $this->actingAs($admin)
            ->get(route('inquiries.convert', $inquiry))
            ->assertRedirect(route('repairs.create', ['inquiry_id' => $inquiry->id]));

        $this->actingAs($admin)
            ->get(route('repairs.create', ['inquiry_id' => $inquiry->id]))
            ->assertOk()
            ->assertSee('Converting inquiry '.$inquiry->reference_number);

        $intakeResponse = $this->actingAs($admin)
            ->post(route('repairs.store'), [
                'inquiry_id' => $inquiry->id,
                'customer_mode' => 'new',
                'name' => 'Maria Santos',
                'mobile' => '09171234567',
                'email' => 'maria@email.com',
                'address' => 'Poblacion I, Cotabato City',
                'devices' => [
                    [
                        'type' => 'Phone',
                        'brand_model' => 'Samsung A15',
                        'problem_description' => $inquiry->problem_description,
                        'physical_condition' => 'Black screen, minor frame scuff on bottom right',
                        'photo' => UploadedFile::fake()->image('drop-off.jpg'),
                    ],
                ],
            ]);

        $intakeResponse->assertRedirect();
        $this->assertSame($initialTicketCount + 1, RepairTicket::query()->count());

        $inquiry->refresh();
        $this->assertSame(Inquiry::STATUS_CONVERTED_TO_REPAIR, $inquiry->status);
        $this->assertNotNull($inquiry->converted_repair_id);
        $photos = $inquiry->convertedRepair->photos()->orderBy('stage')->get();
        $this->assertSame(['before_front', 'inquiry'], $photos->pluck('stage')->all());
        foreach ($photos as $repairPhoto) {
            Storage::disk('local')->assertExists($repairPhoto->file_path);
        }

        Mail::assertSent(InquiryConvertedMail::class);

        // 9. Duplicate conversion is prevented
        $this->actingAs($admin)
            ->post(route('repairs.store'), [
                'inquiry_id' => $inquiry->id,
                'customer_mode' => 'existing',
                'customer_id' => $inquiry->customer_id,
                'mobile' => '09171234567',
                'email' => 'maria@email.com',
                'address' => 'Poblacion I, Cotabato City',
                'devices' => [
                    [
                        'type' => 'Phone',
                        'brand_model' => 'Samsung A15',
                        'problem_description' => 'Duplicate attempt',
                    ],
                ],
            ])
            ->assertSessionHasErrors('inquiry_id');
    }

    public function test_track_my_inquiry_otp_verification_and_cross_inquiry_protection(): void
    {
        Mail::fake();
        Storage::fake('local');

        $res1 = $this->postJson(route('portal.inquiries.store'), [
            'name' => 'First Customer',
            'email' => 'first@example.com',
            'phone' => '09170001111',
            'device_brand' => 'Apple',
            'device_model' => 'iPhone 14',
            'issue_category' => 'Replace',
            'problem_description' => 'Battery drains from 100 percent to 20 percent in one hour.',
            'attachment' => UploadedFile::fake()->image('first.jpg'),
        ])->assertCreated();

        $res2 = $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Second Customer',
            'email' => 'second@example.com',
            'phone' => '09170002222',
            'device_brand' => 'Xiaomi',
            'device_model' => 'Redmi Note 12',
            'issue_category' => 'Replace',
            'problem_description' => 'USB-C charging port is loose and disconnects easily.',
        ])->assertCreated();

        $inq1 = Inquiry::query()->where('customer_email', 'first@example.com')->firstOrFail();
        $att1 = InquiryMessageAttachment::query()->firstOrFail();
        $token2 = basename((string) parse_url((string) $res2->json('conversation_url'), PHP_URL_PATH));

        // Cross-inquiry attachment access must be blocked (404)
        $this->get(route('inquiry.conversation.attachment', ['token' => $token2, 'attachment' => $att1->id]))
            ->assertNotFound();

        // Requesting OTP for non-existent inquiry does not enumerate (still returns generic otp_sent)
        $this->post(route('inquiry.track.otp'), [
            'reference_number' => 'INQ-2099-9999',
            'email' => 'nobody@example.com',
        ])->assertRedirect()->assertSessionHas('otp_sent', true);
        Mail::assertNotSent(InquiryOtpMail::class);

        // Requesting OTP for real inquiry sends 6-digit code
        $capturedOtp = null;
        $this->post(route('inquiry.track.otp'), [
            'reference_number' => $inq1->reference_number,
            'email' => 'first@example.com',
        ])->assertRedirect()->assertSessionHas('otp_sent', true);

        Mail::assertSent(InquiryOtpMail::class, static function (InquiryOtpMail $mail) use (&$capturedOtp): bool {
            $capturedOtp = $mail->otpCode;

            return true;
        });

        $this->assertNotNull($capturedOtp);

        // Wrong OTP fails
        $this->post(route('inquiry.track.verify'), [
            'reference_number' => $inq1->reference_number,
            'email' => 'first@example.com',
            'otp' => '000000',
        ])->assertSessionHasErrors('otp');

        // Valid OTP redirects to fresh secure conversation URL
        $verifyRes = $this->post(route('inquiry.track.verify'), [
            'reference_number' => $inq1->reference_number,
            'email' => 'first@example.com',
            'otp' => $capturedOtp,
        ]);

        $verifyRes->assertRedirect();
        $this->get((string) $verifyRes->headers->get('Location'))
            ->assertOk()
            ->assertSee($inq1->reference_number);
    }

    public function test_staff_status_transitions_close_reopen_and_validation(): void
    {
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();

        $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Status Tester',
            'email' => 'status@example.com',
            'phone' => '09179998888',
            'device_brand' => 'Oppo',
            'device_model' => 'Reno 8',
            'issue_category' => 'Repair',
            'problem_description' => 'Stuck on boot logo after system update.',
        ])->assertCreated();

        $inquiry = Inquiry::query()->where('customer_email', 'status@example.com')->firstOrFail();

        // Close inquiry
        $this->actingAs($manager)
            ->patch(route('inquiries.status', $inquiry), [
                'status' => Inquiry::STATUS_CLOSED,
            ])
            ->assertRedirect();

        $this->assertSame(Inquiry::STATUS_CLOSED, $inquiry->fresh()->status);

        // Reopen inquiry
        $this->actingAs($manager)
            ->patch(route('inquiries.status', $inquiry), [
                'status' => Inquiry::STATUS_WAITING_FOR_STAFF,
            ])
            ->assertRedirect();

        $this->assertSame(Inquiry::STATUS_WAITING_FOR_STAFF, $inquiry->fresh()->status);
    }

    public function test_manager_deletes_inquiry_with_photos_while_cashier_and_converted_inquiries_are_blocked(): void
    {
        Mail::fake();
        Storage::fake('local');
        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();

        $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Delete Tester',
            'email' => 'delete@example.com',
            'phone' => '09171112222',
            'device_brand' => 'Vivo',
            'device_model' => 'Y20',
            'issue_category' => 'Repair',
            'problem_description' => 'Spam test inquiry.',
            'attachment' => UploadedFile::fake()->image('spam.jpg'),
        ])->assertCreated();
        $inquiry = Inquiry::query()->where('customer_email', 'delete@example.com')->firstOrFail();
        $photoPath = InquiryMessageAttachment::query()->latest('id')->value('storage_path');
        Storage::disk('local')->assertExists($photoPath);

        $this->actingAs($cashier)->delete(route('inquiries.destroy', $inquiry))->assertForbidden();
        $this->assertModelExists($inquiry);

        $this->actingAs($manager)->delete(route('inquiries.destroy', $inquiry))
            ->assertRedirect(route('inquiries.index'));
        $this->assertModelMissing($inquiry);
        $this->assertDatabaseMissing('inquiry_messages', ['inquiry_id' => $inquiry->id]);
        Storage::disk('local')->assertMissing($photoPath);
        $this->assertDatabaseHas('audit_logs', ['action_text' => "{$manager->name} deleted inquiry {$inquiry->reference_number}."]);

        $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Converted Tester',
            'email' => 'converted@example.com',
            'phone' => '09173334444',
            'device_brand' => 'Vivo',
            'device_model' => 'Y20',
            'issue_category' => 'Repair',
            'problem_description' => 'Already turned into a repair.',
        ])->assertCreated();
        $converted = Inquiry::query()->where('customer_email', 'converted@example.com')->firstOrFail();
        $converted->forceFill(['status' => Inquiry::STATUS_CONVERTED_TO_REPAIR])->save();
        $this->actingAs($manager)->delete(route('inquiries.destroy', $converted))->assertForbidden();
        $this->assertModelExists($converted);
    }

    public function test_inquiry_typing_indicator_syncs_between_customer_and_staff(): void
    {
        Mail::fake();

        $manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $tech = User::query()->where('email', 'jun@irepair.com')->firstOrFail();

        $submitResponse = $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Carlo Reyes',
            'email' => 'carlo@example.com',
            'phone' => '09175554433',
            'device_brand' => 'Apple',
            'device_model' => 'iPhone 13',
            'issue_category' => 'Replace',
            'problem_description' => 'Battery drains quickly and phone gets warm while charging.',
        ])->assertCreated();

        $inquiry = Inquiry::query()->where('customer_email', 'carlo@example.com')->firstOrFail();
        $conversationUrl = (string) $submitResponse->json('conversation_url');
        $token = basename((string) parse_url($conversationUrl, PHP_URL_PATH));

        $inventory = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();

        // Invalid token & unauthorized staff cannot send typing state
        $this->postJson(route('inquiry.conversation.typing', ['token' => 'bad-token']), ['typing' => true])
            ->assertNotFound();
        $this->actingAs($inventory)
            ->postJson(route('inquiries.typing', $inquiry), ['typing' => true])
            ->assertForbidden();

        // Customer starts typing -> staff poll sees customer typing
        $this->postJson(route('inquiry.conversation.typing', ['token' => $token]), ['typing' => true])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->actingAs($manager)
            ->getJson(route('inquiries.poll', $inquiry))
            ->assertOk()
            ->assertJsonPath('typing', true)
            ->assertJsonPath('typing_name', 'Carlo Reyes');

        // Customer stops typing -> staff poll clears typing indicator
        $this->postJson(route('inquiry.conversation.typing', ['token' => $token]), ['typing' => false])
            ->assertOk();

        $this->actingAs($manager)
            ->getJson(route('inquiries.poll', $inquiry))
            ->assertOk()
            ->assertJsonPath('typing', false)
            ->assertJsonPath('typing_name', null);

        // Customer starts typing and sends a message -> typing indicator auto-clears
        $this->postJson(route('inquiry.conversation.typing', ['token' => $token]), ['typing' => true])
            ->assertOk();
        $this->postJson(route('inquiry.conversation.reply', ['token' => $token]), [
            'message' => 'How much for battery replacement?',
        ])->assertCreated();

        $this->actingAs($manager)
            ->getJson(route('inquiries.poll', $inquiry))
            ->assertOk()
            ->assertJsonPath('typing', false);

        // Staff starts typing -> customer sees "iRepairShop Staff", same staff does NOT see self, another staff sees first staff
        $this->actingAs($manager)
            ->postJson(route('inquiries.typing', $inquiry), ['typing' => true])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->getJson(route('inquiry.conversation.poll', ['token' => $token]))
            ->assertOk()
            ->assertJsonPath('typing', true)
            ->assertJsonPath('typing_name', 'iRepairShop Staff');

        $this->actingAs($manager)
            ->getJson(route('inquiries.poll', $inquiry))
            ->assertOk()
            ->assertJsonPath('typing', false);

        $this->actingAs($admin)
            ->getJson(route('inquiries.poll', $inquiry))
            ->assertOk()
            ->assertJsonPath('typing', true)
            ->assertJsonPath('typing_name', $manager->name);

        // Staff sends reply -> staff typing indicator auto-clears
        $this->actingAs($manager)
            ->postJson(route('inquiries.messages.store', $inquiry), [
                'message' => 'We can replace the battery same day.',
            ])
            ->assertCreated();

        $this->getJson(route('inquiry.conversation.poll', ['token' => $token]))
            ->assertOk()
            ->assertJsonPath('typing', false);
    }

    public function test_inquiry_reference_number_works_in_portal_track_lookup(): void
    {
        Mail::fake();

        $res = $this->postJson(route('portal.inquiries.store'), [
            'name' => 'Carlo Mendoza',
            'email' => 'carlo@example.com',
            'phone' => '09171112222',
            'device_brand' => 'Apple',
            'device_model' => 'iPhone 13',
            'issue_category' => 'Replace',
            'problem_description' => 'Cracked screen after dropping the phone on concrete.',
        ])->assertCreated();

        $ref = (string) $res->json('reference_number');
        $conversationPath = (string) parse_url((string) $res->json('conversation_url'), PHP_URL_PATH);

        $this->getJson(route('portal.track', ['ref' => ' '.strtolower($ref)." \n"]))
            ->assertOk()
            ->assertJsonPath('redirect_url', route('portal.track', ['ref' => $ref], false));

        $this->get(route('portal.track', ['ref' => $ref]))
            ->assertOk()
            ->assertDontSee($conversationPath)
            ->assertDontSee('Cracked screen after dropping the phone on concrete.');

        $this->get($conversationPath)
            ->assertOk()
            ->assertSee($ref);
    }
}
