<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProfileRequest;
use App\Models\Image;
use App\Models\TutorNotice;
use App\Models\User;
use App\Services\Auth\EmailVerificationService;
use App\Services\Profile\ProfileService;
use App\Services\Sms\SmsSenderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The logged-in tutor (works before approval too).
 *
 *   GET    /api/v1/me                    profile + stage (register|profile|pending|ready ...)
 *   POST   /api/v1/me/register           {name}
 *   PUT    /api/v1/me                    profile form
 *   POST   /api/v1/me/photo   {photo}    base64     DELETE removes   GET the image
 *   POST   /api/v1/me/logo    {logo}     base64     DELETE removes   GET the image
 *   POST   /api/v1/me/email/send-code
 *   POST   /api/v1/me/email/verify       {code}
 *   POST   /api/v1/me/sms-sender         {sender_name, accept}       (approved tutors)
 *   POST   /api/v1/me/sms-sender/receipt {receipt}  photo or PDF, base64
 *   PUT    /api/v1/me/settings           print_receipts, sms_receipts, sms_attendance, sms_schedule,
 *                                         sms_class_fee, attendance_before_minutes,
 *                                         attendance_after_minutes, attendance_no_time_limit
 */
class ProfileController extends Controller
{
    public function __construct(protected ProfileService $profiles)
    {
    }

    public function show(Request $request): JsonResponse
    {
        return $this->payload($request->user());
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150']]);
        $this->profiles->register($request->user(), $data['name']);

        return $this->payload($request->user());
    }

    public function update(ProfileRequest $request): JsonResponse
    {
        $this->profiles->update($request->user(), $request->validated());

        return $this->payload($request->user());
    }

    public function savePhoto(Request $request): JsonResponse
    {
        $request->validate(['photo' => ['required', 'string']]);
        $this->profiles->savePhoto($request->user(), $request->input('photo'));

        return $this->payload($request->user());
    }

    public function deletePhoto(Request $request): JsonResponse
    {
        $this->profiles->removeImage(Image::USER_PHOTO, $request->user()->id);

        return $this->payload($request->user());
    }

    public function photo(Request $request): Response
    {
        return $this->image(Image::USER_PHOTO, $request->user()->id);
    }

    public function saveLogo(Request $request): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $request->validate(['logo' => ['required', 'string']]);
        $this->profiles->saveLogo($request->user()->tenant, $request->input('logo'));

        return $this->payload($request->user());
    }

    public function deleteLogo(Request $request): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $this->profiles->removeImage(Image::LOGO, $request->user()->tenant_id);

        return $this->payload($request->user());
    }

    public function logo(Request $request): Response
    {
        return $this->image(Image::LOGO, $request->user()->tenant_id);
    }

    public function sendEmailCode(Request $request, EmailVerificationService $emails): JsonResponse
    {
        $emails->send($request->user());

        return response()->json(['message' => 'We sent a code to '.$request->user()->email.'.']);
    }

    public function verifyEmail(Request $request, EmailVerificationService $emails): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']]);
        $emails->verify($request->user(), $request->input('code'));

        return $this->payload($request->user());
    }

    /** POST /api/v1/me/notices/{id}/read */
    public function readNotice(Request $request, int $notice): JsonResponse
    {
        TutorNotice::query()
            ->where('tenant_id', $request->user()->tenant_id)
            ->whereKey($notice)
            ->update(['read_at' => now()]);

        return $this->payload($request->user());
    }

    public function requestSender(Request $request, SmsSenderService $senders): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $request->validate(['sender_name' => ['required', 'string', 'max:100'], 'accept' => ['nullable', 'boolean']]);
        $senders->start($request->user()->tenant, $request->input('sender_name'), $request->boolean('accept'));

        return $this->payload($request->user());
    }

    /** Receipt printing and receipt SMS on / off */
    public function settings(Request $request): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(\App\Services\Profile\TutorSettings::RULES);
        \App\Services\Profile\TutorSettings::save($request->user()->tenant, $data);

        return $this->payload($request->user());
    }

    public function uploadReceipt(Request $request, SmsSenderService $senders): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $request->validate(['receipt' => ['required', 'string']], ['receipt.required' => 'Choose the receipt photo.']);
        $senders->uploadReceipt($request->user()->tenant, $request->user(), $request->input('receipt'));

        return $this->payload($request->user());
    }

    /** SMS left, prices, bank, top-ups and history */
    public function sms(Request $request): JsonResponse
    {
        return response()->json(['data' => \App\Services\Sms\SmsTopupService::info($request->user()->tenant)]);
    }

    /** {amount, receipt: base64 photo / PDF} */
    public function smsTopup(Request $request, \App\Services\Sms\SmsTopupService $topups): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(
            ['amount' => ['required', 'numeric', 'min:1'], 'receipt' => ['required', 'string']],
            ['amount.required' => 'Type the amount you paid.', 'receipt.required' => 'Choose the receipt photo.'],
        );
        $topups->upload($request->user()->tenant, $request->user(), (float) $data['amount'], $data['receipt']);

        return response()->json(['data' => \App\Services\Sms\SmsTopupService::info($request->user()->tenant->fresh())], 201);
    }

    private function payload(User $user): JsonResponse
    {
        return response()->json(self::profile($user->fresh('tenant')));
    }

    /** Also used by AuthController after login */
    public static function profile(User $user): array
    {
        return ProfileService::payload($user, url('/api/v1/me/photo'), url('/api/v1/me/logo'));
    }

    private function image(string $kind, int $ownerId): Response
    {
        $image = Image::query()->where('kind', $kind)->where('owner_id', $ownerId)->firstOrFail()->makeVisible('data');

        return response($image->bytes(), 200, [
            'Content-Type' => $image->mime,
            'Cache-Control' => 'private, max-age=31536000',
        ]);
    }
}
