<?php

namespace App\Services;

use App\Models\RealstateAccount;
use App\Models\RealstateAgencyMessage;
use App\Models\RealstateAgent;
use App\Models\RealstateAgentActivity;
use App\Models\RealstateProperty;
use App\Models\RealstatePropertyType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RealstateService
{
    public function ensureDefaultPropertyTypes(): void
    {
        if (RealstatePropertyType::count() > 0) {
            return;
        }

        $defaults = [
            [
                'name' => 'House / Villa',
                'slug' => 'house-villa',
                'icon' => 'Home',
                'description' => 'Independent residential houses, bungalows, and villas.',
                'sort_order' => 1,
                'fields_schema' => [
                    ['key' => 'bedrooms', 'label' => 'Bedrooms', 'field_type' => 'number', 'unit' => 'Rooms', 'is_required' => true, 'placeholder' => 'e.g. 4'],
                    ['key' => 'bathrooms', 'label' => 'Bathrooms', 'field_type' => 'number', 'unit' => 'Rooms', 'is_required' => true, 'placeholder' => 'e.g. 3'],
                    ['key' => 'total_floors', 'label' => 'Total Floors', 'field_type' => 'number', 'unit' => 'Floors', 'is_required' => false, 'placeholder' => 'e.g. 2.5'],
                    ['key' => 'land_area', 'label' => 'Land Area', 'field_type' => 'text', 'unit' => 'Aana / Sq.ft', 'is_required' => true, 'placeholder' => 'e.g. 4 Aana 2 Paisa'],
                    ['key' => 'built_up_area', 'label' => 'Built-up Area', 'field_type' => 'text', 'unit' => 'Sq.ft', 'is_required' => false, 'placeholder' => 'e.g. 2400'],
                    ['key' => 'road_access', 'label' => 'Road Access', 'field_type' => 'text', 'unit' => 'Feet', 'is_required' => false, 'placeholder' => 'e.g. 20 ft Pitched'],
                    ['key' => 'facing', 'label' => 'Facing Direction', 'field_type' => 'select', 'options' => ['East', 'North', 'South', 'West', 'North-East', 'South-East'], 'is_required' => false],
                    ['key' => 'furnishing', 'label' => 'Furnishing', 'field_type' => 'select', 'options' => ['Unfurnished', 'Semi-Furnished', 'Fully Furnished'], 'is_required' => false],
                    ['key' => 'parking', 'label' => 'Parking Spaces', 'field_type' => 'text', 'unit' => 'Vehicles', 'is_required' => false, 'placeholder' => 'e.g. 2 Cars, 4 Bikes'],
                ],
            ],
            [
                'name' => 'Apartment / Flat',
                'slug' => 'apartment-flat',
                'icon' => 'Building',
                'description' => 'Residential apartments, flats, and penthouses.',
                'sort_order' => 2,
                'fields_schema' => [
                    ['key' => 'bhk', 'label' => 'Configuration (BHK)', 'field_type' => 'select', 'options' => ['1 BHK', '2 BHK', '3 BHK', '4 BHK', 'Studio', 'Penthouse'], 'is_required' => true],
                    ['key' => 'floor_number', 'label' => 'Floor Number', 'field_type' => 'number', 'unit' => 'Floor', 'is_required' => false, 'placeholder' => 'e.g. 5'],
                    ['key' => 'carpet_area', 'label' => 'Carpet Area', 'field_type' => 'number', 'unit' => 'Sq.ft', 'is_required' => true, 'placeholder' => 'e.g. 1250'],
                    ['key' => 'bathrooms', 'label' => 'Bathrooms', 'field_type' => 'number', 'is_required' => false, 'placeholder' => 'e.g. 2'],
                    ['key' => 'elevator', 'label' => 'Elevator / Lift', 'field_type' => 'select', 'options' => ['Yes', 'No'], 'is_required' => false],
                    ['key' => 'furnishing', 'label' => 'Furnishing', 'field_type' => 'select', 'options' => ['Unfurnished', 'Semi-Furnished', 'Fully Furnished'], 'is_required' => false],
                ],
            ],
            [
                'name' => 'Commercial Building',
                'slug' => 'commercial-building',
                'icon' => 'Building2',
                'description' => 'Multi-storey commercial complexes, corporate buildings, and retail plazas.',
                'sort_order' => 3,
                'fields_schema' => [
                    ['key' => 'total_floors', 'label' => 'Number of Floors', 'field_type' => 'number', 'unit' => 'Floors', 'is_required' => true, 'placeholder' => 'e.g. 6'],
                    ['key' => 'built_up_area', 'label' => 'Total Built-up Area', 'field_type' => 'number', 'unit' => 'Sq.ft', 'is_required' => true, 'placeholder' => 'e.g. 12000'],
                    ['key' => 'elevator_count', 'label' => 'Elevators', 'field_type' => 'number', 'is_required' => false, 'placeholder' => 'e.g. 2'],
                    ['key' => 'power_backup', 'label' => 'Generator / Power Backup', 'field_type' => 'select', 'options' => ['Full Backup', 'Partial Backup', 'None'], 'is_required' => false],
                    ['key' => 'parking_capacity', 'label' => 'Basement / Parking Capacity', 'field_type' => 'text', 'is_required' => false, 'placeholder' => 'e.g. 15 Cars'],
                    ['key' => 'fire_safety', 'label' => 'Fire Safety Certified', 'field_type' => 'select', 'options' => ['Yes', 'No'], 'is_required' => false],
                ],
            ],
            [
                'name' => 'Land / Plot',
                'slug' => 'land-plot',
                'icon' => 'MapPin',
                'description' => 'Residential, commercial, or agricultural land plots.',
                'sort_order' => 4,
                'fields_schema' => [
                    ['key' => 'land_area', 'label' => 'Total Land Area', 'field_type' => 'text', 'unit' => 'Aana / Ropani / Kattha', 'is_required' => true, 'placeholder' => 'e.g. 6 Aana'],
                    ['key' => 'road_width', 'label' => 'Road Access Width', 'field_type' => 'text', 'unit' => 'Feet', 'is_required' => true, 'placeholder' => 'e.g. 16 ft Gravel / Pitched'],
                    ['key' => 'facing', 'label' => 'Facing Direction', 'field_type' => 'select', 'options' => ['East', 'North', 'South', 'West', 'Corner Plot'], 'is_required' => false],
                    ['key' => 'zoning', 'label' => 'Land Usage / Zoning', 'field_type' => 'select', 'options' => ['Residential', 'Commercial', 'Mixed Use', 'Agricultural'], 'is_required' => false],
                    ['key' => 'utilities', 'label' => 'Water & Electricity', 'field_type' => 'select', 'options' => ['Available', 'Nearby', 'Not Available'], 'is_required' => false],
                ],
            ],
        ];

        foreach ($defaults as $type) {
            RealstatePropertyType::firstOrCreate(['slug' => $type['slug']], $type);
        }
    }

    public function resolveUserContext(User $user): array
    {
        if (in_array($user->role, ['agency', 'builder', 'developer'], true)) {
            $account = RealstateAccount::where('user_id', $user->id)->first();
            return ['account' => $account, 'agent' => null];
        }

        if ($user->role === 'agent') {
            $agent = RealstateAgent::with('agency')->where('user_id', $user->id)->first();
            return ['account' => $agent?->agency, 'agent' => $agent];
        }

        return ['account' => null, 'agent' => null];
    }

    public function storeUploadedFiles(array $files, string $directory): array
    {
        $paths = [];
        foreach ($files as $file) {
            if ($file instanceof UploadedFile) {
                $paths[] = '/storage/' . $file->store($directory, 'public');
            } elseif (is_string($file) && $file !== '') {
                $paths[] = $file;
            }
        }
        return $paths;
    }

    public function createProperty(
        ?RealstateAccount $account,
        User $actor,
        array $data,
        array $imageFiles = [],
        array $sitePlanFiles = [],
        array $documentFiles = [],
        ?RealstateAgent $actingAgent = null
    ): array {
        return DB::transaction(function () use ($account, $actor, $data, $imageFiles, $sitePlanFiles, $documentFiles, $actingAgent) {
            $images = $this->storeUploadedFiles($imageFiles, 'realstate/properties/images');
            $sitePlans = $this->storeUploadedFiles($sitePlanFiles, 'realstate/properties/site_plans');
            $documents = $this->storeUploadedFiles($documentFiles, 'realstate/properties/documents');

            $type = ! empty($data['property_type_id'])
                ? RealstatePropertyType::find($data['property_type_id'])
                : null;

            $listingMode = $data['listing_mode'] ?? 'single';
            $locationMode = $data['location_mode'] ?? 'same';
            $units = $listingMode === 'multiple' && ! empty($data['units']) && is_array($data['units'])
                ? $data['units']
                : [null];

            $bulkGroupId = count($units) > 1 ? Str::uuid()->toString() : null;
            $created = [];

            foreach ($units as $idx => $unit) {
                $unitLabel = is_array($unit) ? ($unit['unit_label'] ?? ('Unit #' . ($idx + 1))) : ($data['unit_label'] ?? null);
                $title = is_array($unit) && ! empty($unit['title'])
                    ? $unit['title']
                    : ($unitLabel ? "{$data['title']} - {$unitLabel}" : $data['title']);

                $useDiffLoc = $locationMode === 'different' && is_array($unit);

                $baseSlug = Str::slug($title) ?: 'property';
                $slug = $baseSlug;
                $counter = 2;
                while (RealstateProperty::where('slug', $slug)->exists()) {
                    $slug = "{$baseSlug}-{$counter}";
                    $counter++;
                }

                $property = RealstateProperty::create([
                    'account_id' => $account?->id,
                    'created_by' => $actor->id,
                    'property_type_id' => $type?->id,
                    'property_type_name' => $type?->name ?? ($data['property_type_name'] ?? null),
                    'title' => $title,
                    'slug' => $slug,
                    'description' => $data['description'] ?? null,
                    'purpose' => $data['purpose'] ?? 'sale',
                    'listing_mode' => $listingMode,
                    'location_mode' => $locationMode,
                    'bulk_group_id' => $bulkGroupId,
                    'unit_label' => $unitLabel,
                    'price_type' => $data['price_type'] ?? 'fixed',
                    'price' => is_array($unit) && isset($unit['price']) && $unit['price'] !== '' ? $unit['price'] : ($data['price'] ?? null),
                    'price_max' => is_array($unit) && isset($unit['price_max']) && $unit['price_max'] !== '' ? $unit['price_max'] : ($data['price_max'] ?? null),
                    'price_unit' => $data['price_unit'] ?? 'NPR',
                    'full_address' => $useDiffLoc ? ($unit['full_address'] ?? $data['full_address'] ?? null) : ($data['full_address'] ?? null),
                    'province_id' => $useDiffLoc ? ($unit['province_id'] ?? $data['province_id'] ?? null) : ($data['province_id'] ?? null),
                    'province_name' => $useDiffLoc ? ($unit['province_name'] ?? $data['province_name'] ?? null) : ($data['province_name'] ?? null),
                    'district_id' => $useDiffLoc ? ($unit['district_id'] ?? $data['district_id'] ?? null) : ($data['district_id'] ?? null),
                    'district_name' => $useDiffLoc ? ($unit['district_name'] ?? $data['district_name'] ?? null) : ($data['district_name'] ?? null),
                    'municipality_id' => $useDiffLoc ? ($unit['municipality_id'] ?? $data['municipality_id'] ?? null) : ($data['municipality_id'] ?? null),
                    'municipality_name' => $useDiffLoc ? ($unit['municipality_name'] ?? $data['municipality_name'] ?? null) : ($data['municipality_name'] ?? null),
                    'ward' => $data['ward'] ?? null,
                    'street_address' => $data['street_address'] ?? null,
                    'latitude' => $data['latitude'] ?? null,
                    'longitude' => $data['longitude'] ?? null,
                    'owners' => $data['owners'] ?? [],
                    'show_owners_public' => (bool) ($data['show_owners_public'] ?? false),
                    'dynamic_fields' => $data['dynamic_fields'] ?? [],
                    'images' => $images,
                    'site_plans' => $sitePlans,
                    'documents' => $documents,
                    'video_url' => $data['video_url'] ?? null,
                    'status' => $data['status'] ?? 'available',
                    'verification_status' => ($account?->verification_status === 'verified' || $actor->role === 'superadmin') ? 'verified' : 'pending',
                    'is_featured' => $data['is_featured'] ?? false,
                    'is_active' => true,
                ]);

                $agentIds = $data['agent_ids'] ?? [];
                if ($actingAgent && ! in_array($actingAgent->id, $agentIds, true)) {
                    $agentIds[] = $actingAgent->id;
                }

                if (! empty($agentIds) && $account) {
                    $validAgentIds = RealstateAgent::where('agency_id', $account->id)
                        ->whereIn('id', $agentIds)
                        ->pluck('id')
                        ->all();
                    $property->agents()->sync($validAgentIds);

                    foreach ($validAgentIds as $aid) {
                        RealstateAgentActivity::create([
                            'agency_id' => $account->id,
                            'agent_id' => $aid,
                            'property_id' => $property->id,
                            'action' => 'property_assigned',
                            'description' => "Assigned to property \"{$property->title}\"",
                        ]);
                    }
                }

                $created[] = $property->load(['propertyType:id,name,slug', 'agents:id,full_name,phone,email,avatar']);
            }

            return $created;
        });
    }

    public function postAgencyMessage(RealstateAccount $agency, User $sender, string $message, ?int $propertyId = null): RealstateAgencyMessage
    {
        return RealstateAgencyMessage::create([
            'agency_id' => $agency->id,
            'sender_id' => $sender->id,
            'property_id' => $propertyId,
            'message' => $message,
        ])->load(['sender:id,name,role,avatar', 'property:id,title,slug']);
    }
}
