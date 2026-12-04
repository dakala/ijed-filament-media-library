<?php

namespace Ijed\FilamentMediaLibrary\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Ijed\FilamentMediaLibrary\Filament\Resources\Assets\AssetResource;

/**
 * Adds the media library browser (Media resource) to a panel:
 *
 *     $panel->plugin(MediaLibraryPlugin::make())
 */
class MediaLibraryPlugin implements Plugin
{
    /** @var class-string<AssetResource> */
    protected string $resource = AssetResource::class;

    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'filament-media-library';
    }

    /** @param  class-string<AssetResource>  $resource */
    public function resource(string $resource): static
    {
        $this->resource = $resource;

        return $this;
    }

    public function register(Panel $panel): void
    {
        $panel->resources([$this->resource]);
    }

    public function boot(Panel $panel): void {}
}
