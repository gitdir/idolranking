<?php

namespace App\Console\Commands;

use App\Support\AutomaticFanPostLanguageDetector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BackfillAutomaticFanPostLanguages extends Command
{
    protected $signature = 'fan-posts:backfill-import-languages';
    protected $description = 'Detect missing languages for imported Fan Posts without changing existing language codes';

    public function handle(AutomaticFanPostLanguageDetector $detector): int
    {
        $ledgers = array_values(array_filter(['instagram_imports', 'youtube_imports', 'scrape_imports'],
            fn (string $table): bool => Schema::hasTable($table)));
        if ($ledgers === []) {
            $this->warn('자동 수집 기록 테이블이 없습니다.');
            return self::SUCCESS;
        }

        $checked = 0;
        $updated = 0;
        $unresolved = 0;
        DB::table('fan_posts')->whereNull('language_code')->where('language_is_auto', 1)
            ->where(function ($query) use ($ledgers): void {
                foreach ($ledgers as $table) {
                    $query->orWhereIn('idx', DB::table($table)->select('fan_post_idx'));
                }
            })
            ->select('idx', 'content')->orderBy('idx')
            ->chunkById(50, function ($posts) use ($detector, &$checked, &$updated, &$unresolved): void {
                foreach ($posts as $post) {
                    $checked++;
                    $language = $detector->detect($post->content);
                    if ($language === null) {
                        $unresolved++;
                        $this->line("{$post->idx}: 언어를 확인할 수 없음");
                        continue;
                    }
                    $changed = DB::table('fan_posts')->where('idx', $post->idx)
                        ->whereNull('language_code')->where('language_is_auto', 1)
                        ->update(['language_code' => $language]);
                    $updated += $changed;
                    $this->line("{$post->idx}: {$language}".($changed ? '' : ' (이미 변경됨)'));
                }
            }, 'idx');

        $this->info("확인 {$checked}건, 갱신 {$updated}건, 미확인 {$unresolved}건, Google API 호출 {$detector->apiCallCount()}회");
        return self::SUCCESS;
    }
}
