<?php

namespace App\Console\Commands;

use App\Support\FanGarden;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class BackfillFanGardenWelcomeItems extends Command
{
    protected $signature = 'fan-gardens:backfill-welcome {--dry-run}';
    protected $description = 'Grant the current Welcome Item once to eligible existing garden owners';

    public function handle(): int
    {
        $query = DB::table('members as member')->join('fan_gardens as garden', 'garden.member_idx', '=', 'member.idx')
            ->where('member.member_level', '>', 0)->where('member.status', 'active')->whereNull('member.deleted_at')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('fan_garden_item_transactions as tx')
                ->whereColumn('tx.member_idx', 'member.idx')->where('tx.operation_key', 'like', 'fan_garden:welcome:%'));
        if ($this->option('dry-run')) {
            $this->info('Eligible without Welcome Item history: '.(clone $query)->count());
            return self::SUCCESS;
        }
        $granted = 0;
        $lastIdx = 0;
        do {
            $ids = (clone $query)->where('member.idx', '>', $lastIdx)->orderBy('member.idx')->limit(250)->pluck('member.idx');
            foreach ($ids as $id) {
                DB::transaction(function () use ($id, &$granted): void {
                    $member = DB::table('members')->where('idx', $id)->where('member_level', '>', 0)
                        ->where('status', 'active')->whereNull('deleted_at')->lockForUpdate()->first(['idx']);
                    if ($member && FanGarden::grantWelcomeItem((int) $id)) $granted++;
                });
                $lastIdx = (int) $id;
            }
        } while ($ids->isNotEmpty());
        $this->info("Granted Welcome Items: {$granted}");
        return self::SUCCESS;
    }
}
