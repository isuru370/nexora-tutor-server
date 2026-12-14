<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The tutor's admission items.
 *
 *   GET  /api/v1/admissions              all (active and inactive)
 *   POST /api/v1/admissions              {name, amount, is_active}
 *   PUT  /api/v1/admissions/{id}         {name, amount, is_active}
 */
class AdmissionController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Admission::query()->orderBy('sort_order')->orderBy('name')->get()->map->toApi()->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['sort_order'] = (int) Admission::query()->max('sort_order') + 1;

        return response()->json(['data' => Admission::create($data)->toApi()], 201);
    }

    public function update(Request $request, int $admission): JsonResponse
    {
        $model = Admission::query()->findOrFail($admission);
        $model->update($this->validated($request, $model));

        return response()->json(['data' => $model->toApi()]);
    }

    public static function rules(?Admission $admission = null): array
    {
        $tenantId = app(\App\Support\TenantContext::class)->id();

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('admissions', 'name')->where('tenant_id', $tenantId)->ignore($admission?->id),
            ],
            'amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    private function validated(Request $request, ?Admission $admission = null): array
    {
        $data = $request->validate(self::rules($admission), ['name.unique' => 'You already have an admission with this name.']);
        $data['name'] = trim($data['name']);
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($admission?->is_active ?? true);

        return $data;
    }
}
