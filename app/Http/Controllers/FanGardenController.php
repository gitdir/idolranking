<?php

namespace App\Http\Controllers;

use App\Support\BusinessTime;
use App\Support\IdolLocalizationResolver;
use App\Support\ManagedImageStorage;
use App\Support\PublicRanking;
use App\Support\PublicUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FanGardenController extends Controller
{
    public function __invoke(Request $request, IdolLocalizationResolver $localizations, PublicRanking $ranking)
    {
        $viewer = $request->attributes->get('currentMember');
        // 현재 미리보기는 로그인 회원 자신의 정원만 제공한다.
        $member = $viewer;
        $isOwner = $viewer !== null && $member !== null && (int) $viewer->idx === (int) $member->idx;
        $isAdmin = $viewer !== null && (int) $viewer->member_level === 10 && (int) $viewer->is_dummy === 0;
        $ownerHeartBalance = $member !== null && ($isOwner || $isAdmin) ? (int) $member->heart_balance : null;
        $topVoted = [];
        if ($member) {
            $rows = DB::table('idol_votes as v')
                ->join('idols as i', 'i.idx', '=', 'v.idol_idx')
                ->where('v.member_idx', $member->idx)
                ->where('i.status', 'active')
                ->groupBy('i.idx', 'i.slug', 'i.type', 'i.name', 'i.english_name', 'i.image_path')
                ->orderByDesc('hearts')->orderBy('i.idx')->limit(5)
                ->get(['i.idx', 'i.slug', 'i.type', 'i.name', 'i.english_name', 'i.image_path', DB::raw('SUM(v.heart_amount) as hearts')]);
            $names = $localizations->resolveMany($rows);
            $images = $ranking->representativeImageUrls($rows->pluck('idx')->all(), ...BusinessTime::month());
            $topVoted = $rows->map(fn (object $row): array => [
                'name' => $names[$row->idx]['name'],
                'url' => PublicUrl::idol($row),
                'image' => $images[$row->idx] ?? ManagedImageStorage::publicUrl($row->image_path),
                'hearts' => (int) $row->hearts,
            ])->all();
        }

        return view('fan-garden.index', [
            'member' => $member,
            'isOwner' => $isOwner,
            'ownerHeartBalance' => $ownerHeartBalance,
            'topVoted' => $topVoted,
            'shopItems' => [
                ['flower' => 'cherry', 'image' => 'cherry-blossom.svg', 'hearts' => 500],
                ['flower' => 'rose', 'image' => 'rose.svg', 'hearts' => 500],
                ['flower' => 'hydrangea', 'image' => 'hydrangea.svg', 'hearts' => 500],
                ['flower' => 'sunflower', 'image' => 'sunflower.svg', 'hearts' => 700],
            ],
            'seo' => [
                'title' => __('fan_garden.page_title').' | IDOL RANKING',
                'description' => __('fan_garden.page_description'),
                'robots' => 'noindex, follow',
            ],
        ]);
    }
}
