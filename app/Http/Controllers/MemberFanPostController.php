<?php

namespace App\Http\Controllers;

use App\Support\Countries;
use App\Support\PublicFanPostList;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class MemberFanPostController extends Controller
{
    private const FAN_POSTS_PER_PAGE = 28;

    public function mine(Request $request): RedirectResponse
    {
        $member = $request->attributes->get('currentMember');

        return redirect()->route('member.fan-posts', [
            'member_code' => $member->member_code,
        ] + $request->query());
    }

    public function show(Request $request, string $member_code, PublicFanPostList $fanPostList)
    {
        $member = DB::table('members')
            ->where('member_code', $member_code)
            ->where('member_level', '>', 0)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first(['idx', 'member_code', 'nickname', 'country_code', 'profile_image_path']);

        if ($member === null) {
            return response()->view('members.not-found', [], 404);
        }

        $sort = $request->string('sort')->toString();
        if (!in_array($sort, PublicFanPostList::SORTS, true)) {
            $sort = 'latest';
        }

        $fanPosts = $fanPostList->paginate($sort, self::FAN_POSTS_PER_PAGE, memberIdx: (int) $member->idx)->withQueryString();


        $publishedPosts = DB::table('fan_posts as p')
            ->leftJoin('idols as i', 'i.idx', '=', 'p.idol_idx')
            ->where('p.member_idx', $member->idx)
            ->where('p.status', 'published')
            ->whereNull('p.deleted_at');
        $publishedPosts->where(fn ($query) => $query->whereNull('p.idol_idx')->orWhere('i.status', 'active'));
        $postCount = (clone $publishedPosts)->count();
        $commentCount = DB::table('fan_post_comments as c')
            ->join('fan_posts as p', 'p.idx', '=', 'c.fan_post_idx')
            ->leftJoin('idols as i', 'i.idx', '=', 'p.idol_idx')
            ->where('p.member_idx', $member->idx)
            ->where('p.status', 'published')
            ->whereNull('p.deleted_at')
            ->where(fn ($query) => $query->whereNull('p.idol_idx')->orWhere('i.status', 'active'))
            ->where('c.status', 'published')
            ->whereNull('c.deleted_at')
            ->count();

        $memberSummary = [
            'member_code' => $member->member_code,
            'profile_image_url' => \App\Support\ManagedImageStorage::publicUrl($member->profile_image_path),
            'nickname' => $member->nickname,
            'country' => $this->countryName($member->country_code),
            'country_code' => $member->country_code,
            'bio' => null,
            // Replace this presentation value when the percentile query is introduced.
            'like_ranking' => '—',
            'fan_post_count' => $postCount,
            'comment_count' => $commentCount,
        ];

        $showSamplePagination = false;
        $currentMember = $request->attributes->get('currentMember');
        $canCreateFanPost = $currentMember !== null && (int) $currentMember->idx === (int) $member->idx;

        return view('members.fan-posts', compact('memberSummary', 'fanPosts', 'sort', 'showSamplePagination', 'member_code', 'canCreateFanPost'));
    }

    private function countryName(?string $countryCode): string
    {
        return Countries::name($countryCode) ?? ($countryCode ?: 'Country not set');
    }
}
