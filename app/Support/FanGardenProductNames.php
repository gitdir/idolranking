<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class FanGardenProductNames
{
    public static function targetLocales(): array
    {
        return array_diff_key(config('locales.public'), ['ko' => true]);
    }

    public static function validate(Request $request): array
    {
        return $request->validate([
            'translations' => ['sometimes', 'array:'.implode(',', array_keys(self::targetLocales()))],
            'translations.*' => ['nullable', 'string', 'max:200'],
        ])['translations'] ?? [];
    }

    public static function save(int $idx, string $source, array $translations): void
    {
        $now = now('UTC');
        $rows = [];
        foreach (['ko' => $source] + $translations as $locale => $name) {
            $rows[] = ['item_idx' => $idx, 'language_code' => $locale, 'name' => $name ?? '',
                'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('fan_garden_item_translations')->upsert(
            $rows, ['item_idx', 'language_code'], ['name', 'updated_at'],
        );
    }

    public static function forItems(iterable $ids): Collection
    {
        return DB::table('fan_garden_item_translations')->whereIn('item_idx', $ids)
            ->whereIn('language_code', array_keys(config('locales.public')))
            ->orderBy('item_idx')->orderBy('language_code')->get(['item_idx', 'language_code', 'name'])
            ->groupBy('item_idx')->map(fn (Collection $rows) => $rows->pluck('name', 'language_code')->all());
    }

    public static function addLocaleJoins(Builder $query, string $item = 'item'): Builder
    {
        return $query->leftJoin("fan_garden_item_translations as {$item}_local", fn ($join) => $join
            ->on("{$item}_local.item_idx", '=', "$item.idx")->where("{$item}_local.language_code", app()->getLocale()))
            ->leftJoin("fan_garden_item_translations as {$item}_english", fn ($join) => $join
                ->on("{$item}_english.item_idx", '=', "$item.idx")->where("{$item}_english.language_code", 'en'));
    }

    public static function expression(string $item = 'item'): string
    {
        return "COALESCE(NULLIF({$item}_local.name, ''), NULLIF({$item}_english.name, ''), NULLIF($item.product_name, ''))";
    }
}
