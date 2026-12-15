<?php

namespace App\Services\Profile;

use App\Models\Tenant;
use Illuminate\Validation\ValidationException;

/** Tutor settings (app and web): attendance time, SMS to parents, print receipts. */
class TutorSettings
{
    public const RULES = [
        'print_receipts' => ['sometimes', 'boolean'],
        'sms_receipts' => ['sometimes', 'boolean'],
        'sms_attendance' => ['sometimes', 'boolean'],
        'sms_schedule' => ['sometimes', 'boolean'],
        'sms_class_fee' => ['sometimes', 'boolean'],
        'attendance_before_minutes' => ['sometimes', 'integer', 'min:0', 'max:720'],
        'attendance_after_minutes' => ['sometimes', 'integer', 'min:0', 'max:720'],
        'attendance_no_time_limit' => ['sometimes', 'boolean'],
        'payment_no_attendance' => ['sometimes', 'boolean'],
        'auto_inactive' => ['sometimes', 'boolean'],
    ];

    public const SMS = ['sms_receipts', 'sms_attendance', 'sms_schedule', 'sms_class_fee'];

    public static function save(Tenant $tenant, array $data): void
    {
        // SMS go only in the tutor's own approved sender ID
        foreach (self::SMS as $key) {
            if (! empty($data[$key]) && ! $tenant->canSendSms()) {
                throw ValidationException::withMessages([$key => 'You need an approved SMS Sender ID first.']);
            }
        }

        $tenant->forceFill($data)->save();
    }
}
