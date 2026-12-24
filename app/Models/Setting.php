<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use \App\Concerns\HasTranslations;

    protected array $translatable = ['about_us', 'privacy_policy', 'terms_conditions'];

    protected $fillable = [
        'institution_id',
        'about_us',
        'privacy_policy',
        'terms_conditions',
        'created_by',
    ];

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function creator()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
