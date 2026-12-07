<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RealstateAccount extends Model
{
    protected $fillable = [
        'user_id',
        'account_type',
        'company_name',
        'slug',
        'email',
        'phone',
        'website',
        'description',
        'logo',
        'cover_image',
        'owner_name',
        'owner_phone',
        'owner_email',
        'owner_citizenship_number',
        'full_address',
        'province_id',
        'province_name',
        'district_id',
        'district_name',
        'municipality_id',
        'municipality_name',
        'registration_number',
        'pan_vat_number',
        'registration_certificate',
        'pan_vat_photo',
        'owner_id_photo',
        'owner_citizenship_front',
        'owner_citizenship_back',
        'owner_photo',
        'verification_status',
        'verification_notes',
        'verified_at',
        'verified_by',
        'is_active',
        'is_featured',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function agents(): HasMany
    {
        return $this->hasMany(RealstateAgent::class, 'agency_id');
    }

    public function properties(): HasMany
    {
        return $this->hasMany(RealstateProperty::class, 'account_id');
    }

    public function getProfileCompletion(): array
    {
        $checks = [
            'Company Name' => ! empty($this->company_name),
            'Company Email' => ! empty($this->email),
            'Company Phone' => ! empty($this->phone),
            'Company Address' => ! empty($this->full_address),
            'Company Logo' => ! empty($this->logo),
            'Banner Image' => ! empty($this->cover_image),
            'Owner Name' => ! empty($this->owner_name),
            'Owner Phone' => ! empty($this->owner_phone),
            'Owner Email' => ! empty($this->owner_email),
            'Owner Photo' => ! empty($this->owner_photo),
            'PAN / VAT Number' => ! empty($this->pan_vat_number),
            'PAN / VAT Image' => ! empty($this->pan_vat_photo),
            'Registration Number' => ! empty($this->registration_number),
            'Registration Image' => ! empty($this->registration_certificate),
            'Citizenship Front' => ! empty($this->owner_citizenship_front) || ! empty($this->owner_id_photo),
            'Citizenship Back' => ! empty($this->owner_citizenship_back),
        ];

        $completed = count(array_filter($checks));
        $total = count($checks);
        $missing = array_keys(array_filter($checks, fn ($ok) => ! $ok));

        return [
            'percentage' => (int) round(($completed / $total) * 100),
            'completed' => $completed,
            'total' => $total,
            'missing' => $missing,
        ];
    }
}
