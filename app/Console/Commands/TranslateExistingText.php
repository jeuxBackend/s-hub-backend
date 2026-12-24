<?php

namespace App\Console\Commands;

use App\Concerns\HasTranslations;
use App\Jobs\TranslateModelJob;
use App\Models\Translation;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use ReflectionClass;

/**
 * Queues translation of text that was saved before translation existed.
 *   php artisan translations:backfill --dry-run
 *   php artisan translations:backfill --model=Assignment --delay=2
 */
class TranslateExistingText extends Command
{
    protected $signature = 'translations:backfill
        {--model= : Only this model (class name, e.g. Assignment)}
        {--delay=2 : Seconds between queued jobs (keeps Gemini under its rate limit)}
        {--refresh : Also redo records that already have translations (deletes theirs first)}
        {--dry-run : Only count, queue nothing}';

    protected $description = 'Queue Gemini translation for existing records that have no translations yet';

    public function handle(): int
    {
        if (! filled(config('services.gemini.key')) && ! $this->option('dry-run')) {
            $this->error('GEMINI_API_KEY is not set.');
            return self::FAILURE;
        }

        $delay = max(0, (int) $this->option('delay'));
        $queued = 0;

        foreach ($this->models() as $class) {
            if ($this->option('model') && class_basename($class) !== $this->option('model')) {
                continue;
            }

            /** @var Model $probe */
            $probe = new $class;
            $fields = $probe->translatableFields();
            $count = 0;

            $class::query()->withoutGlobalScopes()->chunkById(200, function ($rows) use ($class, $fields, $delay, &$count, &$queued) {
                $done = $this->option('refresh') ? collect() : Translation::where('translatable_type', (new $class)->getMorphClass())
                    ->whereIn('translatable_id', $rows->pluck('id'))
                    ->pluck('translatable_id')
                    ->unique()
                    ->flip();

                foreach ($rows as $row) {
                    if ($done->has($row->getKey())) {
                        continue;
                    }

                    $hasText = collect($fields)->contains(fn ($f) => filled($row->getRawOriginal($f)));
                    if (! $hasText) {
                        continue;
                    }

                    $count++;
                    if (! $this->option('dry-run')) {
                        if ($this->option('refresh')) {
                            Translation::where('translatable_type', $row->getMorphClass())->where('translatable_id', $row->getKey())->delete();
                        }
                        TranslateModelJob::dispatch($class, $row->getKey())->delay(now()->addSeconds($queued * $delay));
                        $queued++;
                    }
                }
            });

            $this->line(class_basename($class) . ': ' . $count . ($this->option('dry-run') ? ' to translate' : ' queued'));
        }

        return self::SUCCESS;
    }

    /** @return array<int,class-string<Model>> */
    private function models(): array
    {
        $classes = [];
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\' . basename($file, '.php');
            if (class_exists($class) && in_array(HasTranslations::class, class_uses_recursive($class), true)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }
}
