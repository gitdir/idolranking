<?php

namespace App\Support;

use LanguageDetection\Language;

final class LanguageDetector
{
    private ?Language $detector = null;

    /** Return a supported Fan Post language code only when the original text is clear enough. */
    public function detect(?string $content): ?string
    {
        $text = $this->prepare((string) $content);
        $letters = preg_match_all('/\p{L}/u', $text);
        if ($letters === false || $letters < 12) return null;

        $hangul = preg_match_all('/[\x{AC00}-\x{D7A3}]/u', $text);
        $kana = preg_match_all('/[\x{3040}-\x{30FF}]/u', $text);
        $han = preg_match_all('/\p{Han}/u', $text);
        $thai = preg_match_all('/(?=\p{L})\p{Thai}/u', $text);
        if ($hangul >= 12 && $hangul / $letters >= .65) return 'ko';
        if ($kana >= 8 && ($kana + $han) / $letters >= .65) return 'ja';
        if ($han >= 12 && $kana === 0 && $han / $letters >= .65) {
            // Shared Han characters cannot identify a script. Require evidence from one script only.
            $simplified = preg_match('/[这们为发爱体乐国时场过观听说话现团组见欢认让选读写买卖觉谢请电网对会专东车]/u', $text);
            $traditional = preg_match('/[這們為發愛體樂國時場過觀聽說話現團組見歡認讓選讀寫買賣覺謝請電網對會專東車]/u', $text);

            return match (true) {
                $simplified && !$traditional => 'zh-CN',
                $traditional && !$simplified => 'zh-TW',
                default => 'zh',
            };
        }
        if ($thai >= 12 && $thai / $letters >= .65) return 'th';

        // Avoid forcing a single label onto captions with substantial prose in two scripts.
        $scriptLetters = $hangul + $kana + $han + $thai;
        if ($scriptLetters >= 12 && $scriptLetters / $letters >= .25) return null;
        if ($letters < 25 || count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY)) < 4) return null;

        $scores = [];
        foreach (($this->detector ??= new Language())->detect($text)->close() as $code => $score) {
            $code = match ($code) {
                'pt-BR', 'pt-PT' => 'pt',
                'zh-Hans', 'zh-Hant' => 'zh',
                default => $code,
            };
            $scores[$code] = max($scores[$code] ?? 0, $score);
        }
        arsort($scores);
        $code = array_key_first($scores);
        if ($code === null) return null;
        $best = array_values($scores);
        if ($best[0] < .42 || $best[0] - ($best[1] ?? 0) < .04) return null;

        return strlen($code) === 2 && FanPostLanguages::isValid($code) ? $code : null;
    }

    public static function storageCode(?string $selected): ?string
    {
        return match ($selected) {
            'pt-BR' => 'pt',
            default => $selected,
        };
    }

    /** Return only text useful for detection; callers keep the original content untouched. */
    public function prepare(string $content): string
    {
        $text = preg_replace('~<[^>]*>~u', ' ', $content) ?? '';
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('~(?:https?://|www\.)[^\s<]+|(?<![\pL\pN])[\pL\pN.-]+\.[a-z]{2,}(?:/[^\s<]*)?~iu', ' ', $text) ?? '';
        $text = preg_replace('/(?<![\pL\pN_])[#@][\pL\pM\pN_.]+/u', ' ', $text) ?? '';
        $text = preg_replace('/[\x{FE0E}\x{FE0F}]/u', '', $text) ?? '';
        $text = preg_replace('/[^\pL\pM\s]/u', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
