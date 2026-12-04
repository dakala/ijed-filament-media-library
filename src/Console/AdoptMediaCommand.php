<?php

namespace Ijed\FilamentMediaLibrary\Console;

use Ijed\FilamentMediaLibrary\Concerns\InteractsWithMediaLibrary;
use Ijed\FilamentMediaLibrary\Support\MediaAdopter;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Moves media that models own in library collections into the library.
 * Safe to re-run: adopted media is no longer owned by a consumer.
 */
class AdoptMediaCommand extends Command
{
    protected $signature = 'filament-media-library:adopt
        {--model=* : Only these consumer classes}
        {--collection=* : Only these collections}
        {--no-dedupe : Keep identical files as separate assets}
        {--dry-run : Report what would be adopted}';

    protected $description = 'Move existing media in library collections into the media library';

    public function handle(MediaAdopter $adopter): int
    {
        $mediaClass = config('media-library.media_model', Media::class);
        $targets = $this->targets($mediaClass);

        if ($targets === []) {
            $this->info('No media to adopt.');

            return self::SUCCESS;
        }

        $totals = ['adopted' => 0, 'deduplicated' => 0, 'skipped' => 0, 'failed' => 0];

        foreach ($targets as $type => $collections) {
            $class = Relation::getMorphedModel($type) ?? $type;
            $query = $mediaClass::query()->where('model_type', $type)->whereIn('collection_name', $collections);
            $count = (clone $query)->count();

            $this->line(sprintf('%s [%s]: %d', $class, implode(', ', $collections), $count));

            if ($this->option('dry-run') || $count === 0) {
                continue;
            }

            $bar = $this->output->createProgressBar($count);

            // Adopted rows leave the query, so always read the first page.
            $lastId = 0;

            while ($batch = (clone $query)->where('id', '>', $lastId)->orderBy('id')->limit(100)->get()) {
                if ($batch->isEmpty()) {
                    break;
                }

                foreach ($batch as $media) {
                    $lastId = $media->id;
                    $bar->advance();

                    $consumer = $this->consumer($class, $media->model_id);

                    if (! $consumer) {
                        $totals['skipped']++;

                        continue;
                    }

                    $media->setRelation('model', $consumer);

                    try {
                        $result = $adopter->adoptExisting($media, deduplicate: ! $this->option('no-dedupe'));
                        $totals[$result['deduplicated'] ? 'deduplicated' : 'adopted']++;
                    } catch (Throwable $exception) {
                        $totals['failed']++;
                        $this->newLine();
                        $this->error("Media {$media->id}: {$exception->getMessage()}");
                    }
                }
            }

            $bar->finish();
            $this->newLine();
        }

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $this->table(['Adopted', 'Reused identical asset', 'Skipped (owner missing)', 'Failed'], [array_values($totals)]);

        return $totals['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array<string, array<int, string>> morph type => library collections
     */
    protected function targets(string $mediaClass): array
    {
        $onlyModels = array_map(fn (string $model) => ltrim($model, '\\'), (array) $this->option('model'));
        $onlyCollections = (array) $this->option('collection');
        $targets = [];

        foreach ($mediaClass::query()->distinct()->pluck('model_type') as $type) {
            $class = Relation::getMorphedModel($type) ?? $type;

            if (! class_exists($class) || ! in_array(InteractsWithMediaLibrary::class, class_uses_recursive($class), true)) {
                continue;
            }

            if ($onlyModels !== [] && ! in_array($class, $onlyModels, true)) {
                continue;
            }

            $collections = (new $class)->mediaLibraryCollections();

            if ($onlyCollections !== []) {
                $collections = array_values(array_intersect($collections, $onlyCollections));
            }

            if ($collections !== []) {
                $targets[$type] = $collections;
            }
        }

        return $targets;
    }

    protected function consumer(string $class, int|string $id): ?Model
    {
        // Ignore tenant and soft-delete scopes: every owner's media moves.
        return $class::query()->withoutGlobalScopes()->find($id);
    }
}
