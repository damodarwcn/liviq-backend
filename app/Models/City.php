<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class City extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'province_id',
        'district_id',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'province_id' => 'integer',
            'district_id' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
