<?php

namespace Ijed\FilamentMediaLibrary\Filament\Forms;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Ijed\FilamentMediaLibrary\Concerns\InteractsWithMediaLibrary;
use Ijed\FilamentMediaLibrary\Conversions\ConversionRegistry;
use Ijed\FilamentMediaLibrary\Conversions\LibraryConversion;
use Ijed\FilamentMediaLibrary\Media\AttachedMedia;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Support\AssetType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Drop-in replacement for SpatieMediaLibraryFileUpload on a library collection:
 * uploads go into the media library, and "Choose from library" attaches an
 * existing asset without leaving the form. "Adjust crop" gives the images
 * this field uses their own focal point here, leaving other uses alone.
 */
class MediaLibraryFileUpload extends SpatieMediaLibraryFileUpload
{
    protected bool|Closure $canChooseFromLibrary = true;

    protected function setUp(): void
    {
        parent::setUp();

        $uploadToCollection = $this->saveUploadedFileUsing;

        $this->getUploadedFileUsing(static function (MediaLibraryFileUpload $component, string $file): ?array {
            $media = $component->findMedia($file);

            if (! $media) {
                return null;
            }

            $conversion = $component->getConversion();
            $url = filled($conversion) && $media->hasGeneratedConversion($conversion)
                ? $media->getUrl($conversion)
                : $media->getUrl();

            return [
                'name' => $media->getAttributeValue('name') ?? $media->getAttributeValue('file_name'),
                'size' => $media->getAttributeValue('size'),
                'type' => $media->getAttributeValue('mime_type'),
                'url' => Str::sanitizeUrl($url),
            ];
        });

        $this->saveRelationshipsUsing(static function (MediaLibraryFileUpload $component): void {
            $component->deleteAbandonedFiles();
            $component->attachChosenAssets();
            $component->saveUploadedFiles();
            $component->applyLibraryOrder();
        });

        $this->saveUploadedFileUsing(static function (MediaLibraryFileUpload $component, TemporaryUploadedFile $file, ?Model $record) use ($uploadToCollection): ?string {
            if ($record && config('filament-media-library.deduplicate_uploads', true) && $file->exists()) {
                $existing = MediaLibrary::newAssetQuery()
                    ->sharedWith($record)
                    ->where('checksum', hash('sha256', $file->get()))
                    ->first();

                if ($uuid = $existing?->file()?->uuid) {
                    $record->attachLibraryAsset($existing, $component->getCollection() ?? 'default');

                    return $uuid;
                }
            }

            // Spatie stores it on the record; the library adopts it (see MediaAdopter).
            return $component->evaluate($uploadToCollection, [
                'file' => $file,
                'record' => $record,
            ]);
        });

        // Order is written on save (applyLibraryOrder), with everything else.
        $this->reorderUploadedFilesUsing(static fn (array $rawState): array => $rawState);

        $this->hintActions([
            fn (MediaLibraryFileUpload $component): Action => $component->getAdjustCropAction(),
            fn (MediaLibraryFileUpload $component): Action => $component->getChooseFromLibraryAction(),
        ]);
    }

    /**
     * Set where this record's cropped sizes of each image are cut, without
     * changing the image's focal point anywhere else. Saved straight away.
     */
    public function getAdjustCropAction(): Action
    {
        return Action::make('adjustLibraryCrop')
            ->label('Adjust crop')
            ->icon(Heroicon::OutlinedViewfinderCircle)
            ->link()
            ->visible(fn (): bool => ! $this->isDisabled() && $this->croppableMedia()->isNotEmpty())
            ->modalHeading('Adjust crop')
            ->modalDescription('Click the part of the image that must stay in view where this record shows it cropped. Other places that use the image keep its library focal point.')
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitActionLabel('Save crop')
            ->modalFooterActionsAlignment(Alignment::End)
            ->fillForm(fn (): array => [
                'crops' => $this->croppableMedia()
                    ->mapWithKeys(fn (AttachedMedia $media): array => ['a'.$media->attachment()->getKey() => [
                        'focal_x' => $media->attachment()->focal_x,
                        'focal_y' => $media->attachment()->focal_y,
                    ]])
                    ->all(),
            ])
            ->schema(fn (): array => $this->croppableMedia()
                ->map(function (AttachedMedia $media): Section {
                    $asset = $media->asset();
                    $libraryPoint = $asset->hasFocalPoint() ? [$asset->focal_x, $asset->focal_y] : null;

                    return Section::make($asset->name)
                        ->statePath('crops.a'.$media->attachment()->getKey())
                        ->compact()
                        ->schema([
                            FocalPointPicker::make('focal')
                                ->hiddenLabel()
                                ->image($asset->previewUrl())
                                ->defaultPoint($libraryPoint)
                                ->resetLabel($libraryPoint ? 'Use the library focal point' : 'Reset to centre'),
                            Hidden::make('focal_x'),
                            Hidden::make('focal_y'),
                        ]);
                })
                ->values()
                ->all())
            ->action(function (array $data): void {
                $crops = (array) ($data['crops'] ?? []);

                foreach ($this->croppableMedia() as $media) {
                    $crop = $crops['a'.$media->attachment()->getKey()] ?? null;

                    if (! is_array($crop)) {
                        continue;
                    }

                    $media->attachment()->setFocalPoint(
                        is_numeric($crop['focal_x'] ?? null) ? (float) $crop['focal_x'] : null,
                        is_numeric($crop['focal_y'] ?? null) ? (float) $crop['focal_y'] : null,
                    );
                }

                $this->getRecord()?->unsetRelation('libraryAttachments');
            });
    }

    /**
     * The saved record's library images in this field, when the field's
     * collection has cropped sizes.
     *
     * @return Collection<int, AttachedMedia>
     */
    public function croppableMedia(): Collection
    {
        $record = $this->getRecord();
        $collection = $this->getCollection() ?? 'default';

        if (! $record?->exists || ! in_array(InteractsWithMediaLibrary::class, class_uses_recursive($record), true) || ! $record->usesMediaLibraryFor($collection)) {
            return collect();
        }

        $crops = collect(app(ConversionRegistry::class)->forConsumer(ConversionRegistry::consumerKey($record, $collection)))
            ->contains(fn ($conversion): bool => LibraryConversion::crops($conversion));

        if (! $crops) {
            return collect();
        }

        return $record->getMedia($collection)
            ->filter(fn (Media $media): bool => $media instanceof AttachedMedia
                && $media->attachment() !== null
                && $media->asset()?->type === AssetType::Image)
            ->values();
    }

    public function chooseFromLibrary(bool|Closure $condition = true): static
    {
        $this->canChooseFromLibrary = $condition;

        return $this;
    }

    public function canChooseFromLibrary(): bool
    {
        return (bool) $this->evaluate($this->canChooseFromLibrary);
    }

    public function getChooseFromLibraryAction(): Action
    {
        return Action::make('chooseFromLibrary')
            ->label('Choose from library')
            ->icon(Heroicon::OutlinedPhoto)
            ->link()
            ->visible(fn (): bool => $this->canChooseFromLibrary() && ! $this->isDisabled())
            ->modalHeading('Media library')
            ->modalWidth(Width::SevenExtraLarge)
            ->modalSubmitActionLabel($this->isMultiple() ? 'Use selected' : 'Use this file')
            ->modalFooterActionsAlignment(Alignment::End)
            ->schema(fn (): array => [
                AssetPicker::make('assets')
                    ->hiddenLabel()
                    ->multiple($this->isMultiple())
                    ->types($this->getLibraryAssetTypes())
                    ->required()
                    ->validationMessages(['required' => 'Choose at least one file.']),
            ])
            ->action(function (array $data): void {
                $this->useAssets(array_map('intval', (array) ($data['assets'] ?? [])));
            });
    }

    /**
     * Put library assets into the field's state; they are attached on save.
     *
     * @param  array<int, int>  $assetIds
     */
    public function useAssets(array $assetIds): void
    {
        $assets = MediaLibrary::newAssetQuery()->with('media')->whereKey($assetIds)->get()->keyBy(fn (Asset $asset) => $asset->getKey());

        $uuids = collect($assetIds)
            ->map(fn (int $id): ?string => $assets->get($id)?->file()?->uuid)
            ->filter()
            ->values();

        if ($uuids->isEmpty()) {
            return;
        }

        $state = $this->isMultiple() ? ($this->getRawState() ?? []) : [];

        foreach ($uuids as $uuid) {
            $state[$uuid] = $uuid;
        }

        $this->rawState($state);
        $this->callAfterStateUpdated();
    }

    /**
     * Asset types the picker offers, from the field's accepted file types.
     *
     * @return array<int, string>
     */
    public function getLibraryAssetTypes(): array
    {
        $accepted = $this->getAcceptedFileTypes() ?? [];

        if ($accepted === []) {
            return [];
        }

        return collect($accepted)
            ->map(fn (string $mime): AssetType => AssetType::fromMimeType(str_replace('*', 'x', $mime)))
            ->unique()
            ->map(fn (AssetType $type): string => $type->value)
            ->values()
            ->all();
    }

    /** Attach assets chosen from the library that the record does not use yet. */
    public function attachChosenAssets(): void
    {
        /** @var Model&InteractsWithMediaLibrary $record */
        $record = $this->getRecord();
        $collection = $this->getCollection() ?? 'default';

        $current = $record->getMedia($collection)->map(fn (Media $media) => strtolower($media->uuid))->all();

        $chosen = collect(array_values($this->getRawState() ?? []))
            ->filter(fn ($value): bool => is_string($value) && ! in_array(strtolower($value), $current, true))
            ->values();

        if ($chosen->isEmpty()) {
            return;
        }

        MediaLibrary::newAssetQuery()
            ->whereHas('media', fn ($query) => $query->whereIn('uuid', $chosen->all()))
            ->get()
            ->each(fn (Asset $asset) => $record->attachLibraryAsset($asset, $collection));

        $record->unsetRelation('libraryAttachments');
    }

    /** Store the field's order on the record's attachments. */
    public function applyLibraryOrder(): void
    {
        /** @var Model&InteractsWithMediaLibrary $record */
        $record = $this->getRecord();
        $record->unsetRelation('libraryAttachments');

        $order = collect(array_values($this->getRawState() ?? []))
            ->filter(fn ($value): bool => is_string($value))
            ->map(fn (string $uuid): string => strtolower($uuid))
            ->flip();

        foreach ($record->getMedia($this->getCollection() ?? 'default') as $media) {
            $attachment = $media instanceof AttachedMedia ? $media->attachment() : null;
            $position = $order->get(strtolower($media->uuid));

            if ($attachment && $position !== null && $attachment->order_column !== $position + 1) {
                $attachment->update(['order_column' => $position + 1]);
            }
        }

        $record->unsetRelation('libraryAttachments');
    }

    /** The record's media with this uuid, or a library asset's (chosen, not yet saved). */
    public function findMedia(string $uuid): ?Media
    {
        $record = $this->getRecord();

        $media = $record?->getRelationValue('media')
            ->first(fn (Media $media): bool => strtolower($media->uuid) === strtolower($uuid));

        if ($media) {
            return $media;
        }

        $asset = MediaLibrary::newAssetQuery()
            ->with('media')
            ->whereHas('media', fn ($query) => $query->where('uuid', $uuid))
            ->first();

        return $asset?->file();
    }
}
