<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class FanGarden
{
    public const WIDTH = 900;
    public const HEIGHT = 440;
    public const MIN_X = -450;
    public const MAX_X = 1350;
    public const MIN_Y = -220;
    public const MAX_Y = 660;
    public const MAX_FLOWERS = 3;

    public static function createDefault(int $memberIdx): void
    {
        DB::transaction(function () use ($memberIdx): void {
            $now = now('UTC');
            $created = DB::table('fan_gardens')->insertOrIgnore([
                'member_idx' => $memberIdx, 'created_at' => $now, 'updated_at' => $now,
            ]);
            if ($created) {
                self::grantWelcomeItems($memberIdx);
            }
        });
    }

    public static function pendingWelcomeItems(string $memberColumn): Builder
    {
        return DB::table('fan_garden_items as item')->where('item.item_type', 'placeable')
            ->whereNull('item.deleted_at')
            ->where('item.item_code', 'like', 'welcome-%')->where('item.is_active', 1)
            ->where('item.welcome_enabled', 1)->where('item.is_on_sale', 0)->whereNull('item.duration_days')
            ->where('item.image_path', '<>', '')->whereBetween('item.display_width', [1, self::WIDTH])
            ->whereBetween('item.display_height', [1, self::HEIGHT])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('fan_garden_item_transactions as tx')
                ->whereColumn('tx.member_idx', $memberColumn)->whereColumn('tx.item_idx', 'item.idx')
                ->where('tx.transaction_type', 'acquire')->where('tx.acquisition_reason', 'welcome'));
    }

    public static function grantWelcomeItems(int $memberIdx): int
    {
        return DB::transaction(function () use ($memberIdx): int {
            $member = self::accessibleMembers()->where('members.idx', $memberIdx)->lockForUpdate()->first(['idx']);
            if (!$member) {
                return 0;
            }
            $garden = DB::table('fan_gardens')->where('member_idx', $memberIdx)->lockForUpdate()->first();
            if (!$garden) {
                return 0;
            }

            $items = DB::table('fan_garden_items as item')->where('item.item_type', 'placeable')
                ->whereNull('item.deleted_at')->where('item.item_code', 'like', 'welcome-%')
                ->where('item.is_active', 1)->where('item.welcome_enabled', 1)
                ->where('item.is_on_sale', 0)->whereNull('item.duration_days')
                ->where('item.image_path', '<>', '')
                ->whereBetween('item.display_width', [1, self::WIDTH])
                ->whereBetween('item.display_height', [1, self::HEIGHT])
                ->orderBy('item.sort_order')->orderBy('item.idx')->get(['item.*']);
            if ($items->isEmpty()) {
                return 0;
            }
            // 과거 배치가 삭제되어도 리비전과 사용 이력을 확인해 빈 정원을 초기 상태로 오인하지 않는다.
            $canPlace = (int) $garden->revision === 0 && $garden->title === null
                && $garden->background_inventory_idx === null
                && (string) $garden->created_at === (string) $garden->updated_at
                && DB::table('fan_garden_placements')->where('garden_idx', $garden->idx)->doesntExist()
                && DB::table('fan_garden_flowers')->where('garden_idx', $garden->idx)->doesntExist();
            $center = $items->where('welcome_auto_place', 1)->count() === 1;
            $placed = [];
            $granted = 0;
            $now = now('UTC');
            foreach ($items as $item) {
                $itemIdx = (int) $item->idx;
                $history = DB::table('fan_garden_item_transactions')->where('member_idx', $memberIdx)
                    ->where('item_idx', $itemIdx);
                $welcomeGranted = (clone $history)->where('transaction_type', 'acquire')
                    ->where('acquisition_reason', 'welcome')->exists();
                $owned = DB::table('fan_garden_inventory')->where('member_idx', $memberIdx)
                    ->where('item_idx', $itemIdx)->orderBy('idx')->get();
                $inventory = $owned->first(fn ($row) => $row->deleted_at === null
                    && $row->expired_at === null && ($row->expires_at === null || $row->expires_at > $now));
                // 삭제·만료 기록이 있으면 재지급하지 않는다. 기존 소유품은 그대로 재사용한다.
                if (!$inventory && ($welcomeGranted || $owned->isNotEmpty() || (clone $history)->exists())) {
                    continue;
                }
                $inventoryIdx = $inventory ? (int) $inventory->idx
                    : self::recordWelcomeGrant($memberIdx, $itemIdx);
                if ($inventoryIdx === null) {
                    continue;
                }
                if (!$inventory) {
                    $granted++;
                }
                $width = (int) $item->display_width;
                $height = (int) $item->display_height;
                $alreadyPlaced = DB::table('fan_garden_welcome_auto_placements')
                    ->where('garden_idx', $garden->idx)->where('item_idx', $itemIdx)->exists();
                $position = $canPlace && $item->welcome_auto_place && !$alreadyPlaced
                    && (!$inventory || $inventory->activated_at === null)
                    && count($placed) < FanGardenCapacity::placed()
                    ? self::welcomePosition($width, $height, $placed, $center) : null;
                if ($position === null) {
                    continue;
                }
                [$left, $top] = $position;
                DB::table('fan_garden_placements')->insert([
                    'garden_idx' => $garden->idx, 'inventory_idx' => $inventoryIdx,
                    'position_x' => $left + $width / 2, 'position_y' => $top + $height,
                    'flip_x' => 0, 'rotation_angle' => 0, 'z_index' => count($placed),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('fan_garden_welcome_auto_placements')->insert([
                    'garden_idx' => $garden->idx, 'item_idx' => $itemIdx,
                    'inventory_idx' => $inventoryIdx, 'placed_at' => $now,
                ]);
                $placed[] = [$left, $top, $left + $width, $top + $height];
                DB::table('fan_garden_inventory')->where('idx', $inventoryIdx)->update(['activated_at' => $now]);
            }
            if ($placed) {
                DB::table('fan_gardens')->where('idx', $garden->idx)
                    ->update(['revision' => DB::raw('revision + 1'), 'updated_at' => $now]);
            }
            return $granted;
        });
    }

    private static function welcomePosition(int $width, int $height, array $placed, bool $center): ?array
    {
        if ($center) {
            return [(self::WIDTH - $width) / 2, (self::HEIGHT - $height) / 2];
        }

        $lefts = [self::MIN_X, ...array_column($placed, 2)];
        $tops = [self::MIN_Y, ...array_column($placed, 3)];
        sort($lefts, SORT_NUMERIC);
        sort($tops, SORT_NUMERIC);
        foreach ($tops as $top) {
            foreach ($lefts as $left) {
                $right = $left + $width;
                $bottom = $top + $height;
                if ($right > self::MAX_X || $bottom > self::MAX_Y) {
                    continue;
                }
                foreach ($placed as [$otherLeft, $otherTop, $otherRight, $otherBottom]) {
                    if ($left < $otherRight && $right > $otherLeft && $top < $otherBottom && $bottom > $otherTop) {
                        continue 2;
                    }
                }
                return [$left, $top];
            }
        }
        return null;
    }

    // 호출자는 회원 행 잠금과 트랜잭션을 보유한다. 자리가 없으면 이력 없이 건너뛰어 재시도할 수 있다.
    public static function recordWelcomeGrant(int $memberIdx, int $itemIdx, ?int $adminIdx = null): ?int
    {
        $now = now('UTC');
        $ownedCount = self::availableInventory(DB::table('fan_garden_inventory as inv')
            ->where('inv.member_idx', $memberIdx), $now)->count();
        if ($ownedCount >= FanGardenCapacity::inventory()) {
            return null;
        }
        $inventoryIdx = DB::table('fan_garden_inventory')->insertGetId([
            'member_idx' => $memberIdx, 'item_idx' => $itemIdx, 'acquisition_type' => 'welcome',
            'duration_days' => null, 'acquired_at' => $now,
        ]);
        DB::table('fan_garden_item_transactions')->insert([
            'member_idx' => $memberIdx, 'actor_member_idx' => $adminIdx, 'item_idx' => $itemIdx,
            'inventory_idx' => $inventoryIdx, 'transaction_type' => 'acquire', 'heart_amount' => 0,
            'acquisition_reason' => $adminIdx === null ? 'welcome' : 'admin_test_welcome',
            'operation_key' => $adminIdx === null
                ? "fan_garden:welcome:{$memberIdx}:{$itemIdx}" : "fan_garden:welcome_test:{$inventoryIdx}",
            'created_at' => $now,
        ]);
        return $inventoryIdx;
    }

    private const RANDOM_GARDEN_LIMIT = 100;

    public static function accessibleMembers(): Builder
    {
        return DB::table('members')->where('members.status', 'active')
            ->where('members.member_level', '>', 0)->whereNull('members.deleted_at');
    }

    public function randomCandidates(array $excludedCodes = []): Collection
    {
        return self::accessibleMembers()
            ->join('fan_gardens as garden', 'garden.member_idx', '=', 'members.idx')
            ->leftJoin('fan_garden_placements as placement', 'placement.garden_idx', '=', 'garden.idx')
            ->leftJoin('fan_garden_flowers as flower', fn ($join) => $join
                ->on('flower.idx', '=', 'placement.flower_idx')->on('flower.garden_idx', '=', 'garden.idx')
                ->whereNull('flower.deleted_at'))
            ->leftJoin('fan_garden_items as flower_item', fn ($join) => $join
                ->on('flower_item.idx', '=', 'flower.item_idx')->where('flower_item.item_type', 'flower'))
            ->leftJoin('fan_garden_inventory as inv', function ($join) {
                $join->on('inv.idx', '=', 'placement.inventory_idx')->on('inv.member_idx', '=', 'members.idx');
                $this->availableInventory($join, now('UTC'));
            })
            ->leftJoin('fan_garden_items as decoration', fn ($join) => $join
                ->on('decoration.idx', '=', 'inv.item_idx')->where('decoration.item_type', 'placeable')
                ->whereBetween('decoration.display_width', [1, self::WIDTH])
                ->whereBetween('decoration.display_height', [1, self::HEIGHT]))
            ->where('members.member_level', '<>', 10)
            ->whereNotIn('members.member_code', $excludedCodes)
            ->groupBy('members.idx', 'members.member_code')
            // Stage-one seeds are placements of flower instances.
            ->orderByRaw('COUNT(CASE WHEN flower_item.idx IS NOT NULL OR decoration.idx IS NOT NULL THEN 1 END) DESC')
            ->orderBy('members.idx')
            ->limit(self::RANDOM_GARDEN_LIMIT)
            ->pluck('members.member_code');
    }

    public static function isAdmin(?object $member): bool
    {
        return $member !== null && (int) $member->member_level === 10 && (int) $member->is_dummy === 0;
    }
    public static function growthStage(int $hearts): int
    {
        $stage = 1;
        $rate = FanGardenGrowthSettings::rate();
        foreach (FanGardenGrowthSettings::thresholds() as $candidate => $threshold) {
            if ($hearts >= $threshold * $rate) {
                $stage = $candidate;
            }
        }
        return $stage;
    }

    public function updateGrowthAfterVote(int $ownerIdx, int $idolIdx): void
    {
        $gardenIdx = DB::table('fan_gardens')->where('member_idx', $ownerIdx)->value('idx');
        if ($gardenIdx === null) {
            return;
        }
        $flower = DB::table('fan_garden_flowers')->where('garden_idx', $gardenIdx)
            ->where('idol_idx', $idolIdx)->whereNull('deleted_at')->lockForUpdate()
            ->first(['idx', 'garden_idx', 'growth_stage']);
        if (!$flower) {
            return;
        }

        $hearts = $this->growthHearts($ownerIdx, $idolIdx, $flower->garden_idx);
        $stage = self::growthStage($hearts);
        if ((int) $flower->growth_stage < $stage) {
            DB::table('fan_garden_flowers')->where('idx', $flower->idx)->whereNull('deleted_at')
                ->update(['growth_stage' => $stage]);
        }
    }

    private function growthHearts(int $ownerIdx, int $idolIdx, ?int $gardenIdx = null): int
    {
        $gardenIdx ??= DB::table('fan_gardens')->where('member_idx', $ownerIdx)->value('idx');
        $total = (int) DB::table('idol_votes')->where('member_idx', $ownerIdx)->where('idol_idx', $idolIdx)
            ->sum('heart_amount');
        $baseline = $gardenIdx === null ? null : DB::table('fan_garden_flowers')
            ->where('garden_idx', $gardenIdx)->where('idol_idx', $idolIdx)
            ->whereNotNull('deleted_at')->whereNotNull('replant_vote_baseline')
            ->orderByDesc('deleted_at')->orderByDesc('idx')->value('replant_vote_baseline');
        return max(0, $total - (int) $baseline);
    }

    private function reconcileGrowth(int $ownerIdx, int $gardenIdx): void
    {
        $flowers = DB::table('fan_garden_flowers')->where('garden_idx', $gardenIdx)
            ->whereNull('deleted_at')->orderBy('idx')->get(['idx', 'idol_idx', 'growth_stage']);
        if ($flowers->isEmpty()) {
            return;
        }
        $idolIds = $flowers->pluck('idol_idx')->all();
        $votes = DB::table('idol_votes')->where('member_idx', $ownerIdx)->whereIn('idol_idx', $idolIds)
            ->groupBy('idol_idx')->selectRaw('idol_idx, SUM(heart_amount) AS hearts')->pluck('hearts', 'idol_idx');
        $baselines = DB::table('fan_garden_flowers')->where('garden_idx', $gardenIdx)
            ->whereIn('idol_idx', $idolIds)->whereNotNull('deleted_at')->whereNotNull('replant_vote_baseline')
            ->orderByDesc('deleted_at')->orderByDesc('idx')->get(['idol_idx', 'replant_vote_baseline'])
            ->unique('idol_idx')->pluck('replant_vote_baseline', 'idol_idx');
        foreach ($flowers as $flower) {
            $hearts = max(0, (int) $votes->get($flower->idol_idx) - (int) $baselines->get($flower->idol_idx));
            $stage = self::growthStage($hearts);
            if ((int) $flower->growth_stage < $stage) {
                DB::table('fan_garden_flowers')->where('idx', $flower->idx)->whereNull('deleted_at')
                    ->where('growth_stage', $flower->growth_stage)->update(['growth_stage' => $stage]);
            }
        }
    }

    public function topVoted(int $ownerIdx): Collection
    {
        return $this->affectionTargets($ownerIdx)->orderByDesc('hearts')->orderBy('i.idx')->limit(5)->get();
    }

    public function topAffectionTargets(int $ownerIdx): Collection
    {
        return DB::query()->fromSub($this->affectionTargets($ownerIdx), 'targets')
            ->whereIn('type', ['individual', 'group'])
            ->orderByRaw('CASE WHEN hearts > COALESCE(affection_baseline, 0) THEN hearts - COALESCE(affection_baseline, 0) ELSE 0 END DESC')
            ->orderBy('idx')->limit(3)->get();
    }

    public function affectionFlowerPreviews(int $ownerIdx, array $idolIds): Collection
    {
        if ($idolIds === []) {
            return collect();
        }

        return DB::table('fan_garden_flowers as flower')
            ->join('fan_gardens as garden', 'garden.idx', '=', 'flower.garden_idx')
            ->join('fan_garden_items as item', 'item.idx', '=', 'flower.item_idx')
            ->leftJoin('fan_garden_growth_images as growth', fn ($join) => $join
                ->on('growth.item_idx', '=', 'flower.item_idx')
                ->whereRaw('growth.growth_stage = CASE WHEN flower.growth_stage < ? THEN flower.growth_stage + 1 ELSE ? END',
                    [FanGardenGrowthSettings::MAX_STAGE, FanGardenGrowthSettings::MAX_STAGE]))
            ->where('garden.member_idx', $ownerIdx)->whereIn('flower.idol_idx', $idolIds)
            ->whereNull('flower.deleted_at')->orderBy('flower.idx')
            ->get(['flower.idol_idx', 'growth.image_path as growth_image_path', 'item.image_path as item_image_path', 'item.category_code'])
            ->unique('idol_idx')->mapWithKeys(fn ($flower) => [$flower->idol_idx =>
                $this->image((object) ['image_path' => $flower->growth_image_path ?? $flower->item_image_path,
                    'category_code' => $flower->category_code])
                ?? $this->image((object) ['image_path' => $flower->item_image_path,
                    'category_code' => $flower->category_code])
            ]);
    }

    private function affectionTargets(int $ownerIdx): \Illuminate\Database\Query\Builder
    {
        $flowers = DB::table('fan_garden_flowers as flower')
            ->join('fan_gardens as garden', 'garden.idx', '=', 'flower.garden_idx')
            ->where('garden.member_idx', $ownerIdx)->whereColumn('flower.idol_idx', 'i.idx');

        return DB::table('idol_votes as v')->join('idols as i', 'i.idx', '=', 'v.idol_idx')
            ->where('v.member_idx', $ownerIdx)->where('i.status', 'active')
            ->groupBy('i.idx', 'i.slug', 'i.type', 'i.english_name', 'i.name', 'i.image_path')
            ->select(['i.idx', 'i.slug', 'i.type', 'i.name', 'i.english_name', 'i.image_path'])
            ->selectRaw('SUM(v.heart_amount) AS hearts')
            ->selectSub((clone $flowers)->whereNotNull('flower.deleted_at')->whereNotNull('flower.replant_vote_baseline')
                ->orderByDesc('flower.deleted_at')->orderByDesc('flower.idx')->limit(1)->select('flower.replant_vote_baseline'), 'affection_baseline')
            ->selectSub((clone $flowers)->whereNull('flower.deleted_at')->limit(1)->select('flower.idx'), 'active_flower_idx');
    }

    public function affection(object $target, bool $canPlant, bool $canTestPlanting = false): array
    {
        $hearts = max(0, (int) $target->hearts - (int) $target->affection_baseline);
        $rate = FanGardenGrowthSettings::rate();
        $plantingHearts = FanGardenGrowthSettings::requiredHearts(1);
        $degrees = rtrim(rtrim(number_format($hearts / $rate, 2), '0'), '.');
        $label = $degrees.'° / '.number_format(FanGardenGrowthSettings::thresholds()[1]).'°';

        return [
            'hearts' => $hearts,
            'label' => $label,
            'progress' => min(100, $hearts / $plantingHearts * 100),
            'can_plant' => $canPlant && $target->active_flower_idx === null && ($canTestPlanting || $hearts >= $plantingHearts),
        ];
    }

    public function plantTargets(int $ownerIdx): Collection
    {
        return $this->eligibleTargets($ownerIdx)->orderBy('english_name')->orderBy('idx')
            ->get(['idx', 'name', 'english_name']);
    }

    private function eligibleTargets(int $ownerIdx): \Illuminate\Database\Query\Builder
    {
        return DB::table('idols')->where('status', 'active')->whereIn('type', ['individual', 'group'])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('fan_garden_flowers as flower')
                ->join('fan_gardens as garden', 'garden.idx', '=', 'flower.garden_idx')
                ->where('garden.member_idx', $ownerIdx)->whereColumn('flower.idol_idx', 'idols.idx')
                ->whereNull('flower.deleted_at'));
    }

    public function plant(int $ownerIdx, int $idolIdx): void
    {
        DB::transaction(function () use ($ownerIdx, $idolIdx): void {
            $owner = DB::table('members')->where('idx', $ownerIdx)->where('status', 'active')
                ->where('member_level', '>', 0)->whereNull('deleted_at')->lockForUpdate()->first(['idx', 'member_level', 'is_dummy']);
            abort_unless($owner, 403);
            $isAdmin = self::isAdmin($owner);
            $garden = DB::table('fan_gardens')->where('member_idx', $ownerIdx)->lockForUpdate()->first();
            $flowers = $this->flowers($garden?->idx);
            // 회원 행 잠금 아래에서 모든 꽃과 일반 소품 배치를 함께 센다.
            $placedCount = $garden ? DB::table('fan_garden_placements')->where('garden_idx', $garden->idx)->count() : 0;
            if ($placedCount >= FanGardenCapacity::placed()) {
                throw ValidationException::withMessages(['idol_idx' => __('fan_garden.placement_full', ['limit' => FanGardenCapacity::placed()])]);
            }
            $target = $this->eligibleTargets($ownerIdx)->where('idx', $idolIdx)->lockForUpdate()->first(['name', 'english_name']);
            if (!$target || $flowers->count() >= self::MAX_FLOWERS) {
                throw ValidationException::withMessages(['idol_idx' => __('fan_garden.plant_unavailable')]);
            }
            if (!$isAdmin) {
                $affection = (clone $this->affectionTargets($ownerIdx))->where('i.idx', $idolIdx)->first();
                if (!$affection || !$this->affection($affection, true)['can_plant']) {
                    throw ValidationException::withMessages(['idol_idx' => __('fan_garden.plant_unavailable')]);
                }
            }

            $now = now('UTC');
            $gardenIdx = $garden?->idx ?? DB::table('fan_gardens')->insertGetId([
                'member_idx' => $ownerIdx, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $selection = FanGardenSeedProducts::choose(includeAdminOnly: $isAdmin);
            if ($selection === null) {
                throw ValidationException::withMessages(['idol_idx' => __('fan_garden.plant_unavailable')]);
            }
            [$seed, $definition] = $selection;
            $growthStage = self::growthStage($this->growthHearts($ownerIdx, $idolIdx, $gardenIdx));
            $flowerIdx = DB::table('fan_garden_flowers')->insertGetId([
                'garden_idx' => $gardenIdx, 'idol_idx' => $idolIdx, 'item_idx' => $definition->idx,
                'seed_item_idx' => $seed->idx,
                'name' => mb_substr($target->name ?: (string) $target->english_name, 0, 100),
                'species_code' => $definition->flower_species_code ?? '', 'color_code' => $definition->flower_color_code ?? '',
                'rarity_code' => '', 'growth_stage' => $growthStage, 'planted_at' => $now,
            ]);
            $placements = DB::table('fan_garden_placements')->where('garden_idx', $gardenIdx);
            $occupied = (clone $placements)->whereNotNull('flower_idx')->pluck('position_x');
            $halfWidth = $definition->display_width / 2;
            $x = collect([450, 340, 560])->map(fn ($slot) => min(self::MAX_X - $halfWidth, max(self::MIN_X + $halfWidth, $slot)))
                ->sortByDesc(fn ($slot) => $occupied->map(fn ($x) => abs($x - $slot))->min() ?? self::WIDTH)->first();
            DB::table('fan_garden_placements')->insert([
                'garden_idx' => $gardenIdx, 'flower_idx' => $flowerIdx, 'position_x' => $x, 'position_y' => max(330, $definition->display_height),
                'z_index' => ((clone $placements)->max('z_index') ?? -1) + 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('fan_gardens')->where('idx', $gardenIdx)->increment('revision', 1, ['updated_at' => $now]);
            AdminActivityLogger::record($ownerIdx, 'fan_garden_planted', 'fan_garden', $gardenIdx);
        }, 3);
    }

    public function systemItems(bool $includeAdminOnly = false): Collection
    {
        return $this->localizedItems()
            ->where(fn ($query) => $query->where('item.item_code', 'system-seed')->orWhere(fn ($flowers) =>
                $flowers->where('item.item_type', 'flower')->where('item.category_code', 'flowers')))
            ->when(!$includeAdminOnly, fn ($query) => $query->where('item.is_admin_only', 0))
            ->orderBy('item.sort_order')->orderBy('item.idx')
            ->get(['item.*', DB::raw(FanGardenProductNames::expression().' AS catalog_name')])->keyBy('item_code');
    }

    public function flowerInformation(int $ownerIdx, array $items, IdolLocalizationResolver $localizations): array
    {
        $placedFlowers = collect($items)->where('grounded', true)->keyBy(fn ($item) => (int) substr($item['key'], 7));
        $ids = $placedFlowers->keys();
        if ($ids->isEmpty()) {
            return [];
        }
        $flowers = DB::table('fan_garden_flowers')->whereIn('idx', $ids)->whereNull('deleted_at')->orderBy('idx')
            ->get(['idx', 'garden_idx', 'idol_idx', 'name', 'growth_stage', 'planted_at']);
        if ($flowers->isEmpty()) {
            return [];
        }
        $idolIds = $flowers->pluck('idol_idx')->unique();
        $idols = DB::table('idols')->whereIn('idx', $idolIds)->orderBy('idx')->get(['idx', 'name', 'english_name']);
        $groups = DB::table('idol_group_members as membership')->join('idols as idol_group', 'idol_group.idx', '=', 'membership.group_idx')
            ->whereIn('membership.individual_idx', $idolIds)->where('idol_group.status', 'active')
            ->orderBy('membership.individual_idx')->orderBy('membership.group_idx')
            ->get(['membership.individual_idx', 'idol_group.idx', 'idol_group.name', 'idol_group.english_name']);
        $groupsByIdol = $groups->groupBy('individual_idx');
        $names = $localizations->resolveMany($idols->concat($groups)->unique('idx'));
        $votes = DB::table('idol_votes')->where('member_idx', $ownerIdx)->whereIn('idol_idx', $idolIds)
            ->groupBy('idol_idx')->selectRaw('idol_idx, SUM(heart_amount) AS hearts')->pluck('hearts', 'idol_idx');
        $baselines = DB::table('fan_garden_flowers as flower')
            ->join('fan_gardens as garden', 'garden.idx', '=', 'flower.garden_idx')
            ->where('garden.member_idx', $ownerIdx)->whereIn('flower.idol_idx', $idolIds)
            ->whereNotNull('flower.deleted_at')->whereNotNull('flower.replant_vote_baseline')
            ->orderByDesc('flower.deleted_at')->orderByDesc('flower.idx')
            ->get(['flower.idol_idx', 'flower.replant_vote_baseline'])
            ->unique('idol_idx')->pluck('replant_vote_baseline', 'idol_idx');
        $thresholds = FanGardenGrowthSettings::thresholds();
        $rate = FanGardenGrowthSettings::rate();
        $today = BusinessTime::now()->startOfDay();
        $degrees = static fn (int $hearts): string => rtrim(rtrim(number_format($hearts / $rate, 2), '0'), '.').'°';

        return $flowers->mapWithKeys(function (object $flower) use ($names, $groupsByIdol, $votes, $baselines, $thresholds, $today, $degrees, $rate, $placedFlowers): array {
            $stage = max(1, min(FanGardenGrowthSettings::MAX_STAGE, (int) $flower->growth_stage));
            $next = $thresholds[$stage + 1] ?? null;
            $hearts = max(0, (int) $votes->get($flower->idol_idx) - (int) $baselines->get($flower->idol_idx));
            $plantedDay = CarbonImmutable::parse($flower->planted_at, 'UTC')->setTimezone(BusinessTime::ZONE)->startOfDay();
            $days = max(0, (int) $plantedDay->diffInDays($today));
            $group = $groupsByIdol->get($flower->idol_idx)?->first();

            return [(string) $flower->idx => [
                'nickname' => $flower->name,
                'idol' => $names[$flower->idol_idx]['name'] ?? '',
                'group' => $group ? $names[$group->idx]['name'] : null,
                'duration' => trans_choice('fan_garden.flower_duration', min($days, 2), ['days' => $days]),
                'stage' => ($placedFlowers[$flower->idx]['product_name'] ?? __('fan_garden.growth_stage_'.$stage))
                    .($next === null ? '' : ' '.$stage.'/'.FanGardenGrowthSettings::MAX_STAGE),
                'affection' => $degrees($hearts),
                'next' => $next === null ? null : number_format($next).'°',
                'progress' => $next === null ? null : min(100, $hearts / ($next * $rate) * 100),
            ]];
        })->all();
    }

    public function renameFlower(int $ownerIdx, int $flowerIdx, string $nickname): void
    {
        DB::transaction(function () use ($ownerIdx, $flowerIdx, $nickname): void {
            $owner = DB::table('members')->where('idx', $ownerIdx)->where('status', 'active')
                ->where('member_level', '>', 0)->whereNull('deleted_at')->lockForUpdate()->first(['idx']);
            abort_unless($owner, 404);
            $gardenIdx = DB::table('fan_gardens')->where('member_idx', $ownerIdx)->value('idx');
            abort_unless($gardenIdx, 404);
            $flower = DB::table('fan_garden_flowers')->where('idx', $flowerIdx)
                ->where('garden_idx', $gardenIdx)->whereNull('deleted_at');
            abort_unless($flower->exists(), 404);
            $flower->update(['name' => $nickname]);
        }, 3);
    }

    public function itemImage(?object $item): ?string
    {
        return $item ? $this->image($item) : null;
    }

    public function shopProducts(bool $includeAdminOnly = false): Collection
    {
        $now = CarbonImmutable::now('UTC');
        $newSince = $now->subDays(7);

        return $this->saleProducts($this->localizedItems(), $includeAdminOnly)
            ->orderByDesc('item.created_at')->orderByDesc('item.idx')
            ->select(['item.*', DB::raw('COALESCE('.FanGardenProductNames::expression().', item.item_code) AS name')])
            ->selectSub($this->limitedSalesCount(), 'sold_quantity')
            ->get()
            ->map(fn ($item) => [
                'is_new' => $item->created_at !== null
                    && CarbonImmutable::parse($item->created_at, 'UTC')->greaterThan($newSince)
                    && CarbonImmutable::parse($item->created_at, 'UTC')->lessThanOrEqualTo($now),
                'id' => (int) $item->idx, 'category' => in_array($item->category_code, config('fan_garden.product_categories'), true)
                    ? $item->category_code : 'others', 'name' => $item->name,
                'image' => $this->image($item), 'price' => (int) $item->heart_price,
                'released_at' => (string) $item->created_at,
                'duration_days' => $item->duration_days === null ? null : (int) $item->duration_days,
            ] + $this->stock($item))->filter(fn ($item) => $item['image'] !== null)->values();
    }

    public static function realPurchases(string $alias = 'fan_garden_item_transactions'): Builder
    {
        return DB::table('fan_garden_item_transactions as '.$alias)->where($alias.'.transaction_type', 'acquire')
            ->where($alias.'.acquisition_reason', 'purchase');
    }

    public static function successfulSales(): Builder
    {
        return self::realPurchases()->whereNotExists(fn ($query) => $query->selectRaw('1')
            ->from('fan_garden_item_refunds as refund')
            ->whereColumn('refund.purchase_transaction_idx', 'fan_garden_item_transactions.idx'));
    }

    public function shopStock(bool $includeAdminOnly = false): Collection
    {
        return $this->saleProducts(DB::table('fan_garden_items as item'), $includeAdminOnly)
            ->select(['item.idx', 'item.sales_limit', 'item.is_admin_only'])->selectSub($this->limitedSalesCount(), 'sold_quantity')
            ->orderBy('item.idx')->get()->keyBy('idx')->map(fn ($item) => $this->stock($item));
    }

    private function limitedSalesCount(): Builder
    {
        return self::successfulSales()->selectRaw('COUNT(*)')->whereColumn('item_idx', 'item.idx')
            ->where('item.sales_limit', '>', 0)->where('item.is_admin_only', 0);
    }

    private function stock(object $item, ?int $sold = null): array
    {
        $limit = $item->is_admin_only ? 0 : (int) $item->sales_limit;
        return [
            'sales_limit' => $limit,
            'remaining_quantity' => $limit === 0 ? null : max(0, $limit - ($sold ?? (int) $item->sold_quantity)),
        ];
    }

    private function saleProducts(Builder $query, bool $includeAdminOnly): Builder
    {
        return $query->whereIn('item.item_type', ['placeable', 'background'])
            ->whereNull('item.deleted_at')
            ->where('item.item_code', 'not like', 'welcome-%')
            ->where('item.is_active', 1)->where('item.is_on_sale', 1)
            ->when(!$includeAdminOnly, fn ($query) => $query->where('item.is_admin_only', 0));
    }

    public function purchase(int $memberIdx, int $itemIdx, int $quotedPrice, ?int $quotedDuration, string $requestKey): array
    {
        return DB::transaction(function () use ($memberIdx, $itemIdx, $quotedPrice, $quotedDuration, $requestKey): array {
            // 투표·정원 편집과 같은 회원 행을 먼저 잠가 잔액 변경과 중복 요청을 직렬화한다.
            $member = DB::table('members')->where('idx', $memberIdx)->where('member_level', '>', 0)
                ->where('status', 'active')->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($member, 401, __('ui.sign_in'));
            $isAdmin = self::isAdmin($member);

            $operation = 'fan_garden:purchase:'.$memberIdx.':'.strtolower($requestKey);
            $previous = DB::table('fan_garden_item_transactions')->where('operation_key', $operation)->lockForUpdate()->first();
            $balance = (int) $member->heart_balance;
            if ($previous) {
                abort_if(DB::table('fan_garden_item_refunds')->where('purchase_transaction_idx', $previous->idx)->exists(),
                    409, __('fan_garden.shop_changed'));
                abort_unless((int) $previous->item_idx === $itemIdx && (int) $previous->heart_amount === $quotedPrice,
                    409, __('fan_garden.shop_changed'));
                $inventoryIdx = (int) $previous->inventory_idx;
                $item = DB::table('fan_garden_items as item')->select(['item.idx', 'item.sales_limit', 'item.is_admin_only'])
                    ->selectSub($this->limitedSalesCount(), 'sold_quantity')->where('item.idx', $itemIdx)->first();
                abort_unless($item && (!$item->is_admin_only || $isAdmin), 409, __('fan_garden.shop_changed'));
                $stock = $this->stock($item);
            } else {
                // 상품을 잠근 뒤 확인 당시 조건을 비교하고, 서버 가격으로만 차감한다.
                $item = $this->saleProducts(DB::table('fan_garden_items as item'), $isAdmin)->where('item.idx', $itemIdx)
                    ->lockForUpdate()->first();
                abort_unless($item && $this->image($item), 409, __('fan_garden.shop_changed'));
                $price = (int) $item->heart_price;
                $duration = $item->duration_days === null ? null : (int) $item->duration_days;
                abort_unless($price === $quotedPrice && $duration === $quotedDuration, 409, __('fan_garden.shop_changed'));
                // The locking count is a current read even if the idempotency lookup opened an older snapshot.
                $limited = !$item->is_admin_only && $item->sales_limit > 0;
                $sold = $limited
                    ? self::successfulSales()->where('item_idx', $itemIdx)->lockForUpdate()->count() : 0;
                if ($limited && $sold >= $item->sales_limit) {
                    abort(response()->json(['message' => __('fan_garden.shop_sold_out_error'), 'stock' => $this->stock($item, $sold)], 409));
                }
                // 구매 수량은 현재 한 건당 한 개이며, 같은 회원의 구매는 회원 행 잠금으로 직렬화한다.
                $ownedCount = self::availableInventory(DB::table('fan_garden_inventory as inv')
                    ->where('inv.member_idx', $memberIdx), now('UTC'))->count();
                abort_if($ownedCount >= FanGardenCapacity::inventory(), 422, __('fan_garden.inventory_full'));
                abort_if($balance < $price, 422, __('fan_garden.shop_shortage'));

                $now = now('UTC');
                $historyIdx = null;
                if ($price > 0) {
                    $balance -= $price;
                    DB::table('members')->where('idx', $memberIdx)->update(['heart_balance' => $balance, 'updated_at' => $now]);
                    $historyIdx = DB::table('heart_histories')->insertGetId([
                        'member_idx' => $memberIdx, 'amount' => -$price, 'balance_after' => $balance,
                        'reason' => 'fan_garden_purchase', 'operation_key' => $operation,
                        'actor_member_idx' => $memberIdx, 'created_at' => $now,
                    ]);
                }

                // 구매 시 기간만 복사한다. 활성화와 만료 시각은 첫 배치 또는 배경 저장에서 설정한다.
                $inventoryIdx = DB::table('fan_garden_inventory')->insertGetId([
                    'member_idx' => $memberIdx, 'item_idx' => $itemIdx, 'acquisition_type' => 'purchase',
                    'duration_days' => $duration, 'acquired_at' => $now,
                    'expires_at' => $duration === null ? null : $now->copy()->addDays($duration),
                ]);
                DB::table('fan_garden_item_transactions')->insert([
                    'member_idx' => $memberIdx, 'actor_member_idx' => $memberIdx, 'item_idx' => $itemIdx,
                    'inventory_idx' => $inventoryIdx, 'transaction_type' => 'acquire',
                    'acquisition_reason' => $item->is_admin_only ? 'admin_test_purchase' : 'purchase',
                    'heart_amount' => $price, 'heart_history_idx' => $historyIdx,
                    'operation_key' => $operation, 'created_at' => $now,
                ]);
                $stock = $this->stock($item, $sold + 1);
            }

            $owned = $this->inventory($memberIdx, ids: [$inventoryIdx])->get($inventoryIdx);
            return ['balance' => $balance, 'inventory_item' => $owned ? $this->inventoryDisplay($owned) : null, 'stock' => $stock];
        }, 3);
    }

    public function purchaseQuantity(int $memberIdx, int $itemIdx, int $quotedPrice, ?int $quotedDuration, string $requestKey, int $quantity): array
    {
        if ($quantity === 1) {
            return $this->purchase($memberIdx, $itemIdx, $quotedPrice, $quotedDuration, $requestKey);
        }

        return DB::transaction(function () use ($memberIdx, $itemIdx, $quotedPrice, $quotedDuration, $requestKey, $quantity): array {
            // 같은 회원의 모든 구매를 직렬화하고 수량 전체를 결제 전에 검사한다.
            $member = DB::table('members')->where('idx', $memberIdx)->lockForUpdate()->first(['idx']);
            abort_unless($member, 401, __('ui.sign_in'));
            $keys = [];
            for ($i = 0; $i < $quantity; $i++) {
                $keys[] = hash('sha256', $requestKey.':'.$quantity.':'.$i);
            }
            $operations = array_map(fn ($key) => 'fan_garden:purchase:'.$memberIdx.':'.$key, $keys);
            $alreadyPurchased = DB::table('fan_garden_item_transactions')->whereIn('operation_key', $operations)->count();
            $owned = self::availableInventory(DB::table('fan_garden_inventory as inv')
                ->where('inv.member_idx', $memberIdx), now('UTC'))->count();
            abort_if($owned + $quantity - $alreadyPurchased > FanGardenCapacity::inventory(), 422, __('fan_garden.inventory_full'));

            $results = [];
            foreach ($keys as $key) {
                $results[] = $this->purchase($memberIdx, $itemIdx, $quotedPrice, $quotedDuration, $key);
            }
            $last = end($results);

            return $last + ['inventory_items' => array_values(array_filter(array_column($results, 'inventory_item')))];
        }, 3);
    }

    public function read(int $ownerIdx, bool $editable, bool $inventoryVisible = false): array
    {
        $garden = DB::table('fan_gardens')->where('member_idx', $ownerIdx)->first();
        if ($garden) {
            $this->reconcileGrowth($ownerIdx, (int) $garden->idx);
        }
        $flowers = $this->flowers($garden?->idx);
        $placements = $garden ? DB::table('fan_garden_placements')->where('garden_idx', $garden->idx)
            ->orderBy('z_index')->orderBy('idx')->get() : collect();
        $placedInventoryIds = $placements->pluck('inventory_idx')->push($garden?->background_inventory_idx)->filter()->unique()->all();
        $inventory = $editable || $inventoryVisible || $placedInventoryIds !== []
            ? $this->inventory($ownerIdx, ids: ($editable || $inventoryVisible) ? null : $placedInventoryIds) : collect();
        $background = $this->background($inventory->get($garden?->background_inventory_idx));
        $items = [];
        foreach ($placements as $placement) {
            $flower = $flowers->get($placement->flower_idx);
            $item = $inventory->get($placement->inventory_idx);
            if ($flower) {
                $display = $this->itemDisplay($flower);
                $key = 'flower:'.$flower->idx;
            } elseif ($this->isPlaceable($item)) {
                $display = $this->itemDisplay($item);
                $key = 'item:'.$item->idx;
            } else {
                continue;
            }

            $items[] = $display + [
                'key' => $key, 'position_x' => (float) $placement->position_x,
                'position_y' => (float) $placement->position_y, 'flip_x' => (bool) $placement->flip_x,
                'rotation_angle' => (int) $placement->rotation_angle,
                'scale' => $flower ? 1.0 : (float) ($placement->scale ?? 1),
                'resizable' => !$flower,
                'hitbox' => array_map(fn ($coordinate) => $coordinate * ($flower ? 1.0 : (float) ($placement->scale ?? 1)),
                    FanGardenBounds::hitbox($display, (int) $placement->rotation_angle, (bool) $placement->flip_x)),
                'z_index' => (int) $placement->z_index,
            ];
        }

        $state = ['items' => $items, 'background' => $background, 'title' => $garden?->title, 'description' => $garden?->description];
        // 소유품 목록은 정원 소유자 또는 실제 관리자에게만 응답한다.
        if ($editable || $inventoryVisible) {
            $state['background_id'] = $background ? (int) $garden->background_inventory_idx : null;
            $state['inventory_count'] = $inventory->count();
            $state['inventory'] = $inventory->filter(fn ($item) => in_array($item->item_type, ['placeable', 'background'], true))
                    ->map(fn ($item) => $this->inventoryDisplay($item))->values()->all();
        }
        if ($editable) {
            $state += [
                'revision' => (int) ($garden?->revision ?? 0),
                'active_flower_count' => $flowers->count(),
                'flowers' => $flowers->map(fn ($flower) => $this->itemDisplay($flower) + [
                    'key' => 'flower:'.$flower->idx,
                ])->values()->all(),
            ];
        }

        return $state;
    }

    public function updateTitle(int $ownerIdx, ?string $title): void
    {
        DB::transaction(function () use ($ownerIdx, $title): void {
            $owner = DB::table('members')->where('idx', $ownerIdx)->where('status', 'active')
                ->where('member_level', '>', 0)->whereNull('deleted_at')->lockForUpdate()->first(['idx']);
            abort_unless($owner, 404);
            $now = now('UTC');
            if ($title === null) {
                DB::table('fan_gardens')->where('member_idx', $ownerIdx)
                    ->update(['title' => null, 'updated_at' => $now]);
                return;
            }

            DB::table('fan_gardens')->upsert([
                'member_idx' => $ownerIdx, 'title' => $title, 'created_at' => $now, 'updated_at' => $now,
            ], ['member_idx'], ['title', 'updated_at']);
        }, 3);
    }

    public function updateDescription(int $ownerIdx, ?string $description): void
    {
        DB::transaction(function () use ($ownerIdx, $description): void {
            $owner = DB::table('members')->where('idx', $ownerIdx)->where('status', 'active')
                ->where('member_level', '>', 0)->whereNull('deleted_at')->lockForUpdate()->first(['idx']);
            abort_unless($owner, 404);
            $now = now('UTC');
            if ($description === null) {
                DB::table('fan_gardens')->where('member_idx', $ownerIdx)
                    ->update(['description' => null, 'updated_at' => $now]);
                return;
            }
            DB::table('fan_gardens')->upsert([
                'member_idx' => $ownerIdx, 'description' => $description, 'created_at' => $now, 'updated_at' => $now,
            ], ['member_idx'], ['description', 'updated_at']);
        }, 3);
    }

    public function save(int $ownerIdx, int $actorIdx, bool $isAdmin, array $data): array
    {
        return DB::transaction(function () use ($ownerIdx, $actorIdx, $isAdmin, $data): array {
            $owner = DB::table('members')->where('idx', $ownerIdx)->where('status', 'active')
                ->where('member_level', '>', 0)->whereNull('deleted_at')->lockForUpdate()->first(['idx']);
            abort_unless($owner && ($actorIdx === $ownerIdx || $isAdmin), 403);
            $garden = DB::table('fan_gardens')->where('member_idx', $ownerIdx)->lockForUpdate()->first();
            abort_if((int) ($garden?->revision ?? 0) !== (int) $data['revision'], 409);
            $now = now('UTC');
            $inventory = $this->inventory($ownerIdx, $now);
            $flowers = $this->flowers($garden?->idx);
            $deleted = array_map('intval', $data['delete_items'] ?? []);
            $deletedFlowers = array_map('intval', $data['delete_flowers'] ?? []);
            $backgroundId = isset($data['background_id']) ? (int) $data['background_id'] : null;
            $existingBackground = $inventory->get($garden?->background_inventory_idx);
            if ($backgroundId !== null && (!$this->background($inventory->get($backgroundId)) || in_array($backgroundId, $deleted, true))) {
                $this->invalid();
            }
            if ($existingBackground && (int) $existingBackground->idx !== $backgroundId
                && !$existingBackground->is_removable && !in_array((int) $existingBackground->idx, $deleted, true)) {
                $this->invalid();
            }
            foreach ($deleted as $id) {
                $item = $inventory->get($id);
                if (!$item?->is_deletable || !in_array($item->item_type, ['placeable', 'background'], true)) {
                    $this->invalid();
                }
            }
            foreach ($deletedFlowers as $id) {
                if (!$flowers->get($id)?->is_deletable) {
                    $this->invalid();
                }
            }

            $existing = $garden ? DB::table('fan_garden_placements')->where('garden_idx', $garden->idx)->orderBy('z_index')->orderBy('idx')->get()
                ->keyBy(fn ($row) => $row->flower_idx === null ? 'item:'.$row->inventory_idx : 'flower:'.$row->flower_idx) : collect();
            $rows = [];
            $activate = $backgroundId === null ? [] : [$backgroundId];
            foreach ($data['items'] as $index => $position) {
                [$kind, $id] = explode(':', $position['key']);
                $id = (int) $id;
                $flower = $kind === 'flower' ? $flowers->get($id) : null;
                $item = $kind === 'item' ? $inventory->get($id) : null;
                if ($flower && !in_array($id, $deletedFlowers, true)) {
                    $dimensions = $this->itemDisplay($flower);
                } elseif ($this->isPlaceable($item) && !in_array($id, $deleted, true)) {
                    $dimensions = $this->itemDisplay($item);
                    $activate[] = $id;
                } else {
                    $this->invalid();
                }

                $x = round((float) $position['position_x'], 3);
                $y = round((float) $position['position_y'], 3);
                $previous = $existing->get($position['key']);
                if ($item && !$previous && !$dimensions['image']) {
                    $this->invalid();
                }
                $angle = (int) ($position['rotation_angle'] ?? $previous?->rotation_angle ?? 0);
                $flip = (bool) $position['flip_x'];
                $scale = (float) ($position['scale'] ?? $previous?->scale ?? 1);
                if (!is_finite($scale) || $scale < .5 || $scale > 2
                    || ($flower && $scale !== 1.0)) {
                    $this->invalid();
                }
                if (!in_array($angle, [0, 90, 180, 270], true)
                    || (!$dimensions['is_rotatable'] && $angle !== (int) $previous?->rotation_angle)
                    || (!$dimensions['is_flippable'] && $flip !== (bool) $previous?->flip_x)) {
                    $this->invalid();
                }
                $quarterTurn = $angle % 180 === 90;
                // 배율을 회전된 논리 크기와 알파 경계에 함께 적용해야 모서리 검증이 화면과 일치한다.
                $halfWidth = ($quarterTurn ? $dimensions['height'] : $dimensions['width']) * $scale / 2;
                $height = ($quarterTurn ? $dimensions['width'] : $dimensions['height']) * $scale;
                [$left, $top, $right, $bottom] = FanGardenBounds::hitbox($dimensions, $angle, $flip);
                [$left, $top, $right, $bottom] = array_map(fn ($coordinate) => $coordinate * $scale, [$left, $top, $right, $bottom]);
                // 성장이나 상품 이미지 변경 뒤에도 기존 꽃의 위치와 방향은 그대로 저장할 수 있다.
                $keepsFlowerPlacement = $flower && $previous
                    && $x === (float) $previous->position_x && $y === (float) $previous->position_y
                    && $angle === (int) $previous->rotation_angle && $flip === (bool) $previous->flip_x
                    && $scale === (float) $previous->scale;
                if (!$keepsFlowerPlacement && ($x - $halfWidth + $left < self::MIN_X - .0005 || $x - $halfWidth + $right > self::MAX_X + .0005
                    || $y - $height + $top < self::MIN_Y - .0005 || $y - $height + $bottom > self::MAX_Y + .0005)) {
                    $this->invalid();
                }

                $rows[$position['key']] = [
                    'inventory_idx' => $item?->idx, 'flower_idx' => $flower?->idx,
                    'position_x' => $x, 'position_y' => $y, 'flip_x' => $flip,
                    'rotation_angle' => $angle,
                    'scale' => $scale,
                    'z_index' => $index, 'updated_at' => $now,
                ];
            }
            $removed = $existing->except(array_keys($rows));
            // 한도 축소 전에 있던 배치는 보존하고 새 배치로 개수가 늘어날 때만 거부한다.
            $placedLimit = FanGardenCapacity::placed();
            if (count($rows) > $placedLimit && count($rows) > $existing->count()) {
                throw ValidationException::withMessages(['items' => __('fan_garden.placement_full', ['limit' => $placedLimit])]);
            }
            if ($existing->only(array_keys($rows))->keys()->all() === array_keys($rows)) {
                foreach ($rows as $key => &$row) {
                    $row['z_index'] = (int) $existing[$key]->z_index;
                }
                unset($row);
            }
            foreach ($removed as $placement) {
                $asset = $placement->flower_idx ? $flowers->get($placement->flower_idx) : $inventory->get($placement->inventory_idx);
                $permanent = $placement->flower_idx ? $deletedFlowers : $deleted;
                $id = (int) ($placement->flower_idx ?? $placement->inventory_idx);
                if ($asset && !$asset->is_removable && !in_array($id, $permanent, true)) {
                    $this->invalid();
                }
            }

            $gardenIdx = $garden?->idx ?? DB::table('fan_gardens')->insertGetId([
                'member_idx' => $ownerIdx, 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach ($deleted as $id) {
                $this->retire($inventory->get($id), $gardenIdx, $actorIdx, 'deleted_at', $now);
            }
            if ($deletedFlowers !== []) {
                // 투표 저장도 같은 회원 행을 잠그므로 삭제 기준점과 투표의 순서가 확정된다.
                $totals = DB::table('idol_votes')->where('member_idx', $ownerIdx)
                    ->whereIn('idol_idx', $flowers->only($deletedFlowers)->pluck('idol_idx'))
                    ->groupBy('idol_idx')->selectRaw('idol_idx, SUM(heart_amount) AS total')->pluck('total', 'idol_idx');
                foreach ($flowers->only($deletedFlowers) as $flower) {
                    DB::table('fan_garden_flowers')->where('idx', $flower->idx)->update([
                        'deleted_at' => $now,
                        'replant_vote_baseline' => (int) ($totals[$flower->idol_idx] ?? 0),
                    ]);
                }
            }
            DB::table('fan_garden_placements')->where('garden_idx', $gardenIdx)->whereIn('idx', $removed->pluck('idx'))->delete();
            foreach ($rows as $key => $row) {
                if ($existing->has($key)) {
                    DB::table('fan_garden_placements')->where('idx', $existing[$key]->idx)->update($row);
                } else {
                    DB::table('fan_garden_placements')->insert($row + ['garden_idx' => $gardenIdx, 'created_at' => $now]);
                }
            }
            foreach (array_unique($activate) as $id) {
                $item = $inventory->get($id);
                // 획득 당시 기간을 첫 저장에만 적용하고, 이후 제거·재배치로 만료 시각을 바꾸지 않는다.
                if ($item->duration_days !== null && $item->activated_at === null) {
                    DB::table('fan_garden_inventory')->where('idx', $id)->update([
                        'activated_at' => $now,
                        'expires_at' => $item->expires_at ?? $now->copy()->addDays((int) $item->duration_days),
                    ]);
                }
            }
            DB::table('fan_gardens')->where('idx', $gardenIdx)->update([
                'background_inventory_idx' => $backgroundId,
                'revision' => DB::raw('revision + 1'), 'updated_at' => $now,
            ]);
            if ($isAdmin) {
                AdminActivityLogger::record($actorIdx, 'fan_garden_saved', 'fan_garden', $gardenIdx);
            }

            $state = $this->read($ownerIdx, true);
            if ($deletedFlowers !== []) {
                $canPlant = $state['active_flower_count'] < self::MAX_FLOWERS;
                $canTestPlanting = $isAdmin && $actorIdx === $ownerIdx;
                $state['affection'] = $this->topVoted($ownerIdx)
                    ->mapWithKeys(fn ($target) => [(string) $target->idx => $this->affection($target, $canPlant, $canTestPlanting)])
                    ->all();
                $replantTargets = $canPlant && $canTestPlanting
                    ? $this->eligibleTargets($ownerIdx)->whereIn('idx', $flowers->only($deletedFlowers)->pluck('idol_idx'))->pluck('idx')->flip()
                    : collect();
                foreach ($flowers->only($deletedFlowers) as $flower) {
                    $state['affection'][$flower->idol_idx] = ['hearts' => 0, 'label' => '0° / '.number_format(FanGardenGrowthSettings::thresholds()[1]).'°', 'progress' => 0, 'can_plant' => $replantTargets->has($flower->idol_idx)];
                }
            }

            return $state;
        }, 3);
    }

    public function expire(int $limit = 100): int
    {
        $now = now('UTC');
        $ids = DB::table('fan_garden_inventory')->whereNull('expired_at')->whereNull('deleted_at')
            ->where('expires_at', '<=', $now)->orderBy('expires_at')->orderBy('idx')->limit($limit)->get(['idx', 'member_idx']);
        $count = 0;
        foreach ($ids->groupBy('member_idx') as $ownerIdx => $batch) {
            $count += DB::transaction(function () use ($ownerIdx, $batch, $now): int {
                DB::table('members')->where('idx', $ownerIdx)->lockForUpdate()->first(['idx']);
                $gardenIdx = DB::table('fan_gardens')->where('member_idx', $ownerIdx)->lockForUpdate()->value('idx');
                $expired = DB::table('fan_garden_inventory')->where('member_idx', $ownerIdx)->whereIn('idx', $batch->pluck('idx'))
                    ->whereNull('expired_at')->whereNull('deleted_at')->where('expires_at', '<=', $now)->lockForUpdate()->get();
                foreach ($expired as $item) {
                    $this->retire($item, $gardenIdx, null, 'expired_at', $now);
                }
                if ($gardenIdx && $expired->isNotEmpty()) {
                    DB::table('fan_gardens')->where('idx', $gardenIdx)->increment('revision', 1, ['updated_at' => $now]);
                }

                return $expired->count();
            }, 3);
        }

        return $count;
    }

    private function retire(object $item, ?int $gardenIdx, ?int $actorIdx, string $field, $now): void
    {
        if ($gardenIdx) {
            DB::table('fan_garden_placements')->where('garden_idx', $gardenIdx)->where('inventory_idx', $item->idx)->delete();
            DB::table('fan_gardens')->where('idx', $gardenIdx)->where('background_inventory_idx', $item->idx)
                ->update(['background_inventory_idx' => null]);
        }
        DB::table('fan_garden_inventory')->where('idx', $item->idx)->update([$field => $now]);
        $action = $field === 'expired_at' ? 'expire' : 'delete';
        DB::table('fan_garden_item_transactions')->insert([
            'member_idx' => $item->member_idx, 'actor_member_idx' => $actorIdx, 'item_idx' => $item->item_idx,
            'inventory_idx' => $item->idx, 'transaction_type' => $action, 'operation_key' => 'fan_garden:'.$action.':'.$item->idx,
            'created_at' => $now,
        ]);
    }

    private function inventory(int $ownerIdx, $now = null, ?array $ids = null)
    {
        $query = $this->localizedItems()->join('fan_garden_inventory as inv', 'item.idx', '=', 'inv.item_idx')
            ->where('inv.member_idx', $ownerIdx)
            ->when($ids !== null, fn ($query) => $query->whereIn('inv.idx', $ids));

        return self::availableInventory($query, $now ?? now('UTC'))
            ->orderBy('item.sort_order')->orderBy('inv.idx')
            ->get(['inv.*', 'item.item_type', 'item.category_code', 'item.image_path', 'item.display_width', 'item.display_height',
                'item.is_flippable', 'item.is_rotatable', 'item.is_removable', 'item.is_deletable',
                DB::raw('COALESCE('.FanGardenProductNames::expression().', item.item_code) AS name')])->keyBy('idx');
    }

    public static function availableInventory(Builder $query, \DateTimeInterface $now): Builder
    {
        return $query->whereNull('inv.deleted_at')->whereNull('inv.expired_at')
            ->where(fn ($query) => $query->whereNull('inv.expires_at')->orWhere('inv.expires_at', '>', $now))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('fan_garden_item_refunds as refund')
                ->whereColumn('refund.inventory_idx', 'inv.idx'));
    }

    private function localizedItems(): \Illuminate\Database\Query\Builder
    {
        return FanGardenProductNames::addLocaleJoins(DB::table('fan_garden_items as item'));
    }

    private function inventoryDisplay(object $item): array
    {
        return $this->itemDisplay($item) + [
            'id' => (int) $item->idx, 'type' => $item->item_type,
            'category' => in_array($item->category_code, config('fan_garden.product_categories'), true)
                ? $item->category_code : 'others',
            'duration_days' => $item->duration_days === null ? null : (int) $item->duration_days,
            'acquired_at' => (string) $item->acquired_at,
            'activated' => $item->activated_at !== null,
        ];
    }

    private function flowers(?int $gardenIdx)
    {
        if (!$gardenIdx) {
            return collect();
        }

        $query = DB::table('fan_garden_flowers as flower')->join('fan_garden_items as item', 'item.idx', '=', 'flower.item_idx')
            ->leftJoin('fan_garden_growth_images as growth', fn ($join) => $join
                ->on('growth.growth_stage', '=', 'flower.growth_stage')
                ->on('growth.item_idx', '=', 'flower.item_idx')->whereIn('growth.growth_stage', FanGardenGrowthSettings::flowerImageStages()))
            ->leftJoin('fan_garden_items as seed', 'seed.idx', '=', 'flower.seed_item_idx')
            ->leftJoin('fan_garden_items as default_seed', fn ($join) => $join->where('default_seed.item_code', 'system-seed'))
            ->leftJoin('fan_garden_growth_images as seed_image', fn ($join) => $join
                ->on('seed_image.item_idx', '=', 'default_seed.idx')->where('seed_image.growth_stage', 1))
            ->where('flower.garden_idx', $gardenIdx)->whereNull('flower.deleted_at');
        foreach (['item', 'seed', 'default_seed'] as $alias) {
            FanGardenProductNames::addLocaleJoins($query, $alias);
        }

        return $query
            ->selectRaw('CASE WHEN flower.growth_stage = 1 THEN COALESCE('.FanGardenProductNames::expression('seed')
                .', '.FanGardenProductNames::expression('default_seed').') WHEN flower.growth_stage = ? THEN '
                .FanGardenProductNames::expression().' END AS product_name', [FanGardenGrowthSettings::MAX_STAGE])
            ->selectRaw('CASE WHEN flower.growth_stage = 1 THEN COALESCE(seed.image_path, default_seed.image_path, seed_image.image_path) ELSE COALESCE(growth.image_path, item.image_path) END AS image_path')
            ->selectRaw('CASE WHEN flower.growth_stage = 1 THEN COALESCE(seed_image.image_path, default_seed.image_path, seed.image_path) ELSE item.image_path END AS fallback_image_path')
            ->selectRaw('CASE WHEN flower.growth_stage = 1 THEN COALESCE(seed.display_width, default_seed.display_width, item.display_width) ELSE COALESCE(growth.display_width, item.display_width) END AS display_width')
            ->selectRaw('CASE WHEN flower.growth_stage = 1 THEN COALESCE(seed.display_height, default_seed.display_height, item.display_height) ELSE COALESCE(growth.display_height, item.display_height) END AS display_height')
            ->orderBy('flower.idx')
            ->addSelect(['flower.*', 'item.item_type', 'item.category_code',
                'item.is_flippable', 'item.is_rotatable', 'item.is_removable', 'item.is_deletable'])->get()->keyBy('idx');
    }

    private function itemDisplay(object $item): array
    {
        $image = $this->image($item);
        $grounded = $item->item_type === 'flower';
        return [
            'name' => $item->product_name ?? $item->name, 'image' => $image, 'fallback_image' => isset($item->fallback_image_path)
                ? $this->image((object) ['image_path' => $item->fallback_image_path, 'category_code' => $item->category_code])
                : null, 'width' => (int) $item->display_width,
            'grounded' => $grounded,
            ...($grounded ? ['product_name' => $item->product_name] : []),
            'visible_bounds' => FanGardenBounds::image($image && $item->item_type !== 'background' ? $item->image_path : null,
                $item->display_width, $item->display_height, $grounded),
            'is_flippable' => (bool) $item->is_flippable, 'is_rotatable' => (bool) $item->is_rotatable,
            'is_removable' => (bool) $item->is_removable, 'is_deletable' => (bool) $item->is_deletable,
            'height' => (int) $item->display_height, 'expires_at' => isset($item->expires_at)
                ? \Illuminate\Support\Carbon::parse($item->expires_at, 'UTC')->toIso8601String() : null,
        ];
    }

    private function background(?object $item): ?string
    {
        return $item && $item->item_type === 'background' ? $this->image($item) : null;
    }

    private function isPlaceable(?object $item): bool
    {
        return $item?->item_type === 'placeable' && $this->fitsScene($item);
    }

    private function fitsScene(object $item): bool
    {
        return (int) $item->display_width >= 1 && (int) $item->display_width <= self::WIDTH
            && (int) $item->display_height >= 1 && (int) $item->display_height <= self::HEIGHT;
    }

    private function image(object $item): ?string
    {
        $path = (string) $item->image_path;
        if (!preg_match('~\A(?:fan-garden|assets/fan-garden|images/fan-garden)/[a-zA-Z0-9_/-]*[a-zA-Z0-9_-]+\.webp\z~D', $path)) {
            return null;
        }
        if (str_starts_with($path, 'fan-garden/')) {
            if (($item->item_type ?? null) === 'placeable' || ($item->item_type ?? null) === 'background') {
                if (preg_match('~\Afan-garden/products/[1-9][0-9]*/[0-9a-f-]{36}\.webp\z~D', $path)) {
                    return Storage::disk('public')->url($path);
                }
            }
            if (($item->category_code ?? null) !== 'flowers'
                && preg_match('~\Afan-garden/(?:pots|fences|trees|plants|furniture|buildings|animals|paths|decorations|backgrounds|effects|people|seasonal|others)/~', $path) !== 1) {
                return null;
            }
            if (($item->category_code ?? null) === 'flowers'
                && !str_starts_with($path, 'fan-garden/flowers/')) {
                return null;
            }
            return $path !== '' ? Storage::disk('public')->url($path) : null;
        }
        return asset($path);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['items' => __('fan_garden.edit_invalid')]);
    }
}
