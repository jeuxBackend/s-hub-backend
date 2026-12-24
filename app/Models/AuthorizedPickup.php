<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AuthorizedPickup extends Model
{
    use HasFactory, \App\Concerns\HasTranslations;

    protected array $translatable = ['first_name', 'sur_name', 'last_name'];
    /** People's names are written out in each script, not translated. */
    protected array $translationKinds = ['first_name' => 'person_name', 'sur_name' => 'person_name', 'last_name' => 'person_name'];

    protected $fillable = [
        'parent_id',
        'first_name',
        'last_name',
        'sur_name',
        'relationship',
        'phone_number',
        'address',
    ];

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name} {$this->sur_name}");
    }

    public function parent()
    {
        return $this->belongsTo(User::class, 'parent_id');
    }
}
