<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use App\Models\Student;
use App\Services\Payments\ReceiptService;
use App\Services\Reports\AdmissionReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Tutor web: pay admissions and show / print the receipt.
 *
 *   POST /students/{id}/admissions   ticked admissions (none ticked = no receipt)
 *   GET  /receipts/{id}              the receipt (prints on 58 mm paper)
 */
class ReceiptController extends Controller
{
    public function __construct(protected ReceiptService $receipts)
    {
    }

    public function payAdmissions(Request $request, int $student): RedirectResponse|JsonResponse
    {
        $model = Student::query()->findOrFail($student);
        $data = $request->validate([
            'admission_ids' => ['nullable', 'array', 'max:20'],
            'admission_ids.*' => ['integer'],
            'client_uuid' => ['required', 'uuid'],
        ]);

        $ids = array_values(array_unique($data['admission_ids'] ?? []));

        // Nothing paid now: no receipt
        if ($ids === []) {
            return $request->expectsJson()
                ? response()->json(['receipt' => null, 'html' => null])
                : redirect()->route('students.show', $model->id)->with('status', 'No admission paid now.');
        }

        $receipt = $this->receipts->payAdmissions(
            $model,
            array_map(fn ($id) => ['admission_id' => (int) $id], $ids),
            $data['client_uuid'],
            $request->user(),
        );

        if ($request->expectsJson()) {
            // The popup on the New student page shows it and prints it
            $data = $this->receipts->toApi($receipt, $this->receipts->duplicates(collect([$receipt])));

            return response()->json(['receipt' => $data, 'html' => view('receipts._paper', ['receipt' => $data])->render()]);
        }

        // Paid from the unpaid list: "Next" goes back there
        return redirect()->route('receipts.show', array_filter([$receipt->id, 'next' => $request->input('back') === 'unpaid' ? 'unpaid' : null]));
    }

    public const TYPES = [
        'admission' => 'Admission',
        'card_replace' => 'Card replace',
        'class_fee' => 'Class fee',
    ];

    /** All receipts: month, type, cancelled or not, search */
    public function index(Request $request): View
    {
        $filters = $this->receiptFilters($request);
        $receipts = $this->receiptQuery($filters)->paginate(30)->withQueryString();

        // Totals of the whole filter (valid receipts only), by type
        $valid = $this->receiptQuery(['status' => 'valid'] + $filters)->get();
        $byType = collect(self::TYPES)->map(fn ($label, $kind) => (float) $valid->flatMap->items->where('kind', $kind)->sum('amount'));

        return view('receipts.index', [
            'receipts' => $receipts,
            'filters' => $filters,
            'months' => AdmissionReport::months(),
            'total' => (float) $valid->sum('total'),
            'count' => $valid->count(),
            'byType' => $byType,
            'cancelledCount' => $this->receiptQuery(['status' => 'cancelled'] + $filters)->count(),
        ]);
    }

    /** GET /receipts/export?format=xlsx|pdf */
    public function exportReceipts(Request $request)
    {
        $filters = $this->receiptFilters($request);
        $receipts = $this->receiptQuery($filters)->get();
        $tz = AdmissionReport::tz();

        $rows = $receipts->map(fn (Receipt $r) => [
            $r->paid_at?->setTimezone($tz)->format('Y-m-d h:i A'),
            $r->receipt_no,
            $r->offline_receipt_no,
            $r->student?->initial_name,
            $r->student?->card_number,
            $r->items->pluck('description')->join('; '),
            self::typeText($r),
            $r->cancelled_at ? 'Cancelled: '.$r->cancel_reason : 'Valid',
            (float) $r->total,
        ])->all();

        $period = $filters['month'] ? \Carbon\Carbon::createFromFormat('Y-m', $filters['month'])->format('F Y') : 'All months';
        $type = self::TYPES[$filters['type']] ?? null;

        return \App\Support\Export::respond(
            $request,
            'Receipts - '.$period.($type ? ' - '.$type : ''),
            ['Date', 'Receipt', 'Offline no', 'Student', 'Card', 'Items', 'Type', 'Status', 'Amount (Rs.)'],
            $rows,
            [20, 12, 16, 24, 10, 36, 14, 24, 14],
            (float) $receipts->whereNull('cancelled_at')->sum('total'),
            wide: true,
        );
    }

    /** POST /receipts/{id}/cancel {reason}: kept, but not counted as income */
    public function cancel(Request $request, int $receipt): RedirectResponse
    {
        $model = Receipt::query()->findOrFail($receipt);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Write why it is cancelled.']);
        $this->receipts->cancel($model, $request->user(), $data['reason']);

        return back()->with('status', $model->receipt_no.' cancelled. It is not counted as income.');
    }

    public static function typeText(Receipt $r): string
    {
        return $r->items->pluck('kind')->unique()->map(fn ($k) => self::TYPES[$k] ?? $k)->join(', ');
    }

    private function receiptFilters(Request $request): array
    {
        $month = (string) $request->input('month', now(AdmissionReport::tz())->format('Y-m'));

        return [
            'month' => AdmissionReport::range($month) ? $month : null,
            'type' => array_key_exists((string) $request->input('type'), self::TYPES) ? (string) $request->input('type') : '',
            'status' => in_array($request->input('status'), ['valid', 'cancelled'], true) ? $request->input('status') : '',
            'search' => trim((string) $request->input('search')),
        ];
    }

    private function receiptQuery(array $f)
    {
        $range = AdmissionReport::range($f['month']);
        $search = $f['search'];

        return Receipt::query()
            ->with('items', 'student:id,initial_name,card_number')
            ->when($range, fn ($q) => $q->where('paid_at', '>=', $range[0])->where('paid_at', '<', $range[1]))
            ->when($f['type'], fn ($q) => $q->whereHas('items', fn ($i) => $i->where('kind', $f['type'])))
            ->when($f['status'] === 'valid', fn ($q) => $q->whereNull('cancelled_at'))
            ->when($f['status'] === 'cancelled', fn ($q) => $q->whereNotNull('cancelled_at'))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('receipt_no', 'like', '%'.strtoupper($search).'%')
                ->orWhere('offline_receipt_no', 'like', '%'.strtoupper($search).'%')
                ->orWhereHas('student', fn ($s) => $s->where('initial_name', 'like', '%'.$search.'%')->orWhere('card_number', 'like', '%'.strtoupper($search).'%'))))
            ->latest('paid_at')->latest('id');
    }

    /** Admissions by month: paid (with the total) and not paid */
    public function unpaid(Request $request, AdmissionReport $report): View
    {
        [$month, $tab, $search] = $this->reportFilters($request);
        $paid = $report->paid($month, $search);
        $unpaid = $report->unpaid($month, $search);

        return view('unpaid.index', [
            'month' => $month,
            'months' => AdmissionReport::months(),
            'tab' => $tab,
            'search' => $search,
            'paid' => $paid,
            'paidTotal' => $paid->sum('amount'),
            'rows' => $unpaid,
            'total' => array_sum(array_column($unpaid, 'total')),
        ]);
    }

    /** Download the list: ?format=xlsx (Excel) or pdf (print page -> Save as PDF) */
    public function export(Request $request, AdmissionReport $report)
    {
        [$month, $tab, $search] = $this->reportFilters($request);
        $tenant = $request->user()->tenant;
        $period = $month ? \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y') : 'All months';
        $title = ($tab === 'paid' ? 'Admissions paid' : 'Admissions not paid').' - '.$period;

        if ($tab === 'paid') {
            $items = $report->paid($month, $search);
            $header = ['Date', 'Receipt', 'Offline no', 'Student', 'Card', 'Admission', 'Amount (Rs.)'];
            $rows = $items->map(fn ($r) => [
                $r['date']->format('Y-m-d h:i A'), $r['receipt_no'], $r['offline_no'], $r['student'], $r['card'], $r['admission'], $r['amount'],
            ])->all();
            $total = (float) $items->sum('amount');
            $totalRow = ['Total ('.count($rows).')', null, null, null, null, null, $total];
            $widths = [20, 12, 16, 26, 10, 28, 14];
        } else {
            $items = $report->unpaid($month, $search);
            $header = ['Joined', 'Student', 'Card', 'Grade', 'Parent mobile', 'Admission from (Rs.)'];
            $rows = array_map(fn ($r) => [
                $r['student']->created_at?->setTimezone(AdmissionReport::tz())->format('Y-m-d'),
                $r['student']->initial_name,
                $r['student']->card_number,
                $r['student']->grade?->name,
                \App\Support\Phone::display($r['student']->guardian_mobile),
                (float) $r['total'],
            ], $items);
            $total = (float) array_sum(array_column($items, 'total'));
            $totalRow = ['Total ('.count($rows).')', null, null, null, null, $total];
            $widths = [12, 26, 10, 8, 16, 20];
        }

        $file = Str::slug(($tenant->name ?? 'nexora').' '.$title);

        if ($request->input('format') === 'xlsx') {
            $path = \App\Support\SimpleXlsx::make($period, $header, [...$rows, $totalRow], $widths);

            return response()->download($path, $file.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend();
        }

        return view('unpaid.print', [
            'tenant' => $tenant, 'title' => $title, 'file' => $file,
            'header' => $header, 'rows' => $rows, 'total' => $total, 'count' => count($rows),
        ]);
    }

    private function reportFilters(Request $request): array
    {
        $month = (string) $request->input('month', now(AdmissionReport::tz())->format('Y-m'));
        $month = AdmissionReport::range($month) ? $month : null; // "all" = every month
        $tab = $request->input('tab') === 'paid' ? 'paid' : 'unpaid';

        return [$month, $tab, trim((string) $request->input('search'))];
    }

    public function show(int $receipt): View
    {
        $model = Receipt::query()->with('items', 'student')->findOrFail($receipt);

        return view('receipts.show', [
            'receipt' => $this->receipts->toApi($model, $this->receipts->duplicates(collect([$model]))),
            'model' => $model,
        ]);
    }

    /** A new id for the pay form (same form sent twice = one receipt) */
    public static function newClientUuid(): string
    {
        return (string) Str::uuid();
    }
}
