<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VisitorStatistics
{
    public const TIMEZONE = BusinessTime::ZONE;

    public static function dateKey(CarbonImmutable $utcTime): string
    {
        return $utcTime->setTimezone(self::TIMEZONE)->toDateString();
    }

    /** @return array{CarbonImmutable, CarbonImmutable} Inclusive KST dates as a half-open UTC interval. */
    public static function utcRange(string $startDate, string $endDate): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $startDate, self::TIMEZONE)->startOfDay();
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $endDate, self::TIMEZONE)->addDay()->startOfDay();

        return [$start->setTimezone('UTC'), $end->setTimezone('UTC')];
    }

    public static function daily(string $startDate, string $endDate): array
    {
        $pageViews = Schema::hasTable('visitor_daily_stats')
            ? DB::table('visitor_daily_stats')->whereBetween('stat_date', [$startDate, $endDate])->pluck('page_views', 'stat_date')
            : collect();
        $uniqueVisitors = Schema::hasTable('visitor_daily_uniques')
            ? DB::table('visitor_daily_uniques')->whereBetween('stat_date', [$startDate, $endDate])
                ->selectRaw('stat_date, COUNT(*) AS unique_visitors')->groupBy('stat_date')->pluck('unique_visitors', 'stat_date')
            : collect();

        $daily = [];
        for ($date = CarbonImmutable::parse($startDate, self::TIMEZONE); $date->toDateString() <= $endDate; $date = $date->addDay()) {
            $key = $date->toDateString();
            $daily[] = ['date' => $key, 'pv' => (int) ($pageViews[$key] ?? 0), 'uv' => (int) ($uniqueVisitors[$key] ?? 0)];
        }

        return $daily;
    }

    public static function periodUniqueVisitors(string $startDate, string $endDate): int
    {
        return Schema::hasTable('visitor_daily_uniques')
            ? DB::table('visitor_daily_uniques')->whereBetween('stat_date', [$startDate, $endDate])->distinct()->count('visitor_id')
            : 0;
    }
}
