<?php

namespace App\Http\Resources;

use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Student */
class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'card_number' => $this->card_number,
            'initial_name' => $this->initial_name,
            'full_name' => $this->full_name,
            'gender' => $this->gender,
            'grade' => $this->whenLoaded('grade', fn () => $this->grade?->name),
            'guardian_mobile' => $this->guardian_mobile,
            'guardian_name' => $this->guardian_name,
            'guardian_nic' => $this->guardian_nic,
            'birthday' => $this->birthday?->toDateString(),
            'school' => $this->school,
            'student_mobile' => $this->student_mobile,
            'whatsapp_mobile' => $this->whatsapp_mobile,
            'email' => $this->email,
            'nic' => $this->nic,
            'address' => $this->address,
            'note' => $this->note,
            'is_active' => $this->is_active,
            'inactive_at' => $this->inactive_at?->toIso8601String(),
            'inactive_reason' => $this->inactive_reason,     // manual | no_attendance
            'has_photo' => $this->hasPhoto(),
            // ?v= changes when the photo changes, so phones download it again
            'photo_url' => $this->hasPhoto()
                ? url("/api/v1/students/{$this->id}/photo").'?v='.$this->photo_updated_at->timestamp
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
