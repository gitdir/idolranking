<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class IdolSocialAccounts
{
    public const EDITABLE_COUNTRIES = ['KR', 'JP', 'CN', 'US'];

    public static function key(string $url): ?string
    {
        if (!SocialLinks::isHttpUrl($url)) {
            return null;
        }

        $parts = parse_url($url);
        if (isset($parts['port']) && $parts['port'] !== (strtolower($parts['scheme']) === 'https' ? 443 : 80)) {
            return null;
        }
        $host = strtolower($parts['host']);
        $path = trim($parts['path'] ?? '', '/');
        if (in_array($host, ['instagram.com', 'www.instagram.com'], true)
            && preg_match('/^[a-z0-9._]{1,30}$/iD', $path)
            && !in_array(strtolower($path), ['p', 'reel', 'reels', 'stories', 'explore', 'accounts', 'direct', 'share', 'about'], true)) {
            return 'instagram:'.strtolower($path);
        }
        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            $path = preg_replace('~/(?:videos|shorts|streams|featured)$~iD', '', $path);
            if (preg_match('~^(?:channel/UC[A-Za-z0-9_-]{22}|@[A-Za-z0-9._-]{3,30}|(?:user|c)/[A-Za-z0-9._-]+)$~D', $path)) {
                return 'youtube:'.(str_starts_with($path, 'channel/') ? $path : strtolower($path));
            }
        }
        if (in_array($host, ['x.com', 'www.x.com', 'twitter.com', 'www.twitter.com', 'mobile.twitter.com'], true)
            && preg_match('/^[a-z0-9_]{1,15}$/iD', $path)
            && !in_array(strtolower($path), ['home', 'explore', 'search', 'intent', 'share', 'compose', 'settings', 'login', 'signup', 'i', 'tos', 'privacy'], true)) {
            return 'x:'.strtolower($path);
        }

        return null;
    }

    public static function metadata(?string $json): array
    {
        $decoded = json_decode($json ?? '', true);

        return is_array($decoded) ? $decoded : [];
    }

    public static function validateNewDuplicates(string $submitted, ?string $existing, ?string $legacy): void
    {
        $keys = static fn (array $urls): array => array_count_values(array_filter(array_map(self::key(...), $urls)));
        $before = $keys(SocialLinks::inputUrls($existing, $legacy));
        foreach ($keys(SocialLinks::inputUrls($submitted)) as $key => $count) {
            if ($count > max(1, $before[$key] ?? 0)) {
                throw ValidationException::withMessages(['sns_links' => __('ui.social_links_duplicate')]);
            }
        }
    }

    public static function preferred(?string $links, ?string $legacy, ?string $metadata, string $platform): ?string
    {
        $accounts = self::metadata($metadata);
        $bestUrl = null;
        $bestRank = PHP_INT_MAX;
        foreach (SocialLinks::inputUrls($links, $legacy) as $url) {
            $key = self::key($url);
            if ($key === null || !str_starts_with($key, $platform.':')) {
                continue;
            }
            $country = $accounts[$key]['country_code'] ?? null;
            $description = $accounts[$key]['description'] ?? '';
            $official = preg_match('/^공식(?:\s|$)|^official\b/iu', $description) === 1;
            // 같은 국가 우선순위에서는 공식 계정을 먼저 선택하고, 동률이면 등록 순서를 유지한다.
            $rank = ($country === 'KR' ? 0 : ($country === null ? 2 : 4)) + ($official ? 0 : 1);
            if ($rank < $bestRank) {
                $bestUrl = $url;
                $bestRank = $rank;
            }
        }

        return $bestUrl;
    }
}
