<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class YoutubeSettingsController extends Controller
{
    public function index()
    {
        $ready = Schema::hasTable('youtube_settings') && Schema::hasTable('youtube_collection_histories');
        $settings = $ready ? DB::table('youtube_settings')->where('idx', 1)->first() : null;
        $recent = $ready ? DB::table('youtube_collection_histories as history')
            ->leftJoin('idols as idol', 'idol.idx', '=', 'history.idol_idx')
            ->orderByDesc('history.idx')->limit(20)
            ->get(['history.status', 'history.message', 'history.video_id', 'history.fan_post_idx',
                'history.created_at', 'idol.name as idol_name']) : collect();
        return view('admin.settings.youtube', compact('ready', 'settings', 'recent'));
    }

    public function update(Request $request)
    {
        abort_unless(Schema::hasTable('youtube_settings'), 503);
        $data = $request->validate([
            'api_key' => ['nullable', 'string', 'max:4096'],
            'is_enabled' => ['required', 'boolean'],
            'interval_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
        ]);
        $existing = DB::table('youtube_settings')->where('idx', 1)->first();
        $encrypted = filled($data['api_key'] ?? null)
            ? Crypt::encryptString($data['api_key']) : ($existing?->api_key_encrypted);
        if ((int) $data['is_enabled'] === 1 && $encrypted === null) {
            return back()->withInput($request->except('api_key'))
                ->withErrors(['api_key' => '자동 수집을 사용하려면 YouTube Data API 키를 입력해 주세요.']);
        }
        DB::table('youtube_settings')->updateOrInsert(['idx' => 1], [
            'api_key_encrypted' => $encrypted, 'is_enabled' => (int) $data['is_enabled'],
            'interval_minutes' => (int) $data['interval_minutes'],
            'next_run_at' => (int) $data['is_enabled'] === 1
                ? (($existing?->is_enabled && (int) $existing->interval_minutes === (int) $data['interval_minutes'])
                    ? $existing->next_run_at : now('UTC')) : null,
            'updated_at' => now('UTC'),
        ]);
        AdminActivityLogger::record($request->attributes->get('currentMember')->idx,
            'site_settings_changed', 'youtube_settings', 1, null, 'YouTube 수집 설정 변경');
        return back()->with('admin_success', 'YouTube 수집 설정을 저장했습니다.');
    }

    public function collectNow()
    {
        $result = Artisan::call('fan-posts:collect-youtube', ['--now' => true]);
        $message = trim(Artisan::output());
        return back()->with($result === 0 ? 'admin_success' : 'admin_error',
            $message !== '' ? $message : 'YouTube 수집 결과를 확인할 수 없습니다.');
    }
}
