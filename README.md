# ijed/filament-media-library

A reusable media library for Laravel apps that use
[spatie/laravel-medialibrary](https://spatie.be/docs/laravel-medialibrary) and Filament 5.

- **Reuse:** one file (an *asset*) can be used by any number of models: a team photo on a squad, a post and a page.
- **Browse:** `/admin/media` lists images, documents, video and audio as a grid or a table, with search, type and usage filters.
- **Upload:** upload into the library in bulk, edit name/alt text/caption, or replace a file everywhere it is used.
- **Tags:** organise files with tags (on upload, per file, or in bulk); filter the library and the picker by tag.
- **Focal points:** click the part of an image that must stay in view; every cropped size (`Fit::Crop`) is regenerated around it.
- **Per-use crops:** **Adjust crop** on a field gives the image its own focal point where that record shows it, leaving its other uses alone.
- **Pick:** `MediaLibraryFileUpload` uploads as before and adds **Choose from library**, a searchable modal grid, without leaving the form.

## How it works

```
Post ──┐                              ┌── Media (Spatie, owned by the asset)
Squad ─┼── media_library_attachments ─┤
Page ──┘   (asset, model, collection,  └── media_library_assets (name, alt, type, checksum, …)
            order)
```

- An `Asset` owns exactly one Spatie `Media` item in its `file` collection.
- A model that uses the library lists its library collections in `mediaLibraryCollections()`. Those collections are served from attached assets; every other collection is plain Spatie.
- `getMedia()`, `getFirstMedia()`, `getFirstMediaUrl($collection, $conversion)`, `hasMedia()`, `clearMediaCollection()` and `$model->media` all keep working. Each item is an `AttachedMedia`: it reports the model's collection name, translates the model's conversion names, and **deleting it only detaches it**.
- **Conversions.** Each model keeps defining its own conversions. The asset registers the conversions of every model collection it is attached to, named after a hash of what they produce (`lib-3f9a…`). Identical definitions (e.g. Post `thumb` and Event `thumb`, both 300×300 crops) share one file. `getUrl('thumb')` on a Squad's media returns the Squad's 320×180 thumb. Attaching an asset to a new kind of model generates only the conversions it is missing.
- **Uploads the Spatie way still work.** `$post->addMedia($file)->toMediaCollection('featured_image')` (seeders, importers, the Filament field) stores the file and immediately turns it into an asset, so conversions are generated once under the library's names.

## Install

It is not on Packagist yet: add its repository to the app's `composer.json`:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/dakala/ijed-filament-media-library" }
]
```

```bash
composer require ijed/filament-media-library
php artisan vendor:publish --tag=filament-media-library-config   # optional
php artisan migrate
```

Names: views are `filament-media-library::`, the config file is
`config/filament-media-library.php`, the command is
`filament-media-library:adopt`, so nothing overlaps with Spatie's
`media-library` names. Tables keep the `media_library_` prefix (configurable).

Register the Filament plugin and let the admin theme see the package's views:

```php
// app/Providers/Filament/AdminPanelProvider.php
->plugin(\Ijed\FilamentMediaLibrary\Filament\MediaLibraryPlugin::make())
```

```css
/* resources/css/filament/admin/theme.css */
@source '../../../../vendor/ijed/filament-media-library/resources/views/**/*';
@source '../../../../vendor/ijed/filament-media-library/src/**/*';
```

## Use it on a model

Replace Spatie's `InteractsWithMedia` with `InteractsWithMediaLibrary`:

```php
use Ijed\FilamentMediaLibrary\Concerns\InteractsWithMediaLibrary;

class Post extends Model implements HasMedia
{
    use InteractsWithMediaLibrary;

    public function mediaLibraryCollections(): array
    {
        return ['featured_image'];   // 'content_images' etc. stay owned by the post
    }

    public function registerMediaCollections(): void { /* unchanged */ }
    public function registerMediaConversions(?Media $media = null): void { /* unchanged */ }
}
```

In Filament, swap the field and column classes:

```php
use Ijed\FilamentMediaLibrary\Filament\Forms\MediaLibraryFileUpload;     // was SpatieMediaLibraryFileUpload
use Ijed\FilamentMediaLibrary\Filament\Tables\MediaLibraryImageColumn;   // was SpatieMediaLibraryImageColumn

MediaLibraryFileUpload::make('featured_image')->collection('featured_image')->image();
```

Files added in code (`$post->addMedia($path)->toMediaCollection('featured_image')`, in seeders or importers) become library assets too. A file identical to one already in the model's library reuses that asset instead of storing a copy (`deduplicate_uploads`).

The picker offers the asset types the field accepts (`->image()` shows images only).
`->chooseFromLibrary(false)` hides it.

Then move existing files into the library (re-runnable; `--dry-run` reports counts):

```bash
php artisan filament-media-library:adopt [--model=App\\Models\\Post] [--collection=featured_image] [--no-dedupe]
```

The media row and original file stay where they are (URLs of originals do not change). Conversion files are renamed, and identical files are merged into one asset. Until a model's media is adopted, its library collections keep returning the media it still owns.

### Rich editor: images from the library

Body images can be library assets too. Register the model's rich content with the
library provider (the collection must be a library collection), and add the tool:

```php
// Model (implements HasRichContent, uses InteractsWithRichContent)
protected function setUpRichContent(): void
{
    $this->registerRichContent('content')
        ->fileAttachmentProvider(MediaLibraryFileAttachmentProvider::make()->collection('content_images'));
}

// Form
InsertFromLibrary::apply(RichEditor::make('content'))
    ->toolbarButtons([..., 'attachFiles', InsertFromLibrary::NAME]);
```

- Images uploaded in the editor become library assets; **Insert from library** picks existing ones.
- Image nodes store the media uuid as their `id`. On save, images in the content are attached to the record and removed ones detached (never deleted).
- Render by id so a replaced file shows everywhere, e.g. with Filament's `RichContentRenderer` or your own renderer given a callback that looks the URL up by id.

### Eager loading

`$model->media` is extended in PHP, but eager loading `media` does not load library media. Eager-load
`Ijed\FilamentMediaLibrary\MediaLibrary::RELATIONS` (`libraryAttachments.asset.media`) too, or use the
`withMediaLibrary()` scope. To filter on media, use `whereHasLibraryMedia('collection')` instead of
`whereHas('media')`.

### API

```php
$post->attachLibraryAsset($asset, 'featured_image');     // single-file collections replace
$post->detachLibraryAsset($asset, 'featured_image');
$post->syncLibraryAssets('gallery', [$a->id, $b->id]); // exact set, in order
app(AssetUploader::class)->store($uploadedFile);         // straight into the library
app(AssetUploader::class)->replace($asset, $uploadedFile);
```

## Multi-tenancy

The package has no tenant column. Point `asset_model` at your own subclass:

```php
class MediaAsset extends \Ijed\FilamentMediaLibrary\Models\Asset
{
    use BelongsToSite;   // your tenant scope + tenant column (add it in an app migration)

    public function scopeSharedWith(Builder $query, Model $consumer): Builder
    {
        return $query->withoutGlobalScope('site')->where('site_id', $consumer->site_id);
    }

    public function fillFromConsumer(Model $consumer): void
    {
        $this->site_id = $consumer->site_id;
    }
}
```

- `sharedWith()` limits which assets a model may attach (enforced by `attachLibraryAsset()`) and which identical files are merged.
- `fillFromConsumer()` sets ownership when an asset is created for a model (form uploads, adoption).
- Reading through an attachment ignores the asset's global scopes: access follows the model that uses it.

## Configuration

`config/filament-media-library.php`: asset/attachment models, disk (`public`), preview size, responsive images, upload deduplication, queueing of missing conversions, table names, Filament navigation.

## Testing

The package has its own suite (Orchestra Testbench, SQLite in memory), run
from the package directory:

```bash
composer install
composer test      # vendor/bin/phpunit
composer format    # vendor/bin/pint
```

`workbench/` is a small app the tests run against: `Article` (a single-file
and a multi-file library collection, plus a collection it keeps owning),
`Banner` (a second model whose conversions partly match Article's),
`LegacyArticle` (to store media the pre-library way and adopt it), `TeamAsset`
(a tenant-scoped asset model, as under Multi-tenancy above), and an `admin` panel
with an Article resource using `MediaLibraryFileUpload` and
`MediaLibraryImageColumn`. Apps keep tests of their own wiring (their models,
scoping and forms).

## Limits and follow-ups

- Library assets are public content. Keep private files (registrations, profile photos, contact attachments) in plain Spatie collections.
- Adopting media works with any path generator: when the asset's paths differ from the old owner's, the original, its conversions and its responsive images are moved (only that media item's files, so shared directories are safe).
- Focal points apply to `Fit::Crop` conversions (as `focalCropAndResize`).
- Per-use crops are stored on the attachment (`focal_x`, `focal_y`). Each one is a conversion of its own, named after the point (`lib-3f9a…-f25-60`), and the asset lists them in `crop_variants` so URLs need no query. Uses with the same whole-percent point share a file; crops no use needs are deleted when a point moves or an attachment goes. Set one in code with `$attachedMedia->attachment()->setFocalPoint($x, $y)` (null, null to follow the asset again). Delete attachments with `Attachment::deleteMatching($query)` rather than a query `delete()`, so crops are cleaned up.
- Cropped URLs change when the point moves, so browsers and CDNs never show a stale crop: a per-use crop has the point in its file name, and a crop around the asset's point carries it as `?focus=x-y`.
- Focal points and tags are library details: data exports carry the original files, not these.

## Licence

MIT. See [LICENSE](LICENSE).
