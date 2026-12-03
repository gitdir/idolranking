<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class FanGardenFlowerProducts
{
    public static function query(): Builder
    {
        return DB::table('fan_garden_items')->where('category_code', 'flowers')->where('item_type', 'flower');
    }

    public static function stages(?array $productIds = null): Builder
    {
        return DB::table('fan_garden_growth_images')->whereIn('growth_stage', FanGardenGrowthSettings::flowerImageStages())
            ->whereNotNull('item_idx')->when($productIds !== null, fn ($query) => $query->whereIn('item_idx', $productIds))
            ->orderBy('item_idx')->orderBy('growth_stage');
    }

    public static function complete(Collection $stages): bool
    {
        return $stages->count() === count(FanGardenGrowthSettings::flowerImageStages()) && $stages->every(fn ($stage) =>
            $stage->display_width >= 1 && $stage->display_width <= FanGarden::WIDTH
            && $stage->display_height >= 1 && $stage->display_height <= FanGarden::HEIGHT
            && preg_match('~\Afan-garden/flowers/[a-zA-Z0-9_/-]+\.webp\z~D', $stage->image_path)
            && Storage::disk('public')->exists($stage->image_path));
    }

    public static function hasPlantableImages(object $product, Collection $stages): bool
    {
        if (self::complete($stages)) {
            return true;
        }

        // 기존 시스템 꽃은 성장 그림이 등록되기 전에도 상품 기본 그림으로 표시할 수 있다.
        return str_starts_with($product->item_code, 'system-flower-')
            && (int) $product->display_width >= 1 && (int) $product->display_width <= FanGarden::WIDTH
            && (int) $product->display_height >= 1 && (int) $product->display_height <= FanGarden::HEIGHT
            && preg_match('~\Afan-garden/flowers/legacy/[a-zA-Z0-9_-]+\.webp\z~D', $product->image_path)
            && Storage::disk('public')->exists($product->image_path);
    }

    public static function catalog(bool $forPlanting = false, bool $includeAdminOnly = false): Collection
    {
        $items = self::query()->orderBy('idx');
        if (!$includeAdminOnly) $items->where('is_admin_only', 0);
        if ($forPlanting) {
            // 심기와 이미지 삭제는 같은 상품 행을 잠가 참조가 끊기지 않게 한다.
            $items->where('is_active', 1)->where('appearance_weight', '>', 0)->lockForUpdate();
        }
        $products = $items->get();
        $stages = self::stages($products->pluck('idx')->all());
        $images = ($forPlanting ? $stages->lockForUpdate() : $stages)->get()->groupBy('item_idx');

        return $products->each(function ($product) use ($images, $forPlanting): void {
            $product->stages = $images->get($product->idx, collect())->keyBy('growth_stage');
            $product->eligible_weight = $product->is_active && $product->appearance_weight > 0
                && ($forPlanting ? self::complete($product->stages) : self::hasPlantableImages($product, $product->stages))
                ? (int) $product->appearance_weight : 0;
        });
    }

    public static function choose(bool $includeAdminOnly = false): ?object
    {
        $products = self::catalog(forPlanting: true, includeAdminOnly: $includeAdminOnly);
        $total = $products->sum('eligible_weight');
        if ($total === 0) {
            return null;
        }

        // 1부터 총 가중치까지 균등 추첨한 뒤 상품별 구간에 배정한다.
        $draw = random_int(1, $total);
        return $products->first(function ($product) use (&$draw): bool {
            $draw -= $product->eligible_weight;
            return $draw <= 0;
        });
    }
}
