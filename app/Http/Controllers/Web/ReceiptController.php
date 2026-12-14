<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use App\Models\Student;
use App\Services\Payments\ReceiptService;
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

    /** Students who have not paid the admission yet */
    public function unpaid(Request $request): View
    {
        $search = trim((string) $request->input('search'));
        $rows = $this->receipts->unpaidAdmissions($search);

        return view('unpaid.index', [
            'rows' => $rows,
            'search' => $search,
            'total' => array_sum(array_column($rows, 'total')),
        ]);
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
