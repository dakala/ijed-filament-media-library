<?php

namespace Ijed\FilamentMediaLibrary\Filament\Forms;

use Closure;
use Filament\Forms\Components\Field;
use Filament\Support\Components\Attributes\Exposed;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Support\AssetType;
use Livewire\Attributes\Renderless;

/**
 * A browsable grid of library assets. State is the list of selected asset ids.
 */
class AssetPicker extends Field
{
    protected string $view = 'filament-media-library::forms.asset-picker';

    protected bool|Closure $isMultiple = false;

    /** @var array<int, string>|Closure|null */
    protected array|Closure|null $types = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->default([]);
    }

    public function multiple(bool|Closure $condition = true): static
    {
        $this->isMultiple = $condition;

        return $this;
    }

    public function isMultiple(): bool
    {
        return (bool) $this->evaluate($this->isMultiple);
    }

    /**
     * @param  array<int, AssetType|string>|Closure|null  $types
     */
    public function types(array|Closure|null $types): static
    {
        $this->types = $types;

        return $this;
    }

    /** @return array<int, string> */
    public function getTypes(): array
    {
        return collect($this->evaluate($this->types) ?? [])
            ->map(fn (AssetType|string $type): string => $type instanceof AssetType ? $type->value : $type)
            ->values()
            ->all();
    }

    /** @return array<string, string> */
    public function getTagOptions(): array
    {
        return MediaLibrary::assetModel()::tagOptions();
    }

    /** @return array<string, string> */
    public function getTypeOptions(): array
    {
        $types = $this->getTypes();

        return collect(AssetType::cases())
            ->filter(fn (AssetType $type): bool => $types === [] || in_array($type->value, $types, true))
            ->mapWithKeys(fn (AssetType $type): array => [$type->value => $type->label()])
            ->all();
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, hasMore: bool}
     */
    #[Exposed]
    #[Renderless]
    public function getLibraryPage(string $search = '', ?string $type = null, int $page = 1, ?string $tag = null): array
    {
        $allowed = $this->getTypes();
        $perPage = (int) config('filament-media-library.filament.per_page', 48);

        $paginator = MediaLibrary::newAssetQuery()
            ->with('media')
            ->search($search)
            ->when($allowed !== [], fn ($query) => $query->whereIn('type', $allowed))
            ->when(filled($type), fn ($query) => $query->ofType($type))
            ->withTag($tag)
            ->latest('id')
            ->simplePaginate($perPage, page: max(1, $page));

        return [
            'items' => collect($paginator->items())
                ->map(fn (Asset $asset): array => static::presentAsset($asset))
                ->all(),
            'hasMore' => $paginator->hasMorePages(),
        ];
    }

    /** @return array<string, mixed> */
    public static function presentAsset(Asset $asset): array
    {
        return [
            'id' => $asset->getKey(),
            'name' => $asset->name,
            'type' => $asset->type->value,
            'typeLabel' => $asset->type->label(),
            'preview' => $asset->previewUrl(),
            'position' => $asset->objectPosition(),
            'meta' => collect([
                $asset->width && $asset->height ? "{$asset->width}×{$asset->height}" : null,
                $asset->humanSize(),
            ])->filter()->implode(' · '),
        ];
    }
}
