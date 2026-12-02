<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerReview;
use App\Models\Device;
use App\Models\RepairTicket;
use App\Models\ReviewImage;
use App\Models\User;
use Illuminate\Database\Seeder;

class CustomerSatisfactionDemoSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = User::query()->where('role', 'Administrator')->value('id');

        $samples = [
            [
                'ticket_number' => 'RS-1991',
                'customer_name' => 'Aiza Magno',
                'mobile' => '09178110006',
                'email' => 'aiza.magno@example.com',
                'device_type' => 'Phone',
                'brand_model' => 'iPhone 11',
                'problem' => 'Forgot lock screen passcode',
                'service' => 'Passcode & Lock Removal',
                'rating' => 4,
                'feedback' => 'Got locked out of my phone and they helped unlock it safely while I waited. The shop was a bit busy in the afternoon, but the staff were very helpful and patient.',
                'image' => '/images/passcode-unlock.jpg',
                'days_ago' => 11,
            ],
            [
                'ticket_number' => 'RS-1992',
                'customer_name' => 'Michelle Lim',
                'mobile' => '09178110005',
                'email' => 'michelle.lim@example.com',
                'device_type' => 'Phone',
                'brand_model' => 'iPhone 13 Pro',
                'problem' => 'Cracked rear glass housing and bent frame',
                'service' => 'Rear Housing & Frame Rebuild',
                'rating' => 5,
                'feedback' => 'Thought my cracked phone housing was beyond saving, but the bench team rebuilt it cleanly. Great workmanship and transparent pricing with no hidden fees.',
                'image' => '/images/before-after-housing.jpg',
                'days_ago' => 9,
            ],
            [
                'ticket_number' => 'RS-1993',
                'customer_name' => 'Carlo Mendoza',
                'mobile' => '09178110004',
                'email' => 'carlo.mendoza@example.com',
                'device_type' => 'Phone',
                'brand_model' => 'iPhone 12',
                'problem' => 'Shattered front display panel',
                'service' => 'LCD Replacement',
                'rating' => 5,
                'feedback' => 'My screen was completely shattered after a bad drop. They swapped the LCD the same day—colors are crisp, touch is super smooth, and it feels just like new.',
                'image' => '/images/before-after-lcd.jpg',
                'days_ago' => 7,
            ],
            [
                'ticket_number' => 'RS-1994',
                'customer_name' => 'Mark Villanueva',
                'mobile' => '09178110003',
                'email' => 'mark.villanueva@example.com',
                'device_type' => 'Laptop',
                'brand_model' => 'ASUS VivoBook 15',
                'problem' => 'Boot failure and weak laptop battery',
                'service' => 'Laptop OS Restore & Battery Replacement',
                'rating' => 5,
                'feedback' => 'Saved my school deadline! They restored my laptop smoothly without losing my files and replaced the weak battery. Honest pricing and a very accommodating team.',
                'image' => '/images/release-laptop.jpg',
                'days_ago' => 5,
            ],
            [
                'ticket_number' => 'RS-1995',
                'customer_name' => 'Nadia Ampatuan',
                'mobile' => '09178110002',
                'email' => 'nadia.ampatuan@example.com',
                'device_type' => 'Phone',
                'brand_model' => 'iPhone 13',
                'problem' => 'Loose charging port and dim display',
                'service' => 'Charging Port & Display Repair',
                'rating' => 5,
                'feedback' => 'Super friendly staff and fast turnaround! I was able to track my repair online and test my phone right at the counter before paying. Highly recommended in Cotabato City.',
                'image' => '/images/release-iphone-2.jpg',
                'days_ago' => 3,
            ],
            [
                'ticket_number' => 'RS-1996',
                'customer_name' => 'Rafael Dizon',
                'mobile' => '09178110001',
                'email' => 'rafael.dizon@example.com',
                'device_type' => 'Phone',
                'brand_model' => 'iPhone 14 Pro',
                'problem' => 'Cracked OLED display and battery drain',
                'service' => 'OLED Display & Battery Replacement',
                'rating' => 5,
                'feedback' => 'Very satisfied with the service at iRepair! My iPhone looks brand new again, the quote was clear from the start, and the technicians handed it back right on schedule.',
                'image' => '/images/release-iphone-1.jpg',
                'days_ago' => 1,
            ],
        ];

        foreach ($samples as $item) {
            $timestamp = now()->subDays($item['days_ago']);

            $customer = Customer::query()->firstOrCreate(
                ['email' => $item['email']],
                [
                    'name' => $item['customer_name'],
                    'mobile' => $item['mobile'],
                    'address' => 'Cotabato City',
                ]
            );

            $device = Device::query()->firstOrCreate(
                [
                    'customer_id' => $customer->id,
                    'brand_model' => $item['brand_model'],
                ],
                [
                    'type' => $item['device_type'],
                ]
            );

            $ticket = RepairTicket::query()->firstOrCreate(
                ['ticket_number' => $item['ticket_number']],
                [
                    'customer_id' => $customer->id,
                    'device_id' => $device->id,
                    'problem_description' => $item['problem'],
                    'recommended_repair' => $item['service'],
                    'status' => RepairTicket::STATUS_RELEASED,
                    'quotation_status' => 'Approved',
                    'released_at' => $timestamp,
                ]
            );

            $review = CustomerReview::query()->updateOrCreate(
                ['repair_ticket_id' => $ticket->id],
                [
                    'customer_id' => $customer->id,
                    'rating' => $item['rating'],
                    'feedback' => $item['feedback'],
                    'publication_consent' => true,
                    'status' => CustomerReview::STATUS_PUBLISHED,
                    'moderation_reason' => 'Approved verified customer review',
                    'moderated_by' => $adminId,
                    'moderated_at' => $timestamp,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]
            );

            ReviewImage::query()->updateOrCreate(
                [
                    'customer_review_id' => $review->id,
                    'sort_order' => 0,
                ],
                [
                    'image_path' => $item['image'],
                ]
            );
        }
    }
}
