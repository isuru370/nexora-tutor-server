<?php

namespace App\Services\Account;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * "Delete my account" (Google Play rule).
 *   request(): the tutor (owner) asks from the app or the website.
 *   purge():   Nexora deletes the tutor and every row of their data
 *              (students, photos, classes, attendance, receipts ...).
 */
class AccountDeletion
{
    public const DAYS = 30;

    /** Tables that point to other tables come before the ones they point to */
    private const ORDER = [
        'receipt_items', 'card_replacements', 'student_tutes', 'attendances', 'receipts', 'id_cards',
        'enrollments', 'class_sessions', 'fee_options', 'class_schedules', 'class_categories', 'tutor_classes',
        'students', 'expenses', 'admissions', 'grades', 'subjects', 'category_types', 'images',
        'tutor_notices', 'sms_sender_payments', 'card_designs',
    ];

    public function request(User $user, ?string $reason): Tenant
    {
        if (! $user->isOwner()) {
            throw ValidationException::withMessages(['account' => 'Only the account owner can delete the account.']);
        }
        $tenant = Tenant::query()->findOrFail($user->tenant_id);
        if (! $tenant->deletion_requested_at) {
            $tenant->forceFill(['deletion_requested_at' => now(), 'deletion_reason' => $reason ? mb_substr($reason, 0, 255) : null])->save();
            $this->tellNexora($tenant, $user);
        }

        return $tenant;
    }

    public function cancel(User $user): Tenant
    {
        $tenant = Tenant::query()->findOrFail($user->tenant_id);
        $tenant->forceFill(['deletion_requested_at' => null, 'deletion_reason' => null])->save();

        return $tenant;
    }

    /** Deletes the tutor and all their data. Returns the number of rows removed. */
    public function purge(Tenant $tenant): int
    {
        $id = $tenant->id;
        $userIds = DB::table('users')->where('tenant_id', $id)->pluck('id');
        $studentIds = DB::table('students')->where('tenant_id', $id)->pluck('id');
        $rows = 0;

        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($id, $userIds, $studentIds, &$rows) {
                // Rows without tenant_id that belong to the tutor
                if (Schema::hasTable('student_photos')) {
                    foreach ($studentIds->chunk(1000) as $part) {
                        $rows += DB::table('student_photos')->whereIn('student_id', $part)->delete();
                    }
                }
                $rows += DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $userIds)->delete();
                if (Schema::hasTable('sessions')) {
                    $rows += DB::table('sessions')->whereIn('user_id', $userIds)->delete();
                }
                if (Schema::hasTable('email_verifications')) {
                    $rows += DB::table('email_verifications')->whereIn('user_id', $userIds)->delete();
                }

                // Every table with a tenant_id column: the ones that point to
                // others first, then any other, users last
                $tables = collect(Schema::getTableListing())
                    ->map(fn ($t) => str_contains($t, '.') ? substr($t, strrpos($t, '.') + 1) : $t)
                    ->reject(fn ($t) => in_array($t, ['users', 'tenants'], true) || ! Schema::hasColumn($t, 'tenant_id'));
                $first = collect(self::ORDER)->filter(fn ($t) => $tables->contains($t));
                foreach ($first->merge($tables->diff($first)) as $table) {
                    $rows += DB::table($table)->where('tenant_id', $id)->delete();
                }
                $rows += DB::table('users')->where('tenant_id', $id)->delete();
                $rows += DB::table('tenants')->where('id', $id)->delete();
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        Log::warning("Tutor account {$id} and all its data were deleted ({$rows} rows).");

        return $rows;
    }

    private function tellNexora(Tenant $tenant, User $user): void
    {
        $to = config('services.nexora.admin_email');
        if (! $to) {
            return;
        }
        try {
            Mail::raw(
                "{$tenant->name} ({$user->mobile}) asked to delete their Nexora Tutor account.\n"
                .($tenant->deletion_reason ? "Reason: {$tenant->deletion_reason}\n" : '')
                .'Delete it in the admin panel within '.self::DAYS.' days.',
                fn ($m) => $m->to($to)->subject('Account deletion request: '.$tenant->name),
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
