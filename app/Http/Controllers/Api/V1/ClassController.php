<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClassRequest;
use App\Http\Requests\UpdateClassRequest;
use App\Http\Resources\TutorClassResource;
use App\Models\TutorClass;
use App\Services\Classes\ClassQuery;
use App\Services\Classes\ClassService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 *   GET    /api/v1/classes
 *   POST   /api/v1/classes          whole class in one request (StoreClassRequest)
 *   GET    /api/v1/classes/{id}
 *   PUT    /api/v1/classes/{id}     edit (UpdateClassRequest)
 *   DELETE /api/v1/classes/{id}     archive
 *
 * Ids are looked up through the tenant scope, so another teacher's class is 404.
 */
class ClassController extends Controller
{
    public function __construct(protected ClassService $classes)
    {
    }

    public function index(): AnonymousResourceCollection
    {
        return TutorClassResource::collection(ClassQuery::list()->get());
    }

    public function store(StoreClassRequest $request): JsonResponse
    {
        $class = $this->classes->create($request->validated());

        return (new TutorClassResource(ClassQuery::detail()->findOrFail($class->id)))
            ->response()
            ->setStatusCode($class->wasRecentlyCreated ? 201 : 200);
    }

    public function show(int $class): TutorClassResource
    {
        return new TutorClassResource(ClassQuery::detail()->findOrFail($class));
    }

    public function update(UpdateClassRequest $request, int $class): TutorClassResource
    {
        $this->classes->update(TutorClass::query()->findOrFail($class), $request->validated());

        return new TutorClassResource(ClassQuery::detail()->findOrFail($class));
    }

    public function destroy(int $class): JsonResponse
    {
        $this->classes->archive(TutorClass::query()->findOrFail($class));

        return response()->json(['message' => 'Class removed.']);
    }
}
