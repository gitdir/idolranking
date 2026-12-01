<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class FanGarden
{
    public const WIDTH = 900;
    public const HEIGHT = 440;
    private const HEARTS_PER_PERCENT = 100;
    private const PLANTING_HEARTS = 10_000;

    public function topVoted(int $ownerIdx): Collection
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
            ->selectSub((clone $flowers)->whereNull('flower.deleted_at')->limit(1)->select('flower.idx'), 'active_flower_idx')
            ->orderByDesc('hearts')->orderBy('i.idx')->limit(5)->get();
    }

    public function affection(object $target, bool $canPlant): array
    {
        $hearts = max(0, (int) $target->hearts - (int) $target->affection_baseline);
        $fraction = $hearts % self::HEARTS_PER_PERCENT;
        $label = number_format(intdiv($hearts, self::HEARTS_PER_PERCENT))
            .($fraction === 0 ? '' : '.'.rtrim(sprintf('%02d', $fraction), '0')).'%';

        return [
            'hearts' => $hearts,
            'label' => $label,
            'progress' => min($hearts, self::PLANTING_HEARTS) / self::HEARTS_PER_PERCENT,
            'can_plant' => $canPlant && $target->active_flower_idx === null && $hearts >= self::PLANTING_HEARTS,
        ];
    }

    public function canEdit(object $owner, bool $isAdmin): bool
    {
        return $isAdmin || DB::table('daily_check_ins')->where('member_idx', $owner->idx)
            ->whereNull('deleted_at')->distinct()->count('check_in_date') >= 100;
    }

    public function read(int $ownerIdx, bool $editable): array
    {
        $garden = DB::table('fan_gardens')->where('member_idx', $ownerIdx)->first();
        $inventory = $this->inventory($ownerIdx);
        $flowers = $this->flowers($garden?->idx);
        $pots = $flowers->pluck('pot_inventory_idx')->filter()->all();
        $background = $this->background($inventory->get($garden?->background_inventory_idx));
        $placements = $garden ? DB::table('fan_garden_placements')->where('garden_idx', $garden->idx)
            ->orderBy('z_index')->orderBy('idx')->get() : collect();
        $items = [];
        foreach ($placements as $placement) {
            $flower = $flowers->get($placement->flower_idx);
            $item = $inventory->get($placement->inventory_idx);
            if ($flower) {
                $display = $this->flowerDisplay($flower, $inventory);
                $key = 'flower:'.$flower->idx;
            } elseif ($this->isPlaceable($item) && !in_array((int) $item->idx, $pots, true)) {
                $display = $this->itemDisplay($item);
                $key = 'item:'.$item->idx;
            } else {
                continue;
            }

            $items[] = $display + [
                'key' => $key, 'position_x' => (float) $placement->position_x,
                'position_y' => (float) $placement->position_y, 'flip_x' => (bool) $placement->flip_x,
                'rotation_angle' => $display['is_rotatable'] ? (int) $placement->rotation_angle : 0,
                'z_index' => (int) $placement->z_index,
            ];
        }

        $state = ['items' => $items, 'background' => $background];
        if ($editable) {
            $state += [
                'revision' => (int) ($garden?->revision ?? 0),
                'active_flower_count' => $flowers->count(),
                'background_id' => $background ? (int) $garden->background_inventory_idx : null,
                'inventory' => $inventory->filter(fn ($item) => in_array($item->item_type, ['placeable', 'background'], true))
                    ->map(fn ($item) => $this->itemDisplay($item) + [
                        'id' => (int) $item->idx, 'type' => $item->item_type,
                        'attached' => in_array((int) $item->idx, $pots, true),
                    ])->values()->all(),
            ];
        }

        return $state;
    }

    public function save(int $ownerIdx, int $actorIdx, bool $isAdmin, array $data): array
    {
        return DB::transaction(function () use ($ownerIdx, $actorIdx, $isAdmin, $data): array {
            $owner = DB::table('members')->where('idx', $ownerIdx)->where('status', 'active')
                ->where('member_level', '>', 0)->whereNull('deleted_at')->lockForUpdate()->first(['idx']);
            abort_unless($owner && ($actorIdx === $ownerIdx || $isAdmin) && $this->canEdit($owner, $isAdmin), 403);
            $garden = DB::table('fan_gardens')->where('member_idx', $ownerIdx)->lockForUpdate()->first();
            abort_if((int) ($garden?->revision ?? 0) !== (int) $data['revision'], 409);
            $now = now('UTC');
            $inventory = $this->inventory($ownerIdx, $now);
            $flowers = $this->flowers($garden?->idx);
            $pots = $flowers->pluck('pot_inventory_idx')->filter()->all();
            $deleted = array_map('intval', $data['delete_items'] ?? []);
            $deletedFlowers = array_map('intval', $data['delete_flowers'] ?? []);
            $backgroundId = isset($data['background_id']) ? (int) $data['background_id'] : null;
            if ($backgroundId !== null && (!$this->background($inventory->get($backgroundId)) || in_array($backgroundId, $deleted, true))) {
                $this->invalid();
            }
            foreach ($deleted as $id) {
                $item = $inventory->get($id);
                if (!$item || !in_array($item->item_type, ['placeable', 'background'], true)) {
                    $this->invalid();
                }
            }
            foreach ($deletedFlowers as $id) {
                if (!$flowers->has($id)) {
                    $this->invalid();
                }
            }

            $rows = [];
            $activate = $backgroundId === null ? [] : [$backgroundId];
            foreach ($data['items'] as $index => $position) {
                [$kind, $id] = explode(':', $position['key']);
                $id = (int) $id;
                $flower = $kind === 'flower' ? $flowers->get($id) : null;
                $item = $kind === 'item' ? $inventory->get($id) : null;
                if ($flower && !in_array($id, $deletedFlowers, true)) {
                    $dimensions = $this->flowerDisplay($flower, $inventory);
                } elseif ($this->isPlaceable($item) && !in_array($id, $pots, true) && !in_array($id, $deleted, true)) {
                    $dimensions = $this->itemDisplay($item);
                    $activate[] = $id;
                } else {
                    $this->invalid();
                }

                $x = round((float) $position['position_x'], 3);
                $y = round((float) $position['position_y'], 3);
                $angle = (int) ($position['rotation_angle'] ?? 0);
                if (!in_array($angle, [0, 90, 180, 270], true) || ($angle !== 0 && !$dimensions['is_rotatable'])) {
                    $this->invalid();
                }
                $quarterTurn = $angle % 180 === 90;
                $halfWidth = ($quarterTurn ? $dimensions['height'] : $dimensions['width']) / 2;
                $height = $quarterTurn ? $dimensions['width'] : $dimensions['height'];
                if ($x < $halfWidth || $x > self::WIDTH - $halfWidth || $y < $height || $y > self::HEIGHT) {
                    $this->invalid();
                }

                $rows[$position['key']] = [
                    'inventory_idx' => $item?->idx, 'flower_idx' => $flower?->idx,
                    'position_x' => $x, 'position_y' => $y, 'flip_x' => (bool) $position['flip_x'],
                    'rotation_angle' => $angle,
                    'z_index' => $index, 'updated_at' => $now,
                ];
            }
            foreach ($flowers as $flower) {
                if (!isset($rows['flower:'.$flower->idx]) && !in_array((int) $flower->idx, $deletedFlowers, true)) {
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
                        'deleted_at' => $now, 'pot_inventory_idx' => null,
                        'replant_vote_baseline' => (int) ($totals[$flower->idol_idx] ?? 0),
                    ]);
                }
            }
            $existing = DB::table('fan_garden_placements')->where('garden_idx', $gardenIdx)->get()
                ->keyBy(fn ($row) => $row->flower_idx === null ? 'item:'.$row->inventory_idx : 'flower:'.$row->flower_idx);
            $removed = $existing->except(array_keys($rows))->pluck('idx');
            DB::table('fan_garden_placements')->where('garden_idx', $gardenIdx)->whereIn('idx', $removed)->delete();
            foreach ($rows as $key => $row) {
                if ($existing->has($key)) {
                    DB::table('fan_garden_placements')->where('idx', $existing[$key]->idx)->update($row);
                } else {
                    DB::table('fan_garden_placements')->insert($row + ['garden_idx' => $gardenIdx, 'created_at' => $now]);
                }
            }
            foreach (array_unique($activate) as $id) {
                $item = $inventory->get($id);
                if ($item->duration_days !== null && $item->activated_at === null) {
                    DB::table('fan_garden_inventory')->where('idx', $id)->update([
                        'activated_at' => $now, 'expires_at' => $now->copy()->addDays((int) $item->duration_days),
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
                $state['affection'] = $this->topVoted($ownerIdx)
                    ->mapWithKeys(fn ($target) => [(string) $target->idx => $this->affection($target, $state['active_flower_count'] < 3)])
                    ->all();
                foreach ($flowers->only($deletedFlowers) as $flower) {
                    $state['affection'][$flower->idol_idx] = ['hearts' => 0, 'label' => '0%', 'progress' => 0, 'can_plant' => false];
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
            DB::table('fan_garden_flowers')->where('garden_idx', $gardenIdx)->where('pot_inventory_idx', $item->idx)
                ->update(['pot_inventory_idx' => null]);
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

    private function inventory(int $ownerIdx, $now = null)
    {
        $language = app()->getLocale();
        return DB::table('fan_garden_inventory as inv')->join('fan_garden_items as item', 'item.idx', '=', 'inv.item_idx')
            ->leftJoin('fan_garden_item_translations as local', fn ($join) => $join->on('local.item_idx', '=', 'item.idx')->where('local.language_code', $language))
            ->leftJoin('fan_garden_item_translations as fallback', fn ($join) => $join->on('fallback.item_idx', '=', 'item.idx')->where('fallback.language_code', config('app.fallback_locale', 'en')))
            ->where('inv.member_idx', $ownerIdx)->whereNull('inv.deleted_at')->whereNull('inv.expired_at')
            ->where(fn ($query) => $query->whereNull('inv.expires_at')->orWhere('inv.expires_at', '>', $now ?? now('UTC')))
            ->orderBy('item.sort_order')->orderBy('inv.idx')
            ->get(['inv.*', 'item.item_type', 'item.category_code', 'item.image_path', 'item.display_width', 'item.display_height', 'item.is_rotatable',
                DB::raw('COALESCE(local.name, fallback.name, item.item_code) AS name')])->keyBy('idx');
    }

    private function flowers(?int $gardenIdx)
    {
        return $gardenIdx ? DB::table('fan_garden_flowers')->where('garden_idx', $gardenIdx)
            ->whereNull('deleted_at')->get()->keyBy('idx') : collect();
    }

    private function itemDisplay(object $item): array
    {
        return [
            'name' => $item->name, 'image' => $this->image($item), 'width' => (int) $item->display_width,
            'is_rotatable' => (bool) $item->is_rotatable && $item->item_type === 'placeable',
            'height' => (int) $item->display_height, 'expires_at' => $item->expires_at ? \Illuminate\Support\Carbon::parse($item->expires_at, 'UTC')->toIso8601String() : null,
        ];
    }

    private function flowerDisplay(object $flower, $inventory): array
    {
        $pot = $inventory->get($flower->pot_inventory_idx);
        $art = ['cherry' => 'cherry-blossom.svg', 'rose' => 'rose.svg', 'hydrangea' => 'hydrangea.svg', 'sunflower' => 'sunflower.svg'];
        return [
            'name' => $flower->name, 'width' => 68, 'height' => 126, 'is_rotatable' => false,
            'image' => asset('images/fan-garden/'.($art[$flower->species_code] ?? $art['cherry'])),
            'pot' => $this->isPlaceable($pot) && $pot->category_code === 'pots' ? $this->image($pot) : null, 'expires_at' => null,
        ];
    }

    private function background(?object $item): ?string
    {
        return $item && $item->item_type === 'background' && $item->category_code === 'backgrounds' ? $this->image($item) : null;
    }

    private function isPlaceable(?object $item): bool
    {
        return $item !== null && $item->item_type === 'placeable'
            && (int) $item->display_width >= 1 && (int) $item->display_width <= self::WIDTH
            && (int) $item->display_height >= 1 && (int) $item->display_height <= self::HEIGHT;
    }

    private function image(object $item): ?string
    {
        $path = (string) $item->image_path;
        if (!preg_match('~\A(?:fan-garden|assets/fan-garden|images/fan-garden)/[a-zA-Z0-9_/-]*[a-zA-Z0-9_-]+\.(?:svg|webp|png|jpe?g)\z~D', $path)) {
            return null;
        }
        return str_starts_with($path, 'fan-garden/')
            ? (str_starts_with($path, 'fan-garden/'.$item->category_code.'/') ? Storage::disk('public')->url($path) : null)
            : asset($path);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['items' => __('fan_garden.edit_invalid')]);
    }
}
