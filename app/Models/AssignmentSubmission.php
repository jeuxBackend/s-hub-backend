<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssignmentSubmission extends Model
{
    use \App\Concerns\HasTranslations;

    protected array $translatable = ['feedback'];

    protected $fillable = [
        'assignment_id',
        'student_id',
        'submitted_at',
        'file_path',
        'file_original_name',
        'score',
        'feedback',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'score' => 'decimal:2',
    ];

    public function assignment()
    {
        return $this->belongsTo(Assignment::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }
}