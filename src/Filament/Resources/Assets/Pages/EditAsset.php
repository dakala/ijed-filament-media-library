<?php

namespace Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Ijed\FilamentMediaLibrary\Filament\Resources\Assets\AssetResource;
use Ijed\FilamentMediaLibrary\Filament\Resources\Assets\Tables\AssetsTable;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Support\AssetUploader;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class EditAsset extends EditRecord
{
    protected static string $resource = AssetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')
                ->label('Open file')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (Asset $record): ?string => $record->url(), shouldOpenInNewTab: true),
            AssetsTable::configureDeleteAction(DeleteAction::make()),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Asset $record */
        $replacement = $data['replacement'] ?? null;
        unset($data['replacement']);

        $record->update($data);

        if ($replacement instanceof TemporaryUploadedFile) {
            app(AssetUploader::class)->replace($record, $replacement);
        }

        return $record->refresh();
    }
}
