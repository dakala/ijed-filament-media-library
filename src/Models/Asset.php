<?php

namespace Ijed\FilamentMediaLibrary\Models;

use Ijed\FilamentMediaLibrary\Conversions\ConversionRegistry;
use Ijed\FilamentMediaLibrary\Conversions\LibraryConversion;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Support\AssetType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\Conversions\Conversion;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGeneratorFactory;

/**
 * A reusable library file. The asset owns exactly one Spatie media item; content
 * models reference the asset through attachments instead of owning a copy.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property ?string $alt
 * @property ?string $caption
 * @property AssetType $type
 * @property ?string $mime_type
 * @property int $size
 * @property ?int $width
 * @property ?int $height
 * @property ?float $focal_x percent of the width
 * @property ?float $focal_y percent of the height
 * @property ?string $checksum
 * @property array<int, string>|null $consumers
 * @property array<int, array{consumer: string, x: int, y: int}>|null $crop_variants
 * @property array<int, string>|null $tags
 */
class Asset extends Model implements HasMedia
{
    use InteractsWithMedia;

    /** Conversions depend on which consumers use this asset (see registerMediaConversions). */
    public bool $registerMediaConversionsUsingModelInstance = true;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => AssetType::class,
            'consumers' => 'array',
            'crop_variants' => 'array',
            'tags' => 'array',
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'focal_x' => 'float',
            'focal_y' => 'float',
        ];
    }

    public function getTable(): string
    {
        return MediaLibrary::assetsTable();
    }

    protected static function booted(): void
    {
        static::creating(function (Asset $asset): void {
            $asset->uuid ??= (string) Str::uuid();
            $asset->type ??= AssetType::Other;
        });

        // Cropped sizes follow the focal point.
        static::updated(function (Asset $asset): void {
            if ($asset->wasChanged(['focal_x', 'focal_y'])) {
                // Re-read: this instance may predate attachments made elsewhere.
                static::query()->withoutGlobalScopes()->find($asset->getKey())?->regenerateCroppedConversions();
            }
        });
    }

    public function media(): MorphMany
    {
        // Give each media item its owning asset without a query, so conversion
        // lookups (which read the asset's consumers) stay cheap.
        return $this->morphMany($this->getMediaModel(), 'model')->chaperone('model');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MediaLibrary::attachmentModel(), 'asset_id');
    }

    public function file(): ?Media
    {
        return $this->getFirstMedia(MediaLibrary::ASSET_COLLECTION);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(MediaLibrary::ASSET_COLLECTION)
            ->useDisk(MediaLibrary::disk())
            ->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $focus = $this->focalPercent();

        foreach (app(ConversionRegistry::class)->forConsumers($this->consumers ?? []) as $conversion) {
            $this->mediaConversions[] = $focus ? LibraryConversion::focusedOn($conversion, ...$focus) : $conversion;
        }

        foreach ($this->cropVariantConversions($this->crop_variants ?? []) as $conversion) {
            $this->mediaConversions[] = $conversion;
        }
    }

    /**
     * The cropped sizes of uses with their own focal point: each crop
     * conversion of the use's consumer, cut around that point and named after it.
     *
     * @param  array<int, array{consumer: string, x: int, y: int}>  $variants
     * @return array<string, Conversion> keyed by name
     */
    public function cropVariantConversions(array $variants): array
    {
        $registry = app(ConversionRegistry::class);
        $conversions = [];

        foreach ($variants as $variant) {
            foreach ($registry->forConsumer($variant['consumer']) as $conversion) {
                if (! LibraryConversion::crops($conversion)) {
                    continue;
                }

                $name = LibraryConversion::variantName($conversion->getName(), $variant['x'], $variant['y']);
                $conversions[$name] ??= LibraryConversion::focusedOn(
                    LibraryConversion::renamed($conversion, $name),
                    $variant['x'],
                    $variant['y'],
                );
            }
        }

        return $conversions;
    }

    /**
     * Bring crop_variants in line with the focal points of this asset's uses:
     * generate the crops a use now asks for and delete the files of crops no
     * use needs any more.
     */
    public function syncCropVariants(): void
    {
        $wanted = $this->attachments()
            ->whereNotNull('focal_x')
            ->whereNotNull('focal_y')
            ->get()
            ->map(function (Attachment $attachment): array {
                [$x, $y] = $attachment->focalPercent();

                return ['consumer' => $attachment->consumerKey(), 'x' => $x, 'y' => $y];
            })
            ->unique(fn (array $variant): string => implode('|', $variant))
            ->sortBy(fn (array $variant): string => implode('|', $variant))
            ->values()
            ->all();

        $before = $this->cropVariantConversions($this->crop_variants ?? []);
        $after = $this->cropVariantConversions($wanted);

        $this->crop_variants = $wanted === [] ? null : $wanted;

        if ($this->isDirty('crop_variants')) {
            $this->save();
        }

        $media = $this->file();

        if (! $media || $this->type !== AssetType::Image) {
            return;
        }

        $media->setRelation('model', $this);
        $this->deleteConversionFiles($media, array_diff_key($before, $after));

        if ($after !== []) {
            $this->generateMissingConversions(array_keys($after));
        }
    }

    /** @param  array<string, Conversion>  $conversions */
    protected function deleteConversionFiles(Media $media, array $conversions): void
    {
        if ($conversions === []) {
            return;
        }

        $disk = Storage::disk($media->conversions_disk ?: $media->disk);
        $directory = PathGeneratorFactory::create($media)->getPathForConversions($media);

        foreach ($conversions as $name => $conversion) {
            $disk->delete($directory.$conversion->getConversionFile($media));
            $media->markAsConversionNotGenerated($name);
        }
    }

    public function hasFocalPoint(): bool
    {
        return $this->focal_x !== null && $this->focal_y !== null;
    }

    /** @return array{0: int, 1: int}|null the focal point, in whole percent of width and height */
    public function focalPercent(): ?array
    {
        if (! $this->hasFocalPoint()) {
            return null;
        }

        return static::wholePercent($this->focal_x, $this->focal_y);
    }

    /** @return array{0: int, 1: int} */
    public static function wholePercent(float $x, float $y): array
    {
        return [
            (int) round(max(0, min(100, $x))),
            (int) round(max(0, min(100, $y))),
        ];
    }

    /** Regenerate every cropped conversion, e.g. after the focal point moved. */
    public function regenerateCroppedConversions(): void
    {
        $media = $this->file();

        if (! $media || $this->type !== AssetType::Image) {
            return;
        }

        $media->setRelation('model', $this);

        $names = collect(app(ConversionRegistry::class)->forConsumers($this->consumers ?? []))
            ->filter(fn ($conversion): bool => LibraryConversion::crops($conversion))
            ->map(fn ($conversion): string => $conversion->getName())
            ->values()
            ->all();

        if ($names === []) {
            return;
        }

        app(FileManipulator::class)->createDerivedFiles(
            $media,
            onlyConversionNames: $names,
            queueAll: (bool) config('filament-media-library.queue_missing_conversions', false),
        );
    }

    /** Within this ratio of each other, width and height count as square. */
    public const SQUARE_TOLERANCE = 1.05;

    /** "landscape", "portrait" or "square"; null when the size is unknown. */
    public function orientation(): ?string
    {
        if (! $this->width || ! $this->height) {
            return null;
        }

        return match (true) {
            $this->width > $this->height * self::SQUARE_TOLERANCE => 'landscape',
            $this->height > $this->width * self::SQUARE_TOLERANCE => 'portrait',
            default => 'square',
        };
    }

    /** CSS object-position that keeps the focal point in view when a preview is cropped to fit. */
    public function objectPosition(): string
    {
        [$x, $y] = $this->focalPercent() ?? [50, 50];

        return "{$x}% {$y}%";
    }

    public function scopeOfOrientation(Builder $query, ?string $orientation): Builder
    {
        $tolerance = self::SQUARE_TOLERANCE;

        return match ($orientation) {
            'landscape' => $query->whereRaw('width > height * ?', [$tolerance]),
            'portrait' => $query->whereRaw('height > width * ?', [$tolerance]),
            'square' => $query->whereNotNull('width')->whereNotNull('height')
                ->whereRaw('width <= height * ?', [$tolerance])
                ->whereRaw('height <= width * ?', [$tolerance]),
            default => $query,
        };
    }

    public function previewUrl(): ?string
    {
        $media = $this->file();

        if (! $media || $this->type !== AssetType::Image) {
            return null;
        }

        $preview = app(ConversionRegistry::class)->preview()->getName();

        return $media->hasGeneratedConversion($preview) ? $media->getUrl($preview) : $media->getUrl();
    }

    public function url(): ?string
    {
        return $this->file()?->getUrl();
    }

    /**
     * Record that a consumer uses this asset and generate the conversions it
     * needs that the asset does not have yet.
     */
    public function registerConsumer(string $consumerKey): void
    {
        $consumers = $this->consumers ?? [];

        if (in_array($consumerKey, $consumers, true)) {
            return;
        }

        $consumers[] = $consumerKey;
        $this->consumers = array_values(array_unique($consumers));
        $this->save();

        $names = array_values(app(ConversionRegistry::class)->nameMap($consumerKey));

        if ($names !== []) {
            $this->generateMissingConversions($names);
        }
    }

    /**
     * @param  array<int, string>  $onlyNames  empty for every registered conversion
     */
    public function generateMissingConversions(array $onlyNames = []): void
    {
        $media = $this->file();

        if (! $media) {
            return;
        }

        $media->setRelation('model', $this);

        app(FileManipulator::class)->createDerivedFiles(
            $media,
            onlyConversionNames: $onlyNames,
            onlyMissing: true,
            queueAll: (bool) config('filament-media-library.queue_missing_conversions', false),
        );
    }

    /**
     * Limit a query to assets the given consumer may share. Override for
     * tenancy (e.g. same site as the consumer).
     */
    public function scopeSharedWith(Builder $query, Model $consumer): Builder
    {
        return $query;
    }

    /**
     * Copy ownership fields (e.g. a tenant id) from the consumer an asset is
     * created for. Called before the asset is first saved.
     */
    public function fillFromConsumer(Model $consumer): void {}

    public function isInUse(): bool
    {
        return $this->attachments()->exists();
    }

    public function scopeOfType(Builder $query, AssetType|string|null $type): Builder
    {
        if (blank($type)) {
            return $query;
        }

        return $query->where('type', $type instanceof AssetType ? $type->value : $type);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $query) use ($term): void {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $query->where('name', 'like', $like)
                ->orWhere('alt', 'like', $like)
                ->orWhere('caption', 'like', $like)
                ->orWhere('tags', 'like', $like);
        });
    }

    public function scopeWithTag(Builder $query, ?string $tag): Builder
    {
        return blank($tag) ? $query : $query->whereJsonContains($this->qualifyColumn('tags'), $tag);
    }

    /**
     * Tags are trimmed, de-duplicated and sorted, so filters match exactly.
     *
     * @param  array<int, string>|null  $tags
     */
    public function setTagsAttribute(?array $tags): void
    {
        $tags = collect($tags ?? [])
            ->map(fn ($tag): string => trim((string) $tag))
            ->filter()
            ->unique(fn (string $tag): string => mb_strtolower($tag))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        $this->attributes['tags'] = $tags === [] ? null : json_encode($tags, JSON_UNESCAPED_UNICODE);
    }

    /** @param  array<int, string>  $tags */
    public function addTags(array $tags): void
    {
        $this->tags = [...($this->tags ?? []), ...$tags];
        $this->save();
    }

    /** @param  array<int, string>  $tags */
    public function removeTags(array $tags): void
    {
        $remove = array_map(fn (string $tag): string => mb_strtolower(trim($tag)), $tags);
        $this->tags = array_values(array_filter($this->tags ?? [], fn (string $tag): bool => ! in_array(mb_strtolower($tag), $remove, true)));
        $this->save();
    }

    /**
     * Every tag in use, for filters and suggestions (within the current scope, e.g. site).
     *
     * @return array<string, string>
     */
    public static function tagOptions(): array
    {
        return static::query()
            ->whereNotNull('tags')
            ->pluck('tags')
            ->flatten()
            ->filter()
            ->unique()
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn (string $tag): array => [$tag => $tag])
            ->all();
    }

    public function humanSize(): string
    {
        $size = (float) $this->size;
        $units = ['B', 'KB', 'MB', 'GB'];
        $unit = 0;

        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (int) $size : number_format($size, 1)).' '.$units[$unit];
    }
}
