<?php

namespace Workbench\App\Models;

use Ijed\FilamentMediaLibrary\Models\Asset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A tenant-scoped asset, as the README describes: assets belong to the team
 * of the model they were created for and are only shared within it.
 *
 * @property ?int $team_id
 */
class TeamAsset extends Asset
{
    public function scopeSharedWith(Builder $query, Model $consumer): Builder
    {
        return $query->where($this->qualifyColumn('team_id'), $consumer->getAttribute('team_id'));
    }

    public function fillFromConsumer(Model $consumer): void
    {
        $this->team_id = $consumer->getAttribute('team_id');
    }
}
