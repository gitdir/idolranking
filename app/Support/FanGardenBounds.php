<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

final class FanGardenBounds
{
    // 기존 고정 자산의 측정 경계를 유지해 교체 후에도 편집 히트박스를 보존한다.
    private const FIXED_BOUNDS = [
        'images/fan-garden/cherry-blossom.webp' => [180, 147, 26.75, 8, 156, 143],
        'images/fan-garden/rose.webp' => [180, 147, 25.75, 16, 138, 146.5],
        'images/fan-garden/hydrangea.webp' => [180, 147, 33.5, 19, 136, 146],
        'images/fan-garden/sunflower.webp' => [180, 147, 27, 3, 153, 147],
        'images/fan-garden/default-pot.webp' => [68, 57, 0, 0, 68, 57],
    ];

    public static function image(?string $path, float $width, float $height, bool $bottom = false): array
    {
        if (!$path) {
            return [0, 0, $width, $height];
        }

        $boundsPath = str_starts_with($path, 'fan-garden/flowers/legacy/')
            ? 'images/fan-garden/'.basename($path) : $path;
        $source = self::FIXED_BOUNDS[$boundsPath] ?? self::localImage($path);
        if (!$source) {
            return [0, 0, $width, $height];
        }
        [$w, $h, $left, $top, $right, $end] = $source;
        $scale = min($width / $w, $height / $h);
        $x = ($width - $w * $scale) / 2;
        $y = ($height - $h * $scale) / ($bottom ? 1 : 2);

        return [$x + $left * $scale, $y + $top * $scale, $x + $right * $scale, $y + $end * $scale];
    }

    public static function hitbox(array $item, int $angle, bool $flip): array
    {
        [$left, $top, $right, $bottom] = $item['visible_bounds'];
        $width = $item['width'];
        $height = $item['height'];
        if ($flip) {
            [$left, $right] = [$width - $right, $width - $left];
        }

        return match ($angle) {
            90 => [$height - $bottom, $left, $height - $top, $right],
            180 => [$width - $right, $height - $bottom, $width - $left, $height - $top],
            270 => [$top, $width - $right, $bottom, $width - $left],
            default => [$left, $top, $right, $bottom],
        };
    }

    private static function localImage(string $path): ?array
    {
        $file = str_starts_with($path, 'fan-garden/') ? Storage::disk('public')->path($path) : public_path($path);
        if (!is_file($file)) {
            return null;
        }

        $key = 'fan-garden:alpha:'.hash('sha256', $file.'|'.filemtime($file).'|'.filesize($file));

        return Cache::remember($key, now()->addDays(30), static function () use ($file): array {
            $info = @getimagesize($file);
            if (!$info || !$info[0] || !$info[1]) {
                return [];
            }
            [$w, $h, $type] = $info;
            $full = [$w, $h, 0, 0, $w, $h];
            if (!function_exists('imagecreatefromwebp') || $type !== IMAGETYPE_WEBP || $w * $h > 16_777_216) {
                return $full;
            }
            // Animated WebP uses the full canvas so every frame stays inside the hitbox.
            $header = @file_get_contents($file, false, null, 0, 21);
            if (is_string($header) && strlen($header) === 21 && substr($header, 12, 4) === 'VP8X' && (ord($header[20]) & 0x02)) {
                return $full;
            }
            $image = @imagecreatefromwebp($file);
            if (!$image) {
                return $full;
            }
            if (!imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }
            $left = $w;
            $top = $h;
            $right = $bottom = 0;
            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    if ((imagecolorat($image, $x, $y) >> 24 & 127) === 127) {
                        continue;
                    }
                    $left = min($left, $x);
                    $top = min($top, $y);
                    $right = max($right, $x + 1);
                    $bottom = $y + 1;
                }
            }

            return $right > 0 ? [$w, $h, $left, $top, $right, $bottom] : $full;
        });
    }
}
