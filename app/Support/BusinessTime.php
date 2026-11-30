<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class BusinessTime
{
    public const ZONE = 'Asia/Seoul';

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::ZONE);
    }

    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /** @return array{CarbonImmutable, CarbonImmutable} Half-open UTC interval. */
    public static function day(?CarbonInterface $date = null): array
    {
        $start = ($date ? CarbonImmutable::instance($date)->setTimezone(self::ZONE) : self::now())->startOfDay();

        return [$start->setTimezone('UTC'), $start->addDay()->setTimezone('UTC')];
    }

    /** @return array{CarbonImmutable, CarbonImmutable} Half-open UTC interval. */
    public static function month(?CarbonInterface $date = null): array
    {
        $start = ($date ? CarbonImmutable::instance($date)->setTimezone(self::ZONE) : self::now())->startOfMonth();

        return [$start->setTimezone('UTC'), $start->addMonth()->setTimezone('UTC')];
    }

    public static function display(?string $utcTimestamp, string $format = 'Y-m-d H:i'): ?string
    {
        return $utcTimestamp === null ? null : CarbonImmutable::parse($utcTimestamp, 'UTC')->setTimezone(self::ZONE)->format($format);
    }
}
