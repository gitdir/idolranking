<?php

namespace App\Support;

final class FanGardenCapacity
{
    public const PLACED_KEY = 'fan_garden_max_placed_items';
    public const INVENTORY_KEY = 'fan_garden_max_inventory_items';
    public const DEFAULT_PLACED = 50;
    public const DEFAULT_INVENTORY = 100;

    public static function placed(): int
    {
        return self::value(self::PLACED_KEY, self::DEFAULT_PLACED);
    }

    public static function inventory(): int
    {
        return self::value(self::INVENTORY_KEY, self::DEFAULT_INVENTORY);
    }

    private static function value(string $key, int $default): int
    {
        $value = SiteSettings::all()[$key] ?? null;

        return is_string($value) && ctype_digit($value) && (int) $value > 0 ? (int) $value : $default;
    }
}
