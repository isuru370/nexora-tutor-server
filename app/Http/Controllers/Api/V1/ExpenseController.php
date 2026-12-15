<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 *   GET    /api/v1/expenses?month=2027-01
 *   POST   /api/v1/expenses        {date, category, description?, amount, payment_method?}
 *   PUT    /api/v1/expenses/{id}
 *   DELETE /api/v1/expenses/{id}
 */
class ExpenseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->input('month')) ? $request->input('month') : now(config('services.nexora.timezone', 'Asia/Colombo'))->format('Y-m');
        $from = \Carbon\Carbon::createFromFormat('Y-m-d', $month.'-01');
        $list = Expense::query()->whereOnDay('date', '>=', $from->toDateString())->whereOnDay('date', '<=', $from->copy()->endOfMonth()->toDateString())
            ->orderByDesc('date')->orderByDesc('id')->get();

        return response()->json([
            'data' => $list->map->toApi()->values(),
            'total' => (float) $list->sum('amount'),
            'categories' => Expense::categoryNames(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(Expense::rules());
        Expense::checkWithinIncome($data['date'], (float) $data['amount']);
        $expense = Expense::create($data + ['payment_method' => $data['payment_method'] ?? 'cash', 'added_by' => $request->user()->id]);

        return response()->json(['data' => $expense->toApi()], 201);
    }

    public function update(Request $request, int $expense): JsonResponse
    {
        $model = Expense::query()->findOrFail($expense);
        $data = $request->validate(Expense::rules());
        Expense::checkWithinIncome($data['date'], (float) $data['amount'], $model->id);
        $model->update($data);

        return response()->json(['data' => $model->fresh()->toApi()]);
    }

    public function destroy(int $expense): JsonResponse
    {
        Expense::query()->findOrFail($expense)->delete();

        return response()->json(['deleted' => true]);
    }
}
