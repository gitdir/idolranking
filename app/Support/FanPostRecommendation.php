<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class FanPostRecommendation
{
    public static function publicPosts(): Builder
    {
        return DB::table('fan_posts as p')
            ->leftJoin('idols as i', 'i.idx', '=', 'p.idol_idx')
            ->where('p.status', 'published')->whereNull('p.deleted_at')
            ->where(fn ($query) => $query->whereNull('p.idol_idx')->orWhere('i.status', 'active'));
    }

    public static function lockPublicPost(int|string $postIdx): ?object
    {
        return self::publicPosts()->where('p.idx', $postIdx)
            ->lockForUpdate()->first(['p.idx', 'p.member_idx']);
    }

    // Call inside a transaction after locking the public post.
    public static function record(int|string $postIdx, int|string $memberIdx, int|string|null $actorIdx, \DateTimeInterface $createdAt): bool
    {
        if (DB::table('fan_post_likes')->where('fan_post_idx', $postIdx)
            ->where('member_idx', $memberIdx)->lockForUpdate()->first(['member_idx']) !== null) {
            return false;
        }

        return DB::table('fan_post_likes')->insert([
            'fan_post_idx' => $postIdx, 'member_idx' => $memberIdx,
            'actor_member_idx' => $actorIdx, 'created_at' => $createdAt,
        ]);
    }
}
