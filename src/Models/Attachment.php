<?php

namespace Ijed\FilamentMediaLibrary\Models;

use Ijed\FilamentMediaLibrary\Conversions\ConversionRegistry;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * One use of a library asset: asset X is in collection C of model M.
 *
 * A use may have its own focal point: its cropped sizes are then cut around
 * that point instead of the asset's (see Asset::syncCropVariants()).
 *
 * @property int $id
 * @property int $asset_id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property string $collection
 * @property int $order_column
 * @property ?float $focal_x percent of the width
 * @property ?float $focal_y percent of the height
 */
class Attachment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'order_column' => 'integer',
            'focal_x' => 'float',
            'focal_y' => 'float',
        ];
    }

    public function getTable(): string
    {
        return MediaLibrary::attachmentsTable();
    }

    protected static function booted(): void
    {
        // A removed use may have been the last to ask for its crop.
        static::deleted(function (Attachment $attachment): void {
            if ($attachment->hasFocalPoint()) {
                $attachment->asset?->syncCropVariants();
            }
        });
    }

    /**
     * Reading through an attachment ignores the asset's global scopes (e.g.
     * tenancy): access follows the consumer, and attachLibraryAsset() only
     * links assets the consumer may share.
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(MediaLibrary::assetModel(), 'asset_id')->withoutGlobalScopes();
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function consumerKey(): string
    {
        return ConversionRegistry::consumerKey($this->attachable_type, $this->collection);
    }

    public function hasFocalPoint(): bool
    {
        return $this->focal_x !== null && $this->focal_y !== null;
    }

    /** @return array{0: int, 1: int}|null this use's focal point, in whole percent */
    public function focalPercent(): ?array
    {
        return $this->hasFocalPoint() ? Asset::wholePercent($this->focal_x, $this->focal_y) : null;
    }

    /**
     * Give this use its own focal point, or null for the asset's. Its cropped
     * sizes are generated (and crops nothing uses any more removed) straight away.
     */
    public function setFocalPoint(?float $x, ?float $y): void
    {
        [$x, $y] = $x === null || $y === null ? [null, null] : [$x, $y];

        $this->forceFill(['focal_x' => $x, 'focal_y' => $y]);

        if (! $this->isDirty(['focal_x', 'focal_y'])) {
            return;
        }

        $this->save();
        $this->asset?->syncCropVariants();
    }

    /**
     * Delete the attachments a query matches, then let the assets whose
     * per-use crops they held drop the crops no use needs any more. Query
     * deletes skip model events, so use this instead of ->delete().
     */
    public static function deleteMatching(Builder|Relation $query): void
    {
        $assetIds = (clone $query)->whereNotNull('focal_x')->whereNotNull('focal_y')->pluck('asset_id')->unique()->all();

        $query->delete();

        if ($assetIds === []) {
            return;
        }

        $model = MediaLibrary::assetModel();
        $model::query()->withoutGlobalScopes()->whereKey($assetIds)->get()->each->syncCropVariants();
    }
}
