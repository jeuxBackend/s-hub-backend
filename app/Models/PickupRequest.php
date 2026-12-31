<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PickupRequest extends Model
{
    use \App\Concerns\HasTranslations;

    protected array $translatable = ['reason', 'decision_note'];

    protected $fillable = [
        'institution_id', 'student_id', 'parent_id', 'requested_by_family_member_id',
        'type', 'pickup_date', 'scheduled_time', 'requested_time', 'reason',
        'status', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected $casts = [
        'pickup_date' => 'date',
        'decided_at' => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function parent()
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    public function familyMember()
    {
        return $this->belongsTo(FamilyMember::class, 'requested_by_family_member_id');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
