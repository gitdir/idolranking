<?php

namespace App\Console\Commands;

use App\Support\FanPostThumbnail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateFanPostThumbnails extends Command
{
    protected $signature = 'fan-posts:generate-thumbnails';
    protected $description = 'Generate missing 640px representative thumbnails from stored Fan Post originals';

    public function handle(): int
    {
        $created = 0;
        $skipped = 0;
        DB::table('fan_posts')
            ->where('media_type', 'image')
            ->whereNull('deleted_at')
            ->where('image_path', 'like', 'storage/fan-posts/%')
            ->select('idx', 'image_path')
            ->orderBy('idx')
            ->chunkById(100, function ($posts) use (&$created, &$skipped): void {
                foreach ($posts as $post) {
                    if (FanPostThumbnail::generate($post->image_path)) $created++;
                    else $skipped++;
                }
            }, 'idx');

        $this->info("썸네일 생성 또는 기존 파일 확인: {$created}건, 원본 부족·지원하지 않는 형식·오류: {$skipped}건");
        return self::SUCCESS;
    }
}
