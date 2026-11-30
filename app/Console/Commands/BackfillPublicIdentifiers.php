<?php

namespace App\Console\Commands;

use App\Support\PublicIdentifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BackfillPublicIdentifiers extends Command
{
    protected $signature = 'public-ids:backfill';

    protected $description = 'Fill missing public idol slugs and Fan Post codes without changing assigned identifiers';

    public function handle(): int
    {
        if (! Schema::hasColumn('idols', 'slug') || ! Schema::hasColumn('fan_posts', 'fan_post_code')) {
            $this->error('Apply the nullable public identifier SQL patch first.');
            return self::FAILURE;
        }

        $idols = 0;
        DB::table('idols')->whereNull('slug')->orderBy('idx')->chunkById(250, function ($rows) use (&$idols): void {
            $groupIds = $rows->where('type', 'individual')->pluck('idx');
            $groupNames = $groupIds->isEmpty() ? collect() : DB::table('idol_group_members as gm')
                ->join('idols as g', 'g.idx', '=', 'gm.group_idx')
                ->whereIn('gm.individual_idx', $groupIds)
                ->whereNotNull('g.english_name')->where('g.english_name', '<>', '')
                ->orderByDesc('gm.group_idx')
                ->get(['gm.individual_idx', 'g.english_name'])->keyBy('individual_idx');

            foreach ($rows as $row) {
                PublicIdentifier::backfillIdol((int) $row->idx, $row->english_name, $row->type,
                    $groupNames->get($row->idx)?->english_name);
                $idols++;
            }
        }, 'idx');

        $posts = 0;
        DB::table('fan_posts')->whereNull('fan_post_code')->orderBy('idx')->chunkById(500, function ($rows) use (&$posts): void {
            foreach ($rows as $row) {
                PublicIdentifier::backfillFanPost((int) $row->idx);
                $posts++;
            }
        }, 'idx');

        $missingIdols = DB::table('idols')->whereNull('slug')->count();
        $missingPosts = DB::table('fan_posts')->whereNull('fan_post_code')->count();
        $this->info("Backfilled idols: {$idols}; Fan Posts: {$posts}; remaining: {$missingIdols}/{$missingPosts}.");

        return $missingIdols === 0 && $missingPosts === 0 ? self::SUCCESS : self::FAILURE;
    }
}
