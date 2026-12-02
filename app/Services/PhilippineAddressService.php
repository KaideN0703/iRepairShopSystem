<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PsgcBarangay;
use App\Models\PsgcCityMunicipality;
use App\Models\PsgcProvince;
use App\Models\PsgcRegion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PhilippineAddressService
{
    public const MANILA_CITY_PSGC_CODE = '1380600000';

    /**
     * Global intelligent autocomplete across regions, provinces, cities/municipalities, and barangays.
     *
     * @return list<array{
     *     type: string,
     *     id: int,
     *     psgc_code: string,
     *     label: string,
     *     subtitle: string,
     *     classification: ?string,
     *     region_id: int,
     *     region_name: string,
     *     region_short_name: string,
     *     province_id: ?int,
     *     province_name: ?string,
     *     province_applicable: bool,
     *     city_municipality_id: ?int,
     *     city_municipality_name: ?string,
     *     city_is_independent: bool,
     *     barangay_id: ?int,
     *     barangay_name: ?string,
     *     score: int
     * }>
     */
    public function searchGlobal(string $rawQuery, int $limit = 12): array
    {
        $query = $this->normalizeQuery($rawQuery);
        if (mb_strlen($query) < 2) {
            return [];
        }

        $limit = max(1, min($limit, 25));
        $strippedQuery = $this->stripLocationPrefixes($query);
        $tokens = $this->tokenize($strippedQuery);
        $likeFull = '%'.$this->escapeLike($strippedQuery).'%';
        $likeRaw = '%'.$this->escapeLike($query).'%';
        $prefixStem = mb_strlen($strippedQuery) >= 4 ? mb_substr($strippedQuery, 0, 3) : mb_substr($strippedQuery, 0, 2);
        $likeStem = $this->escapeLike($prefixStem).'%';

        $candidates = [];

        // 1. Regions (only ~17 rows total, cheap to inspect and great for BARMM / NCR / Region XII / SOCCSKSARGEN)
        $regions = PsgcRegion::query()->orderBy('name')->get();
        foreach ($regions as $region) {
            $score = $this->scoreRegion($region, $query, $strippedQuery, $tokens);
            if ($score > 0) {
                $candidates[] = $this->formatRegionResult($region, $score);
            }
        }

        // 2. Provinces (only ~82 rows total, fast fuzzy & multi-keyword matching)
        $provinces = PsgcProvince::query()->with('region')->orderBy('name')->get();
        foreach ($provinces as $province) {
            $score = $this->scoreProvince($province, $query, $strippedQuery, $tokens);
            if ($score > 0) {
                $candidates[] = $this->formatProvinceResult($province, $score);
            }
        }

        // 3. Cities & Municipalities (prioritize exact/prefix full-phrase matches, then meaningful token/typo fallback)
        $genericTokens = ['city', 'municipality', 'mun', 'province', 'region'];
        $meaningfulTokens = array_values(array_filter(
            $tokens,
            static fn (string $tok): bool => mb_strlen($tok) >= 2 && ! in_array($tok, $genericTokens, true)
        ));
        $prefixExact = $this->escapeLike($strippedQuery).'%';

        $citiesQuery = PsgcCityMunicipality::query()
            ->with(['region', 'province'])
            ->where(function (Builder $q) use ($likeFull, $likeRaw, $likeStem, $meaningfulTokens, $tokens): void {
                $q->whereRaw('LOWER(name) LIKE ?', [$likeFull])
                    ->orWhereRaw('LOWER(official_name) LIKE ?', [$likeFull])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$likeRaw]);

                if (count($tokens) >= 2) {
                    foreach ($meaningfulTokens as $tok) {
                        $tokLike = '%'.$this->escapeLike($tok).'%';
                        $q->orWhereRaw('LOWER(name) LIKE ?', [$tokLike])
                            ->orWhereRaw('LOWER(official_name) LIKE ?', [$tokLike]);
                    }
                } elseif (mb_strlen($likeStem) >= 4) {
                    // Enables typo-tolerant scoring (e.g., "Cotabto" shares prefix "cot")
                    $q->orWhereRaw('LOWER(name) LIKE ?', [$likeStem]);
                }
            })
            ->orderByRaw(
                'CASE WHEN LOWER(name) = ? OR LOWER(official_name) = ? THEN 0 WHEN LOWER(name) LIKE ? THEN 1 WHEN LOWER(name) LIKE ? THEN 2 ELSE 3 END',
                [$strippedQuery, $strippedQuery, $prefixExact, $likeFull]
            )
            ->orderBy('name')
            ->limit(80)
            ->get();

        foreach ($citiesQuery as $city) {
            $score = $this->scoreCity($city, $query, $strippedQuery, $tokens);
            if ($score > 0) {
                $candidates[] = $this->formatCityResult($city, $score);
            }
        }

        // 4. Barangays (indexed search supporting single keyword, "Brgy Bagua", "Bagua Cotabato", and mild typos)
        $barangays = $this->queryBarangayCandidates($query, $strippedQuery, $tokens, $likeFull, $likeStem);
        foreach ($barangays as $barangay) {
            $score = $this->scoreBarangay($barangay, $query, $strippedQuery, $tokens);
            if ($score > 0) {
                $candidates[] = $this->formatBarangayResult($barangay, $score);
            }
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($b['score'] !== $a['score']) {
                return $b['score'] <=> $a['score'];
            }

            return strcmp($a['label'], $b['label']);
        });

        // Deduplicate by type + id
        $unique = [];
        $seen = [];
        foreach ($candidates as $item) {
            $key = $item['type'].':'.$item['id'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $item;
            if (count($unique) >= $limit) {
                break;
            }
        }

        return $unique;
    }

    /**
     * @return list<array{id: int, psgc_code: string, name: string, short_name: string, region_code_label: ?string, has_provinces: bool}>
     */
    public function searchRegions(?string $rawQuery = null, int $limit = 30): array
    {
        $query = $this->normalizeQuery((string) $rawQuery);
        $tokens = $this->tokenize($query);

        $regions = PsgcRegion::query()
            ->withCount('provinces')
            ->orderBy('name')
            ->get();

        $results = [];
        foreach ($regions as $region) {
            $score = $query === '' ? 100 : $this->scoreRegion($region, $query, $query, $tokens);
            if ($score <= 0) {
                continue;
            }
            $results[] = [
                'id' => $region->id,
                'psgc_code' => $region->psgc_code,
                'name' => $region->name,
                'short_name' => $region->displayLabel(),
                'region_code_label' => $region->region_code_label,
                'has_provinces' => ((int) $region->provinces_count) > 0,
                '_score' => $score,
            ];
        }

        if ($query !== '') {
            usort($results, static fn (array $a, array $b): int => ($b['_score'] <=> $a['_score']) ?: strcmp($a['name'], $b['name']));
        }

        return array_map(static function (array $row): array {
            unset($row['_score']);

            return $row;
        }, array_slice($results, 0, max(1, min($limit, 50))));
    }

    /**
     * @return list<array{id: int, psgc_code: string, name: string, region_id: int, region_name: string, region_short_name: string}>
     */
    public function searchProvinces(int $regionId, ?string $rawQuery = null, int $limit = 50): array
    {
        $query = $this->normalizeQuery((string) $rawQuery);
        $tokens = $this->tokenize($query);

        $provinces = PsgcProvince::query()
            ->with('region')
            ->where('region_id', $regionId)
            ->orderBy('name')
            ->get();

        $results = [];
        foreach ($provinces as $province) {
            $score = $query === '' ? 100 : $this->scoreProvince($province, $query, $query, $tokens);
            if ($score <= 0) {
                continue;
            }
            $results[] = [
                'id' => $province->id,
                'psgc_code' => $province->psgc_code,
                'name' => $province->name,
                'region_id' => $province->region_id,
                'region_name' => $province->region?->name ?? '',
                'region_short_name' => $province->region?->displayLabel() ?? '',
                '_score' => $score,
            ];
        }

        if ($query !== '') {
            usort($results, static fn (array $a, array $b): int => ($b['_score'] <=> $a['_score']) ?: strcmp($a['name'], $b['name']));
        }

        return array_map(static function (array $row): array {
            unset($row['_score']);

            return $row;
        }, array_slice($results, 0, max(1, min($limit, 100))));
    }

    /**
     * @return list<array{
     *     id: int,
     *     psgc_code: string,
     *     name: string,
     *     official_name: string,
     *     classification: ?string,
     *     is_independent: bool,
     *     region_id: int,
     *     region_name: string,
     *     region_short_name: string,
     *     province_id: ?int,
     *     province_name: ?string,
     *     province_applicable: bool,
     *     subtitle: string
     * }>
     */
    public function searchCitiesMunicipalities(?int $regionId = null, ?int $provinceId = null, ?string $rawQuery = null, int $limit = 50): array
    {
        $query = $this->normalizeQuery((string) $rawQuery);
        $strippedQuery = $this->stripLocationPrefixes($query);
        $tokens = $this->tokenize($strippedQuery);

        $builder = PsgcCityMunicipality::query()
            ->with(['region', 'province'])
            ->orderBy('name');

        if ($regionId !== null) {
            $builder->where('region_id', $regionId);
        }

        if ($provinceId !== null) {
            $builder->where('province_id', $provinceId);
        }

        if ($strippedQuery !== '') {
            $like = '%'.$this->escapeLike($strippedQuery).'%';
            $stem = mb_strlen($strippedQuery) >= 4 ? $this->escapeLike(mb_substr($strippedQuery, 0, 3)).'%' : null;
            $builder->where(function (Builder $q) use ($like, $stem): void {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(official_name) LIKE ?', [$like]);
                if ($stem !== null) {
                    $q->orWhereRaw('LOWER(name) LIKE ?', [$stem]);
                }
            });
        }

        $cities = $builder->limit($query === '' ? max(1, min($limit, 200)) : 80)->get();

        $results = [];
        foreach ($cities as $city) {
            $score = $query === '' ? 100 : $this->scoreCity($city, $query, $strippedQuery, $tokens);
            if ($score <= 0) {
                continue;
            }
            $regionShort = $city->region?->displayLabel() ?? '';
            $subtitle = $city->province
                ? $city->province->name.', '.$regionShort
                : ($city->is_independent ? ($city->classification === 'ICC' ? 'Independent Component City · '.$regionShort : $regionShort) : $regionShort);

            $results[] = [
                'id' => $city->id,
                'psgc_code' => $city->psgc_code,
                'name' => $city->name,
                'official_name' => $city->official_name,
                'classification' => $city->classification,
                'is_independent' => $city->is_independent,
                'region_id' => $city->region_id,
                'region_name' => $city->region?->name ?? '',
                'region_short_name' => $regionShort,
                'province_id' => $city->province_id,
                'province_name' => $city->province?->name,
                'province_applicable' => ! $city->is_independent && $city->province_id !== null,
                'subtitle' => $subtitle,
                '_score' => $score,
            ];
        }

        if ($query !== '') {
            usort($results, static fn (array $a, array $b): int => ($b['_score'] <=> $a['_score']) ?: strcmp($a['name'], $b['name']));
        }

        return array_map(static function (array $row): array {
            unset($row['_score']);

            return $row;
        }, array_slice($results, 0, max(1, min($limit, 200))));
    }

    /**
     * @return list<array{
     *     id: int,
     *     psgc_code: string,
     *     name: string,
     *     city_municipality_id: int,
     *     city_municipality_name: string,
     *     province_id: ?int,
     *     province_name: ?string,
     *     region_id: int,
     *     region_name: string,
     *     region_short_name: string,
     *     subtitle: string
     * }>
     */
    public function searchBarangays(int $cityMunicipalityId, ?string $rawQuery = null, int $limit = 60): array
    {
        $city = PsgcCityMunicipality::query()->with(['region', 'province'])->find($cityMunicipalityId);
        if ($city === null) {
            return [];
        }

        $query = $this->normalizeQuery((string) $rawQuery);
        $strippedQuery = $this->stripLocationPrefixes($query);
        $tokens = $this->tokenize($strippedQuery);

        $cityIds = [$city->id];
        if ($city->psgc_code === self::MANILA_CITY_PSGC_CODE) {
            $subMunIds = PsgcCityMunicipality::query()
                ->where('psgc_code', 'LIKE', '13806%')
                ->where('id', '!=', $city->id)
                ->pluck('id')
                ->all();
            if ($subMunIds !== []) {
                $cityIds = array_merge($cityIds, $subMunIds);
            }
        }

        $builder = PsgcBarangay::query()
            ->with(['cityMunicipality.region', 'cityMunicipality.province'])
            ->whereIn('city_municipality_id', $cityIds)
            ->orderBy('name');

        if ($strippedQuery !== '') {
            $like = '%'.$this->escapeLike($strippedQuery).'%';
            $stem = mb_strlen($strippedQuery) >= 4 ? $this->escapeLike(mb_substr($strippedQuery, 0, 3)).'%' : null;
            $builder->where(function (Builder $q) use ($like, $stem): void {
                $q->whereRaw('LOWER(name) LIKE ?', [$like]);
                if ($stem !== null) {
                    $q->orWhereRaw('LOWER(name) LIKE ?', [$stem]);
                }
            });
        }

        $barangays = $builder->limit($query === '' ? max(1, min($limit, 150)) : 120)->get();

        $results = [];
        foreach ($barangays as $barangay) {
            $score = $query === '' ? 100 : $this->scoreBarangay($barangay, $query, $strippedQuery, $tokens);
            if ($score <= 0) {
                continue;
            }
            $ownerCity = $barangay->cityMunicipality;
            $regionShort = $ownerCity?->region?->displayLabel() ?? '';
            $subtitleParts = array_filter([
                $ownerCity?->name,
                $ownerCity?->province?->name,
                $regionShort,
            ]);

            $results[] = [
                'id' => $barangay->id,
                'psgc_code' => $barangay->psgc_code,
                'name' => $barangay->name,
                'city_municipality_id' => $barangay->city_municipality_id,
                'city_municipality_name' => $ownerCity?->name ?? '',
                'province_id' => $ownerCity?->province_id,
                'province_name' => $ownerCity?->province?->name,
                'region_id' => $ownerCity?->region_id ?? $city->region_id,
                'region_name' => $ownerCity?->region?->name ?? '',
                'region_short_name' => $regionShort,
                'subtitle' => implode(', ', $subtitleParts),
                '_score' => $score,
            ];
        }

        if ($query !== '') {
            usort($results, static fn (array $a, array $b): int => ($b['_score'] <=> $a['_score']) ?: strcmp($a['name'], $b['name']));
        }

        return array_map(static function (array $row): array {
            unset($row['_score']);

            return $row;
        }, array_slice($results, 0, max(1, min($limit, 150))));
    }

    /**
     * Format a clean, deduplicated Philippine address string without null/N/A/empty commas.
     */
    public function formatCompleteAddress(
        ?string $streetAddress,
        ?PsgcBarangay $barangay,
        ?PsgcCityMunicipality $cityMunicipality,
        ?PsgcProvince $province,
        ?PsgcRegion $region,
    ): string {
        $parts = [];

        $cleanStreet = trim((string) preg_replace('/\s+/', ' ', (string) $streetAddress));
        if ($cleanStreet !== '' && ! $this->isPlaceholderText($cleanStreet)) {
            $parts[] = rtrim($cleanStreet, ', ');
        }

        if ($barangay !== null && trim($barangay->name) !== '') {
            $brgyName = trim($barangay->name);
            if (! preg_match('/^(barangay|brgy\.?)\b/i', $brgyName)) {
                $brgyName = 'Barangay '.$brgyName;
            } else {
                $brgyName = preg_replace('/^brgy\.?\s+/i', 'Barangay ', $brgyName) ?? $brgyName;
            }
            $parts[] = $brgyName;
        }

        if ($cityMunicipality !== null && trim($cityMunicipality->name) !== '') {
            $parts[] = trim($cityMunicipality->name);
        }

        if (
            $province !== null
            && trim($province->name) !== ''
            && ($cityMunicipality === null || ! $cityMunicipality->is_independent)
        ) {
            $provName = trim($province->name);
            $cityLower = $cityMunicipality !== null ? mb_strtolower(trim($cityMunicipality->name)) : '';
            if ($cityLower !== mb_strtolower($provName)) {
                $parts[] = $provName;
            }
        }

        if ($region !== null) {
            $regionLabel = trim($region->displayLabel());
            if ($regionLabel !== '' && ! $this->isPlaceholderText($regionLabel)) {
                $parts[] = $regionLabel;
            }
        }

        if ($parts !== []) {
            $parts[] = 'Philippines';
        }

        // Deduplicate adjacent identical segments (case-insensitive)
        $deduped = [];
        $prevLower = '';
        foreach ($parts as $part) {
            $cleaned = trim($part, " \t\n\r\0\x0B,");
            if ($cleaned === '' || $this->isPlaceholderText($cleaned)) {
                continue;
            }
            $lower = mb_strtolower($cleaned);
            if ($lower === $prevLower) {
                continue;
            }
            $deduped[] = $cleaned;
            $prevLower = $lower;
        }

        return implode(', ', $deduped);
    }

    /**
     * Strictly validate and resolve PSGC geographic hierarchy from request input.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     has_structured: bool,
     *     region_id: ?int,
     *     province_id: ?int,
     *     city_municipality_id: ?int,
     *     barangay_id: ?int,
     *     street_address: ?string,
     *     formatted_address: ?string,
     *     address_needs_review: bool
     * }
     *
     * @throws ValidationException
     */
    public function validateAndResolve(array $input, bool $requireStructured = false): array
    {
        $regionId = $this->toNullableInt($input['region_id'] ?? null);
        $provinceId = $this->toNullableInt($input['province_id'] ?? null);
        $cityId = $this->toNullableInt($input['city_municipality_id'] ?? null);
        $barangayId = $this->toNullableInt($input['barangay_id'] ?? null);
        $streetAddress = trim((string) ($input['street_address'] ?? '')) ?: null;

        $hasAnyPsgcId = $regionId !== null || $provinceId !== null || $cityId !== null || $barangayId !== null;

        if (! $hasAnyPsgcId) {
            if ($requireStructured) {
                throw ValidationException::withMessages([
                    'city_municipality_id' => 'Please select a valid region, city/municipality, and barangay.',
                ]);
            }

            return [
                'has_structured' => false,
                'region_id' => null,
                'province_id' => null,
                'city_municipality_id' => null,
                'barangay_id' => null,
                'street_address' => $streetAddress,
                'formatted_address' => null,
                'address_needs_review' => false,
            ];
        }

        $errors = [];

        $region = $regionId !== null ? PsgcRegion::query()->find($regionId) : null;
        if ($regionId === null || $region === null) {
            $errors['region_id'] = 'Please select a valid Philippine region.';
        }

        $province = null;
        if ($provinceId !== null) {
            $province = PsgcProvince::query()->find($provinceId);
            if ($province === null) {
                $errors['province_id'] = 'The selected province is invalid.';
            } elseif ($region !== null && $province->region_id !== $region->id) {
                $errors['province_id'] = 'The selected province does not belong to the selected region.';
            }
        }

        $city = $cityId !== null ? PsgcCityMunicipality::query()->with(['region', 'province'])->find($cityId) : null;
        if ($cityId === null || $city === null) {
            $errors['city_municipality_id'] = 'Please select a valid city or municipality.';
        } else {
            if ($region !== null && $city->region_id !== $region->id) {
                $errors['city_municipality_id'] = 'The selected city or municipality does not belong to the selected region.';
            }

            if ($city->is_independent) {
                if ($provinceId !== null) {
                    $errors['province_id'] = "{$city->name} is an independent city/location and does not belong to a province.";
                }
                $province = null;
                $provinceId = null;
            } else {
                if ($city->province_id !== null && $provinceId === null) {
                    $errors['province_id'] = 'Please select the province for the chosen city or municipality.';
                } elseif ($province !== null && $city->province_id !== $province->id) {
                    $errors['city_municipality_id'] = 'The selected city or municipality does not belong to the selected province.';
                }
            }
        }

        $barangay = null;
        if ($barangayId === null) {
            $errors['barangay_id'] = 'Please select a valid barangay.';
        } else {
            $barangay = PsgcBarangay::query()->with('cityMunicipality')->find($barangayId);
            if ($barangay === null) {
                $errors['barangay_id'] = 'Please select a valid barangay.';
            } elseif ($city !== null) {
                $belongsToCity = $barangay->city_municipality_id === $city->id;

                // Allow Manila's official SubMun barangays when Manila parent city (1380600000) is selected
                if (! $belongsToCity && $city->psgc_code === self::MANILA_CITY_PSGC_CODE && str_starts_with($barangay->psgc_code, '13806')) {
                    $belongsToCity = true;
                    if ($barangay->cityMunicipality !== null) {
                        $city = $barangay->cityMunicipality;
                        $cityId = $city->id;
                    }
                }

                if (! $belongsToCity) {
                    $errors['barangay_id'] = 'The selected barangay does not belong to the selected city or municipality.';
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $formatted = $this->formatCompleteAddress($streetAddress, $barangay, $city, $province, $region);

        return [
            'has_structured' => true,
            'region_id' => $region?->id,
            'province_id' => $province?->id,
            'city_municipality_id' => $city?->id,
            'barangay_id' => $barangay?->id,
            'street_address' => $streetAddress,
            'formatted_address' => $formatted,
            'address_needs_review' => false,
        ];
    }

    /**
     * Hydrate an initial address state array from old form input without exposing DB queries in Blade.
     *
     * @param  array<string, mixed>  $oldInput
     * @return array{
     *     region_id: ?int,
     *     region_name: string,
     *     region_short_name: string,
     *     province_id: ?int,
     *     province_name: string,
     *     province_applicable: bool,
     *     city_municipality_id: ?int,
     *     city_municipality_name: string,
     *     city_is_independent: bool,
     *     barangay_id: ?int,
     *     barangay_name: string,
     *     street_address: string,
     *     formatted_address: string,
     *     address_needs_review: bool
     * }
     */
    public function buildInitialPayloadFromOldInput(array $oldInput): array
    {
        $regionId = $this->toNullableInt($oldInput['region_id'] ?? null);
        $provinceId = $this->toNullableInt($oldInput['province_id'] ?? null);
        $cityId = $this->toNullableInt($oldInput['city_municipality_id'] ?? null);
        $barangayId = $this->toNullableInt($oldInput['barangay_id'] ?? null);
        $street = trim((string) ($oldInput['street_address'] ?? ''));

        $region = $regionId !== null ? PsgcRegion::query()->find($regionId) : null;
        $province = $provinceId !== null ? PsgcProvince::query()->find($provinceId) : null;
        $city = $cityId !== null ? PsgcCityMunicipality::query()->find($cityId) : null;
        $barangay = $barangayId !== null ? PsgcBarangay::query()->find($barangayId) : null;

        $cityIsIndependent = (bool) ($city?->is_independent ?? false);
        $provinceApplicable = $city !== null
            ? (! $cityIsIndependent && $city->province_id !== null)
            : ($region === null || $region->short_name !== 'NCR');

        $formatted = $region !== null || $city !== null || $barangay !== null
            ? $this->formatCompleteAddress($street, $barangay, $city, $province, $region)
            : trim((string) ($oldInput['address'] ?? ''));

        return [
            'region_id' => $region?->id,
            'region_name' => $region?->name ?? '',
            'region_short_name' => $region?->displayLabel() ?? '',
            'province_id' => $provinceApplicable ? $province?->id : null,
            'province_name' => $provinceApplicable ? ($province?->name ?? '') : '',
            'province_applicable' => $provinceApplicable,
            'city_municipality_id' => $city?->id,
            'city_municipality_name' => $city?->name ?? '',
            'city_is_independent' => $cityIsIndependent,
            'barangay_id' => $barangay?->id,
            'barangay_name' => $barangay?->name ?? '',
            'street_address' => $street,
            'formatted_address' => $formatted,
            'address_needs_review' => false,
        ];
    }

    /**
     * Conservatively map existing plain-text customer addresses to PSGC IDs without overwriting legacy text.
     *
     * @return array{matched_full: int, matched_partial: int, flagged_review: int, skipped: int}
     */
    public function migrateLegacyCustomerAddresses(): array
    {
        $stats = [
            'matched_full' => 0,
            'matched_partial' => 0,
            'flagged_review' => 0,
            'skipped' => 0,
        ];

        $customers = Customer::query()->whereNull('city_municipality_id')->get();

        foreach ($customers as $customer) {
            $raw = trim((string) ($customer->address ?? ''));
            if ($raw === '') {
                $stats['skipped']++;

                continue;
            }

            $parts = array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $s): bool => $s !== ''));
            if ($parts === []) {
                $stats['skipped']++;

                continue;
            }

            // Try matching a unique city/municipality from the address segments (right-to-left)
            $matchedCity = null;
            $cityPartIndex = null;
            for ($i = count($parts) - 1; $i >= 0; $i--) {
                $segLower = mb_strtolower($parts[$i]);
                if ($segLower === 'philippines') {
                    continue;
                }
                $matches = PsgcCityMunicipality::query()
                    ->whereRaw('LOWER(name) = ?', [$segLower])
                    ->orWhereRaw('LOWER(official_name) = ?', [$segLower])
                    ->get();

                if ($matches->count() === 1) {
                    $matchedCity = $matches->first();
                    $cityPartIndex = $i;
                    break;
                }
            }

            if ($matchedCity === null) {
                $customer->update(['address_needs_review' => true]);
                $stats['flagged_review']++;

                continue;
            }

            $matchedBarangay = null;
            $streetParts = [];

            if ($cityPartIndex !== null && $cityPartIndex > 0) {
                $brgyCandidate = $parts[$cityPartIndex - 1];
                $normalizedBrgy = $this->normalizeLegacyBarangayName($brgyCandidate);

                $brgyMatches = PsgcBarangay::query()
                    ->where('city_municipality_id', $matchedCity->id)
                    ->where(function (Builder $q) use ($normalizedBrgy, $brgyCandidate): void {
                        $q->whereRaw('LOWER(name) = ?', [$normalizedBrgy])
                            ->orWhereRaw('LOWER(name) = ?', [mb_strtolower(trim($brgyCandidate))]);
                    })
                    ->get();

                if ($brgyMatches->count() === 1) {
                    $matchedBarangay = $brgyMatches->first();
                    if ($cityPartIndex >= 2) {
                        $streetParts = array_slice($parts, 0, $cityPartIndex - 1);
                    }
                }
            }

            if ($matchedBarangay !== null) {
                $customer->update([
                    'region_id' => $matchedCity->region_id,
                    'province_id' => $matchedCity->is_independent ? null : $matchedCity->province_id,
                    'city_municipality_id' => $matchedCity->id,
                    'barangay_id' => $matchedBarangay->id,
                    'street_address' => $streetParts !== [] ? implode(', ', $streetParts) : $customer->street_address,
                    'address_needs_review' => false,
                ]);
                $stats['matched_full']++;
            } else {
                $customer->update([
                    'region_id' => $matchedCity->region_id,
                    'province_id' => $matchedCity->is_independent ? null : $matchedCity->province_id,
                    'city_municipality_id' => $matchedCity->id,
                    'address_needs_review' => true,
                ]);
                $stats['matched_partial']++;
            }
        }

        return $stats;
    }

    /**
     * @param  list<string>  $tokens
     * @return Collection<int, PsgcBarangay>
     */
    private function queryBarangayCandidates(string $query, string $strippedQuery, array $tokens, string $likeFull, string $likeStem): Collection
    {
        // Multi-keyword query like "Bagua Cotabato" or "Poblacion Datu Odin"
        if (count($tokens) >= 2) {
            $genericTokens = ['city', 'municipality', 'mun', 'province', 'region'];
            $meaningfulTokens = array_values(array_filter(
                $tokens,
                static fn (string $tok): bool => mb_strlen($tok) >= 2 && ! in_array($tok, $genericTokens, true)
            ));

            $cityMatches = $meaningfulTokens !== []
                ? PsgcCityMunicipality::query()
                    ->where(function (Builder $q) use ($meaningfulTokens): void {
                        foreach ($meaningfulTokens as $tok) {
                            $likeTok = '%'.$this->escapeLike($tok).'%';
                            $q->orWhereRaw('LOWER(name) LIKE ?', [$likeTok])
                                ->orWhereRaw('LOWER(official_name) LIKE ?', [$likeTok]);
                        }
                    })
                    ->limit(40)
                    ->pluck('id')
                    ->all()
                : [];

            $builder = PsgcBarangay::query()
                ->with(['cityMunicipality.region', 'cityMunicipality.province'])
                ->where(function (Builder $q) use ($likeFull, $meaningfulTokens, $cityMatches): void {
                    $q->whereRaw('LOWER(name) LIKE ?', [$likeFull]);

                    if ($cityMatches !== [] && $meaningfulTokens !== []) {
                        $q->orWhere(function (Builder $sub) use ($cityMatches, $meaningfulTokens): void {
                            $sub->whereIn('city_municipality_id', $cityMatches)
                                ->where(function (Builder $nameQ) use ($meaningfulTokens): void {
                                    foreach ($meaningfulTokens as $tok) {
                                        $nameQ->orWhereRaw('LOWER(name) LIKE ?', ['%'.$this->escapeLike($tok).'%']);
                                    }
                                });
                        });
                    }
                })
                ->limit(80);

            return $builder->get();
        }

        // Single-keyword query like "Bagua", "Rosary", "Brgy Poblacion", or typo "Bagau"
        $direct = PsgcBarangay::query()
            ->with(['cityMunicipality.region', 'cityMunicipality.province'])
            ->whereRaw('LOWER(name) LIKE ?', [$likeFull])
            ->orderBy('name')
            ->limit(60)
            ->get();

        if ($direct->isNotEmpty() || mb_strlen($strippedQuery) < 4) {
            return $direct;
        }

        // Mild typo fallback using first 3 characters stem
        return PsgcBarangay::query()
            ->with(['cityMunicipality.region', 'cityMunicipality.province'])
            ->whereRaw('LOWER(name) LIKE ?', [$likeStem])
            ->limit(120)
            ->get();
    }

    /**
     * @param  list<string>  $tokens
     */
    private function scoreRegion(PsgcRegion $region, string $query, string $strippedQuery, array $tokens): int
    {
        $name = mb_strtolower($region->name);
        $short = mb_strtolower((string) ($region->short_name ?? ''));
        $label = mb_strtolower((string) ($region->region_code_label ?? ''));
        $keywords = mb_strtolower((string) ($region->search_keywords ?? ''));

        if ($short !== '' && ($query === $short || $strippedQuery === $short)) {
            return 1020;
        }
        if ($name === $query || ($label !== '' && $query === $label)) {
            return 1010;
        }
        if (($short !== '' && str_starts_with($short, $query)) || str_starts_with($name, $query) || ($label !== '' && str_starts_with($label, $query))) {
            return 840;
        }
        if (str_contains($name, $query) || ($short !== '' && str_contains($short, $query)) || ($keywords !== '' && str_contains($keywords, $query))) {
            return 620;
        }

        if (count($tokens) >= 2) {
            $haystack = trim($name.' '.$short.' '.$label.' '.$keywords);
            if ($this->allTokensMatch($haystack, $tokens)) {
                return 660;
            }
        }

        $fuzzy = $this->fuzzyScore($query, [$short, $name, $label]);

        return $fuzzy > 0 ? $fuzzy : 0;
    }

    /**
     * @param  list<string>  $tokens
     */
    private function scoreProvince(PsgcProvince $province, string $query, string $strippedQuery, array $tokens): int
    {
        $name = mb_strtolower($province->name);
        $regionHaystack = mb_strtolower(($province->region?->name ?? '').' '.($province->region?->short_name ?? ''));

        if ($name === $strippedQuery || $name === $query) {
            return 1030;
        }
        if (str_starts_with($name, $strippedQuery)) {
            return 870;
        }
        if (str_contains($name, $strippedQuery)) {
            return 640;
        }

        if (count($tokens) >= 2 && $this->allTokensMatch($name.' '.$regionHaystack, $tokens) && $this->anyTokenMatches($name, $tokens)) {
            return 760;
        }

        return $this->fuzzyScore($strippedQuery, [$name]);
    }

    /**
     * @param  list<string>  $tokens
     */
    private function scoreCity(PsgcCityMunicipality $city, string $query, string $strippedQuery, array $tokens): int
    {
        $name = mb_strtolower($city->name);
        $official = mb_strtolower($city->official_name);
        $context = mb_strtolower(trim(($city->province?->name ?? '').' '.($city->region?->name ?? '').' '.($city->region?->short_name ?? '')));

        // Exact match gets highest priority (cities slightly above provinces for ambiguous names like "Cotabato")
        if ($name === $query || $name === $strippedQuery || $official === $query || $official === $strippedQuery) {
            return 1060;
        }

        if (str_starts_with($name, $strippedQuery) || str_starts_with($official, $strippedQuery)) {
            // Boost independent cities / cities slightly for prefix matches like "Cota" -> "Cotabato City"
            return $city->is_independent ? 920 : 895;
        }

        if (str_contains($name, $strippedQuery) || str_contains($official, $strippedQuery)) {
            return 670;
        }

        if (count($tokens) >= 2 && $this->allTokensMatch($name.' '.$official.' '.$context, $tokens) && $this->anyTokenMatches($name.' '.$official, $tokens)) {
            return 810;
        }

        return $this->fuzzyScore($strippedQuery, [$name, $official]);
    }

    /**
     * @param  list<string>  $tokens
     */
    private function scoreBarangay(PsgcBarangay $barangay, string $query, string $strippedQuery, array $tokens): int
    {
        $name = mb_strtolower($barangay->name);
        $city = $barangay->cityMunicipality;
        $cityText = mb_strtolower(($city?->name ?? '').' '.($city?->official_name ?? ''));
        $provText = mb_strtolower($city?->province?->name ?? '');
        $regionText = mb_strtolower(($city?->region?->name ?? '').' '.($city?->region?->short_name ?? ''));
        $combined = trim($name.' '.$cityText.' '.$provText.' '.$regionText);

        // Multi-keyword e.g. "Bagua Cotabato" -> barangay matches part AND city/prov/region matches rest
        if (count($tokens) >= 2) {
            if ($this->allTokensMatch($combined, $tokens) && $this->anyTokenMatches($name, $tokens)) {
                $startsFirst = str_starts_with($name, $tokens[0]);

                return $startsFirst ? 960 : 860;
            }
        }

        if ($name === $strippedQuery || $name === $query) {
            return 1000;
        }
        if (str_starts_with($name, $strippedQuery)) {
            return 850;
        }
        if (str_contains($name, $strippedQuery)) {
            return 610;
        }

        return $this->fuzzyScore($strippedQuery, [$name]);
    }

    /**
     * @param  list<string>  $candidates
     */
    private function fuzzyScore(string $needle, array $candidates): int
    {
        $len = mb_strlen($needle);
        if ($len < 4 || $len > 40) {
            return 0;
        }

        $maxDist = $len >= 7 ? 2 : 1;
        $best = 0;

        foreach ($candidates as $target) {
            if ($target === '' || mb_strlen($target) > 60) {
                continue;
            }

            // Compare against full string and against individual words
            $words = array_merge([$target], preg_split('/[\s\-\(\)]+/', $target) ?: []);
            foreach ($words as $word) {
                if ($word === '' || abs(mb_strlen($word) - $len) > $maxDist) {
                    continue;
                }
                $dist = levenshtein($needle, $word);
                if ($dist <= $maxDist) {
                    $score = 420 - ($dist * 80);
                    if ($score > $best) {
                        $best = $score;
                    }
                }
            }
        }

        return $best;
    }

    /**
     * @param  list<string>  $tokens
     */
    private function allTokensMatch(string $haystack, array $tokens): bool
    {
        foreach ($tokens as $tok) {
            if ($tok === '') {
                continue;
            }
            if (! str_contains($haystack, $tok)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $tokens
     */
    private function anyTokenMatches(string $haystack, array $tokens): bool
    {
        foreach ($tokens as $tok) {
            if ($tok !== '' && str_contains($haystack, $tok)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRegionResult(PsgcRegion $region, int $score): array
    {
        $hasProvinces = $region->short_name !== 'NCR';

        return [
            'type' => 'region',
            'id' => $region->id,
            'psgc_code' => $region->psgc_code,
            'label' => $region->displayLabel(),
            'subtitle' => $region->name !== $region->displayLabel() ? 'Region · '.$region->name : 'Region',
            'classification' => 'Region',
            'region_id' => $region->id,
            'region_name' => $region->name,
            'region_short_name' => $region->displayLabel(),
            'province_id' => null,
            'province_name' => null,
            'province_applicable' => $hasProvinces,
            'city_municipality_id' => null,
            'city_municipality_name' => null,
            'city_is_independent' => false,
            'barangay_id' => null,
            'barangay_name' => null,
            'score' => $score,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatProvinceResult(PsgcProvince $province, int $score): array
    {
        $regionShort = $province->region?->displayLabel() ?? '';

        return [
            'type' => 'province',
            'id' => $province->id,
            'psgc_code' => $province->psgc_code,
            'label' => $province->name,
            'subtitle' => 'Province · '.$regionShort,
            'classification' => 'Province',
            'region_id' => $province->region_id,
            'region_name' => $province->region?->name ?? '',
            'region_short_name' => $regionShort,
            'province_id' => $province->id,
            'province_name' => $province->name,
            'province_applicable' => true,
            'city_municipality_id' => null,
            'city_municipality_name' => null,
            'city_is_independent' => false,
            'barangay_id' => null,
            'barangay_name' => null,
            'score' => $score,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCityResult(PsgcCityMunicipality $city, int $score): array
    {
        $regionShort = $city->region?->displayLabel() ?? '';
        $subtitle = $city->province
            ? $city->province->name.', '.$regionShort
            : $regionShort;

        return [
            'type' => 'city_municipality',
            'id' => $city->id,
            'psgc_code' => $city->psgc_code,
            'label' => $city->name,
            'subtitle' => $subtitle,
            'classification' => $city->classification,
            'region_id' => $city->region_id,
            'region_name' => $city->region?->name ?? '',
            'region_short_name' => $regionShort,
            'province_id' => $city->is_independent ? null : $city->province_id,
            'province_name' => $city->is_independent ? null : $city->province?->name,
            'province_applicable' => ! $city->is_independent && $city->province_id !== null,
            'city_municipality_id' => $city->id,
            'city_municipality_name' => $city->name,
            'city_is_independent' => $city->is_independent,
            'barangay_id' => null,
            'barangay_name' => null,
            'score' => $score,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatBarangayResult(PsgcBarangay $barangay, int $score): array
    {
        $city = $barangay->cityMunicipality;
        $regionShort = $city?->region?->displayLabel() ?? '';
        $subtitleParts = array_filter([
            $city?->name,
            $city && ! $city->is_independent ? $city->province?->name : null,
            $regionShort,
        ]);

        return [
            'type' => 'barangay',
            'id' => $barangay->id,
            'psgc_code' => $barangay->psgc_code,
            'label' => $barangay->name,
            'subtitle' => implode(', ', $subtitleParts),
            'classification' => 'Barangay',
            'region_id' => $city?->region_id ?? 0,
            'region_name' => $city?->region?->name ?? '',
            'region_short_name' => $regionShort,
            'province_id' => ($city && ! $city->is_independent) ? $city->province_id : null,
            'province_name' => ($city && ! $city->is_independent) ? $city->province?->name : null,
            'province_applicable' => $city !== null && ! $city->is_independent && $city->province_id !== null,
            'city_municipality_id' => $barangay->city_municipality_id,
            'city_municipality_name' => $city?->name ?? '',
            'city_is_independent' => (bool) ($city?->is_independent ?? false),
            'barangay_id' => $barangay->id,
            'barangay_name' => $barangay->name,
            'score' => $score,
        ];
    }

    private function normalizeQuery(string $raw): string
    {
        $cleaned = trim((string) preg_replace('/[\s,]+/', ' ', $raw));

        return mb_strtolower($cleaned);
    }

    private function stripLocationPrefixes(string $query): string
    {
        $stripped = preg_replace('/^(barangay|brgy\.?|municipality of|city of)\s+/i', '', $query) ?? $query;

        return trim($stripped) !== '' ? trim($stripped) : $query;
    }

    /**
     * @return list<string>
     */
    private function tokenize(string $query): array
    {
        if ($query === '') {
            return [];
        }

        $parts = preg_split('/[\s\-\/]+/', $query) ?: [];
        $stopWords = ['of', 'the', 'brgy', 'brgy.', 'barangay'];

        $tokens = [];
        foreach ($parts as $part) {
            $p = trim($part);
            if ($p === '' || in_array($p, $stopWords, true)) {
                continue;
            }
            $tokens[] = $p;
        }

        return array_values(array_unique($tokens));
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function isPlaceholderText(string $value): bool
    {
        return in_array(mb_strtolower(trim($value)), ['n/a', 'na', 'null', 'undefined', 'none', 'not applicable'], true);
    }

    private function toNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }
        if (is_numeric($value)) {
            $int = (int) $value;

            return $int > 0 ? $int : null;
        }

        return null;
    }

    private function normalizeLegacyBarangayName(string $raw): string
    {
        $lower = mb_strtolower(trim($raw));
        $lower = preg_replace('/^(barangay|brgy\.?)\s+/i', '', $lower) ?? $lower;
        // Handle local Cotabato naming like "Bagua (Mother)" or "Bagua Mother" -> "bagua"
        $lower = preg_replace('/\s*\(mother\)\s*$/i', '', $lower) ?? $lower;
        $lower = preg_replace('/\s+mother$/i', '', $lower) ?? $lower;

        return trim($lower);
    }
}
