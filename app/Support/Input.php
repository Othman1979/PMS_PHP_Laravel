<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Throwable;

class Input
{
    public static function text(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    public static function id(Request $request, string $key): ?int
    {
        return (int) self::text($request, $key) ?: null;
    }

    public static function date(Request $request, string $key): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', self::text($request, $key))->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }
}
