<?php

namespace Ijed\FilamentMediaLibrary;

use Ijed\FilamentMediaLibrary\Console\AdoptMediaCommand;
use Ijed\FilamentMediaLibrary\Conversions\ConversionRegistry;
use Ijed\FilamentMediaLibrary\Support\MediaAdopter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

class MediaLibraryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/filament-media-library.php', 'filament-media-library');

        $this->app->singleton(ConversionRegistry::class);
        $this->app->singleton(MediaAdopter::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'filament-media-library');

        $this->publishes([
            __DIR__.'/../config/filament-media-library.php' => config_path('filament-media-library.php'),
        ], 'filament-media-library-config');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/filament-media-library'),
        ], 'filament-media-library-views');

        if ($this->app->runningInConsole()) {
            $this->commands([AdoptMediaCommand::class]);
        }

        // Anything added to a library collection the Spatie way (forms,
        // seeders, importers) becomes a library asset the moment it is stored.
        Event::listen(MediaHasBeenAddedEvent::class, function (MediaHasBeenAddedEvent $event): void {
            $adopter = $this->app->make(MediaAdopter::class);

            if ($adopter->shouldAdopt($event->media)) {
                $adopter->adoptNew($event->media);
            }
        });
    }
}
