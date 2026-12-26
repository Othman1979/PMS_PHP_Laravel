<?php

namespace App\Models\Concerns;

use App\Services\LiveLists;
use Illuminate\Support\Facades\DB;

/** For tables whose pages update by themselves, see LiveLists. */
trait AnnouncesChanges
{
    protected static function bootAnnouncesChanges(): void
    {
        $announce = fn (self $row) => static::announceChanges([$row->id]);
        static::created($announce);
        static::updated($announce);
        static::deleted(fn (self $row) => DB::afterCommit(fn () => app(LiveLists::class)->addDeleted($row->getTable(), $row->id)));
    }

    /** @param  array<int>  $ids  rows changed by a query, which the model does not notice */
    public static function announceChanges(array $ids): void
    {
        DB::afterCommit(fn () => app(LiveLists::class)->add((new static)->getTable(), $ids));
    }
}
