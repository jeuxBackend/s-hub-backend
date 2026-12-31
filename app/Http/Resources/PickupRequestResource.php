<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PickupRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'student' => $this->whenLoaded('student', fn () => [
                'id' => $this->student->id,
                'full_name' => $this->student->full_name,
                'classroom_id' => $this->student->classroom_id,
                'classroom' => $this->student->classroom?->name,
            ]),
            'parent' => $this->whenLoaded('parent', fn () => [
                'id' => $this->parent->id,
                'full_name' => trim("{$this->parent->first_name} {$this->parent->last_name} {$this->parent->sur_name}"),
            ]),
            // Who actually made the request: the parent, or a family member logged in as the parent.
            'requested_by' => $this->requested_by_family_member_id
                ? ['type' => 'family_member', 'family_member' => $this->relationLoaded('familyMember') && $this->familyMember ? new FamilyMemberResource($this->familyMember) : null]
                : ['type' => 'parent', 'family_member' => null],
            'pickup_date' => $this->pickup_date?->toDateString(),
            'scheduled_time' => $this->scheduled_time ? substr($this->scheduled_time, 0, 5) : null,
            'requested_time' => substr($this->requested_time, 0, 5),
            'extension_minutes' => $this->type === 'extend' && $this->scheduled_time
                ? (int) round((strtotime($this->requested_time) - strtotime($this->scheduled_time)) / 60)
                : null,
            'reason' => $this->reason,
            // Exact moment the request was submitted (ISO 8601, UTC).
            'submitted_at' => $this->created_at?->toIso8601String(),
            'decided_by' => $this->whenLoaded('decider', fn () => $this->decider ? [
                'id' => $this->decider->id,
                'full_name' => trim("{$this->decider->first_name} {$this->decider->last_name} {$this->decider->sur_name}"),
                'role' => $this->decider->role?->value,
            ] : null),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'decision_note' => $this->decision_note,
        ];
    }
}
