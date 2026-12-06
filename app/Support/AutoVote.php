<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AutoVote
{
    public const REQUEST_KEY_PREFIX = 'auto-dummy-vote-';

    public static function selectIdol(?int $draw = null): ?int
    {
        $candidates = DB::table('idols')->where('status', 'active')
            ->whereIn('type', ['individual', 'group'])
            ->orderBy('idx')->get(['idx', 'auto_vote_weight']);
        $total = $candidates->sum(fn (object $idol): int => (int) $idol->auto_vote_weight + 1);
        if ($total === 0) return null;

        $ticket = $draw ?? random_int(1, $total);
        if ($ticket < 1 || $ticket > $total) {
            throw new \InvalidArgumentException('Weighted selection ticket is outside the candidate range.');
        }
        foreach ($candidates as $idol) {
            $ticket -= (int) $idol->auto_vote_weight + 1;
            if ($ticket <= 0) return (int) $idol->idx;
        }

        return null;
    }

    public static function excludeFromGenuineRanking(Builder $query, string $alias): Builder
    {
        // Older isolated test schemas omit request_key; deployed databases have it.
        if (!Schema::hasColumn('idol_votes', 'request_key')) return $query;

        return $query->where(function (Builder $query) use ($alias): void {
            $query->whereNull($alias.'.request_key')
                ->orWhere($alias.'.request_key', 'not like', self::REQUEST_KEY_PREFIX.'%');
        });
    }
}
