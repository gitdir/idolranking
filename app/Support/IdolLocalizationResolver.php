<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class IdolLocalizationResolver
{
    /**
     * Resolve a list of idol/group rows in one query, keyed by the entity's internal idx.
     * Rows include legacy profile values used when no localized field is available.
     */
    public function resolveMany(iterable $idols, ?string $locale = null): array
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

        $localizations = DB::table('idol_localizations')
            ->whereIn('idol_idx', array_keys($fallbacks))
            ->whereIn('language_code', array_unique([$locale, 'en']))
            ->get(['idol_idx', 'language_code', 'localized_name', 'description', 'agency', 'position', 'genre', 'leader'])
            ->keyBy(fn (object $row): string => $row->idol_idx.':'.$row->language_code);

        $resolved = [];
        foreach ($fallbacks as $idx => $fallback) {
            $current = $localizations->get($idx.':'.$locale);
            $english = $localizations->get($idx.':en');
            $resolved[$idx] = [
                'name' => $this->firstNonEmpty($current->localized_name ?? null, $fallback['english_name'], $fallback['name']) ?? '—',
                'description' => $this->firstNonEmpty($current->description ?? null, $english->description ?? null, $fallback['content']),
                'agency' => $this->firstNonEmpty($current->agency ?? null, $english->agency ?? null, $fallback['agency']),
                'position' => $this->firstNonEmpty($current->position ?? null, $english->position ?? null, $fallback['position']),
                'genre' => $this->firstNonEmpty($current->genre ?? null, $english->genre ?? null, $fallback['genre']),
                'leader' => $this->firstNonEmpty($current->leader ?? null, $english->leader ?? null, $fallback['leader']),
            ];
        }

        return $resolved;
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
