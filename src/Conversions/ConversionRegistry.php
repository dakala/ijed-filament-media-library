<?php

namespace Ijed\FilamentMediaLibrary\Conversions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\Conversions\Conversion;
use Spatie\MediaLibrary\HasMedia;

/**
 * Maps the conversions a consumer model defines for one of its collections
 * onto hash-named conversions registered on the library asset.
 *
 * A consumer key is "{morph class}@{collection}", e.g. "App\Models\Squad@team_photo".
 */
class ConversionRegistry
{
    /** @var array<string, array<string, Conversion>> consumer key => [consumer name => library conversion] */
    private array $consumerConversions = [];

    private ?Conversion $preview = null;

    public static function consumerKey(Model|string $consumer, string $collection): string
    {
        $type = $consumer instanceof Model ? $consumer->getMorphClass() : $consumer;

        return $type.'@'.$collection;
    }

    /**
     * @return array<string, Conversion> consumer conversion name => library conversion
     */
    public function forConsumer(string $consumerKey): array
    {
        if (isset($this->consumerConversions[$consumerKey])) {
            return $this->consumerConversions[$consumerKey];
        }

        [$type, $collection] = explode('@', $consumerKey, 2) + [1 => 'default'];
        $class = Relation::getMorphedModel($type) ?? $type;

        $conversions = [];

        if (class_exists($class) && is_a($class, HasMedia::class, true)) {
            /** @var HasMedia&Model $model */
            $model = new $class;
            $model->mediaConversions = [];
            $model->registerAllMediaConversions();

            foreach ($model->mediaConversions as $conversion) {
                if (! $conversion->shouldBePerformedOn($collection)) {
                    continue;
                }

                $conversions[$conversion->getName()] = LibraryConversion::renamed(
                    $conversion,
                    LibraryConversion::hashedName($conversion),
                );
            }
        }

        return $this->consumerConversions[$consumerKey] = $conversions;
    }

    /** @return array<string, string> consumer conversion name => library conversion name */
    public function nameMap(string $consumerKey): array
    {
        return array_map(fn (Conversion $conversion): string => $conversion->getName(), $this->forConsumer($consumerKey));
    }

    /** The conversion the admin grid and picker use. */
    public function preview(): Conversion
    {
        if ($this->preview) {
            return $this->preview;
        }

        // Contain, not crop: the admin shows the whole image, letterboxed.
        $conversion = Conversion::create('preview')
            ->fit(Fit::Contain, (int) config('filament-media-library.preview.width', 400), (int) config('filament-media-library.preview.height', 400))
            ->nonQueued();

        return $this->preview = LibraryConversion::renamed($conversion, LibraryConversion::hashedName($conversion));
    }

    /**
     * Every conversion an asset used by the given consumers registers.
     *
     * @param  array<int, string>  $consumerKeys
     * @return array<int, Conversion>
     */
    public function forConsumers(array $consumerKeys): array
    {
        $conversions = [$this->preview()->getName() => $this->preview()];

        foreach ($consumerKeys as $key) {
            foreach ($this->forConsumer($key) as $conversion) {
                $conversions[$conversion->getName()] ??= $conversion;
            }
        }

        return array_values($conversions);
    }

    public function flush(): void
    {
        $this->consumerConversions = [];
        $this->preview = null;
    }
}
