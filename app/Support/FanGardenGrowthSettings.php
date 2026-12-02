<?php

namespace App\Support;

final class FanGardenGrowthSettings
{
    public const DEFAULT_RATE = 100;
    public const DEFAULT_THRESHOLDS = [1 => 100, 2 => 150, 3 => 250, 4 => 400, 5 => 700, 6 => 1000];

    public static function rate(): int
    {
        return (int) (SiteSettings::all()['fan_garden_hearts_per_degree'] ?? self::DEFAULT_RATE);
    }

    public static function thresholds(): array
    {
        $settings = SiteSettings::all();

        $thresholds = [];
        foreach (self::DEFAULT_THRESHOLDS as $stage => $default) {
            $thresholds[$stage] = (int) ($settings['fan_garden_stage_'.$stage.'_degrees'] ?? $default);
        }

        return $thresholds;
    }

    public static function requiredHearts(int $stage): int
    {
        return self::thresholds()[$stage] * self::rate();
    }
}
