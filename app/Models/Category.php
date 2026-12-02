<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = [
        'module',
        'name',
        'slug',
        'icon',
        'image',
        'description',
        'sort_order',
        'show_on_home',
        'is_active',
        'is_custom',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'show_on_home' => 'boolean',
            'is_active' => 'boolean',
            'is_custom' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function businesses(): HasMany
    {
        return $this->hasMany(Business::class);
    }
}
