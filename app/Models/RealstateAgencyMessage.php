<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RealstateAgencyMessage extends Model
{
    protected $fillable = [
        'agency_id',
        'sender_id',
        'property_id',
        'message',
    ];

    public function agency(): BelongsTo
    {
        return $this->belongsTo(RealstateAccount::class, 'agency_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id')->withTrashed();
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(RealstateProperty::class, 'property_id');
    }
}
