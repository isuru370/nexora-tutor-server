<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Models\CardReplacement;
use App\Services\Cards\CardReplaceService;
use App\Services\Payments\ReceiptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 *   POST /api/v1/cards/replace
 *        {client_uuid, old_card, new_card, reason: lost|damaged|stolen|other, note?, admission_ids: []}
 *   -> {student, replacement, receipt (null when free)}
 */
class CardReplaceController extends Controller
{
    public function __invoke(Request $request, CardReplaceService $service, ReceiptService $receipts): JsonResponse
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

        $receipt = $result['receipt'];

        return response()->json([
            'student' => (new StudentResource($result['student']))->resolve(),
            'replacement' => [
                'old_card' => $result['replacement']->old_card,
                'new_card' => $result['replacement']->new_card,
                'reason' => $result['replacement']->reason,
                'note' => $result['replacement']->note,
            ],
            'receipt' => $receipt ? $receipts->toApi($receipt->loadMissing('items', 'student'), $receipts->duplicates(collect([$receipt]))) : null,
        ], $result['replacement']->wasRecentlyCreated ? 201 : 200);
    }
}
