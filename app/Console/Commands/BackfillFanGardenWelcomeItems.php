<?php

namespace App\Console\Commands;

use App\Support\FanGarden;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class BackfillFanGardenWelcomeItems extends Command
{
    protected $signature = 'fan-gardens:backfill-welcome {--dry-run}';
    protected $description = 'Grant each enabled Welcome Item once to eligible existing garden owners';

    public function handle(): int
    {
        $query = DB::table('members as member')->join('fan_gardens as garden', 'garden.member_idx', '=', 'member.idx')
            ->where('member.member_level', '>', 0)->where('member.status', 'active')->whereNull('member.deleted_at')
            ->whereExists(FanGarden::pendingWelcomeItems('member.idx'));
        if ($this->option('dry-run')) {
            $this->info('Garden owners missing enabled Welcome Items: '.(clone $query)->count());
            return self::SUCCESS;
        }
        $granted = 0;
        $lastIdx = 0;
        do {
            $ids = (clone $query)->where('member.idx', '>', $lastIdx)->orderBy('member.idx')->limit(250)->pluck('member.idx');
            foreach ($ids as $id) {
                $granted += FanGarden::grantWelcomeItems((int) $id);
                $lastIdx = (int) $id;
            }
        } while ($ids->isNotEmpty());
        $this->info("Granted Welcome Items: {$granted}");
        return self::SUCCESS;
    }
}
