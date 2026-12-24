<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Classname extends Model
{
    use \App\Concerns\HasTranslations;

    protected array $translatable = ['name'];

    protected $fillable = [
        'institution_id',
        'name',
    ];

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}
