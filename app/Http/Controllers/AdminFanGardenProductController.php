<?php

namespace App\Http\Controllers;

use App\Support\FanGarden;
use App\Support\FanGardenProductNames as Names;
use App\Support\FanGardenWebp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AdminFanGardenProductController extends Controller
{
    public function index()
    {
        $categories = config('fan_garden.product_categories');
        $welcome = request()->routeIs('admin.welcome-items.*');

        return view('admin.products.index', ['products' => $this->products($welcome), 'categories' => $categories,
            'welcome' => $welcome]);
    }

    public function store(Request $request)
    {
        $data = $this->details($request);
        $translations = Names::validate($request);
        $welcome = $request->routeIs('admin.welcome-items.*');
        $idx = DB::transaction(function () use ($data, $welcome, $translations): int {
            $this->checkCategory($data['category_code'], $data['item_type']);
            $idx = DB::table('fan_garden_items')->insertGetId($data + [
                'item_code' => ($welcome ? 'welcome-' : 'product-').Str::uuid()->getHex(),
                'image_path' => '', 'display_width' => $data['item_type'] === 'background' ? FanGarden::WIDTH : 68,
                'display_height' => $data['item_type'] === 'background' ? FanGarden::HEIGHT : 1,
                'is_on_sale' => 0, 'is_active' => 0,
            ]);
            Names::save($idx, $data['product_name'], $translations);
            return $idx;
        });

        return response()->json(['idx' => $idx, 'products' => $this->products($welcome)], 201);
    }

    public function copy(int $idx)
    {
        $copyIdx = DB::transaction(function () use ($idx): int {
            $source = $this->lockProduct($idx);
            $now = now('UTC');
            $translations = DB::table('fan_garden_item_translations')->where('item_idx', $idx)
                ->orderBy('language_code')->get();
            $sourceName = $translations->firstWhere('language_code', 'ko')?->name ?: $source->product_name ?: $source->item_code;
            $item = (array) $source;
            unset($item['idx']);
            $item['item_code'] = 'product-'.Str::uuid()->getHex();
            $item['product_name'] = '[복사]'.$sourceName;
            $item['is_active'] = 0;
            $item['is_on_sale'] = 0;
            $item['welcome_enabled'] = 0;
            $item['welcome_auto_place'] = 0;
            $item['created_at'] = $now;
            $item['updated_at'] = $now;
            $copyIdx = DB::table('fan_garden_items')->insertGetId($item);

            foreach ($translations as $translation) {
                DB::table('fan_garden_item_translations')->insert([
                    'item_idx' => $copyIdx,
                    'language_code' => $translation->language_code,
                    'name' => $translation->name === '' ? '' : '[복사]'.$translation->name,
                    'description' => $translation->description,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return $copyIdx;
        });

        return response()->json(['idx' => $copyIdx, 'products' => $this->products()], 201);
    }

    public function destroy(Request $request, int $idx)
    {
        $admin = $request->attributes->get('currentMember');
        abort_unless(FanGarden::isAdmin($admin), 403);
        $permanent = DB::transaction(function () use ($idx): bool {
            $item = $this->lockProduct($idx);
            if (!str_starts_with($item->item_code, 'product-') && $item->item_code !== 'system-pot') {
                throw ValidationException::withMessages(['product' => '필수 시스템 상품은 삭제할 수 없습니다.']);
            }

            $dependent = DB::table('fan_garden_inventory')->where('item_idx', $idx)->exists()
                || DB::table('fan_garden_item_transactions')->where('item_idx', $idx)->exists()
                || DB::table('fan_garden_gifts')->where('item_idx', $idx)->exists()
                || DB::table('fan_garden_flowers')->where('item_idx', $idx)->orWhere('seed_item_idx', $idx)->exists()
                || DB::table('fan_garden_growth_images')->where('item_idx', $idx)->exists()
                || DB::table('fan_garden_seed_flower_weights')->where('seed_item_idx', $idx)->orWhere('flower_item_idx', $idx)->exists();

            if ($dependent) {
                DB::table('fan_garden_items')->where('idx', $idx)->update([
                    'deleted_at' => now('UTC'), 'is_active' => 0, 'is_on_sale' => 0,
                    'welcome_enabled' => 0, 'welcome_auto_place' => 0, 'updated_at' => now('UTC'),
                ]);
                return false;
            }

            DB::table('fan_garden_item_translations')->where('item_idx', $idx)->delete();
            DB::table('fan_garden_items')->where('idx', $idx)->delete();
            DB::afterCommit(fn () => $this->removeUnusedImage($item->image_path));
            return true;
        });

        return response()->json(['products' => $this->products(), 'permanent' => $permanent]);
    }

    public function update(Request $request, int $idx)
    {
        $data = $this->details($request);
        $translations = Names::validate($request);
        $welcome = $request->routeIs('admin.welcome-items.*');
        $states = $request->validate([
            'is_on_sale' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'],
        ], ['is_on_sale.*' => '판매 여부를 선택해 주세요.', 'is_active.*' => '사용 여부를 선택해 주세요.']);
        if ($welcome) $states = ['is_on_sale' => 0, 'is_active' => (int) $states['is_active']];
        DB::transaction(function () use ($idx, $data, $states, $translations): void {
            $item = $this->lockProduct($idx);
            if ($item->item_type !== $data['item_type']) {
                throw ValidationException::withMessages(['item_type' => '등록한 상품의 배치 유형은 변경할 수 없습니다.']);
            }
            $this->checkCategory($data['category_code'], $data['item_type'], $idx);
            if ($item->item_type === 'placeable' && $data['is_rotatable'] && $item->display_width > FanGarden::HEIGHT) {
                throw ValidationException::withMessages(['is_rotatable' => '현재 표시 너비에서는 90도 회전 시 정원 높이를 넘습니다. 너비를 먼저 줄여 주세요.']);
            }
            if (($states['is_active'] || $states['is_on_sale']) && !$this->validImage($item)) {
                throw ValidationException::withMessages(['image' => '사용하거나 판매하려면 유효한 상품 이미지를 등록해 주세요.']);
            }
            DB::table('fan_garden_items')->where('idx', $idx)->update($data + $states + ['updated_at' => now('UTC')]);
            Names::save($idx, $data['product_name'], $translations);
        });

        return response()->json(['products' => $this->products($welcome)]);
    }

    public function updateImage(Request $request, int $idx)
    {
        $welcome = $request->routeIs('admin.welcome-items.*');
        $data = $request->validate([
            'width' => ['required', 'integer', 'min:1', 'max:'.FanGarden::WIDTH],
            'image' => ['sometimes', 'required', 'file', 'mimetypes:image/png,image/gif,image/webp', 'max:8192'],
        ], [
            'width.*' => '표시 너비를 1~900픽셀 사이의 정수로 입력해 주세요.',
            'image.*' => '8MB 이하의 PNG, GIF 또는 WebP 이미지를 선택해 주세요.',
        ]);
        $upload = $request->file('image');
        $prepared = null;
        if ($upload) {
            $source = $upload->getPathname();
            try {
                // 등록 후 바뀌지 않는 상품 유형을 읽고, 변환은 행 잠금 전에 끝낸다.
                $itemType = DB::table('fan_garden_items')->where('idx', $idx)
                    ->whereIn('item_type', ['placeable', 'background'])->value('item_type');
                abort_if($itemType === null, 404);
                $prepared = FanGardenWebp::prepare($source, isBackground: $itemType === 'background');
            } finally {
                if (is_uploaded_file($source)) @unlink($source);
            }
        }
        $disk = Storage::disk('public');
        $newPath = null;
        $oldPath = null;
        try {
            DB::transaction(function () use ($idx, $data, $prepared, $disk, &$newPath, &$oldPath): void {
                $item = $this->lockProduct($idx);
                $oldPath = $item->image_path;
                $sourcePath = str_starts_with($oldPath, 'fan-garden/') ? $disk->path($oldPath) : public_path($oldPath);
                $dimensions = $prepared ? array_slice($prepared, 1) : @getimagesize($sourcePath);
                if (!$dimensions || !$dimensions[0] || !$dimensions[1]) {
                    throw ValidationException::withMessages(['image' => '표시 크기를 변경할 상품 이미지가 없습니다.']);
                }
                // 배경은 논리 정원 전체에 표시하며 일반 배치 소품의 원본 비율 치수를 사용하지 않는다.
                $width = $item->item_type === 'background' ? FanGarden::WIDTH : (int) $data['width'];
                $height = $item->item_type === 'background' ? FanGarden::HEIGHT
                    : max(1, (int) round($width * $dimensions[1] / $dimensions[0]));
                if ($item->item_type === 'placeable' && ($height > FanGarden::HEIGHT
                    || ($item->is_rotatable && $width > FanGarden::HEIGHT))) {
                    throw ValidationException::withMessages(['width' => '회전을 포함해 정원 안에 들어오는 표시 크기를 입력해 주세요.']);
                }
                if ($prepared) {
                    $newPath = "fan-garden/products/{$idx}/".Str::uuid().'.webp';
                    if (!$disk->put($newPath, $prepared[0])) {
                        throw ValidationException::withMessages(['image' => '상품 이미지를 저장하지 못했습니다.']);
                    }
                }
                DB::table('fan_garden_items')->where('idx', $idx)->update([
                    'image_path' => $newPath ?? $oldPath, 'display_width' => $width,
                    'display_height' => $height, 'updated_at' => now('UTC'),
                ]);
            });
        } catch (\Throwable $exception) {
            if ($newPath) $disk->delete($newPath);
            throw $exception;
        }
        if ($newPath && $oldPath) DB::afterCommit(fn () => $this->removeUnusedImage($oldPath));

        return response()->json(['products' => $this->products($welcome)]);
    }

    public function updateWelcomeGrant(Request $request, int $idx)
    {
        $data = array_map('intval', $request->validate([
            'enabled' => ['required_without:place', 'boolean'],
            'place' => ['required_without:enabled', 'boolean'],
        ]));
        $updates = [];
        foreach (['enabled' => 'welcome_enabled', 'place' => 'welcome_auto_place'] as $field => $column) {
            if (array_key_exists($field, $data)) {
                $updates[$column] = $data[$field];
            }
        }
        DB::transaction(function () use ($idx, $updates): void {
            $this->lockProduct($idx);
            DB::table('fan_garden_items')->where('idx', $idx)
                ->update($updates + ['updated_at' => now('UTC')]);
        });

        return response()->json($data);
    }

    public function testWelcomeGrant(Request $request, int $idx)
    {
        $actor = $request->attributes->get('currentMember');
        $inventoryIdx = DB::transaction(function () use ($idx, $actor): ?int {
            $admin = FanGarden::accessibleMembers()->where('members.idx', $actor->idx)->lockForUpdate()->first();
            abort_unless(FanGarden::isAdmin($admin), 403);
            $this->lockProduct($idx);

            return FanGarden::recordWelcomeGrant((int) $admin->idx, $idx, (int) $admin->idx);
        });

        abort_if($inventoryIdx === null, 422, __('fan_garden.inventory_full'));

        return response()->json(['inventory_idx' => $inventoryIdx], 201);
    }

    private function details(Request $request): array
    {
        $data = $request->validate([
            'product_name' => ['required', 'string', 'max:200'],
            'category_code' => ['required', 'string', Rule::in(config('fan_garden.product_categories'))],
            'item_type' => ['required', 'in:placeable,background'],
            'heart_price' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            'sales_limit' => ['sometimes', 'required', 'integer', 'between:0,4294967295'],
            'is_admin_only' => ['sometimes', 'required', 'boolean'],
            'duration_mode' => ['required', 'in:permanent,days'],
            'duration_days' => ['required_if:duration_mode,days', 'nullable', 'integer', 'min:1', 'max:65535'],
            'is_flippable' => ['required', 'boolean'], 'is_rotatable' => ['required', 'boolean'],
            'is_removable' => ['required', 'boolean'], 'is_deletable' => ['required', 'boolean'],
        ], [
            'product_name.*' => '상품명을 200자 이내로 입력해 주세요.',
            'category_code.*' => '목록에서 일반 상품 카테고리를 선택해 주세요.',
            'item_type.*' => '배치 유형을 선택해 주세요.',
            'heart_price.*' => '하트 가격을 0 이상의 정수로 입력해 주세요.',
            'sales_limit.*' => '판매 수량 제한은 0~4,294,967,295 사이의 정수로 입력해 주세요.',
            'duration_mode.*' => '사용기간을 선택해 주세요.',
            'duration_days.*' => '사용기간은 1~65,535일로 입력해 주세요.',
        ]);
        if ($data['item_type'] === 'background') {
            $data['is_flippable'] = 0;
            $data['is_rotatable'] = 0;
        }
        $data['duration_days'] = $data['duration_mode'] === 'permanent' ? null : (int) $data['duration_days'];
        unset($data['duration_mode']);
        if ($request->routeIs('admin.welcome-items.*')) {
            $data['item_type'] = 'placeable';
            $data['heart_price'] = 0;
            $data['sales_limit'] = 0;
            $data['duration_days'] = null;
            $data['is_admin_only'] = 0;
        }
        return $data;
    }

    private function checkCategory(string $code, string $type, ?int $exclude = null): void
    {
        $existing = DB::table('fan_garden_items')->where('category_code', $code)
            ->when($exclude, fn ($query) => $query->where('idx', '<>', $exclude))
            ->where('item_type', '<>', $type)->exists();
        if ($existing) throw ValidationException::withMessages(['category_code' => '같은 카테고리는 동일한 배치 유형으로 등록해 주세요.']);
    }

    private function lockProduct(int $idx): object
    {
        $item = DB::table('fan_garden_items')->where('idx', $idx)
            ->whereIn('item_type', ['placeable', 'background'])->whereNull('deleted_at')->lockForUpdate()->first();
        abort_unless($item, 404);
        abort_unless(str_starts_with($item->item_code, 'welcome-') === request()->routeIs('admin.welcome-items.*'), 404);
        return $item;
    }

    private function validImage(object $item): bool
    {
        $path = (string) $item->image_path;
        if (preg_match('~\Afan-garden/products/[1-9][0-9]*/[0-9a-f-]{36}\.webp\z~D', $path)) {
            $file = Storage::disk('public')->path($path);
        } elseif (preg_match('~\Afan-garden/'.preg_quote($item->category_code, '~').'/[a-zA-Z0-9_/-]+\.webp\z~D', $path)) {
            $file = Storage::disk('public')->path($path);
        } elseif (str_starts_with($path, 'images/fan-garden/')) {
            $file = public_path($path);
        } else {
            return false;
        }
        return is_file($file) && (@getimagesize($file)[2] ?? null) === IMAGETYPE_WEBP;
    }

    private function products(bool $welcome = false): array
    {
        $categories = config('fan_garden.product_categories');

        $items = DB::table('fan_garden_items as item')
            ->whereIn('item.item_type', ['placeable', 'background'])->whereNull('item.deleted_at')
            ->orderBy('item.sort_order')->orderBy('item.idx')
            ->where('item.item_code', $welcome ? 'like' : 'not like', 'welcome-%')
            ->select('item.*')
            ->selectSub(FanGarden::successfulSales()->selectRaw('COUNT(*)')->whereColumn('item_idx', 'item.idx'), 'sold_quantity')
            ->get();
        $names = Names::forItems($items->pluck('idx'));
        $ownedMembers = collect();
        $usingMembers = collect();
        if (!$welcome && $items->isNotEmpty()) {
            $inventory = fn () => FanGarden::availableInventory(DB::table('fan_garden_inventory as inv'), now('UTC'))
                ->whereIn('inv.item_idx', $items->pluck('idx'));
            $ownedMembers = $inventory()->groupBy('inv.item_idx')
                ->selectRaw('inv.item_idx, COUNT(DISTINCT inv.member_idx) AS member_count')->pluck('member_count', 'item_idx');
            $usingMembers = $inventory()->join('fan_gardens as garden', 'garden.member_idx', '=', 'inv.member_idx')
                ->where(fn ($query) => $query->whereColumn('garden.background_inventory_idx', 'inv.idx')
                    ->orWhereExists(fn ($query) => $query->selectRaw('1')->from('fan_garden_placements as placement')
                        ->whereColumn('placement.garden_idx', 'garden.idx')->whereColumn('placement.inventory_idx', 'inv.idx')))
                ->groupBy('inv.item_idx')
                ->selectRaw('inv.item_idx, COUNT(DISTINCT inv.member_idx) AS member_count')->pluck('member_count', 'item_idx');
        }

        return $items->map(function ($item) use ($categories, $names, $ownedMembers, $usingMembers): array {
                $translations = $names->get($item->idx, []);
                $source = ($translations['ko'] ?? '') ?: $item->product_name;
                $path = (string) $item->image_path;
                $image = str_starts_with($path, 'fan-garden/') ? Storage::disk('public')->url($path)
                    : (str_starts_with($path, 'images/fan-garden/') ? asset($path) : null);
                return [
                    'idx' => (int) $item->idx, 'name' => $source ?: $item->item_code,
                    'product_name' => $source ?: '',
                    'translations' => array_intersect_key($translations, Names::targetLocales()),
                    'category_code' => $item->category_code, 'item_type' => $item->item_type,
                    'category_label' => in_array($item->category_code, $categories, true)
                        ? __('fan_garden.category_'.$item->category_code, [], 'ko')
                        : '기존 코드: '.$item->category_code,
                    'image' => $image, 'width' => (int) $item->display_width, 'height' => (int) $item->display_height,
                    'heart_price' => (int) $item->heart_price, 'duration_days' => $item->duration_days === null ? null : (int) $item->duration_days,
                    'sales_limit' => (int) $item->sales_limit, 'sold_quantity' => (int) $item->sold_quantity,
                    'is_admin_only' => (int) $item->is_admin_only,
                    'is_flippable' => (int) $item->is_flippable, 'is_rotatable' => (int) $item->is_rotatable,
                    'is_removable' => (int) $item->is_removable, 'is_deletable' => (int) $item->is_deletable,
                    'is_on_sale' => (int) $item->is_on_sale, 'is_active' => (int) $item->is_active,
                    'welcome_enabled' => (int) $item->welcome_enabled,
                    'welcome_auto_place' => (int) $item->welcome_auto_place,
                    'owning_members' => (int) $ownedMembers->get($item->idx, 0),
                    'using_members' => (int) $usingMembers->get($item->idx, 0),
                ];
            })->all();
    }

    private function removeUnusedImage(string $path): void
    {
        if (!preg_match('~\Afan-garden/products/[1-9][0-9]*/[0-9a-f-]{36}\.webp\z~D', $path)) return;
        try {
            if (DB::table('fan_garden_items')->useWritePdo()->where('image_path', $path)->exists()
                || DB::table('fan_garden_growth_images')->useWritePdo()->where('image_path', $path)->exists()
                || DB::table('fan_garden_inventory as inventory')->useWritePdo()
                    ->join('fan_garden_items as item', 'item.idx', '=', 'inventory.item_idx')->where('item.image_path', $path)->exists()
                || DB::table('fan_garden_placements as placement')->useWritePdo()
                    ->join('fan_garden_inventory as inventory', 'inventory.idx', '=', 'placement.inventory_idx')
                    ->join('fan_garden_items as item', 'item.idx', '=', 'inventory.item_idx')->where('item.image_path', $path)->exists()
                || DB::table('fan_garden_item_transactions as transaction')->useWritePdo()
                    ->join('fan_garden_items as item', 'item.idx', '=', 'transaction.item_idx')->where('item.image_path', $path)->exists()) return;
            if (!Storage::disk('public')->delete($path)) report(new \RuntimeException('Could not remove a replaced Fan Garden product image.'));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
