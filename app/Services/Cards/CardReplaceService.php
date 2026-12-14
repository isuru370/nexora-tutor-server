<?php

namespace App\Services\Cards;

use App\Models\Admission;
use App\Models\CardReplacement;
use App\Models\Student;
use App\Models\User;
use App\Services\Payments\ReceiptService;
use App\Support\CardNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Replace card (needs internet):
 *   old card (scan / type) -> new card (scan / type) -> reason -> fee ticked or free.
 * The old card stops working, the new one goes to the student, the fee
 * (card_replace admissions) gets a receipt, and the reason is kept.
 */
class CardReplaceService
{
    public function __construct(protected CardService $cards, protected ReceiptService $receipts)
    {
    }

    /** @return array{replacement: CardReplacement, student: Student, receipt: ?\App\Models\Receipt} */
    public function replace(
        string $oldCard,
        string $newCard,
        string $reason,
        ?string $note,
        array $admissionIds,
        string $clientUuid,
        User $by,
    ): array {
        if ($done = CardReplacement::query()->where('client_uuid', $clientUuid)->with('student', 'receipt.items')->first()) {
            return ['replacement' => $done, 'student' => $done->student, 'receipt' => $done->receipt];
        }

        $old = CardNumber::normalize($oldCard);
        $new = CardNumber::normalize($newCard);

        if (! in_array($reason, CardReplacement::REASONS, true)) {
            throw ValidationException::withMessages(['reason' => 'Choose why the card is replaced.']);
        }

        $student = $old ? Student::query()->where('card_number', $old)->first() : null;
        if (! $student) {
            throw ValidationException::withMessages(['old_card' => 'No student has this card. Check the number or scan it again.']);
        }

        if (! $new) {
            throw ValidationException::withMessages(['new_card' => 'Scan or type the new card.']);
        }

        $fees = Admission::query()
            ->where('type', Admission::CARD_REPLACE)
            ->whereIn('id', $admissionIds)
            ->get();

        if ($fees->count() !== count(array_unique($admissionIds))) {
            throw ValidationException::withMessages(['admission_ids' => 'This fee is not a card replace fee in your list.']);
        }

        $result = DB::transaction(function () use ($student, $old, $new, $reason, $note, $fees, $clientUuid, $by) {
            try {
                $this->cards->replace($student, $new);
            } catch (ValidationException $e) {
                // The card service talks about "card_number": here it is the new card
                throw ValidationException::withMessages(['new_card' => $e->errors()['card_number'] ?? collect($e->errors())->flatten()->all()]);
            }

            $receipt = $fees->isNotEmpty()
                ? $this->receipts->payCardReplace($student, $fees, $new, $clientUuid, $by)
                : null;

            $replacement = CardReplacement::create([
                'client_uuid' => $clientUuid,
                'student_id' => $student->id,
                'old_card' => $old,
                'new_card' => $new,
                'reason' => $reason,
                'note' => filled($note) ? trim($note) : null,
                'receipt_id' => $receipt?->id,
                'replaced_by' => $by->id,
            ]);

            return ['replacement' => $replacement, 'student' => $student->fresh('grade'), 'receipt' => $receipt];
        });

        // SMS after the save (a failed SMS does not undo the replace)
        if ($result['receipt']) {
            $this->receipts->smsParent($result['receipt']);
        }

        return $result;
    }
}
