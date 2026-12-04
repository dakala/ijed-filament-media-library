<?php

namespace Ijed\FilamentMediaLibrary\Filament\RichEditor;

use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Ijed\FilamentMediaLibrary\Filament\Forms\AssetPicker;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Support\AssetType;

/**
 * "Insert from library" for Filament's rich editor:
 *
 *     InsertFromLibrary::apply(RichEditor::make('content'));
 *
 * The button is added to the editor's toolbar; a form that then sets its own
 * ->toolbarButtons([...]) lists InsertFromLibrary::NAME itself.
 *
 * The model's rich content attribute should use MediaLibraryFileAttachmentProvider,
 * so inserted images are attached to the record when it is saved.
 */
class InsertFromLibrary
{
    public const NAME = 'insertFromLibrary';

    public static function apply(RichEditor $editor): RichEditor
    {
        return $editor
            ->tools([static::tool()])
            ->registerActions([static::action()])
            ->enableToolbarButtons([static::NAME]);
    }

    public static function tool(): RichEditorTool
    {
        return RichEditorTool::make(static::NAME)
            ->label('Insert from library')
            ->icon(Heroicon::OutlinedPhoto)
            ->action();
    }

    public static function action(): Action
    {
        return Action::make(static::NAME)
            ->label('Insert from library')
            ->modalHeading('Media library')
            ->modalWidth(Width::SevenExtraLarge)
            ->modalSubmitActionLabel('Insert')
            ->modalFooterActionsAlignment(Alignment::End)
            ->schema([
                AssetPicker::make('assets')
                    ->hiddenLabel()
                    ->multiple()
                    ->types([AssetType::Image])
                    ->required()
                    ->validationMessages(['required' => 'Choose at least one image.']),
            ])
            ->action(function (array $arguments, array $data, RichEditor $component): void {
                $ids = array_map('intval', (array) ($data['assets'] ?? []));
                $assets = MediaLibrary::newAssetQuery()->with('media')->whereKey($ids)->get()->keyBy(fn (Asset $asset) => $asset->getKey());

                $images = collect($ids)
                    ->map(fn (int $id): ?Asset => $assets->get($id))
                    ->filter(fn (?Asset $asset): bool => (bool) $asset?->file())
                    ->map(fn (Asset $asset): array => [
                        'type' => 'image',
                        'attrs' => [
                            'id' => $asset->file()->uuid,
                            // What the editor shows; pages resolve the image by id.
                            'src' => $asset->previewUrl() ?? $asset->url(),
                            'alt' => $asset->alt,
                        ],
                    ])
                    ->values()
                    ->all();

                if ($images === []) {
                    return;
                }

                $component->runCommands(
                    [EditorCommand::make('insertContent', arguments: [$images])],
                    editorSelection: $arguments['editorSelection'] ?? null,
                );
            });
    }
}
