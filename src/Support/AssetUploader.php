<?php

namespace Ijed\FilamentMediaLibrary\Support;

use Ijed\FilamentMediaLibrary\MediaLibrary;
use Ijed\FilamentMediaLibrary\Models\Asset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Stores a file directly in the library (bulk upload, the media admin).
 */
class AssetUploader
{
    /**
     * @param  array<string, mixed>  $attributes  extra asset attributes (alt, caption, ...)
     */
    public function store(UploadedFile|string $file, ?string $name = null, array $attributes = [], ?Model $consumer = null): Asset
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $originalName = $file instanceof UploadedFile ? $file->getClientOriginalName() : basename($path);
        $mimeType = $file instanceof UploadedFile ? ($file->getMimeType() ?: $file->getClientMimeType()) : (mime_content_type($path) ?: null);
        $type = AssetType::fromMimeType($mimeType);
        $checksum = hash_file('sha256', $path) ?: null;
        $size = $type === AssetType::Image ? @getimagesize($path) : false;

        return DB::transaction(function () use ($file, $name, $attributes, $consumer, $originalName, $mimeType, $type, $checksum, $size): Asset {
            $assetClass = MediaLibrary::assetModel();

            /** @var Asset $asset */
            $asset = new $assetClass;
            $asset->fill([
                'name' => $name ?: pathinfo($originalName, PATHINFO_FILENAME),
                'type' => $type,
                'mime_type' => $mimeType,
                'size' => (int) ($file instanceof UploadedFile ? $file->getSize() : filesize($file)),
                'width' => $size ? $size[0] : null,
                'height' => $size ? $size[1] : null,
                'checksum' => $checksum,
                'consumers' => [],
                'uploaded_by' => auth()->id(),
                ...$attributes,
            ]);

            if ($consumer) {
                $asset->fillFromConsumer($consumer);
            }

            $asset->save();

            $adder = $file instanceof UploadedFile
                ? $asset->addMedia($file)
                : $asset->copyMedia($file);

            $adder
                ->usingName($asset->name)
                ->usingFileName($this->safeFileName($originalName))
                ->withResponsiveImagesIf($type === AssetType::Image && config('filament-media-library.responsive_images', true))
                ->toMediaCollection(MediaLibrary::ASSET_COLLECTION, MediaLibrary::disk());

            return $asset->refresh();
        });
    }

    /**
     * Swap an asset's file. Everything that uses the asset shows the new file;
     * the conversions its consumers need are generated for it.
     */
    public function replace(Asset $asset, UploadedFile $file): Asset
    {
        $mimeType = $file->getMimeType() ?: $file->getClientMimeType();
        $type = AssetType::fromMimeType($mimeType);
        $size = $type === AssetType::Image ? @getimagesize($file->getRealPath()) : false;

        $asset->fill([
            'type' => $type,
            'mime_type' => $mimeType,
            'size' => (int) $file->getSize(),
            'width' => $size ? $size[0] : null,
            'height' => $size ? $size[1] : null,
            'checksum' => hash_file('sha256', $file->getRealPath()) ?: null,
        ])->save();

        // Single-file collection: Spatie removes the previous file and its conversions.
        $asset->addMedia($file)
            ->usingName($asset->name)
            ->usingFileName($this->safeFileName($file->getClientOriginalName()))
            ->withResponsiveImagesIf($type === AssetType::Image && config('filament-media-library.responsive_images', true))
            ->toMediaCollection(MediaLibrary::ASSET_COLLECTION, MediaLibrary::disk());

        return $asset->refresh();
    }

    /**
     * Reuse an identical asset the consumer may share, or store a new one.
     */
    public function storeOrReuse(UploadedFile|string $file, ?Model $consumer = null, ?string $name = null): Asset
    {
        if (config('filament-media-library.deduplicate_uploads', true)) {
            $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
            $checksum = hash_file('sha256', $path);
            $query = MediaLibrary::newAssetQuery()->where('checksum', $checksum);

            if ($consumer) {
                $query->sharedWith($consumer);
            }

            $existing = $query->first();

            if ($existing?->file()) {
                return $existing;
            }
        }

        return $this->store($file, $name, consumer: $consumer);
    }

    protected function safeFileName(string $name): string
    {
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $base = str(pathinfo($name, PATHINFO_FILENAME))->slug()->limit(120, '')->value() ?: 'file';

        return $extension !== '' ? $base.'.'.strtolower($extension) : $base;
    }
}
