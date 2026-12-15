<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Services\Payments\ClassFeeService;
use App\Services\Reports\AdmissionReport;
use App\Support\Export;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Expenses: add, change, remove, by month (+ Excel / PDF). */
class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        $month = $this->month($request);
        $category = (string) $request->input('category');
        $query = $this->query($month, $category);

        if (in_array($request->input('format'), ['xlsx', 'pdf'], true)) {
            $all = $query->get();

            return Export::respond(
                $request,
                'Expenses - '.\Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y').($category ? ' - '.$category : ''),
                ['Date', 'Category', 'Description', 'Paid by', 'Amount (Rs.)'],
                $all->map(fn (Expense $e) => [
                    $e->date->format('Y-m-d'), $e->category, $e->description,
                    ClassFeeService::METHODS[$e->payment_method] ?? $e->payment_method, (float) $e->amount,
                ])->all(),
                [12, 20, 40, 14, 14],
                (float) $all->sum('amount'),
            );
        }

        $all = $this->query($month, '')->get();

        return view('expenses.index', [
            'month' => $month,
            'months' => AdmissionReport::months(),
            'category' => $category,
            'expenses' => $query->paginate(30)->withQueryString(),
            'total' => (float) $all->sum('amount'),
            'income' => (float) \App\Models\Receipt::query()->whereNull('cancelled_at')
                ->where('paid_at', '>=', \Carbon\CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', AdmissionReport::tz())->startOfDay()->utc())
                ->where('paid_at', '<', \Carbon\CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', AdmissionReport::tz())->startOfDay()->addMonth()->utc())
                ->sum('total'),
            'byCategory' => $all->groupBy('category')->map(fn ($list) => (float) $list->sum('amount'))->sortDesc(),
            'categories' => Expense::categoryNames(),
            'methods' => ClassFeeService::METHODS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        Expense::create($data + ['added_by' => $request->user()->id]);

        return redirect()->route('expenses.index', ['month' => substr($data['date'], 0, 7)])->with('status', 'Expense added.');
    }

    public function update(Request $request, int $expense): RedirectResponse
    {
        $model = Expense::query()->findOrFail($expense);
        $data = $this->validated($request);
        $model->update($data);

        return redirect()->route('expenses.index', ['month' => substr($data['date'], 0, 7)])->with('status', 'Expense saved.');
    }

    public function destroy(int $expense): RedirectResponse
    {
        $model = Expense::query()->findOrFail($expense);
        $model->delete();

        return back()->with('status', 'Expense removed.');
    }

    private function validated(Request $request): array
    {
        try {
            $data = $request->validate(Expense::rules(), ['amount.min' => 'Enter the amount.']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            session()->flash('_form', $request->input('_form', 'add'));
            throw $e;
        }

        try {
            Expense::checkWithinIncome($data['date'], (float) $data['amount'], $request->route('expense') ? (int) $request->route('expense') : null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            session()->flash('_form', $request->input('_form', 'add'));
            throw $e;
        }

        return ['payment_method' => $data['payment_method'] ?? 'cash', 'category' => trim($data['category'])] + $data;
    }

    private function month(Request $request): string
    {
        $month = (string) $request->input('month');

        return AdmissionReport::range($month) ? $month : now(AdmissionReport::tz())->format('Y-m');
    }

    private function query(string $month, string $category)
    {
        $from = \Carbon\Carbon::createFromFormat('Y-m-d', $month.'-01');

        return Expense::query()
            ->whereOnDay('date', '>=', $from->toDateString())->whereOnDay('date', '<=', $from->copy()->endOfMonth()->toDateString())
            ->when($category !== '', fn ($q) => $q->where('category', $category))
            ->orderByDesc('date')->orderByDesc('id');
    }
}
