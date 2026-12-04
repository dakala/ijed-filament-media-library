<?php

namespace Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Pages;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Ijed\FilamentMediaLibrary\Filament\Resources\Assets\AssetResource;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Support\AssetUploader;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListAssets extends ListRecords
{
    protected static string $resource = AssetResource::class;

    /** "grid" or "table". */
    #[Url(as: 'view')]
    public string $display = 'grid';

    public function mount(): void
    {
        if (! in_array($this->display, ['grid', 'table'], true)) {
            $this->display = 'grid';
        }

        parent::mount();
    }

    public function isGrid(): bool
    {
        return $this->display !== 'table';
    }

    private function layoutAction(string $layout, string $label, Heroicon $icon): Action
    {
        $current = ($layout === 'grid') === $this->isGrid();

        return Action::make("{$layout}Layout")
            ->label($label)
            ->icon($icon)
            ->color($current ? 'primary' : 'gray')
            ->extraAttributes($current ? ['aria-current' => 'page'] : [])
            ->url(static::getResource()::getUrl('index', ['view' => $layout]));
    }

    protected function getHeaderActions(): array
    {
        return [
            // Both layouts always shown, the current one highlighted.
            ActionGroup::make([
                $this->layoutAction('grid', 'Grid', Heroicon::OutlinedSquares2x2),
                $this->layoutAction('table', 'Table', Heroicon::OutlinedTableCells),
            ])->buttonGroup(),

            Action::make('upload')
                ->label('Upload media')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->modalHeading('Upload media')
                ->modalDescription('Files go into the library and can then be used anywhere on the site.')
                ->modalSubmitActionLabel('Upload')
                ->modalFooterActionsAlignment(Alignment::End)
                ->visible(fn (): bool => static::getResource()::canCreate())
                ->schema([
                    FileUpload::make('files')
                        ->hiddenLabel()
                        ->multiple()
                        ->storeFiles(false)
                        ->maxSize((int) config('media-library.max_file_size', 10 * 1024 * 1024) / 1024)
                        ->panelLayout('grid')
                        ->required(),
                    TagsInput::make('tags')
                        ->placeholder('Tags for all these files (optional)')
                        ->suggestions(fn (): array => array_values(MediaLibrary::assetModel()::tagOptions())),
                ])
                ->action(function (array $data, AssetUploader $uploader): void {
                    $files = collect($data['files'] ?? [])->filter(fn ($file) => $file instanceof TemporaryUploadedFile);

                    $files->each(fn (TemporaryUploadedFile $file) => $uploader->store($file, attributes: ['tags' => $data['tags'] ?? []]));

                    Notification::make()
                        ->title(trans_choice('{1} :count file uploaded|[2,*] :count files uploaded', $files->count(), ['count' => $files->count()]))
                        ->success()
                        ->send();
                }),
        ];
    }
}
