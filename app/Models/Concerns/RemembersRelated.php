<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lets a model's relations to Remembered tables use the remembered rows. */
trait RemembersRelated
{
    protected function newBelongsTo(Builder $query, Model $child, $foreignKey, $ownerKey, $relation): BelongsTo
    {
        return method_exists($query->getModel(), 'remembered')
            ? new BelongsToRemembered($query, $child, $foreignKey, $ownerKey, $relation)
            : parent::newBelongsTo($query, $child, $foreignKey, $ownerKey, $relation);
    }
}
