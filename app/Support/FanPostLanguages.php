<?php

namespace App\Support;

final class FanPostLanguages
{
    public static function forMemberCountry(?string $countryCode): ?string
    {
        $country = strtoupper(trim((string) $countryCode));
        $mapped = [
            'KR' => 'ko', 'US' => 'en', 'JP' => 'ja', 'TH' => 'th', 'VN' => 'vi',
            'ID' => 'id', 'BR' => 'pt-BR', 'CN' => 'zh-CN', 'TW' => 'zh-TW',
            'ES' => 'es',
        ][$country] ?? null;

        return $mapped !== null && isset(config('locales.public')[$mapped]) ? $mapped : null;
    }

    public static function all(): array
    {
        return [
            'ar' => 'العربية', 'de' => 'Deutsch', 'en' => 'English', 'es' => 'Español', 'fr' => 'Français',
            'hi' => 'हिन्दी', 'id' => 'Bahasa Indonesia', 'it' => 'Italiano', 'ja' => '日本語', 'ko' => '한국어',
            'ms' => 'Bahasa Melayu', 'nl' => 'Nederlands', 'pt' => 'Português', 'pt-BR' => 'Português (Brasil)',
            'ru' => 'Русский', 'th' => 'ไทย', 'tr' => 'Türkçe', 'vi' => 'Tiếng Việt', 'zh' => '中文', 'zh-CN' => '简体中文', 'zh-TW' => '繁體中文',
        ];
    }

    public static function canonicalCode(?string $languageCode): ?string
    {
        if ($languageCode === null) {
            return null;
        }

        $code = strtolower(trim($languageCode));
        $code = match ($code) {
            'zh-hans' => 'zh-cn',
            'zh-hant' => 'zh-tw',
            default => $code,
        };
        $supported = array_change_key_case(self::all(), CASE_LOWER);
        if (!array_key_exists($code, $supported)) {
            return null;
        }

        return match ($code) {
            'pt-br' => 'pt-BR',
            'zh-cn' => 'zh-CN',
            'zh-tw' => 'zh-TW',
            default => $code,
        };
    }

    public static function isValid(?string $languageCode): bool
    {
        return self::canonicalCode($languageCode) !== null;
    }

    public static function matchesUiLocale(?string $languageCode, string $locale): bool
    {
        $source = self::canonicalCode($languageCode);
        $target = self::canonicalCode($locale);
        if ($source === null || $target === null) return false;

        if ($source === 'zh' && $target === 'zh-CN') return true;

        return LanguageDetector::storageCode($source) === LanguageDetector::storageCode($target);
    }
}
