<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class RewardedAdSettings
{
    public const PAYOUTS_ENABLED = 'rewarded_ad_heart_payouts_enabled';

    public static function payoutsEnabled(bool $lock = false): bool
    {
        $query = DB::table('site_settings')->where('setting_key', self::PAYOUTS_ENABLED);
        if ($lock) $query->lockForUpdate();

        // 행이 없는 기존 설치에서는 지급을 기본 차단한다. 캐시를 거치지 않아 관리자 변경이 즉시 반영된다.
        return $query->value('setting_value') === '1';
    }
}
