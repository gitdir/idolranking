<?php

namespace App\Http\Controllers;

use App\Support\AdminActivityLogger;
use App\Support\FanGardenGrowthSettings;
use App\Support\FanGardenWebp;
use App\Support\SiteSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminFanGardenGrowthSettingsController extends Controller
{
    public function edit()
    {
        return view('admin.growth-settings.edit', [
            'rate' => FanGardenGrowthSettings::rate(),
            'thresholds' => FanGardenGrowthSettings::thresholds(),
            'maximumImageWidth' => FanGardenWebp::maximumWidth(),
        ]);
    }

    public function update(Request $request)
    {
        $rules = [
            'rate' => ['required', 'integer', 'min:1', 'max:1000000'],
            'maximum_image_width' => ['required', 'integer', 'min:1', 'max:'.FanGardenWebp::MAX_WIDTH],
        ];
        foreach (array_keys(FanGardenGrowthSettings::DEFAULT_THRESHOLDS) as $stage) {
            $rules['thresholds.'.$stage] = ['required', 'integer', 'min:1', 'max:1000000'];
        }
        $data = $request->validate($rules, [
            'required' => ':attribute 항목을 입력해 주세요.',
            'integer' => ':attribute 항목은 정수로 입력해 주세요.',
            'min' => ':attribute 항목은 1 이상이어야 합니다.',
            'max' => ':attribute 항목은 1,000,000 이하여야 합니다.',
            'maximum_image_width.max' => ':attribute 항목은 '.FanGardenWebp::MAX_WIDTH.'px 이하여야 합니다.',
        ], [
            'rate' => '애정도 1°에 필요한 하트', 'thresholds.*' => '단계별 필요 애정도',
            'maximum_image_width' => '상품 이미지 최대 가로 크기',
        ]);
        $previous = 0;
        foreach (array_keys(FanGardenGrowthSettings::DEFAULT_THRESHOLDS) as $stage) {
            $threshold = (int) $data['thresholds'][$stage];
            if ($threshold <= $previous) {
                throw ValidationException::withMessages(['thresholds.'.$stage => '성장 단계별 애정도는 이전 단계보다 커야 합니다.']);
            }
            $previous = $threshold;
        }

        $admin = $request->attributes->get('currentMember');
        $settings = [
            'fan_garden_hearts_per_degree' => (string) $data['rate'],
            FanGardenWebp::WIDTH_SETTING => (string) $data['maximum_image_width'],
        ];
        foreach (array_keys(FanGardenGrowthSettings::DEFAULT_THRESHOLDS) as $stage) {
            $settings['fan_garden_stage_'.$stage.'_degrees'] = (string) $data['thresholds'][$stage];
        }
        DB::transaction(function () use ($settings, $admin): void {
            foreach ($settings as $key => $value) {
                DB::table('site_settings')->updateOrInsert(['setting_key' => $key], [
                    'setting_value' => $value, 'updated_by_member_idx' => $admin->idx, 'updated_at' => now('UTC'),
                ]);
            }
            AdminActivityLogger::record($admin->idx, 'fan_garden_growth_settings_changed', 'site_settings', 0);
        });
        SiteSettings::forget();

        return back()->with('admin_success', '성장단계 설정을 저장했습니다.');
    }
}
