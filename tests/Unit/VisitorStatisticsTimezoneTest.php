<?php

namespace Tests\Unit;

use App\Support\VisitorStatistics;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class VisitorStatisticsTimezoneTest extends TestCase
{
    public function test_kst_midnight_changes_daily_key_and_utc_query_boundary(): void
    {
        $before = CarbonImmutable::parse('2026-11-29 14:59:59', 'UTC');
        $after = $before->addSecond();

        $this->assertSame('2026-11-29', VisitorStatistics::dateKey($before));
        $this->assertSame('2026-11-30', VisitorStatistics::dateKey($after));

        [$start, $end] = VisitorStatistics::utcRange('2026-11-30', '2026-11-30');
        $this->assertSame('2026-11-29 15:00:00', $start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-30 15:00:00', $end->format('Y-m-d H:i:s'));
        $this->assertTrue($before->lessThan($start));
        $this->assertTrue($after->greaterThanOrEqualTo($start));
    }
}
