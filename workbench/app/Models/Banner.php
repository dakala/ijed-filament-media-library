<?php

namespace Workbench\App\Models;

use Ijed\FilamentMediaLibrary\Concerns\InteractsWithMediaLibrary;
use Illuminate\Database\Eloquent\Model;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A second consumer: its "thumb" differs from Article's, its "square" is the
 * same definition as Article's "thumb".
 *
 * @property int $id
 * @property string $name
 * @property ?int $team_id
 */
class Banner extends Model implements HasMedia
{
    use InteractsWithMediaLibrary;

    protected $guarded = [];

    public function mediaLibraryCollections(): array
    {
        return ['image'];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('image')->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->fit(Fit::Crop, 320, 180)
            ->performOnCollections('image')
            ->nonQueued();

        $this->addMediaConversion('square')
            ->fit(Fit::Crop, 300, 300)
            ->performOnCollections('image')
            ->nonQueued();
    }
}
