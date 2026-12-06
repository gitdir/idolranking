<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PublicRanking
{
    public const PAGE_SIZE = 20;

    public function __construct(private readonly IdolLocalizationResolver $localizations)
    {
    }

    public function category(string $category): array
    {
        [$type, $gender] = match ($category) {
            'boy' => ['individual', 'male'], 'girl' => ['individual', 'female'],
            'boy-group' => ['group', 'male'], 'girl-group' => ['group', 'female'],
            default => abort(404),
        };

        return $this->ranking($type, $gender, BusinessTime::now()->startOfMonth());
    }

    public function memberFanPostLikesPercentile(int $memberIdx): ?int
    {
        $likesByMember = DB::table('fan_posts as p')
            ->join('members as author', 'author.idx', '=', 'p.member_idx')
            ->join('idols as i', 'i.idx', '=', 'p.idol_idx')
            ->leftJoin('fan_post_likes as l', 'l.fan_post_idx', '=', 'p.idx')
            ->where('p.status', 'published')->whereNull('p.deleted_at')
            ->where('author.member_level', '>', 0)->where('author.status', 'active')->whereNull('author.deleted_at')
            ->where('i.status', 'active')
            ->groupBy('p.member_idx')
            ->select('p.member_idx')
            ->selectRaw('COUNT(l.fan_post_idx) AS received_likes');
        $eligibleMemberLikes = DB::table('members as eligible')
            ->leftJoinSub($likesByMember, 'post_likes', 'post_likes.member_idx', '=', 'eligible.idx')
            ->where('eligible.member_level', '>', 0)->where('eligible.status', 'active')->whereNull('eligible.deleted_at')
            ->select('eligible.idx as member_idx')
            ->selectRaw('COALESCE(post_likes.received_likes, 0) AS received_likes');
        $memberLikes = DB::query()->fromSub(clone $eligibleMemberLikes, 'member_likes')
            ->where('member_idx', $memberIdx)->value('received_likes');

        if ($memberLikes === null) {
            return null;
        }

        $ranking = DB::query()->fromSub(clone $eligibleMemberLikes, 'member_likes')
            ->selectRaw('COUNT(*) AS eligible_count, SUM(CASE WHEN received_likes > ? THEN 1 ELSE 0 END) AS members_ahead', [(int) $memberLikes])
            ->first();

        if ((int) $ranking->eligible_count === 0) {
            return null;
        }

        $rank = (int) $ranking->members_ahead + 1;

        return max(1, (int) ceil($rank * 100 / (int) $ranking->eligible_count));
    }

    public function ranking(string $type, ?string $gender, CarbonInterface $month): array
    {
        $rows = $this->rankingQuery($type, $gender, $month)->orderBy('i.idx')->get();

        // Keep unranked zero-vote items stable during the KST day.
        $dailySeed = BusinessTime::today();
        $rows = $rows->sort(function (object $left, object $right) use ($dailySeed): int {
            $leftHearts = (int) $left->hearts;
            $rightHearts = (int) $right->hearts;
            if ($leftHearts !== $rightHearts) return $rightHearts <=> $leftHearts;

            if ($leftHearts === 0) {
                $order = hash('sha256', $dailySeed.':'.$left->idx) <=> hash('sha256', $dailySeed.':'.$right->idx);
                if ($order !== 0) return $order;
            }

            return (int) $left->idx <=> (int) $right->idx;
        })->values();
        return $this->rankingDetails($rows, $month);
    }

    /** @return array{LengthAwarePaginator, int} Ranked page and its overall leader's Heart total. */
    public function rankingPage(string $type, ?string $gender, CarbonInterface $month, int $page, CarbonInterface $asOf): array
    {
        $total = $this->eligibleIdols($type, $gender)->count();
        if ($page > max(1, (int) ceil($total / self::PAGE_SIZE))) {
            return [new LengthAwarePaginator([], $total, self::PAGE_SIZE, $page), 0];
        }

        $query = $this->rankedQuery($type, $gender, $month, $asOf)->orderBy('monthly_rank');
        $paginator = $query->paginate(self::PAGE_SIZE, page: $page, total: $total);
        $leaderHearts = (int) ($paginator->getCollection()->first()?->leader_hearts ?? 0);
        $rankedRows = $paginator->getCollection()->values();
        $details = $this->rankingDetails($rankedRows, $month);
        foreach ($details as $index => &$idol) {
            $idol['previous_hearts'] = $rankedRows[$index]->previous_hearts === null
                ? null : (int) $rankedRows[$index]->previous_hearts;
        }
        unset($idol);
        $paginator->setCollection(collect($details));

        return [$paginator, $leaderHearts];
    }

    public function monthlyStanding(int $idolIdx, string $type, CarbonInterface $asOf): ?object
    {
        return $this->rankedQuery($type, null, $asOf, $asOf)->where('idx', $idolIdx)->first();
    }

    public function monthlyCard(int $idolIdx, string $type, CarbonInterface $asOf): ?array
    {
        $row = $this->monthlyStanding($idolIdx, $type, $asOf);
        if ($row === null || blank($row->slug)) {
            return null;
        }

        return [
            'idol' => $this->rankingDetails(collect([$row]), $asOf)[0],
            'rank' => (int) $row->monthly_rank,
            'leaderHearts' => (int) $row->leader_hearts,
            'voteMonth' => $asOf->avoidMutation()->setTimezone(BusinessTime::ZONE)->format('Y-m'),
        ];
    }

    public function monthlyCards(array $idolIds, CarbonInterface $asOf): array
    {
        if ($idolIds === []) {
            return [];
        }

        $rows = $this->rankedQuery(null, null, $asOf, $asOf)
            ->whereIn('idx', $idolIds)->whereNotNull('slug')->where('slug', '<>', '')
            ->orderBy('idx')->get()->keyBy('idx');
        $voteMonth = $asOf->avoidMutation()->setTimezone(BusinessTime::ZONE)->format('Y-m');

        return collect($this->rankingDetails($rows, $asOf))->keyBy('idx')->map(fn (array $idol) => [
            'idol' => $idol,
            'rank' => (int) $rows[$idol['idx']]->monthly_rank,
            'leaderHearts' => (int) $rows[$idol['idx']]->leader_hearts,
            'voteMonth' => $voteMonth,
        ])->all();
    }

    private function rankedQuery(?string $type, ?string $gender, CarbonInterface $month, CarbonInterface $asOf): Builder
    {
        $query = $this->rankingQuery($type, $gender, $month, $asOf)->reorder();
        // Match the existing daily SHA-256 order for zero-vote ties, before applying the page limit.
        $hash = "SHA2(CONCAT(?, ':', i.idx), 256)";
        if ($query->getConnection()->getDriverName() === 'sqlite') {
            $query->getConnection()->getPdo()->sqliteCreateFunction(
                'ranking_seed_hash', fn (string $seed, int $idx): string => hash('sha256', $seed.':'.$idx), 2, \PDO::SQLITE_DETERMINISTIC,
            );
            $hash = 'ranking_seed_hash(?, i.idx)';
        }
        $rankingOrder = "COALESCE(v.hearts, 0) DESC, CASE WHEN COALESCE(v.hearts, 0) = 0 THEN $hash END, i.idx";
        $query->selectRaw('MAX(COALESCE(v.hearts, 0)) OVER (PARTITION BY i.type) AS leader_hearts')
            ->selectRaw("ROW_NUMBER() OVER (PARTITION BY i.type ORDER BY $rankingOrder) AS monthly_rank",
                [$asOf->avoidMutation()->setTimezone(BusinessTime::ZONE)->toDateString()])
            ->selectRaw("LAG(COALESCE(v.hearts, 0)) OVER (PARTITION BY i.type ORDER BY $rankingOrder) AS previous_hearts",
                [$asOf->avoidMutation()->setTimezone(BusinessTime::ZONE)->toDateString()]);

        return DB::query()->fromSub($query, 'ranked_idols');
    }

    private function eligibleIdols(?string $type, ?string $gender): Builder
    {
        return DB::table('idols as i')->where('i.status', 'active')
            ->when($type === null, fn (Builder $query) => $query->whereIn('i.type', ['individual', 'group']),
                fn (Builder $query) => $query->where('i.type', $type))
            ->when($gender, fn (Builder $query) => $query->where('i.gender', $gender));
    }

    private function rankingQuery(?string $type, ?string $gender, CarbonInterface $month, ?CarbonInterface $asOf = null): Builder
    {
        [$monthStart, $nextMonthStart] = BusinessTime::month($month);
        $votes = DB::table('idol_votes as iv')->join('members as vm', 'vm.idx', '=', 'iv.member_idx')
            ->selectRaw('iv.idol_idx, SUM(iv.heart_amount) hearts')
            ->where('iv.created_at', '>=', $monthStart)->where('iv.created_at', '<', $nextMonthStart)
            ->when($asOf, fn (Builder $query) => $query->where('iv.created_at', '<=', $asOf->avoidMutation()->utc()->format('Y-m-d H:i:s.u')))
            ->where('vm.member_level', '>', 0)->where('vm.status', 'active')->whereNull('vm.deleted_at');
        $votes = AutoVote::excludeFromGenuineRanking($votes, 'iv')->groupBy('iv.idol_idx');

        return $this->eligibleIdols($type, $gender)->leftJoinSub($votes, 'v', 'v.idol_idx', '=', 'i.idx')
            ->select('i.idx', 'i.slug', 'i.type', 'i.name', 'i.english_name', 'i.content', 'i.gender', 'i.image_path')
            ->selectRaw('COALESCE(v.hearts, 0) hearts')->orderByDesc('hearts');
    }

    private function rankingDetails(Collection $rows, CarbonInterface $month): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $ids = $rows->pluck('idx')->map(fn ($idx) => (int) $idx)->all();
        [$monthStart, $nextMonthStart] = BusinessTime::month($month);
        $representativeImages = $this->representativeImageUrls($ids, $monthStart, $nextMonthStart);
        $postCounts = DB::table('fan_posts as fp')->join('members as pm', 'pm.idx', '=', 'fp.member_idx')
            ->whereIn('fp.idol_idx', $ids)->where('fp.status', 'published')->whereNull('fp.deleted_at')
            ->where('pm.member_level', '>', 0)->where('pm.status', 'active')->whereNull('pm.deleted_at')
            ->groupBy('fp.idol_idx')->select('fp.idol_idx')->selectRaw('COUNT(*) posts')->pluck('posts', 'idol_idx');

        $individualIds = $rows->where('type', 'individual')->pluck('idx');
        $groups = $individualIds->isNotEmpty()
            ? DB::table('idol_group_members as gm')->join('idols as g', 'g.idx', '=', 'gm.group_idx')
                ->where('g.status', 'active')->whereIn('gm.individual_idx', $individualIds)
                ->orderBy('gm.individual_idx')->orderBy('gm.group_idx')
                ->get(['gm.individual_idx', 'g.idx', 'g.slug', 'g.name', 'g.english_name', 'g.content'])
            : collect();
        $localized = $this->localizations->resolveMany($rows->concat($groups));
        $groupsByIndividual = $groups->unique('individual_idx')->keyBy('individual_idx');

        return $rows->map(fn (object $idol) => [
            'idx'=>(int)$idol->idx, 'slug'=>$idol->slug, 'type'=>$idol->type,
            'name'=>$localized[(int) $idol->idx]['name'] ?? ($idol->english_name ?: $idol->name),
            'group'=>$idol->type === 'group' ? ($idol->gender === 'male' ? 'Boy Group' : 'Girl Group')
                : ($localized[$groupsByIndividual[$idol->idx]->idx ?? null]['name'] ?? $groupsByIndividual[$idol->idx]->name ?? 'Solo'),
            'group_idx' => $groupsByIndividual[$idol->idx]->idx ?? null,
            'group_slug' => $groupsByIndividual[$idol->idx]->slug ?? null,
            'hearts'=>(int)$idol->hearts, 'posts'=>(int) ($postCounts[$idol->idx] ?? 0),
            'image_url'=>ManagedImageStorage::publicUrl($idol->image_path),
            'representative_image_url' => $representativeImages[(int) $idol->idx] ?? ManagedImageStorage::publicUrl($idol->image_path),
        ])->all();
    }

    public function popularImages(int $idolIdx, int $limit = 3): array
    {
        return array_column($this->popularImageEntries($idolIdx, $limit), 'url');
    }

    private function popularImageEntries(int $idolIdx, int $limit): array
    {
        [$monthStart, $nextMonthStart] = BusinessTime::month();
        $monthly = $this->eligibleImagePosts($idolIdx)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('fan_post_likes as l')
                ->whereColumn('l.fan_post_idx', 'p.idx')
                ->where('l.created_at', '>=', $monthStart)->where('l.created_at', '<', $nextMonthStart))
            ->selectSub(DB::table('fan_post_likes as l')->selectRaw('COUNT(*)')
                ->whereColumn('l.fan_post_idx', 'p.idx')
                ->where('l.created_at', '>=', $monthStart)->where('l.created_at', '<', $nextMonthStart), 'recommendations')
            ->orderByDesc('recommendations')->orderByRaw('COALESCE(p.published_at, p.created_at) DESC')->orderByDesc('p.idx')
            ->limit(max(0, $limit))->get();

        // Use lifetime popularity when no eligible image received a like this month.
        $posts = $monthly->isNotEmpty() ? $monthly : $this->eligibleImagePosts($idolIdx)
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('fan_post_likes as l')
                ->whereColumn('l.fan_post_idx', 'p.idx'))
            ->selectSub(DB::table('fan_post_likes as l')->selectRaw('COUNT(*)')
                ->whereColumn('l.fan_post_idx', 'p.idx'), 'recommendations')
            ->orderByDesc('recommendations')->orderByRaw('COALESCE(p.published_at, p.created_at) DESC')->orderByDesc('p.idx')
            ->limit(max(0, $limit))->get();

        return $posts->map(fn (object $post): array => [
            'fan_post_idx' => (int) $post->idx,
            'url' => $this->imageUrl($post),
            'original_url' => $post->media_type === 'youtube'
                ? $this->imageUrl($post) : ManagedImageStorage::publicUrl($post->image_path),
        ])
            ->filter()->values()->all();
    }

    private function eligibleImagePosts(int $idolIdx): Builder
    {
        return $this->eligibleImagePostsForIdols([$idolIdx]);
    }

    private function eligibleImagePostsForIdols(array $idolIds): Builder
    {
        $query = DB::table('fan_posts as p')
            ->join('members as m', 'm.idx', '=', 'p.member_idx')
            ->join('idols as i', 'i.idx', '=', 'p.idol_idx')
            ->whereIn('p.idol_idx', $idolIds)->where('p.status', 'published')->whereNull('p.deleted_at')
            ->where('p.is_cover_excluded', 0)
            ->where('i.status', 'active')->where('m.member_level', '>', 0)
            ->where('m.status', 'active')->whereNull('m.deleted_at')
            ->whereIn('p.media_type', ['image', 'youtube'])
            ->where(function ($query): void {
                $query->where(fn ($images) => $images->where('p.media_type', 'image')->whereNotNull('p.image_path')->where('p.image_path', '<>', ''))
                    ->orWhere(fn ($videos) => $videos->where('p.media_type', 'youtube')->whereNotNull('p.youtube_video_id')->where('p.youtube_video_id', '<>', ''));
            })
            ->select(['p.idx', 'p.media_type', 'p.image_path', 'p.youtube_video_id']);
        if (\Illuminate\Support\Facades\Schema::hasTable('youtube_imports')) {
            $query->whereNotExists(fn ($subquery) => $subquery->selectRaw('1')
                ->from('youtube_imports as imported_youtube')
                ->whereColumn('imported_youtube.fan_post_idx', 'p.idx'));
        }
        return $query;
    }

    /** Load one preferred image per ranked idol in two batch queries, avoiding per-card lookups. */
    public function representativeImageUrls(
        array $idolIds,
        CarbonInterface $monthStart,
        CarbonInterface $nextMonthStart,
    ): array
    {
        if ($idolIds === []) return [];

        $eligiblePosts = $this->eligibleImagePostsForIdols($idolIds);
        $eligiblePostIds = (clone $eligiblePosts)->select('p.idx');
        $monthlyLikes = DB::table('fan_post_likes')
            ->where('created_at', '>=', $monthStart)->where('created_at', '<', $nextMonthStart)
            ->whereIn('fan_post_idx', $eligiblePostIds)
            ->select('fan_post_idx')->selectRaw('COUNT(*) as like_count')->groupBy('fan_post_idx');
        $monthlyCandidates = (clone $eligiblePosts)
            ->joinSub($monthlyLikes, 'likes', 'likes.fan_post_idx', '=', 'p.idx')
            ->select('p.idol_idx', 'p.media_type', 'p.image_path', 'p.youtube_video_id')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY p.idol_idx ORDER BY likes.like_count DESC, COALESCE(p.published_at, p.created_at) DESC, p.idx DESC) as image_rank');
        $monthly = DB::query()->fromSub($monthlyCandidates, 'ranked')
            ->where('ranked.image_rank', 1)->get(['ranked.idol_idx', 'ranked.media_type', 'ranked.image_path', 'ranked.youtube_video_id']);

        $images = [];
        foreach ($monthly as $post) {
            $images[(int) $post->idol_idx] = $this->imageUrl($post);
        }

        $fallbackIds = array_diff($idolIds, array_keys($images));
        if ($fallbackIds === []) {
            return $images;
        }

        $fallbackPosts = $eligiblePosts->whereIn('p.idol_idx', $fallbackIds);
        $lifetimeLikes = DB::table('fan_post_likes')
            ->whereIn('fan_post_idx', (clone $fallbackPosts)->select('p.idx'))
            ->select('fan_post_idx')->selectRaw('COUNT(*) as like_count')->groupBy('fan_post_idx');
        $lifetimeCandidates = $fallbackPosts
            ->joinSub($lifetimeLikes, 'likes', 'likes.fan_post_idx', '=', 'p.idx')
            ->select('p.idol_idx', 'p.media_type', 'p.image_path', 'p.youtube_video_id')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY p.idol_idx ORDER BY likes.like_count DESC, COALESCE(p.published_at, p.created_at) DESC, p.idx DESC) as image_rank');
        $lifetime = DB::query()->fromSub($lifetimeCandidates, 'ranked')
            ->where('ranked.image_rank', 1)->get(['ranked.idol_idx', 'ranked.media_type', 'ranked.image_path', 'ranked.youtube_video_id']);

        foreach ($lifetime as $post) {
            $images[(int) $post->idol_idx] = $this->imageUrl($post);
        }

        return $images;
    }

    private function imageUrl(object $post): string
    {
        return $post->media_type === 'youtube'
            ? 'https://i.ytimg.com/vi/'.$post->youtube_video_id.'/hqdefault.jpg'
            : FanPostThumbnail::url($post->image_path);
    }

    /** Keep the existing eligible Fan Post ordering; fall back only when none qualify. */
    public function representativeImages(int $idolIdx, ?string $profileImageUrl, int $limit = 3): array
    {
        $images = $this->popularImages($idolIdx, $limit);

        return $images !== [] ? $images : [
            $profileImageUrl ?: ManagedImageStorage::defaultUrl(),
        ];
    }

    /** Detail pages need the original URL separately for the image popup. */
    public function representativeImageEntries(int $idolIdx, ?string $profileImageUrl, int $limit = 3): array
    {
        $images = $this->popularImageEntries($idolIdx, $limit);
        if ($images !== []) return $images;

        $url = $profileImageUrl ?: ManagedImageStorage::defaultUrl();
        return [['url' => $url, 'original_url' => $url]];
    }

    public function supportingCountries(int $idolIdx, CarbonInterface $month, int $totalHearts): array
    {
        if ($totalHearts <= 0) return [];

        [$start, $end] = BusinessTime::month($month);
        $votes = DB::table('idol_votes')->where('idol_idx', $idolIdx)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->whereNotNull('country_code_at_vote');
        return AutoVote::excludeFromGenuineRanking($votes, 'idol_votes')
            ->groupBy('country_code_at_vote')
            ->select('country_code_at_vote')->selectRaw('SUM(heart_amount) AS hearts')
            ->orderByDesc('hearts')->orderBy('country_code_at_vote')->get()
            ->filter(fn ($row) => $row->hearts > 0 && Countries::localizedName($row->country_code_at_vote, app()->getLocale()) !== null)
            ->take(3)->map(fn ($row) => [
                'code' => $row->country_code_at_vote,
                'name' => Countries::localizedName($row->country_code_at_vote, app()->getLocale()),
                'percentage' => round(100 * $row->hearts / $totalHearts, 1),
            ])->values()->all();
    }

    public function topVoters(int $idolIdx, CarbonInterface $month): array
    {
        [$monthStart, $nextMonthStart] = BusinessTime::month($month);
        $votes = DB::table('idol_votes as v')->join('members as m', 'm.idx', '=', 'v.member_idx')
            ->where('v.idol_idx', $idolIdx)->where('m.member_level', '>', 0)
            ->where('m.status', 'active')->whereNull('m.deleted_at')
            ->where('v.created_at', '>=', $monthStart)->where('v.created_at', '<', $nextMonthStart);
        return AutoVote::excludeFromGenuineRanking($votes, 'v')
            ->groupBy('m.idx', 'm.member_code', 'm.nickname', 'm.country_code', 'm.profile_image_path')
            ->orderByDesc(DB::raw('SUM(v.heart_amount)'))->orderBy('m.idx')->limit(5)
            ->get(['m.member_code','m.nickname','m.country_code','m.profile_image_path', DB::raw('SUM(v.heart_amount) hearts')])
            ->map(fn (object $voter) => [
                'member_code'=>$voter->member_code, 'nickname'=>$voter->nickname,
                'country_code'=>$voter->country_code,
                'image_url'=>$voter->profile_image_path, 'bio'=>'', 'hearts'=>(int)$voter->hearts,
            ])->all();
    }
}
