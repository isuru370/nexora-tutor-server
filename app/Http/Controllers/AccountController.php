<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\Account\AccountDeletion;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Public pages for Google Play (privacy policy, how to delete the account)
 * and "Delete my account" for the app, the website and Nexora admins.
 */
class AccountController extends Controller
{
    public function __construct(private AccountDeletion $deletion) {}

    public function privacy(): View
    {
        return view('legal.privacy');
    }

    public function deletePage(): View
    {
        return view('legal.delete-account', ['days' => AccountDeletion::DAYS]);
    }

    // App ------------------------------------------------------------------

    /** POST /api/v1/me/delete-account {reason?} */
    public function apiRequest(Request $request): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $this->deletion->request($request->user(), $data['reason'] ?? null);

        return response()->json(ProfileController::profile($request->user()->fresh('tenant')));
    }

    /** POST /api/v1/me/delete-account/cancel */
    public function apiCancel(Request $request): JsonResponse
    {
        $this->deletion->cancel($request->user());

        return response()->json(ProfileController::profile($request->user()->fresh('tenant')));
    }

    // Website --------------------------------------------------------------

    public function webRequest(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
            'confirm' => ['required', 'in:DELETE'],
        ], ['confirm.in' => 'Type DELETE to confirm.', 'confirm.required' => 'Type DELETE to confirm.']);
        $this->deletion->request($request->user(), $data['reason'] ?? null);

        return back()->with('status', 'Your request was sent to Nexora. Your account and all its data will be deleted within '.AccountDeletion::DAYS.' days.');
    }

    public function webCancel(Request $request): RedirectResponse
    {
        $this->deletion->cancel($request->user());

        return back()->with('status', 'The delete request was cancelled.');
    }

    // Nexora admin -----------------------------------------------------------

    /** Deletes the tutor and everything: type the tutor's mobile to confirm */
    public function purge(Request $request, Tenant $tenant): RedirectResponse
    {
        $mobile = (string) $tenant->users()->orderBy('id')->value('mobile');
        $typed = preg_replace('/\D/', '', (string) $request->input('confirm'));
        if ($mobile === '' || ! in_array($typed, [$mobile, '0'.substr($mobile, 2)], true)) {
            throw ValidationException::withMessages(['confirm' => 'Type the tutor\'s mobile number to confirm.']);
        }

        $name = $tenant->name ?? 'The tutor';
        $rows = $this->deletion->purge($tenant);

        return redirect()->route('admin.index')->with('status', "{$name} and all their data were deleted ({$rows} records).");
    }
}
