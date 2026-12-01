<?php

namespace App\Http\Controllers;

use App\Support\BusinessTime;
use App\Support\FanGarden;
use App\Support\IdolLocalizationResolver;
use App\Support\ManagedImageStorage;
use App\Support\PublicRanking;
use App\Support\PublicUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FanGardenController extends Controller
{
    public function __invoke(Request $request, IdolLocalizationResolver $localizations, PublicRanking $ranking, FanGarden $gardens)
    {
        $viewer = $request->attributes->get('currentMember');
        $isAdmin = $this->isAdmin($viewer);
        $member = $this->owner($request, $viewer, $isAdmin);
        $publicOwnerIdx = null;
        $code = $request->query('member_code');
        if (!$isAdmin && is_string($code) && $code !== $member?->member_code && preg_match('/\A[A-Za-z0-9]{1,12}\z/', $code)) {
            $publicOwnerIdx = DB::table('fan_gardens as garden')->join('members as owner', 'owner.idx', '=', 'garden.member_idx')
                ->where('owner.member_code', $code)->where('owner.status', 'active')
                ->where('owner.member_level', '>', 0)->whereNull('owner.deleted_at')->value('owner.idx');
            if ($publicOwnerIdx !== null) {
                $member = null;
            }
        }
        $isOwner = $viewer !== null && $member !== null && (int) $viewer->idx === (int) $member->idx;
        $canManageGarden = $member !== null && ($isOwner || $isAdmin);
        $canEdit = $canManageGarden && $gardens->canEdit($member, $isAdmin);
        $ownerHeartBalance = $canManageGarden ? (int) $member->heart_balance : null;
        $ownerIdx = $member?->idx ?? $publicOwnerIdx;
        $gardenState = $ownerIdx !== null
            ? $gardens->read((int) $ownerIdx, $canEdit, flowersOnly: $publicOwnerIdx !== null) : ['items' => [], 'background' => null];
        $canTestPlanting = $isAdmin && $isOwner;
        $plantTargets = $canTestPlanting && $gardenState['active_flower_count'] < FanGarden::MAX_FLOWERS
            ? $gardens->plantTargets((int) $member->idx) : collect();
        $plantNames = $localizations->resolveMany($plantTargets);
        $systemItems = $gardens->systemItems();
        $topVoted = [];
        if ($member) {
            $rows = $gardens->topVoted((int) $member->idx);
            $names = $localizations->resolveMany($rows);
            $images = $ranking->representativeImageUrls($rows->pluck('idx')->all(), ...BusinessTime::month());
            $canPlant = $canEdit && $gardenState['active_flower_count'] < FanGarden::MAX_FLOWERS;
            $topVoted = $rows->map(fn (object $row): array => [
                'idx' => (int) $row->idx,
                'name' => $names[$row->idx]['name'],
                'url' => PublicUrl::idol($row),
                'image' => $images[$row->idx] ?? ManagedImageStorage::publicUrl($row->image_path),
                'affection' => $gardens->affection($row, $canPlant, $canTestPlanting),
            ])->all();
        }

        return view('fan-garden.index', [
            'member' => $member,
            'isOwner' => $isOwner,
            'canManageGarden' => $canManageGarden,
            'canEdit' => $canEdit,
            'gardenState' => $gardenState,
            'flowerInformation' => $ownerIdx === null ? [] : $gardens->flowerInformation((int) $ownerIdx, $gardenState['items'], $localizations),
            'gardenNicknameUrl' => $canManageGarden ? route('fan-garden.nickname', ['member_code' => $member->member_code]) : null,
            'gardenSaveUrl' => $canEdit ? route('fan-garden.save', ['member_code' => $member->member_code]) : null,
            'ownerHeartBalance' => $ownerHeartBalance,
            'topVoted' => $topVoted,
            'canTestPlanting' => $canTestPlanting,
            'plantTargets' => $plantTargets->mapWithKeys(fn ($target) => [$target->idx => $plantNames[$target->idx]['name']]),
            'seedImage' => $gardens->itemImage($systemItems->get('system-seed')),
            'shopItems' => $systemItems->filter(fn ($item) => $item->item_type === 'flower')->map(fn ($item) => [
                'name' => $item->catalog_name ?? (\Illuminate\Support\Facades\Lang::has('fan_garden.flower_'.$item->flower_species_code)
                    ? __('fan_garden.flower_'.$item->flower_species_code) : $item->item_code),
                'image' => $gardens->itemImage($item), 'hearts' => $item->heart_price,
            ]),
            'seo' => [
                'title' => __('fan_garden.page_title').' | IDOL RANKING',
                'description' => __('fan_garden.page_description'),
                'robots' => 'noindex, follow',
            ],
        ]);
    }

    public function plant(Request $request, FanGarden $gardens)
    {
        $viewer = $request->attributes->get('currentMember');
        abort_unless($this->isAdmin($viewer), 403);
        $owner = $this->owner($request, $viewer, true, true);
        abort_unless((int) $owner->idx === (int) $viewer->idx, 403);
        $data = $request->validate(['idol_idx' => ['required', 'integer', 'min:1']]);
        $gardens->plant((int) $viewer->idx, (int) $data['idol_idx']);

        return redirect()->route('fan-garden.index');
    }

    public function save(Request $request, FanGarden $gardens)
    {
        $viewer = $request->attributes->get('currentMember');
        abort_unless($viewer, 403);
        $isAdmin = $this->isAdmin($viewer);
        $member = $this->owner($request, $viewer, $isAdmin, true);
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0', 'max:4294967294'],
            'background_id' => ['nullable', 'integer', 'min:1'],
            'items' => ['present', 'array', 'list', 'max:300'],
            'items.*' => ['array:key,position_x,position_y,flip_x,rotation_angle'],
            'items.*.key' => ['required', 'string', 'distinct', 'regex:/\A(?:item|flower):[1-9][0-9]{0,17}\z/'],
            'items.*.position_x' => ['required', 'numeric', 'between:0,900'],
            'items.*.position_y' => ['required', 'numeric', 'between:0,440'],
            'items.*.flip_x' => ['required', 'boolean'],
            'items.*.rotation_angle' => ['sometimes', 'integer', 'in:0,90,180,270'],
            'delete_items' => ['sometimes', 'array', 'list', 'max:300'],
            'delete_items.*' => ['integer', 'min:1', 'distinct'],
            'delete_flowers' => ['sometimes', 'array', 'list', 'max:3'],
            'delete_flowers.*' => ['integer', 'min:1', 'distinct'],
        ]);

        return response()->json($gardens->save((int) $member->idx, (int) $viewer->idx, $isAdmin, $data));
    }

    public function nickname(Request $request, FanGarden $gardens)
    {
        $viewer = $request->attributes->get('currentMember');
        abort_unless($viewer, 403);
        $owner = $this->owner($request, $viewer, $this->isAdmin($viewer), true);
        $data = $request->validate([
            'flower_idx' => ['required', 'integer', 'min:1'],
            'nickname' => ['present', 'nullable', 'string', 'max:20'],
        ]);
        $nickname = trim($data['nickname'] ?? '');
        $gardens->renameFlower((int) $owner->idx, (int) $data['flower_idx'], $nickname);

        return response()->json(['nickname' => $nickname]);
    }

    private function isAdmin(?object $viewer): bool
    {
        return $viewer !== null && (int) $viewer->member_level === 10 && (int) $viewer->is_dummy === 0;
    }

    private function owner(Request $request, ?object $viewer, bool $isAdmin, bool $strict = false): ?object
    {
        $code = $request->query('member_code');
        if ($viewer === null || $code === null || $code === $viewer->member_code) {
            return $viewer;
        }
        if (!$isAdmin) {
            abort_if($strict, 403);

            return $viewer;
        }
        abort_unless(is_string($code) && preg_match('/\A[A-Za-z0-9]{1,12}\z/', $code), 404);
        $owner = DB::table('members')->where('member_code', $code)->where('status', 'active')
            ->where('member_level', '>', 0)->whereNull('deleted_at')
            ->first(['idx', 'member_code', 'nickname', 'country_code', 'profile_image_path', 'heart_balance']);
        abort_unless($owner, 404);

        return $owner;
    }
}
