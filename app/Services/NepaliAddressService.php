<?php

namespace App\Services;

use Khanaldpk\NepaliAddress\Facades\NepaliAddress;

class NepaliAddressService
{
    public function getProvinces(): array
    {
        return array_map(function (array $item): array {
            $id = (int) ($item['province_id'] ?? $item['id'] ?? 0);

            return [
                ...$item,
                'id' => $id,
                'province_id' => $id,
            ];
        }, NepaliAddress::getProvinces());
    }

    public function getDistricts(?int $provinceId = null): array
    {
        return array_map(function (array $item): array {
            $id = (int) ($item['district_id'] ?? $item['id'] ?? 0);

            return [
                ...$item,
                'id' => $id,
                'district_id' => $id,
                'province_id' => (int) ($item['province_id'] ?? 0),
            ];
        }, NepaliAddress::getDistricts($provinceId));
    }

    public function getLocalBodies(?int $districtId = null): array
    {
        return array_map(function (array $item): array {
            $id = (int) ($item['municipality_id'] ?? $item['id'] ?? 0);

            return [
                ...$item,
                'id' => $id,
                'municipality_id' => $id,
                'district_id' => (int) ($item['district_id'] ?? 0),
            ];
        }, NepaliAddress::getLocalBodies($districtId));
    }

    /**
     * Suggest Nepali addresses matching a search query (municipality, district, or province).
     *
     * @return array<int, array<string, mixed>>
     */
    public function suggest(string $query, int $limit = 15): array
    {
        $needle = mb_strtolower(trim($query));
        if ($needle === '') {
            return [];
        }

        $provinces = collect($this->getProvinces())->keyBy('id');
        $districts = collect($this->getDistricts())->keyBy('id');
        $localBodies = $this->getLocalBodies();

        $results = [];

        foreach ($localBodies as $body) {
            $district = $districts->get((int) ($body['district_id'] ?? 0));
            $province = $district ? $provinces->get((int) ($district['province_id'] ?? 0)) : null;

            $bodyName = $body['name'] ?? '';
            $districtName = $district['name'] ?? '';
            $provinceName = $province['name'] ?? '';

            $fullLabel = trim("{$bodyName}, {$districtName}, {$provinceName}", ', ');

            if (str_contains(mb_strtolower($fullLabel), $needle)) {
                $results[] = [
                    'province_id' => $province['id'] ?? null,
                    'province_name' => $provinceName,
                    'district_id' => $district['id'] ?? null,
                    'district_name' => $districtName,
                    'municipality_id' => $body['id'] ?? null,
                    'municipality_name' => $bodyName,
                    'full_address' => $fullLabel,
                ];

                if (count($results) >= $limit) {
                    break;
                }
            }
        }

        return $results;
    }
}
