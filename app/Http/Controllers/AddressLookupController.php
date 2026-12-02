<?php

namespace App\Http\Controllers;

use App\Services\PhilippineAddressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddressLookupController extends Controller
{
    public function __construct(
        public PhilippineAddressService $addressService,
    ) {}

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:25'],
        ]);

        $query = trim((string) ($validated['q'] ?? ''));
        $limit = (int) ($validated['limit'] ?? 12);

        if (mb_strlen($query) < 2) {
            return response()->json([
                'data' => [],
                'meta' => [
                    'query' => $query,
                    'min_length' => 2,
                ],
            ]);
        }

        return response()->json([
            'data' => $this->addressService->searchGlobal($query, $limit),
            'meta' => [
                'query' => $query,
            ],
        ]);
    }

    public function regions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        return response()->json([
            'data' => $this->addressService->searchRegions(
                $validated['q'] ?? null,
                (int) ($validated['limit'] ?? 30)
            ),
        ]);
    }

    public function provinces(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'region_id' => ['required', 'integer', 'exists:psgc_regions,id'],
            'q' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $provinces = $this->addressService->searchProvinces(
            (int) $validated['region_id'],
            $validated['q'] ?? null,
            (int) ($validated['limit'] ?? 50)
        );

        return response()->json([
            'data' => $provinces,
            'meta' => [
                'province_applicable' => $provinces !== [] || (($validated['q'] ?? '') !== ''),
            ],
        ]);
    }

    public function cities(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'region_id' => ['nullable', 'integer', 'exists:psgc_regions,id'],
            'province_id' => ['nullable', 'integer', 'exists:psgc_provinces,id'],
            'q' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        return response()->json([
            'data' => $this->addressService->searchCitiesMunicipalities(
                isset($validated['region_id']) ? (int) $validated['region_id'] : null,
                isset($validated['province_id']) ? (int) $validated['province_id'] : null,
                $validated['q'] ?? null,
                (int) ($validated['limit'] ?? 80)
            ),
        ]);
    }

    public function barangays(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'city_municipality_id' => ['required', 'integer', 'exists:psgc_cities_municipalities,id'],
            'q' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:150'],
        ]);

        return response()->json([
            'data' => $this->addressService->searchBarangays(
                (int) $validated['city_municipality_id'],
                $validated['q'] ?? null,
                (int) ($validated['limit'] ?? 80)
            ),
        ]);
    }
}
