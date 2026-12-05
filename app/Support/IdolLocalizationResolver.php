<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class IdolLocalizationResolver
{
    /**
     * Resolve a list of idol/group rows in one query, keyed by the entity's internal idx.
     * Rows include legacy profile values used when no localized field is available.
     */
    public function resolveMany(iterable $idols, ?string $locale = null, ?Collection $localizations = null): array
    {
        $locale = array_key_exists($locale ?? app()->getLocale(), config('locales.public', []))
            ? ($locale ?? app()->getLocale())
            : 'en';
        $fallbacks = [];
        foreach ($idols as $idol) {
            $row = (array) $idol;
            if (!isset($row['idx'])) {
                continue;
            }
            $fallbacks[(int) $row['idx']] = [
                'name' => $row['name'] ?? null,
                'english_name' => $row['english_name'] ?? null,
                'content' => $row['content'] ?? null,
                'agency' => $row['agency'] ?? null,
                'position' => $row['position'] ?? null,
                'genre' => $row['genre'] ?? null,
                'leader' => $row['leader'] ?? null,
            ];
        }

        if ($fallbacks === []) {
            return [];
        }

        $localizations ??= $this->profiles(array_keys($fallbacks), array_unique([$locale, 'en']));

        $resolved = [];
        foreach ($fallbacks as $idx => $fallback) {
            $current = $localizations->get($idx)?->get($locale);
            $english = $localizations->get($idx)?->get('en');
            $resolved[$idx] = [
                'name' => ($locale === 'ko'
                    ? $this->firstNonEmpty($current->localized_name ?? null, $fallback['name'], $fallback['english_name'])
                    : $this->firstNonEmpty($fallback['english_name'], $fallback['name'])) ?? '—',
                'description' => $this->firstNonEmpty(
                    $current->description ?? null,
                    $locale === 'ko' && $this->isKoreanOriginal($fallback['content']) ? $fallback['content'] : null,
                    $english->description ?? null,
                    $fallback['content'],
                ),
                'agency' => $locale === 'ko'
                    ? $this->firstNonEmpty($current->agency ?? null, $fallback['agency'])
                    : $this->firstNonEmpty($english->agency ?? null, AgencyName::english($fallback['agency']), $fallback['agency']),
                'position' => $this->firstNonEmpty($current->position ?? null, $english->position ?? null, $fallback['position']),
                'genre' => $this->firstNonEmpty($current->genre ?? null, $english->genre ?? null, $fallback['genre']),
                'leader' => $this->firstNonEmpty($current->leader ?? null, $english->leader ?? null, $fallback['leader']),
            ];
        }

        return $resolved;
    }

    public function publicNameExpression(string $alias): string
    {
        $english = "NULLIF(TRIM($alias.english_name), '')";
        $original = "NULLIF(TRIM($alias.name), '')";
        if (app()->getLocale() !== 'ko') {
            return "COALESCE($english, $original)";
        }

        return "COALESCE((SELECT NULLIF(TRIM(public_ko_name.localized_name), '') FROM idol_localizations AS public_ko_name"
            ." WHERE public_ko_name.idol_idx = $alias.idx AND public_ko_name.language_code = 'ko'), $original, $english)";
    }

    public function profiles(array $idolIds, ?array $locales = null): Collection
    {
        return DB::table('idol_localizations')->whereIn('idol_idx', $idolIds)
            ->whereIn('language_code', $locales ?? array_keys(config('locales.public')))
            ->orderBy('idol_idx')->orderBy('language_code')
            ->get(['idol_idx', 'language_code', 'localized_name', 'description', 'agency', 'position', 'genre', 'leader'])
            ->groupBy('idol_idx')->map(fn (Collection $rows) => $rows->keyBy('language_code'));
    }

    public function indexableLocales(object $idol, ?Collection $profiles): array
    {
        $supported = array_keys(config('locales.public'));
        $profiles = ($profiles ?? collect())->only($supported);
        $base = $this->normalizedContent($idol->content ?? null);
        $english = $this->normalizedContent($profiles->get('en')?->description);
        $matchesBase = $profiles->filter(fn (object $profile) => $base !== ''
            && $this->normalizedContent($profile->description) === $base);
        $source = match (true) {
            $this->isKoreanOriginal($base) => 'ko',
            $matchesBase->count() === 1 => $matchesBase->keys()->first(),
            $matchesBase->has('en') => 'en',
            default => null,
        };

        $eligible = [];
        foreach ($supported as $locale) {
            $profile = $profiles->get($locale);
            $description = $this->normalizedContent($profile?->description);
            if (trim((string) $profile?->description) === '' && $locale === $source) {
                $description = $base;
            }
            if (preg_match_all('/\p{L}/u', $description) < 8
                || in_array($description, ['comingsoon', 'nodescription', 'notavailable', 'tobedetermined'], true)
                || in_array($description, array_map($this->normalizedContent(...), [
                    $idol->name ?? null, $idol->english_name ?? null, $profile?->localized_name,
                ]), true)
                || ($locale !== $source && $description === $base)
                || ($locale !== $source && $locale !== 'en' && $description === $english)) {
                continue;
            }
            $eligible[] = $locale;
        }

        return $eligible;
    }

    private function normalizedContent(?string $value): string
    {
        $text = html_entity_decode(strip_tags($value ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($text)) ?? '';
    }

    private function isKoreanOriginal(?string $text): bool
    {
        $text = $this->normalizedContent($text);
        $hangul = preg_match_all('/\p{Hangul}/u', $text);

        return $hangul >= 4 && $hangul * 2 >= preg_match_all('/\p{L}/u', $text);
    }

    public function addPublicNameSearch(Builder $query, string $keyword): void
    {
        $keyword = mb_strtolower(IdolDuplicateMatcher::trimName($keyword));
        if ($keyword === '') {
            $query->whereRaw('1 = 0');

            return;
        }

        $predicate = static fn (string $comparison): string => "(
            LOWER(i.name) {$comparison}
            OR LOWER(i.english_name) {$comparison}
            OR EXISTS (SELECT 1 FROM idol_localizations AS il
                WHERE il.idol_idx = i.idx AND LOWER(il.localized_name) {$comparison})
            OR EXISTS (SELECT 1 FROM idol_name_aliases AS ina
                WHERE ina.idol_idx = i.idx AND LOWER(ina.alias_name) {$comparison})
        )";
        $like = '%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $query->whereRaw($predicate("LIKE ? ESCAPE '!'"), array_fill(0, 4, $like))
            ->orderByRaw('CASE WHEN '.$predicate('= ?').' THEN 0 ELSE 1 END', array_fill(0, 4, $keyword));
    }

    private function firstNonEmpty(?string ...$values): ?string
    {
        foreach ($values as $value) {
            if ($value !== null && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }
}
