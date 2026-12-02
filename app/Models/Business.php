<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Business extends Model
{
    protected $fillable = [
        'user_id',
        'category_id',
        'custom_category_name',
        'name',
        'slug',
        'description',
        'logo',
        'cover_image',
        'phone',
        'email',
        'website',
        'province_id',
        'province_name',
        'district_id',
        'district_name',
        'municipality_id',
        'municipality_name',
        'ward',
        'street_address',
        'full_address',
        'postal_code',
        'latitude',
        'longitude',
        'place_id',
        'source',
        'is_claimed',
        'verification_status',
        'verification_notes',
        'verified_at',
        'verified_by',
        'pan_vat_number',
        'registration_number',
        'pan_vat_photo',
        'citizenship_front',
        'citizenship_back',
        'national_id_card',
        'registration_certificate',
        'owner_photo',
        'signature',
        'social_links',
        'reviews_enabled',
        'appointments_enabled',
        'is_active',
        'is_featured',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_claimed' => 'boolean',
            'verified_at' => 'datetime',
            'social_links' => 'array',
            'reviews_enabled' => 'boolean',
            'appointments_enabled' => 'boolean',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'sort_order' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function services(): HasMany
    {
        return $this->hasMany(BusinessService::class)->orderBy('sort_order');
    }

    public function stories(): HasMany
    {
        return $this->hasMany(BusinessStory::class)->latest();
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(BusinessReview::class)->latest();
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(BusinessAppointment::class)->latest();
    }

    public function reports(): HasMany
    {
        return $this->hasMany(BusinessReport::class)->latest();
    }

    public function claims(): HasMany
    {
        return $this->hasMany(BusinessClaim::class)->latest();
    }

    /**
     * Compute profile completion percentage and remaining steps.
     *
     * @return array{percentage: int, completed_steps: array<string>, remaining_steps: array<array{key: string, label: string}>, is_profile_complete: bool}
     */
    public function getProfileCompletion(): array
    {
        $checks = [
            'basic_info' => [
                'label' => 'Business name, address & logo',
                'done' => ! empty($this->name) && ! empty($this->full_address) && ! empty($this->logo),
            ],
            'category' => [
                'label' => 'Business category selected',
                'done' => ! empty($this->category_id) || ! empty($this->custom_category_name),
            ],
            'pan_vat' => [
                'label' => 'PAN / VAT number & document photo',
                'done' => ! empty($this->pan_vat_number) && ! empty($this->pan_vat_photo),
            ],
            'registration' => [
                'label' => 'Business registration number',
                'done' => ! empty($this->registration_number),
            ],
            'citizenship' => [
                'label' => 'Owner citizenship (front & back)',
                'done' => ! empty($this->citizenship_front) && ! empty($this->citizenship_back),
            ],
            'owner_photo' => [
                'label' => 'Business owner photo',
                'done' => ! empty($this->owner_photo),
            ],
        ];

        $completed = [];
        $remaining = [];

        foreach ($checks as $key => $item) {
            if ($item['done']) {
                $completed[] = $key;
            } else {
                $remaining[] = ['key' => $key, 'label' => $item['label']];
            }
        }

        $total = count($checks);
        $percentage = (int) round((count($completed) / $total) * 100);

        return [
            'percentage' => $percentage,
            'completed_steps' => $completed,
            'remaining_steps' => $remaining,
            'is_profile_complete' => count($remaining) === 0,
        ];
    }
}
