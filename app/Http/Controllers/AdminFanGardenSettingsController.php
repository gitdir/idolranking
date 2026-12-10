<?php

namespace App\Http\Controllers;

use App\Support\AdminActivityLogger;
use App\Support\FanGardenCapacity;
use App\Support\SiteSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminFanGardenSettingsController extends Controller
{
    public function edit()
    {
        return view('admin.fan-garden-settings.edit', [
            'placedLimit' => FanGardenCapacity::placed(),
            'inventoryLimit' => FanGardenCapacity::inventory(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'placed_limit' => ['required', 'integer', 'min:1', 'max:1000000'],
            'inventory_limit' => ['required', 'integer', 'min:1', 'max:1000000'],
        ]);
        $admin = $request->attributes->get('currentMember');
        DB::transaction(function () use ($data, $admin): void {
            foreach ([FanGardenCapacity::PLACED_KEY => $data['placed_limit'], FanGardenCapacity::INVENTORY_KEY => $data['inventory_limit']] as $key => $value) {
                DB::table('site_settings')->updateOrInsert(['setting_key' => $key], [
                    'setting_value' => (string) $value, 'updated_by_member_idx' => $admin->idx, 'updated_at' => now('UTC'),
                ]);
            }
            AdminActivityLogger::record($admin->idx, 'fan_garden_settings_changed', 'site_settings', 0);
        });
        SiteSettings::forget();

        return back()->with('admin_success', '팬가든 설정이 저장되었습니다.');
    }
}
