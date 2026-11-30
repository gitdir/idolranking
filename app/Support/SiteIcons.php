<?php

namespace App\Support;

final class SiteIcons
{
    public const FORMATS = [
        'favicon' => ['label' => '사이트 파비콘', 'size' => 48, 'kb' => 1024],
        'apple_touch_icon' => ['label' => 'Apple 터치 아이콘', 'size' => 180, 'kb' => 2048],
        'pwa_icon_192' => ['label' => 'Android/PWA 아이콘', 'size' => 192, 'kb' => 2048, 'purpose' => 'any'],
        'pwa_icon_512' => ['label' => 'Android/PWA 고해상도 아이콘', 'size' => 512, 'kb' => 2048, 'purpose' => 'any'],
        'pwa_maskable_icon' => ['label' => '마스커블 아이콘 (선택)', 'size' => 512, 'kb' => 2048, 'purpose' => 'maskable'],
    ];

    public static function url(string $path): string
    {
        return asset($path, app()->isProduction() ? true : null);
    }

    public static function manifestIcons(array $settings): array
    {
        $icons = [];
        foreach (self::FORMATS as $field => $format) {
            $path = $settings[$field.'_path'] ?? null;
            if ($path && isset($format['purpose'])) {
                $size = $format['size'];
                $icons[] = [
                    'src' => self::url($path),
                    'sizes' => "{$size}x{$size}",
                    'type' => 'image/png',
                    'purpose' => $format['purpose'],
                ];
            }
        }

        return $icons;
    }
}
