<?php

namespace Workbench\App\Filament\Resources\Articles\Pages;

use Filament\Resources\Pages\EditRecord;
use Workbench\App\Filament\Resources\Articles\ArticleResource;

class EditArticle extends EditRecord
{
    protected static string $resource = ArticleResource::class;
}
