<?php

namespace Ijed\FilamentMediaLibrary\Media;

use Ijed\FilamentMediaLibrary\Conversions\ConversionRegistry;
use Ijed\FilamentMediaLibrary\Conversions\LibraryConversion;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Ijed\FilamentMediaLibrary\Models\Attachment;
use Spatie\MediaLibrary\Conversions\Conversion;
use Spatie\MediaLibrary\MediaCollections\HtmlableMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\ResponsiveImages\RegisteredResponsiveImages;
use Spatie\MediaLibrary\Support\UrlGenerator\UrlGenerator;

/**
 * An asset's media item as seen from one consumer collection.
 *
 * Consumer code keeps using its own conversion names (getUrl('thumb')); they are
 * translated to the asset's hash-named conversions. Deleting it removes the
 * attachment, never the shared file.
 *
 * Cropped sizes follow this use's own focal point when it has one (a variant
 * conversion named after the point), else the asset's. URLs of crops around
 * the asset's focal point carry it as ?focus=x-y, so moving the point gives
 * browsers and CDNs a new URL rather than a stale cached crop.
 */
class AttachedMedia extends Media
{
    protected string $consumerKey = '';

    protected ?Attachment $attachment = null;

    public static function for(Media $media, Asset $asset, Attachment $attachment, string $consumerKey): static
    {
        /** @var static $instance */
        $instance = (new static)->newFromBuilder($media->getAttributes(), $media->getConnectionName());
        $instance->setRelation('model', $asset);
        $instance->consumerKey = $consumerKey;
        $instance->attachment = $attachment;

        // Consumers sort and filter on these, so report the consumer's view.
        // Not persisted: save() only writes attributes changed after this.
        $instance->setAttribute('order_column', $attachment->order_column);
        $instance->setAttribute('collection_name', $attachment->collection);
        $instance->syncOriginalAttributes(['order_column', 'collection_name']);

        return $instance;
    }

    public function getTable(): string
    {
        return (new Media)->getTable();
    }

    public function asset(): ?Asset
    {
        $asset = $this->getRelationValue('model');

        return $asset instanceof Asset ? $asset : null;
    }

    public function attachment(): ?Attachment
    {
        return $this->attachment;
    }

    public function consumerKey(): string
    {
        return $this->consumerKey;
    }

    public function libraryConversionName(string $conversionName): string
    {
        $conversion = $this->libraryConversion($conversionName);

        if (! $conversion) {
            return $conversionName;
        }

        $ownFocus = $this->attachment?->focalPercent();

        return $ownFocus && LibraryConversion::crops($conversion)
            ? LibraryConversion::variantName($conversion->getName(), ...$ownFocus)
            : $conversion->getName();
    }

    public function getUrl(string $conversionName = ''): string
    {
        $url = parent::getUrl($this->libraryConversionName($conversionName));

        return ($focus = $this->assetFocusVersion($conversionName)) === null
            ? $url
            : $url.(str_contains($url, '?') ? '&' : '?').'focus='.$focus;
    }

    /** The consumer conversion as the library registers it, if it has one. */
    protected function libraryConversion(string $conversionName): ?Conversion
    {
        if ($conversionName === '' || $this->consumerKey === '') {
            return null;
        }

        return app(ConversionRegistry::class)->forConsumer($this->consumerKey)[$conversionName] ?? null;
    }

    /**
     * "x-y" when this conversion is a crop around the asset's focal point
     * (not this use's own, whose file name already carries it).
     */
    protected function assetFocusVersion(string $conversionName): ?string
    {
        $conversion = $this->libraryConversion($conversionName);

        if (! $conversion || ! LibraryConversion::crops($conversion) || $this->attachment?->hasFocalPoint()) {
            return null;
        }

        $focus = $this->asset()?->focalPercent();

        return $focus ? implode('-', $focus) : null;
    }

    public function getUrlGenerator(string $conversionName): UrlGenerator
    {
        return parent::getUrlGenerator($this->libraryConversionName($conversionName));
    }

    public function hasGeneratedConversion(string $conversionName): bool
    {
        return parent::hasGeneratedConversion($this->libraryConversionName($conversionName));
    }

    public function responsiveImages(string $conversionName = ''): RegisteredResponsiveImages
    {
        return parent::responsiveImages($this->libraryConversionName($conversionName));
    }

    public function stream(string $conversion = '')
    {
        return parent::stream($this->libraryConversionName($conversion));
    }

    public function img(string $conversionName = '', $extraAttributes = []): HtmlableMedia
    {
        return parent::img($this->libraryConversionName($conversionName), $extraAttributes);
    }

    /** Detach from the consumer; the asset and its file stay in the library. */
    public function delete(): ?bool
    {
        $this->attachment?->delete();

        return true;
    }

    public function forceDelete(): ?bool
    {
        return $this->delete();
    }

    public function save(array $options = []): bool
    {
        // Writes through a consumer view would edit a shared file's record;
        // edit the asset's own media instead.
        $dirty = $this->getDirty();

        if ($dirty === []) {
            return true;
        }

        $saved = $this->asset()?->file()?->forceFill($dirty)->save($options) ?? false;

        if ($saved) {
            $this->syncOriginal();
        }

        return $saved;
    }
}
