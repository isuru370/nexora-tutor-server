<?php

namespace App\Http\Resources;

use App\Models\TutorClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TutorClass */
class TutorClassResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'name' => $this->name,
            'grade' => $this->grade,
            'subject' => $this->subject,
            'is_active' => $this->is_active,
            'sessions_count' => $this->whenCounted('sessions'),
            'next_session_date' => $this->when(
                array_key_exists('next_session_date', $this->getAttributes()),
                fn () => $this->next_session_date ? substr((string) $this->next_session_date, 0, 10) : null,
            ),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'fee_type' => $c->fee_type,
                'day_of_week' => $c->day_of_week,
                'start_time' => substr((string) $c->start_time, 0, 5),
                'end_time' => substr((string) $c->end_time, 0, 5),
                'start_month' => $c->start_month->format('Y-m'),
                'end_month' => $c->end_month->format('Y-m'),
                'hall' => $c->hall,
                'fee_options' => $c->relationLoaded('feeOptions')
                    ? $c->feeOptions->map(fn ($o) => [
                        'id' => $o->id,
                        'name' => $o->name,
                        'amount' => (float) $o->amount,
                        'is_default' => $o->is_default,
                    ])->values()
                    : [],
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
