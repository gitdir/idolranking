<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class AutomatedFanPostAuthor
{
    public static function forIdol(int $idolIdx): ?object
    {
        $eligible = fn () => DB::table('members')->where('is_dummy', 1)->where('member_level', 1)
            ->where('status', 'active')->whereNull('deleted_at');

        $favorite = $eligible()->where(fn ($query) => $query
            ->where('favorite_idol_1_idx', $idolIdx)
            ->orWhere('favorite_idol_2_idx', $idolIdx)
            ->orWhere('favorite_idol_3_idx', $idolIdx))
            ->inRandomOrder()->first(['idx', 'country_code']);

        return $favorite ?? $eligible()->inRandomOrder()->first(['idx', 'country_code']);
    }
}
