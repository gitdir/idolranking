<?php

namespace App\Support;

use Illuminate\Http\Request;

final class PublicNavigation
{
    public const DEFAULT_LOCALE = 'ko';

    public const PREFIXES = ['en' => 'en', self::DEFAULT_LOCALE => '', 'ja' => 'ja', 'es' => 'es', 'id' => 'id', 'pt-BR' => 'pt-br', 'zh-CN' => 'zh-cn', 'zh-TW' => 'zh-tw', 'th' => 'th', 'vi' => 'vi'];
    public const OG_LOCALES = ['en' => 'en_US', 'ko' => 'ko_KR', 'ja' => 'ja_JP', 'es' => 'es_ES', 'id' => 'id_ID', 'pt-BR' => 'pt_BR', 'zh-CN' => 'zh_CN', 'zh-TW' => 'zh_TW', 'th' => 'th_TH', 'vi' => 'vi_VN'];

    public const PATHS = ['home' => '', 'ranking.idol' => 'ranking/idol', 'ranking.group' => 'ranking/group'];
    public const DETAIL_PATHS = ['idol.show' => 'idol', 'group.show' => 'group'];
    public const SLUG_PATTERN = '[a-z0-9][a-z0-9-]*';

    public static function mainMenu(): array
    {
        $links = [
            'idol' => ['url' => self::url('ranking.idol'), 'label' => __('ui.idol')],
            'group' => ['url' => self::url('ranking.group'), 'label' => __('ui.group')],
            'fan-posts' => ['url' => route('fan-posts.index'), 'label' => __('ui.nav_community')],
            'fan-garden' => ['url' => route('fan-garden.index'), 'label' => __('fan_garden.page_title')],
        ];

        if (config('features.quizzes')) {
            $links['quizzes'] = ['url' => route('quizzes.index'), 'label' => __('quiz.nav_label')];
        }

        $links['get-hearts'] = ['url' => route('get-hearts'), 'label' => __('ui.get_hearts')];

        return $links;
    }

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
        if (!config('locales.prefixed_public_urls') || !self::supports($name ?? '')) {
            return null;
        }

        $prefix = $request->routeIs('localized.*') ? $request->segment(1) : '';

        return array_search($prefix, self::PREFIXES, true) ?: self::DEFAULT_LOCALE;
    }

    public static function url(string $name, array $query = [], ?string $locale = null, bool $absolute = true): string
    {
        $route = config('locales.prefixed_public_urls') && self::supports($name)
            ? self::routeName($name, $locale ?? app()->getLocale())
            : $name;

        $url = route($route, $query, $absolute);

        return $name === 'home' && $route === 'home' && $query === [] ? rtrim($url, '/').'/' : $url;
    }

    public static function alternateUrls(string $name, array $query = [], ?array $eligibleLocales = null): array
    {
        if (!config('locales.prefixed_public_urls') || !self::supports($name)
            || (isset(self::DETAIL_PATHS[$name]) && count($eligibleLocales ?? []) < 2)) {
            return [];
        }

        $urls = [];
        foreach (array_keys(array_intersect_key(config('locales.public'), self::PREFIXES)) as $locale) {
            if ($eligibleLocales === null || in_array($locale, $eligibleLocales, true)) {
                $urls[$locale] = self::url($name, $query, $locale);
            }
        }
        if (isset($urls[self::DEFAULT_LOCALE])) {
            $urls['x-default'] = $urls[self::DEFAULT_LOCALE];
        }

        return $urls;
    }

    public static function switchUrl(string $uri, string $locale): ?string
    {
        if (!config('locales.prefixed_public_urls')) {
            return null;
        }

        $path = trim(parse_url($uri, PHP_URL_PATH) ?? '', '/');
        $prefix = explode('/', $path, 2)[0];
        if ($prefix !== '' && ($prefix === 'ko' || in_array($prefix, self::PREFIXES, true))) {
            $path = substr($path, strlen($prefix) + 1);
        }

        $name = array_search($path, self::PATHS, true);
        $routeParameters = [];
        if ($name === false) {
            [$segment, $slug] = array_pad(explode('/', $path, 2), 2, '');
            $name = array_search($segment, self::DETAIL_PATHS, true);
            if ($name === false || !preg_match('/\A'.self::SLUG_PATTERN.'\z/', $slug)) {
                return null;
            }
            $routeParameters['slug'] = $slug;
        }

        parse_str(parse_url($uri, PHP_URL_QUERY) ?? '', $query);
        $keys = match ($name) {
            'home' => ['sort', 'ref'],
            'idol.show', 'group.show' => ['sort', 'page'],
            default => ['gender', 'month'],
        };
        $parameters = array_intersect_key(array_filter($query, 'is_string'), array_flip($keys));

        return self::url($name, $routeParameters + $parameters, $locale);
    }

    private static function supports(string $name): bool
    {
        return isset(self::PATHS[$name]) || isset(self::DETAIL_PATHS[$name]);
    }
}
