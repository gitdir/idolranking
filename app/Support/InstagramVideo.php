<?php

namespace App\Support;

final class InstagramVideo
{
    public static function embedUrl(?object $import): ?string
    {
        if ($import?->media_type !== 'VIDEO') {
            return null;
        }

        $parts = parse_url((string) $import->permalink);
        $shortcode = (string) $import->shortcode;
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || !in_array(strtolower($parts['host'] ?? ''), ['instagram.com', 'www.instagram.com'], true)
            || !preg_match('/^[A-Za-z0-9_-]+$/D', $shortcode)
            || !preg_match('~^/(reel|p|tv)/'.preg_quote($shortcode, '~').'/?$~D', $parts['path'] ?? '', $matches)) {
            return null;
        }

        return 'https://www.instagram.com/'.$matches[1].'/'.$shortcode.'/embed/';
    }
}
