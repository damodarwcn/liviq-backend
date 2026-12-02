<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessStory extends Model
{
    protected $fillable = [
        'business_id',
        'user_id',
        'title',
        'video_url',
        'thumbnail_url',
        'duration_seconds',
        'views_count',
        'is_active',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'views_count' => 'integer',
            'is_active' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
