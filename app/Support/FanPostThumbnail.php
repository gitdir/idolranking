<?php

namespace App\Support;

use GdImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

final class FanPostThumbnail
{
    private const SIZE = 640;
    private const QUALITY = 85;

    public static function url(?string $originalPath): string
    {
        $thumbnail = self::path($originalPath);

        return $thumbnail && Storage::disk('public')->exists($thumbnail)
            ? asset('storage/'.$thumbnail)
            : ManagedImageStorage::publicUrl($originalPath);
    }

    public static function path(?string $originalPath): ?string
    {
        if (! is_string($originalPath) || ! str_starts_with($originalPath, 'storage/fan-posts/')
            || str_contains($originalPath, '..')) return null;

        $hash = hash('sha256', substr($originalPath, strlen('storage/')));

        return 'fan-posts/variants/'.substr($hash, 0, 2).'/'.$hash.'.webp';
    }

    /** A missing or unsupported thumbnail must never prevent publishing the original. */
    public static function generate(?string $originalPath): bool
    {
        $thumbnail = self::path($originalPath);
        if ($thumbnail === null) return false;

        $disk = Storage::disk('public');
        if ($disk->exists($thumbnail)) return true;
        $sourcePath = substr($originalPath, strlen('storage/'));
        if (! $disk->exists($sourcePath) || ! function_exists('imagewebp')) return false;

        $source = null;
        $oriented = null;
        $target = null;
        $temporary = null;
        try {
            $sourceFile = $disk->path($sourcePath);
            $info = getimagesize($sourceFile);
            if ($info === false || min($info[0], $info[1]) < self::SIZE
                || $info[0] * $info[1] > 40000000) return false;
            // Crop before orientation so a full-size rotation buffer is never needed.
            $limit = self::memoryLimitBytes();
            if ($limit !== null && memory_get_usage(true) + $info[0] * $info[1] * 4 + 16000000 > $limit) return false;
            if ($info['mime'] === 'image/webp' && self::isAnimatedWebp($sourceFile)) return false;

            // GIFs may be animated. Keep the original rather than silently freezing a frame.
            $source = match ($info['mime']) {
                'image/jpeg' => imagecreatefromjpeg($sourceFile),
                'image/png' => imagecreatefrompng($sourceFile),
                'image/webp' => imagecreatefromwebp($sourceFile),
                default => false,
            };
            if (! $source instanceof GdImage) return false;

            $width = imagesx($source);
            $height = imagesy($source);
            $side = min($width, $height);
            $target = imagecreatetruecolor(self::SIZE, self::SIZE);
            imagealphablending($target, false);
            imagesavealpha($target, true);
            imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
            if (! imagecopyresampled($target, $source, 0, 0,
                intdiv($width - $side, 2), intdiv($height - $side, 2),
                self::SIZE, self::SIZE, $side, $side)) return false;
            $oriented = $info['mime'] === 'image/jpeg' ? self::orient($target, $sourceFile) : $target;
            if (! $oriented instanceof GdImage) return false;

            $disk->makeDirectory(dirname($thumbnail));
            $temporary = $thumbnail.'.'.bin2hex(random_bytes(8)).'.tmp';
            if (! imagewebp($oriented, $disk->path($temporary), self::QUALITY)
                || ! $disk->move($temporary, $thumbnail)) return false;
            $temporary = null;
            return true;
        } catch (\Throwable $exception) {
            Log::warning('Fan Post thumbnail generation failed.', [
                'image_path' => $originalPath, 'error' => $exception->getMessage(),
            ]);
            return false;
        } finally {
            if ($temporary !== null) $disk->delete($temporary);
            if ($target instanceof GdImage) imagedestroy($target);
            if ($oriented instanceof GdImage && $oriented !== $target) imagedestroy($oriented);
            if ($source instanceof GdImage) imagedestroy($source);
        }
    }

    private static function orient(GdImage $image, string $file): GdImage
    {
        $orientation = self::exifOrientation($file);
        if (in_array($orientation, [2, 4, 5, 7], true)) imageflip($image, IMG_FLIP_HORIZONTAL);
        $degrees = match ($orientation) {
            3, 4 => 180,
            5, 8 => 90,
            6, 7 => 270,
            default => 0,
        };
        if ($degrees === 0) return $image;

        $rotated = imagerotate($image, $degrees, imagecolorallocatealpha($image, 0, 0, 0, 127));
        if (! $rotated instanceof GdImage) return $image;
        imagealphablending($rotated, false);
        imagesavealpha($rotated, true);

        return $rotated;
    }

    private static function memoryLimitBytes(): ?int
    {
        $value = trim((string) ini_get('memory_limit'));
        if ($value === '-1') return null;
        if (! preg_match('/^(\d+)([KMG]?)$/i', $value, $parts)) return null;

        return (int) $parts[1] * match (strtoupper($parts[2])) {
            'G' => 1024 ** 3,
            'M' => 1024 ** 2,
            'K' => 1024,
            default => 1,
        };
    }

    private static function isAnimatedWebp(string $file): bool
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) return false;
        try {
            $header = fread($handle, 12);
            if (strlen($header) !== 12 || substr($header, 0, 4) !== 'RIFF'
                || substr($header, 8, 4) !== 'WEBP') return false;
            while (! feof($handle)) {
                $chunk = fread($handle, 8);
                if (strlen($chunk) !== 8) break;
                $size = unpack('V', substr($chunk, 4, 4))[1];
                if (substr($chunk, 0, 4) === 'ANIM') return true;
                if (substr($chunk, 0, 4) === 'VP8X' && $size >= 1) {
                    return (ord(fread($handle, 1) ?: "\0") & 0x02) !== 0;
                }
                if (fseek($handle, $size + ($size % 2), SEEK_CUR) !== 0) break;
            }
        } finally {
            fclose($handle);
        }
        return false;
    }

    /** Read only the JPEG APP1 EXIF orientation; the exif extension is not required. */
    private static function exifOrientation(string $file): int
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) return 1;
        try {
            if (fread($handle, 2) !== "\xFF\xD8") return 1;
            while (! feof($handle)) {
                if (fread($handle, 1) !== "\xFF") break;
                $marker = ord(fread($handle, 1) ?: "\0");
                if ($marker === 0xDA || $marker === 0xD9) break;
                $lengthBytes = fread($handle, 2);
                if (strlen($lengthBytes) !== 2) break;
                $length = unpack('n', $lengthBytes)[1] - 2;
                if ($length < 0) break;
                if ($marker !== 0xE1) {
                    fseek($handle, $length, SEEK_CUR);
                    continue;
                }
                $data = fread($handle, min($length, 65533));
                if (substr($data, 0, 6) !== "Exif\0\0") continue;
                $tiff = substr($data, 6);
                $little = substr($tiff, 0, 2) === 'II';
                if (! $little && substr($tiff, 0, 2) !== 'MM') continue;
                $short = static fn (int $offset): int => strlen($tiff) >= $offset + 2
                    ? unpack($little ? 'v' : 'n', substr($tiff, $offset, 2))[1] : 0;
                $long = static fn (int $offset): int => strlen($tiff) >= $offset + 4
                    ? unpack($little ? 'V' : 'N', substr($tiff, $offset, 4))[1] : 0;
                if ($short(2) !== 42) continue;
                $ifd = $long(4);
                if ($ifd < 8 || $ifd + 2 > strlen($tiff)) continue;
                $count = min($short($ifd), 100);
                for ($i = 0; $i < $count; $i++) {
                    $entry = $ifd + 2 + $i * 12;
                    if ($entry + 12 > strlen($tiff)) break;
                    if ($short($entry) === 0x0112 && $short($entry + 2) === 3
                        && $long($entry + 4) === 1) {
                        $value = $short($entry + 8);
                        return $value >= 1 && $value <= 8 ? $value : 1;
                    }
                }
            }
        } finally {
            fclose($handle);
        }
        return 1;
    }
}
