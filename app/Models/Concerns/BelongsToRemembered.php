<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Takes the related row from the remembered ones; only a row that is not among them is read from the database. */
final class BelongsToRemembered extends BelongsTo
{
    /** @var list<int> */
    private array $wanted = [];

    public function getResults(): ?Model
    {
        $key = $this->getForeignKeyFrom($this->child);

        return ($key === null ? null : $this->related::remembered()->find($key)) ?? parent::getResults();
    }

    public function addEagerConstraints(array $models): void
    {
        $this->wanted = $this->getEagerModelKeys($models);
        parent::addEagerConstraints($models);
    }

    public function getEager(): Collection
    {
        $rows = $this->related::remembered()->only($this->wanted);

        return $rows->count() === count($this->wanted) ? $rows : parent::getEager();
    }
}
