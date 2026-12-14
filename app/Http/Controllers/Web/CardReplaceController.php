<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\CardReplacement;
use App\Services\Cards\CardReplaceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Web: replace a student's card (same CardReplaceService as the app). */
class CardReplaceController extends Controller
{
    public function create(Request $request): View
    {
        return view('cards.replace', [
            'fees' => Admission::query()
                ->where('type', Admission::CARD_REPLACE)
                ->where('is_active', true)
                ->orderBy('sort_order')->orderBy('name')
                ->get(),
            'card' => (string) $request->query('card', ''),
            'recent' => CardReplacement::query()->with('student')->latest('id')->limit(5)->get(),
            'clientUuid' => (string) Str::uuid(),
        ]);
    }

    /** Card replace report: month -> how many, why, money received */
    public function report(Request $request): View
    {
        [$month, $search] = $this->reportFilters($request);
        $all = $this->reportQuery($month, $search)->get();

        return view('cards.report', [
            'month' => $month,
            'months' => \App\Services\Reports\AdmissionReport::months(),
            'search' => $search,
            'rows' => $this->reportQuery($month, $search)->paginate(30)->withQueryString(),
            'count' => $all->count(),
            'paid' => $all->filter(fn ($r) => $r->receipt && ! $r->receipt->cancelled_at)->count(),
            'total' => (float) $all->sum(fn ($r) => $r->receipt && ! $r->receipt->cancelled_at ? $r->receipt->total : 0),
            'byReason' => $all->countBy('reason'),
        ]);
    }

    public function exportReport(Request $request)
    {
        [$month, $search] = $this->reportFilters($request);
        $tz = \App\Services\Reports\AdmissionReport::tz();
        $rows = $this->reportQuery($month, $search)->get();

        return \App\Support\Export::respond(
            $request,
            'Card replace - '.($month ? \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y') : 'All months'),
            ['Date', 'Student', 'Old card', 'New card', 'Reason', 'Note', 'Receipt', 'Fee (Rs.)'],
            $rows->map(fn (CardReplacement $r) => [
                $r->created_at?->setTimezone($tz)->format('Y-m-d h:i A'),
                $r->student?->initial_name,
                $r->old_card,
                $r->new_card,
                ucfirst($r->reason),
                $r->note,
                $r->receipt ? $r->receipt->receipt_no.($r->receipt->cancelled_at ? ' (cancelled)' : '') : 'Free',
                $r->receipt && ! $r->receipt->cancelled_at ? (float) $r->receipt->total : 0.0,
            ])->all(),
            [20, 24, 10, 10, 10, 24, 20, 12],
            (float) $rows->sum(fn ($r) => $r->receipt && ! $r->receipt->cancelled_at ? $r->receipt->total : 0),
            wide: true,
        );
    }

    private function reportFilters(Request $request): array
    {
        $month = (string) $request->input('month', now(\App\Services\Reports\AdmissionReport::tz())->format('Y-m'));

        return [\App\Services\Reports\AdmissionReport::range($month) ? $month : null, trim((string) $request->input('search'))];
    }

    private function reportQuery(?string $month, string $search)
    {
        $range = \App\Services\Reports\AdmissionReport::range($month);

        return CardReplacement::query()
            ->with('student:id,initial_name,card_number', 'receipt:id,receipt_no,total,cancelled_at')
            ->when($range, fn ($q) => $q->where('created_at', '>=', $range[0])->where('created_at', '<', $range[1]))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('old_card', 'like', '%'.strtoupper($search).'%')
                ->orWhere('new_card', 'like', '%'.strtoupper($search).'%')
                ->orWhereHas('student', fn ($s) => $s->where('initial_name', 'like', '%'.$search.'%'))))
            ->latest('id');
    }

    public function store(Request $request, CardReplaceService $service): RedirectResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'old_card' => ['required', 'string', 'max:200'],
            'new_card' => ['required', 'string', 'max:200'],
            'reason' => ['required', Rule::in(CardReplacement::REASONS)],
            'note' => ['nullable', 'string', 'max:255'],
            'admission_ids' => ['nullable', 'array', 'max:10'],
            'admission_ids.*' => ['integer'],
        ], [
            'old_card.required' => 'Scan or type the card the student has now.',
            'new_card.required' => 'Scan or type the new card.',
            'reason.required' => 'Choose why the card is replaced.',
        ]);

        $result = $service->replace(
            $data['old_card'],
            $data['new_card'],
            $data['reason'],
            $data['note'] ?? null,
            $data['admission_ids'] ?? [],
            $data['client_uuid'],
            $request->user(),
        );

        $student = $result['student'];
        $text = $student->initial_name.': new card '.$result['replacement']->new_card.' (old card '.$result['replacement']->old_card.' no longer works).';

        // Paid: show the receipt to print
        if ($result['receipt']) {
            return redirect()->route('receipts.show', $result['receipt']->id)->with('status', $text);
        }

        return redirect()->route('students.show', $student->id)->with('status', $text);
    }
}
