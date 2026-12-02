<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessNotificationSetting extends Model
{
    protected $fillable = [
        'user_id',
        'notify_new_review',
        'notify_new_appointment',
        'notify_new_message',
        'notify_new_report',
        'notify_verification_updates',
        'email_notifications',
    ];

    protected function casts(): array
    {
        return [
            'notify_new_review' => 'boolean',
            'notify_new_appointment' => 'boolean',
            'notify_new_message' => 'boolean',
            'notify_new_report' => 'boolean',
            'notify_verification_updates' => 'boolean',
            'email_notifications' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
