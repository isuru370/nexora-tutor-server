<?php

namespace App\Services\Profile;

use App\Models\Grade;
use App\Models\Image;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TutorNotice;
use App\Services\Cards\CardService;
use App\Services\Sms\SmsSenderService;
use App\Models\User;
use App\Support\ImageResizer;
use App\Support\PlatformSettings;
use App\Support\TutorStage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The tutor's own profile (app and web use the same code).
 *
 *   register()      first login: the name
 *   update()        profile form; the first full save sends it to Nexora for approval
 *   savePhoto()     profile photo   } small images in MySQL (images table)
 *   saveLogo()      class logo      }
 *   (SMS sender ID: App\Services\Sms\SmsSenderService)
 */
class ProfileService
{
    public const PHOTO_SIDE = 480;
    public const LOGO_SIDE = 600;

    public function register(User $user, string $name): void
    {
        $user->update(['name' => trim($name)]);
    }

    /**
     * @param  array  $data  validated: name, business_name, email, whatsapp, address, town, subjects[], grades[]
     */
    public function update(User $user, array $data): void
    {
        DB::transaction(function () use ($user, $data) {
            $email = isset($data['email']) ? strtolower(trim($data['email'])) : null;
            $emailChanged = $email !== $user->email;

            $user->fill([
                'name' => trim($data['name']),
                'email' => $email,
                'whatsapp' => $data['whatsapp'] ?? null,
            ]);
            if ($emailChanged) {
                // A new email has to be checked again
                $user->email_verified_at = null;
            }
            $userChanged = $user->isDirty();
            $user->save();

            if (! $user->isOwner()) {
                if ($userChanged) {
                    $this->touchProfile($user->tenant);
                }

                return;
            }

            $subjects = $this->names($data['subjects'] ?? []);
            $grades = $this->names($data['grades'] ?? []);

            $tenant = $user->tenant;
            $tenant->fill([
                'name' => trim($data['business_name']),
                'address' => $data['address'] ?? null,
                'town' => $data['town'] ?? null,
                'profile_subjects' => $subjects,
                'profile_grades' => $grades,
                'subject' => $subjects[0] ?? null,
            ]);

            // First full profile: now Nexora can approve it
            if (! $tenant->profile_completed_at) {
                $tenant->profile_completed_at = now();
            }
            if ($userChanged || $tenant->isDirty()) {
                $tenant->profile_updated_at = now();
            }
            $tenant->save();

            // Taught subjects / grades are ready in the class and student forms
            foreach ($subjects as $name) {
                Subject::query()->firstOrCreate(['name' => $name]);
            }
            foreach ($grades as $i => $name) {
                Grade::query()->firstOrCreate(['name' => $name], ['sort_order' => $i]);
            }
        });
    }

    public function savePhoto(User $user, UploadedFile|string $image): void
    {
        $this->saveImage(Image::USER_PHOTO, $user->id, $user->tenant_id, $image, self::PHOTO_SIDE, keepPng: false, field: 'photo');
        $this->touchProfile($user->tenant);
    }

    /** Admin sees when the tutor last changed their profile */
    private function touchProfile(?Tenant $tenant): void
    {
        $tenant?->forceFill(['profile_updated_at' => now()])->saveQuietly();
    }

    public function saveLogo(Tenant $tenant, UploadedFile|string $image): void
    {
        $this->saveImage(Image::LOGO, $tenant->id, $tenant->id, $image, self::LOGO_SIDE, keepPng: true, field: 'logo');
        $this->touchProfile($tenant);
    }

    public function removeImage(string $kind, int $ownerId): void
    {
        Image::query()->where('kind', $kind)->where('owner_id', $ownerId)->delete();
    }

    /** What the app / web shows for the logged-in tutor */
    public static function payload(User $user, string $photoUrl, string $logoUrl): array
    {
        $tenant = $user->tenant;
        $stage = TutorStage::of($user);
        $photo = Image::for(Image::USER_PHOTO, $user->id);
        $logo = Image::for(Image::LOGO, $tenant->id);

        return [
            'stage' => $stage,
            'stage_message' => TutorStage::message($stage),
            // Older app versions
            'needs_onboarding' => in_array($stage, [TutorStage::REGISTER, TutorStage::PROFILE], true),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'mobile' => $user->mobile,
                'role' => $user->role,
                'email' => $user->email,
                'email_verified' => $user->email_verified_at !== null,
                'whatsapp' => $user->whatsapp,
                'photo_url' => $photo ? $photoUrl.'?v='.$photo->version() : null,
            ],
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'subject' => $tenant->subject,
                'subjects' => $tenant->profile_subjects ?? [],
                'grades' => $tenant->profile_grades ?? [],
                'address' => $tenant->address,
                'town' => $tenant->town,
                'status' => $tenant->status,
                'status_note' => $tenant->status_note,
                // "Delete my account" was asked (Nexora deletes within 30 days)
                'deletion_requested_at' => $tenant->deletion_requested_at?->toIso8601String(),
                'plan' => $tenant->plan,
                'sms_balance' => $tenant->sms_balance,
                'logo_url' => $logo ? $logoUrl.'?v='.$logo->version() : null,
                'sms_sender' => SmsSenderService::info($tenant),
                // Free printed ID cards left (call Nexora when low)
                'card_stock' => app(CardService::class)->stockFor($tenant),
                // Receipt printing / SMS on or off
                'settings' => [
                    'print_receipts' => (bool) $tenant->print_receipts,
                    'sms_receipts' => (bool) $tenant->sms_receipts,
                    'sms_attendance' => (bool) $tenant->sms_attendance,
                    'sms_schedule' => (bool) $tenant->sms_schedule,
                    'sms_class_fee' => (bool) $tenant->sms_class_fee,
                    'payment_no_attendance' => (bool) $tenant->payment_no_attendance,
                    'auto_inactive' => (bool) $tenant->auto_inactive,
                    'attendance_before_minutes' => (int) ($tenant->attendance_before_minutes ?? 60),
                    'attendance_after_minutes' => (int) ($tenant->attendance_after_minutes ?? 0),
                    'attendance_no_time_limit' => (bool) $tenant->attendance_no_time_limit,
                ],
            ],
            'sms_pricing' => PlatformSettings::smsPricing() + ['bank' => PlatformSettings::bank()],
            // Warnings / messages from Nexora not closed yet
            'notices' => TutorNotice::unreadFor($tenant->id)->map(fn (TutorNotice $n) => [
                'id' => $n->id,
                'level' => $n->level,
                'message' => $n->message,
                'created_at' => $n->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** @return array<int, string> trimmed, no blanks, no repeats */
    private function names(array $values): array
    {
        $out = [];
        foreach ($values as $value) {
            $value = trim((string) $value);
            if ($value !== '' && ! in_array(mb_strtolower($value), array_map('mb_strtolower', $out), true)) {
                $out[] = $value;
            }
        }

        return array_slice($out, 0, 20);
    }

    private function saveImage(string $kind, int $ownerId, int $tenantId, UploadedFile|string $image, int $side, bool $keepPng, string $field): void
    {
        $bytes = $image instanceof UploadedFile
            ? (string) file_get_contents($image->getRealPath())
            : ImageResizer::fromBase64($image, $field);

        [$bytes, $mime] = ImageResizer::shrink($bytes, $side, $keepPng, $field);

        $row = Image::query()->firstOrNew(['kind' => $kind, 'owner_id' => $ownerId]);
        $row->fill(['tenant_id' => $tenantId, 'mime' => $mime, 'size' => strlen($bytes), 'data' => base64_encode($bytes)]);
        $row->updated_at = now();
        $row->save();
    }
}
