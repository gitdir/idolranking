<?php

namespace App\Support;

use Imagick;
use Illuminate\Validation\ValidationException;

final class FanGardenWebp
{
    private const MAX_PIXELS = 16_777_216;
    private const MAX_ANIMATION_PIXELS = 33_554_432;
    private const MAX_BYTES = 33_554_432;

    /** @return array{string, int, int} */
    public static function prepare(string $source): array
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
            if ($type === IMAGETYPE_WEBP) {
                return [$bytes, $width, $height];
            }

            $iterations = $image->getImageIterations();
            $frames = $type === IMAGETYPE_GIF ? $image->coalesceImages() : $image;
            $result = $count > 1
                ? self::animation($frames, $width, $height, $iterations)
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

    private static function animation(Imagick $frames, int $width, int $height, int $iterations): string
    {
        if ($iterations > 65535) {
            self::invalid();
        }
        // 인코더의 프레임 병합과 지연 시간 보정을 피하기 위해 각 프레임을 따로 기록한다.
        $dimensions = self::uint24($width - 1).self::uint24($height - 1);
        $chunks = self::chunk('VP8X', "\x12\0\0\0".$dimensions)
            .self::chunk('ANIM', "\0\0\0\0".pack('v', $iterations));
        foreach ($frames as $frame) {
            $delay = (int) round($frame->getImageDelay() * 1000 / max(1, $frame->getImageTicksPerSecond()));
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
            $header = str_repeat("\0", 6).$dimensions.self::uint24($delay)."\x02";
            $chunks .= self::chunk('ANMF', $header.substr($encoded, $offset, 8 + $length + ($length % 2)));
            if (strlen($chunks) + 12 > self::MAX_BYTES) {
                self::invalid();
            }
        }

        return 'RIFF'.pack('V', strlen($chunks) + 4).'WEBP'.$chunks;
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
}
