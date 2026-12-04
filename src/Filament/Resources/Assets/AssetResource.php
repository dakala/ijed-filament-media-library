<?php

namespace Ijed\FilamentMediaLibrary\Filament\Resources\Assets;

use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Pages\EditAsset;
use Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Pages\ListAssets;
use Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Schemas\AssetForm;
use Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Tables\AssetsTable;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class AssetResource extends Resource
{
    protected static ?string $modelLabel = 'media item';

    protected static ?string $pluralModelLabel = 'media';

    protected static ?string $navigationLabel = 'Media';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModel(): string
    {
        return MediaLibrary::assetModel();
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return config('filament-media-library.filament.slug', 'media');
    }

    public static function getNavigationGroup(): \UnitEnum|string|null
    {
        return config('filament-media-library.filament.navigation_group');
    }

    public static function getNavigationSort(): ?int
    {
        return config('filament-media-library.filament.navigation_sort');
    }

    public static function getNavigationIcon(): string|\BackedEnum|Htmlable|null
    {
        return config('filament-media-library.filament.navigation_icon', 'heroicon-o-photo');
    }

    public static function form(Schema $schema): Schema
    {
        return AssetForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AssetsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('media')->withCount('attachments');
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'alt', 'caption'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAssets::route('/'),
            'edit' => EditAsset::route('/{record}/edit'),
        ];
    }
}
