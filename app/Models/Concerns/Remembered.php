<?php

namespace App\Models\Concerns;

use App\Http\Middleware\SetLocale;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use stdClass;

/** For small tables that nearly every page reads and hardly anyone changes. */
trait Remembered
{
    protected static function bootRemembered(): void
    {
        $forget = fn () => DB::afterCommit(function () {
            foreach (SetLocale::LOCALES as $locale) {
                app()->forgetInstance($key = self::rememberedKey($locale));
                Cache::memo()->forget($key);
            }
        });
        static::saved($forget);
        static::deleted($forget);
    }

    /** @return Collection<int, static> all rows in their usual order; a change made outside the app shows after ten minutes */
    public static function remembered(): Collection
    {
        $key = self::rememberedKey(app()->getLocale());
        app()->scopedIf($key, fn () => static::hydrate(Cache::memo()->remember(
            $key,
            now()->addMinutes(10),
            fn (): array => static::query()->ordered()->toBase()->get()->map(fn (stdClass $row) => (array) $row)->all(),
        )));

        return app($key);
    }

    /** @return Collection<int, static> the active rows, and the one already chosen even when it is not active any more */
    public static function choices(?int $chosen = null): Collection
    {
        return static::remembered()->filter(fn (self $row) => $row->is_active || $row->getKey() === $chosen);
    }

    private static function rememberedKey(string $locale): string
    {
        return 'rows.'.(new static)->getTable().'.'.$locale;
    }
}
