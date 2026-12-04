<?php

namespace Ijed\FilamentMediaLibrary\Filament\Forms;

use Closure;
use Filament\Forms\Components\Field;
use Illuminate\Support\Str;

/**
 * Click an image to set the point cropped sizes keep in view. Writes the
 * sibling focal_x and focal_y fields (percentages; empty means the default
 * point, the centre unless defaultPoint() says otherwise).
 */
class FocalPointPicker extends Field
{
    protected string $view = 'filament-media-library::forms.focal-point-picker';

    protected string|Closure|null $imageUrl = null;

    /** @var array{0: float|int, 1: float|int}|Closure|null */
    protected array|Closure|null $defaultPoint = null;

    protected string|Closure $resetLabel = 'Reset to centre';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dehydrated(false);
    }

    public function image(string|Closure|null $url): static
    {
        $this->imageUrl = $url;

        return $this;
    }

    public function getImageUrl(): ?string
    {
        return $this->evaluate($this->imageUrl);
    }

    /**
     * Where the marker sits while no point is set (percent of width and
     * height): the centre, or e.g. the asset's point that a use follows.
     *
     * @param  array{0: float|int, 1: float|int}|Closure|null  $point
     */
    public function defaultPoint(array|Closure|null $point): static
    {
        $this->defaultPoint = $point;

        return $this;
    }

    /** @return array{0: float|int, 1: float|int} */
    public function getDefaultPoint(): array
    {
        return $this->evaluate($this->defaultPoint) ?? [50, 50];
    }

    public function resetLabel(string|Closure $label): static
    {
        $this->resetLabel = $label;

        return $this;
    }

    public function getResetLabel(): string
    {
        return $this->evaluate($this->resetLabel);
    }

    public function getSiblingStatePath(string $name): string
    {
        return Str::beforeLast($this->getStatePath(), '.').'.'.$name;
    }
}
