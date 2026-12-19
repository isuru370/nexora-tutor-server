<?php

namespace App\Http\Resources;

use App\Models\ClassCategory;
use App\Models\ClassSchedule;
use App\Models\FeeOption;
use App\Models\TutorClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A class for the app. Each category also has its schedule fields flat
 * (day_of_week, start_time ...) because the app uses one schedule per
 * category; `schedules` has the full list for later.
 *
 * @mixin TutorClass
 */
class TutorClassResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'name' => $this->name,
            'grade' => $this->whenLoaded('grade', fn () => $this->grade?->name),
            'subject' => $this->whenLoaded('subject', fn () => $this->subject?->name),
            'is_active' => $this->is_active,
            'tutor_percent' => (float) ($this->tutor_percent ?? 100),
            'sessions_count' => $this->whenCounted('sessions'),
            'next_session_date' => $this->when(
                array_key_exists('next_session_date', $this->getAttributes()),
                fn () => $this->next_session_date ? substr((string) $this->next_session_date, 0, 10) : null,
            ),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories
                ->map(fn (ClassCategory $c) => $this->category($c))
                ->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    private function category(ClassCategory $c): array
    {
        $schedules = $c->relationLoaded('schedules') ? $c->schedules : collect();
        $first = $schedules->sortBy('id')->first();

        return [
            'id' => $c->id,
            'category_type_id' => $c->category_type_id,
            'name' => $c->name,
            'fee_type' => $c->fee_type,
            // Flat fields of the first day (older app versions read these)
            ...($first ? $this->schedule($first) : []),
            'schedules' => $schedules->sortBy('id')->map(fn (ClassSchedule $s) => ['id' => $s->id] + $this->schedule($s))->values(),
            'fee_options' => $c->relationLoaded('feeOptions')
                ? $c->feeOptions->map(fn (FeeOption $o) => [
                    'id' => $o->id,
                    'name' => $o->name,
                    'amount' => (float) $o->amount,
                    'is_default' => $o->is_default,
                ])->values()
                : [],
        ];
    }

    private function schedule(ClassSchedule $s): array
    {
        return [
            'day_of_week' => $s->day_of_week,
            'start_time' => substr((string) $s->start_time, 0, 5),
            'end_time' => substr((string) $s->end_time, 0, 5),
            'start_month' => $s->start_month->format('Y-m'),
            'end_month' => $s->end_month->format('Y-m'),
            'hall' => $s->hall,
        ];
    }
}
