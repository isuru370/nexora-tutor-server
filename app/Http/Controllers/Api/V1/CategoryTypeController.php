<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CategoryType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The teacher's category names.
 *
 *   GET    /api/v1/category-types
 *   POST   /api/v1/category-types         {name}   (same name twice = the same row)
 *   DELETE /api/v1/category-types/{id}    classes that used it keep their category
 */
class CategoryTypeController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => CategoryType::forCurrentTenant()->map(fn (CategoryType $t) => $this->item($t))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);

        $type = CategoryType::findOrMake($data['name']);

        return response()->json(['data' => $this->item($type)], $type->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(int $categoryType): JsonResponse
    {
        CategoryType::query()->findOrFail($categoryType)->delete();

        return response()->json(['message' => 'Category removed.']);
    }

    private function item(CategoryType $type): array
    {
        return ['id' => $type->id, 'name' => $type->name];
    }
}
