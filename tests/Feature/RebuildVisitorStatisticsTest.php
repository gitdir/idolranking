<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RebuildVisitorStatisticsTest extends TestCase
{
    public function test_rebuild_moves_utc_counts_to_kst_and_rejects_missing_logs(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 1)->setTime(12, 0));
        config(['cache.stores.file' => ['driver' => 'array']]);
        DB::statement('CREATE TABLE member_access_logs (visitor_id TEXT, is_bot INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE visitor_daily_stats (stat_date TEXT PRIMARY KEY, page_views INTEGER, unique_visitors INTEGER)');
        DB::statement('CREATE TABLE visitor_daily_uniques (stat_date TEXT, visitor_id TEXT, created_at TEXT, PRIMARY KEY (stat_date, visitor_id))');
        DB::table('member_access_logs')->insert([
            ['visitor_id' => 'a', 'is_bot' => 0, 'created_at' => '2026-11-29 14:59:59'],
            ['visitor_id' => 'a', 'is_bot' => 0, 'created_at' => '2026-11-29 15:00:00'],
            ['visitor_id' => 'b', 'is_bot' => 0, 'created_at' => '2026-11-29 15:00:01'],
            ['visitor_id' => null, 'is_bot' => 1, 'created_at' => '2026-11-29 15:00:02'],
            ['visitor_id' => null, 'is_bot' => 0, 'created_at' => '2026-11-29 15:00:03'],
        ]);
        DB::table('visitor_daily_stats')->insert(['stat_date' => '2026-11-29', 'page_views' => 3, 'unique_visitors' => 2]);
        DB::table('visitor_daily_uniques')->insert([
            ['stat_date' => '2026-11-29', 'visitor_id' => 'a', 'created_at' => '2026-11-29 14:59:59'],
            ['stat_date' => '2026-11-29', 'visitor_id' => 'b', 'created_at' => '2026-11-29 15:00:01'],
        ]);

        $dates = ['start' => '2026-11-29', 'end' => '2026-11-30'];
        $this->artisan('visitors:rebuild', ['start' => '2026-11-29', 'end' => '2026-11-29'])->assertFailed();
        $this->artisan('visitors:rebuild', $dates + ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseHas('visitor_daily_stats', ['stat_date' => '2026-11-29', 'page_views' => 3]);
        $this->artisan('visitors:rebuild', $dates)->assertSuccessful();
        $this->artisan('visitors:rebuild', $dates)->assertSuccessful();
        $this->assertDatabaseHas('visitor_daily_stats', ['stat_date' => '2026-11-29', 'page_views' => 1, 'unique_visitors' => 1]);
        $this->assertDatabaseHas('visitor_daily_stats', ['stat_date' => '2026-11-30', 'page_views' => 2, 'unique_visitors' => 2]);
        $this->assertDatabaseHas('visitor_daily_uniques', ['stat_date' => '2026-11-30', 'visitor_id' => 'a', 'created_at' => '2026-11-29 15:00:00']);
        $this->assertDatabaseCount('member_access_logs', 5);

        DB::table('visitor_daily_stats')->where('stat_date', '2026-11-30')->update(['page_views' => 999]);
        $this->artisan('visitors:rebuild', $dates)->assertFailed();
        $this->assertDatabaseHas('visitor_daily_stats', ['stat_date' => '2026-11-30', 'page_views' => 999]);
        $this->artisan('visitors:rebuild', $dates + ['--allow-incomplete' => true])->assertSuccessful();
        $this->assertDatabaseHas('visitor_daily_stats', ['stat_date' => '2026-11-30', 'page_views' => 2]);
    }
}
