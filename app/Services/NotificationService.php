<?php

namespace App\Services;

use App\Models\BusinessNotificationSetting;
use App\Models\NotificationLog;
use App\Models\NotificationRule;
use App\Models\User;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    public function __construct(
        protected NotificationRepositoryInterface $notificationRepo,
        protected UserRepositoryInterface $userRepo,
        protected SparrowSmsService $smsService,
    ) {}

    public function getChannelStatus(): array
    {
        $mailMailer = config('mail.default');
        $mailHost = config('mail.mailers.smtp.host');
        $mailUsername = config('mail.mailers.smtp.username');
        $emailConfigured = ! in_array($mailMailer, ['log', 'array', null, ''], true)
            && ($mailMailer !== 'smtp' || (! empty($mailHost) && ! empty($mailUsername)));

        $smsDriver = config('services.sparrow.driver', 'log');
        $smsToken = config('services.sparrow.token');
        $smsConfigured = $smsDriver === 'sparrow' && ! empty($smsToken);

        return [
            'internal' => [
                'configured' => true,
                'label' => 'Internal In-App Notification',
                'reason' => null,
            ],
            'email' => [
                'configured' => $emailConfigured,
                'label' => 'Email Notification',
                'reason' => $emailConfigured
                    ? null
                    : 'Email (SMTP) is not configured yet. Configure MAIL_MAILER, MAIL_HOST, MAIL_USERNAME & MAIL_PASSWORD in backend .env first.',
            ],
            'sms' => [
                'configured' => $smsConfigured,
                'label' => 'SMS Notification (Sparrow SMS)',
                'reason' => $smsConfigured
                    ? null
                    : 'Sparrow SMS is not configured yet. Configure SMS_DRIVER=sparrow and SPARROW_SMS_TOKEN in backend .env first.',
            ],
        ];
    }

    public function ensureDefaultRules(string $module = 'business'): void
    {
        if ($module !== 'business') {
            return;
        }

        $defaults = [
            [
                'section' => 'Auth & Users',
                'action_key' => 'user_registered',
                'action_label' => 'New User Registered',
                'description' => 'Triggered when a new user or business owner registers on the platform.',
                'recipient_type' => 'superadmin',
                'enable_internal' => true,
                'enable_email' => false,
                'enable_sms' => false,
                'internal_title_template' => 'New User Registered: {{user_name}}',
                'internal_body_template' => '{{user_name}} ({{user_email}}) registered as {{role}}.',
                'email_subject_template' => 'New Liviq Registration: {{user_name}}',
                'email_body_template' => "Hello Admin,\n\nA new user {{user_name}} ({{user_email}}) has registered with role {{role}}.",
                'sms_body_template' => 'Liviq: New {{role}} registered: {{user_name}} ({{user_phone}}).',
                'available_variables' => ['user_name', 'user_email', 'user_phone', 'role'],
            ],
            [
                'section' => 'Businesses & Verification',
                'action_key' => 'business_created',
                'action_label' => 'New Business Added',
                'description' => 'Triggered when a new business listing is created.',
                'recipient_type' => 'superadmin',
                'enable_internal' => true,
                'enable_email' => false,
                'enable_sms' => false,
                'internal_title_template' => 'New Business Listing: {{business_name}}',
                'internal_body_template' => '{{business_name}} was submitted by {{user_name}}.',
                'email_subject_template' => 'New Business Submitted: {{business_name}}',
                'email_body_template' => "Hello Admin,\n\n{{business_name}} has been submitted by {{user_name}} and is awaiting review.",
                'sms_body_template' => 'Liviq: New business {{business_name}} submitted for verification.',
                'available_variables' => ['business_name', 'user_name', 'status'],
            ],
            [
                'section' => 'Businesses & Verification',
                'action_key' => 'verification_status_changed',
                'action_label' => 'Business Verification Status Updated',
                'description' => 'Sent to business owner when superadmin updates verification status (verified, ongoing, rejected).',
                'recipient_type' => 'business_owner',
                'enable_internal' => true,
                'enable_email' => false,
                'enable_sms' => false,
                'internal_title_template' => 'Business Verification {{status}}',
                'internal_body_template' => 'Your business {{business_name}} verification status is now {{status}}.',
                'email_subject_template' => 'Your Business {{business_name}} is {{status}}',
                'email_body_template' => "Hello {{user_name}},\n\nYour business {{business_name}} verification status has been updated to: {{status}}.",
                'sms_body_template' => 'Liviq: Your business {{business_name}} status is now {{status}}.',
                'available_variables' => ['business_name', 'user_name', 'status', 'notes'],
            ],
            [
                'section' => 'Claims & Reports',
                'action_key' => 'claim_submitted',
                'action_label' => 'Business Claim Submitted',
                'description' => 'Triggered when a user submits a claim request for a business.',
                'recipient_type' => 'superadmin',
                'enable_internal' => true,
                'enable_email' => false,
                'enable_sms' => false,
                'internal_title_template' => 'New Business Claim: {{business_name}}',
                'internal_body_template' => '{{user_name}} submitted a claim for {{business_name}}.',
                'email_subject_template' => 'New Business Claim for {{business_name}}',
                'email_body_template' => "Hello Admin,\n\n{{user_name}} requested ownership claim for {{business_name}}.",
                'sms_body_template' => 'Liviq: New claim submitted for {{business_name}} by {{user_name}}.',
                'available_variables' => ['business_name', 'user_name', 'claim_id'],
            ],
            [
                'section' => 'Claims & Reports',
                'action_key' => 'claim_reviewed',
                'action_label' => 'Business Claim Reviewed',
                'description' => 'Sent to claimant when superadmin approves or rejects a claim.',
                'recipient_type' => 'user',
                'enable_internal' => true,
                'enable_email' => false,
                'enable_sms' => false,
                'internal_title_template' => 'Business Claim {{status}}',
                'internal_body_template' => 'Your claim for {{business_name}} was {{status}}.',
                'email_subject_template' => 'Your Claim for {{business_name}} was {{status}}',
                'email_body_template' => "Hello {{user_name}},\n\nYour ownership claim for {{business_name}} has been {{status}}.",
                'sms_body_template' => 'Liviq: Your claim for {{business_name}} was {{status}}.',
                'available_variables' => ['business_name', 'user_name', 'status'],
            ],
            [
                'section' => 'Claims & Reports',
                'action_key' => 'report_submitted',
                'action_label' => 'Business Report Submitted',
                'description' => 'Triggered when someone reports a business listing.',
                'recipient_type' => 'both',
                'enable_internal' => true,
                'enable_email' => false,
                'enable_sms' => false,
                'internal_title_template' => 'Business Reported: {{business_name}}',
                'internal_body_template' => 'A report was filed against {{business_name}}: {{reason}}.',
                'email_subject_template' => 'Report Filed Against {{business_name}}',
                'email_body_template' => "Hello,\n\nA report was submitted for {{business_name}}.\nReason: {{reason}}",
                'sms_body_template' => 'Liviq Alert: A report was filed for {{business_name}}.',
                'available_variables' => ['business_name', 'reason', 'user_name'],
            ],
            [
                'section' => 'Appointments',
                'action_key' => 'appointment_booked',
                'action_label' => 'New Appointment Booked',
                'description' => 'Sent to business owner when a customer books an appointment.',
                'recipient_type' => 'business_owner',
                'enable_internal' => true,
                'enable_email' => false,
                'enable_sms' => false,
                'internal_title_template' => 'New Appointment for {{business_name}}',
                'internal_body_template' => '{{customer_name}} booked an appointment on {{appointment_date}}.',
                'email_subject_template' => 'New Appointment Booking - {{business_name}}',
                'email_body_template' => "Hello {{user_name}},\n\n{{customer_name}} booked an appointment at {{business_name}} for {{appointment_date}}.",
                'sms_body_template' => 'Liviq: New appointment from {{customer_name}} for {{business_name}} on {{appointment_date}}.',
                'available_variables' => ['business_name', 'user_name', 'customer_name', 'appointment_date'],
            ],
            [
                'section' => 'Appointments',
                'action_key' => 'appointment_status_changed',
                'action_label' => 'Appointment Status Updated',
                'description' => 'Sent when a business updates an appointment status.',
                'recipient_type' => 'user',
                'enable_internal' => true,
                'enable_email' => false,
                'enable_sms' => false,
                'internal_title_template' => 'Appointment {{status}}',
                'internal_body_template' => 'Your appointment at {{business_name}} is now {{status}}.',
                'email_subject_template' => 'Appointment {{status}} - {{business_name}}',
                'email_body_template' => "Hello {{customer_name}},\n\nYour appointment at {{business_name}} is now {{status}}.",
                'sms_body_template' => 'Liviq: Your appointment at {{business_name}} is {{status}}.',
                'available_variables' => ['business_name', 'customer_name', 'status', 'appointment_date'],
            ],
            [
                'section' => 'Reviews & Ratings',
                'action_key' => 'review_submitted',
                'action_label' => 'New Business Review',
                'description' => 'Sent to business owner when a user leaves a review.',
                'recipient_type' => 'business_owner',
                'enable_internal' => true,
                'enable_email' => false,
                'enable_sms' => false,
                'internal_title_template' => 'New {{rating}}-Star Review on {{business_name}}',
                'internal_body_template' => '{{user_name}} left a {{rating}}-star review on {{business_name}}.',
                'email_subject_template' => 'New Review on {{business_name}}',
                'email_body_template' => "Hello {{user_name}},\n\nA new {{rating}}-star review was posted on {{business_name}}.",
                'sms_body_template' => 'Liviq: New {{rating}}-star review posted on {{business_name}}.',
                'available_variables' => ['business_name', 'user_name', 'rating'],
            ],
            [
                'section' => 'Support & Inquiries',
                'action_key' => 'support_ticket_created',
                'action_label' => 'Support Ticket Created',
                'description' => 'Triggered when a business owner or user opens a support ticket.',
                'recipient_type' => 'superadmin',
                'enable_internal' => true,
                'enable_email' => false,
                'enable_sms' => false,
                'internal_title_template' => 'New Support Ticket: {{subject}}',
                'internal_body_template' => '{{user_name}} opened ticket "{{subject}}".',
                'email_subject_template' => 'New Support Ticket: {{subject}}',
                'email_body_template' => "Hello Admin,\n\n{{user_name}} opened a support ticket: {{subject}}.",
                'sms_body_template' => 'Liviq: New support ticket "{{subject}}" from {{user_name}}.',
                'available_variables' => ['user_name', 'subject', 'ticket_id'],
            ],
            [
                'section' => 'Support & Inquiries',
                'action_key' => 'inquiry_submitted',
                'action_label' => 'Contact Inquiry Submitted',
                'description' => 'Triggered when a visitor submits the public contact form.',
                'recipient_type' => 'superadmin',
                'enable_internal' => true,
                'enable_email' => false,
                'enable_sms' => false,
                'internal_title_template' => 'New Contact Inquiry from {{user_name}}',
                'internal_body_template' => '{{user_name}} ({{user_email}}) sent an inquiry: {{subject}}.',
                'email_subject_template' => 'New Contact Inquiry: {{subject}}',
                'email_body_template' => "Hello Admin,\n\nNew inquiry from {{user_name}} ({{user_email}}):\n{{subject}}",
                'sms_body_template' => 'Liviq: New contact inquiry from {{user_name}}: {{subject}}.',
                'available_variables' => ['user_name', 'user_email', 'subject'],
            ],
        ];

        foreach ($defaults as $item) {
            NotificationRule::firstOrCreate(
                ['module' => $module, 'action_key' => $item['action_key']],
                ['module' => $module, ...$item, 'is_active' => true]
            );
        }
    }

    public function notifyUser(
        int $userId,
        string $module,
        string $type,
        string $title,
        string $message,
        array $data = []
    ): void {
        $recipient = User::find($userId);
        $rule = NotificationRule::where('module', $module)->where('action_key', $type)->first();

        if ($rule && ! $rule->is_active) {
            return;
        }

        $vars = array_merge([
            'user_name' => $recipient?->name ?? 'User',
            'user_email' => $recipient?->email ?? '',
            'user_phone' => $recipient?->phone ?? '',
        ], $data);

        // 1. Internal notification
        if (! $rule || $rule->enable_internal) {
            $renderedTitle = $rule && $rule->internal_title_template
                ? $this->interpolate($rule->internal_title_template, $vars)
                : $title;
            $renderedBody = $rule && $rule->internal_body_template
                ? $this->interpolate($rule->internal_body_template, $vars)
                : $message;

            $this->notificationRepo->create([
                'user_id' => $userId,
                'module' => $module,
                'type' => $type,
                'title' => $renderedTitle,
                'message' => $renderedBody,
                'data' => $data,
            ]);

            $this->recordLog($module, $type, 'internal', $recipient, $recipient?->email ?? $recipient?->name, $renderedTitle, $renderedBody, 'sent', null, $data);
        }

        // 2. Email notification
        if ($rule && $rule->enable_email && $recipient?->email) {
            $channelStatus = $this->getChannelStatus();
            $subject = $this->interpolate($rule->email_subject_template ?: $title, $vars);
            $body = $this->interpolate($rule->email_body_template ?: $message, $vars);

            if (! $channelStatus['email']['configured']) {
                $this->recordLog($module, $type, 'email', $recipient, $recipient->email, $subject, $body, 'skipped', $channelStatus['email']['reason'], $data);
            } else {
                try {
                    Mail::raw($body, function ($mail) use ($recipient, $subject) {
                        $mail->to($recipient->email)->subject($subject);
                    });
                    $this->recordLog($module, $type, 'email', $recipient, $recipient->email, $subject, $body, 'sent', null, $data);
                } catch (\Throwable $e) {
                    Log::warning("Notification email failed: {$e->getMessage()}");
                    $this->recordLog($module, $type, 'email', $recipient, $recipient->email, $subject, $body, 'failed', $e->getMessage(), $data);
                }
            }
        }

        // 3. SMS notification
        if ($rule && $rule->enable_sms && $recipient?->phone) {
            $channelStatus = $this->getChannelStatus();
            $smsBody = $this->interpolate($rule->sms_body_template ?: $message, $vars);

            if (! $channelStatus['sms']['configured']) {
                $this->recordLog($module, $type, 'sms', $recipient, $recipient->phone, null, $smsBody, 'skipped', $channelStatus['sms']['reason'], $data);
            } else {
                $ok = $this->smsService->sendSms($recipient->phone, $smsBody);
                $this->recordLog($module, $type, 'sms', $recipient, $recipient->phone, null, $smsBody, $ok ? 'sent' : 'failed', $ok ? null : 'Sparrow SMS delivery failed', $data);
            }
        }
    }

    public function notifySuperadmins(
        string $module,
        string $type,
        string $title,
        string $message,
        array $data = []
    ): void {
        $admins = $this->userRepo->getSuperadmins();

        foreach ($admins as $admin) {
            $this->notifyUser($admin->id, $module, $type, $title, $message, $data);
        }
    }

    public function notifyBusinessOwner(
        User $owner,
        string $settingKey,
        string $type,
        string $title,
        string $message,
        array $data = []
    ): void {
        $settings = BusinessNotificationSetting::firstOrCreate(
            ['user_id' => $owner->id],
            [
                'notify_new_review' => true,
                'notify_new_appointment' => true,
                'notify_new_message' => true,
                'notify_new_report' => true,
                'notify_verification_updates' => true,
                'email_notifications' => true,
            ]
        );

        if (! ($settings->{$settingKey} ?? true)) {
            return;
        }

        $this->notifyUser($owner->id, 'business', $type, $title, $message, $data);
    }

    protected function interpolate(string $template, array $vars): string
    {
        foreach ($vars as $key => $value) {
            if (is_scalar($value) || is_null($value)) {
                $template = str_replace('{{' . $key . '}}', (string) $value, $template);
            }
        }

        return $template;
    }

    protected function recordLog(
        string $module,
        string $actionKey,
        string $channel,
        ?User $recipient,
        ?string $address,
        ?string $subject,
        string $body,
        string $status,
        ?string $errorMessage = null,
        array $meta = []
    ): void {
        try {
            NotificationLog::create([
                'module' => $module,
                'action_key' => $actionKey,
                'channel' => $channel,
                'recipient_user_id' => $recipient?->id,
                'recipient_address' => $address,
                'subject' => $subject,
                'body' => $body,
                'status' => $status,
                'error_message' => $errorMessage,
                'meta' => $meta,
            ]);
        } catch (\Throwable $e) {
            Log::warning("Failed to record notification log: {$e->getMessage()}");
        }
    }
}
