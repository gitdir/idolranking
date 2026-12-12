<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\QueryException;

final class HeartRewardManager
{
    public const ACTIONS = [
        'watch_ads' => ['name' => '광고 시청', 'amount' => 50, 'daily_limit' => 10, 'limit_type' => 'daily', 'reward_type' => 'fixed', 'reason' => 'ad_reward', 'description' => '광고 시청 완료에 지급합니다.'],
        'invite_friend' => ['name' => '친구 초대 성공', 'amount' => 1000, 'daily_limit' => 0, 'limit_type' => 'daily', 'reward_type' => 'fixed', 'reason' => 'invite_friend_reward', 'description' => '초대한 친구의 가입이 완료되면 초대한 회원에게 1회 지급합니다.'],
        'signup' => ['name' => '회원 가입 완료', 'amount' => 1000, 'daily_limit' => 0, 'limit_type' => 'account', 'reward_type' => 'fixed', 'reason' => 'signup_reward', 'description' => '회원 가입 완료 후 해당 회원에게 1회 지급합니다.'],
        'profile_complete' => ['name' => '프로필 완성', 'amount' => 100, 'daily_limit' => 0, 'limit_type' => 'account', 'reward_type' => 'fixed', 'reason' => 'profile_complete', 'description' => '회원이 프로필을 처음 완성하면 1회 지급합니다.'],
        'daily_attendance' => ['name' => '1~9일차 출석 보상', 'amount' => 10, 'min_amount' => 10, 'max_amount' => 30, 'daily_limit' => 1, 'limit_type' => 'daily', 'reward_type' => 'range', 'reason' => 'daily_attendance', 'description' => '1~9일차에 설정한 범위에서 무작위로 지급합니다. 이 항목의 사용 여부는 출석 미션 전체에 적용됩니다.'],
        AttendanceMission::BONUS => ['name' => '10일차 지급 하트', 'amount' => 100, 'daily_limit' => 0, 'limit_type' => 'request', 'reward_type' => 'fixed', 'reason' => 'daily_attendance', 'description' => '10일차에 이 금액만 지급합니다.'],
        AttendanceMission::LATE_RANGE => ['name' => '11~19일차 출석 보상', 'amount' => 100, 'min_amount' => 100, 'max_amount' => 300, 'daily_limit' => 0, 'limit_type' => 'request', 'reward_type' => 'range', 'reason' => 'daily_attendance', 'description' => '11~19일차에 설정한 범위에서 무작위로 지급합니다.'],
        AttendanceMission::FINAL_DAY => ['name' => '20일차 지급 하트', 'amount' => 500, 'daily_limit' => 0, 'limit_type' => 'request', 'reward_type' => 'fixed', 'reason' => 'daily_attendance', 'description' => '20일차에 이 금액만 지급하고 미션을 완료합니다.'],
        'fan_post_create' => ['name' => '팬포스트 작성', 'amount' => 30, 'daily_limit' => 20, 'limit_type' => 'daily', 'reward_type' => 'fixed', 'reason' => 'fan_post_reward', 'description' => '팬포스트 작성 시 형식에 관계없이 지급합니다.'],
        'comment_create' => ['name' => '댓글 작성', 'amount' => 10, 'daily_limit' => 20, 'limit_type' => 'daily', 'reward_type' => 'range', 'reason' => 'comment_reward', 'description' => '보상 기준에 맞는 댓글 작성에 설정한 범위에서 지급합니다.'],
        'quiz_creator_reward_1' => ['name' => '퀴즈 제작자 보상 (1문항)', 'amount' => 3, 'daily_limit' => 0, 'limit_type' => 'request', 'reward_type' => 'fixed', 'reason' => 'quiz_creator_reward_1', 'description' => '다른 회원이 1문항 퀴즈 전체를 처음 완료하면 정답과 관계없이 제작자에게 1회 지급합니다.'],
        'quiz_creator_reward_2' => ['name' => '퀴즈 제작자 보상 (2문항)', 'amount' => 5, 'daily_limit' => 0, 'limit_type' => 'request', 'reward_type' => 'fixed', 'reason' => 'quiz_creator_reward_2', 'description' => '다른 회원이 2문항 퀴즈 전체를 처음 완료하면 정답과 관계없이 제작자에게 1회 지급합니다.'],
        'quiz_creator_reward_3' => ['name' => '퀴즈 제작자 보상 (3문항)', 'amount' => 10, 'daily_limit' => 0, 'limit_type' => 'request', 'reward_type' => 'fixed', 'reason' => 'quiz_creator_reward_3', 'description' => '다른 회원이 3문항 퀴즈 전체를 처음 완료하면 정답과 관계없이 제작자에게 1회 지급합니다.'],
        'quiz_perfect' => ['name' => '퀴즈 만점 참여자 보상', 'amount' => 20, 'min_amount' => 10, 'max_amount' => 30, 'daily_limit' => 0, 'limit_type' => 'request', 'reward_type' => 'range', 'minimum_amount' => 0, 'reason' => 'quiz_perfect', 'description' => '다른 회원이 퀴즈를 만점으로 완료하면 참여자에게 설정한 범위에서 지급합니다.'],
        'quiz_weekly_rank_1' => ['name' => '주간 인기 퀴즈 제작자 보상 (1위)', 'amount' => 1000, 'daily_limit' => 0, 'limit_type' => 'none', 'reward_type' => 'fixed', 'reason' => 'quiz_weekly_rank_1', 'description' => '주간 인기 퀴즈 1위의 제작자에게 월요일 정산 시 지급합니다.'],
        'quiz_weekly_rank_2' => ['name' => '주간 인기 퀴즈 제작자 보상 (2위)', 'amount' => 500, 'daily_limit' => 0, 'limit_type' => 'none', 'reward_type' => 'fixed', 'reason' => 'quiz_weekly_rank_2', 'description' => '주간 인기 퀴즈 2위의 제작자에게 월요일 정산 시 지급합니다.'],
        'quiz_weekly_rank_3' => ['name' => '주간 인기 퀴즈 제작자 보상 (3위)', 'amount' => 100, 'daily_limit' => 0, 'limit_type' => 'none', 'reward_type' => 'fixed', 'reason' => 'quiz_weekly_rank_3', 'description' => '주간 인기 퀴즈 3위의 제작자에게 월요일 정산 시 지급합니다.'],
        'fan_post_recommend_received' => ['name' => '팬포스트 추천 받음', 'amount' => 1, 'daily_limit' => 100, 'limit_type' => 'daily', 'reward_type' => 'fixed', 'reason' => 'fan_post_recommend_received', 'description' => '내 팬포스트가 추천을 받을 때 작성자에게 지급합니다.'],
        'idol_registration_approved' => ['name' => '아이돌/그룹 등록 승인', 'amount' => 3000, 'daily_limit' => 0, 'limit_type' => 'request', 'reward_type' => 'fixed', 'reason' => 'idol_registration_approved', 'description' => '관리자가 아이돌 또는 그룹 등록 요청을 승인하면 신청자에게 지급합니다.'],
    ];

    public const REFERRAL_SESSION_KEY = 'referral_member_code';
    public const PARTNER_BANNER_REASON = 'partner_banner_reward';

    public function eligibleInviterIdx(mixed $memberCode): ?int
    {
        if (!is_string($memberCode) || preg_match('/^[A-Za-z0-9]{12}$/', $memberCode) !== 1) {
            return null;
        }

        $idx = DB::table('members')->where('member_code', $memberCode)
            ->where('member_level', 1)
            ->where('status', 'active')->whereNull('deleted_at')->value('idx');

        return $idx === null ? null : (int) $idx;
    }

    public function configuredAmount(string $actionCode): int
    {
        if (!isset(self::ACTIONS[$actionCode]) || !Schema::hasTable('heart_reward_settings')) {
            return 0;
        }

        return max(0, (int) (DB::table('heart_reward_settings')
            ->where('action_code', $actionCode)->value('heart_amount') ?? 0));
    }

    public function awardReferral(int $newMemberIdx): int
    {
        return DB::transaction(function () use ($newMemberIdx): int {
            $newMember = DB::table('members')->where('idx', $newMemberIdx)->lockForUpdate()
                ->first(['idx', 'referred_by_member_idx']);

            if ($newMember === null || $newMember->referred_by_member_idx === null
                || (int) $newMember->referred_by_member_idx === $newMemberIdx) {
                return 0;
            }

            $inviterIdx = (int) $newMember->referred_by_member_idx;
            $inviterIsEligible = DB::table('members')->where('idx', $inviterIdx)
                ->where('member_level', 1)
                ->where('status', 'active')->whereNull('deleted_at')->exists();

            if (!$inviterIsEligible) {
                return 0;
            }

            return $this->award($inviterIdx, 'invite_friend', 'referral_reward:'.$newMemberIdx, [
                'actor_member_idx' => $newMemberIdx,
                'memo' => 'Reward for referring a newly registered member',
            ]);
        });
    }

    public function enabledAmount(string $actionCode): int
    {
        if (! isset(self::ACTIONS[$actionCode])) {
            return 0;
        }

        $setting = DB::table('heart_reward_settings')
            ->where('action_code', $actionCode)
            ->lockForUpdate()
            ->first(['heart_amount', 'is_enabled']);

        if ($setting === null || ! (bool) $setting->is_enabled) {
            return 0;
        }

        return max(0, (int) $setting->heart_amount);
    }

    public function award(int $memberIdx, string $actionCode, string $operationKey, array $references = []): int
    {
        // Ad rewards require verified completion from an ad provider; no such integration exists yet.
        if ($actionCode === 'watch_ads') return 0;

        $definition = self::ACTIONS[$actionCode] ?? null;
        if ($definition === null) return 0;
        $setting = DB::table('heart_reward_settings')->where('action_code', $actionCode)->lockForUpdate()->first();
        if ($setting === null || ! (bool) $setting->is_enabled) return 0;
        $hasRandomRange = ($definition['reward_type'] ?? 'fixed') === 'range'
            && $setting->min_heart_amount !== null && $setting->max_heart_amount !== null;
        $isAttendanceReward = in_array($actionCode, AttendanceMission::REWARD_ACTIONS, true);
        if ($isAttendanceReward) {
            $range = app(AttendanceMission::class)->rewardRange($actionCode, $setting);
            if ($range === null) return 0;
            [$minimum, $maximum] = $range;
            $amount = $minimum === $maximum ? $minimum : random_int($minimum, $maximum);
        } elseif ($hasRandomRange) {
            $minimum = (int) $setting->min_heart_amount;
            $maximum = (int) $setting->max_heart_amount;
            $minimumAllowed = 0;
            if ($minimum < $minimumAllowed || $maximum < $minimum) return 0;
            $amount = random_int($minimum, $maximum);
        } else {
            $amount = (int) $setting->heart_amount;
        }
        // Configured ranges may award zero; fixed rewards remain positive-only except Daily Check-in.
        if ($amount < 0 || ($amount === 0 && !$isAttendanceReward && !$hasRandomRange)) return 0;

        // Selected-member mode is authorized by ResolveActivityMember; legacy random mode uses its reservation proof.
        $actorIdx = (int) ($references['actor_member_idx'] ?? 0);
        $member = $isAttendanceReward
            ? $this->lockAttendanceRewardMember($memberIdx, $actorIdx)
            : $this->lockRewardMember($memberIdx, $actorIdx, $actionCode === 'invite_friend');
        if (!$isAttendanceReward && $member === null && isset($references['random_dummy_request_idx'])) {
            $manager = app(RandomDummyActivity::class);
            $eligible = $actionCode === 'fan_post_recommend_received'
                ? $manager->permitsDummyRecommendationReward((int) $references['random_dummy_request_idx'], $memberIdx, $actorIdx)
                : $manager->permitsDummyReward((int) $references['random_dummy_request_idx'], $memberIdx, $actorIdx, $actionCode);
            if ($eligible) {
                $member = DB::table('members')->where('idx', $memberIdx)->where('member_level', 1)->where('is_dummy', 1)
                    ->where('status', 'active')->whereNull('deleted_at')->lockForUpdate()->first(['idx', 'heart_balance']);
            }
        }
        if ($member === null || DB::table('heart_histories')->where('member_idx', $memberIdx)->where('operation_key', $operationKey)->exists()) return 0;

        $dailyLimit = max(0, (int) $setting->daily_limit);
        // Zero means unlimited. Account/request rewards are made one-time by their stable operation key.
        // Daily Check-in uniqueness is enforced by its KST date key/table row.
        if (!$isAttendanceReward && $definition['limit_type'] === 'daily' && $dailyLimit > 0) {
            [$startUtc, $endUtc] = BusinessTime::day();
            $count = DB::table('heart_histories')->where('member_idx', $memberIdx)->where('reason', $definition['reason'])
                ->where('created_at', '>=', $startUtc)->where('created_at', '<', $endUtc)->count();
            if ($count >= $dailyLimit) return 0;
        }
        if ($actionCode === 'comment_create' && ! $this->eligibleCommentReward($memberIdx, $references)) return 0;

        $this->recordReward($memberIdx, (int) $member->heart_balance, $amount, $definition['reason'], $operationKey, $references);

        return $amount;
    }

    public function startRewardedAd(int $memberIdx, int $actorIdx): array
    {
        return DB::transaction(function () use ($memberIdx, $actorIdx): array {
            $setting = DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->lockForUpdate()->first();
            $payoutsEnabled = RewardedAdSettings::payoutsEnabled(true);
            $member = DB::table('members')->where('idx', $memberIdx)->where('member_level', '>', 0)
                ->where('status', 'active')->whereNull('deleted_at')->lockForUpdate()->first(['idx']);
            if (!$setting || !(bool) $setting->is_enabled || !$member) {
                return ['status' => 'unavailable'];
            }
            if (app()->isProduction() && $payoutsEnabled
                && (int) $setting->daily_limit > 0) {
                [$start, $end] = BusinessTime::day();
                $count = DB::table('heart_histories')->where('member_idx', $memberIdx)->where('reason', 'ad_reward')
                    ->where('created_at', '>=', $start)->where('created_at', '<', $end)->count();
                if ($count >= (int) $setting->daily_limit) return ['status' => 'limit'];
            }
            $now = now('UTC');
            $row = DB::table('rewarded_ad_participations')->where('member_idx', $memberIdx)->lockForUpdate()->first();
            if ($row && $row->used_at === null && $row->expires_at > $now) {
                return ['status' => 'active'];
            }
            $token = bin2hex(random_bytes(32));
            $values = ['actor_member_idx' => $actorIdx, 'token_hash' => hash('sha256', $token),
                'expires_at' => $now->copy()->addMinutes(10), 'used_at' => null, 'updated_at' => $now];
            if ($row) {
                DB::table('rewarded_ad_participations')->where('idx', $row->idx)->update($values);
            } else {
                DB::table('rewarded_ad_participations')->insert($values + ['member_idx' => $memberIdx, 'created_at' => $now]);
            }
            return ['status' => 'ready', 'token' => $token];
        });
    }

    public function finishRewardedAd(int $memberIdx, int $actorIdx, string $token, bool $grant): array
    {
        return DB::transaction(function () use ($memberIdx, $actorIdx, $token, $grant): array {
            // 설정 → 회원 → 참여 행 순서로 잠가 발급·취소·지급 요청을 직렬화한다.
            $setting = DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->lockForUpdate()->first();
            $payoutsEnabled = RewardedAdSettings::payoutsEnabled(true);
            $member = DB::table('members')->where('idx', $memberIdx)->where('member_level', '>', 0)
                ->where('status', 'active')->whereNull('deleted_at')->lockForUpdate()->first(['idx', 'heart_balance']);
            $row = DB::table('rewarded_ad_participations')->where('member_idx', $memberIdx)->lockForUpdate()->first();
            $hash = hash('sha256', $token);
            if (!$member || !$row || (int) $row->actor_member_idx !== $actorIdx
                || !hash_equals($row->token_hash, $hash) || $row->used_at !== null
                || $row->expires_at <= now('UTC')) {
                return ['status' => 'invalid'];
            }
            if (!$grant) {
                DB::table('rewarded_ad_participations')->where('idx', $row->idx)->update(['used_at' => now('UTC'), 'updated_at' => now('UTC')]);
                return ['status' => 'released'];
            }
            if (!app()->isProduction() || !$payoutsEnabled
                || config('services.google_ad_manager.rewarded_ad_unit') !== '/23378428901/idolranking_rewarded'
                || !$setting || !(bool) $setting->is_enabled || (int) $setting->heart_amount < 1) {
                return ['status' => 'unavailable'];
            }
            [$start, $end] = BusinessTime::day();
            $count = DB::table('heart_histories')->where('member_idx', $memberIdx)->where('reason', 'ad_reward')
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)->count();
            $limit = max(0, (int) $setting->daily_limit);
            if ($limit > 0 && $count >= $limit) return ['status' => 'limit'];
            $key = 'watch_ads:'.$hash;
            if (DB::table('heart_histories')->where('member_idx', $memberIdx)->where('operation_key', $key)->exists()) {
                return ['status' => 'invalid'];
            }
            $now = now('UTC');
            DB::table('rewarded_ad_participations')->where('idx', $row->idx)->update(['used_at' => $now, 'updated_at' => $now]);
            $amount = (int) $setting->heart_amount;
            $balance = $this->recordReward($memberIdx, (int) $member->heart_balance, $amount,
                'ad_reward', $key, ['actor_member_idx' => $actorIdx, 'memo' => 'GPT 보상 이벤트 기반 광고 참여']);
            return ['status' => 'paid', 'amount' => $amount, 'heart_balance' => $balance, 'progress' => $count + 1, 'limit' => $limit];
        });
    }

    /** Call within a transaction with the recipient row locked and the weekly key checked. */
    public function recordWeeklyReward(object $member, int $actorIdx, string $reason, string $key, int $amount): void
    {
        $member->heart_balance = $this->recordReward((int) $member->idx, (int) $member->heart_balance, $amount,
            $reason, $key, ['actor_member_idx' => $actorIdx, 'memo' => '주간 미션 보상']);
    }

    private function recordReward(int $memberIdx, int $balance, int $amount, string $reason, string $operationKey, array $references): int
    {
        $balance += $amount;
        DB::table('members')->where('idx', $memberIdx)->update(['heart_balance' => $balance, 'updated_at' => now()]);
        DB::table('heart_histories')->insert([
            'member_idx' => $memberIdx, 'amount' => $amount, 'balance_after' => $balance,
            'reason' => $reason, 'vote_idx' => $references['vote_idx'] ?? null,
            'comment_idx' => $references['comment_idx'] ?? null, 'reversal_of_history_idx' => null,
            'operation_key' => $operationKey, 'actor_member_idx' => $references['actor_member_idx'] ?? null,
            'memo' => $references['memo'] ?? null, 'created_at' => now(),
        ]);
        return $balance;
    }

    private function eligibleCommentReward(int $memberIdx, array $references): bool
    {
        $commentIdx = isset($references['comment_idx']) ? (int) $references['comment_idx'] : 0;
        if ($commentIdx < 1) return false;

        $comment = DB::table('fan_post_comments as comment')
            ->join('fan_posts as post', 'post.idx', '=', 'comment.fan_post_idx')
            ->where('comment.idx', $commentIdx)
            ->where('comment.member_idx', $memberIdx)
            ->first(['comment.content', 'comment.member_idx as comment_member_idx', 'post.member_idx as post_member_idx']);
        if ($comment === null || (int) $comment->comment_member_idx === (int) $comment->post_member_idx
            || ! is_string($comment->content)) {
            return false;
        }

        $content = $comment->content;

        $normalized = $this->qualifyingCommentText($content);
        if ($normalized === null) return false;

        $previousComments = DB::table('heart_histories as history')
            ->join('fan_post_comments as previous_comment', 'previous_comment.idx', '=', 'history.comment_idx')
            ->where('history.member_idx', $memberIdx)
            ->where('history.reason', self::ACTIONS['comment_create']['reason'])
            ->whereNotNull('history.comment_idx')
            ->where('history.comment_idx', '<>', $commentIdx)
            ->where('previous_comment.member_idx', $memberIdx)
            ->pluck('previous_comment.content');

        foreach ($previousComments as $previousContent) {
            if (! is_string($previousContent)) continue;
            $previousNormalized = $this->normalizeCommentForReward($previousContent);
            if ($previousNormalized !== null && hash_equals($normalized, $previousNormalized)) return false;
        }

        return true;
    }

    public function qualifyingCommentText(string $content): ?string
    {
        $normalized = $this->normalizeCommentForReward($content);
        if ($normalized === null) return null;

        $compact = preg_replace('/[\p{Z}\s]+/u', '', $normalized);

        return is_string($compact) && preg_match_all('/\X/u', $compact) >= 5
            && preg_match('/^(\X{1,4})\1+$/u', $compact) !== 1 ? $normalized : null;
    }

    private function normalizeCommentForReward(string $content): ?string
    {
        if (class_exists(\Normalizer::class)) {
            $content = \Normalizer::normalize($content, \Normalizer::FORM_C) ?: $content;
        }

        $content = preg_replace('/[\p{Z}\s]+/u', ' ', trim($content));
        if (! is_string($content)) return null;

        return function_exists('mb_convert_case')
            ? mb_convert_case($content, MB_CASE_FOLD, 'UTF-8')
            : strtolower($content);
    }

    public function awardPartnerBanner(int $memberIdx, int $bannerIdx, int $actorIdx): array
    {
        $now = now('UTC');
        $operationKey = 'partner_banner:'.$bannerIdx.':'.$memberIdx.':'.BusinessTime::today();
        [$dayStart, $nextDayStart] = BusinessTime::day();

        try {
        return DB::transaction(function () use ($memberIdx, $bannerIdx, $actorIdx, $now, $operationKey, $dayStart, $nextDayStart): array {
                $member = $this->lockRewardMember($memberIdx, $actorIdx);
                if ($member === null) {
                    return ['status' => 'ineligible'];
                }

                $banner = DB::table('partner_banners')->where('idx', $bannerIdx)->lockForUpdate()
                    ->first(['idx', 'heart_reward', 'reward_enabled', 'is_active', 'starts_at', 'ends_at']);
                if ($banner === null) {
                    return ['status' => 'not_found'];
                }

                if (!(bool) $banner->is_active || !(bool) $banner->reward_enabled || (int) $banner->heart_reward <= 0
                    || ($banner->starts_at !== null && $now->lt($banner->starts_at))
                    || ($banner->ends_at !== null && $now->gt($banner->ends_at))) {
                    return ['status' => 'unavailable'];
                }

                if (DB::table('heart_histories')->where('member_idx', $memberIdx)
                    ->where('reason', self::PARTNER_BANNER_REASON)
                    ->where('operation_key', 'like', 'partner_banner:'.$bannerIdx.':'.$memberIdx.':%')
                    ->where('created_at', '>=', $dayStart)->where('created_at', '<', $nextDayStart)->exists()) {
                    return ['status' => 'already_claimed', 'heart_balance' => (int) $member->heart_balance];
                }

                $amount = (int) $banner->heart_reward;
                $balance = (int) $member->heart_balance + $amount;
                DB::table('members')->where('idx', $memberIdx)->update([
                    'heart_balance' => $balance,
                    'updated_at' => $now,
                ]);
                DB::table('heart_histories')->insert([
                    'member_idx' => $memberIdx,
                    'amount' => $amount,
                    'balance_after' => $balance,
                    'reason' => self::PARTNER_BANNER_REASON,
                    'vote_idx' => null,
                    'comment_idx' => null,
                    'reversal_of_history_idx' => null,
                    'operation_key' => $operationKey,
                    'actor_member_idx' => $actorIdx,
                    'memo' => 'Partner banner reward',
                    'created_at' => $now,
                ]);

                return ['status' => 'awarded', 'amount' => $amount, 'heart_balance' => $balance];
            });
        } catch (QueryException $exception) {
            // The unique member/operation-key index is the final guard if requests race past the row lock.
            if (!DB::table('heart_histories')->where('member_idx', $memberIdx)->where('operation_key', $operationKey)->exists()) {
                throw $exception;
            }

            return [
                'status' => 'already_claimed',
                'heart_balance' => (int) DB::table('members')->where('idx', $memberIdx)->value('heart_balance'),
            ];
        }
    }

    private function lockAttendanceRewardMember(int $memberIdx, int $actorIdx): ?object
    {
        $actor = request()->attributes->get('activityActor');
        $recipient = request()->attributes->get('activityMember');
        // 출석에만 계정 유형 제한을 해제하고, 미들웨어가 정한 활동 대상과 실제 로그인 회원을 확인한다.
        if ($actor === null || $recipient === null || (int) $actor->idx !== $actorIdx || (int) $recipient->idx !== $memberIdx) {
            return null;
        }

        return DB::table('members')->where('idx', $memberIdx)->where('member_level', '>', 0)
            ->where('status', 'active')->whereNull('deleted_at')->lockForUpdate()->first(['idx', 'heart_balance']);
    }

    private function lockRewardMember(int $memberIdx, int $actorIdx, bool $allowDummyReferral = false): ?object
    {
        $member = DB::table('members')->where('idx', $memberIdx)->where('member_level', 1)
            ->when(! $allowDummyReferral, fn ($query) => $query->where('is_dummy', 0))
            ->where('status', 'active')->whereNull('deleted_at')->lockForUpdate()->first(['idx', 'heart_balance']);
        if ($member !== null) {
            return $member;
        }

        $request = request();
        $actor = $request->attributes->get('activityActor');
        $activityMember = $request->attributes->get('activityMember');
        $currentMember = $request->attributes->get('currentMember');
        $authorizedDummyAction = $actor !== null && $activityMember !== null && $currentMember !== null
            && (int) $actor->idx === $actorIdx && (int) $activityMember->idx === $memberIdx
            && ((int) $currentMember->idx === $memberIdx
                || ((bool) $request->attributes->get('activityDummyMode', false)
                    && (int) $currentMember->idx === (int) $actor->idx
                    && (int) $actor->member_level === 10 && (int) $actor->is_dummy === 0));

        if (! $authorizedDummyAction) {
            return null;
        }

        return DB::table('members')->where('idx', $memberIdx)->where('member_level', 1)->where('is_dummy', 1)
            ->where('status', 'active')->whereNull('deleted_at')->lockForUpdate()->first(['idx', 'heart_balance']);
    }

    public function creditManually(int $memberIdx, int $amount, string $reason, int $adminIdx, string $operationKey): bool
    {
        $member = DB::table('members')->where('idx', $memberIdx)->whereNull('deleted_at')->lockForUpdate()->first(['idx', 'heart_balance']);
        abort_if($member === null, 404);

        $existing = DB::table('heart_histories')->where('member_idx', $memberIdx)
            ->where('operation_key', $operationKey)->first(['amount', 'actor_member_idx', 'memo']);
        if ($existing !== null) {
            abort_unless(
                (int) $existing->amount === $amount
                    && (int) $existing->actor_member_idx === $adminIdx
                    && $existing->memo === $reason,
                409,
                '이미 사용된 하트 지급 요청입니다. 새 지급은 화면을 새로 연 뒤 진행해 주세요.'
            );

            return false;
        }

        $balance = (int) $member->heart_balance + $amount;
        DB::table('members')->where('idx', $memberIdx)->update(['heart_balance' => $balance, 'updated_at' => now()]);
        DB::table('heart_histories')->insert([
            'member_idx' => $memberIdx, 'amount' => $amount, 'balance_after' => $balance,
            'reason' => 'admin_adjustment', 'vote_idx' => null, 'comment_idx' => null,
            'reversal_of_history_idx' => null, 'operation_key' => $operationKey,
            'actor_member_idx' => $adminIdx, 'memo' => $reason, 'created_at' => now(),
        ]);

        return true;
    }

    public function adjustManually(int $memberIdx, int $amount, string $reason, int $adminIdx, string $operationKey): array
    {
        return DB::transaction(function () use ($memberIdx, $amount, $reason, $adminIdx, $operationKey): array {
            // 대상 회원 행을 잠가 동시 지급·회수가 같은 잔액을 읽지 못하게 한다.
            $member = DB::table('members')->where('idx', $memberIdx)->whereNull('deleted_at')->lockForUpdate()->first(['idx', 'heart_balance']);
            abort_if($member === null, 404);
            $existing = DB::table('heart_histories')->where('member_idx', $memberIdx)->where('operation_key', $operationKey)
                ->first(['amount', 'actor_member_idx', 'memo', 'balance_after']);
            if ($existing) {
                abort_unless((int) $existing->amount === $amount && (int) $existing->actor_member_idx === $adminIdx
                    && $existing->memo === $reason, 409);
                return ['created' => false, 'balance' => (int) $member->heart_balance];
            }
            $balance = (int) $member->heart_balance + $amount;
            abort_if($balance < 0 || ($amount > 0 && $balance < (int) $member->heart_balance), 422, '잔액 범위를 벗어납니다.');
            DB::table('members')->where('idx', $memberIdx)->update(['heart_balance' => $balance, 'updated_at' => now()]);
            DB::table('heart_histories')->insert([
                'member_idx' => $memberIdx, 'amount' => $amount, 'balance_after' => $balance,
                'reason' => 'admin_adjustment', 'vote_idx' => null, 'comment_idx' => null,
                'reversal_of_history_idx' => null, 'operation_key' => $operationKey,
                'actor_member_idx' => $adminIdx, 'memo' => $reason, 'created_at' => now(),
            ]);
            AdminActivityLogger::record($adminIdx, $amount > 0 ? 'admin_heart_credited' : 'admin_heart_revoked',
                'member', $memberIdx, $reason, (string) $amount);
            return ['created' => true, 'balance' => $balance];
        }, 3);
    }
}
