<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use App\Services\Dashboard\Dashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/dashboard  the same numbers as the web dashboard, for the app.
 * The phone keeps the last answer to show offline.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, Dashboard $dashboard): JsonResponse
    {
        $d = $dashboard->data();
        $kind = fn (Receipt $r) => $r->items->pluck('kind')->unique()->values()->all();

        return response()->json(['data' => [
            'at' => now()->toIso8601String(),
            'stats' => $d['stats'],
            'today' => $d['sessions']->map(fn ($s) => $s['session']->toApi() + [
                'present' => $s['present'],
                'enrolled' => $s['enrolled'],
                'state' => $s['state'],
            ])->values(),
            'money' => $d['money'],
            'months' => $d['months'],
            'latest' => $d['latest']->map(fn (Receipt $r) => [
                'id' => $r->id,
                'receipt_no' => $r->receipt_no ?? $r->offline_receipt_no,
                'student_name' => $r->student?->initial_name,
                'total' => (float) $r->total,
                'paid_at' => $r->paid_at?->toIso8601String(),
                'cancelled' => $r->cancelled_at !== null,
                'kinds' => $kind($r),
            ])->values(),
            'attendance' => [
                'percent' => (float) $d['attendance']['percent'],
                'came' => (int) $d['attendance']['came'],
                'absent' => (int) $d['attendance']['absent'],
                'held' => (int) $d['attendance']['held'],
            ],
            'fee_due' => [
                'count' => $d['feeDue']['count'],
                'people' => $d['feeDue']['people'],
                'students' => $d['feeDue']['students']->map(fn ($s) => ['id' => $s->id, 'name' => $s->initial_name, 'card_number' => $s->card_number])->values(),
            ],
            'unpaid_admissions' => $d['unpaid'],
            // SMS left (only with an approved sender ID)
            'sms' => [
                'approved' => $request->user()->tenant->canSendSms(),
                'balance' => (int) $request->user()->tenant->sms_balance,
            ],
            'birthdays' => $d['birthdays']->map(fn ($s) => ['id' => $s->id, 'name' => $s->initial_name, 'card_number' => $s->card_number])->values(),
        ]]);
    }
}
