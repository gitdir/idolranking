<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InstagramSettingsController extends Controller
{
    public function collectNow()
    {
        $result = Artisan::call('fan-posts:collect-instagram', ['--now' => true]);
        $message = trim(Artisan::output());

        return back()->with($result === 0 ? 'admin_success' : 'admin_error',
            $message !== '' ? $message : 'Instagram 수집 결과를 확인할 수 없습니다.');
    }

    public function index()
    {
        $ready = Schema::hasTable('instagram_settings') && Schema::hasTable('instagram_imports');
        $settings = $ready ? DB::table('instagram_settings')->where('idx', 1)->first() : null;
        $recent = $ready ? DB::table('instagram_imports as import')->join('idols as idol', 'idol.idx', '=', 'import.idol_idx')
            ->orderByDesc('import.idx')->limit(10)->get(['import.instagram_media_id', 'import.permalink',
                'import.media_type', 'import.created_at', 'idol.name as idol_name', 'import.fan_post_idx']) : collect();
        return view('admin.settings.instagram', compact('ready', 'settings', 'recent'));
    }

    public function update(Request $request)
    {
        abort_unless(Schema::hasTable('instagram_settings'), 503);
        $data = $request->validate([
            'graph_version' => ['required', 'regex:/^v[0-9]{1,2}\.[0-9]$/'],
            'account_id' => ['required', 'regex:/^[0-9]{1,32}$/'],
            'access_token' => ['nullable', 'string', 'max:4096'],
            'is_enabled' => ['required', 'boolean'],
            'interval_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
        ]);
        $existing = DB::table('instagram_settings')->where('idx', 1)->first();
        $encrypted = filled($data['access_token'] ?? null)
            ? Crypt::encryptString($data['access_token']) : ($existing->access_token_encrypted ?? null);
        if ((int) $data['is_enabled'] === 1 && $encrypted === null) {
            return back()->withInput($request->except('access_token'))
                ->withErrors(['access_token' => '자동 수집을 사용하려면 Meta 액세스 토큰을 입력해 주세요.']);
        }
        DB::table('instagram_settings')->updateOrInsert(['idx' => 1], [
            'graph_version' => $data['graph_version'], 'account_id' => $data['account_id'],
            'access_token_encrypted' => $encrypted, 'is_enabled' => (int) $data['is_enabled'],
            'interval_minutes' => (int) $data['interval_minutes'],
            'next_run_at' => (int) $data['is_enabled'] === 1
                ? (($existing?->is_enabled && (int) $existing->interval_minutes === (int) $data['interval_minutes'])
                    ? $existing->next_run_at : now('UTC')) : null,
            'updated_at' => now('UTC'),
        ]);
        AdminActivityLogger::record($request->attributes->get('currentMember')->idx,
            'site_settings_changed', 'instagram_settings', 1, null, 'Instagram 수집 설정 변경');
        return back()->with('admin_success', 'Instagram 수집 설정을 저장했습니다.');
    }
}
