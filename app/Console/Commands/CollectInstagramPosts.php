<?php

namespace App\Console\Commands;

use App\Support\InstagramCollector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class CollectInstagramPosts extends Command
{
    protected $signature = 'fan-posts:collect-instagram {--now : Collect one idol immediately, regardless of automatic scheduling}';
    protected $description = 'Collect the next idol Instagram account when its interval is due';

    public function handle(InstagramCollector $collector): int
    {
        $manual = (bool) $this->option('now');
        if (! Schema::hasTable('instagram_settings') || ! Schema::hasTable('instagram_imports')) {
            if ($manual) $this->error('Instagram SQL 패치가 적용되지 않았습니다.');
            return $manual ? self::FAILURE : self::SUCCESS;
        }
        if ($manual && ! DB::table('instagram_settings')->where('idx', 1)->whereNotNull('access_token_encrypted')->exists()) {
            $this->error('Meta 액세스 토큰을 먼저 저장해 주세요.');
            return self::FAILURE;
        }
        $lock = Cache::lock('instagram-collection', 600);
        if (! $lock->get()) {
            if ($manual) $this->error('Instagram 수집 작업이 이미 진행 중입니다.');
            return $manual ? self::FAILURE : self::SUCCESS;
        }
        try {
            return $this->collectNext($collector, $manual);
        } finally {
            $lock->release();
        }
    }

    private function collectNext(InstagramCollector $collector, bool $manual): int
    {
        $selection = DB::transaction(function () use ($manual): ?array {
            $settings = DB::table('instagram_settings')->where('idx', 1)->lockForUpdate()->first();
            if ($settings === null || ! $settings->access_token_encrypted
                || (! $manual && (! $settings->is_enabled
                    || ($settings->next_run_at !== null && \Illuminate\Support\Carbon::parse($settings->next_run_at, 'UTC')->isFuture())))) return null;

            $idols = DB::table('idols')->where('status', 'active')
                ->where(fn ($query) => $query->where('sns_links', 'like', '%instagram.com%')
                    ->orWhere('sns', 'like', '%instagram.com%'))
                ->orderBy('idx')->get(['idx', 'name', 'sns', 'sns_links', 'sns_account_metadata']);
            $accounts = $idols->map(fn ($idol) => [$idol, InstagramCollector::username(null,
                \App\Support\IdolSocialAccounts::preferred($idol->sns_links, $idol->sns, $idol->sns_account_metadata, 'instagram'))])
                ->filter(fn ($pair) => $pair[1] !== null)->values();
            $next = $accounts->first(fn ($pair) => $pair[0]->idx > ($settings->last_idol_idx ?? 0)) ?? $accounts->first();
            DB::table('instagram_settings')->where('idx', 1)->update([
                'last_idol_idx' => $next[0]->idx ?? null,
                'next_run_at' => $manual ? $settings->next_run_at : now('UTC')->addMinutes((int) $settings->interval_minutes),
                'last_error' => $next === null ? 'Instagram 주소가 있는 활성 아이돌이 없습니다.' : null,
            ]);
            return $next === null ? null : [$settings, $next[0], $next[1]];
        });
        if ($selection === null) {
            if ($manual) $this->error('Instagram 주소가 있는 활성 아이돌이 없거나 수집 설정을 확인할 수 없습니다.');
            return $manual ? self::FAILURE : self::SUCCESS;
        }
        [$settings, $idol, $username] = $selection;
        try {
            $token = Crypt::decryptString($settings->access_token_encrypted);
            $count = $collector->collect($settings, $idol, $username, $token);
            DB::table('instagram_settings')->where('idx', 1)->update(['last_success_at' => now('UTC'), 'last_error' => null]);
            $this->info($idol->name.': '.$count.'건 등록');
        } catch (\Throwable $exception) {
            $message = $exception instanceof \RuntimeException ? $exception->getMessage() : 'Instagram 수집 중 오류가 발생했습니다.';
            DB::table('instagram_settings')->where('idx', 1)->update(['last_error' => mb_substr($message, 0, 500)]);
            Log::warning('Instagram collection failed.', ['idol_idx' => $idol->idx, 'error' => $message]);
            $this->error($message);
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
