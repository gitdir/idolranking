<?php

namespace App\Support;

final class StructuredData
{
    public static function homepage(string $title, string $description, string $url): array
    {
        return [
            ['@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => $url.'#website',
                'url' => $url, 'name' => $title, 'description' => $description, 'inLanguage' => app()->getLocale()],
            ['@context' => 'https://schema.org', '@type' => 'Organization', '@id' => $url.'#organization',
                'name' => 'IDOL RANKING', 'url' => $url],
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

    public static function ranking(string $name, string $url, array $rows, string $type): array
    {
        return [
            '@context' => 'https://schema.org', '@type' => 'ItemList', '@id' => $url.'#ranking',
            'name' => $name, 'url' => $url, 'numberOfItems' => count($rows),
            'itemListElement' => array_map(fn ($row, $index) => [
                '@type' => 'ListItem', 'position' => $index + 1,
                'item' => ['@type' => $type === 'group' ? 'MusicGroup' : 'Person', 'name' => $row['name'],
                    'url' => route('idol.show', ['idx' => $row['idx']])],
            ], $rows, array_keys($rows)),
        ];
    }

    public static function fanPost(object $post, string $url, ?string $image): array
    {
        $language = FanPostLanguages::canonicalCode($post->language_code);

        return array_filter([
            '@context' => 'https://schema.org', '@type' => 'SocialMediaPosting', '@id' => $url,
            'url' => $url, 'headline' => $post->title, 'articleBody' => self::plainText($post->content),
            'datePublished' => \Illuminate\Support\Carbon::parse($post->published_at, 'UTC')->toIso8601String(),
            'inLanguage' => $language, 'image' => $image,
            'author' => ['@type' => 'Person', 'name' => $post->nickname,
                'url' => route('member.fan-posts', ['member_code' => $post->member_code])],
        ], fn ($value) => $value !== null && $value !== '');
    }

    private static function plainText(?string $text): ?string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', strip_tags($text ?? '')) ?? '');

        return $clean !== '' ? $clean : null;
    }
}
