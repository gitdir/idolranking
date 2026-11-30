<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PublicIdentifier
{
    private const SLUG_SUFFIX = 'abcdefghijklmnopqrstuvwxyz0123456789';

    public static function slugBase(?string $englishName, string $type): string
    {
        $ascii = strtolower(Str::ascii(trim((string) $englishName)));
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');

        if ($slug === '') {
            return $type === 'group' ? 'group' : 'idol';
        }

        return ctype_digit(str_replace('-', '', $slug)) ? ($type === 'group' ? 'group-' : 'idol-').$slug : $slug;
    }

    public static function insertIdol(array $values, ?string $groupEnglishName = null): int
    {
        $base = self::slugBase($values['english_name'] ?? null, $values['type']);
        $withGroup = $values['type'] === 'individual' && $groupEnglishName
            ? substr($base.'-'.self::slugBase($groupEnglishName, 'group'), 0, 245) : null;

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $slug = self::candidate($base, $withGroup, $attempt);
            try {
                return DB::table('idols')->insertGetId(['slug' => $slug] + $values);
            } catch (QueryException $exception) {
                if (! self::isCollision($exception, 'uq_idols_slug', 'idols.slug')) throw $exception;
            }
        }

        throw new \RuntimeException('Could not allocate a unique idol slug.');
    }

    public static function insertFanPost(array $values): int
    {
        $generator = new MemberCodeGenerator();
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = $generator->generate();
            if (ctype_digit($code)) continue;
            try {
                return DB::table('fan_posts')->insertGetId(['fan_post_code' => $code] + $values);
            } catch (QueryException $exception) {
                if (! self::isCollision($exception, 'uq_fan_posts_code', 'fan_posts.fan_post_code')) throw $exception;
            }
        }

        throw new \RuntimeException('Could not allocate a unique Fan Post code.');
    }

    public static function backfillIdol(int $idx, ?string $englishName, string $type, ?string $groupEnglishName): void
    {
        $base = self::slugBase($englishName, $type);
        $withGroup = $type === 'individual' && $groupEnglishName
            ? substr($base.'-'.self::slugBase($groupEnglishName, 'group'), 0, 245) : null;

        for ($attempt = 0; $attempt < 20; $attempt++) {
            try {
                DB::table('idols')->where('idx', $idx)->whereNull('slug')
                    ->update(['slug' => self::candidate($base, $withGroup, $attempt)]);
                return;
            } catch (QueryException $exception) {
                if (! self::isCollision($exception, 'uq_idols_slug', 'idols.slug')) throw $exception;
            }
        }

        throw new \RuntimeException('Could not backfill idol slug for '.$idx);
    }

    public static function backfillFanPost(int $idx): void
    {
        $generator = new MemberCodeGenerator();
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = $generator->generate();
            if (ctype_digit($code)) continue;
            try {
                DB::table('fan_posts')->where('idx', $idx)->whereNull('fan_post_code')
                    ->update(['fan_post_code' => $code]);
                return;
            } catch (QueryException $exception) {
                if (! self::isCollision($exception, 'uq_fan_posts_code', 'fan_posts.fan_post_code')) throw $exception;
            }
        }

        throw new \RuntimeException('Could not backfill Fan Post code for '.$idx);
    }

    private static function candidate(string $base, ?string $withGroup, int $attempt): string
    {
        if ($attempt === 0 && $base !== 'idol' && $base !== 'group') return substr($base, 0, 255);
        if ($attempt === 1 && $withGroup !== null) return $withGroup;

        $stem = $withGroup ?? $base;
        $suffix = '';
        for ($index = 0; $index < 6; $index++) {
            $suffix .= self::SLUG_SUFFIX[random_int(0, strlen(self::SLUG_SUFFIX) - 1)];
        }

        return substr($stem, 0, 248).'-'.$suffix;
    }

    private static function isCollision(QueryException $exception, string $index, string $sqliteColumn): bool
    {
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = $exception->errorInfo[2] ?? '';

        return ($driverCode === 1062 && str_contains($message, $index))
            || ($driverCode === 19 && $message === 'UNIQUE constraint failed: '.$sqliteColumn);
    }
}
