<?php

namespace App\Support;

final class StructuredData
{
    public static function homepage(string $title, string $description, string $url): array
    {
        $siteUrl = route('home');
        $websiteId = $siteUrl.'#website';
        $organizationId = $siteUrl.'#organization';

        return [
            ['@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => $websiteId,
                'url' => $siteUrl, 'name' => 'IDOL RANKING', 'description' => $description,
                'inLanguage' => app()->getLocale(), 'publisher' => ['@id' => $organizationId]],
            ['@context' => 'https://schema.org', '@type' => 'Organization', '@id' => $organizationId,
                'name' => 'IDOL RANKING', 'url' => $siteUrl, 'description' => $description,
                'contactPoint' => ['@type' => 'ContactPoint', 'email' => SiteSettings::SUPPORT_EMAIL]],
            self::page('WebPage', $title, $description, $url, $websiteId),
        ];
    }

    public static function fanPostCollection(string $title, string $description, string $url): array
    {
        return self::page('CollectionPage', $title, $description, $url, route('home').'#website');
    }

    public static function quiz(object $quiz, string $url, ?string $image): array
    {
        // 정답이나 비공개 참여 정보는 공개 퀴즈의 구조화 데이터에 포함하지 않는다.
        return array_filter([
            '@context' => 'https://schema.org', '@type' => 'Quiz', '@id' => $url,
            'url' => $url, 'name' => $quiz->title,
            'inLanguage' => FanPostLanguages::canonicalCode($quiz->language_code),
            'dateCreated' => \Illuminate\Support\Carbon::parse($quiz->created_at, 'UTC')->toIso8601String(),
            'image' => self::publicImage($image),
        ], fn ($value) => $value !== null && $value !== '');
    }

    public static function garden(string $title, ?string $description, string $url): array
    {
        $page = self::page('WebPage', $title, self::plainText($description) ?? '', $url, route('home').'#website');
        if ($page['description'] === '') {
            unset($page['description']);
        }

        return $page;
    }

    private static function page(string $type, string $title, string $description, string $url, string $websiteId): array
    {
        return [
            '@context' => 'https://schema.org', '@type' => $type, '@id' => $url.'#webpage',
            'url' => $url, 'name' => $title, 'description' => $description,
            'inLanguage' => app()->getLocale(), 'isPartOf' => ['@id' => $websiteId],
        ];
    }

    public static function idol(object $idol, string $name, ?string $description, string $url, ?string $image): array
    {
        return array_filter([
            '@context' => 'https://schema.org', '@type' => $idol->type === 'group' ? 'MusicGroup' : 'Person',
            '@id' => $url, 'url' => $url, 'name' => $name,
            'description' => self::plainText($description), 'image' => $image,
        ], fn ($value) => $value !== null && $value !== '');
    }

    public static function ranking(string $name, string $url, array $rows, string $type, int $firstRank = 1): array
    {
        return [
            '@context' => 'https://schema.org', '@type' => 'ItemList', '@id' => $url.'#ranking',
            'name' => $name, 'url' => $url, 'numberOfItems' => count($rows),
            'itemListElement' => array_map(fn ($row, $index) => [
                '@type' => 'ListItem', 'position' => $index + $firstRank,
                'item' => ['@type' => $type === 'group' ? 'MusicGroup' : 'Person', 'name' => $row['name'],
                    'url' => PublicUrl::idol($row, localized: true)],
            ], $rows, array_keys($rows)),
        ];
    }

    public static function fanPost(object $post, string $url, ?string $image, ?array $video, bool $instagramImport): ?array
    {
        $language = FanPostLanguages::canonicalCode($post->language_code);
        // The detail view escapes the stored body and renders it as plain text.
        $text = trim(preg_replace('/[\s\p{Z}]+/u', ' ', $post->content ?? '') ?? '');
        if ($instagramImport && $text === InstagramCollector::EMPTY_CAPTION_FALLBACK) {
            $text = '';
        }
        $image = self::publicImage($image);
        if ($text === '' && $image === null && $video === null) {
            return null;
        }

        return array_filter([
            '@context' => 'https://schema.org', '@type' => 'SocialMediaPosting', '@id' => $url,
            'url' => $url, 'headline' => $post->title, 'text' => $text,
            'datePublished' => \Illuminate\Support\Carbon::parse($post->published_at, 'UTC')->toIso8601String(),
            'inLanguage' => $language, 'image' => $image, 'video' => $video,
            'author' => ['@type' => 'Person', 'name' => $post->nickname,
                'url' => route('member.fan-posts', ['member_code' => $post->member_code])],
        ], fn ($value) => $value !== null && $value !== '');
    }

    public static function fanPostVideo(string $name, string $embedUrl, ?string $thumbnail, ?string $sourcePublishedAt): ?array
    {
        $thumbnail = self::publicImage($thumbnail);
        if (blank($name) || $thumbnail === null || blank($sourcePublishedAt)) {
            return null;
        }

        return [
            '@type' => 'VideoObject', 'name' => $name, 'thumbnailUrl' => $thumbnail,
            'uploadDate' => \Illuminate\Support\Carbon::parse($sourcePublishedAt, 'UTC')->toIso8601String(),
            'embedUrl' => $embedUrl,
        ];
    }

    private static function publicImage(?string $url): ?string
    {
        if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $parts = parse_url($url);
        if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass'])
            || ltrim($parts['path'] ?? '', '/') === ManagedImageStorage::DEFAULT_IMAGE_PATH) {
            return null;
        }

        return $url;
    }

    private static function plainText(?string $text): ?string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', strip_tags($text ?? '')) ?? '');

        return $clean !== '' ? $clean : null;
    }
}
