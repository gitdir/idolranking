<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminActivityLogger;
use App\Support\AutomaticFanPostLikes;
use App\Support\SiteIcons;
use App\Support\SiteSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    private const SECTIONS = ['images', 'seo', 'management', 'custom-code'];

    public function edit(string $section = 'images')
    {
        abort_unless(in_array($section, self::SECTIONS, true), 404);
        $seoLocale = request()->query('locale', 'ko');
        $seoLocale = is_string($seoLocale) && array_key_exists($seoLocale, config('locales.public')) ? $seoLocale : 'ko';
        return view('admin.settings.edit', [
            'section' => $section,
            'settings' => SiteSettings::all(),
            'seoLocale' => $seoLocale,
            'weeklyDummyCreations' => $section === 'management' && Schema::hasTable('weekly_dummy_member_creations')
                ? DB::table('weekly_dummy_member_creations as c')->join('members as m', 'm.idx', '=', 'c.member_idx')
                    ->orderByDesc('c.week_start_date')->limit(10)->get(['c.week_start_date', 'c.created_at', 'm.member_code', 'm.nickname'])
                : collect(),
        ]);
    }

    public function update(Request $request, string $section)
    {
        abort_unless(in_array($section, self::SECTIONS, true), 404);
        $rules = match ($section) {
            'images', 'seo' => [],
            'management' => [
                'fan_post_view_boost_enabled' => ['required', 'boolean'],
                AutomaticFanPostLikes::ENABLED => ['sometimes', 'required', 'boolean'],
                AutomaticFanPostLikes::INTERVAL => ['sometimes', 'required', 'integer', 'min:1', 'max:1440'],
                'dummy_auto_vote_enabled' => ['required', 'boolean'],
                'dummy_auto_create_enabled' => ['required', 'boolean'],
                'dummy_auto_vote_interval_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
                'dummy_auto_vote_min_hearts' => ['required', 'integer', 'min:1', 'max:100000'],
                'dummy_auto_vote_max_hearts' => ['required', 'integer', 'gte:dummy_auto_vote_min_hearts', 'max:100000'],
            ],
            default => ['head_code'=>['nullable','string','max:100000'],'custom_css'=>['nullable','string','max:100000'],'body_end_code'=>['nullable','string','max:100000']],
        };
        $uploadFields = ['social_image', ...array_keys(SiteIcons::FORMATS)];
        $labels = [];
        if ($section === 'seo') {
            $rules['seo_locale'] = ['required', 'string', Rule::in(array_keys(config('locales.public')))];
            foreach (SiteSettings::LOCALIZED_SEO_FIELDS as $field) {
                $rules['localized_'.$field] = ['nullable', 'string', 'max:'.($field === 'site_keywords' ? 3000 : (str_ends_with($field, 'title') ? 100 : 500))];
            }
        }
        if ($section === 'images') {
            $rules['social_image'] = ['nullable','image','mimes:jpg,jpeg,png,webp','max:5120'];
            $rules['remove_social_image'] = ['nullable','boolean'];
            foreach (SiteIcons::FORMATS as $field => $format) {
                $size = $format['size'];
                $rules[$field] = [
                    'nullable', 'file', 'max:'.$format['kb'],
                    $field === 'favicon' ? 'mimes:png,ico' : 'mimes:png',
                    $field === 'favicon' ? 'dimensions:ratio=1/1' : "dimensions:width=$size,height=$size",
                ];
                $rules['remove_'.$field] = ['nullable', 'boolean'];
                $labels[$field] = $format['label'];
            }
        }
        $messages = $section === 'management' ? [
            AutomaticFanPostLikes::ENABLED.'.boolean' => '자동 좋아요 사용 여부를 확인해 주세요.',
            AutomaticFanPostLikes::INTERVAL.'.*' => '자동 좋아요 실행 간격은 1~1440분 사이의 정수로 입력해 주세요.',
        ] : [];
        $data = $request->validate($rules, messages: $messages, attributes: $labels);
        $admin = $request->attributes->get('currentMember');
        $removeFields = array_map(fn ($field) => 'remove_'.$field, $uploadFields);
        $localizedFields = array_map(fn ($field) => 'localized_'.$field, SiteSettings::LOCALIZED_SEO_FIELDS);
        $values = collect($data)->except([...$uploadFields, ...$removeFields, 'seo_locale', ...$localizedFields])->map(fn ($value) => (string) ($value ?? ''))->all();
        $localizedValues = [];
        if ($section === 'seo') {
            foreach (SiteSettings::LOCALIZED_SEO_FIELDS as $field) {
                if (array_key_exists('localized_'.$field, $data)) {
                    abort_unless(isset($data['seo_locale']), 422);
                    $localizedValues[SiteSettings::localizedSeoKey($data['seo_locale'], $field)] = trim((string) ($data['localized_'.$field] ?? ''));
                }
            }
        }
        $newFiles = [];
        try {
            foreach ($section === 'images' ? $uploadFields : [] as $field) {
                if (!empty($data['remove_'.$field])) {
                    $values[$field.'_path'] = '';
                }
                if (isset($data[$field])) {
                    $path = $data[$field]->store('site-settings', 'public');
                    if ($path === false) {
                        throw ValidationException::withMessages([$field => '이미지를 저장하지 못했습니다. 다시 시도해 주세요.']);
                    }
                    $newFiles[] = $path;
                    $values[$field.'_path'] = 'storage/'.$path;
                }
            }
            DB::transaction(function () use ($values, $localizedValues, $admin): void {
                foreach ($values as $key => $value) {
                    DB::table('site_settings')->updateOrInsert(['setting_key' => $key], [
                        'setting_value' => $value, 'updated_by_member_idx' => $admin->idx, 'updated_at' => now(),
                    ]);
                }
                foreach ($localizedValues as $key => $value) {
                    if ($value === '') {
                        DB::table('site_settings')->where('setting_key', $key)->delete();
                    } else {
                        DB::table('site_settings')->updateOrInsert(['setting_key' => $key], [
                            'setting_value' => $value, 'updated_by_member_idx' => $admin->idx, 'updated_at' => now(),
                        ]);
                    }
                }
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($newFiles);
            throw $exception;
        }
        SiteSettings::forget();
        $action = $section === 'seo' ? 'seo_settings_changed' : ($section === 'custom-code' ? 'custom_frontend_code_changed' : 'site_settings_changed');
        AdminActivityLogger::record($admin->idx,$action,'site_settings',0,null,$section === 'custom-code' ? '추가 코드 설정 변경' : implode(', ',array_keys($values)));
        return back()->with('admin_success','설정을 저장했습니다.');
    }
}
