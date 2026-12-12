<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Normalizer;

class AllowedNickname implements ValidationRule
{
    private ?array $restrictedRules = null;
    private ?array $registeredNames = null;

    public function __construct(
        private readonly ?string $unchangedNickname = null,
        private readonly bool $allowRegisteredName = false,
    )
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || !in_array(config('database.default'), \PDO::getAvailableDrivers(), true)) {
            return;
        }

        $nickname = mb_strtolower(trim($value));
        $this->restrictedRules ??= Schema::hasTable('restricted_nicknames')
            ? DB::table('restricted_nicknames')->where('is_enabled', 1)->get(['word', 'match_type'])->all()
            : [];
        foreach ($this->restrictedRules as $rule) {
            $word = mb_strtolower(trim($rule->word));
            if ($word !== '' && ($rule->match_type === 'contains' ? str_contains($nickname, $word) : $nickname === $word)) {
                $fail('This nickname is not available.');
                return;
            }
        }

        if ($this->allowRegisteredName || $value === $this->unchangedNickname) {
            return;
        }
        $normalized = self::normalizeName($value);
        if ($normalized === null || $normalized === '') {
            return;
        }
        $this->registeredNames ??= $this->registeredNames();
        if (isset($this->registeredNames[$normalized])) {
            $fail('messages.nickname_registered_name')->translate();
        }
    }

    private function registeredNames(): array
    {
        if (!Schema::hasColumns('idols', ['name', 'english_name'])) {
            return [];
        }

        $registered = [];
        foreach (DB::table('idols')->select('name', 'english_name')->cursor() as $row) {
            foreach ([$row->name, $row->english_name] as $value) {
                $this->addRegisteredName($registered, $value);
            }
        }
        foreach (['idol_localizations' => 'localized_name', 'idol_name_aliases' => 'alias_name'] as $table => $column) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach (DB::table($table)->whereNotNull($column)->select($column)->cursor() as $row) {
                $this->addRegisteredName($registered, $row->{$column});
            }
        }
        return $registered;
    }

    private function addRegisteredName(array &$registered, ?string $value): void
    {
        $name = $value === null ? null : self::normalizeName($value);
        if ($name !== null && $name !== '') {
            $registered[$name] = true;
        }
    }

    private static function normalizeName(string $name): ?string
    {
        $normalized = Normalizer::normalize($name, Normalizer::FORM_KC);
        if ($normalized === false) {
            return null;
        }

        $folded = mb_convert_case(mb_trim($normalized, encoding: 'UTF-8'), MB_CASE_FOLD, 'UTF-8');
        $normalized = Normalizer::normalize($folded, Normalizer::FORM_KC);

        return $normalized === false ? null : $normalized;
    }
}
