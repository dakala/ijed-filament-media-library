<?php

namespace Workbench\App\Filament\Resources\Articles;

use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Ijed\FilamentMediaLibrary\Filament\Forms\MediaLibraryFileUpload;
use Ijed\FilamentMediaLibrary\Filament\Tables\MediaLibraryImageColumn;
use Workbench\App\Filament\Resources\Articles\Pages\EditArticle;
use Workbench\App\Filament\Resources\Articles\Pages\ListArticles;
use Workbench\App\Models\Article;

class ArticleResource extends Resource
{
    protected static ?string $model = Article::class;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required(),
            MediaLibraryFileUpload::make('featured_image')->collection('featured_image')->image(),
            MediaLibraryFileUpload::make('gallery')->collection('gallery')->image()->multiple(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            MediaLibraryImageColumn::make('featured_image')->collection('featured_image')->conversion('thumb'),
            TextColumn::make('title'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArticles::route('/'),
            'edit' => EditArticle::route('/{record}/edit'),
        ];
    }
}
