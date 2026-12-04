<?php

namespace Ijed\FilamentMediaLibrary;

use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Models\Attachment;

final class MediaLibrary
{
    /** The Spatie collection every asset keeps its file in. */
    public const ASSET_COLLECTION = 'file';

    /** Eager-load path for a consumer's library media, e.g. Post::with(MediaLibrary::RELATIONS). */
    public const RELATIONS = 'libraryAttachments.asset.media';

    /** @return class-string<Asset> */
    public static function assetModel(): string
    {
        return config('filament-media-library.asset_model', Asset::class);
    }

    /** @return class-string<Attachment> */
    public static function attachmentModel(): string
    {
        return config('filament-media-library.attachment_model', Attachment::class);
    }

    public static function newAssetQuery()
    {
        return (self::assetModel())::query();
    }

    public static function assetsTable(): string
    {
        return config('filament-media-library.table_names.assets', 'media_library_assets');
    }

    public static function attachmentsTable(): string
    {
        return config('filament-media-library.table_names.attachments', 'media_library_attachments');
    }

    public static function disk(): string
    {
        return config('filament-media-library.disk', 'public');
    }
}
