<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RealstateAgentActivity extends Model
{
    protected $fillable = [
        'agency_id',
        'agent_id',
        'property_id',
        'action',
        'description',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(RealstateAccount::class, 'agency_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(RealstateAgent::class, 'agent_id');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(RealstateProperty::class, 'property_id');
    }
}
