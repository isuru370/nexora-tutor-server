<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Sms\SmsTopupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tutor web: SMS balance and top-up.
 *
 *   GET  /sms          SMS left, top-up form (bank details + receipt), history
 *   POST /sms/topup    {amount, receipt}
 */
class SmsTopupController extends Controller
{
    public function index(Request $request): View
    {
        return view('sms.index', ['info' => SmsTopupService::info($request->user()->tenant, 50)]);
    }

    public function store(Request $request, SmsTopupService $topups): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(
            [
                'amount' => ['required', 'numeric', 'min:1'],
                'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            ],
            [
                'amount.required' => 'Type the amount you paid.',
                'receipt.required' => 'Choose the receipt photo or PDF.',
                'receipt.mimes' => 'The receipt must be a photo (JPG, PNG) or a PDF.',
                'receipt.max' => 'The file must be smaller than 5 MB.',
            ],
        );

        $topup = $topups->upload($request->user()->tenant, $request->user(), (float) $data['amount'], $request->file('receipt'));

        return redirect()->route('sms.index')
            ->with('status', 'Receipt sent to Nexora. '.number_format($topup->sms).' SMS will be added when it is checked.');
    }
}
