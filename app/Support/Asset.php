<?php

namespace App\Support;

class Asset
{
    public static function url(string $path): string
    {
        return asset($path).'?v='.(@filemtime(public_path($path)) ?: 0);
    }
}
