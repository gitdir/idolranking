<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AutomaticFanPostLikes
{
    public const ENABLED = 'fan_post_auto_like_enabled';

    public const INTERVAL = 'fan_post_auto_like_interval_minutes';

    public const DEFAULT_INTERVAL = 5;

    private const LAST_MINUTE = 'fan_post_auto_like_last_minute';

    public function run(): void
    {
        $result = DB::transaction(function (): ?array {
            // 설정 행을 잠가 같은 실행 간격에 여러 프로세스가 기록하지 못하게 한다.
            $enabled = DB::table('site_settings')->where('setting_key', self::ENABLED)
                ->lockForUpdate()->value('setting_value');
            if ((string) $enabled !== '1') {
                return null;
            }

            $settings = DB::table('site_settings')->whereIn('setting_key', [self::INTERVAL, self::LAST_MINUTE])
                ->pluck('setting_value', 'setting_key');
            $interval = filter_var($settings->get(self::INTERVAL, self::DEFAULT_INTERVAL), FILTER_VALIDATE_INT);
            $lastMinute = filter_var($settings->get(self::LAST_MINUTE), FILTER_VALIDATE_INT);
            $now = now('UTC');
            $minute = intdiv($now->timestamp, 60);
            if ($interval === false || $interval < 1 || $interval > 1440
                || ($lastMinute !== false && $minute - $lastMinute < $interval)) {
                return null;
            }

            $result = $this->recordLike($now);
            DB::table('site_settings')->updateOrInsert(['setting_key' => self::LAST_MINUTE], [
                'setting_value' => (string) $minute, 'updated_by_member_idx' => null, 'updated_at' => $now,
            ]);

            return $result;
        }, 3);

        if ($result !== null) {
            Log::info('Scheduled fan post like completed.', $result);
        }
    }

    private function recordLike(\DateTimeInterface $now): array
    {
        $candidate = FanPostRecommendation::publicPosts()->select('p.idx')
            ->selectSub($this->eligibleMembers()->select('m.idx')->inRandomOrder()->limit(1), 'candidate_member_idx')
            ->whereExists($this->eligibleMembers()->selectRaw('1'))
            ->inRandomOrder()->first();
        if ($candidate === null) {
            return ['result' => 'no_eligible_pair'];
        }

        $postIdx = $candidate->idx;
        $memberIdx = $candidate->candidate_member_idx;

        $member = DB::table('members')->where('idx', $memberIdx)->where('member_level', 1)
            ->where('is_dummy', 1)->where('status', 'active')->whereNull('deleted_at')
            ->lockForUpdate()->first(['idx']);
        $post = $member ? FanPostRecommendation::lockPublicPost($postIdx) : null;
        // 인증된 관리자 대신 스케줄러가 실행하므로 실제 작업자 ID는 비워 둔다.
        if ($post === null || (int) $post->member_idx === (int) $member->idx
            || ! FanPostRecommendation::record($postIdx, $memberIdx, null, $now)) {
            return ['result' => 'no_eligible_pair'];
        }

        return ['result' => 'created', 'fan_post_idx' => $postIdx, 'member_idx' => $memberIdx];
    }

    private function eligibleMembers(): Builder
    {
        return DB::table('members as m')->where('m.member_level', 1)->where('m.is_dummy', 1)
            ->where('m.status', 'active')->whereNull('m.deleted_at')->whereColumn('m.idx', '<>', 'p.member_idx')
            ->whereNotExists(DB::table('fan_post_likes')->selectRaw('1')
                ->whereColumn('fan_post_idx', 'p.idx')->whereColumn('member_idx', 'm.idx'));
    }
}
