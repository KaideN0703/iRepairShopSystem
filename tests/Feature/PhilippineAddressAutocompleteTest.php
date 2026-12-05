<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\PsgcBarangay;
use App\Models\PsgcCityMunicipality;
use App\Models\PsgcProvince;
use App\Models\PsgcRegion;
use App\Models\User;
use App\Services\PhilippineAddressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhilippineAddressAutocompleteTest extends TestCase
{
    use RefreshDatabase;

    private User $technician;

    private PsgcRegion $barmm;

    private PsgcRegion $regionXii;

    private PsgcRegion $ncr;

    private PsgcProvince $magNorte;

    private PsgcProvince $magSur;

    private PsgcProvince $cotabatoProv;

    private PsgcProvince $southCotabatoProv;

    private PsgcCityMunicipality $cotabatoCity;

    private PsgcCityMunicipality $datuOdin;

    private PsgcCityMunicipality $kidapawanCity;

    private PsgcCityMunicipality $quezonCity;

    private PsgcCityMunicipality $manilaCity;

    private PsgcCityMunicipality $tondoSubMun;

    private PsgcBarangay $baguaMother;

    private PsgcBarangay $baguaI;

    private PsgcBarangay $baguaII;

    private PsgcBarangay $awangDos;

    private PsgcBarangay $baguaOther;

    private PsgcBarangay $barangayOneManila;

    private PsgcBarangay $aliciaQc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->technician = User::factory()->create([
            'role' => 'Technician',
            'is_active' => true,
        ]);

        $this->seedPsgcFixture();
    }

    private function seedPsgcFixture(): void
    {
        $this->barmm = PsgcRegion::query()->create([
            'psgc_code' => '1900000000',
            'name' => 'Bangsamoro Autonomous Region In Muslim Mindanao (BARMM)',
            'short_name' => 'BARMM',
            'region_code_label' => 'BARMM',
            'search_keywords' => 'barmm bangsamoro autonomous region in muslim mindanao armm',
        ]);

        $this->regionXii = PsgcRegion::query()->create([
            'psgc_code' => '1200000000',
            'name' => 'Region XII (SOCCSKSARGEN)',
            'short_name' => 'SOCCSKSARGEN',
            'region_code_label' => 'Region XII',
            'search_keywords' => 'region 12 region xii soccsksargen central mindanao',
        ]);

        $this->ncr = PsgcRegion::query()->create([
            'psgc_code' => '1300000000',
            'name' => 'National Capital Region (NCR)',
            'short_name' => 'NCR',
            'region_code_label' => 'NCR',
            'search_keywords' => 'ncr national capital region metro manila',
        ]);

        $this->magNorte = PsgcProvince::query()->create([
            'psgc_code' => '1908700000',
            'name' => 'Maguindanao del Norte',
            'region_id' => $this->barmm->id,
        ]);

        $this->magSur = PsgcProvince::query()->create([
            'psgc_code' => '1908800000',
            'name' => 'Maguindanao del Sur',
            'region_id' => $this->barmm->id,
        ]);

        $this->cotabatoProv = PsgcProvince::query()->create([
            'psgc_code' => '1204700000',
            'name' => 'Cotabato',
            'region_id' => $this->regionXii->id,
        ]);

        $this->southCotabatoProv = PsgcProvince::query()->create([
            'psgc_code' => '1206300000',
            'name' => 'South Cotabato',
            'region_id' => $this->regionXii->id,
        ]);

        $this->cotabatoCity = PsgcCityMunicipality::query()->create([
            'psgc_code' => '1908703000',
            'name' => 'Cotabato City',
            'official_name' => 'City of Cotabato',
            'classification' => 'ICC',
            'is_independent' => true,
            'zip_code' => '9600',
            'region_id' => $this->barmm->id,
            'province_id' => null,
        ]);

        $this->datuOdin = PsgcCityMunicipality::query()->create([
            'psgc_code' => '1908705000',
            'name' => 'Datu Odin Sinsuat',
            'official_name' => 'Datu Odin Sinsuat',
            'classification' => 'Mun',
            'is_independent' => false,
            'zip_code' => '9602',
            'region_id' => $this->barmm->id,
            'province_id' => $this->magNorte->id,
        ]);

        $this->kidapawanCity = PsgcCityMunicipality::query()->create([
            'psgc_code' => '1204704000',
            'name' => 'Kidapawan City',
            'official_name' => 'City of Kidapawan',
            'classification' => 'CC',
            'is_independent' => false,
            'zip_code' => '9400',
            'region_id' => $this->regionXii->id,
            'province_id' => $this->cotabatoProv->id,
        ]);

        $this->quezonCity = PsgcCityMunicipality::query()->create([
            'psgc_code' => '1381300000',
            'name' => 'Quezon City',
            'official_name' => 'Quezon City',
            'classification' => 'HUC',
            'is_independent' => true,
            'region_id' => $this->ncr->id,
            'province_id' => null,
        ]);

        $this->manilaCity = PsgcCityMunicipality::query()->create([
            'psgc_code' => '1380600000',
            'name' => 'Manila',
            'official_name' => 'City of Manila',
            'classification' => 'HUC',
            'is_independent' => true,
            'region_id' => $this->ncr->id,
            'province_id' => null,
        ]);

        $this->tondoSubMun = PsgcCityMunicipality::query()->create([
            'psgc_code' => '1380601000',
            'name' => 'Tondo I/II (Manila)',
            'official_name' => 'Tondo I/II',
            'classification' => 'SubMun',
            'is_independent' => true,
            'region_id' => $this->ncr->id,
            'province_id' => null,
        ]);

        $this->baguaMother = PsgcBarangay::query()->create([
            'psgc_code' => '1908703001',
            'name' => 'Bagua',
            'city_municipality_id' => $this->cotabatoCity->id,
        ]);

        $this->baguaI = PsgcBarangay::query()->create([
            'psgc_code' => '1908703006',
            'name' => 'Bagua I',
            'city_municipality_id' => $this->cotabatoCity->id,
        ]);

        $this->baguaII = PsgcBarangay::query()->create([
            'psgc_code' => '1908703007',
            'name' => 'Bagua II',
            'city_municipality_id' => $this->cotabatoCity->id,
        ]);

        $this->awangDos = PsgcBarangay::query()->create([
            'psgc_code' => '1908705001',
            'name' => 'Awang',
            'city_municipality_id' => $this->datuOdin->id,
        ]);

        // Duplicate barangay name in a different city to verify disambiguation & multi-keyword ranking
        $this->baguaOther = PsgcBarangay::query()->create([
            'psgc_code' => '1204704009',
            'name' => 'Bagua',
            'city_municipality_id' => $this->kidapawanCity->id,
        ]);

        $this->barangayOneManila = PsgcBarangay::query()->create([
            'psgc_code' => '1380601001',
            'name' => 'Barangay 1',
            'city_municipality_id' => $this->tondoSubMun->id,
        ]);

        $this->aliciaQc = PsgcBarangay::query()->create([
            'psgc_code' => '1381300001',
            'name' => 'Alicia',
            'city_municipality_id' => $this->quezonCity->id,
        ]);
    }

    public function test_unauthenticated_users_cannot_access_address_lookup_endpoints(): void
    {
        $this->getJson(route('addresses.search', ['q' => 'Cota']))
            ->assertUnauthorized();
    }

    public function test_global_search_for_cota_returns_cotabato_city_and_cotabato_provinces_with_context(): void
    {
        $response = $this->actingAs($this->technician)
            ->getJson(route('addresses.search', ['q' => 'Cota']))
            ->assertOk();

        $items = $response->json('data');
        $labels = array_column($items, 'label');

        $this->assertContains('Cotabato City', $labels);
        $this->assertContains('Cotabato', $labels);
        $this->assertContains('South Cotabato', $labels);

        $cotabatoCityItem = collect($items)->firstWhere('label', 'Cotabato City');
        $this->assertNotNull($cotabatoCityItem);
        $this->assertSame('city_municipality', $cotabatoCityItem['type']);
        $this->assertSame('BARMM', $cotabatoCityItem['region_short_name']);
        $this->assertNull($cotabatoCityItem['province_id']);
        $this->assertFalse($cotabatoCityItem['province_applicable']);
        $this->assertTrue($cotabatoCityItem['city_is_independent']);

        $southCotabatoItem = collect($items)->firstWhere('label', 'South Cotabato');
        $this->assertSame('province', $southCotabatoItem['type']);
        $this->assertStringContainsString('SOCCSKSARGEN', $southCotabatoItem['subtitle']);
    }

    public function test_global_search_for_bagua_and_multi_keyword_bagua_cotabato_prioritizes_correctly(): void
    {
        $singleResponse = $this->actingAs($this->technician)
            ->getJson(route('addresses.search', ['q' => 'Bagua']))
            ->assertOk();

        $singleItems = $singleResponse->json('data');
        $this->assertNotEmpty($singleItems);
        $this->assertTrue(collect($singleItems)->contains(fn (array $row): bool => $row['label'] === 'Bagua I' && str_contains($row['subtitle'], 'Cotabato City')));

        $multiResponse = $this->actingAs($this->technician)
            ->getJson(route('addresses.search', ['q' => 'Bagua Cotabato']))
            ->assertOk();

        $multiItems = $multiResponse->json('data');
        $this->assertNotEmpty($multiItems);
        $this->assertSame('barangay', $multiItems[0]['type']);
        $this->assertSame('Cotabato City', $multiItems[0]['city_municipality_name']);
        $this->assertSame('BARMM', $multiItems[0]['region_short_name']);
    }

    public function test_search_handles_barangay_prefix_barmm_maguindanao_case_insensitivity_and_typos(): void
    {
        // "Brgy Bagua" strips prefix cleanly
        $brgyResp = $this->actingAs($this->technician)
            ->getJson(route('addresses.search', ['q' => 'Brgy. Bagua']))
            ->assertOk();
        $this->assertTrue(collect($brgyResp->json('data'))->contains('label', 'Bagua I'));

        // "BARMM" abbreviation
        $barmmResp = $this->actingAs($this->technician)
            ->getJson(route('addresses.regions', ['q' => 'BARMM']))
            ->assertOk();
        $this->assertSame('BARMM', $barmmResp->json('data.0.short_name'));

        // "Maguindanao" returns both del Norte and del Sur
        $magResp = $this->actingAs($this->technician)
            ->getJson(route('addresses.search', ['q' => 'Maguindanao']))
            ->assertOk();
        $magLabels = array_column($magResp->json('data'), 'label');
        $this->assertContains('Maguindanao del Norte', $magLabels);
        $this->assertContains('Maguindanao del Sur', $magLabels);

        // Case-insensitive + extra spaces
        $caseResp = $this->actingAs($this->technician)
            ->getJson(route('addresses.search', ['q' => '   cOtAbAtO   cItY  ']))
            ->assertOk();
        $this->assertSame('Cotabato City', $caseResp->json('data.0.label'));

        // Mild typo tolerance ("Cotabto")
        $typoResp = $this->actingAs($this->technician)
            ->getJson(route('addresses.search', ['q' => 'Cotabto']))
            ->assertOk();
        $this->assertTrue(collect($typoResp->json('data'))->contains('label', 'Cotabato City'));

        // Short (<2 chars) and unmatched queries return empty cleanly
        $this->actingAs($this->technician)
            ->getJson(route('addresses.search', ['q' => 'C']))
            ->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['query' => 'C', 'min_length' => 2]]);

        $this->actingAs($this->technician)
            ->getJson(route('addresses.search', ['q' => 'XyzNonexistentLocation999']))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_cascading_endpoints_strictly_scope_provinces_cities_and_barangays(): void
    {
        // Provinces under BARMM exclude Region XII provinces
        $provResp = $this->actingAs($this->technician)
            ->getJson(route('addresses.provinces', ['region_id' => $this->barmm->id]))
            ->assertOk();
        $provNames = array_column($provResp->json('data'), 'name');
        $this->assertContains('Maguindanao del Norte', $provNames);
        $this->assertContains('Maguindanao del Sur', $provNames);
        $this->assertNotContains('South Cotabato', $provNames);

        // Provinces under NCR return empty with province_applicable = false
        $ncrProvResp = $this->actingAs($this->technician)
            ->getJson(route('addresses.provinces', ['region_id' => $this->ncr->id]))
            ->assertOk();
        $this->assertSame([], $ncrProvResp->json('data'));
        $this->assertFalse($ncrProvResp->json('meta.province_applicable'));

        // Cities scoped to Maguindanao del Norte return Datu Odin Sinsuat, not Cotabato City or Kidapawan
        $cityResp = $this->actingAs($this->technician)
            ->getJson(route('addresses.cities', ['region_id' => $this->barmm->id, 'province_id' => $this->magNorte->id]))
            ->assertOk();
        $cityNames = array_column($cityResp->json('data'), 'name');
        $this->assertSame(['Datu Odin Sinsuat'], $cityNames);

        // Barangays scoped to Cotabato City exclude Awang (Datu Odin Sinsuat)
        $brgyResp = $this->actingAs($this->technician)
            ->getJson(route('addresses.barangays', ['city_municipality_id' => $this->cotabatoCity->id]))
            ->assertOk();
        $brgyNames = array_column($brgyResp->json('data'), 'name');
        $this->assertContains('Bagua I', $brgyNames);
        $this->assertNotContains('Awang', $brgyNames);

        // Barangays for Manila (parent city 1380600000) include SubMun barangays like Barangay 1
        $manilaBrgyResp = $this->actingAs($this->technician)
            ->getJson(route('addresses.barangays', ['city_municipality_id' => $this->manilaCity->id]))
            ->assertOk();
        $this->assertContains('Barangay 1', array_column($manilaBrgyResp->json('data'), 'name'));
    }

    public function test_intake_saves_structured_psgc_address_for_independent_city_without_province(): void
    {
        $response = $this->actingAs($this->technician)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Amina Sinsuat',
            'mobile' => '0917 888 1234',
            'email' => 'amina@example.com',
            'region_id' => $this->barmm->id,
            'province_id' => null,
            'city_municipality_id' => $this->cotabatoCity->id,
            'barangay_id' => $this->baguaI->id,
            'street_address' => 'Purok 3, Sinsuat Ave',
            'devices' => [[
                'type' => 'Phone',
                'brand_model' => 'iPhone 14 Pro',
                'problem_description' => 'Cracked OLED display',
            ]],
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $customer = Customer::query()->where('email', 'amina@example.com')->firstOrFail();
        $this->assertSame($this->barmm->id, $customer->region_id);
        $this->assertNull($customer->province_id);
        $this->assertSame($this->cotabatoCity->id, $customer->city_municipality_id);
        $this->assertSame($this->baguaI->id, $customer->barangay_id);
        $this->assertSame('Purok 3, Sinsuat Ave', $customer->street_address);
        $this->assertSame(
            'Purok 3, Sinsuat Ave, Barangay Bagua I, Cotabato City, BARMM, Philippines',
            $customer->address
        );
        $this->assertStringNotContainsString('N/A', $customer->address);
        $this->assertStringNotContainsString('null', $customer->address);
    }

    public function test_intake_saves_structured_psgc_address_for_provincial_municipality_and_ncr(): void
    {
        // Provincial municipality (Maguindanao del Norte -> Datu Odin Sinsuat -> Awang)
        $this->actingAs($this->technician)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Datu Karim',
            'mobile' => '0917 444 9876',
            'email' => 'karim@example.com',
            'region_id' => $this->barmm->id,
            'province_id' => $this->magNorte->id,
            'city_municipality_id' => $this->datuOdin->id,
            'barangay_id' => $this->awangDos->id,
            'street_address' => 'Purok 2',
            'devices' => [[
                'type' => 'Phone',
                'brand_model' => 'Samsung S24',
                'problem_description' => 'Battery drain',
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $karim = Customer::query()->where('email', 'karim@example.com')->firstOrFail();
        $this->assertSame($this->magNorte->id, $karim->province_id);
        $this->assertSame(
            'Purok 2, Barangay Awang, Datu Odin Sinsuat, Maguindanao del Norte, BARMM, Philippines',
            $karim->address
        );

        // NCR Manila Barangay 1 must not duplicate "Barangay Barangay 1"
        $this->actingAs($this->technician)->post(route('repairs.store'), [
            'customer_mode' => 'new',
            'name' => 'Elena Reyes',
            'mobile' => '0917 555 4321',
            'email' => 'elena@example.com',
            'region_id' => $this->ncr->id,
            'province_id' => null,
            'city_municipality_id' => $this->tondoSubMun->id,
            'barangay_id' => $this->barangayOneManila->id,
            'street_address' => '123 Rizal St',
            'devices' => [[
                'type' => 'Laptop',
                'brand_model' => 'MacBook Air M2',
                'problem_description' => 'Keyboard issue',
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $elena = Customer::query()->where('email', 'elena@example.com')->firstOrFail();
        $this->assertNull($elena->province_id);
        $this->assertSame(
            '123 Rizal St, Barangay 1, Tondo I/II (Manila), NCR, Philippines',
            $elena->address
        );
        $this->assertStringNotContainsString('Barangay Barangay', $elena->address);
    }

    public function test_backend_rejects_manipulated_or_mismatched_geographic_hierarchy_ids(): void
    {
        $basePayload = [
            'customer_mode' => 'new',
            'name' => 'Tamper Test',
            'mobile' => '0917 111 2222',
            'email' => 'tamper@example.com',
            'devices' => [[
                'type' => 'Phone',
                'brand_model' => 'Pixel 8',
                'problem_description' => 'Charging port',
            ]],
        ];

        // 1. Barangay belongs to Datu Odin Sinsuat, NOT Cotabato City
        $this->actingAs($this->technician)
            ->post(route('repairs.store'), array_merge($basePayload, [
                'region_id' => $this->barmm->id,
                'province_id' => null,
                'city_municipality_id' => $this->cotabatoCity->id,
                'barangay_id' => $this->awangDos->id,
            ]))
            ->assertSessionHasErrors(['barangay_id']);

        // 2. Province belongs to Region XII, NOT BARMM
        $this->actingAs($this->technician)
            ->post(route('repairs.store'), array_merge($basePayload, [
                'region_id' => $this->barmm->id,
                'province_id' => $this->southCotabatoProv->id,
                'city_municipality_id' => $this->datuOdin->id,
                'barangay_id' => $this->awangDos->id,
            ]))
            ->assertSessionHasErrors(['province_id', 'city_municipality_id']);

        // 3. Submitting a province for an independent city (Cotabato City) is rejected
        $this->actingAs($this->technician)
            ->post(route('repairs.store'), array_merge($basePayload, [
                'region_id' => $this->barmm->id,
                'province_id' => $this->magNorte->id,
                'city_municipality_id' => $this->cotabatoCity->id,
                'barangay_id' => $this->baguaI->id,
            ]))
            ->assertSessionHasErrors(['province_id']);

        // 4. Omitting province for a provincial municipality (Datu Odin Sinsuat) is rejected
        $this->actingAs($this->technician)
            ->post(route('repairs.store'), array_merge($basePayload, [
                'region_id' => $this->barmm->id,
                'province_id' => null,
                'city_municipality_id' => $this->datuOdin->id,
                'barangay_id' => $this->awangDos->id,
            ]))
            ->assertSessionHasErrors(['province_id']);

        // 5. Missing barangay_id when structured PSGC fields are submitted is rejected
        $this->actingAs($this->technician)
            ->post(route('repairs.store'), array_merge($basePayload, [
                'region_id' => $this->barmm->id,
                'province_id' => null,
                'city_municipality_id' => $this->cotabatoCity->id,
                'barangay_id' => null,
            ]))
            ->assertSessionHasErrors(['barangay_id']);
    }

    public function test_editing_customer_and_converting_inquiry_persist_structured_psgc_addresses(): void
    {
        $customer = Customer::query()->create([
            'name' => 'Farah Ali',
            'mobile' => '0917 222 3333',
            'email' => 'farah@example.com',
            'address' => 'Cotabato City',
            'address_needs_review' => true,
        ]);

        // Edit customer with full structured address
        $this->actingAs($this->technician)
            ->patch(route('customers.update', $customer), [
                'name' => 'Farah Ali',
                'mobile' => '0917 222 3333',
                'email' => 'farah@example.com',
                'region_id' => $this->barmm->id,
                'province_id' => null,
                'city_municipality_id' => $this->cotabatoCity->id,
                'barangay_id' => $this->baguaII->id,
                'street_address' => 'Block 4 Lot 2',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame($this->baguaII->id, $customer->barangay_id);
        $this->assertFalse($customer->address_needs_review);
        $this->assertSame('Block 4 Lot 2, Barangay Bagua II, Cotabato City, BARMM, Philippines', $customer->address);

        // Convert inquiry with structured PSGC address
        $inquiry = Inquiry::query()->create([
            'reference_number' => 'INQ-9001',
            'customer_name' => 'Omar Mastura',
            'customer_email' => 'omar@example.com',
            'customer_phone' => '0917 333 4444',
            'device_type' => 'Phone',
            'device_brand' => 'Apple',
            'device_model' => 'iPhone 13',
            'issue_category' => 'Screen / Display',
            'problem_description' => 'Broken LCD',
            'status' => Inquiry::STATUS_NEW,
            'access_token_hash' => hash('sha256', 'test-token-9001'),
        ]);

        $this->actingAs($this->technician)
            ->post(route('inquiries.convert.store', $inquiry), [
                'name' => 'Omar Mastura',
                'mobile' => '0917 333 4444',
                'email' => 'omar@example.com',
                'region_id' => $this->barmm->id,
                'province_id' => $this->magNorte->id,
                'city_municipality_id' => $this->datuOdin->id,
                'barangay_id' => $this->awangDos->id,
                'street_address' => 'National Highway',
                'devices' => [[
                    'type' => 'Phone',
                    'brand_model' => 'Apple iPhone 13',
                    'problem_description' => 'Broken LCD',
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $omar = Customer::query()->where('email', 'omar@example.com')->firstOrFail();
        $this->assertSame($this->datuOdin->id, $omar->city_municipality_id);
        $this->assertSame($this->awangDos->id, $omar->barangay_id);
        $this->assertSame(
            'National Highway, Barangay Awang, Datu Odin Sinsuat, Maguindanao del Norte, BARMM, Philippines',
            $omar->address
        );
    }

    public function test_conservative_legacy_migration_preserves_original_addresses_and_flags_ambiguous_ones(): void
    {
        $fullLegacy = Customer::query()->create([
            'name' => 'Legacy Full',
            'mobile' => '0917 000 0001',
            'address' => 'Bagua (Mother), Cotabato City',
        ]);
        $cityOnlyLegacy = Customer::query()->create([
            'name' => 'Legacy City Only',
            'mobile' => '0917 000 0002',
            'address' => 'Cotabato City',
        ]);
        $unmatchedLegacy = Customer::query()->create([
            'name' => 'Legacy Unmatched',
            'mobile' => '0917 000 0003',
            'address' => 'Old Unrecognized Street 123',
        ]);

        $stats = app(PhilippineAddressService::class)->migrateLegacyCustomerAddresses();

        $this->assertSame(1, $stats['matched_full']);
        $this->assertSame(1, $stats['matched_partial']);
        $this->assertSame(1, $stats['flagged_review']);

        $fullLegacy->refresh();
        $this->assertSame('Bagua (Mother), Cotabato City', $fullLegacy->address);
        $this->assertSame($this->cotabatoCity->id, $fullLegacy->city_municipality_id);
        $this->assertSame($this->baguaMother->id, $fullLegacy->barangay_id);
        $this->assertFalse($fullLegacy->address_needs_review);

        $cityOnlyLegacy->refresh();
        $this->assertSame('Cotabato City', $cityOnlyLegacy->address);
        $this->assertSame($this->cotabatoCity->id, $cityOnlyLegacy->city_municipality_id);
        $this->assertNull($cityOnlyLegacy->barangay_id);
        $this->assertTrue($cityOnlyLegacy->address_needs_review);

        $unmatchedLegacy->refresh();
        $this->assertSame('Old Unrecognized Street 123', $unmatchedLegacy->address);
        $this->assertNull($unmatchedLegacy->city_municipality_id);
        $this->assertTrue($unmatchedLegacy->address_needs_review);
    }

    public function test_reusable_address_picker_renders_across_intake_customers_and_inquiries_forms(): void
    {
        $customer = Customer::query()->create([
            'name' => 'Rendered Customer',
            'mobile' => '0917 999 0000',
            'email' => 'rendered@example.com',
            'address' => 'Barangay Bagua I, Cotabato City, BARMM, Philippines',
            'region_id' => $this->barmm->id,
            'city_municipality_id' => $this->cotabatoCity->id,
            'barangay_id' => $this->baguaI->id,
        ]);

        $inquiry = Inquiry::query()->create([
            'reference_number' => 'INQ-9002',
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => $customer->mobile,
            'device_type' => 'Phone',
            'device_brand' => 'Samsung',
            'device_model' => 'Galaxy A55',
            'issue_category' => 'Battery',
            'problem_description' => 'Swollen battery',
            'status' => Inquiry::STATUS_NEW,
            'access_token_hash' => hash('sha256', 'test-token-9002'),
        ]);

        $this->actingAs($this->technician)
            ->get(route('repairs.create'))
            ->assertOk()
            ->assertSee('Search your city, municipality, or barangay')
            ->assertSee('Street / Purok / Sitio / House Number');

        $this->actingAs($this->technician)
            ->get(route('customers.index', ['view_customer' => $customer->id]))
            ->assertOk()
            ->assertSee('Search your city, municipality, or barangay')
            ->assertSee('Bagua I');

        $this->actingAs($this->technician)
            ->get(route('inquiries.index', ['inquiry' => $inquiry->id]))
            ->assertOk()
            ->assertSee(route('inquiries.convert', $inquiry))
            ->assertDontSee('Search your city, municipality, or barangay');

        $this->followingRedirects()->get(route('inquiries.convert', $inquiry))
            ->assertOk()
            ->assertSee($inquiry->reference_number)
            ->assertSee('Search your city, municipality, or barangay')
            ->assertSee('Bagua I');
    }
}
