<?php

namespace App\Http\Controllers;

use App\Support\FanGarden;
use App\Support\FanGardenProductNames as Names;
use App\Support\FanGardenSeedProducts as Seeds;
use App\Support\FanGardenWebp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AdminFanGardenSeedProductController extends Controller
{
    public function index()
    {
        $products = $this->products();
        if (request()->expectsJson()) {
            return response()->json(['products' => $products]);
        }
        return view('admin.seed-products.index', ['products' => $products]);
    }

    public function store(Request $request)
    {
        $data = $this->details($request);
        $translations = Names::validate($request);
        $idx = DB::transaction(function () use ($data, $translations): int {
            $idx = Seeds::query()->insertGetId($data + [
                'item_code' => 'seed-'.Str::uuid()->getHex(),
                'category_code' => 'flowers', 'item_type' => 'seed',
                'image_path' => 'fan-garden/flowers/common/step1.webp',
                'display_width' => 22, 'display_height' => 22,
                'is_flippable' => 1, 'is_rotatable' => 1, 'is_removable' => 0,
                'is_on_sale' => 0, 'is_active' => 0,
            ]);
            Names::save($idx, $data['product_name'], $translations);

            return $idx;
        });
        return response()->json(['idx' => $idx, 'products' => $this->products()], 201);
    }

    public function update(Request $request, int $idx)
    {
        $data = $this->details($request);
        $translations = Names::validate($request);
        $active = $request->validate(['is_active' => ['required', 'boolean']], [
            'is_active.*' => '사용 여부를 선택해 주세요.',
        ])['is_active'];
        DB::transaction(function () use ($idx, $data, $active, $translations): void {
            $seed = $this->lockSeed($idx);
            if ($active && !Seeds::validImage($seed)) {
                throw ValidationException::withMessages(['is_active' => '사용하려면 유효한 씨앗 이미지를 등록해 주세요.']);
            }
            Seeds::query()->where('idx', $idx)->update($data + [
                'is_active' => $active, 'is_on_sale' => 0, 'updated_at' => now('UTC'),
            ]);
            Names::save($idx, $data['product_name'], $translations);
        });
        return response()->json(['products' => $this->products()]);
    }

    public function updateImage(Request $request, int $idx)
    {
        $data = $request->validate([
            'width' => ['required', 'integer', 'min:1', 'max:'.FanGarden::WIDTH],
            'image' => ['sometimes', 'required', 'file', 'mimetypes:image/png,image/gif,image/webp', 'max:8192'],
        ], [
            'width.*' => '표시 너비를 1~900px 사이의 정수로 입력해 주세요.',
            'image.*' => '8MB 이하의 PNG, GIF 또는 WebP 이미지를 선택해 주세요.',
        ]);
        $upload = $request->file('image');
        $prepared = null;
        if ($upload) {
            $source = $upload->getPathname();
            try {
                $prepared = FanGardenWebp::prepare($source);
            } finally {
                if (is_uploaded_file($source)) @unlink($source);
            }
        }
        $disk = Storage::disk('public');
        $newPath = null;
        $oldPath = null;
        try {
            DB::transaction(function () use ($idx, $data, $prepared, $disk, &$newPath, &$oldPath): void {
                $seed = $this->lockSeed($idx);
                $oldPath = $seed->image_path;
                $dimensions = $prepared ? array_slice($prepared, 1) : @getimagesize($disk->path($oldPath));
                if (!$dimensions || !$dimensions[0] || !$dimensions[1]) {
                    throw ValidationException::withMessages(['image' => '크기를 변경할 씨앗 이미지가 없습니다.']);
                }
                $height = max(1, (int) round($data['width'] * $dimensions[1] / $dimensions[0]));
                if ($height > FanGarden::HEIGHT) {
                    throw ValidationException::withMessages(['width' => '자동 높이가 440px 이하가 되도록 너비를 줄여 주세요.']);
                }
                if ($prepared) {
                    $newPath = "fan-garden/flowers/seeds/{$idx}/".Str::uuid().'.webp';
                    if (!$disk->put($newPath, $prepared[0])) {
                        throw ValidationException::withMessages(['image' => '씨앗 이미지를 저장하지 못했습니다.']);
                    }
                }
                Seeds::query()->where('idx', $idx)->update([
                    'image_path' => $newPath ?? $oldPath,
                    'display_width' => $data['width'], 'display_height' => $height,
                    'updated_at' => now('UTC'),
                ]);
            });
        } catch (\Throwable $exception) {
            if ($newPath) $disk->delete($newPath);
            throw $exception;
        }
        if ($newPath && $oldPath) DB::afterCommit(fn () => $this->removeUnusedImage($oldPath));
        return response()->json(['products' => $this->products()]);
    }

    public function updateWeights(Request $request, int $idx)
    {
        $data = $request->validate([
            'multipliers' => ['present', 'array', 'max:300'],
            'multipliers.*' => ['required', 'regex:/\A(?:0|[1-9][0-9]{0,3})(?:\.[0-9]{1,3})?\z/'],
        ], [
            'multipliers.*' => '배수는 0~1000 사이의 소수점 셋째 자리까지 입력해 주세요.',
            'multipliers.present' => '꽃 가중치 정보를 보내 주세요.',
            'multipliers.array' => '꽃 가중치 형식이 올바르지 않습니다.',
            'multipliers.max' => '한 번에 최대 300개의 꽃 가중치를 설정할 수 있습니다.',
        ]);
        $values = [];
        foreach ($data['multipliers'] as $flowerIdx => $multiplier) {
            if (!ctype_digit((string) $flowerIdx) || (float) $multiplier > 1000) {
                throw ValidationException::withMessages(['multipliers' => '유효한 꽃과 배수를 선택해 주세요.']);
            }
            $values[(int) $flowerIdx] = number_format((float) $multiplier, 3, '.', '');
        }
        DB::transaction(function () use ($idx, $values): void {
            $this->lockSeed($idx);
            $existing = DB::table('fan_garden_items')->whereIn('idx', array_keys($values))
                ->where('category_code', 'flowers')->where('item_type', 'flower')->lockForUpdate()->count();
            if ($existing !== count($values)) {
                throw ValidationException::withMessages(['multipliers' => '존재하지 않는 꽃 상품이 포함돼 있습니다.']);
            }
            DB::table('fan_garden_seed_flower_weights')->where('seed_item_idx', $idx)->delete();
            $rows = [];
            foreach ($values as $flowerIdx => $multiplier) {
                if ($multiplier !== '1.000') $rows[] = [
                    'seed_item_idx' => $idx, 'flower_item_idx' => $flowerIdx, 'multiplier' => $multiplier,
                ];
            }
            if ($rows) DB::table('fan_garden_seed_flower_weights')->insert($rows);
        });
        return response()->json(['products' => $this->products()]);
    }

    private function details(Request $request): array
    {
        return $request->validate([
            'product_name' => ['required', 'string', 'max:200'],
            'appearance_weight' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'is_admin_only' => ['sometimes', 'required', 'boolean'],
        ], [
            'product_name.*' => '상품 이름을 200자 이내로 입력해 주세요.',
            'appearance_weight.*' => '가중치를 0~4,294,967,295 사이의 정수로 입력해 주세요.',
        ]);
    }

    private function lockSeed(int $idx): object
    {
        $seed = Seeds::query()->where('idx', $idx)->lockForUpdate()->first();
        abort_unless($seed, 404);
        return $seed;
    }

    private function products(): array
    {
        $catalog = Seeds::catalog(includeAdminOnly: true)['seeds'];
        $ids = $catalog->pluck('idx');
        $ids = $ids->merge($catalog->flatMap(fn ($seed) => $seed->flowers->pluck('idx')))->unique();
        $names = Names::forItems($ids);
        $total = $catalog->sum('eligible_weight');
        return $catalog->map(fn ($seed) => [
            'idx' => $seed->idx, 'name' => ($names->get($seed->idx)['ko'] ?? null) ?: $seed->product_name ?: '씨앗 상품 '.$seed->idx,
            'image' => $seed->item_code === 'system-seed' || str_starts_with($seed->image_path, 'fan-garden/flowers/seeds/'.$seed->idx.'/')
                ? Storage::disk('public')->url($seed->image_path) : null,
            'width' => $seed->display_width, 'height' => $seed->display_height,
            'translations' => array_intersect_key($names->get($seed->idx, []), Names::targetLocales()),
            'appearance_weight' => $seed->appearance_weight,
            'image_valid' => Seeds::validImage($seed),
            'probability' => number_format($total ? 100 * $seed->eligible_weight / $total : 0, 2, '.', ''),
            'is_active' => (bool) $seed->is_active,
            'is_admin_only' => (bool) $seed->is_admin_only,
            'flowers' => $seed->flowers->map(fn ($flower) => [
                'idx' => $flower->idx,
                'name' => ($names->get($flower->idx)['ko'] ?? null) ?: $flower->product_name
                    ?: __('fan_garden.flower_'.$flower->flower_species_code, [], 'ko'),
                'image' => $flower->stages->has(7) && Storage::disk('public')->exists($flower->stages[7]->image_path)
                    ? Storage::disk('public')->url($flower->stages[7]->image_path) : null,
                'base_weight' => (int) $flower->appearance_weight,
                'eligible_base_weight' => (int) $flower->eligible_weight,
                'multiplier' => $flower->multiplier,
                'effective_weight' => $flower->effective_units / 1000,
                'probability' => number_format($seed->eligible_weight && $seed->flower_weight_total
                    ? 100 * $flower->effective_units / $seed->flower_weight_total : 0, 2, '.', ''),
            ])->values()->all(),
        ])->values()->all();
    }

    private function removeUnusedImage(string $path): void
    {
        if (!preg_match('~\Afan-garden/flowers/seeds/[1-9][0-9]*/[0-9a-f-]{36}\.webp\z~D', $path)) return;
        try {
            foreach (['fan_garden_items', 'fan_garden_growth_images'] as $table) {
                if (DB::table($table)->useWritePdo()->where('image_path', $path)->exists()) return;
            }
            if (!Storage::disk('public')->delete($path)) {
                report(new \RuntimeException('Could not remove a replaced Fan Garden seed image.'));
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
