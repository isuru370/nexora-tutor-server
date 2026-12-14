<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Services\Sms\SmsSenderService;
use App\Support\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tutor web: SMS sender ID.
 *
 *   GET  /sms-sender           what it is, prices, choose a name + accept
 *   POST /sms-sender
 *   GET  /sms-sender/pay       bank details + receipt upload
 *   POST /sms-sender/receipt
 */
class SmsSenderController extends Controller
{
    public function __construct(protected SmsSenderService $senders)
    {
    }

    public function show(Request $request): View
    {
        $tenant = $request->user()->tenant;

        return view('sender.show', [
            'tenant' => $tenant,
            'info' => SmsSenderService::info($tenant),
            'pricing' => PlatformSettings::smsPricing(),
            'defaultSender' => config('services.sms.sender_id'),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $request->validate(['sender_name' => ['required', 'string', 'max:100']], ['sender_name.required' => 'Sender ID නම ගහන්න.']);

        $this->senders->start($request->user()->tenant, $request->input('sender_name'), $request->boolean('accept'));

        return redirect()->route('sender.pay');
    }

    public function pay(Request $request): View|RedirectResponse
    {
        $tenant = $request->user()->tenant;

        if ($tenant->sms_sender_status !== Tenant::SENDER_PAYMENT) {
            return redirect()->route('sender.show');
        }

        return view('sender.pay', [
            'tenant' => $tenant,
            'bank' => PlatformSettings::bank(),
            'fee' => PlatformSettings::smsPricing()['sender_id_fee'],
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $request->validate(
            ['receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']],
            [
                'receipt.required' => 'Choose the receipt photo or PDF.',
                'receipt.mimes' => 'The receipt must be a photo (JPG, PNG) or a PDF.',
                'receipt.max' => 'The file must be smaller than 5 MB.',
            ],
        );

        $this->senders->uploadReceipt($request->user()->tenant, $request->user(), $request->file('receipt'));

        return redirect()->route('sender.show')->with('status', 'Receipt sent to Nexora. We will check it soon.');
    }
}
