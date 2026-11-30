<?php

namespace App\Console\Commands;

use App\Support\VisitorStatistics;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RebuildVisitorStatistics extends Command
{
    protected $signature = 'visitors:rebuild {start : First KST date (YYYY-MM-DD)} {end : Last KST date (YYYY-MM-DD)}
        {--dry-run : Only report the proposed counts}
        {--allow-incomplete : Explicitly authorize replacing counts with incomplete access logs}';

    protected $description = 'Rebuild completed KST visitor statistics from eligible access logs';

    public function handle(): int
    {
        $start = $this->date($this->argument('start'));
        $end = $this->date($this->argument('end'));
        $now = CarbonImmutable::now(VisitorStatistics::TIMEZONE);
        if ($start === null || $end === null || $start > $end || $end >= $now->startOfDay()) {
            $this->error('Choose an ordered range of completed KST dates.');
            return self::FAILURE;
        }
        foreach (['visitor_daily_stats', 'visitor_daily_uniques', 'member_access_logs'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->error("Required table missing: {$table}.");
                return self::FAILURE;
            }
        }

        if ($this->option('dry-run')) {
            return DB::transaction(fn () => $this->rebuild($start, $end, $now, false));
        }

        $result = Cache::store('file')->lock('visitor-statistics-rebuild', 3600)
            ->get(fn () => DB::transaction(fn () => $this->rebuild($start, $end, $now, true)));
        if ($result === false) {
            $this->error('A visitor statistics rebuild is already running.');
            return self::FAILURE;
        }
        return $result;
    }

    private function rebuild(CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $now, bool $write): int
    {
        $previous = $start->subDay();
        $from = $start->utc();
        $until = $end->addDay()->utc();
        $spillIn = DB::table('visitor_daily_uniques')->where('stat_date', $previous->toDateString())
            ->where('created_at', '>=', $from)->exists();
        $spillOut = DB::table('visitor_daily_uniques')->where('stat_date', $end->toDateString())
            ->where('created_at', '>=', $until)->exists();

        $warnings = [];
        if ($previous->utc() < $now->utc()->subDays((int) config('tracking.access_log_retention_days'))) {
            $warnings[] = 'Part of the verification range is older than the access log retention window.';
        }

        $rows = [];
        $foundEvidence = false;
        for ($day = $previous; $day <= $end; $day = $day->addDay()) {
            $key = $day->toDateString();
            $stored = DB::table('visitor_daily_stats')->where('stat_date', $key);
            if ($write) {
                $stored->lockForUpdate();
            }
            $stat = $stored->first();
            $beforePv = (int) ($stat->page_views ?? 0);
            $beforeUv = DB::table('visitor_daily_uniques')->where('stat_date', $key)->count();
            $source = $this->eligibleLogs($day->utc(), $day->addDay()->utc());
            $pv = (clone $source)->count();
            $uv = (clone $source)->distinct()->count('visitor_id');
            $foundEvidence = $foundEvidence || $beforePv > 0 || $pv > 0;
            if (! $this->reconciles($day, $beforePv, $beforeUv)) {
                $warnings[] = "{$key}: access logs do not reconcile with the stored PV and visitor IDs.";
            }
            if ($day >= $start) {
                $rows[] = [$key, $beforeUv, $beforePv, $uv, $pv];
            }
        }
        $this->table(['KST date', 'UV before', 'PV before', 'UV after', 'PV after'], $rows);

        if ($spillIn || $spillOut) {
            $this->error('Include adjacent dates with shifted UV rows: '
                .implode(', ', array_filter([$spillIn ? $previous->toDateString() : null, $spillOut ? $end->addDay()->toDateString() : null])).'.');
            return self::FAILURE;
        }
        if (! $foundEvidence) {
            $warnings[] = 'No eligible traffic was found in logs or stored totals for the verification range.';
        }
        foreach ($warnings as $warning) {
            $this->warn($warning);
        }
        if ($warnings !== [] && ! $this->option('allow-incomplete')) {
            $this->error('Incomplete or unverifiable source logs. No changes were made.');
            return self::FAILURE;
        }
        if (! $write) {
            $this->info('Dry run. No changes were made.');
            return self::SUCCESS;
        }

        foreach ($rows as [$key, , , $uv, $pv]) {
            [$from, $until] = VisitorStatistics::utcRange($key, $key);
            DB::table('visitor_daily_uniques')->where('stat_date', $key)->delete();
            $inserted = DB::table('visitor_daily_uniques')->insertUsing(
                ['stat_date', 'visitor_id', 'created_at'],
                $this->eligibleLogs($from, $until)->selectRaw('? AS stat_date, visitor_id, MIN(created_at)', [$key])
                    ->groupBy('visitor_id'),
            );
            if ($inserted !== $uv) {
                throw new \RuntimeException("Source UV changed during rebuild for {$key}; changes rolled back.");
            }
            DB::table('visitor_daily_stats')->updateOrInsert(
                ['stat_date' => $key],
                ['page_views' => $pv, 'unique_visitors' => $uv],
            );
        }
        $this->info('Rebuilt visitor statistics. Access logs were preserved.');
        return self::SUCCESS;
    }

    private function reconciles(CarbonImmutable $day, int $pv, int $uv): bool
    {
        $kstStart = $day->utc();
        $kstEnd = $day->addDay()->utc();
        $utcStart = CarbonImmutable::parse($day->toDateString(), 'UTC');

        // A rollout day can start on the old UTC boundary and end on the new KST boundary.
        foreach ([[$kstStart, $kstEnd], [$utcStart, $utcStart->addDay()], [$utcStart, $kstEnd]] as [$from, $until]) {
            $logs = $this->eligibleLogs($from, $until);
            if ((clone $logs)->count() === $pv && (clone $logs)->distinct()->count('visitor_id') === $uv
                && ! DB::table('visitor_daily_uniques')->where('stat_date', $day->toDateString())
                    ->whereNotIn('visitor_id', $logs->select('visitor_id'))->exists()) {
                return true;
            }
        }
        return false;
    }

    private function eligibleLogs(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return DB::table('member_access_logs')->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->whereNotNull('visitor_id')->where('is_bot', 0);
    }

    private function date(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return CarbonImmutable::parse($value, VisitorStatistics::TIMEZONE)->startOfDay();
    }
}
