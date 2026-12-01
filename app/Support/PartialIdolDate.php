<?php

namespace App\Support;

use Closure;

final class PartialIdolDate
{
    public const MONTH_NAMES = [
        1 => 'january jan enero ene janeiro januari',
        2 => 'february feb febrero fevereiro fev februari',
        3 => 'march mar marzo março maret',
        4 => 'april apr abril abr',
        5 => 'may mayo maio mei',
        6 => 'june jun junio junho juni',
        7 => 'july jul julio julho juli',
        8 => 'august aug agosto ago agustus agu',
        9 => 'september sep sept septiembre setiembre setembro set',
        10 => 'october oct octubre outubro out oktober okt',
        11 => 'november nov noviembre novembro',
        12 => 'december dec diciembre dic dezembro dez desember des',
    ];

    public static function normalize(string $input): ?string
    {
        $input = \Normalizer::normalize($input, \Normalizer::FORM_KC) ?: $input;
        $input = mb_strtolower(IdolDuplicateMatcher::trimName($input));
        $input = preg_replace('/\A([0-9]{4}(?:\s*\.\s*[0-9]{1,2}){1,2})\s*\.\z/u', '$1', $input);
        $month = $day = null;

        if (preg_match('/\A([0-9]{4})(?:\s*([-\/.])\s*([0-9]{1,2})(?:\s*\2\s*([0-9]{1,2}))?)?\z/u', $input, $parts)) {
            $year = $parts[1];
            $month = $parts[3] ?? null;
            $day = $parts[4] ?? null;
        } elseif (preg_match('/\A([0-9]{4})\s*[年년](?:\s*([0-9]{1,2})\s*[月월](?:\s*([0-9]{1,2})\s*[日일])?)?\z/u', $input, $parts)) {
            [, $year] = $parts;
            $month = $parts[2] ?? null;
            $day = $parts[3] ?? null;
        } elseif (preg_match('/\A(\p{L}+)\.?\s+([0-9]{1,2}),?\s+([0-9]{4})\z/u', $input, $parts)) {
            [, $name, $day, $year] = $parts;
        } elseif (preg_match('/\A(?:([0-9]{1,2})\s+(?:de\s+)?)?(\p{L}+)\.?\s+(?:de\s+)?([0-9]{4})\z/u', $input, $parts)) {
            [, $day, $name, $year] = $parts;
            $day = $day === '' ? null : $day;
        } else {
            return null;
        }

        if (isset($name)) {
            foreach (self::MONTH_NAMES as $number => $names) {
                if (in_array($name, explode(' ', $names), true)) {
                    $month = $number;
                    break;
                }
            }
            if ($month === null) {
                return null;
            }
        }

        if (!checkdate((int) ($month ?? 1), (int) ($day ?? 1), (int) $year)) {
            return null;
        }

        return $year.($month === null ? '' : sprintf('-%02d', $month)).($day === null ? '' : sprintf('-%02d', $day));
    }

    public static function rules(): array
    {
        return ['nullable', static function (string $attribute, mixed $value, Closure $fail): void {
            $normalized = is_string($value) ? self::normalize($value) : null;
            if ($normalized === null) {
                $fail(__('ui.partial_idol_date_invalid'));
            } elseif (strcmp($normalized, BusinessTime::today()) > 0) {
                $fail(__('ui.partial_idol_date_future'));
            }
        }];
    }
}
