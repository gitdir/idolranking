<?php

namespace App\Support;

final class FanPostTitle
{
    public static function displayContent(?string $title, ?string $body): string
    {
        $title = trim($title ?? '');
        $body = trim($body ?? '');
        if ($body === '') return $title;
        if ($title === '') return $body;

        $normalizedTitle = trim(preg_replace('/\s+/u', ' ', $title) ?? $title);
        $normalizedBody = trim(preg_replace('/\s+/u', ' ', $body) ?? $body);
        if (mb_stripos($normalizedBody, $normalizedTitle) !== false) return $body;

        return $title."\n\n".$body;
    }

    public static function plain(?string $text, int $limit = 100): string
    {
        $text = html_entity_decode(strip_tags($text ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_substr($text, 0, $limit);
    }

    public static function make(?string $body, ?string $idolName = null, ?string $sourceTitle = null): string
    {
        $excerpt = self::plain($sourceTitle);
        if ($excerpt !== '') return $excerpt;

        $excerpt = self::plain($body, 90);
        if ($excerpt !== '') return $excerpt;

        return self::plain(trim(($idolName ? $idolName.' ' : '').__('fan_post_auto.fan_post')));
    }

    public static function seoTitle(?string $title, ?string $idolName): string
    {
        $title = self::plain($title) ?: self::make(null, $idolName);
        $idolName = self::plain($idolName);
        if ($idolName !== '' && !str_starts_with(mb_strtolower($title), mb_strtolower($idolName))) {
            $title = self::plain($idolName.' · '.$title);
        }
        if (!preg_match('/(?:\s*[|·-]\s*)?IDOL\s*RANKING$/iu', $title)) {
            $title .= ' | IDOL RANKING';
        }

        return $title;
    }

    public static function seoDescription(?string $body, ?string $title, ?string $idolName): string
    {
        $description = self::plain($body, 170) ?: self::plain($title, 170) ?: self::make(null, $idolName);
        $idolName = self::plain($idolName);

        return $idolName !== '' && !str_starts_with(mb_strtolower($description), mb_strtolower($idolName))
            ? $idolName.' · '.$description : $description;
    }
}
