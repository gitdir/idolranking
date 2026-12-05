<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AttendanceMission
{
    public const DAYS = 20;
    // 기존 보너스 설정 키는 10일차 총액에 재사용하고, 보너스 이력 사유는 과거 기록 조회에만 사용한다.
    public const BONUS = 'attendance_mission_bonus';
    public const LATE_RANGE = 'attendance_days_11_19';
    public const FINAL_DAY = 'attendance_day_20';
    public const REWARD_ACTIONS = ['daily_attendance', self::BONUS, self::LATE_RANGE, self::FINAL_DAY];

    public static function rewardAction(int $day): string
    {
        return match (true) {
            $day === self::DAYS => self::FINAL_DAY,
            $day > 10 => self::LATE_RANGE,
            $day === 10 => self::BONUS,
            default => 'daily_attendance',
        };
    }

    public function state(int $memberIdx, ?CarbonImmutable $day = null): array
    {
        $day ??= BusinessTime::now();
        $today = $day->toDateString();
        $settings = Schema::hasTable('heart_reward_settings')
            ? DB::table('heart_reward_settings')->whereIn('action_code', self::REWARD_ACTIONS)->get()->keyBy('action_code')
            : collect();
        $daily = $settings->get('daily_attendance');
        $ranges = array_fill_keys(self::REWARD_ACTIONS, null);
        foreach ($ranges as $action => $_) {
            $ranges[$action] = $this->rewardRange($action, $settings->get($action));
        }
        $state = [
            'progress' => 0,
            'streak' => 0,
            'checked_in' => false,
            'blocked_today' => false,
            'enabled' => false,
            'reward_ranges' => $ranges,
            'awarded' => [],
        ];
        if (!$this->supportsMission()) {
            return $state;
        }

        $state['blocked_today'] = $this->alreadyClaimed($memberIdx, $day);
        $prefix = 'daily_attendance:'.$memberIdx.':';
        $reversedDates = DB::table('heart_histories as reward')
            ->join('heart_histories as reversal', 'reversal.reversal_of_history_idx', '=', 'reward.idx')
            ->where('reward.member_idx', $memberIdx)->where('reward.reason', 'daily_attendance')
            ->where('reward.operation_key', 'like', $prefix.'%')
            ->selectRaw('SUBSTR(reward.operation_key, ?) AS reversed_date', [strlen($prefix) + 1]);
        $records = DB::table('daily_check_ins')->where('member_idx', $memberIdx)
            ->where('check_in_date', '<=', $today)->whereNull('deleted_at')
            ->whereNotIn('check_in_date', $reversedDates)->orderByDesc('check_in_date');

        $expectedDay = $day;
        $countMission = true;
        foreach ($records->lazy(100) as $record) {
            if ($state['streak'] === 0 && $record->check_in_date !== $today) {
                $expectedDay = $day->subDay();
            }
            if ($record->check_in_date !== $expectedDay->toDateString()) {
                break;
            }
            $state['checked_in'] = $state['checked_in'] || $record->check_in_date === $today;
            $state['streak']++;
            // 기록된 1일차를 기준으로 기존 10일 미션과 새 20일 미션의 회차를 구분한다.
            if ($record->mission_day === null || ((int) $record->mission_day === self::DAYS
                    && $record->check_in_date !== $today)) {
                $countMission = false;
            }
            if ($countMission && $state['progress'] < self::DAYS) {
                $state['progress']++;
                $state['awarded'][$record->check_in_date] = (int) $record->awarded_hearts;
                $countMission = (int) $record->mission_day !== 1;
            }
            $expectedDay = $expectedDay->subDay();
        }

        $state['enabled'] = $this->dailyRewardEnabled($daily)
            && $ranges[self::rewardAction(min(self::DAYS, $state['progress'] + 1))] !== null;
        if ($state['awarded'] !== []) {
            $keys = array_map(fn ($date) => self::BONUS.':'.$memberIdx.':'.$date, array_keys($state['awarded']));
            $legacyBonuses = DB::table('heart_histories as bonus')->where('bonus.member_idx', $memberIdx)
                ->where('bonus.reason', self::BONUS)->whereIn('bonus.operation_key', $keys)
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('heart_histories as reversal')
                    ->whereColumn('reversal.reversal_of_history_idx', 'bonus.idx'))
                ->pluck('bonus.amount', 'bonus.operation_key');
            foreach ($state['awarded'] as $date => $amount) {
                $state['awarded'][$date] = $amount + (int) $legacyBonuses->get(self::BONUS.':'.$memberIdx.':'.$date, 0);
            }
            $state['awarded'] = array_values(array_reverse($state['awarded']));
        }

        return $state;
    }

    public function supportsMission(): bool
    {
        return Schema::hasColumns('daily_check_ins', ['mission_day', 'deleted_at']);
    }

    public function dailyRewardEnabled(?object $setting): bool
    {
        return $setting !== null && (bool) $setting->is_enabled && (int) $setting->heart_amount >= 0;
    }

    public function rewardRange(string $action, ?object $setting): ?array
    {
        if (!$this->dailyRewardEnabled($setting)) {
            return null;
        }
        $isRange = in_array($action, ['daily_attendance', self::LATE_RANGE], true);
        $minimum = (int) ($isRange ? ($setting->min_heart_amount ?? $setting->heart_amount) : $setting->heart_amount);
        $maximum = (int) ($isRange ? ($setting->max_heart_amount ?? $setting->heart_amount) : $setting->heart_amount);

        return $minimum >= 0 && $minimum <= $maximum ? [$minimum, $maximum] : null;
    }

    public function alreadyClaimed(int $memberIdx, CarbonImmutable $day): bool
    {
        $keySuffix = ':'.$memberIdx.':'.$day->toDateString();

        return $this->todayRecords($memberIdx, $day)->exists()
            || DB::table('heart_histories')->where('member_idx', $memberIdx)
                ->whereIn('operation_key', ['daily_attendance'.$keySuffix, self::BONUS.$keySuffix])->exists();
    }

    private function todayRecords(int $memberIdx, CarbonImmutable $day): Builder
    {
        [$start, $end] = BusinessTime::day($day);

        return DB::table('daily_check_ins')->where('member_idx', $memberIdx)
            ->where(fn ($query) => $query->where('check_in_date', $day->toDateString())
                ->orWhere(fn ($legacy) => $legacy->where('created_at', '>=', $start)->where('created_at', '<', $end)));
    }
}
