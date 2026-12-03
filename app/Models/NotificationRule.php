<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationRule extends Model
{
    protected $fillable = [
        'module',
        'section',
        'action_key',
        'action_label',
        'description',
        'recipient_type',
        'enable_internal',
        'enable_email',
        'enable_sms',
        'internal_title_template',
        'internal_body_template',
        'email_subject_template',
        'email_body_template',
        'sms_body_template',
        'available_variables',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'enable_internal' => 'boolean',
            'enable_email' => 'boolean',
            'enable_sms' => 'boolean',
            'is_active' => 'boolean',
            'available_variables' => 'array',
        ];
    }
}
