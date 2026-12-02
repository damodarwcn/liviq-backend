<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Controller;
use App\Services\NepaliAddressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Shared - Nepali Addresses
 */
class AddressController extends Controller
{
    public function __construct(protected NepaliAddressService $addressService) {}

    public function provinces(): JsonResponse
    {
        return response()->json(['data' => $this->addressService->getProvinces()]);
    }

    public function districts(Request $request): JsonResponse
    {
        $provinceId = $request->integer('province_id') ?: null;

        return response()->json(['data' => $this->addressService->getDistricts($provinceId)]);
    }

    public function localBodies(Request $request): JsonResponse
    {
        $districtId = $request->integer('district_id') ?: null;

        return response()->json(['data' => $this->addressService->getLocalBodies($districtId)]);
    }

    /**
     * Suggest Nepali addresses for autocomplete inputs.
     */
    public function suggest(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', '');
        $limit = min(max($request->integer('limit', 15), 1), 30);

        return response()->json(['data' => $this->addressService->suggest($q, $limit)]);
    }
}
