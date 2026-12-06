<?php

namespace App\Support;

final class ShortProfileText
{
    public static function trim(string $value): string
    {
        return preg_replace('/\A\p{White_Space}+|\p{White_Space}+\z/u', '', $value) ?? trim($value);
    }

    public static function nullable(?string $value): ?string
    {
        if ($value === null) return null;

        $value = self::trim($value);

        return $value === '' ? null : $value;
    }
}
