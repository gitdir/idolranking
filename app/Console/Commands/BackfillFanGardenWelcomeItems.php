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
            ->where(function ($query): void {
                $query->whereExists(FanGarden::pendingWelcomeItems('member.idx'))
                    ->orWhere(function ($query): void {
                        $query->where('garden.revision', 0)->whereNull('garden.title')
                            ->whereNull('garden.background_inventory_idx')
                            ->whereColumn('garden.created_at', 'garden.updated_at')
                            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fan_garden_placements as placed')
                                ->whereColumn('placed.garden_idx', 'garden.idx'))
                            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fan_garden_flowers as flower')
                                ->whereColumn('flower.garden_idx', 'garden.idx'))
                            ->whereExists(fn ($q) => $q->selectRaw('1')->from('fan_garden_items as item')
                                ->where('item.item_code', 'like', 'welcome-%')
                                ->where('item.item_type', 'placeable')->whereNull('item.deleted_at')
                                ->where('item.is_active', 1)->where('item.welcome_enabled', 1)
                                ->where('item.welcome_auto_place', 1)->where('item.is_on_sale', 0)
                                ->whereNull('item.duration_days')->where('item.image_path', '<>', '')
                                ->whereBetween('item.display_width', [1, FanGarden::WIDTH])
                                ->whereBetween('item.display_height', [1, FanGarden::HEIGHT])
                                ->whereNotExists(fn ($marker) => $marker->selectRaw('1')
                                    ->from('fan_garden_welcome_auto_placements as auto')
                                    ->whereColumn('auto.garden_idx', 'garden.idx')
                                    ->whereColumn('auto.item_idx', 'item.idx')));
                    });
            });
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
