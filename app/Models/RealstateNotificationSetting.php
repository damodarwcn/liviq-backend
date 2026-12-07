<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RealstateNotificationSetting extends Model
{
    protected $fillable = [
        'user_id',
        'notify_new_inquiry',
        'notify_visit_scheduled',
        'notify_property_favorited',
        'notify_verification_updates',
        'email_notifications',
        'sms_notifications',
    ];

    protected function casts(): array
    {
        return [
            'notify_new_inquiry' => 'boolean',
            'notify_visit_scheduled' => 'boolean',
            'notify_property_favorited' => 'boolean',
            'notify_verification_updates' => 'boolean',
            'email_notifications' => 'boolean',
            'sms_notifications' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
