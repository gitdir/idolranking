<?php

namespace App\Support;

use Illuminate\Http\Request;

final class PublicNavigation
{
    public const PREFIXES = ['en' => '', 'ko' => 'ko', 'ja' => 'ja', 'es' => 'es', 'id' => 'id', 'pt-BR' => 'pt-br', 'zh-CN' => 'zh-cn'];

    public const PATHS = ['home' => '', 'ranking.idol' => 'ranking/idol', 'ranking.group' => 'ranking/group'];

    public static function routeName(string $name, string $locale): string
    {
        $prefix = self::PREFIXES[$locale] ?? '';

        return $prefix === '' ? $name : "localized.$prefix.$name";
    }

    public static function logicalName(Request $request): ?string
    {
        $name = $request->route()?->getName();
        if (str_starts_with($name ?? '', 'localized.')) {
            return explode('.', $name, 3)[2] ?? null;
        }

        return $name;
    }

    public static function pageLocale(Request $request): ?string
    {
        $name = self::logicalName($request);
        if (!config('locales.prefixed_public_urls') || !isset(self::PATHS[$name])) {
            return null;
        }

        $prefix = $request->routeIs('localized.*') ? $request->segment(1) : '';

        return array_search($prefix, self::PREFIXES, true) ?: 'en';
    }

    public static function url(string $name, array $query = [], ?string $locale = null): string
    {
        $route = config('locales.prefixed_public_urls') && isset(self::PATHS[$name])
            ? self::routeName($name, $locale ?? app()->getLocale())
            : $name;

        return route($route, $query);
    }

    public static function alternateUrls(string $name, array $query = []): array
    {
        if (!config('locales.prefixed_public_urls') || !isset(self::PATHS[$name])) {
            return [];
        }

        $urls = [];
        foreach (array_keys(array_intersect_key(config('locales.public'), self::PREFIXES)) as $locale) {
            $urls[$locale] = self::url($name, $query, $locale);
        }
        if ($name === 'home' && $query === []) {
            // 영문 홈은 기존 사이트맵의 루트 경로 표기와 맞춘다.
            $urls['en'] = rtrim($urls['en'], '/').'/';
        }
        $urls['x-default'] = $urls['en'];

        return $urls;
    }

    public static function switchUrl(string $uri, string $locale): ?string
    {
        if (!config('locales.prefixed_public_urls')) {
            return null;
        }

        $path = trim(parse_url($uri, PHP_URL_PATH) ?? '', '/');
        $prefix = explode('/', $path, 2)[0];
        if ($prefix !== '' && in_array($prefix, self::PREFIXES, true)) {
            $path = substr($path, strlen($prefix) + 1);
        }

        $name = array_search($path, self::PATHS, true);
        if ($name === false) {
            return null;
        }

        parse_str(parse_url($uri, PHP_URL_QUERY) ?? '', $query);
        $keys = $name === 'home' ? ['sort', 'ref'] : ['gender', 'month'];
        $parameters = array_intersect_key(array_filter($query, 'is_string'), array_flip($keys));

        return self::url($name, $parameters, $locale);
    }
}
