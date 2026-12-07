<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RealstateAgent extends Model
{
    protected $fillable = [
        'agency_id',
        'user_id',
        'full_name',
        'email',
        'phone',
        'avatar',
        'designation',
        'license_number',
        'bio',
        'total_sales',
        'total_revenue',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'total_sales' => 'integer',
            'total_revenue' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(RealstateAccount::class, 'agency_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function properties(): BelongsToMany
    {
        return $this->belongsToMany(RealstateProperty::class, 'realstate_property_agent', 'agent_id', 'property_id')->withTimestamps();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(RealstateAgentActivity::class, 'agent_id');
    }
}
