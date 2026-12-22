<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value'])]
class SiteSetting extends Model
{
    public const CHRISTMAS_THEME = 'christmas_theme_enabled';

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    /** The Christmas theme is off site-wide until an admin turns it on. */
    public static function christmasThemeEnabled(): bool
    {
        return (bool) static::get(self::CHRISTMAS_THEME, false);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->where('key', $key)->first();

        return $setting ? $setting->value : $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
