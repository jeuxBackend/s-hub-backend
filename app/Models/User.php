<?php

namespace App\Models;

use App\Enums\{UserRole, GuardianType};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\SoftDeletes;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes, \App\Concerns\HasTranslations;

    protected array $translatable = ['first_name', 'sur_name', 'last_name', 'guardian_name'];
    /** People's names are written out in each script, not translated. */
    protected array $translationKinds = ['first_name' => 'person_name', 'sur_name' => 'person_name', 'last_name' => 'person_name', 'guardian_name' => 'person_name'];

    // Mass assignable fields
    protected $fillable = [
        'email',
        'phone_number',
        'emergency_number',
        'emergency_contact_name',
        'password',
        'role',
        'otp_code',
        'otp_verified',
        'device_id',
        'fcm_token',
        'permissions',

        'first_name',
        'sur_name',
        'last_name',
        'gender',
        'title',
        'position',
        'country',
        'state',
        'province',
        'city',
        'nationality',
        'country_of_birth',
        'primary_language',
        'locale',
        'profile_picture',
        'staff_number',

        'address',
        'dob',
        'latitude',
        'longitude',

        'security_question',
        'answer_security_question',

        'guardian_type',
        'guardian_name',
        'guardian_relation',
        'guardian_phone_number',
        'alternative_guardian_phone_number',

        'alternative_email',
        'alternative_phone_number',


        'institution_id',
        'principal_id',

        'created_by',

        'status',
        'notifications_enabled',
        'allow_alert',
        'email_verified_at',
        'remote_teaching',
        'timezone',
        'current_authorized_pickup_id',
    ];

    // Hidden attributes
    protected $hidden = [
        'password',
        'remember_token',
        'otp_code',
        'answer_security_question',
        'fcm_token',
        'device_id'
    ];

    // Attribute casting
    protected function casts(): array
    {
        return [
            'status' => 'boolean',
            'remote_teaching' => 'boolean',
            'otp_verified' => 'boolean',
            'notifications_enabled' => 'boolean',
            'allow_alert' => 'boolean',
            'email_verified_at' => 'datetime',
            'otp_code' => 'hashed',
            'password' => 'hashed',
            'permissions' => 'json',
            'role' => UserRole::class,
            'guardian_type' => GuardianType::class,
            'gender' => \App\Enums\GenderType::class,
            'dob' => 'date',
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */
    /**
     * Countries are stored as 2-letter codes (e.g. "gm" -> "GM"), the same way
     * schools and admin accounts do, so the country filters match. Any other
     * legacy text is left as it is.
     */
    public function setCountryAttribute($value): void
    {
        $this->attributes['country'] = is_string($value) && preg_match('/^\s*[A-Za-z]{2}\s*$/', $value)
            ? strtoupper(trim($value))
            : $value;
    }

    public function getProfilePictureAttribute($value): string
    {
        if (!$value) {
            return asset('defaults/user.png');
        }

        // If already contains folder path
        if (str_contains($value, '/')) {
            return asset('storage/' . $value);
        }

        // Default folder
        return asset('candidatefiles/' . $value);
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->sur_name} {$this->first_name} {$this->last_name}");
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function createdUsers()
    {
        return $this->hasMany(User::class, 'created_by');
    }

    public function principal()
    {
        return $this->belongsTo(Institution::class, 'principal_id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class, 'institution_id');
    }

    public function classrooms()
    {
        return $this->belongsToMany(Classroom::class, 'classroom_teachers', 'teacher_id', 'classroom_id')
            ->using(ClassroomTeacher::class)
            ->withPivot('assigned_by', 'term', 'year', 'section')
            ->withTimestamps();
    }

    /**
     * Principal(s) this user can always chat with: those of their own school and,
     * for a parent, of their children's schools.
     */
    public function chatPrincipals(): \Illuminate\Support\Collection
    {
        $institutionIds = Student::where('guardian_id', $this->id)
            ->pluck('institution_id')
            ->push($this->institution_id)
            ->filter()
            ->unique();

        return static::whereIn('institution_id', $institutionIds)
            ->where('role', UserRole::Principal->value)
            ->get();
    }

    public function guardianStudents()
    {
        return $this->hasMany(Student::class, 'guardian_id');
    }

    public function studentPreregistrations()
    {
        return $this->hasMany(StudentPreregistration::class, 'guardian_id');
    }

    public function familyMembers()
    {
        return $this->hasMany(FamilyMember::class, 'parent_id');
    }

    /**
     * The parent's currently selected authorized pickup, shown across
     * principal/teacher/admin/school-admin views of their children.
     */
    public function authorizedPickup()
    {
        return $this->belongsTo(AuthorizedPickup::class, 'current_authorized_pickup_id');
    }

    /**
     * Every authorized pickup the parent has ever added.
     */
    public function authorizedPickups()
    {
        return $this->hasMany(AuthorizedPickup::class, 'parent_id');
    }

    /**
     * Relationship for assignments created by the teacher.
     */
    public function assignments()
    {
        return $this->hasMany(Assignment::class, 'teacher_id');
    }

    public function timetableEntries()
    {
        return $this->hasMany(TimetableEntry::class, 'teacher_id');
    }

    public function teacherAvailabilities()
    {
        return $this->hasMany(TeacherAvailability::class, 'teacher_id');
    }

    public function classSubjectRequirements()
    {
        return $this->hasMany(ClassSubjectRequirement::class, 'teacher_id');
    }

    public function publishedFinalResults()
    {
        return $this->hasMany(FinalResultSubmission::class, 'published_by');
    }

    public function subjectDocuments()
    {
        return $this->hasMany(SubjectDocument::class, 'teacher_id');
    }

    /*
    |--------------------------------------------------------------------------
    | Role / Status Helpers
    |--------------------------------------------------------------------------
    */

    public function isRole(UserRole $role): bool
    {
        return $this->role === $role;
    }

    public function isBlocked(): bool
    {
        return !$this->status;
    }
}
