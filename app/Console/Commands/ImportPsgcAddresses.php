<?php

namespace App\Console\Commands;

use App\Models\PsgcBarangay;
use App\Models\PsgcCityMunicipality;
use App\Models\PsgcProvince;
use App\Models\PsgcRegion;
use App\Models\PsgcSyncLog;
use App\Services\PhilippineAddressService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ImportPsgcAddresses extends Command
{
    protected $signature = 'psgc:import
        {--source=https://psgc.cloud/api : Base URL of the PSGC API}
        {--from-file= : Import from a previously saved local PSGC JSON snapshot file}
        {--save-snapshot= : Save the downloaded raw dataset to a local JSON file}
        {--migrate-customers : Conservatively map existing legacy plain-text customer addresses to PSGC IDs}';

    protected $description = 'Import or synchronize the official Philippine Standard Geographic Code (PSGC) dataset into local database tables without overwriting customer addresses.';

    /**
     * Official Philippine Independent Component Cities (RA 7160) whose 10-digit PSGC codes
     * share a provincial prefix statistically but are administratively independent of any province.
     *
     * @var list<string>
     */
    private const INDEPENDENT_COMPONENT_CITY_CODES = [
        '1908703000', // Cotabato City (BARMM)
        '0105518000', // Dagupan City (Region I)
        '0203135000', // Santiago City (Region II)
        '0501724000', // Naga City (Region V)
        '0803738000', // Ormoc City (Region VIII)
    ];

    /**
     * Official short names, labels, and search aliases for Philippine regions keyed by 10-digit PSGC code.
     *
     * @var array<string, array{short_name: string, region_code_label: string, keywords: string}>
     */
    private const REGION_METADATA = [
        '0100000000' => ['short_name' => 'Ilocos Region', 'region_code_label' => 'Region I', 'keywords' => 'region 1 region i ilocos region'],
        '0200000000' => ['short_name' => 'Cagayan Valley', 'region_code_label' => 'Region II', 'keywords' => 'region 2 region ii cagayan valley'],
        '0300000000' => ['short_name' => 'Central Luzon', 'region_code_label' => 'Region III', 'keywords' => 'region 3 region iii central luzon'],
        '0400000000' => ['short_name' => 'CALABARZON', 'region_code_label' => 'Region IV-A', 'keywords' => 'region 4a region iv-a calabarzon southern tagalog'],
        '1700000000' => ['short_name' => 'MIMAROPA', 'region_code_label' => 'MIMAROPA Region', 'keywords' => 'region 4b region iv-b mimaropa southwestern tagalog'],
        '0500000000' => ['short_name' => 'Bicol Region', 'region_code_label' => 'Region V', 'keywords' => 'region 5 region v bicol region'],
        '0600000000' => ['short_name' => 'Western Visayas', 'region_code_label' => 'Region VI', 'keywords' => 'region 6 region vi western visayas'],
        '0700000000' => ['short_name' => 'Central Visayas', 'region_code_label' => 'Region VII', 'keywords' => 'region 7 region vii central visayas'],
        '0800000000' => ['short_name' => 'Eastern Visayas', 'region_code_label' => 'Region VIII', 'keywords' => 'region 8 region viii eastern visayas'],
        '0900000000' => ['short_name' => 'Zamboanga Peninsula', 'region_code_label' => 'Region IX', 'keywords' => 'region 9 region ix zamboanga peninsula'],
        '1000000000' => ['short_name' => 'Northern Mindanao', 'region_code_label' => 'Region X', 'keywords' => 'region 10 region x northern mindanao'],
        '1100000000' => ['short_name' => 'Davao Region', 'region_code_label' => 'Region XI', 'keywords' => 'region 11 region xi davao region'],
        '1200000000' => ['short_name' => 'SOCCSKSARGEN', 'region_code_label' => 'Region XII', 'keywords' => 'region 12 region xii soccsksargen central mindanao'],
        '1300000000' => ['short_name' => 'NCR', 'region_code_label' => 'NCR', 'keywords' => 'ncr national capital region metro manila'],
        '1400000000' => ['short_name' => 'CAR', 'region_code_label' => 'CAR', 'keywords' => 'car cordillera administrative region'],
        '1600000000' => ['short_name' => 'Caraga', 'region_code_label' => 'Region XIII', 'keywords' => 'region 13 region xiii caraga'],
        '1900000000' => ['short_name' => 'BARMM', 'region_code_label' => 'BARMM', 'keywords' => 'barmm bangsamoro autonomous region in muslim mindanao armm'],
    ];

    public function handle(PhilippineAddressService $addressService): int
    {
        $fromFile = $this->option('from-file');
        $sourceBase = rtrim((string) $this->option('source'), '/');

        try {
            $payload = is_string($fromFile) && $fromFile !== ''
                ? $this->loadFromSnapshot($fromFile)
                : $this->downloadFromApi($sourceBase);
        } catch (\Throwable $e) {
            $this->error('Failed to load PSGC dataset: '.$e->getMessage());

            return self::FAILURE;
        }

        $saveSnapshot = $this->option('save-snapshot');
        if (is_string($saveSnapshot) && $saveSnapshot !== '') {
            $dir = dirname($saveSnapshot);
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($saveSnapshot, json_encode($payload, JSON_UNESCAPED_UNICODE));
            $this->info("Saved PSGC snapshot to {$saveSnapshot}.");
        }

        $this->info('Upserting PSGC geographic tables (preserving existing customer records)...');

        $counts = DB::transaction(function () use ($payload): array {
            $now = now();

            // 1. Regions
            $regionRows = [];
            foreach ($payload['regions'] as $row) {
                $code = $this->cleanCode((string) ($row['code'] ?? ''));
                $name = $this->cleanName((string) ($row['name'] ?? ''));
                if ($code === '' || $name === '') {
                    continue;
                }
                $meta = self::REGION_METADATA[$code] ?? null;
                $regionRows[] = [
                    'psgc_code' => $code,
                    'name' => $name,
                    'short_name' => $meta['short_name'] ?? $name,
                    'region_code_label' => $meta['region_code_label'] ?? null,
                    'search_keywords' => $meta['keywords'] ?? mb_strtolower($name),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            PsgcRegion::query()->upsert(
                $regionRows,
                ['psgc_code'],
                ['name', 'short_name', 'region_code_label', 'search_keywords', 'updated_at']
            );

            $regionIdByPrefix = [];
            foreach (PsgcRegion::query()->get(['id', 'psgc_code']) as $region) {
                $regionIdByPrefix[substr($region->psgc_code, 0, 2)] = $region->id;
            }

            // 2. Provinces
            $provinceRows = [];
            foreach ($payload['provinces'] as $row) {
                $code = $this->cleanCode((string) ($row['code'] ?? ''));
                $name = $this->cleanName((string) ($row['name'] ?? ''));
                $regionId = $regionIdByPrefix[substr($code, 0, 2)] ?? null;
                if ($code === '' || $name === '' || $regionId === null) {
                    continue;
                }
                $provinceRows[] = [
                    'psgc_code' => $code,
                    'name' => $name,
                    'region_id' => $regionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            PsgcProvince::query()->upsert(
                $provinceRows,
                ['psgc_code'],
                ['name', 'region_id', 'updated_at']
            );

            $provinceIdByPrefix = [];
            foreach (PsgcProvince::query()->get(['id', 'psgc_code']) as $province) {
                $provinceIdByPrefix[substr($province->psgc_code, 0, 5)] = $province->id;
            }

            // 3. Cities & Municipalities
            $cityRows = [];
            foreach ($payload['cities_municipalities'] as $row) {
                $code = $this->cleanCode((string) ($row['code'] ?? ''));
                $officialName = $this->cleanName((string) ($row['name'] ?? ''));
                $rawType = trim((string) ($row['type'] ?? ''));
                $regionPrefix = substr($code, 0, 2);
                $provincePrefix = substr($code, 0, 5);
                $regionId = $regionIdByPrefix[$regionPrefix] ?? null;

                if ($code === '' || $officialName === '' || $regionId === null) {
                    continue;
                }

                $isIcc = in_array($code, self::INDEPENDENT_COMPONENT_CITY_CODES, true);
                $matchedProvinceId = $provinceIdByPrefix[$provincePrefix] ?? null;
                $isIndependent = $isIcc || $matchedProvinceId === null || $regionPrefix === '13';
                $provinceId = $isIndependent ? null : $matchedProvinceId;

                $classification = match (true) {
                    $isIcc => 'ICC',
                    $rawType === 'SubMun' => 'SubMun',
                    $rawType === 'SGU' => 'SGU',
                    $rawType === 'Mun' => 'Mun',
                    $isIndependent && $rawType === 'City' => 'HUC',
                    $rawType === 'City' => 'CC',
                    default => $rawType !== '' ? $rawType : 'Mun',
                };

                $displayName = $this->formatCityDisplayName($officialName, $classification, $code);

                $cityRows[] = [
                    'psgc_code' => $code,
                    'name' => $displayName,
                    'official_name' => $officialName,
                    'classification' => $classification,
                    'is_independent' => $isIndependent,
                    'zip_code' => trim((string) ($row['zip_code'] ?? '')) ?: null,
                    'region_id' => $regionId,
                    'province_id' => $provinceId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($cityRows, 400) as $chunk) {
                PsgcCityMunicipality::query()->upsert(
                    $chunk,
                    ['psgc_code'],
                    ['name', 'official_name', 'classification', 'is_independent', 'zip_code', 'region_id', 'province_id', 'updated_at']
                );
            }

            $cityIdByPrefix7 = [];
            $cityIdByPrefix5 = [];
            foreach (PsgcCityMunicipality::query()->get(['id', 'psgc_code']) as $city) {
                $cityIdByPrefix7[substr($city->psgc_code, 0, 7)] = $city->id;
                if (str_ends_with($city->psgc_code, '00000')) {
                    $cityIdByPrefix5[substr($city->psgc_code, 0, 5)] = $city->id;
                }
            }

            // 4. Barangays (chunked upsert for SQLite & MySQL speed and parameter limits)
            $barangayRows = [];
            $seenCodes = [];
            foreach ($payload['barangays'] as $row) {
                $code = $this->cleanCode((string) ($row['code'] ?? ''));
                $name = $this->cleanName((string) ($row['name'] ?? ''));
                if ($code === '' || $name === '' || isset($seenCodes[$code])) {
                    continue;
                }

                $cityId = $cityIdByPrefix7[substr($code, 0, 7)]
                    ?? $cityIdByPrefix5[substr($code, 0, 5)]
                    ?? null;

                if ($cityId === null) {
                    continue;
                }

                $seenCodes[$code] = true;
                $barangayRows[] = [
                    'psgc_code' => $code,
                    'name' => $name,
                    'city_municipality_id' => $cityId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if (count($barangayRows) >= 500) {
                    PsgcBarangay::query()->upsert(
                        $barangayRows,
                        ['psgc_code'],
                        ['name', 'city_municipality_id', 'updated_at']
                    );
                    $barangayRows = [];
                }
            }

            if ($barangayRows !== []) {
                PsgcBarangay::query()->upsert(
                    $barangayRows,
                    ['psgc_code'],
                    ['name', 'city_municipality_id', 'updated_at']
                );
            }

            $summary = [
                'regions' => PsgcRegion::query()->count(),
                'provinces' => PsgcProvince::query()->count(),
                'cities_municipalities' => PsgcCityMunicipality::query()->count(),
                'barangays' => PsgcBarangay::query()->count(),
            ];

            PsgcSyncLog::query()->create([
                'dataset_version' => (string) ($payload['dataset_version'] ?? 'PSGC Cloud v2.1.0 (PSA 10-Digit PSGC)'),
                'source' => (string) ($payload['source'] ?? 'https://psgc.cloud/api'),
                'regions_count' => $summary['regions'],
                'provinces_count' => $summary['provinces'],
                'cities_municipalities_count' => $summary['cities_municipalities'],
                'barangays_count' => $summary['barangays'],
                'imported_at' => $now,
                'notes' => 'Non-destructive chunked PSGC synchronization preserving customer records.',
            ]);

            return $summary;
        });

        $this->info("PSGC import complete: {$counts['regions']} regions, {$counts['provinces']} provinces, {$counts['cities_municipalities']} cities/municipalities, {$counts['barangays']} barangays.");

        if ((bool) $this->option('migrate-customers')) {
            $migrationStats = $addressService->migrateLegacyCustomerAddresses();
            $this->info(
                "Legacy customer migration: {$migrationStats['matched_full']} full matches, "
                ."{$migrationStats['matched_partial']} partial (city-only, flagged for review), "
                ."{$migrationStats['flagged_review']} unmatched (flagged for review), "
                ."{$migrationStats['skipped']} skipped."
            );
        }

        return self::SUCCESS;
    }

    /**
     * @return array{dataset_version: string, source: string, regions: list<array<string, mixed>>, provinces: list<array<string, mixed>>, cities_municipalities: list<array<string, mixed>>, barangays: list<array<string, mixed>>}
     */
    private function downloadFromApi(string $baseUrl): array
    {
        $this->info("Fetching PSGC regions, provinces, and cities/municipalities from {$baseUrl}...");

        $regions = $this->getJson("{$baseUrl}/regions");
        $provinces = $this->getJson("{$baseUrl}/provinces");
        $cities = $this->getJson("{$baseUrl}/cities-municipalities");

        $barangays = [];
        $totalRegions = count($regions);
        foreach ($regions as $idx => $region) {
            $code = $this->cleanCode((string) ($region['code'] ?? ''));
            $name = $this->cleanName((string) ($region['name'] ?? ''));
            if ($code === '') {
                continue;
            }
            $n = $idx + 1;
            $this->line("  [{$n}/{$totalRegions}] Fetching barangays for {$name} ({$code})...");
            $regionBarangays = $this->getJson("{$baseUrl}/regions/{$code}/barangays");
            foreach ($regionBarangays as $b) {
                $barangays[] = $b;
            }
        }

        return [
            'dataset_version' => 'PSGC Cloud v2.1.0 (PSA 10-Digit PSGC)',
            'source' => $baseUrl,
            'regions' => $regions,
            'provinces' => $provinces,
            'cities_municipalities' => $cities,
            'barangays' => $barangays,
        ];
    }

    /**
     * @return array{dataset_version: string, source: string, regions: list<array<string, mixed>>, provinces: list<array<string, mixed>>, cities_municipalities: list<array<string, mixed>>, barangays: list<array<string, mixed>>}
     */
    private function loadFromSnapshot(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("Snapshot file not found: {$path}");
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded) || ! isset($decoded['regions'], $decoded['provinces'], $decoded['cities_municipalities'], $decoded['barangays'])) {
            throw new RuntimeException("Invalid PSGC snapshot structure in {$path}");
        }

        return $decoded;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getJson(string $url): array
    {
        $response = Http::timeout(45)
            ->retry(3, 500)
            ->withHeaders(['User-Agent' => 'iRepairLink-PSGC-Sync/1.0'])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("HTTP {$response->status()} fetching {$url}");
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException("Unexpected JSON payload from {$url}");
        }

        if (isset($json['data']) && is_array($json['data'])) {
            return array_values($json['data']);
        }

        return array_values($json);
    }

    private function cleanCode(string $code): string
    {
        return preg_replace('/\D+/', '', trim($code)) ?? '';
    }

    private function cleanName(string $name): string
    {
        $trimmed = trim((string) preg_replace('/\s+/', ' ', $name));
        // Repair double-encoded UTF-8 sequences like "Las PiÃ±as" -> "Las Piñas"
        if (str_contains($trimmed, 'Ã')) {
            $repaired = @mb_convert_encoding($trimmed, 'ISO-8859-1', 'UTF-8');
            if (is_string($repaired) && mb_check_encoding($repaired, 'UTF-8') && ! str_contains($repaired, 'Ã')) {
                $trimmed = $repaired;
            }
        }

        return trim($trimmed);
    }

    private function formatCityDisplayName(string $officialName, string $classification, string $psgcCode): string
    {
        if ($psgcCode === PhilippineAddressService::MANILA_CITY_PSGC_CODE) {
            return 'Manila';
        }

        if ($classification === 'SubMun' && str_starts_with($psgcCode, '13806')) {
            return $officialName.' (Manila)';
        }

        if (preg_match('/^City of (.+)$/i', $officialName, $matches) === 1) {
            return trim($matches[1]).' City';
        }

        return $officialName;
    }
}
