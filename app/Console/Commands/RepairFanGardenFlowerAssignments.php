<?php

namespace App\Console\Commands;

use App\Support\FanGardenFlowerProducts;
use App\Support\FanGardenSeedProducts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RepairFanGardenFlowerAssignments extends Command
{
    protected $signature = 'fan-gardens:repair-flower-assignments {--dry-run}';

    protected $description = 'Repair active flowers assigned to unavailable or incomplete flower products';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $products = FanGardenFlowerProducts::catalog(includeAdminOnly: true)->keyBy('idx');
        $flowers = DB::table('fan_garden_flowers')->whereNull('deleted_at')->orderBy('idx')
            ->get(['idx', 'item_idx', 'seed_item_idx']);

        foreach ($flowers as $flower) {
            $product = $products->get($flower->item_idx);
            if ($product && $product->eligible_weight > 0 && FanGardenFlowerProducts::complete($product->stages)) {
                continue;
            }

            if ($dryRun) {
                $this->line("Flower {$flower->idx}: assignment {$flower->item_idx} needs repair");
                continue;
            }

            $replacement = DB::transaction(function () use ($flower): ?object {
                $current = DB::table('fan_garden_flowers')->where('idx', $flower->idx)
                    ->whereNull('deleted_at')->lockForUpdate()->first(['idx', 'item_idx', 'seed_item_idx']);
                if (!$current) return null;

                $product = FanGardenFlowerProducts::catalog(forPlanting: true, includeAdminOnly: true)
                    ->firstWhere('idx', $current->item_idx);
                if ($product && $product->eligible_weight > 0 && FanGardenFlowerProducts::complete($product->stages)) {
                    return null;
                }

                $selected = FanGardenSeedProducts::chooseFlowerForSeed((int) $current->seed_item_idx, true);
                if (!$selected) return null;

                DB::table('fan_garden_flowers')->where('idx', $current->idx)
                    ->where('item_idx', $current->item_idx)->whereNull('deleted_at')
                    ->update(['item_idx' => $selected->idx]);

                return $selected;
            }, 3);

            $this->line($replacement
                ? "Flower {$flower->idx}: assigned product {$replacement->idx}"
                : "Flower {$flower->idx}: deferred or already repaired");
        }

        return self::SUCCESS;
    }
}
