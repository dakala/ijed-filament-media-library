<?php

namespace Ijed\FilamentMediaLibrary\Filament\Tables;

use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Ijed\FilamentMediaLibrary\Concerns\InteractsWithMediaLibrary;
use Ijed\FilamentMediaLibrary\MediaLibrary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * SpatieMediaLibraryImageColumn that also eager-loads library media. Reading
 * already works through InteractsWithMediaLibrary; this avoids a query per row.
 */
class MediaLibraryImageColumn extends SpatieMediaLibraryImageColumn
{
    public function applyEagerLoading(Builder|Relation $query): Builder|Relation
    {
        $query = parent::applyEagerLoading($query);

        if ($this->isHidden()) {
            return $query;
        }

        $model = $query->getModel();

        if ($this->hasRelationship($model)) {
            $related = $this->getRelationship($model)?->getRelated();

            return $this->usesLibrary($related)
                ? $query->with("{$this->getRelationshipName($model)}.".MediaLibrary::RELATIONS)
                : $query;
        }

        return $this->usesLibrary($model) ? $query->with(MediaLibrary::RELATIONS) : $query;
    }

    private function usesLibrary(?Model $model): bool
    {
        return $model && in_array(InteractsWithMediaLibrary::class, class_uses_recursive($model), true);
    }
}
