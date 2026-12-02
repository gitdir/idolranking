<?php

namespace App\Http\Controllers;

use App\Support\FanGarden;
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
            'welcome' => $welcome,
            'welcomeItemIdx' => (int) DB::table('site_settings')->where('setting_key', 'fan_garden_welcome_item_idx')->value('setting_value'),
            'welcomeEnabled' => DB::table('site_settings')->where('setting_key', 'fan_garden_welcome_enabled')->value('setting_value') === '1']);
    }

    public function store(Request $request)
    {
        $data = $this->details($request);
        $welcome = $request->routeIs('admin.welcome-items.*');
        $idx = DB::transaction(function () use ($data, $welcome): int {
            $this->checkCategory($data['category_code'], $data['item_type']);
            $idx = DB::table('fan_garden_items')->insertGetId($data + [
                'item_code' => ($welcome ? 'welcome-' : 'product-').Str::uuid()->getHex(),
                'image_path' => '', 'display_width' => $data['item_type'] === 'background' ? FanGarden::WIDTH : 68,
                'display_height' => $data['item_type'] === 'background' ? FanGarden::HEIGHT : 1,
                'is_on_sale' => 0, 'is_active' => 0,
            ]);
            $this->saveKoreanName($idx, $data['product_name']);
            return $idx;
        });

        return response()->json(['idx' => $idx, 'products' => $this->products($welcome)], 201);
    }

    public function update(Request $request, int $idx)
    {
        $data = $this->details($request);
        $welcome = $request->routeIs('admin.welcome-items.*');
        $states = $request->validate([
            'is_on_sale' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'],
        ], ['is_on_sale.*' => '판매 여부를 선택해 주세요.', 'is_active.*' => '사용 여부를 선택해 주세요.']);
        if ($welcome) $states = ['is_on_sale' => 0, 'is_active' => (int) $states['is_active']];
        DB::transaction(function () use ($idx, $data, $states): void {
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
            $this->saveKoreanName($idx, $data['product_name']);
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

    public function selectWelcome(Request $request)
    {
        $data = $request->validate(['item_idx' => ['required', 'integer', 'min:0'], 'enabled' => ['required', 'boolean']]);
        DB::transaction(function () use ($data, $request): void {
            $idx = (int) $data['item_idx'];
            if ($idx > 0) {
                $item = DB::table('fan_garden_items')->where('idx', $idx)->where('item_type', 'placeable')
                    ->where('item_code', 'like', 'welcome-%')->where('is_active', 1)
                    ->where('is_on_sale', 0)->whereNull('duration_days')->lockForUpdate()->first();
                if (!$item || !$this->validImage($item) || !$item->display_width || !$item->display_height) {
                    throw ValidationException::withMessages(['item_idx' => '사용 가능한 웰컴 아이템을 선택해 주세요.']);
                }
            } elseif ($data['enabled']) {
                throw ValidationException::withMessages(['item_idx' => '자동 지급할 웰컴 아이템을 선택해 주세요.']);
            }
            foreach (['fan_garden_welcome_item_idx' => (string) $idx, 'fan_garden_welcome_enabled' => $data['enabled'] ? '1' : '0'] as $key => $value) {
                DB::table('site_settings')->updateOrInsert(['setting_key' => $key], [
                    'setting_value' => $value, 'updated_by_member_idx' => $request->attributes->get('currentMember')->idx,
                    'updated_at' => now('UTC'),
                ]);
            }
        });
        return back()->with('admin_success', '웰컴 아이템 설정을 저장했습니다.');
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

    private function saveKoreanName(int $idx, string $name): void
    {
        DB::table('fan_garden_item_translations')->updateOrInsert(
            ['item_idx' => $idx, 'language_code' => 'ko'],
            ['name' => $name, 'updated_at' => now('UTC')],
        );
    }

    private function lockProduct(int $idx): object
    {
        $item = DB::table('fan_garden_items')->where('idx', $idx)
            ->whereIn('item_type', ['placeable', 'background'])->lockForUpdate()->first();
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

        return DB::table('fan_garden_items as item')
            ->leftJoin('fan_garden_item_translations as ko', fn ($join) => $join->on('ko.item_idx', '=', 'item.idx')->where('ko.language_code', 'ko'))
            ->whereIn('item.item_type', ['placeable', 'background'])->orderBy('item.sort_order')->orderBy('item.idx')
            ->where('item.item_code', $welcome ? 'like' : 'not like', 'welcome-%')
            ->select(['item.*', 'ko.name as korean_name'])
            ->selectSub(FanGarden::successfulSales()->selectRaw('COUNT(*)')->whereColumn('item_idx', 'item.idx'), 'sold_quantity')
            ->get()->map(function ($item) use ($categories): array {
                $path = (string) $item->image_path;
                $image = str_starts_with($path, 'fan-garden/') ? Storage::disk('public')->url($path)
                    : (str_starts_with($path, 'images/fan-garden/') ? asset($path) : null);
                return [
                    'idx' => (int) $item->idx, 'name' => $item->product_name ?: ($item->korean_name ?: $item->item_code),
                    'product_name' => $item->product_name ?: ($item->korean_name ?: ''),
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
                ];
            })->all();
    }

    private function removeUnusedImage(string $path): void
    {
        if (!preg_match('~\Afan-garden/products/[1-9][0-9]*/[0-9a-f-]{36}\.webp\z~D', $path)) return;
        try {
            if (DB::table('fan_garden_items')->useWritePdo()->where('image_path', $path)->exists()
                || DB::table('fan_garden_growth_images')->useWritePdo()->where('image_path', $path)->exists()) return;
            if (!Storage::disk('public')->delete($path)) report(new \RuntimeException('Could not remove a replaced Fan Garden product image.'));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
