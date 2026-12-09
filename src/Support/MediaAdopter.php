<?php

namespace Ijed\FilamentMediaLibrary\Support;

use Ijed\FilamentMediaLibrary\Concerns\InteractsWithMediaLibrary;
use Ijed\FilamentMediaLibrary\Conversions\ConversionRegistry;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\Conversions\Conversion;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGeneratorFactory;
use Throwable;

/**
 * Turns a media item owned by a consumer model into a library asset that the
 * consumer references. The media row and its files are kept (only re-owned).
 * With Spatie's default path generator (by media id) URLs of the original do
 * not change; a path generator that depends on the owner moves the files to
 * the asset's paths.
 */
class MediaAdopter
{
    /** Only a positive answer is cached: the tables may be created later in the same process. */
    private ?bool $installed = null;

    public function __construct(private readonly ConversionRegistry $conversions) {}

    /**
     * Whether a media item belongs to a consumer collection served by the library.
     */
    public function shouldAdopt(Media $media): bool
    {
        if ($media->model_type === (new (MediaLibrary::assetModel()))->getMorphClass() || ! $this->libraryIsInstalled()) {
            return false;
        }

        // The owner may sit outside the current global scopes (tenant, soft deletes).
        $consumer = $media->relationLoaded('model')
            ? $media->getRelation('model')
            : $media->model()->withoutGlobalScopes()->first();

        if ($consumer instanceof Model) {
            $media->setRelation('model', $consumer);
        }

        return $consumer instanceof Model
            && in_array(InteractsWithMediaLibrary::class, class_uses_recursive($consumer), true)
            && $consumer->usesMediaLibraryFor($media->collection_name);
    }

    /**
     * Adopt media that has just been stored but has no conversions yet (Spatie's
     * MediaHasBeenAddedEvent). The in-memory media is re-pointed so the
     * conversions Spatie generates next are the library's. A file identical to
     * one already in the consumer's library reuses that asset (unless
     * deduplicate_uploads is off), as uploads and adopt do.
     */
    public function adoptNew(Media $media): Asset
    {
        /** @var Model&InteractsWithMediaLibrary $consumer */
        $consumer = $media->model;
        $collection = $media->collection_name;
        $checksum = $this->checksum($media);

        if ($checksum && config('filament-media-library.deduplicate_uploads', true)) {
            $existing = $this->findDuplicate($consumer, $checksum);

            if ($existing && ($file = $existing->file())) {
                return $this->reuse($media, $existing, $file, $consumer, $collection);
            }
        }

        return DB::transaction(function () use ($media, $consumer, $collection, $checksum): Asset {
            $asset = $this->createAssetFor($media, $consumer, $collection, $checksum);

            // Only the original exists yet: conversions and responsive images follow.
            $before = $this->paths($media);
            $this->repoint($media, $asset, []);
            $this->moveFiles($media, $before, [], []);

            $consumer->attachLibraryAsset($asset, $collection, $this->orderFor($consumer, $collection, $media));

            return $asset;
        });
    }

    /**
     * The file just added is identical to one already in the consumer's
     * library: attach that asset and drop the new copy. Spatie carries on with
     * the media it added (conversions, responsive images), so the in-memory
     * media becomes the existing asset's file; its conversions are made again,
     * which costs time but stores nothing twice.
     */
    protected function reuse(Media $media, Asset $existing, Media $file, Model $consumer, string $collection): Asset
    {
        /** @var Model&InteractsWithMediaLibrary $consumer */
        $order = $this->orderFor($consumer, $collection, $media);

        // Removes the new row and the copy's files (they sit under its own id).
        $media->delete();

        $media->setRawAttributes($file->getAttributes(), true);
        $media->exists = true;
        $media->wasRecentlyCreated = false;
        $media->setRelation('model', $existing);

        $consumer->attachLibraryAsset($existing, $collection, $order);

        return $existing;
    }

    /**
     * Adopt existing media, renaming its generated conversions to the library's
     * names. Identical files already in the consumer's library are reused and
     * the duplicate is deleted.
     *
     * @return array{asset: Asset, deduplicated: bool}
     */
    public function adoptExisting(Media $media, bool $deduplicate = true): array
    {
        /** @var Model&InteractsWithMediaLibrary $consumer */
        $consumer = $media->model;
        $collection = $media->collection_name;
        $order = (int) $media->order_column;

        $checksum = $this->checksum($media);

        if ($deduplicate && $checksum) {
            $existing = $this->assetQueryFor($consumer)->where('checksum', $checksum)->first();

            if ($existing && $existing->file()) {
                $consumer->attachLibraryAsset($existing, $collection, $order);
                $media->delete();

                return ['asset' => $existing, 'deduplicated' => true];
            }
        }

        $asset = DB::transaction(function () use ($media, $consumer, $collection, $checksum): Asset {
            $asset = $this->createAssetFor($media, $consumer, $collection, $checksum);
            $before = $this->paths($media);
            $generated = $this->renameConversionFiles($media, $consumer, $collection);
            $this->repoint($media, $asset, $generated);
            $this->moveFiles($media, $before, $this->conversionFiles($media, $consumer, $collection, $generated), $this->responsiveFiles($media));

            return $asset;
        });

        $consumer->attachLibraryAsset($asset, $collection, $order);

        // Conversions under names the consumer never generated (e.g. the
        // library preview when no consumer conversion matches it).
        $asset->generateMissingConversions();

        return ['asset' => $asset, 'deduplicated' => false];
    }

    /**
     * Earlier migrations may add media before the library tables exist; that
     * media stays with its model until filament-media-library:adopt moves it.
     */
    protected function libraryIsInstalled(): bool
    {
        return (bool) ($this->installed ??= Schema::hasTable(MediaLibrary::assetsTable()) ?: null);
    }

    /** Find an asset with the same content the consumer may share. */
    public function findDuplicate(Model $consumer, string $checksum): ?Asset
    {
        return $this->assetQueryFor($consumer)->where('checksum', $checksum)->first();
    }

    public function assetQueryFor(Model $consumer)
    {
        $model = MediaLibrary::assetModel();

        return $model::query()->sharedWith($consumer);
    }

    protected function createAssetFor(Media $media, Model $consumer, string $collection, ?string $checksum = null): Asset
    {
        $assetClass = MediaLibrary::assetModel();
        $type = AssetType::fromMimeType($media->mime_type);
        [$width, $height] = $type === AssetType::Image ? $this->dimensions($media) : [null, null];

        /** @var Asset $asset */
        $asset = new $assetClass;
        $asset->fill([
            'name' => $this->assetName($media, $consumer),
            'alt' => $media->getCustomProperty('alt'),
            'caption' => $media->getCustomProperty('caption'),
            'type' => $type,
            'mime_type' => $media->mime_type,
            'size' => (int) $media->size,
            'width' => $width,
            'height' => $height,
            'checksum' => $checksum ?? $this->checksum($media),
            'consumers' => [ConversionRegistry::consumerKey($consumer, $collection)],
            'uploaded_by' => auth()->id(),
        ]);
        $asset->fillFromConsumer($consumer);
        $asset->save();

        return $asset;
    }

    /**
     * The media's name, unless it is machine-generated (a UUID or a long hex
     * string, as legacy imports often are): then the consumer's title.
     */
    public function assetName(Media $media, Model $consumer): string
    {
        $name = trim((string) ($media->name ?: pathinfo($media->file_name, PATHINFO_FILENAME)));

        if ($name !== '' && ! preg_match('/[0-9a-f]{12,}|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}/i', $name)) {
            return $name;
        }

        foreach (['title', 'name', 'label'] as $attribute) {
            $title = trim((string) $consumer->getAttribute($attribute));

            if ($title !== '') {
                return Str::limit($title, 250, '');
            }
        }

        return $name !== '' ? $name : 'Untitled';
    }

    /**
     * @param  array<string, bool>  $generatedConversions
     */
    protected function repoint(Media $media, Asset $asset, array $generatedConversions): void
    {
        $attributes = [
            'model_type' => $asset->getMorphClass(),
            'model_id' => $asset->getKey(),
            'collection_name' => MediaLibrary::ASSET_COLLECTION,
            'order_column' => 1,
        ];

        // Bypass the media observer: the files are not moving.
        DB::table($media->getTable())->where($media->getKeyName(), $media->getKey())->update([
            ...$attributes,
            'generated_conversions' => json_encode((object) $generatedConversions),
            'updated_at' => now(),
        ]);

        $media->forceFill([...$attributes, 'generated_conversions' => $generatedConversions])->syncOriginal();
        $media->setRelation('model', $asset);
    }

    /**
     * Move "{file}-{consumer name}.ext" conversion files to "{file}-{library name}.ext".
     *
     * @return array<string, bool> the media's generated conversions under library names
     */
    protected function renameConversionFiles(Media $media, Model $consumer, string $collection): array
    {
        $map = $this->conversions->forConsumer(ConversionRegistry::consumerKey($consumer, $collection));
        $consumerConversions = $this->consumerConversionDefinitions($consumer, $collection);
        $generated = [];

        $disk = Storage::disk($media->conversions_disk ?: $media->disk);
        $directory = PathGeneratorFactory::create($media)->getPathForConversions($media);

        foreach ((array) $media->generated_conversions as $name => $isGenerated) {
            if (! $isGenerated || ! isset($map[$name], $consumerConversions[$name])) {
                continue;
            }

            $from = $directory.$consumerConversions[$name]->getConversionFile($media);
            $to = $directory.$map[$name]->getConversionFile($media);

            if ($from === $to) {
                $generated[$map[$name]->getName()] = true;

                continue;
            }

            if ($disk->exists($to)) {
                // Another consumer name already produced this library conversion.
                $disk->delete($from);
                $generated[$map[$name]->getName()] = true;

                continue;
            }

            if ($disk->exists($from)) {
                $disk->move($from, $to);
                $generated[$map[$name]->getName()] = true;
            }
        }

        return $generated;
    }

    /**
     * Where the path generator puts a media item's files, for its current owner.
     *
     * @return array{original: string, conversions: string, responsive: string}
     */
    protected function paths(Media $media): array
    {
        $generator = PathGeneratorFactory::create($media);

        return [
            'original' => $generator->getPath($media),
            'conversions' => $generator->getPathForConversions($media),
            'responsive' => $generator->getPathForResponsiveImages($media),
        ];
    }

    /**
     * Move a re-owned media item's files when the path generator puts the new
     * owner's files elsewhere. Only files that belong to this media item are
     * moved, so a directory shared with other media is left alone.
     *
     * @param  array{original: string, conversions: string, responsive: string}  $before
     * @param  array<int, string>  $conversionFiles  file names in the conversions directory
     * @param  array<int, string>  $responsiveFiles  file names in the responsive images directory
     */
    protected function moveFiles(Media $media, array $before, array $conversionFiles, array $responsiveFiles): void
    {
        $after = $this->paths($media);

        if ($before === $after) {
            return;
        }

        $disk = Storage::disk($media->disk);
        $conversionsDisk = Storage::disk($media->conversions_disk ?: $media->disk);

        $moves = [
            [$disk, $before['original'], $after['original'], [$media->file_name]],
            [$conversionsDisk, $before['conversions'], $after['conversions'], $conversionFiles],
            [$disk, $before['responsive'], $after['responsive'], $responsiveFiles],
        ];

        foreach ($moves as [$moveDisk, $from, $to, $files]) {
            if ($from === $to) {
                continue;
            }

            foreach (array_unique($files) as $file) {
                if ($moveDisk->exists($from.$file) && ! $moveDisk->exists($to.$file)) {
                    $moveDisk->move($from.$file, $to.$file);
                }
            }
        }
    }

    /**
     * File names of the generated conversions, under their library names.
     *
     * @param  array<string, bool>  $generated
     * @return array<int, string>
     */
    protected function conversionFiles(Media $media, Model $consumer, string $collection, array $generated): array
    {
        return collect($this->conversions->forConsumer(ConversionRegistry::consumerKey($consumer, $collection)))
            ->filter(fn (Conversion $conversion): bool => $generated[$conversion->getName()] ?? false)
            ->map(fn (Conversion $conversion): string => $conversion->getConversionFile($media))
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    protected function responsiveFiles(Media $media): array
    {
        return collect((array) $media->responsive_images)
            ->flatMap(fn ($images): array => (array) ($images['urls'] ?? []))
            ->filter(fn ($file): bool => is_string($file) && $file !== '')
            ->values()
            ->all();
    }

    /** @return array<string, Conversion> */
    protected function consumerConversionDefinitions(Model $consumer, string $collection): array
    {
        $model = new ($consumer::class);
        $model->mediaConversions = [];
        $model->registerAllMediaConversions();

        return collect($model->mediaConversions)
            ->filter(fn (Conversion $conversion) => $conversion->shouldBePerformedOn($collection))
            ->keyBy(fn (Conversion $conversion) => $conversion->getName())
            ->all();
    }

    protected function orderFor(Model $consumer, string $collection, Media $media): ?int
    {
        return $consumer->isSingleFileCollection($collection) ? 1 : null;
    }

    public function checksum(Media $media): ?string
    {
        try {
            $stream = Storage::disk($media->disk)->readStream(
                PathGeneratorFactory::create($media)->getPath($media).$media->file_name
            );

            if (! $stream) {
                return null;
            }

            $context = hash_init('sha256');
            hash_update_stream($context, $stream);
            fclose($stream);

            return hash_final($context);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{0: ?int, 1: ?int} */
    protected function dimensions(Media $media): array
    {
        try {
            $disk = Storage::disk($media->disk);
            $path = PathGeneratorFactory::create($media)->getPath($media).$media->file_name;

            $size = method_exists($disk, 'path') && is_file($disk->path($path))
                ? @getimagesize($disk->path($path))
                : @getimagesizefromstring((string) $disk->get($path));

            return $size ? [Arr::get($size, 0), Arr::get($size, 1)] : [null, null];
        } catch (Throwable) {
            return [null, null];
        }
    }
}
