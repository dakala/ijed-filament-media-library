<?php

namespace Ijed\FilamentMediaLibrary\Filament\RichEditor;

use Filament\Forms\Components\RichEditor\FileAttachmentProviders\SpatieMediaLibraryFileAttachmentProvider;
use Ijed\FilamentMediaLibrary\Concerns\InteractsWithMediaLibrary;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Rich editor images kept in the media library.
 *
 * Images uploaded in the editor become library assets (the model's collection
 * must be a library collection), and images inserted from the library are
 * attached to the model when it is saved. An image node's id is its media uuid.
 *
 *     $this->registerRichContent('content')
 *         ->fileAttachmentProvider(MediaLibraryFileAttachmentProvider::make()->collection('content_images'));
 */
class MediaLibraryFileAttachmentProvider extends SpatieMediaLibraryFileAttachmentProvider
{
    public function getFileAttachmentUrl(mixed $file): ?string
    {
        if (! is_string($file) || $file === '') {
            return null;
        }

        if ($url = parent::getFileAttachmentUrl($file)) {
            return $url;
        }

        // Chosen from the library but not saved with the record yet: the record's
        // conversions do not exist for it until it is attached, so the original.
        return static::libraryMedia($file)?->getUrl();
    }

    /**
     * Attach library images the content now uses, then detach the ones it no
     * longer does (detaching never deletes the shared file).
     *
     * @param  array<mixed>  $exceptIds
     */
    public function cleanUpFileAttachments(array $exceptIds): void
    {
        /** @var (Model&InteractsWithMediaLibrary)|null $model */
        $model = $this->getExistingModel();

        if (! $model) {
            return;
        }

        $collection = $this->getCollection();
        $attached = $model->getMedia($collection)->map(fn (Media $media): string => strtolower($media->uuid))->all();
        $missing = collect($exceptIds)
            ->filter(fn ($id): bool => is_string($id) && ! in_array(strtolower($id), $attached, true))
            ->values()
            ->all();

        if ($missing !== []) {
            MediaLibrary::newAssetQuery()
                ->sharedWith($model)
                ->whereHas('media', fn ($query) => $query->whereIn('uuid', $missing))
                ->get()
                ->each(fn (Asset $asset) => $model->attachLibraryAsset($asset, $collection));

            $model->unsetRelation('libraryAttachments');
            $this->media = null;
        }

        parent::cleanUpFileAttachments($exceptIds);
    }

    public function getDefaultFileAttachmentVisibility(): ?string
    {
        return 'public';
    }

    /** A library asset's media by its uuid, within the current scope (e.g. site). */
    public static function libraryMedia(string $uuid): ?Media
    {
        return MediaLibrary::newAssetQuery()
            ->with('media')
            ->whereHas('media', fn ($query) => $query->where('uuid', $uuid))
            ->first()
            ?->file();
    }
}
