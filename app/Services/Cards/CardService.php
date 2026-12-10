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
 *  Super admin (web /admin): prefix, generate, numbers to download, mark printed.
 *  Teacher (app + web):      a new student gets a free card; Replace card
 *                            gives a new card and disables the lost one.
 *
 * Super admin methods take the Tenant and query by tenant_id themselves
 * (the admin is not inside that teacher's tenant).
 */
class CardService
{
    public const MAX_PER_GENERATE = 1000;

    public const DIGITS = 4;

    /* ------------------------------------------------------------------ */
    /* Super admin                                                         */
    /* ------------------------------------------------------------------ */

    public function setPrefix(Tenant $tenant, string $prefix): void
    {
        $prefix = strtoupper(trim($prefix));

        if (! preg_match('/^[A-Z][A-Z0-9]{1,5}$/', $prefix)) {
            throw ValidationException::withMessages(['prefix' => 'Use 2-6 letters or numbers, starting with a letter (e.g. SSM).']);
        }

        if ($tenant->card_prefix && $tenant->card_prefix !== $prefix && $this->cards($tenant)->exists()) {
            throw ValidationException::withMessages(['prefix' => 'Cards are already made with '.$tenant->card_prefix.'. The prefix cannot change now.']);
        }

        if (Tenant::query()->where('card_prefix', $prefix)->whereKeyNot($tenant->id)->exists()) {
            throw ValidationException::withMessages(['prefix' => 'Another tutor already has this prefix.']);
        }

        $tenant->forceFill(['card_prefix' => $prefix])->save();
    }

    /** @return Collection<int, string> the new numbers */
    public function generate(Tenant $tenant, int $count): Collection
    {
        if (! $tenant->card_prefix) {
            throw ValidationException::withMessages(['count' => 'Set the card prefix first.']);
        }

        if ($count < 1 || $count > self::MAX_PER_GENERATE) {
            throw ValidationException::withMessages(['count' => 'Make 1 to '.self::MAX_PER_GENERATE.' cards at a time.']);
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

    /**
     * Cards to put in a ZIP: the next ones not printed yet, or a range again.
     *
     * @return Collection<int, string>
     */
    public function forDownload(Tenant $tenant, int $count, ?int $from = null): Collection
    {
        $count = max(1, min($count, self::MAX_PER_GENERATE));
        $query = $this->cards($tenant)->whereNull('disabled_at')->orderBy('sequence');

        $from === null
            ? $query->whereNull('printed_at')
            : $query->where('sequence', '>=', $from);

        return $query->limit($count)->pluck('number');
    }

    /** After the ZIP was made in the browser */
    public function markPrinted(Tenant $tenant, array $numbers): int
    {
        $cards = $this->cards($tenant)->whereIn('number', $numbers);

        (clone $cards)->whereNull('printed_at')->update(['printed_at' => now()]);

        return $cards->increment('print_count');
    }

    /** @return array{total: int, printed: int, not_printed: int, given: int, free: int, disabled: int} */
    public function stats(Tenant $tenant): array
    {
        $row = $this->cards($tenant)->selectRaw('
            COUNT(*) as total,
            SUM(CASE WHEN printed_at IS NOT NULL THEN 1 ELSE 0 END) as printed,
            SUM(CASE WHEN student_id IS NOT NULL THEN 1 ELSE 0 END) as given,
            SUM(CASE WHEN disabled_at IS NOT NULL THEN 1 ELSE 0 END) as disabled
        ')->first();

        $total = (int) $row->total;
        $printed = (int) $row->printed;
        $given = (int) $row->given;
        $disabled = (int) $row->disabled;

        return [
            'total' => $total,
            'printed' => $printed,
            'not_printed' => $total - $printed,
            'given' => $given,
            'disabled' => $disabled,
            'free' => max(0, $total - $given - $disabled),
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
