<?php

namespace Tests\Unit;

use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class BusinessTimeTest extends TestCase
{
    public function test_day_and_month_boundaries_are_kst_midnight_in_utc(): void
    {
        $date = CarbonImmutable::parse('2026-11-30 23:59:59', BusinessTime::ZONE);
        [$dayStart, $nextDay] = BusinessTime::day($date);
        [$monthStart, $nextMonth] = BusinessTime::month($date);

        $this->assertSame('2026-11-29 15:00:00', $dayStart->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-30 15:00:00', $nextDay->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-31 15:00:00', $monthStart->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-30 15:00:00', $nextMonth->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-01', $date->addSecond()->toDateString());
        $this->assertSame($nextDay->toDateTimeString(), BusinessTime::day($date->addSecond())[0]->toDateTimeString());
        $this->assertSame($nextMonth->toDateTimeString(), BusinessTime::month($date->addSecond())[0]->toDateTimeString());
    }
}
