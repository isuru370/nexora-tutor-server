<?php

namespace App\Services\Cards;

use App\Models\IdCard;
use App\Models\Student;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Printed student ID cards.
 *
 *  Super admin (web /admin): prefix, then download N cards (made and locked at once).
 *  Teacher (app + web):      a new student gets a free card; Replace card
 *                            gives a new card and disables the lost one;
 *                            sees how many free cards are left (stock).
 *
 * Super admin methods take the Tenant and query by tenant_id themselves
 * (the admin is not inside that teacher's tenant).
 */
class CardService
{
    public const MAX_PER_GENERATE = 1000;

    /** ST001 ... ST999, then ST1000 */
    public const DIGITS = 3;

    /** Tutor is told to call Nexora below this many free cards */
    public const LOW_STOCK = 15;

    /* ------------------------------------------------------------------ */
    /* Super admin                                                         */
    /* ------------------------------------------------------------------ */

    public function setPrefix(Tenant $tenant, string $prefix): void
    {
        $prefix = strtoupper(trim($prefix));

        if (! preg_match('/^[A-Z][A-Z0-9]{1,5}$/', $prefix)) {
            throw ValidationException::withMessages(['prefix' => 'Use 2-6 letters or numbers, starting with a letter (e.g. ST).']);
        }

        if ($tenant->card_prefix && $tenant->card_prefix !== $prefix && $this->cards($tenant)->exists()) {
            throw ValidationException::withMessages(['prefix' => 'Cards are already made with '.$tenant->card_prefix.'. The prefix cannot change now.']);
        }

        if (Tenant::query()->where('card_prefix', $prefix)->whereKeyNot($tenant->id)->exists()) {
            throw ValidationException::withMessages(['prefix' => 'Another tutor already has this prefix.']);
        }

        $tenant->forceFill(['card_prefix' => $prefix])->save();
    }

    /**
     * Make the next $count cards and mark them downloaded, in one step.
     * A downloaded card is never given out again and cannot be changed.
     *
     * @return Collection<int, string> the numbers, e.g. ST026 ... ST050
     */
    public function issue(Tenant $tenant, int $count): Collection
    {
        if (! $tenant->card_prefix) {
            throw ValidationException::withMessages(['count' => 'Set the card prefix first.']);
        }

        if ($count < 1 || $count > self::MAX_PER_GENERATE) {
            throw ValidationException::withMessages(['count' => 'Download 1 to '.self::MAX_PER_GENERATE.' cards at a time.']);
        }

        return DB::transaction(function () use ($tenant, $count) {
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $start = $locked->last_card_number + 1;
            $now = now();

            $rows = [];
            for ($sequence = $start; $sequence < $start + $count; $sequence++) {
                $rows[] = [
                    'tenant_id' => $locked->id,
                    'number' => $this->number($locked->card_prefix, $sequence),
                    'sequence' => $sequence,
                    'printed_at' => $now,       // downloaded
                    'print_count' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                IdCard::query()->withoutGlobalScope('tenant')->insert($chunk);
            }

            $locked->forceFill(['last_card_number' => $start + $count - 1])->save();
            $tenant->last_card_number = $locked->last_card_number;

            return collect($rows)->pluck('number');
        });
    }

    /** The number the next download starts from */
    public function nextNumber(Tenant $tenant): ?string
    {
        return $tenant->card_prefix ? $this->number($tenant->card_prefix, $tenant->last_card_number + 1) : null;
    }

    /**
     * Downloaded by Nexora = issued to the tutor.
     *   given     a student has it (and it still works)
     *   disabled  replaced (lost card)
     *   free      in stock = issued - given - replaced
     *
     * @return array{total: int, given: int, free: int, disabled: int, low: bool}
     */
    public function stats(Tenant $tenant): array
    {
        $row = $this->cards($tenant)->selectRaw('
            COUNT(*) as total,
            SUM(CASE WHEN student_id IS NOT NULL AND disabled_at IS NULL THEN 1 ELSE 0 END) as given,
            SUM(CASE WHEN disabled_at IS NOT NULL THEN 1 ELSE 0 END) as disabled,
            SUM(CASE WHEN student_id IS NULL AND disabled_at IS NULL THEN 1 ELSE 0 END) as free
        ')->first();

        $free = (int) $row->free;

        return [
            'total' => (int) $row->total,
            'given' => (int) $row->given,
            'disabled' => (int) $row->disabled,
            'free' => $free,
            'low' => $free < self::LOW_STOCK,
        ];
    }

    public function number(string $prefix, int $sequence): string
    {
        return $prefix.str_pad((string) $sequence, self::DIGITS, '0', STR_PAD_LEFT);
    }

    protected function cards(Tenant $tenant)
    {
        return IdCard::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id);
    }

    /* ------------------------------------------------------------------ */
    /* Teacher (inside their tenant)                                       */
    /* ------------------------------------------------------------------ */

    /** Free cards the tutor still has, for the app / web */
    public function stockFor(Tenant $tenant): array
    {
        $stats = $this->stats($tenant);

        return [
            'issued' => $stats['total'],
            'given' => $stats['given'],
            'free' => $stats['free'],
            'replaced' => $stats['disabled'],
            'low' => $stats['low'],
            'low_limit' => self::LOW_STOCK,
            'contact' => config('services.nexora.contact_phone'),
        ];
    }

    /** null when the card can be given to $student (or a new student), else why not */
    public function problem(?string $number, ?int $studentId = null): ?string
    {
        $card = IdCard::query()->where('number', $number)->first();

        if (! $card) {
            return 'This is not one of your cards. Check the number or scan the card again.';
        }

        if ($card->disabled_at) {
            return 'This card was replaced and cannot be used again.';
        }

        if ($card->student_id && (int) $card->student_id !== (int) $studentId) {
            return 'This card is already given to another student.';
        }

        return null;
    }

    /** Give the card to the student (new student, or the web form changed it) */
    public function assign(Student $student): void
    {
        IdCard::query()
            ->where('student_id', $student->id)
            ->where('number', '!=', $student->card_number)
            ->whereNull('disabled_at')
            ->update(['student_id' => null]);

        IdCard::query()->where('number', $student->card_number)->update(['student_id' => $student->id]);
    }

    /** Lost card: the new card goes to the student, the old one never works again */
    public function replace(Student $student, string $newNumber): Student
    {
        if ($newNumber === $student->card_number) {
            throw ValidationException::withMessages(['card_number' => 'This is the card the student already has.']);
        }

        if ($problem = $this->problem($newNumber, $student->id)) {
            throw ValidationException::withMessages(['card_number' => $problem]);
        }

        return DB::transaction(function () use ($student, $newNumber) {
            IdCard::query()
                ->where('number', $student->card_number)
                ->update(['disabled_at' => now(), 'disabled_reason' => 'Replaced by '.$newNumber]);

            $student->update(['card_number' => $newNumber]);
            IdCard::query()->where('number', $newNumber)->update(['student_id' => $student->id]);

            return $student;
        });
    }
}
