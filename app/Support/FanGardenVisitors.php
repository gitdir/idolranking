<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class FanGardenVisitors
{
    public static function recent(int $ownerIdx, ?int $visitorIdx): Collection
    {
        $gardenIdx = DB::table('fan_gardens')->where('member_idx', $ownerIdx)->value('idx');
        if ($gardenIdx === null) {
            return collect();
        }

        if ($visitorIdx !== null && $visitorIdx !== $ownerIdx
            && DB::table('members')->where('idx', $visitorIdx)->where('member_level', '<>', 10)->exists()) {
            self::record((int) $gardenIdx, $visitorIdx);
        }

        return DB::table('fan_garden_visitors as visit')
            ->join('members as visitor', 'visitor.idx', '=', 'visit.visitor_member_idx')
            ->where('visit.garden_idx', $gardenIdx)->where('visitor.status', 'active')
            ->where('visitor.member_level', '>', 0)->where('visitor.member_level', '<>', 10)
            ->whereNull('visitor.deleted_at')->whereNotNull('visitor.member_code')->where('visitor.member_code', '<>', '')
            ->orderByDesc('visit.last_visited_at')->orderByDesc('visit.idx')->limit(10)
            ->get(['visit.idx', 'visit.visitor_member_idx', 'visitor.member_code', 'visitor.nickname', 'visit.last_visited_at']);
    }

    private static function record(int $gardenIdx, int $visitorIdx): void
    {
        $visit = DB::table('fan_garden_visitors')->where('garden_idx', $gardenIdx)->where('visitor_member_idx', $visitorIdx);
        $last = $visit->value('last_visited_at');
        $now = CarbonImmutable::now('UTC');
        $cutoff = $now->subMinute();

        if ($last === null) {
            DB::table('fan_garden_visitors')->insertOrIgnore([
                'garden_idx' => $gardenIdx, 'visitor_member_idx' => $visitorIdx, 'last_visited_at' => $now,
            ]);
        } elseif (CarbonImmutable::parse($last, 'UTC')->lte($cutoff)) {
            $visit->where('last_visited_at', '<=', $cutoff)->update(['last_visited_at' => $now]);
        }
    }
}
