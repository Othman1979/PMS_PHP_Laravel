<?php

namespace App\Support;

use Closure;

final class RowLinks
{
    /**
     * The route's address with the id filled in; route() itself is too slow for every row of a long table.
     *
     * @param  string|null  $query  name of the query parameter that carries the id, when the route has none in its path
     * @return Closure(int): string
     */
    public static function to(string $name, ?string $query = null): Closure
    {
        $address = route($name, $query === null ? '__ID__' : [$query => '__ID__']);

        return fn (int $id): string => str_replace('__ID__', (string) $id, $address);
    }
}
