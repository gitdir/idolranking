<?php

namespace App\Http\Controllers;

use App\Support\FanGarden;
use App\Support\FanGardenFlowerProducts as Products;
use App\Support\FanGardenGrowthSettings;
use App\Support\FanGardenProductNames as Names;
use App\Support\FanGardenWebp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AdminFanGardenFlowerProductController extends Controller
{
    public function index()
    {
        return view('admin.flower-products.index', ['products' => $this->products(), 'stages' => FanGardenGrowthSettings::flowerImageStages()]);
    }

    public function store(Request $request)
    {
        $data = $this->details($request);
        $translations = Names::validate($request);
        $idx = DB::transaction(function () use ($data, $translations): int {
            $idx = DB::table('fan_garden_items')->insertGetId($data + [
                'item_code' => 'flower-'.Str::uuid()->getHex(),
                'category_code' => 'flowers', 'item_type' => 'flower',
                'image_path' => 'fan-garden/flowers/common/step1.webp',
                'display_width' => 22, 'display_height' => 22,
                'is_rotatable' => 1, 'is_removable' => 0, 'is_on_sale' => 0, 'is_active' => 0,
            ]);
            Names::save($idx, $data['product_name'], $translations);

            return $idx;
        });

        return response()->json(['idx' => $idx, 'products' => $this->products()], 201);
    }

    public function copy(int $idx)
    {
        $copyIdx = DB::transaction(function () use ($idx): int {
            $source = $this->lockProduct($idx);
            $now = now('UTC');
            $item = (array) $source;
            unset($item['idx']);
            $item['item_code'] = 'flower-'.Str::uuid()->getHex();
            $sourceName = $source->product_name ?: (\Illuminate\Support\Facades\Lang::has('fan_garden.flower_'.$source->flower_species_code, 'ko')
                ? __('fan_garden.flower_'.$source->flower_species_code, [], 'ko') : '꽃 상품 '.$idx);
            $item['product_name'] = '[복사]'.$sourceName;
            $item['is_active'] = 0;
            $item['created_at'] = $now;
            $item['updated_at'] = $now;
            $copyIdx = DB::table('fan_garden_items')->insertGetId($item);

            $translations = DB::table('fan_garden_item_translations')->where('item_idx', $idx)
                ->orderBy('language_code')->get();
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

            foreach (Products::stages([$idx])->get() as $stage) {
                DB::table('fan_garden_growth_images')->insert([
                    'item_idx' => $copyIdx,
                    'growth_stage' => $stage->growth_stage,
                    'species_code' => $stage->species_code,
                    'color_code' => $stage->color_code,
                    'image_path' => $stage->image_path,
                    'display_width' => $stage->display_width,
                    'display_height' => $stage->display_height,
                ]);
            }

            return $copyIdx;
        });

        return response()->json(['idx' => $copyIdx, 'products' => $this->products()], 201);
    }

    public function update(Request $request, int $idx)
    {
        $data = $this->details($request);
        $translations = Names::validate($request);
        $active = $request->validate(['is_active' => ['required', 'boolean']], [
            'is_active.*' => '사용 여부를 선택해 주세요.',
        ])['is_active'];

        DB::transaction(function () use ($idx, $data, $active, $translations): void {
            $product = $this->lockProduct($idx);
            if ($active && !Products::hasPlantableImages($product, Products::stages([$idx])->get())) {
                throw ValidationException::withMessages(['is_active' => '사용하려면 2~'.FanGardenGrowthSettings::MAX_STAGE.'단계 이미지와 표시 크기를 모두 등록해 주세요.']);
            }
            Products::query()->where('idx', $idx)->update($data + ['is_active' => $active, 'is_on_sale' => 0, 'updated_at' => now('UTC')]);
            Names::save($idx, $data['product_name'], $translations);
        });

        return response()->json(['products' => $this->products()]);
    }

    public function updateImage(Request $request, int $idx, int $stage)
    {
        abort_unless(in_array($stage, FanGardenGrowthSettings::flowerImageStages(), true), 404);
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
                $prepared = FanGardenWebp::prepare($source);
            } finally {
                if (is_uploaded_file($source)) {
                    @unlink($source);
                }
            }
        }
        $disk = Storage::disk('public');
        $newPath = null;
        $oldPath = null;
        try {
            DB::transaction(function () use ($idx, $stage, $data, $prepared, $disk, &$newPath, &$oldPath): void {
                $this->lockProduct($idx);
                $key = ['item_idx' => $idx, 'growth_stage' => $stage];
                $images = DB::table('fan_garden_growth_images');
                $oldPath = (clone $images)->where($key)->value('image_path');
                $dimensions = $prepared ? array_slice($prepared, 1) : ($oldPath ? @getimagesize($disk->path($oldPath)) : false);
                if (!$dimensions || !$dimensions[0] || !$dimensions[1]) {
                    throw ValidationException::withMessages(['image' => '표시 크기를 변경할 이미지가 없습니다.']);
                }
                $height = max(1, (int) round($data['width'] * $dimensions[1] / $dimensions[0]));
                if ($height > FanGarden::HEIGHT) {
                    throw ValidationException::withMessages(['width' => '자동 계산 높이가 440픽셀 이하가 되도록 너비를 줄여 주세요.']);
                }
                if ($prepared) {
                    // 새 파일과 DB 참조가 준비될 때까지 기존 파일을 그대로 보존한다.
                    $directory = "fan-garden/flowers/products/{$idx}/stage{$stage}";
                    $filename = Str::uuid().'.webp';
                    $newPath = $directory.'/'.$filename;
                    if (!$disk->put($newPath, $prepared[0])) {
                        throw ValidationException::withMessages(['image' => '이미지를 저장하지 못했습니다. 다시 시도해 주세요.']);
                    }
                }
                $images->updateOrInsert($key, [
                    'image_path' => $newPath ?? $oldPath, 'display_width' => $data['width'], 'display_height' => $height,
                ]);
            });
        } catch (\Throwable $exception) {
            if ($newPath !== null) {
                $disk->delete($newPath);
            }
            throw $exception;
        }
        if ($newPath !== null && $oldPath !== null) {
            DB::afterCommit(fn () => $this->removeUnusedImage($oldPath));
        }

        return response()->json(['products' => $this->products()]);
    }

    public function deleteImage(int $idx, int $stage)
    {
        abort_unless(in_array($stage, FanGardenGrowthSettings::flowerImageStages(), true), 404);
        $oldPath = DB::transaction(function () use ($idx, $stage): ?string {
            $this->lockProduct($idx);
            if (DB::table('fan_garden_flowers')->where('item_idx', $idx)->whereNull('deleted_at')->exists()) {
                throw ValidationException::withMessages(['image' => '정원에 심어진 꽃 상품은 단계 이미지를 삭제할 수 없습니다.']);
            }
            $images = DB::table('fan_garden_growth_images')->where('item_idx', $idx)->where('growth_stage', $stage);
            $path = $images->value('image_path');
            if ($images->delete()) {
                Products::query()->where('idx', $idx)->update(['is_active' => 0, 'updated_at' => now('UTC')]);
            }
            return $path;
        });
        if ($oldPath !== null) {
            DB::afterCommit(fn () => $this->removeUnusedImage($oldPath));
        }

        return response()->json(['products' => $this->products()]);
    }

    private function lockProduct(int $idx): object
    {
        $product = Products::query()->where('idx', $idx)->lockForUpdate()->first();
        abort_unless($product, 404);
        return $product;
    }

    private function removeUnusedImage(string $path): void
    {
        // 공통·레거시 파일은 그대로 두고, 발급한 UUID 경로만 커밋 후 정리한다.
        if (!preg_match('~\Afan-garden/flowers/products/[1-9][0-9]*/stage([1-9][0-9]*)/[0-9a-f-]{36}\.webp\z~D', $path, $matches)
            || !in_array((int) $matches[1], FanGardenGrowthSettings::flowerImageStages(), true)) {
            return;
        }
        try {
            foreach (['fan_garden_growth_images', 'fan_garden_items'] as $table) {
                if (DB::table($table)->useWritePdo()->where('image_path', $path)->exists()) {
                    return;
                }
            }
            if (!Storage::disk('public')->delete($path)) {
                report(new \RuntimeException('Could not remove a replaced Fan Garden flower image.'));
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function details(Request $request): array
    {
        return $request->validate([
            'product_name' => ['required', 'string', 'max:200'],
            'appearance_weight' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'is_admin_only' => ['sometimes', 'required', 'boolean'],
        ], [
            'product_name.*' => '상품명을 200자 이내로 입력해 주세요.',
            'appearance_weight.*' => '등장 가중치를 0~4,294,967,295 사이의 정수로 입력해 주세요.',
        ]);
    }

    private function products(): array
    {
        $catalog = Products::catalog(includeAdminOnly: true);
        $names = Names::forItems($catalog->pluck('idx'));
        $total = $catalog->sum('eligible_weight');
        return $catalog->map(fn ($product) => [
            'idx' => $product->idx,
            'name' => ($names->get($product->idx)['ko'] ?? null) ?: $product->product_name ?: (\Illuminate\Support\Facades\Lang::has('fan_garden.flower_'.$product->flower_species_code, 'ko')
                ? __('fan_garden.flower_'.$product->flower_species_code, [], 'ko') : '꽃 상품 '.$product->idx),
            'translations' => array_intersect_key($names->get($product->idx, []), Names::targetLocales()),
            'appearance_weight' => $product->appearance_weight,
            'probability' => number_format($total ? 100 * $product->eligible_weight / $total : 0, 2, '.', ''),
            'is_active' => (bool) $product->is_active,
            'is_admin_only' => (bool) $product->is_admin_only,
            'stages' => $product->stages->map(fn ($stage) => [
                'url' => Storage::disk('public')->url($stage->image_path),
                'width' => $stage->display_width, 'height' => $stage->display_height,
            ])->all(),
        ])->values()->all();
    }
}
