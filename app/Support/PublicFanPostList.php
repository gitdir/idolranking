<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class PublicFanPostList
{
    public const LISTING_PER_PAGE = 24;
    public const HOME_INITIAL_SIZE = 18;
    public const HOME_BATCH_SIZE = 12;
    public const HOME_ADDITIONAL_LIMIT = 3;
    public const SORTS = ['latest', 'monthly_liked', 'liked', 'commented'];
    public const CATEGORIES = ['boy', 'boy_group', 'girl', 'girl_group', 'other'];

    public function homepageBatch(string $sort, ?array $remaining = null): array
    {
        $query = $this->query($sort);
        if ($remaining === null) {
            // One extra post indicates that the paginated listing has more to show.
            $rows = $query->limit(self::HOME_INITIAL_SIZE + self::HOME_BATCH_SIZE * self::HOME_ADDITIONAL_LIMIT + 1)->get();
            $size = self::HOME_INITIAL_SIZE;
        } else {
            $available = $query->whereIn('p.idx', $remaining)->get()->keyBy('idx');
            $rows = collect($remaining)->map(fn ($idx) => $available->get($idx))->filter()->values();
            $size = self::HOME_BATCH_SIZE;
        }

        return [
            $rows->take($size)->map(fn (object $post): array => $this->card($post))->all(),
            $rows->slice($size)->pluck('idx')->values()->all(),
        ];
    }

    public function forIdol(int $idolIdx, string $sort): array
    {
        return $this->query($sort)
            ->where('p.idol_idx', $idolIdx)
            ->get()
            ->map(fn (object $post): array => $this->card($post))
            ->all();
    }

    public function byAuthor(int $memberIdx, int $excludeIdx, int $limit = 3): array
    {
        return $this->publishedQuery()
            ->where('p.member_idx', $memberIdx)->where('p.idx', '<>', $excludeIdx)
            ->orderByRaw('COALESCE(p.published_at, p.created_at) DESC')->orderByDesc('p.idx')->limit($limit)
            ->get(['p.idx', 'p.fan_post_code', 'p.title', 'p.media_type', 'p.image_path', 'p.youtube_video_id', DB::raw('COALESCE(p.published_at, p.created_at) as published_at')])
            ->map(fn (object $post): array => [
                'idx' => (int) $post->idx,
                'fan_post_code' => $post->fan_post_code,
                'title' => $post->title,
                'image_url' => $post->media_type === 'youtube' && $post->youtube_video_id
                    ? 'https://i.ytimg.com/vi/'.$post->youtube_video_id.'/hqdefault.jpg'
                    : ManagedImageStorage::publicUrl($post->image_path),
                'time' => \Illuminate\Support\Carbon::parse($post->published_at, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->diffForHumans(),
            ])
            ->all();
    }

    public function paginate(
        string $sort, int $perPage = self::LISTING_PER_PAGE, ?string $category = null, ?int $page = null,
        ?int $idolIdx = null, ?int $memberIdx = null, string $pageName = 'page', bool $clampPage = false,
    ): LengthAwarePaginator {
        $query = $this->query($sort);
        $query->when($idolIdx !== null, fn ($query) => $query->where('p.idol_idx', $idolIdx))
            ->when($memberIdx !== null, fn ($query) => $query->where('p.member_idx', $memberIdx));
        if ($category === 'other') {
            $query->whereNull('p.idol_idx');
        } elseif ($category !== null) {
            [$type, $gender] = match ($category) {
                'boy' => ['individual', 'male'], 'boy_group' => ['group', 'male'],
                'girl' => ['individual', 'female'], 'girl_group' => ['group', 'female'],
            };
            $query->where('i.type', $type)->where('i.gender', $gender);
        }
        $total = null;
        if ($clampPage) {
            $total = $query->getCountForPagination();
            $page = min($page ?? 1, max(1, (int) ceil($total / $perPage)));
        }

        return $query->paginate($perPage, ['*'], $pageName, $page, $total)
            ->through(fn (object $post): array => $this->card($post));
    }

    public function take(string $sort, int $limit): array
    {
        return $this->query($sort)
            ->limit($limit)
            ->get()
            ->map(fn (object $post): array => $this->card($post))
            ->all();
    }

    public function search(string $keyword, string $sort, int $limit): array
    {
        return $this->searchQuery($keyword, $sort)
            ->limit($limit)
            ->get()
            ->map(fn (object $post): array => $this->card($post))
            ->all();
    }

    public function searchPaginate(string $keyword, string $sort, int $perPage = 20): LengthAwarePaginator
    {
        $posts = $this->searchQuery($keyword, $sort)->paginate($perPage)->withQueryString();
        $posts->through(fn (object $post): array => $this->card($post));

        return $posts;
    }

    public function searchCount(string $keyword): int
    {
        return $this->applySearch($this->publishedQuery(), $keyword)->count('p.idx');
    }

    private function query(string $sort): Builder
    {
        [$monthStart, $nextMonthStart] = \App\Support\BusinessTime::month();
        $query = $this->publishedQuery()
            ->select([
                'p.idx', 'p.fan_post_code', 'p.title', 'p.media_type', 'p.image_path', 'p.youtube_video_id',
                'p.content', 'p.view_count', 'p.created_at', DB::raw('COALESCE(p.published_at, p.created_at) as published_at'),
                'p.language_code', 'm.idx as member_idx', 'm.member_code', 'm.nickname', 'm.country_code', 'm.profile_image_path',
            ])
            ->selectSub(
                DB::table('fan_post_likes as l')->selectRaw('COUNT(*)')
                    ->whereColumn('l.fan_post_idx', 'p.idx'),
                'like_count'
            )
            ->selectSub(
                DB::table('fan_post_likes as l')->selectRaw('COUNT(*)')
                    ->whereColumn('l.fan_post_idx', 'p.idx')
                    ->where('l.created_at', '>=', $monthStart)
                    ->where('l.created_at', '<', $nextMonthStart),
                'monthly_like_count'
            )
            ->selectSub(
                DB::table('fan_post_comments as c')->selectRaw('COUNT(*)')
                    ->whereColumn('c.fan_post_idx', 'p.idx')
                    ->where('c.status', 'published')->whereNull('c.deleted_at'),
                'comment_count'
            );

        match ($sort) {
            'monthly_liked' => $query->orderByDesc('monthly_like_count')->orderByRaw('COALESCE(p.published_at, p.created_at) DESC')->orderByDesc('p.idx'),
            'liked' => $query->orderByDesc('like_count')->orderByRaw('COALESCE(p.published_at, p.created_at) DESC')->orderByDesc('p.idx'),
            'commented' => $query->orderByDesc('comment_count')->orderByRaw('COALESCE(p.published_at, p.created_at) DESC')->orderByDesc('p.idx'),
            default => $query->orderByRaw('COALESCE(p.published_at, p.created_at) DESC')->orderByDesc('p.idx'),
        };

        return $query;
    }

    public function publishedQuery(): Builder
    {
        return DB::table('fan_posts as p')
            ->join('members as m', 'm.idx', '=', 'p.member_idx')
            ->leftJoin('idols as i', 'i.idx', '=', 'p.idol_idx')
            ->where('p.status', 'published')
            ->whereNull('p.deleted_at')
            ->tap(fn (Builder $query) => PublicMemberIdentity::visibleAuthor($query, 'm'))
            ->where(fn ($query) => $query->whereNull('p.idol_idx')->orWhere('i.status', 'active'));
    }

    private function searchQuery(string $keyword, string $sort): Builder
    {
        return $this->applySearch($this->query($sort), $keyword);
    }

    private function applySearch(Builder $query, string $keyword): Builder
    {
        $like = '%'.$keyword.'%';

        return $query->where(function (Builder $search) use ($like): void {
            $search->where('p.title', 'like', $like)
                ->orWhere('p.content', 'like', $like)
                ->orWhereExists(function (Builder $tags) use ($like): void {
                    $tags->selectRaw('1')->from('fan_post_tags as t')
                        ->whereColumn('t.fan_post_idx', 'p.idx')
                        ->where('t.tag', 'like', $like);
                });
        });
    }

    private function card(object $post): array
    {
        return [
            $this->profilePlaceholder($post->member_idx),
            PublicMemberIdentity::name($post->nickname),
            FanPostTitle::displayContent($post->title, $post->content),
            (int) $post->view_count,
            (int) $post->like_count,
            (int) $post->comment_count,
            'square',
            'member_code' => PublicMemberIdentity::code($post->nickname, $post->member_code),
            'language_code' => $post->language_code,
            'country_code' => $post->country_code,
            'country_name' => Countries::localizedName($post->country_code, app()->getLocale()),
            'author_image_url' => $post->profile_image_path,
            'fan_post_idx' => (int) $post->idx,
            'fan_post_code' => $post->fan_post_code,
            'title' => $post->title,
            'monthly_like_count' => (int) $post->monthly_like_count,
            'media_type' => $post->media_type,
            'youtube_video_id' => $post->youtube_video_id,
            'image_url' => ManagedImageStorage::publicUrl($post->image_path),
        ];
    }

    private function profilePlaceholder(int|string $memberIdx): string
    {
        $placeholders = ['portrait-rose', 'portrait-blue', 'portrait-sage'];

        return $placeholders[((int) $memberIdx - 1) % count($placeholders)];
    }
}
