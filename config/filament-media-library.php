<?php

use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Models\Attachment;

return [

    /*
     * The asset model. Extend Ijed\FilamentMediaLibrary\Models\Asset to add tenancy
     * (for example a global scope and a tenant column) or extra fields.
     */
    'asset_model' => Asset::class,

    'attachment_model' => Attachment::class,

    /*
     * Disk new library files are stored on. Library assets are meant to be
     * reusable public content; keep private uploads in their own collections.
     */
    'disk' => env('FILAMENT_MEDIA_LIBRARY_DISK', 'public'),

    /*
     * The image the admin grid, table and picker show: the whole file scaled
     * to fit this box (never cropped), shown letterboxed. 400px keeps tiles
     * sharp on high-density screens.
     */
    'preview' => [
        'width' => 400,
        'height' => 400,
    ],

    /*
     * Generate responsive images for the original of image assets.
     */
    'responsive_images' => true,

    /*
     * When a file identical to an existing asset (same checksum, same scope) is
     * uploaded through a library field or added to a library collection in code
     * (addMedia() in seeders and importers), attach the existing asset instead
     * of storing a duplicate.
     */
    'deduplicate_uploads' => true,

    /*
     * Queue conversions that a newly attached consumer needs but the asset has
     * not generated yet. When false they are generated during the request.
     */
    'queue_missing_conversions' => false,

    'table_names' => [
        'assets' => 'media_library_assets',
        'attachments' => 'media_library_attachments',
    ],

    'filament' => [
        'navigation_group' => null,
        'navigation_sort' => null,
        'navigation_icon' => 'heroicon-o-photo',
        'slug' => 'media',
        'per_page' => 48,
    ],

];
