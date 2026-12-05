<?php

namespace App\Console\Commands;

use App\Support\YoutubeCollector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

final class CollectYoutubePosts extends Command
{
    protected $signature = 'fan-posts:collect-youtube {--now : Run one channel immediately}';
    protected $description = 'Collect one new video from the next idol or group YouTube channel';

    public function handle(YoutubeCollector $collector): int
    {
        $manual = (bool) $this->option('now');
        if (! Schema::hasTable('youtube_settings') || ! Schema::hasTable('youtube_channels')
            || ! Schema::hasTable('youtube_imports') || ! Schema::hasTable('youtube_collection_histories')) {
            if ($manual) $this->error('YouTube SQL 패치가 적용되지 않았습니다.');
            return $manual ? self::FAILURE : self::SUCCESS;
        }

        $lock = Cache::lock('youtube-collection', 600);
        if (! $lock->get()) {
            if ($manual) $this->error('YouTube 수집 작업이 이미 진행 중입니다.');
            return $manual ? self::FAILURE : self::SUCCESS;
        }
        try {
            return $this->collectNext($collector, $manual);
        } finally {
            $lock->release();
        }
    }

    private function collectNext(YoutubeCollector $collector, bool $manual): int
    {
        $selection = DB::transaction(function () use ($manual): ?array {
            $settings = DB::table('youtube_settings')->where('idx', 1)->lockForUpdate()->first();
            if ($settings === null || ! $settings->api_key_encrypted) return null;
            if (! $manual && (! $settings->is_enabled
                || ($settings->next_run_at !== null && now('UTC')->lt($settings->next_run_at)))) return null;

            $accounts = DB::table('idols')->where('status', 'active')
                ->where(fn ($query) => $query->where('sns_links', 'like', '%youtube.com%')
                    ->orWhere('sns', 'like', '%youtube.com%'))
                ->orderBy('idx')->get(['idx', 'name', 'sns', 'sns_links', 'sns_account_metadata'])
                ->map(fn ($idol) => [$idol, \App\Support\IdolSocialAccounts::preferred($idol->sns_links, $idol->sns, $idol->sns_account_metadata, 'youtube')])
                ->filter(fn ($pair) => $pair[1] !== null)->values();
            $next = $accounts->first(fn ($pair) => $pair[0]->idx > ($settings->last_idol_idx ?? 0)) ?? $accounts->first();
            DB::table('youtube_settings')->where('idx', 1)->update([
                'last_idol_idx' => $next[0]->idx ?? null,
                'next_run_at' => $manual ? $settings->next_run_at : now('UTC')->addMinutes((int) $settings->interval_minutes),
                'last_error' => $next === null ? 'YouTube 채널 주소가 있는 활성 아이돌 또는 그룹이 없습니다.' : null,
            ]);
            return $next === null ? null : [$settings, $next[0], $next[1]];
        });
        if ($selection === null) {
            if ($manual) {
                $settings = DB::table('youtube_settings')->where('idx', 1)->first();
                $this->error(! $settings?->api_key_encrypted
                    ? 'YouTube Data API 키를 먼저 저장해 주세요.'
                    : ($settings->last_error ?: 'YouTube 채널 주소가 있는 활성 아이돌 또는 그룹이 없습니다.'));
            }
            return $manual ? self::FAILURE : self::SUCCESS;
        }

        [$settings, $idol, $url] = $selection;
        try {
            $key = Crypt::decryptString($settings->api_key_encrypted);
            $result = $collector->collect($idol, $url, $key);
            DB::table('youtube_settings')->where('idx', 1)->update([
                'last_success_at' => now('UTC'), 'last_error' => null,
            ]);
            $message = $result['message'];
            DB::table('youtube_collection_histories')->insert([
                'idol_idx' => $idol->idx, 'status' => $result['status'], 'message' => $message,
                'video_id' => $result['video_id'], 'fan_post_idx' => $result['fan_post_idx'],
                'created_at' => now('UTC'),
            ]);
            $this->info($message);
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $message = $exception instanceof \RuntimeException
                ? $exception->getMessage() : 'YouTube 수집 중 오류가 발생했습니다.';
            $message = mb_substr($message, 0, 500);
            DB::table('youtube_settings')->where('idx', 1)->update(['last_error' => $message]);
            DB::table('youtube_collection_histories')->insert([
                'idol_idx' => $idol->idx, 'status' => 'failed', 'message' => $message,
                'video_id' => null, 'fan_post_idx' => null, 'created_at' => now('UTC'),
            ]);
            Log::warning('YouTube collection failed.', ['idol_idx' => $idol->idx, 'error' => $message]);
            $this->error($message);
            return self::FAILURE;
        }
    }
}
