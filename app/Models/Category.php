<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use \App\Concerns\HasTranslations;

    protected array $translatable = ['name'];

    //
    protected $fillable = [
        'name',
    ];
    public function institutions()
{
    return $this->hasMany(Institution::class);
}
}
