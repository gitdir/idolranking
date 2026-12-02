<?php

namespace App\Support;

use Imagick;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FanGardenWebp
{
    public const WIDTH_SETTING = 'fan_garden_product_image_max_width';
    public const DEFAULT_WIDTH = 300;
    public const MAX_WIDTH = 2048;

    private const MAX_PIXELS = 16_777_216;
    private const MAX_ANIMATION_PIXELS = 33_554_432;
    private const MAX_BYTES = 33_554_432;

    public static function maximumWidth(): int
    {
        $width = DB::table('site_settings')->where('setting_key', self::WIDTH_SETTING)->value('setting_value');

        return filter_var($width ?? self::DEFAULT_WIDTH, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => self::MAX_WIDTH],
        ]) ?: self::DEFAULT_WIDTH;
    }

    /** @return array{string, int, int} */
    public static function prepare(string $source, bool $isBackground = false): array
    {
        $info = @getimagesize($source);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            self::invalid();
        }
        [$width, $height, $type] = $info;
        $bytes = file_get_contents($source);
        if ($bytes === false) {
            self::invalid();
        }
        if (!extension_loaded('imagick') || !Imagick::queryFormats('WEBP')) {
            throw ValidationException::withMessages(['image' => '서버 이미지 변환 기능을 사용할 수 없습니다. 관리자에게 문의해 주세요.']);
        }
        if ($type === IMAGETYPE_PNG && ($info['bits'] ?? 0) > Imagick::getQuantumDepth()['quantumDepthLong']) {
            self::unsupportedPrecision();
        }

        $format = match ($type) {
            IMAGETYPE_PNG => 'PNG',
            IMAGETYPE_GIF => 'GIF',
            IMAGETYPE_WEBP => 'WEBP',
        };
        $image = new Imagick;
        $frames = null;
        try {
            // 헤더를 먼저 읽어 압축된 대형 애니메이션의 전체 디코딩을 제한한다.
            if (!$image->pingImageBlob($bytes) || $image->getImageFormat() !== $format) {
                self::invalid();
            }
            $count = $image->getNumberImages();
            if ($count < 1 || $count * $width * $height > self::MAX_ANIMATION_PIXELS
                || ($type === IMAGETYPE_WEBP && !self::webpContainer($bytes))) {
                self::invalid();
            }

            $image->clear();
            if (!$image->readImageBlob($bytes) || $image->getNumberImages() !== $count) {
                self::invalid();
            }
            $image->setFirstIterator();
            $iterations = $image->getImageIterations();
            $animated = $count > 1 || ($type === IMAGETYPE_WEBP && substr($bytes, 12, 4) === 'VP8X'
                && (ord($bytes[20] ?? "\0") & 0x02) !== 0);
            $frames = $animated || $type === IMAGETYPE_GIF ? $image->coalesceImages() : $image;
            [$left, $top, $visibleWidth, $visibleHeight] = self::visibleBounds($frames, $width, $height);

            // 배경은 여백을 그대로 두고, WebP 배경은 기존처럼 원본을 저장한다.
            if ($isBackground && $type === IMAGETYPE_WEBP) {
                return [$bytes, $width, $height];
            }
            if (!$isBackground && ($visibleWidth !== $width || $visibleHeight !== $height)) {
                // 모든 프레임에 같은 사각형을 적용해 재생 중 상대 위치를 유지한다.
                foreach ($frames as $frame) {
                    if (!$frame->setImagePage($width, $height, 0, 0)
                        || !$frame->cropImage($visibleWidth, $visibleHeight, $left, $top)
                        || !$frame->setImagePage($visibleWidth, $visibleHeight, 0, 0)) {
                        self::invalid();
                    }
                }
                [$width, $height] = [$visibleWidth, $visibleHeight];
            }
            $frames->setFirstIterator();
            if ($type === IMAGETYPE_PNG && $frames->getImageDepth() > 8) {
                self::checkWebpPrecision($frames, $width, $height);
            }
            $maximumWidth = $isBackground ? $width : self::maximumWidth();
            if ($width > $maximumWidth) {
                $height = max(1, (int) round($height * $maximumWidth / $width));
                $width = $maximumWidth;
                // 합성된 프레임을 동일한 비율과 캔버스로 줄여 상대 위치를 보존한다.
                foreach ($frames as $frame) {
                    if (!$frame->resizeImage($width, $height, Imagick::FILTER_LANCZOS, 1)
                        || !$frame->setImagePage($width, $height, 0, 0)) {
                        self::invalid();
                    }
                }
                $frames->setFirstIterator();
            }
            $result = $animated
                ? self::animation($frames, $width, $height, $iterations,
                    $type === IMAGETYPE_WEBP ? self::webpAnimationTiming($bytes, $count) : null)
                : self::encode($frames, $width, $height);
            if (strlen($result) > self::MAX_BYTES) {
                self::invalid();
            }
            return [$result, $width, $height];
        } catch (\ImagickException) {
            self::invalid();
        } finally {
            if ($frames !== $image) {
                $frames?->clear();
            }
            $image->clear();
        }
    }

    /** @return array{int, int, int, int} */
    private static function visibleBounds(Imagick $frames, int $width, int $height): array
    {
        $left = $width;
        $top = $height;
        $right = $bottom = -1;
        foreach ($frames as $frame) {
            if ($frame->getImageWidth() !== $width || $frame->getImageHeight() !== $height) {
                self::invalid();
            }
            if (!$frame->getImageAlphaChannel()) {
                return [0, 0, $width, $height];
            }
            for ($y = 0; $y < $height; $y++) {
                for ($x = 0; $x < $width; $x += 8192) {
                    // 색상과 무관하게 실제 알파를 읽고, 반투명 픽셀도 모두 포함한다.
                    $length = min(8192, $width - $x);
                    $alpha = $frame->exportImagePixels($x, $y, $length, 1, 'A', Imagick::PIXEL_FLOAT);
                    if (!is_array($alpha) || count($alpha) !== $length) {
                        self::invalid();
                    }
                    foreach ($alpha as $offset => $value) {
                        if ($value > 0) {
                            $left = min($left, $x + $offset);
                            $right = max($right, $x + $offset);
                            $top = min($top, $y);
                            $bottom = max($bottom, $y);
                        }
                    }
                }
            }
            if ($left === 0 && $top === 0 && $right === $width - 1 && $bottom === $height - 1) {
                return [0, 0, $width, $height];
            }
        }
        if ($right === -1) {
            throw ValidationException::withMessages(['image' => '이미지가 완전히 투명합니다. 보이는 픽셀이 있는 이미지를 선택해 주세요.']);
        }

        return [$left, $top, $right - $left + 1, $bottom - $top + 1];
    }

    private static function encode(Imagick $image, int $width, int $height): string
    {
        if ($image->getImageWidth() !== $width || $image->getImageHeight() !== $height) {
            self::invalid();
        }
        $image->setImageFormat('WEBP');
        $image->setOption('webp:lossless', 'true');
        $image->setOption('webp:method', '2');
        $image->setOption('webp:exact', 'true');
        $result = $image->getImageBlob();
        if (!self::webpContainer($result)) {
            self::invalid();
        }
        return $result;
    }

    private static function checkWebpPrecision(Imagick $image, int $width, int $height): void
    {
        // 16비트 채널을 8비트 WebP로 정확히 표현할 수 없으면 픽셀을 잃기 전에 중단한다.
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x += 2048) {
                $length = min(2048, $width - $x);
                $pixels = $image->exportImagePixels($x, $y, $length, 1, 'RGBA', Imagick::PIXEL_SHORT);
                if (!is_array($pixels) || count($pixels) !== $length * 4) {
                    self::invalid();
                }
                for ($i = 0; $i < count($pixels); $i += 4) {
                    if ($pixels[$i + 3] > 0 && ($pixels[$i] % 257 || $pixels[$i + 1] % 257
                        || $pixels[$i + 2] % 257 || $pixels[$i + 3] % 257)) {
                        self::unsupportedPrecision();
                    }
                }
            }
        }
    }

    private static function animation(Imagick $frames, int $width, int $height, int $iterations, ?array $webpTiming): string
    {
        if ($iterations > 65535) {
            self::invalid();
        }
        // 인코더의 프레임 병합과 지연 시간 보정을 피하기 위해 각 프레임을 따로 기록한다.
        $dimensions = self::uint24($width - 1).self::uint24($height - 1);
        // 원본 색상 프로필이 있으면 애니메이션 캔버스에도 유지한다.
        $profile = $frames->getImageProfiles('icc', true)['icc'] ?? null;
        $chunks = self::chunk('VP8X', chr($profile === null ? 0x12 : 0x32)."\0\0\0".$dimensions)
            .($profile === null ? '' : self::chunk('ICCP', $profile))
            .self::chunk('ANIM', $webpTiming[0] ?? "\0\0\0\0".pack('v', $iterations));
        $index = 0;
        foreach ($frames as $frame) {
            $delay = $webpTiming[1][$index] ?? self::uint24((int) round(
                $frame->getImageDelay() * 1000 / max(1, $frame->getImageTicksPerSecond()),
            ));
            $encoded = self::encode($frame, $width, $height);
            $offset = 12;
            while ($offset + 8 <= strlen($encoded) && substr($encoded, $offset, 4) !== 'VP8L') {
                $size = unpack('V', $encoded, $offset + 4)[1];
                $offset += 8 + $size + ($size % 2);
            }
            if (substr($encoded, $offset, 4) !== 'VP8L') {
                self::invalid();
            }
            $length = unpack('V', $encoded, $offset + 4)[1];
            $header = str_repeat("\0", 6).$dimensions.$delay."\x02";
            $chunks .= self::chunk('ANMF', $header.substr($encoded, $offset, 8 + $length + ($length % 2)));
            if (strlen($chunks) + 12 > self::MAX_BYTES) {
                self::invalid();
            }
            $index++;
        }

        return 'RIFF'.pack('V', strlen($chunks) + 4).'WEBP'.$chunks;
    }

    /** @return array{string, list<string>} */
    private static function webpAnimationTiming(string $bytes, int $count): array
    {
        // 일부 Imagick 디코더는 지연 시간을 10ms 단위로 읽으므로 원본 청크의 값을 사용한다.
        $animation = null;
        $delays = [];
        $length = strlen($bytes);
        for ($offset = 12; $offset + 8 <= $length; $offset += 8 + $size + ($size % 2)) {
            $name = substr($bytes, $offset, 4);
            $size = unpack('V', $bytes, $offset + 4)[1];
            if ($offset + 8 + $size + ($size % 2) > $length) {
                self::invalid();
            }
            if ($name === 'ANIM' && $size === 6) {
                $animation = substr($bytes, $offset + 8, 6);
            } elseif ($name === 'ANMF' && $size >= 16) {
                $delays[] = substr($bytes, $offset + 20, 3);
            }
        }
        if ($animation === null || count($delays) !== $count) {
            self::invalid();
        }

        return [$animation, $delays];
    }

    private static function webpContainer(string $bytes): bool
    {
        return strlen($bytes) >= 20 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP'
            && unpack('V', $bytes, 4)[1] === strlen($bytes) - 8;
    }

    private static function uint24(int $value): string
    {
        return substr(pack('V', $value), 0, 3);
    }

    private static function chunk(string $name, string $payload): string
    {
        return $name.pack('V', strlen($payload)).$payload.(strlen($payload) % 2 ? "\0" : '');
    }

    private static function invalid(): never
    {
        throw ValidationException::withMessages(['image' => '이미지를 읽거나 변환할 수 없습니다. 파일 형식과 이미지 크기를 확인해 주세요.']);
    }

    private static function unsupportedPrecision(): never
    {
        throw ValidationException::withMessages(['image' => '이 PNG의 16비트 색상 또는 투명도를 WebP에 그대로 저장할 수 없습니다. 8비트 PNG를 선택해 주세요.']);
    }
}
