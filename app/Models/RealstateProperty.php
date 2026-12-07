<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RealstateProperty extends Model
{
    protected $fillable = [
        'account_id',
        'created_by',
        'property_type_id',
        'property_type_name',
        'title',
        'slug',
        'description',
        'purpose',
        'listing_mode',
        'location_mode',
        'bulk_group_id',
        'unit_label',
        'price_type',
        'price',
        'price_max',
        'price_unit',
        'full_address',
        'province_id',
        'province_name',
        'district_id',
        'district_name',
        'municipality_id',
        'municipality_name',
        'ward',
        'street_address',
        'latitude',
        'longitude',
        'owners',
        'show_owners_public',
        'dynamic_fields',
        'images',
        'site_plans',
        'documents',
        'video_url',
        'status',
        'verification_status',
        'is_featured',
        'is_active',
        'views_count',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'float',
            'price_max' => 'float',
            'latitude' => 'float',
            'longitude' => 'float',
            'owners' => 'array',
            'show_owners_public' => 'boolean',
            'dynamic_fields' => 'array',
            'images' => 'array',
            'site_plans' => 'array',
            'documents' => 'array',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'views_count' => 'integer',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(RealstateAccount::class, 'account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function propertyType(): BelongsTo
    {
        return $this->belongsTo(RealstatePropertyType::class, 'property_type_id');
    }

    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(RealstateAgent::class, 'realstate_property_agent', 'property_id', 'agent_id')->withTimestamps();
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(RealstateInquiry::class, 'property_id');
    }
}
