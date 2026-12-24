<?php

namespace App\Jobs;

use App\Models\Translation;
use App\Services\GeminiTranslator;
use App\Support\Locale;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Translates the translatable text fields of one record into every portal
 * language and stores them in `translations`. Runs in the background after
 * the record is saved, so saving is never slowed down or broken by Gemini.
 */
class TranslateModelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public string $modelClass, public int|string $modelId)
    {
    }

    public function backoff(): array
    {
        return [30, 120, 300, 900];
    }

    public function handle(GeminiTranslator $translator): void
    {
        if (! $translator->enabled() || ! class_exists($this->modelClass)) {
            return;
        }

        $model = ($this->modelClass)::withoutGlobalScopes()->find($this->modelId);
        if (! $model) {
            return;
        }

        $locales = Locale::supported();
        $existing = Translation::where('translatable_type', $model->getMorphClass())
            ->where('translatable_id', $model->getKey())
            ->get()
            ->groupBy('field');

        $pending = [];
        foreach ($model->translatableFields() as $field) {
            $text = $model->getRawOriginal($field);

            if (! is_string($text) || trim($text) === '') {
                Translation::where('translatable_type', $model->getMorphClass())
                    ->where('translatable_id', $model->getKey())
                    ->where('field', $field)
                    ->delete();
                continue;
            }

            $hash = md5($text);
            $rows = $existing->get($field, collect());
            $current = $rows->where('source_hash', $hash)->pluck('locale')->all();

            if (count(array_diff($locales, $current)) === 0) {
                continue; // already translated for this exact text
            }

            $pending[$field] = $text;
        }

        if (! $pending) {
            return;
        }

        $answer = $translator->translate($pending);

        foreach ($pending as $field => $text) {
            $item = $answer[$field] ?? null;
            if (! $item || ! $item['translations']) {
                Log::warning('Translation missing from Gemini answer', [
                    'model' => $this->modelClass, 'id' => $this->modelId, 'field' => $field,
                ]);
                continue;
            }

            $source = $item['source_locale'];
            $hash = md5($text);

            // Text changed while we were waiting for Gemini: drop this result,
            // the newer save has queued its own job.
            $fresh = ($this->modelClass)::withoutGlobalScopes()->find($this->modelId);
            if (! $fresh || md5((string) $fresh->getRawOriginal($field)) !== $hash) {
                continue;
            }

            foreach ($locales as $code) {
                // The language it is written in keeps the user's exact words.
                $value = $code === $source ? $text : ($item['translations'][$code] ?? null);
                if ($value === null) {
                    continue;
                }

                Translation::updateOrCreate(
                    [
                        'translatable_type' => $model->getMorphClass(),
                        'translatable_id' => $model->getKey(),
                        'field' => $field,
                        'locale' => $code,
                    ],
                    [
                        'value' => $value,
                        'source_locale' => $source,
                        'source_hash' => $hash,
                    ]
                );
            }
        }
    }
}
