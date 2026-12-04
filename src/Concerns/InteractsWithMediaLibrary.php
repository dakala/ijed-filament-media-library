<?php

namespace Ijed\FilamentMediaLibrary\Concerns;

use Ijed\FilamentMediaLibrary\Conversions\ConversionRegistry;
use Ijed\FilamentMediaLibrary\Media\AttachedMedia;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Models\Attachment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection;

/**
 * Use instead of Spatie's InteractsWithMedia. Collections listed in
 * mediaLibraryCollections() are served from library assets attached to the
 * model; every other collection behaves exactly as before.
 *
 * getMedia(), getFirstMedia(), getFirstMediaUrl($collection, $conversion),
 * hasMedia() and clearMediaCollection() all work unchanged for library
 * collections. Eager-load with withMediaLibrary() or MediaLibrary::RELATIONS
 * instead of (or as well as) 'media'.
 *
 * @mixin Model
 */
trait InteractsWithMediaLibrary
{
    use InteractsWithMedia;

    /**
     * Media collections stored in the library rather than on this model.
     *
     * @return array<int, string>
     */
    abstract public function mediaLibraryCollections(): array;

    public static function bootInteractsWithMediaLibrary(): void
    {
        static::deleted(function (Model $model): void {
            if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                return;
            }

            Attachment::deleteMatching($model->libraryAttachments());
        });
    }

    public function libraryAttachments(): MorphMany
    {
        return $this->morphMany(MediaLibrary::attachmentModel(), 'attachable')
            ->orderBy('order_column')
            ->orderBy('id');
    }

    public function usesMediaLibraryFor(string $collectionName): bool
    {
        return in_array($collectionName, $this->mediaLibraryCollections(), true);
    }

    public function scopeWithMediaLibrary(Builder $query): Builder
    {
        return $query->with(['media', MediaLibrary::RELATIONS]);
    }

    /** Constrain to models with at least one library asset in the collection. */
    public function scopeWhereHasLibraryMedia(Builder $query, string $collectionName): Builder
    {
        return $query->whereHas('libraryAttachments', fn (Builder $query) => $query->where('collection', $collectionName));
    }

    public function loadMedia(string $collectionName): Collection
    {
        // Media the model still owns in a library collection (not yet moved by
        // filament-media-library:adopt) keeps showing after the library ones.
        $owned = $this->ownedMedia()
            ->when($collectionName !== '*', fn (Collection $media) => $media->where('collection_name', $collectionName))
            ->sortBy('order_column');

        if ($collectionName !== '*' && ! $this->usesMediaLibraryFor($collectionName)) {
            return $owned->values();
        }

        return new MediaCollection($this->loadLibraryMedia($collectionName)->concat($owned)->values());
    }

    /**
     * $model->media includes library media, so code that reads the relation
     * directly (Filament columns and entries, exports) sees it too. The
     * relation query, media(), still only covers owned media.
     */
    public function getRelationValue($key)
    {
        $value = parent::getRelationValue($key);

        if ($key !== 'media' || ! $value instanceof Collection || ! $this->exists || $this->mediaLibraryCollections() === []) {
            return $value;
        }

        return $value->concat($this->loadLibraryMedia('*'));
    }

    protected function ownedMedia(): MediaCollection
    {
        if (! $this->exists) {
            return new MediaCollection(collect($this->unAttachedMediaLibraryItems)->pluck('media'));
        }

        $this->loadMissing('media');

        return new MediaCollection($this->getRelation('media')->all());
    }

    protected function loadLibraryMedia(string $collectionName): MediaCollection
    {
        if (! $this->exists) {
            return new MediaCollection;
        }

        $this->loadMissing(MediaLibrary::RELATIONS);

        return new MediaCollection(
            $this->libraryAttachments
                ->when($collectionName !== '*', fn (Collection $attachments) => $attachments->where('collection', $collectionName))
                ->sortBy([['order_column', 'asc'], ['id', 'asc']])
                ->map(function (Attachment $attachment): ?AttachedMedia {
                    $asset = $attachment->asset;
                    $media = $asset?->file();

                    if (! $media) {
                        return null;
                    }

                    return AttachedMedia::for(
                        $media,
                        $asset,
                        $attachment,
                        ConversionRegistry::consumerKey($this, $attachment->collection),
                    );
                })
                ->filter()
                ->values()
        );
    }

    /**
     * Attach a library asset to a collection. Single-file collections replace
     * whatever was attached before.
     */
    public function attachLibraryAsset(Asset|int $asset, string $collectionName, ?int $order = null): Attachment
    {
        $assetId = $asset instanceof Asset ? $asset->getKey() : $asset;

        // Only assets this model may share (e.g. same tenant) can be attached.
        $assetModel = MediaLibrary::assetModel();
        $asset = $assetModel::query()->withoutGlobalScopes()->sharedWith($this)->whereKey($assetId)->first()
            ?? throw new InvalidArgumentException("Media library asset [{$assetId}] cannot be attached to this ".class_basename($this).'.');

        if ($this->isSingleFileCollection($collectionName)) {
            Attachment::deleteMatching($this->libraryAttachments()
                ->where('collection', $collectionName)
                ->where('asset_id', '!=', $asset->getKey()));
        }

        /** @var Attachment $attachment */
        $attachment = $this->libraryAttachments()->firstOrNew([
            'asset_id' => $asset->getKey(),
            'collection' => $collectionName,
        ]);

        if (! $attachment->exists || $order !== null) {
            $attachment->order_column = $order ?? ((int) $this->libraryAttachments()
                ->where('collection', $collectionName)
                ->max('order_column')) + 1;
            $attachment->save();
        }

        $asset->registerConsumer(ConversionRegistry::consumerKey($this, $collectionName));

        $this->unsetRelation('libraryAttachments');

        return $attachment;
    }

    public function detachLibraryAsset(Asset|int $asset, string $collectionName): void
    {
        Attachment::deleteMatching($this->libraryAttachments()
            ->where('collection', $collectionName)
            ->where('asset_id', $asset instanceof Asset ? $asset->getKey() : $asset));

        $this->unsetRelation('libraryAttachments');
    }

    /**
     * Make the collection hold exactly these assets, in this order.
     *
     * @param  array<int, int>  $assetIds
     */
    public function syncLibraryAssets(string $collectionName, array $assetIds): void
    {
        $assetIds = array_values(array_unique(array_map('intval', $assetIds)));

        if ($this->isSingleFileCollection($collectionName)) {
            $assetIds = array_slice($assetIds, -1);
        }

        Attachment::deleteMatching($this->libraryAttachments()
            ->where('collection', $collectionName)
            ->when($assetIds !== [], fn ($query) => $query->whereNotIn('asset_id', $assetIds)));

        $assets = MediaLibrary::newAssetQuery()->whereKey($assetIds)->get()->keyBy(fn (Asset $asset) => $asset->getKey());

        foreach ($assetIds as $index => $assetId) {
            if ($asset = $assets->get($assetId)) {
                $this->attachLibraryAsset($asset, $collectionName, $index + 1);
            }
        }

        $this->unsetRelation('libraryAttachments');
    }

    public function isSingleFileCollection(string $collectionName): bool
    {
        return $this->getMediaCollection($collectionName)?->collectionSizeLimit === 1;
    }
}
