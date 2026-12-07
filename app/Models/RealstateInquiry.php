<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RealstateInquiry extends Model
{
    protected $fillable = [
        'property_id',
        'account_id',
        'agent_id',
        'user_id',
        'name',
        'email',
        'phone',
        'message',
        'preferred_visit_date',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'preferred_visit_date' => 'date',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(RealstateProperty::class, 'property_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(RealstateAccount::class, 'account_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(RealstateAgent::class, 'agent_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
