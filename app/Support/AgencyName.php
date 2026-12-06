<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class AgencyName
{
    // Verified spellings used by existing profiles. Keep the Korean source unchanged.
    private const ENGLISH = [
        '더뮤즈엔터테인먼트' => 'The Muse Entertainment',
        '빌리프랩' => 'BELIFT LAB',
        '스타쉽엔터테인먼트' => 'Starship Entertainment',
        'SM엔터테인먼트' => 'SM Entertainment',
        'YG엔터테인먼트' => 'YG Entertainment',
        '큐브엔터테인먼트' => 'Cube Entertainment',
        'JYP엔터테인먼트' => 'JYP Entertainment',
        '어센드엔터테인먼트' => 'Ascend Entertainment',
        '빅히트 뮤직' => 'BIGHIT MUSIC',
        '플레디스 엔터테인먼트' => 'PLEDIS ENTERTAINMENT',
        'KOZ 엔터테인먼트' => 'KOZ ENTERTAINMENT',
        'KQ 엔터테인먼트' => 'KQ Entertainment',
        'YMC엔터테인먼트/스윙엔터테인먼트' => 'YMC Entertainment / Swing Entertainment',
        '웨이크원' => 'WAKEONE',
        'F&F엔터테인먼트' => 'F&F Entertainment',
        '쏘스뮤직' => 'SOURCE MUSIC',
        '스윙엔터테인먼트' => 'Swing Entertainment',
        'DSP미디어' => 'DSP Media',
        'A2O엔터테인먼트' => 'A2O Entertainment',
        '오프더레코드엔터테인먼트, 스윙엔터테인먼트' => 'Off the Record Entertainment, Swing Entertainment',
        'S2엔터테인먼트' => 'S2 Entertainment',
        'YY엔터테인먼트' => 'YY Entertainment',
        'YNB엔터테인먼트' => 'YNB Entertainment',
    ];

    public static function english(?string $original, ?string $reviewedEnglish = null): ?string
    {
        $original = ShortProfileText::trim((string) $original);
        if ($original === '') {
            return null;
        }
        if (isset(self::ENGLISH[$original])) {
            return self::ENGLISH[$original];
        }
        if (preg_match('/^[\p{Latin}\p{N}\p{P}\p{Zs}&]+$/u', $original)) {
            return $original;
        }

        $reviewedEnglish = ShortProfileText::trim((string) $reviewedEnglish);
        return $reviewedEnglish !== '' && preg_match('/^[\p{Latin}\p{N}\p{P}\p{Zs}&]+$/u', $reviewedEnglish)
            ? $reviewedEnglish : null;
    }

    public static function requiresManualReview(?string $original): bool
    {
        return in_array(ShortProfileText::trim((string) $original), ['빅히트 뮤직[1]', '태용'], true);
    }

    public static function synchronize(int $idolIdx, ?string $original, ?string $reviewedEnglish, bool $sourceChanged): void
    {
        $original = ShortProfileText::trim((string) $original);
        $reviewedEnglish = ShortProfileText::nullable($reviewedEnglish);
        if ($original === '') return;
        $english = self::english($original, $reviewedEnglish);
        if (self::requiresManualReview($original) || ($english === null && !$sourceChanged)) return;
        $existing = DB::table('idol_localizations')->where('idol_idx', $idolIdx)
            ->orderBy('language_code')->get(['idx', 'language_code', 'agency'])->keyBy('language_code');
        $values = ['ko' => $sourceChanged ? ($original ?: null) : ($existing->get('ko')?->agency ?? ($original ?: null))];
        foreach (array_diff(array_keys(config('locales.public')), ['ko']) as $locale) {
            $values[$locale] = $english;
        }
        foreach ($values as $locale => $value) {
            $row = $existing->get($locale);
            if ($row === null && $value !== null) {
                DB::table('idol_localizations')->insert([
                    'idol_idx' => $idolIdx, 'language_code' => $locale, 'agency' => $value,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } elseif ($row !== null && $row->agency !== $value) {
                DB::table('idol_localizations')->where('idx', $row->idx)
                    ->update(['agency' => $value, 'updated_at' => now()]);
            }
        }
    }
}
