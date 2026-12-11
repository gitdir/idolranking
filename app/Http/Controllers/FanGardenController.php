<?php

namespace App\Http\Controllers;

use App\Support\BusinessTime;
use App\Support\FanGarden;
use App\Support\FanGardenGuestbook;
use App\Support\FanGardenVisitors;
use App\Support\IdolLocalizationResolver;
use App\Support\ManagedImageStorage;
use App\Support\PublicRanking;
use App\Support\PublicRssFeed;
use App\Support\PublicUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FanGardenController extends Controller
{
    private const TITLE_LIMIT = 30;
    private const DESCRIPTION_LIMIT = 200;

    public function __invoke(Request $request, IdolLocalizationResolver $localizations, PublicRanking $ranking, FanGarden $gardens)
    {
        $viewer = $request->attributes->get('currentMember');

        if ($viewer !== null) {
            return redirect()->route('fan-garden.show', ['member_code' => $viewer->member_code]);
        }

        return $this->discover($request, $localizations, $ranking, $gardens);
    }

    public function show(Request $request, string $member_code, IdolLocalizationResolver $localizations, PublicRanking $ranking, FanGarden $gardens)
    {
        return $this->renderGarden($request, $this->owner($member_code), $localizations, $ranking, $gardens);
    }

    public function random(Request $request, IdolLocalizationResolver $localizations, PublicRanking $ranking, FanGarden $gardens)
    {
        $from = $request->query('from');
        $viewer = $request->attributes->get('currentMember');
        $excluded = array_values(array_filter([is_string($from) ? $from : null, $viewer?->member_code]));

        return $this->discover($request, $localizations, $ranking, $gardens, $excluded);
    }

    private function discover(Request $request, IdolLocalizationResolver $localizations, PublicRanking $ranking, FanGarden $gardens, array $excluded = [])
    {
        $candidates = $gardens->randomCandidates($excluded);
        if ($candidates->isEmpty() && $excluded !== []) {
            $candidates = $gardens->randomCandidates();
        }

        if ($candidates->isEmpty()) {
            return $this->renderGarden($request, null, $localizations, $ranking, $gardens);
        }

        return redirect()->route('fan-garden.show', ['member_code' => $candidates->random()])
            ->header('Cache-Control', 'no-store');
    }

    private function renderGarden(Request $request, ?object $member, IdolLocalizationResolver $localizations, PublicRanking $ranking, FanGarden $gardens)
    {
        $viewer = $request->attributes->get('currentMember');
        $isAdmin = $this->isAdmin($viewer);
        $isOwner = $viewer !== null && $member !== null && (int) $viewer->idx === (int) $member->idx;
        $canManageGarden = $member !== null && $this->canManageGarden($viewer, $member);
        $canEdit = $canManageGarden;
        $ownerIdx = $member?->idx;
        $ownerHeartBalance = $canManageGarden
            ? (int) ($isOwner ? $viewer->heart_balance : DB::table('members')->where('idx', $ownerIdx)->value('heart_balance'))
            : null;
        $gardenState = $ownerIdx !== null
            ? $gardens->read((int) $ownerIdx, $canEdit, $canManageGarden) : ['items' => [], 'background' => null];
        $canTestPlanting = $isAdmin && $isOwner;
        $canPlant = $isOwner;
        $activeFlowerCount = $canPlant ? ($gardenState['active_flower_count'] ?? DB::table('fan_garden_flowers as flower')
            ->join('fan_gardens as garden', 'garden.idx', '=', 'flower.garden_idx')
            ->where('garden.member_idx', $ownerIdx)->whereNull('flower.deleted_at')->count()) : 0;
        $plantTargets = $canTestPlanting && $activeFlowerCount < FanGarden::MAX_FLOWERS
            ? $gardens->plantTargets((int) $member->idx) : collect();
        $plantNames = $localizations->resolveMany($plantTargets);
        $systemItems = $gardens->systemItems($isAdmin);
        $topVoted = [];
        if ($ownerIdx !== null) {
            $rows = $gardens->topAffectionTargets((int) $ownerIdx);
            $names = $localizations->resolveMany($rows);
            $images = $ranking->representativeImageUrls($rows->pluck('idx')->all(), ...BusinessTime::month());
            $flowerPreviews = $gardens->affectionFlowerPreviews((int) $ownerIdx, $rows->pluck('idx')->all());
            $canPlantTarget = $canPlant && $activeFlowerCount < FanGarden::MAX_FLOWERS;
            $topVoted = $rows->map(fn (object $row): array => [
                'idx' => (int) $row->idx,
                'name' => $names[$row->idx]['name'],
                'url' => PublicUrl::idol($row, localized: true),
                'image' => $images[$row->idx] ?? ManagedImageStorage::publicUrl($row->image_path),
                'flower_preview' => $flowerPreviews->get($row->idx),
                'has_flower' => $row->active_flower_idx !== null,
                'affection' => $gardens->affection($row, $canPlantTarget, $canTestPlanting),
            ])->all();
        }

        $customTitle = $gardenState['title'] ?? null;
        $gardenTitle = $member === null ? null : ($customTitle ?? $this->defaultTitle($member));
        $gardenIndexable = $ownerIdx !== null && (int) $member->member_level !== 10
            && DB::table('fan_gardens')->where('member_idx', $ownerIdx)->exists();
        $shopItems = $gardens->shopProducts($isAdmin);
        $categoryLabels = collect(config('fan_garden.product_categories'))
            ->mapWithKeys(fn ($code) => [$code => __('fan_garden.category_'.$code)]);

        return view('fan-garden.index', [
            'member' => $member,
            'guestbook' => $ownerIdx === null ? null : FanGardenGuestbook::page((int) $ownerIdx),
            'recentVisitors' => $ownerIdx === null ? collect() : FanGardenVisitors::recent(
                (int) $ownerIdx,
                $viewer !== null && $request->isMethod('GET') ? (int) $viewer->idx : null,
            ),
            'visitorViewerIdx' => $viewer?->idx,
            'isOwner' => $isOwner,
            'myGardenUrl' => $viewer !== null && $member !== null && !$isOwner
                ? route('fan-garden.show', ['member_code' => $viewer->member_code]) : null,
            'canManageGarden' => $canManageGarden,
            'canEdit' => $canEdit,
            'gardenState' => $gardenState,
            'inventoryLabels' => collect([
                'all' => 'category_all',
                'permanent' => 'inventory_permanent', 'duration' => 'inventory_duration',
                'remaining' => 'inventory_remaining', 'days' => 'inventory_days',
                'hours' => 'inventory_hours', 'placed' => 'inventory_placed',
                'place' => 'inventory_place', 'retrieve' => 'inventory_retrieve', 'apply' => 'inventory_apply_background',
                'delete' => 'delete', 'default' => 'edit_default_background',
                'unavailable' => 'inventory_edit_unavailable', 'confirm' => 'edit_confirm_delete',
            ])->map(fn ($key) => __('fan_garden.'.$key))->all(),
            'inventoryCategories' => $categoryLabels->all(),
            'flowerInformation' => $ownerIdx === null ? [] : $gardens->flowerInformation((int) $ownerIdx, $gardenState['items'], $localizations),
            'gardenNicknameUrl' => $canManageGarden ? route('fan-garden.nickname', ['member_code' => $member->member_code]) : null,
            'gardenTitle' => $gardenTitle,
            'customGardenTitle' => $customTitle,
            'gardenTitleLimit' => self::TITLE_LIMIT,
            'gardenDescription' => $gardenState['description'] ?? null,
            'structuredData' => $gardenIndexable
                ? \App\Support\StructuredData::garden($gardenTitle, $gardenState['description'] ?? null,
                    route('fan-garden.show', ['member_code' => $member->member_code])) : null,
            'gardenDescriptionLimit' => self::DESCRIPTION_LIMIT,
            'gardenSaveUrl' => $canEdit ? route('fan-garden.save', ['member_code' => $member->member_code]) : null,
            'ownerHeartBalance' => $ownerHeartBalance,
            'topVoted' => $topVoted,
            'canTestPlanting' => $canTestPlanting,
            'canPlant' => $canPlant,
            'plantTargets' => $plantTargets->mapWithKeys(fn ($target) => [$target->idx => $plantNames[$target->idx]['name']]),
            'seedImage' => $gardens->itemImage($systemItems->get('system-seed')),
            'shopItems' => $shopItems,
            'shopCategories' => $categoryLabels,
            'shopBalance' => $viewer === null ? null : (int) $viewer->heart_balance,
            'seo' => [
                'url' => $member === null ? route('fan-garden.index') : route('fan-garden.show', ['member_code' => $member->member_code]),
                'title' => ($gardenTitle ?? __('fan_garden.page_title')).' | IDOL RANKING',
                'description' => __('fan_garden.page_description'),
                'image' => 'images/fan-garden/garden-scene.webp',
                'robots' => $gardenIndexable ? 'index, follow' : 'noindex, follow',
            ],
        ]);
    }

    public function shopStock(Request $request, FanGarden $gardens)
    {
        return response()->json((object) $gardens->shopStock($this->isAdmin($request->attributes->get('currentMember')))->all())
            ->header('Cache-Control', 'no-store');
    }

    public function purchase(Request $request, FanGarden $gardens)
    {
        $viewer = $request->attributes->get('currentMember');
        abort_unless($viewer, 401, __('ui.sign_in'));

        $data = $request->validate([
            'item_id' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'integer', 'min:0'],
            'duration_days' => ['present', 'nullable', 'integer', 'between:1,65535'],
            'request_key' => ['required', 'regex:/\A[0-9a-f]{32}\z/'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json($gardens->purchaseQuantity(
            (int) $viewer->idx, (int) $data['item_id'], (int) $data['price'],
            $data['duration_days'] === null ? null : (int) $data['duration_days'], $data['request_key'], (int) ($data['quantity'] ?? 1),
        ));
    }

    public function plant(Request $request, string $member_code, FanGarden $gardens)
    {
        $viewer = $request->attributes->get('currentMember');
        abort_unless($viewer, 403);
        $owner = $this->owner($member_code);
        abort_unless((int) $owner->idx === (int) $viewer->idx, 403);
        $data = $request->validate(['idol_idx' => ['required', 'integer', 'min:1']]);
        $gardens->plant((int) $viewer->idx, (int) $data['idol_idx']);

        return redirect()->route('fan-garden.show', ['member_code' => $owner->member_code]);
    }

    public function save(Request $request, string $member_code, FanGarden $gardens)
    {
        $viewer = $request->attributes->get('currentMember');
        abort_unless($viewer, 403);
        $isAdmin = $this->isAdmin($viewer);
        $member = $this->owner($member_code);
        abort_unless($this->canManageGarden($viewer, $member), 403);
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0', 'max:4294967294'],
            'background_id' => ['nullable', 'integer', 'min:1'],
            'items' => ['present', 'array', 'list', 'max:300'],
            'items.*' => ['array:key,position_x,position_y,flip_x,rotation_angle,scale'],
            'items.*.key' => ['required', 'string', 'distinct', 'regex:/\A(?:item|flower):[1-9][0-9]{0,17}\z/'],
            'items.*.position_x' => ['required', 'numeric', 'between:'.FanGarden::MIN_X.','.FanGarden::MAX_X],
            'items.*.position_y' => ['required', 'numeric', 'between:'.FanGarden::MIN_Y.','.FanGarden::MAX_Y],
            'items.*.flip_x' => ['required', 'boolean'],
            'items.*.rotation_angle' => ['sometimes', 'integer', 'in:0,90,180,270'],
            'items.*.scale' => ['sometimes', 'numeric', 'between:0.5,2'],
            'delete_items' => ['sometimes', 'array', 'list', 'max:300'],
            'delete_items.*' => ['integer', 'min:1', 'distinct'],
            'delete_flowers' => ['sometimes', 'array', 'list', 'max:3'],
            'delete_flowers.*' => ['integer', 'min:1', 'distinct'],
        ]);

        return response()->json($gardens->save((int) $member->idx, (int) $viewer->idx, $isAdmin, $data));
    }

    public function nickname(Request $request, string $member_code, FanGarden $gardens)
    {
        $viewer = $request->attributes->get('currentMember');
        abort_unless($viewer, 403);
        $owner = $this->owner($member_code);
        abort_unless($this->canManageGarden($viewer, $owner), 403);
        $data = $request->validate([
            'flower_idx' => ['required', 'integer', 'min:1'],
            'nickname' => ['present', 'nullable', 'string', 'max:20'],
        ]);
        $nickname = trim($data['nickname'] ?? '');
        $gardens->renameFlower((int) $owner->idx, (int) $data['flower_idx'], $nickname);

        return response()->json(['nickname' => $nickname]);
    }

    public function title(Request $request, string $member_code, FanGarden $gardens)
    {
        $owner = $this->owner($member_code);
        abort_unless($this->canManageGarden($request->attributes->get('currentMember'), $owner), 403);
        $data = $request->validate([
            'title' => ['bail', 'present', 'nullable', 'string', 'max:'.self::TITLE_LIMIT, 'not_regex:/[\r\n]/'],
        ], [
            'title.max' => __('fan_garden.garden_title_too_long', ['max' => self::TITLE_LIMIT]),
            'title.not_regex' => __('fan_garden.garden_title_error'),
        ]);
        $title = $data['title'] ?? null;
        $gardens->updateTitle((int) $owner->idx, $title);

        return response()->json(['title' => $title ?? $this->defaultTitle($owner), 'custom_title' => $title]);
    }

    public function description(Request $request, string $member_code, FanGarden $gardens)
    {
        $owner = $this->owner($member_code);
        $viewer = $request->attributes->get('currentMember');
        abort_unless($viewer && (int) $viewer->idx === (int) $owner->idx, 403);
        $value = $request->input('description');
        if (is_string($value)) {
            $request->merge(['description' => str_replace(["\r\n", "\r"], "\n", $value)]);
        }
        $data = $request->validate([
            'description' => ['bail', 'present', 'nullable', 'string', 'max:'.self::DESCRIPTION_LIMIT],
        ], [
            'description.max' => __('fan_garden.garden_description_too_long', ['max' => self::DESCRIPTION_LIMIT]),
        ]);
        $description = $data['description'] ?? null;
        $gardens->updateDescription((int) $owner->idx, $description);

        return response()->json(['description' => $description ?? __('fan_garden.garden_description_empty'), 'custom_description' => $description]);
    }

    private function defaultTitle(object $owner): string
    {
        return filled($owner->nickname) ? __('fan_garden.garden_default_title', ['nickname' => $owner->nickname]) : __('fan_garden.page_title');
    }

    public function writeGuestbook(Request $request, string $member_code)
    {
        $viewer = $request->attributes->get('currentMember');
        abort_unless($viewer, 403);
        $owner = $this->owner($member_code);
        $body = $request->input('guestbook_body');
        if (is_string($body)) {
            $request->merge(['guestbook_body' => str_replace(["\r\n", "\r"], "\n", $body)]);
        }
        $data = $request->validate([
            'guestbook_body' => ['bail', 'required', 'string', 'max:'.FanGardenGuestbook::MAX_LENGTH,
                function ($attribute, $value, $fail) {
                    if (FanGardenGuestbook::containsLink($value)) {
                        $fail(__('fan_garden.guestbook_links_forbidden'));
                    }
                }],
        ], ['guestbook_body.max' => __('fan_garden.guestbook_too_long', ['max' => FanGardenGuestbook::MAX_LENGTH])]);
        DB::table('fan_garden_guestbook_entries')->insert([
            'owner_member_idx' => $owner->idx, 'author_member_idx' => $viewer->idx,
            'body' => $data['guestbook_body'], 'created_at' => now('UTC'),
        ]);

        return redirect()->route('fan-garden.show', ['member_code' => $owner->member_code])->withFragment('garden-guestbook');
    }

    public function deleteVisitor(Request $request, string $member_code, string $visit)
    {
        $viewer = $request->attributes->get('currentMember');
        abort_unless($viewer, 403);
        $owner = $this->owner($member_code);
        $gardenIdx = DB::table('fan_gardens')->where('member_idx', $owner->idx)->value('idx');
        abort_unless($gardenIdx, 404);
        $record = DB::table('fan_garden_visitors')->where('idx', $visit)->where('garden_idx', $gardenIdx)
            ->first(['visitor_member_idx']);
        abort_unless($record, 404);

        // 정원 소유자는 모든 방문 기록을, 방문자는 타인 정원에 남긴 자신의 기록만 삭제할 수 있다.
        $isOwner = (int) $viewer->idx === (int) $owner->idx;
        abort_unless($isOwner || (int) $record->visitor_member_idx === (int) $viewer->idx, 403);

        // 선택한 기록 한 행만 지우며 방문 통계와 다른 정원의 기록은 건드리지 않는다.
        DB::table('fan_garden_visitors')->where('idx', $visit)->where('garden_idx', $gardenIdx)->delete();

        return response()->noContent();
    }

    public function deleteGuestbook(Request $request, string $member_code, string $entry)
    {
        $viewer = $request->attributes->get('currentMember');
        abort_unless($viewer, 403);
        $owner = $this->owner($member_code);
        $record = FanGardenGuestbook::visibleEntries((int) $owner->idx)->where('entry.idx', $entry)->first(['entry.author_member_idx']);
        abort_unless($record, 404);
        abort_unless(FanGardenGuestbook::mayDelete($viewer, (int) $owner->idx, (int) $record->author_member_idx), 403);
        DB::table('fan_garden_guestbook_entries')->where('idx', $entry)->where('owner_member_idx', $owner->idx)
            ->whereNull('deleted_at')->update(['deleted_at' => now('UTC')]);

        return redirect()->route('fan-garden.show', ['member_code' => $owner->member_code])->withFragment('garden-guestbook');
    }

    public function suspendGuestbookAuthor(Request $request, string $member_code, string $entry)
    {
        $admin = $request->attributes->get('currentMember');
        abort_unless($this->isAdmin($admin), 403);
        $owner = $this->owner($member_code);

        DB::transaction(function () use ($owner, $entry, $admin): void {
            $authorIdx = DB::table('fan_garden_guestbook_entries')->where('idx', $entry)
                ->where('owner_member_idx', $owner->idx)->value('author_member_idx');
            abort_if($authorIdx === null, 404);
            $author = DB::table('members')->where('idx', $authorIdx)->lockForUpdate()
                ->first(['idx', 'member_level']);
            abort_if($author === null, 404);
            abort_if((int) $author->member_level === 10 || (int) $author->idx === (int) $admin->idx, 403);
            $record = DB::table('fan_garden_guestbook_entries')->where('idx', $entry)
                ->where('owner_member_idx', $owner->idx)->whereNull('deleted_at')->lockForUpdate()
                ->first(['idx', 'author_member_idx']);
            abort_if($record === null || (int) $record->author_member_idx !== (int) $author->idx, 404);
            DB::table('fan_garden_guestbook_entries')->where('idx', $entry)->update(['deleted_at' => now('UTC')]);
            DB::table('members')->where('idx', $author->idx)->update(['status' => 'suspended', 'updated_at' => now('UTC')]);
            DB::afterCommit([PublicRssFeed::class, 'invalidate']);
            \App\Support\AdminActivityLogger::record((int) $admin->idx, 'member_restricted', 'member', (int) $author->idx,
                'Fan Garden guestbook entry '.$entry.' deleted', 'Guestbook entry and account suspended');
        });

        return redirect()->route('fan-garden.show', ['member_code' => $owner->member_code])->withFragment('garden-guestbook');
    }

    public function reportGuestbook(Request $request, string $member_code, string $entry)
    {
        $viewer = $request->attributes->get('currentMember');
        abort_unless($viewer, 403);
        $owner = $this->owner($member_code);
        $data = $request->validate([
            'reason' => ['required', Rule::in(['spam', 'harassment_hate', 'inappropriate_content', 'other'])],
            'details' => ['nullable', 'string', 'max:2000', 'required_if:reason,other'],
        ]);

        return DB::transaction(function () use ($owner, $entry, $viewer, $data) {
            $record = FanGardenGuestbook::visibleEntries((int) $owner->idx)->where('entry.idx', $entry)
                ->lockForUpdate()->first(['entry.author_member_idx']);
            abort_unless($record, 404, __('ui.comment_not_found'));
            abort_if((int) $record->author_member_idx === (int) $viewer->idx, 422, __('ui.cannot_report_own_comment'));
            $reports = DB::table('fan_garden_guestbook_reports');
            if ($reports->where('entry_idx', $entry)->where('reporter_member_idx', $viewer->idx)->exists()) {
                return response()->json(['success' => false, 'message' => __('ui.already_reported_comment')], 409);
            }
            DB::table('fan_garden_guestbook_reports')->insert([
                'entry_idx' => $entry, 'reporter_member_idx' => $viewer->idx,
                'reason' => $data['reason'], 'details' => $data['details'] ?? null, 'created_at' => now('UTC'),
            ]);

            return response()->json(['success' => true, 'message' => __('ui.report_submitted_thanks')], 201);
        }, 3);
    }

    private function canManageGarden(?object $viewer, object $owner): bool
    {
        return $viewer !== null && ((int) $viewer->idx === (int) $owner->idx || $this->isAdmin($viewer));
    }

    private function isAdmin(?object $viewer): bool
    {
        return FanGarden::isAdmin($viewer);
    }

    private function owner(string $code): object
    {
        $owner = FanGarden::accessibleMembers()->where('member_code', $code)
            ->first(['idx', 'member_code', 'nickname', 'country_code', 'profile_image_path', 'member_level']);
        abort_unless($owner, 404);

        return $owner;
    }

}
