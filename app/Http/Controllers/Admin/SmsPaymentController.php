<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SmsSenderPayment;
use App\Services\Sms\SmsSenderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Super admin: SMS sender ID receipts from tutors.
 *
 *   GET  /admin/sms-payments                     to check first, then the rest
 *   GET  /admin/sms-payments/{payment}/receipt   the photo / PDF
 *   POST /admin/sms-payments/{payment}           {decision: ok|unclear, note}
 */
class SmsPaymentController extends Controller
{
    public function index(): View
    {
        $payments = SmsSenderPayment::query()->withoutReceipt()
            ->with('tenant.owner')
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest('id')
            ->limit(200)
            ->get();

        return view('admin.payments', ['payments' => $payments]);
    }

    public function receipt(SmsSenderPayment $payment): Response
    {
        $name = 'receipt-'.$payment->sender_name.'-'.$payment->id.($payment->isPdf() ? '.pdf' : '.jpg');

        return response($payment->bytes(), 200, [
            'Content-Type' => $payment->receipt_mime,
            'Content-Disposition' => 'inline; filename="'.$name.'"',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function review(Request $request, SmsSenderPayment $payment, SmsSenderService $senders): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:ok,unclear'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $senders->review($payment, $request->user(), $data['decision'] === 'ok', $data['note'] ?? null);

        $tutor = $payment->tenant->name ?? 'Tutor';

        return back()->with('status', $data['decision'] === 'ok'
            ? "{$tutor}: receipt OK, sender ID {$payment->sender_name} approved."
            : "{$tutor}: asked for a clear receipt.");
    }
}
