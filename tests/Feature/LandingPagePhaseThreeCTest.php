<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPagePhaseThreeCTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_displays_data_privacy_note_without_brands_strip(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('Your information is used only to respond to your inquiry and process your repair, in line with the Data Privacy Act of 2012 (RA 10173).');
        $response->assertDontSee('Brands we repair');
        $response->assertDontSee('brands-marquee');
    }
}
