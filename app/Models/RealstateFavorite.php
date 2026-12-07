<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RealstateFavorite extends Model
{
    protected $fillable = ['user_id', 'property_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(RealstateProperty::class, 'property_id');
    }
}
