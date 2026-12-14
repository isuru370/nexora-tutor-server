<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\V1\AdmissionController as ApiAdmissions;
use App\Http\Controllers\Controller;
use App\Models\Admission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tutor web: admission items.
 *
 *   GET  /admissions          list + add
 *   POST /admissions
 *   PUT  /admissions/{id}     name, amount, type, active
 */
class AdmissionController extends Controller
{
    public function index(): View
    {
        return view('admissions.index', [
            'admissions' => Admission::query()->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('add', ApiAdmissions::rules(), ['name.unique' => 'You already have an admission with this name.']);

        Admission::create([
            'name' => trim($data['name']),
            'amount' => $data['amount'],
            'type' => $data['type'] ?? Admission::NEW_STUDENT,
            'is_active' => true,
            'sort_order' => (int) Admission::query()->max('sort_order') + 1,
        ]);

        return back()->with('status', 'Admission added.');
    }

    public function update(Request $request, int $admission): RedirectResponse
    {
        $model = Admission::query()->findOrFail($admission);
        $data = $request->validateWithBag('edit'.$model->id, ApiAdmissions::rules($model), ['name.unique' => 'You already have an admission with this name.']);

        $model->update([
            'name' => trim($data['name']),
            'amount' => $data['amount'],
            'type' => $data['type'] ?? $model->type ?? Admission::NEW_STUDENT,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('status', $model->name.' saved.');
    }
}
