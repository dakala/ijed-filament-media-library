<?php

namespace Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Schemas;

use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Ijed\FilamentMediaLibrary\Filament\Forms\FocalPointPicker;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Models\Attachment;
use Ijed\FilamentMediaLibrary\Support\AssetType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;

class AssetForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 3])
                ->columnSpanFull()
                ->schema([
                    Grid::make(1)
                        ->columnSpan(['lg' => 2])
                        ->schema([
                            Section::make('Details')
                                ->schema([
                                    TextInput::make('name')
                                        ->required()
                                        ->maxLength(255),
                                    TextInput::make('alt')
                                        ->label('Alternative text')
                                        ->helperText('Describes the image for people using screen readers. Leave empty for purely decorative images.')
                                        ->maxLength(255)
                                        ->visible(fn (?Asset $record): bool => $record?->type === AssetType::Image),
                                    Textarea::make('caption')
                                        ->rows(3),
                                    TagsInput::make('tags')
                                        ->placeholder('Add a tag')
                                        ->helperText('Group files, e.g. by team, season or event. Filter the library by tag.')
                                        ->suggestions(fn (): array => array_values(MediaLibrary::assetModel()::tagOptions())),
                                ]),
                            Section::make('Focal point')
                                ->description('Click the part of the image that must stay in view when it is cropped, e.g. faces in a team photo.')
                                ->visible(fn (?Asset $record): bool => $record?->type === AssetType::Image && $record->file() !== null)
                                ->schema([
                                    FocalPointPicker::make('focal')
                                        ->hiddenLabel()
                                        ->image(fn (?Asset $record): ?string => $record?->previewUrl()),
                                    Hidden::make('focal_x'),
                                    Hidden::make('focal_y'),
                                ]),
                            Section::make('Replace file')
                                ->description('The new file appears everywhere this one is used.')
                                ->collapsed()
                                ->schema([
                                    FileUpload::make('replacement')
                                        ->hiddenLabel()
                                        ->storeFiles(false)
                                        ->acceptedFileTypes(fn (?Asset $record): ?array => match ($record?->type) {
                                            AssetType::Image => ['image/*'],
                                            AssetType::Video => ['video/*'],
                                            AssetType::Audio => ['audio/*'],
                                            default => null,
                                        }),
                                ]),
                        ]),
                    Grid::make(1)
                        ->columnSpan(['lg' => 1])
                        ->schema([
                            Section::make('File')
                                ->schema([
                                    View::make('filament-media-library::assets.summary')
                                        ->viewData(fn (?Asset $record): array => [
                                            'asset' => $record,
                                            'usages' => $record ? static::usages($record) : [],
                                        ]),
                                ]),
                        ]),
                ]),
        ]);
    }

    /**
     * Where an asset is used, with a link to edit each place when possible.
     *
     * @return array<int, array{label: string, type: string, collection: string, url: ?string}>
     */
    public static function usages(Asset $asset): array
    {
        return $asset->attachments()
            ->with('attachable')
            ->get()
            ->map(function (Attachment $attachment): array {
                $model = $attachment->attachable;

                return [
                    'label' => $model ? static::titleFor($model) : 'Deleted item',
                    'type' => Str::headline(class_basename($attachment->attachable_type)),
                    'collection' => Str::headline($attachment->collection),
                    'url' => $model ? static::editUrlFor($model) : null,
                ];
            })
            ->all();
    }

    protected static function titleFor(Model $model): string
    {
        foreach (['title', 'name', 'label', 'display_name'] as $attribute) {
            if (filled($value = $model->getAttribute($attribute))) {
                return (string) $value;
            }
        }

        return '#'.$model->getKey();
    }

    protected static function editUrlFor(Model $model): ?string
    {
        try {
            $resource = Filament::getModelResource($model);

            if (! $resource || ! $resource::hasPage('edit') || ! $resource::canEdit($model)) {
                return null;
            }

            return $resource::getUrl('edit', ['record' => $model]);
        } catch (Throwable) {
            return null;
        }
    }
}
