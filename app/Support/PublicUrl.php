<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class PublicUrl
{
    public static function idol(int|array|object $value, bool $localized = false): string
    {
        $idol = is_int($value) ? DB::table('idols')->where('idx', $value)->first(['slug', 'type']) : (object) $value;
        abort_if($idol === null || empty($idol->slug), 404);

        return PublicNavigation::url($idol->type === 'group' ? 'group.show' : 'idol.show', ['slug' => $idol->slug],
            $localized ? null : PublicNavigation::DEFAULT_LOCALE);
    }

    public static function fanPost(int|array|object $value, array $query = []): string
    {
        $post = is_int($value) ? DB::table('fan_posts')->where('idx', $value)->first(['fan_post_code']) : (object) $value;
        abort_if($post === null || empty($post->fan_post_code), 404);

        return route('fan-post.show', ['code' => $post->fan_post_code] + $query);
    }
}
