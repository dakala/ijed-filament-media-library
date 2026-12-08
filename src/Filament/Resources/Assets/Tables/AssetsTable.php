<?php

namespace Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Tables;

use Closure;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TagsInput;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Pages\ListAssets;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Support\AssetType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class AssetsTable
{
    public static function configure(Table $table): Table
    {
        $livewire = $table->getLivewire();
        $grid = $livewire instanceof ListAssets && $livewire->isGrid();

        return $table
            ->columns($grid ? static::gridColumns($livewire->fit) : static::tableColumns())
            ->contentGrid($grid ? ['default' => 2, 'sm' => 3, 'md' => 4, 'xl' => 6] : null)
            ->paginated($grid ? [24, 48, 96] : [25, 50, 100])
            ->defaultPaginationPageOption($grid ? 48 : 25)
            ->defaultSort('created_at', 'desc')
            ->searchPlaceholder('Search media')
            ->filters([
                SelectFilter::make('type')
                    ->label('Media type')
                    ->options(AssetType::options()),
                SelectFilter::make('orientation')
                    ->options([
                        'landscape' => 'Landscape',
                        'portrait' => 'Portrait',
                        'square' => 'Square',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->ofOrientation($data['value'] ?? null)),
                SelectFilter::make('tag')
                    ->label('Tag')
                    ->options(fn (): array => MediaLibrary::assetModel()::tagOptions())
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => $query->withTag($data['value'] ?? null)),
                TernaryFilter::make('in_use')
                    ->label('Usage')
                    ->placeholder('Any')
                    ->trueLabel('In use')
                    ->falseLabel('Not used anywhere')
                    ->queries(
                        true: fn (Builder $query) => $query->has('attachments'),
                        false: fn (Builder $query) => $query->doesntHave('attachments'),
                    ),
            ])
            ->recordActions([
                EditAction::make()->iconButton(),
                static::configureDeleteAction(DeleteAction::make())->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    static::tagsBulkAction('addTags', 'Add tags', fn (Asset $asset, array $tags) => $asset->addTags($tags)),
                    static::tagsBulkAction('removeTags', 'Remove tags', fn (Asset $asset, array $tags) => $asset->removeTags($tags)),
                    DeleteBulkAction::make()
                        ->modalDescription(function (Collection $records): string {
                            $inUse = $records->filter(fn (Asset $asset) => $asset->attachments()->exists())->count();

                            return $inUse > 0
                                ? "{$inUse} of these files are in use and will disappear from the pages that use them."
                                : 'These files are not used anywhere.';
                        }),
                ]),
            ])
            ->emptyStateHeading('No media yet')
            ->emptyStateDescription('Upload files here, or add them from any form with a media field.');
    }

    protected static function tagsBulkAction(string $name, string $label, Closure $apply): BulkAction
    {
        return BulkAction::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedTag)
            ->schema([
                TagsInput::make('tags')
                    ->hiddenLabel()
                    ->placeholder('Tag')
                    ->suggestions(fn (): array => array_values(MediaLibrary::assetModel()::tagOptions()))
                    ->required(),
            ])
            ->action(fn (Collection $records, array $data) => $records->each(fn (Asset $asset) => $apply($asset, $data['tags'])))
            ->deselectRecordsAfterCompletion()
            ->successNotificationTitle('Tags updated');
    }

    public static function configureDeleteAction(DeleteAction $action): DeleteAction
    {
        return $action->modalDescription(function (Asset $record): string {
            $count = $record->attachments_count ?? $record->attachments()->count();

            return $count > 0
                ? "This file is used in {$count} ".str('place')->plural($count).'. Deleting it removes it from all of them.'
                : 'This file is not used anywhere.';
        });
    }

    /** @return array<int, mixed> */
    protected static function tableColumns(): array
    {
        return [
            ViewColumn::make('preview')
                ->label('')
                ->view('filament-media-library::tables.preview')
                ->width('4.5rem'),
            TextColumn::make('name')
                ->searchable(['name', 'alt', 'caption'])
                ->sortable()
                ->weight(FontWeight::Medium)
                ->description(fn (Asset $record): ?string => $record->file()?->file_name),
            TextColumn::make('type')
                ->badge()
                ->formatStateUsing(fn (AssetType $state): string => $state->label())
                ->sortable(),
            TextColumn::make('tags')
                ->badge()
                ->color('gray')
                ->toggleable(),
            TextColumn::make('size')
                ->formatStateUsing(fn (Asset $record): string => $record->humanSize())
                ->sortable()
                ->toggleable(),
            TextColumn::make('dimensions')
                ->state(fn (Asset $record): ?string => $record->width && $record->height ? "{$record->width} × {$record->height}" : null)
                ->toggleable(),
            TextColumn::make('attachments_count')
                ->label('Used in')
                ->formatStateUsing(fn (int $state): string => $state === 0 ? 'Not used' : $state.' '.str('place')->plural($state))
                ->color(fn (int $state): string => $state === 0 ? 'gray' : 'primary')
                ->sortable(),
            TextColumn::make('created_at')
                ->label('Added')
                ->dateTime('j M Y, H:i')
                ->sortable(),
        ];
    }

    /** @return array<int, mixed> */
    protected static function gridColumns(string $fit = 'cover'): array
    {
        // Stack aligns its columns to the start, which shrinks each column to
        // its content: give every column the full card width instead.
        $fullWidth = ['class' => 'w-full min-w-0'];

        return [
            Stack::make([
                ViewColumn::make('preview')
                    ->view('filament-media-library::tables.preview')
                    ->viewData(['size' => 'large', 'fit' => $fit])
                    ->extraAttributes($fullWidth),
                TextColumn::make('name')
                    ->searchable(['name', 'alt', 'caption'])
                    ->sortable()
                    ->weight(FontWeight::Medium)
                    ->lineClamp(1)
                    ->extraAttributes(['class' => 'w-full min-w-0 pt-2 break-all'])
                    ->tooltip(fn (Asset $record): string => $record->name),
                TextColumn::make('meta')
                    ->state(fn (Asset $record): string => collect([
                        $record->orientation() ? ucfirst($record->orientation()) : $record->type->label(),
                        $record->humanSize(),
                        $record->attachments_count ? 'Used in '.$record->attachments_count : 'Not used',
                    ])->implode(' · '))
                    ->color('gray')
                    ->size('xs')
                    ->extraAttributes($fullWidth),
            ])->space(1),
        ];
    }
}
