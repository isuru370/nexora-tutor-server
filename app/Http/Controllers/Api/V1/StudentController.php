<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentRequest;
use App\Http\Resources\StudentResource;
use App\Models\Student;
use App\Services\Cards\CardService;
use App\Services\Reports\Reports;
use App\Services\Reports\StudentHistory;
use App\Services\Students\StudentQuery;
use App\Services\Students\StudentService;
use App\Support\CardNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 *   GET  /api/v1/students?search=&grade=      all my students (no photo bytes)
 *   POST /api/v1/students                     add (photo: base64)
 *   GET  /api/v1/students/{id}
 *   PUT  /api/v1/students/{id}                edit
 *   GET  /api/v1/students/{id}/photo          the photo (JPEG)
 *   GET  /api/v1/students/card/{number}       find by the printed card (QR scan)
 *   POST /api/v1/students/{id}/replace-card   {card_number}: lost card -> new card
 */
class StudentController extends Controller
{
    public function __construct(protected StudentService $students)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $students = StudentQuery::search($request->string('search')->toString(), $request->input('grade'))
            ->get();

        return StudentResource::collection($students);
    }

    public function store(StudentRequest $request): JsonResponse
    {
        $student = $this->students->create($request->validated(), $request->input('photo'));

        return (new StudentResource($student->fresh('grade')))
            ->response()
            ->setStatusCode($student->wasRecentlyCreated ? 201 : 200);
    }

    public function show(int $student): StudentResource
    {
        return new StudentResource(Student::query()->with('grade')->findOrFail($student));
    }

    /** POST /students/{id}/active {active: true|false}: switch on / off (never deleted) */
    public function active(\Illuminate\Http\Request $request, int $student): StudentResource
    {
        $request->validate(['active' => ['required', 'boolean']]);
        $model = \App\Models\Student::query()->findOrFail($student);
        $request->boolean('active') ? $model->activate() : $model->deactivate();

        return new StudentResource($model->fresh('grade'));
    }

    public function update(StudentRequest $request, int $student): StudentResource
    {
        $model = Student::query()->findOrFail($student);
        $this->students->update($model, $request->validated(), $request->input('photo'));

        return new StudentResource($model->fresh('grade'));
    }

    public function photo(int $student): Response
    {
        $photo = Student::query()->findOrFail($student)->photo()->firstOrFail()->makeVisible('data');

        return response(base64_decode($photo->data), 200, [
            'Content-Type' => $photo->mime,
            'Cache-Control' => 'private, max-age=31536000',
        ]);
    }

    public function replaceCard(Request $request, int $student, CardService $cards): StudentResource
    {
        $request->validate(['card_number' => ['required', 'string', 'max:50']]);

        $model = Student::query()->findOrFail($student);
        $cards->replace($model, (string) CardNumber::normalize($request->input('card_number')));

        return new StudentResource($model->fresh('grade'));
    }

    public function byCard(string $number): StudentResource
    {
        $student = Student::query()
            ->with('grade')
            ->where('card_number', CardNumber::normalize($number))
            ->firstOrFail();

        return new StudentResource($student);
    }

    /** GET /students/{id}/history?month=2026-12: attendance per class + payments of the month */
    public function history(Request $request, int $student, StudentHistory $history): JsonResponse
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now(Reports::tz())->format('Y-m');

        return response()->json(['data' => $history->month(Student::query()->findOrFail($student), $month)]);
    }
}
