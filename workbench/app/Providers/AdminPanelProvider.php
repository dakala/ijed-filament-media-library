<?php

namespace Workbench\App\Providers;

use Filament\Panel;
use Filament\PanelProvider;
use Ijed\FilamentMediaLibrary\Filament\MediaLibraryPlugin;
use Workbench\App\Filament\Resources\Articles\ArticleResource;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->resources([ArticleResource::class])
            ->plugin(MediaLibraryPlugin::make());
    }
}
