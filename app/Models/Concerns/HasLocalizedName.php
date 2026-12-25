<?php

namespace App\Models\Concerns;

trait HasLocalizedName
{
    public static function nameColumn(): string
    {
        return app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';
    }

    public function getLocalizedNameAttribute(): string
    {
        return $this->{static::nameColumn()};
    }
}
