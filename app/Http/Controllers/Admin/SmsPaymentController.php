<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SmsLedger;
use App\Models\SmsSenderPayment;
use App\Models\SmsTopup;
use App\Services\Sms\SmsSenderService;
use App\Services\Sms\SmsTopupService;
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

        $topups = SmsTopup::query()->withoutReceipt()
            ->with('tenant.owner')
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest('id')
            ->limit(200)
            ->get();

        return view('admin.payments', [
            'payments' => $payments,
            'topups' => $topups,
            'profit' => self::profit(),
        ]);
    }

    /** This month and last month: SMS sent, what tutors paid, what it cost, profit */
    public static function profit(): array
    {
        $tz = config('services.nexora.timezone', 'Asia/Colombo');
        $out = [];
        foreach ([0, 1] as $back) {
            $start = now($tz)->startOfMonth()->subMonthsNoOverflow($back);
            $row = SmsLedger::query()
                ->whereIn('type', [SmsLedger::SEND, SmsLedger::REFUND])
                ->whereBetween('created_at', [$start->copy()->utc(), $start->copy()->endOfMonth()->utc()])
                ->selectRaw('-SUM(sms) as sms, -SUM(sms * rate) as income, -SUM(sms * cost) as cost')
                ->first();
            $sms = (int) ($row->sms ?? 0);
            $income = round((float) ($row->income ?? 0), 2);
            $cost = round((float) ($row->cost ?? 0), 2);
            $out[] = ['month' => $start->format('F Y'), 'sms' => $sms, 'income' => $income, 'cost' => $cost, 'profit' => round($income - $cost, 2)];
        }

        return [
            'months' => $out,
            // SMS tutors bought and not used yet (Nexora's provider balance must cover them)
            'unused' => (int) \App\Models\Tenant::query()->sum('sms_balance'),
        ];
    }

    public function topupReceipt(SmsTopup $topup): Response
    {
        return response($topup->bytes(), 200, [
            'Content-Type' => $topup->receipt_mime,
            'Content-Disposition' => 'inline; filename="sms-topup-'.$topup->id.($topup->isPdf() ? '.pdf' : '.jpg').'"',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function reviewTopup(Request $request, SmsTopup $topup, SmsTopupService $topups): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:ok,unclear'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $topups->review($topup, $request->user(), $data['decision'] === 'ok', $data['note'] ?? null);
        $tutor = $topup->tenant->name ?? 'Tutor';

        return back()->with('status', $data['decision'] === 'ok'
            ? "{$tutor}: ".number_format($topup->sms).' SMS added.'
            : "{$tutor}: asked for a clear receipt.");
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
