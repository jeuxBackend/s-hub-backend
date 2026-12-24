<?php

namespace App\Concerns;

use App\Jobs\TranslateModelJob;
use App\Models\Translation;
use App\Support\TranslationState;

/**
 * Makes chosen text fields of a model available in every portal language.
 *
 * - On save, the changed fields are queued for translation (Gemini) in the
 *   background; the original text is kept untouched in its own column.
 * - On read (HTTP requests only), the field comes back in the request's
 *   language when a translation exists, otherwise the original text.
 *   Send `original=1` on a request to get the original text (edit forms).
 *
 * The model declares: protected array $translatable = ['title', ...];
 */
trait HasTranslations
{
    public static function bootHasTranslations(): void
    {
        static::saved(function ($model) {
            // On insert Eloquent records no "changes": every field is new.
            $touched = $model->wasRecentlyCreated ? array_keys($model->getAttributes()) : array_keys($model->getChanges());
            $changed = array_values(array_intersect($model->translatableFields(), $touched));
            if (! $changed) {
                return;
            }

            // The old translations describe the old text: stop showing them.
            Translation::where('translatable_type', $model->getMorphClass())
                ->where('translatable_id', $model->getKey())
                ->whereIn('field', $changed)
                ->delete();

            if (filled(config('services.gemini.key'))) {
                TranslateModelJob::dispatch(static::class, $model->getKey())->afterCommit();
            }
        });

        static::deleted(function ($model) {
            if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                return;
            }
            Translation::where('translatable_type', $model->getMorphClass())
                ->where('translatable_id', $model->getKey())
                ->delete();
        });
    }

    public function initializeHasTranslations(): void
    {
        $this->hidden[] = 'translations';

        if (static::translationReadingActive()) {
            $this->with[] = 'translations';
        }
    }

    public function translatableFields(): array
    {
        return $this->translatable ?? [];
    }

    /** field => kind (e.g. 'school_name'); tells Gemini how to treat the text. */
    public function translationKindMap(): array
    {
        return property_exists($this, 'translationKinds') ? (array) $this->translationKinds : [];
    }

    public function translations()
    {
        return $this->morphMany(Translation::class, 'translatable');
    }

    /** Run something that must see the original text (PDF building). */
    public static function withoutTranslation(callable $callback)
    {
        return TranslationState::withoutTranslation($callback);
    }

    public static function translationReadingActive(): bool
    {
        if (TranslationState::$paused > 0) {
            return false;
        }

        if (app()->runningInConsole() && ! TranslationState::$forceRead) {
            return false;
        }

        return ! request()->boolean('original');
    }

    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);

        if (is_string($value) && in_array($key, $this->translatableFields(), true)) {
            return $this->translatedValue($key, $value);
        }

        return $value;
    }

    public function attributesToArray()
    {
        $attributes = parent::attributesToArray();

        foreach ($this->translatableFields() as $field) {
            if (isset($attributes[$field]) && is_string($attributes[$field])) {
                $attributes[$field] = $this->translatedValue($field, $attributes[$field]);
            }
        }

        return $attributes;
    }

    protected function translatedValue(string $field, string $original): string
    {
        if ($original === '' || ! $this->exists || ! static::translationReadingActive()) {
            return $original;
        }

        $locale = app()->getLocale();
        $row = $this->translations->first(
            fn ($t) => $t->field === $field && $t->locale === $locale
        );

        // A row made from different text than what is stored now is stale.
        if (! $row || $row->source_hash !== md5($original)) {
            return $original;
        }

        return $row->value;
    }
}
