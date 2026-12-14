<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\CardReplacement;
use App\Services\Cards\CardReplaceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Web: replace a student's card (same CardReplaceService as the app). */
class CardReplaceController extends Controller
{
    public function create(Request $request): View
    {
        return view('cards.replace', [
            'fees' => Admission::query()
                ->where('type', Admission::CARD_REPLACE)
                ->where('is_active', true)
                ->orderBy('sort_order')->orderBy('name')
                ->get(),
            'card' => (string) $request->query('card', ''),
            'recent' => CardReplacement::query()->with('student')->latest('id')->limit(5)->get(),
            'clientUuid' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request, CardReplaceService $service): RedirectResponse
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

        $student = $result['student'];
        $text = $student->initial_name.': new card '.$result['replacement']->new_card.' (old card '.$result['replacement']->old_card.' no longer works).';

        // Paid: show the receipt to print
        if ($result['receipt']) {
            return redirect()->route('receipts.show', $result['receipt']->id)->with('status', $text);
        }

        return redirect()->route('students.show', $student->id)->with('status', $text);
    }
}
