<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class IdolDebutDates
{
    /** @return list<array{country_code: string, debut_date: string}> */
    public static function validate(mixed $input, string $attribute = 'debut_dates'): array
    {
        $validator = Validator::make([$attribute => $input], [
            $attribute => ['nullable', 'array', 'max:249'],
            $attribute.'.*' => ['array:idx,country_code,debut_date'],
            $attribute.'.*.idx' => ['nullable', 'integer', 'min:1'],
            $attribute.'.*.country_code' => ['nullable', 'string', Rule::in(IdolDebutCountries::codes())],
            $attribute.'.*.debut_date' => PartialIdolDate::rules(),
        ], [
            $attribute.'.*.country_code.in' => __('ui.debut_date_country_invalid'),
        ]);

        $validator->after(function ($validator) use ($input, $attribute): void {
            if (!is_array($input)) {
                return;
            }

            foreach ($input as $index => $row) {
                if (!is_array($row)) {
                    continue;
                }

                $countryCode = is_string($row['country_code'] ?? null) ? strtoupper(trim($row['country_code'])) : '';
                $date = is_string($row['debut_date'] ?? null) ? trim($row['debut_date']) : '';
                if ($countryCode === '' && $date === '') {
                    continue;
                }
                if ($countryCode === '') {
                    $validator->errors()->add($attribute.'.'.$index.'.country_code', __('ui.debut_date_country_required'));
                }
                if ($date === '') {
                    $validator->errors()->add($attribute.'.'.$index.'.debut_date', __('ui.debut_date_required'));
                }
            }
        });

        $rows = $validator->validate()[$attribute] ?? [];
        $normalized = [];
        foreach ($rows as $row) {
            $countryCode = strtoupper(trim((string) ($row['country_code'] ?? '')));
            $date = trim((string) ($row['debut_date'] ?? ''));
            if ($countryCode !== '' && $date !== '') {
                $normalized[] = array_filter(['idx' => isset($row['idx']) ? (int) $row['idx'] : null,
                    'country_code' => $countryCode, 'debut_date' => PartialIdolDate::normalize($date)],
                    static fn ($value): bool => $value !== null);
            }
        }

        return $normalized;
    }

    /** @return list<array{country_code: string, debut_date: string}> */
    public static function forIdol(int $idolIdx): array
    {
        return DB::table('idol_debuts')->where('idol_idx', $idolIdx)
            ->orderBy('debut_date')->orderBy('country_code')->orderBy('idx')
            ->get(['idx', 'country_code', 'debut_date'])
            ->map(fn (object $row): array => ['idx' => $row->idx, 'country_code' => $row->country_code, 'debut_date' => $row->debut_date])
            ->all();
    }

    /** @param list<array{country_code: string, debut_date: string}> $rows */
    public static function replaceForIdol(int $idolIdx, array $rows): void
    {
        $current = DB::table('idol_debuts')->where('idol_idx', $idolIdx)->orderBy('idx')->get()->keyBy('idx');
        $kept = [];
        $now = now();
        foreach ($rows as $row) {
            $existing = isset($row['idx']) ? $current->get($row['idx']) : null;
            if (isset($row['idx']) && $existing === null) {
                throw ValidationException::withMessages(['debut_dates' => 'Invalid debut date row.']);
            }
            if ($existing === null) {
                $existing = $current->first(fn (object $candidate): bool => !isset($kept[$candidate->idx])
                    && $candidate->country_code === $row['country_code'] && $candidate->debut_date === $row['debut_date']);
            }
            if ($existing !== null) {
                if (isset($kept[$existing->idx])) throw ValidationException::withMessages(['debut_dates' => 'Duplicate debut date row.']);
                $kept[$existing->idx] = true;
                if ($existing->country_code !== $row['country_code'] || $existing->debut_date !== $row['debut_date']) {
                    DB::table('idol_debuts')->where('idx', $existing->idx)->update([
                        'country_code' => $row['country_code'], 'debut_date' => $row['debut_date'], 'updated_at' => $now,
                    ]);
                }
            } else {
                DB::table('idol_debuts')->insert(['idol_idx' => $idolIdx, 'country_code' => $row['country_code'],
                    'debut_date' => $row['debut_date'], 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        foreach ($current as $existing) {
            if (!isset($kept[$existing->idx])) DB::table('idol_debuts')->where('idx', $existing->idx)->delete();
        }
    }

    /** @param list<array{country_code: string, debut_date: string}> $rows */
    public static function insertForRequest(int $requestIdx, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $now = now();
        DB::table('idol_registration_request_debuts')->insert(array_map(
            static fn (array $row): array => ['country_code' => $row['country_code'], 'debut_date' => $row['debut_date']] + [
                'request_idx' => $requestIdx, 'created_at' => $now, 'updated_at' => $now,
            ],
            $rows
        ));
    }

    public static function copyRequestToIdol(int $requestIdx, int $idolIdx): void
    {
        $rows = DB::table('idol_registration_request_debuts')->where('request_idx', $requestIdx)
            ->orderBy('idx')->get(['country_code', 'debut_date'])
            ->map(fn (object $row): array => ['country_code' => $row->country_code, 'debut_date' => $row->debut_date])
            ->all();

        self::replaceForIdol($idolIdx, $rows);
    }
}
