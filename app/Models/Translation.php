<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One translated version of one text field of one record.
 * Written only by App\Jobs\TranslateModelJob.
 */
class Translation extends Model
{
    protected $fillable = [
        'translatable_type',
        'translatable_id',
        'field',
        'locale',
        'value',
        'source_locale',
        'source_hash',
    ];

    public function translatable()
    {
        return $this->morphTo();
    }
}
