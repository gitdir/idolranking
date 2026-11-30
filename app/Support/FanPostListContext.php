<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class FanPostListContext
{
    private function __construct(
        public readonly array $parameters,
        public readonly string $heading,
        public readonly string $sort,
        public readonly int $page,
        public readonly ?string $category,
        public readonly ?int $idolIdx,
        public readonly ?int $memberIdx,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $list = $request->query('list');
        $key = $request->query('list_key');
        $sort = $request->query('sort');
        $sort = in_array($sort, PublicFanPostList::SORTS, true) ? $sort : 'latest';
        $page = filter_var($request->query('posts_page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $heading = __('ui.fan_posts');
        $category = $idolIdx = $memberIdx = null;
        $parameters = ['list' => 'all'];

        if (in_array($list, ['idol', 'group'], true) && is_string($key) && preg_match('/^[a-z0-9][a-z0-9-]{0,254}$/D', $key)) {
            $idol = DB::table('idols')->where('slug', $key)->where('status', 'active')
                ->where('type', $list === 'group' ? 'group' : 'individual')->first(['idx', 'slug', 'name', 'english_name']);
            if ($idol !== null) {
                $idolIdx = (int) $idol->idx;
                $name = app(IdolLocalizationResolver::class)->resolveMany([$idol])[$idolIdx]['name'];
                $heading = __('fan_post_list.for', ['name' => $name]);
                $parameters = ['list' => $list, 'list_key' => $idol->slug];
            }
        } elseif ($list === 'member' && is_string($key) && preg_match('/^[A-Za-z0-9]{1,12}$/D', $key)) {
            $member = DB::table('members')->where('member_code', $key)->where('member_level', '>', 0)
                ->where('status', 'active')->whereNull('deleted_at')->first(['idx', 'member_code', 'nickname']);
            if ($member !== null) {
                $memberIdx = (int) $member->idx;
                $heading = __('fan_post_list.by', ['name' => $member->nickname]);
                $parameters = ['list' => 'member', 'list_key' => $member->member_code];
            }
        } elseif ($list === null || $list === 'all') {
            $requestedCategory = $request->query('category');
            if (in_array($requestedCategory, PublicFanPostList::CATEGORIES, true)) {
                $category = $parameters['category'] = $requestedCategory;
            }
        }

        return new self($parameters, $heading, $sort, $page, $category, $idolIdx, $memberIdx);
    }
}
