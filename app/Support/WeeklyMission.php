<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class WeeklyMission
{
    public const BONUS = 'weekly_mission_bonus';
    public const BONUS_AMOUNT = 100;

    public const MISSIONS = [
        'weekly_vote_days' => ['count' => 5, 'amount' => 100, 'icon' => 'calendar-check'],
        'weekly_likes' => ['count' => 20, 'amount' => 100, 'icon' => 'thumbs-up'],
    ];

    public function settings(): Collection
    {
        return Schema::hasTable('heart_reward_settings')
            ? DB::table('heart_reward_settings')->whereIn('action_code', [...array_keys(self::MISSIONS), self::BONUS])
                ->get(['action_code', 'daily_limit', 'heart_amount', 'is_enabled'])->keyBy('action_code')
            : collect();
    }

    public function state(int $memberIdx): ?array
    {
        $settings = $this->settings();
        if (!$settings->get(self::BONUS)?->is_enabled) {
            return null;
        }

        $now = BusinessTime::now();
        $start = $now->startOfWeek(CarbonInterface::MONDAY);
        $awards = $this->awards($memberIdx, $start);
        $rows = [];
        foreach ($this->enabledMissions($settings) as $code => $setting) {
            $rows[$code] = [
                'icon' => self::MISSIONS[$code]['icon'],
                'target' => (int) $setting->daily_limit,
                'progress' => $this->progress($code, $memberIdx, $start, $now),
                'amount' => (int) ($awards[$code] ?? $setting->heart_amount),
                'paid' => $awards->has($code),
            ];
        }

        return [
            'rows' => $rows,
            'bonus_amount' => (int) ($awards[self::BONUS] ?? $settings->get(self::BONUS)->heart_amount),
            'bonus_paid' => $awards->has(self::BONUS),
        ];
    }

    public function afterActivity(string $code, int $memberIdx, int $actorIdx): ?int
    {
        try {
            $settings = $this->settings();
            $bonus = $settings->get(self::BONUS);
            $missions = $this->enabledMissions($settings);
            if (!$bonus?->is_enabled || !$missions->has($code)) {
                return null;
            }

            return DB::transaction(function () use ($code, $memberIdx, $actorIdx, $missions, $bonus): ?int {
                // 같은 회원의 동시 보상 요청은 회원 행 잠금과 주차별 고유 작업 키로 직렬화한다.
                $member = DB::table('members')->where('idx', $memberIdx)->where('member_level', '>', 0)
                    ->where('status', 'active')->whereNull('deleted_at')->lockForUpdate()->first(['idx', 'heart_balance']);
                if ($member === null) {
                    return null;
                }
                $now = BusinessTime::now();
                $start = $now->startOfWeek(CarbonInterface::MONDAY);
                $awards = $this->awards($memberIdx, $start);
                $counts = [];
                $rewards = app(HeartRewardManager::class);
                $qualifies = function (string $action, object $setting) use (&$counts, $memberIdx, $start, $now): bool {
                    return ($counts[$action] ??= $this->progress($action, $memberIdx, $start, $now)) >= (int) $setting->daily_limit;
                };

                $setting = $missions->get($code);
                if (!$awards->has($code) && $qualifies($code, $setting)) {
                    $rewards->recordWeeklyReward($member, $actorIdx, $code, $this->key($code, $memberIdx, $start), (int) $setting->heart_amount);
                    $awards->put($code, (int) $setting->heart_amount);
                }

                // 개별 지급 뒤 콘텐츠가 삭제되었더라도 보너스 판정에는 현재 유효한 활동만 사용한다.
                if (!$awards->has(self::BONUS) && $missions->keys()->diff($awards->keys())->isEmpty()
                    && $missions->every(fn ($setting, $action) => $qualifies($action, $setting))) {
                    $rewards->recordWeeklyReward($member, $actorIdx, self::BONUS,
                        $this->key(self::BONUS, $memberIdx, $start), (int) $bonus->heart_amount);
                }

                return (int) $member->heart_balance;
            }, 3);
        } catch (\Throwable $exception) {
            report($exception);
            return null;
        }
    }

    private function enabledMissions(Collection $settings): Collection
    {
        return collect(array_keys(self::MISSIONS))->mapWithKeys(fn ($code) => [$code => $settings->get($code)])
            ->filter(fn ($setting) => $setting?->is_enabled && (int) $setting->daily_limit > 0);
    }

    private function awards(int $memberIdx, CarbonImmutable $start): Collection
    {
        $keys = array_map(fn ($code) => $this->key($code, $memberIdx, $start), [...array_keys(self::MISSIONS), self::BONUS]);

        return DB::table('heart_histories')->where('member_idx', $memberIdx)->whereIn('operation_key', $keys)
            ->pluck('amount', 'reason');
    }

    private function key(string $code, int $memberIdx, CarbonImmutable $start): string
    {
        return $code.':'.$memberIdx.':'.$start->toDateString();
    }

    private function progress(string $code, int $memberIdx, CarbonImmutable $start, CarbonImmutable $now): int
    {
        return match ($code) {
            'weekly_vote_days' => $this->voteDays($memberIdx, $start, $now),
            'weekly_likes' => $this->window($this->publicPosts()->join('fan_post_likes as likes', 'likes.fan_post_idx', '=', 'p.idx')
                ->where('likes.member_idx', $memberIdx)->where('p.member_idx', '<>', $memberIdx)
                ->whereNotNull('likes.actor_member_idx'), 'likes.created_at', $start, $now)->distinct()->count('likes.fan_post_idx'),
        };
    }

    private function voteDays(int $memberIdx, CarbonImmutable $start, CarbonImmutable $now): int
    {
        $query = $this->window(DB::table('idol_votes as v')->join('idols as i', 'i.idx', '=', 'v.idol_idx')
            ->where('v.member_idx', $memberIdx)->where('v.heart_amount', '>', 0)
            ->where('i.status', 'active')->whereIn('i.type', ['individual', 'group']), 'v.created_at', $start, $now);
        // UTC 저장 시각을 KST 하루 단위 구간으로 나누어 같은 날의 여러 투표를 한 번만 센다.
        for ($offset = 0; $offset < 7; $offset++) {
            [$begin, $end] = BusinessTime::day($start->addDays($offset));
            $query->selectRaw("MAX(CASE WHEN v.created_at >= ? AND v.created_at < ? THEN 1 ELSE 0 END) AS day_$offset", [$begin, $end]);
        }

        return array_sum((array) $query->first());
    }

    private function publicPosts(): Builder
    {
        return FanPostRecommendation::publicPosts()->join('members as author', 'author.idx', '=', 'p.member_idx')
            ->where('author.member_level', '>', 0)->where('author.status', 'active')->whereNull('author.deleted_at');
    }

    private function window(Builder $query, string $column, CarbonImmutable $start, CarbonImmutable $now): Builder
    {
        return $query->where($column, '>=', $start->utc())->where($column, '<=', $now->utc());
    }
}
