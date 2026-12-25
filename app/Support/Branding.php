<?php

namespace App\Support;

use App\Models\Setting;

class Branding
{
    public static function name(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $other = $locale === 'ar' ? 'en' : 'ar';

        return self::value("name_{$locale}") ?? self::value("name_{$other}") ?? __('AppName', [], $locale);
    }

    public static function fullName(): string
    {
        $ar = static::name('ar');
        $en = static::name('en');

        return $ar === $en ? $ar : (app()->getLocale() === 'ar' ? $ar.' — '.$en : $en.' — '.$ar);
    }

    public static function logoUrl(): ?string
    {
        return self::value('logo');
    }

    public static function logoPath(): ?string
    {
        $url = static::logoUrl();
        if ($url === null || ! str_starts_with($url, '/')) {
            return null;
        }
        $path = public_path(ltrim($url, '/'));

        return is_file($path) ? $path : null;
    }

    public static function address(): ?string
    {
        return self::value('address');
    }

    public static function phone(): ?string
    {
        return self::value('phone');
    }

    public static function contactLine(): ?string
    {
        return implode(' · ', array_filter([static::address(), static::phone()])) ?: null;
    }

    private static function value(string $key): ?string
    {
        $value = Setting::get("company_{$key}") ?: config("cmms.company.{$key}");

        return filled($value) ? $value : null;
    }
}
