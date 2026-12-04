<?php

namespace Workbench\App\Models;

use Ijed\FilamentMediaLibrary\Concerns\InteractsWithMediaLibrary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A content model using the library: a single-file and a multi-file library
 * collection, and one collection it keeps owning.
 *
 * @property int $id
 * @property string $title
 * @property ?int $team_id
 */
class Article extends Model implements HasMedia
{
    use InteractsWithMediaLibrary, SoftDeletes;

    protected $guarded = [];

    public function mediaLibraryCollections(): array
    {
        return ['featured_image', 'gallery'];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('featured_image')->singleFile();
        $this->addMediaCollection('gallery');
        $this->addMediaCollection('attachments');
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->fit(Fit::Crop, 300, 300)
            ->performOnCollections('featured_image', 'gallery')
            ->nonQueued();

        $this->addMediaConversion('large')
            ->fit(Fit::Max, 900, 900)
            ->performOnCollections('featured_image')
            ->nonQueued();
    }
}
