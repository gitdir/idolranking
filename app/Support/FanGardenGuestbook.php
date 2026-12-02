<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Normalizer;

final class FanGardenGuestbook
{
    public const MAX_LENGTH = 100;

    // Also used by the browser. Normalize URL punctuation and ignore invisible format characters.
    public const LINK_PATTERN = '(?:[a-z][a-z0-9+.-]*\s*://|(?:https?|ftp|mailto)\s*:|//[^\s/]+|(?:[\p{L}\p{N}][\p{L}\p{N}\p{M}-]*\.)+(?:[\p{L}][\p{L}\p{M}]{1,62}|xn--[a-z0-9-]{2,59})|(?:[0-9]{1,3}\.){3}[0-9]{1,3})';

    public static function containsLink(string $body): bool
    {
        $normalized = Normalizer::normalize($body, Normalizer::FORM_KC) ?: $body;
        $normalized = preg_replace('/\p{Cf}/u', '', str_replace(['。', '｡', '．'], '.', $normalized));

        return preg_match('~'.self::LINK_PATTERN.'~iu', $normalized) === 1;
    }

    public static function visibleEntries(int $ownerIdx): Builder
    {
        return DB::table('fan_garden_guestbook_entries as entry')
            ->join('members as author', 'author.idx', '=', 'entry.author_member_idx')
            ->where('entry.owner_member_idx', $ownerIdx)->whereNull('entry.deleted_at')
            ->where('author.status', 'active')->where('author.member_level', '>', 0)->whereNull('author.deleted_at');
    }

    public static function page(int $ownerIdx)
    {
        return self::visibleEntries($ownerIdx)->orderByDesc('entry.created_at')->orderByDesc('entry.idx')
            ->paginate(12, ['entry.idx', 'entry.author_member_idx', 'entry.body', 'entry.created_at',
                'author.member_code', 'author.nickname', 'author.member_level as author_member_level', 'author.profile_image_path'], 'guestbook_page')
            ->fragment('garden-guestbook');
    }

    public static function mayDelete(?object $viewer, int $ownerIdx, int $authorIdx): bool
    {
        return $viewer !== null && (in_array((int) $viewer->idx, [$ownerIdx, $authorIdx], true)
            || ((int) $viewer->member_level === 10 && (int) $viewer->is_dummy === 0));
    }
}
