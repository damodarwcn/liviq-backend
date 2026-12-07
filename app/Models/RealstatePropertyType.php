<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RealstatePropertyType extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'icon',
        'description',
        'fields_schema',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'fields_schema' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function properties(): HasMany
    {
        return $this->hasMany(RealstateProperty::class, 'property_type_id');
    }
}
