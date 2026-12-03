<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class FanGardenSeedProducts
{
    public static function query(): \Illuminate\Database\Query\Builder
    {
        return DB::table('fan_garden_items')->where('category_code', 'flowers')->where('item_type', 'seed');
    }

    public static function validImage(object $seed): bool
    {
        return (int) $seed->display_width >= 1 && (int) $seed->display_width <= FanGarden::WIDTH
            && (int) $seed->display_height >= 1 && (int) $seed->display_height <= FanGarden::HEIGHT
            && ($seed->item_code === 'system-seed' || str_starts_with($seed->image_path, 'fan-garden/flowers/seeds/'.$seed->idx.'/'))
            && preg_match('~\Afan-garden/flowers/[a-zA-Z0-9_/-]+\.webp\z~D', $seed->image_path)
            && Storage::disk('public')->exists($seed->image_path);
    }

    /** @return array{seeds: Collection, flowers: Collection} */
    public static function catalog(bool $forPlanting = false, bool $includeAdminOnly = false): array
    {
        $seeds = self::query()->orderBy('idx');
        if (!$includeAdminOnly) $seeds->where('is_admin_only', 0);
        if ($forPlanting) $seeds->lockForUpdate();
        $seeds = $seeds->get();
        $flowers = FanGardenFlowerProducts::catalog($forPlanting, $includeAdminOnly);
        $multipliers = DB::table('fan_garden_seed_flower_weights')
            ->whereIn('seed_item_idx', $seeds->pluck('idx')->all())
            ->whereIn('flower_item_idx', $flowers->pluck('idx')->all())
            ->orderBy('seed_item_idx')->orderBy('flower_item_idx');
        if ($forPlanting) $multipliers->lockForUpdate();
        $multipliers = $multipliers->get()->groupBy('seed_item_idx');

        foreach ($seeds as $seed) {
            $overrides = $multipliers->get($seed->idx, collect())->pluck('multiplier', 'flower_item_idx');
            $seed->flowers = $flowers->map(function ($flower) use ($overrides): object {
                $flower = clone $flower;
                $flower->multiplier = (string) ($overrides->get($flower->idx) ?? '1.000');
                $units = (int) round((float) $flower->multiplier * 1000);
                $flower->effective_units = $flower->eligible_weight * $units;
                return $flower;
            });
            $seed->flower_weight_total = 0;
            foreach ($seed->flowers as $flower) {
                if ($seed->flower_weight_total > PHP_INT_MAX - $flower->effective_units) {
                    $seed->flower_weight_total = 0;
                    break;
                }
                $seed->flower_weight_total += $flower->effective_units;
            }
            $seed->eligible_weight = $seed->is_active && $seed->appearance_weight > 0
                && self::validImage($seed) && $seed->flower_weight_total > 0
                ? (int) $seed->appearance_weight : 0;
        }

        return compact('seeds', 'flowers');
    }

    /** @return array{object, object}|null */
    public static function choose(bool $includeAdminOnly = false): ?array
    {
        $seeds = self::catalog(forPlanting: true, includeAdminOnly: $includeAdminOnly)['seeds'];
        $seed = self::weighted($seeds, 'eligible_weight');
        if (!$seed) return null;
        $flower = self::weighted($seed->flowers, 'effective_units');
        return $flower ? [$seed, $flower] : null;
    }

    public static function chooseFlowerForSeed(int $seedItemIdx, bool $includeAdminOnly = false): ?object
    {
        $seeds = self::catalog(forPlanting: true, includeAdminOnly: $includeAdminOnly)['seeds'];
        $seed = $seeds->firstWhere('idx', $seedItemIdx);
        if (!$seed || !$seed->eligible_weight) return null;

        $flowers = $seed->flowers->filter(fn ($flower) =>
            FanGardenFlowerProducts::complete($flower->stages));

        return self::weighted($flowers, 'effective_units');
    }

    private static function weighted(Collection $items, string $field): ?object
    {
        $total = 0;
        foreach ($items as $item) {
            if ($total > PHP_INT_MAX - $item->{$field}) {
                return null;
            }
            $total += $item->{$field};
        }
        if ($total === 0) return null;
        $draw = random_int(1, $total);
        foreach ($items as $item) {
            $draw -= $item->{$field};
            if ($draw <= 0) return $item;
        }
        return null;
    }
}
