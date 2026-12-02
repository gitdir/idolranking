<?php

namespace App\Console\Commands;

use App\Support\FanGarden;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillFanGardens extends Command
{
    protected $signature = 'fan-gardens:backfill {--dry-run}';

    protected $description = 'Create default gardens for existing non-withdrawn members without one';

    public function handle(): int
    {
        $missing = DB::table('members as member')
            ->leftJoin('fan_gardens as garden', 'garden.member_idx', '=', 'member.idx')
            ->where('member.member_level', '>', 0)
            ->whereNull('garden.idx');

        if ($this->option('dry-run')) {
            $this->info('Missing eligible gardens: '.(clone $missing)->count());
            return self::SUCCESS;
        }

        $created = 0;
        $lastIdx = 0;
        do {
            $members = (clone $missing)->where('member.idx', '>', $lastIdx)
                ->orderBy('member.idx')->limit(250)->pluck('member.idx');
            foreach ($members as $memberIdx) {
                DB::transaction(function () use ($memberIdx, &$created): void {
                    $member = DB::table('members')->where('idx', $memberIdx)
                        ->where('member_level', '>', 0)->lockForUpdate()->first(['idx']);
                    if ($member && !DB::table('fan_gardens')->where('member_idx', $memberIdx)->exists()) {
                        FanGarden::createDefault((int) $memberIdx);
                        $created++;
                    }
                });
                $lastIdx = (int) $memberIdx;
            }
        } while ($members->isNotEmpty());

        $this->info("Created gardens: {$created}; remaining: ".(clone $missing)->count());
        return self::SUCCESS;
    }
}
