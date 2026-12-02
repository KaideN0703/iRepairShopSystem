<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'title',
    'tag',
    'service_name',
    'image_path',
    'description',
    'customer_name',
    'social_platform',
    'social_handle',
    'social_post_url',
    'rating',
    'customer_quote',
    'posted_at_label',
    'is_active',
    'sort_order',
])]
class GalleryPost extends Model
{
    public const SOCIAL_PLATFORMS = [
        'Facebook',
        'TikTok',
        'Instagram',
        'Google',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @param  Builder<GalleryPost>  $query
     * @return Builder<GalleryPost>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<GalleryPost>  $query
     * @return Builder<GalleryPost>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public static function seedDefaults(): void
    {
        if (static::query()->exists()) {
            return;
        }

        $defaults = [
            [
                'title' => 'Broken LCD swap',
                'tag' => 'Replace',
                'service_name' => 'Broken LCD',
                'image_path' => '/images/before-after-lcd.jpg',
                'description' => 'Shattered screen replaced and touch-tested beside the damaged original panel.',
                'customer_name' => 'Carlo Mendoza',
                'social_platform' => 'Facebook',
                'social_handle' => '@carlo.mendoza',
                'rating' => 5,
                'customer_quote' => 'Same-day OLED screen swap! Looks brand new and touch is super smooth.',
                'posted_at_label' => 'Nov 24, 2026',
                'sort_order' => 1,
            ],
            [
                'title' => 'Housing rebuild',
                'tag' => 'Replace',
                'service_name' => 'Broken LCD',
                'image_path' => '/images/before-after-housing.jpg',
                'description' => 'Crushed rear glass housing rebuilt into a clean replacement frame.',
                'customer_name' => 'Michelle Lim',
                'social_platform' => 'Instagram',
                'social_handle' => '@michelle.lim',
                'rating' => 5,
                'customer_quote' => 'Thought my phone frame was beyond saving. Super clean rebuild at iRepair!',
                'posted_at_label' => 'Nov 21, 2026',
                'sort_order' => 2,
            ],
            [
                'title' => 'Board & flex teardown',
                'tag' => 'Repair',
                'service_name' => 'Water Damage',
                'image_path' => '/images/teardown-bench.jpg',
                'description' => 'Full disassembly of logic board, battery, charging flex, speaker, and Taptic module on ESD mat.',
                'customer_name' => 'Jerome Villanueva',
                'social_platform' => 'Facebook',
                'social_handle' => '@jerome.v',
                'rating' => 5,
                'customer_quote' => 'Saved my water-damaged phone with full board cleanup and zero data loss.',
                'posted_at_label' => 'Nov 19, 2026',
                'sort_order' => 3,
            ],
            [
                'title' => 'Charging flex test',
                'tag' => 'Replace',
                'service_name' => 'Charging Pin / Flex',
                'image_path' => '/images/flex-display-test.jpg',
                'description' => 'Live bench testing of charging port flex and display output beside the RF4 stereo microscope.',
                'customer_name' => 'Paolo Bautista',
                'social_platform' => 'TikTok',
                'social_handle' => '@paolobautista',
                'rating' => 5,
                'customer_quote' => 'Fast charging is back! They showed me the test photos before I picked it up.',
                'posted_at_label' => 'Nov 17, 2026',
                'sort_order' => 4,
            ],
            [
                'title' => 'Display fault check',
                'tag' => 'Repair',
                'service_name' => 'No Display / Blackscreen',
                'image_path' => '/images/green-screen-diag.jpg',
                'description' => 'Diagnosing display driver, flex trace, and green-screen artifacts under microscope light.',
                'customer_name' => 'Tricia Gomez',
                'social_platform' => 'Facebook',
                'social_handle' => '@tricia.gomez',
                'rating' => 4,
                'customer_quote' => 'Fixed my green-screen flicker without replacing the whole panel. Fair pricing!',
                'posted_at_label' => 'Nov 15, 2026',
                'sort_order' => 5,
            ],
            [
                'title' => 'Microscope soldering',
                'tag' => 'Repair',
                'service_name' => 'Charging Issue',
                'image_path' => '/images/microscope-inspect.jpg',
                'description' => 'Technician inspecting motherboard solder joints and IC pads under stereo magnification.',
                'customer_name' => 'Khalid Sinsuat',
                'social_platform' => 'Google',
                'social_handle' => 'Google Review',
                'rating' => 5,
                'customer_quote' => 'Legit board-level repair in Cotabato City. My phone finally powers on again!',
                'posted_at_label' => 'Nov 12, 2026',
                'sort_order' => 6,
            ],
            [
                'title' => 'Passcode & lock fix',
                'tag' => 'Remove',
                'service_name' => 'Password / Passcode',
                'image_path' => '/images/passcode-unlock.jpg',
                'description' => 'Software unlock and passcode troubleshooting at the iRepair workstation.',
                'customer_name' => 'Aiza Magno',
                'social_platform' => 'TikTok',
                'social_handle' => '@aizamagno',
                'rating' => 5,
                'customer_quote' => 'Forgot my lock screen PIN and they unlocked it quickly while I waited.',
                'posted_at_label' => 'Nov 10, 2026',
                'sort_order' => 7,
            ],
            [
                'title' => 'Laptop pickup',
                'tag' => 'Released',
                'service_name' => 'Reprogram / Reformat',
                'image_path' => '/images/release-laptop.jpg',
                'description' => 'Repaired laptop tested and claimed at iRepair Gadget Service Center.',
                'customer_name' => 'Clarisse Tan',
                'social_platform' => 'Facebook',
                'social_handle' => '@clarissetan',
                'rating' => 5,
                'customer_quote' => 'Saved my thesis deadline! Smooth OS restore and battery replacement.',
                'posted_at_label' => 'Nov 8, 2026',
                'sort_order' => 8,
            ],
            [
                'title' => 'iPhone pickup',
                'tag' => 'Released',
                'service_name' => 'Broken LCD',
                'image_path' => '/images/release-iphone-1.jpg',
                'description' => 'Repaired smartphone verified and released to customer at Padama Building.',
                'customer_name' => 'Rafael Dizon',
                'social_platform' => 'Instagram',
                'social_handle' => '@rafdizon',
                'rating' => 5,
                'customer_quote' => '10/10 service! Transparent quotation online before they started the repair.',
                'posted_at_label' => 'Nov 6, 2026',
                'sort_order' => 9,
            ],
            [
                'title' => 'Counter release',
                'tag' => 'Released',
                'service_name' => 'Charging Issue',
                'image_path' => '/images/release-iphone-2.jpg',
                'description' => 'Completed smartphone repair inspected and handed back at pickup.',
                'customer_name' => 'Nadia Ampatuan',
                'social_platform' => 'Facebook',
                'social_handle' => '@nadia.ampatuan',
                'rating' => 5,
                'customer_quote' => 'Friendly staff and fast turnaround. Highly recommended in Sinsuat Ave!',
                'posted_at_label' => 'Nov 3, 2026',
                'sort_order' => 10,
            ],
        ];

        foreach ($defaults as $row) {
            static::query()->create(array_merge($row, [
                'is_active' => true,
            ]));
        }
    }
}
