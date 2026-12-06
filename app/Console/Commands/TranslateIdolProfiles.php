<?php

namespace App\Console\Commands;

use App\Support\IdolProfileTranslation;
use App\Support\AgencyName;
use App\Support\ShortProfileText;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\DB;

final class TranslateIdolProfiles extends Command
{
    protected $signature = 'idols:translate-profiles
        {--source=ko : Locale of the saved source fields}
        {--target=* : Target locales, defaults to all other public locales}
        {--limit=10 : Maximum active profiles with missing translations}
        {--after=0 : Start after this idol idx}
        {--use-base : Include base fields verified to be in the selected source language}
        {--dry-run : Estimate uncached characters without API calls or writes}
        {--retry-failed : Retry previously failed or interrupted provider attempts}';

    protected $description = 'Fill missing idol and group profile translations sequentially';

    public function handle(IdolProfileTranslation $translator): int
    {
        $supported = array_keys(config('locales.public'));
        $source = $this->option('source');
        $targets = array_values(array_unique($this->option('target') ?: array_diff($supported, [$source])));
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $after = filter_var($this->option('after'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $dry = $this->option('dry-run');
        $retryFailed = $this->option('retry-failed');
        if (!$limit || $after === false || !in_array($source, $supported, true) || !$targets
            || array_diff($targets, $supported) || in_array($source, $targets, true)) {
            $this->error('Choose a supported source, different supported targets, a positive limit and a nonnegative cursor.');

            return self::INVALID;
        }
        $selected = $saved = $failed = $characters = 0;
        $last = $after;
        $estimated = [];
        $failedJobs = [];
        $useBase = $this->option('use-base');
        DB::table('idols')->where('status', 'active')->where('idx', '>', $after)
            ->select(['idx', 'type', 'name', 'english_name', 'content', 'agency', 'position', 'genre', 'leader'])
            ->chunkById(100, function ($idols) use ($translator, $source, $targets, $limit, $dry, $retryFailed, $useBase,
                &$selected, &$saved, &$failed, &$characters, &$last, &$estimated, &$failedJobs) {
                $profiles = DB::table('idol_localizations')->whereIn('idol_idx', $idols->pluck('idx'))
                    ->whereIn('language_code', array_merge($targets, [$source]))->orderBy('idx')->get()->groupBy('idol_idx');
                foreach ($idols as $idol) {
                    $rows = $profiles->get($idol->idx, collect())->keyBy('language_code');
                    $original = $rows->get($source);
                    $jobs = [];
                    foreach (IdolProfileTranslation::fields($idol->type) as $field) {
                        if ($field === 'agency') continue;
                        $value = $original?->$field;
                        if (blank($value) && $useBase) {
                            $value = $idol->{$field === 'description' ? 'content' : $field};
                        }
                        if (blank($value)) {
                            continue;
                        }
                        foreach ($targets as $target) {
                            if (filled($rows->get($target)?->$field)) {
                                continue;
                            }
                            $names = array_values(array_filter([$idol->name, $idol->english_name, $original?->localized_name]));
                            $official = $target === 'ko' ? ($rows->get('ko')?->localized_name ?: $idol->name) : $idol->english_name;
                            $jobs[] = [$target, $field, $translator->prepare(trim($value), $source, $target, $names, $official)];
                        }
                    }
                    $agencySource = $rows->get('ko')?->agency ?: $idol->agency;
                    $agencyEnglish = AgencyName::english($agencySource, $rows->get('en')?->agency);
                    $agencyJob = filled($agencySource) && !AgencyName::requiresManualReview($agencySource) && $agencyEnglish === null
                        ? $translator->prepare(trim($agencySource), 'ko', 'en', []) : null;
                    if (!$jobs && blank($agencySource)) {
                        continue;
                    }
                    $selected++;
                    $last = $idol->idx;
                    foreach ($jobs as [$target, $field, $job]) {
                        if (!isset($estimated[$job['key']])) {
                            $characters += $translator->billableCharacters($job, $retryFailed);
                            $estimated[$job['key']] = true;
                        }
                        if ($dry) {
                            continue;
                        }
                        try {
                            $value = isset($failedJobs[$job['key']]) ? null : $translator->generate($job, $retryFailed);
                        } catch (LockTimeoutException) {
                            $value = null;
                        }
                        if ($value !== null && $field !== 'description') {
                            $value = ShortProfileText::trim($value);
                        }
                        if ($value === null || ($field !== 'description' && $value === '')
                            || mb_strlen($value) > ($field === 'description' ? 10000 : 200)) {
                            if ($value === null) {
                                $failedJobs[$job['key']] = true;
                            }
                            $this->warn("Unable to fill {$idol->idx} {$target} {$field}");
                            $failed++;
                        } elseif ($this->saveMissing($idol->idx, $target, $field, $value, $source, $job['text'], $useBase)) {
                            $saved++;
                        }
                    }
                    if ($agencyJob !== null) {
                        if (!isset($estimated[$agencyJob['key']])) {
                            $characters += $translator->billableCharacters($agencyJob, $retryFailed);
                            $estimated[$agencyJob['key']] = true;
                        }
                        if (!$dry) {
                            try {
                                $agencyEnglish = $translator->generate($agencyJob, $retryFailed);
                            } catch (LockTimeoutException) {
                                $agencyEnglish = null;
                            }
                        }
                    }
                    if (!$dry && filled($agencySource) && !AgencyName::requiresManualReview($agencySource)) {
                        $agencyEnglish = ShortProfileText::nullable($agencyEnglish);
                        if (blank($agencyEnglish) || mb_strlen($agencyEnglish) > 200) {
                            $this->warn("Unable to fill {$idol->idx} English agency");
                            $failed++;
                        } else {
                            $saved += $this->saveAgency((int) $idol->idx, ShortProfileText::trim($agencySource), $agencyEnglish);
                        }
                    }
                    if ($selected >= $limit) {
                        return false;
                    }
                }
            }, 'idx');
        $this->info("Profiles: {$selected}. Estimated API characters: {$characters}. Saved fields: {$saved}. Failed fields: {$failed}. Last idx: {$last}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function saveAgency(int $idx, string $source, string $english): int
    {
        return DB::transaction(function () use ($idx, $source, $english): int {
            $idol = DB::table('idols')->where('idx', $idx)->where('status', 'active')
                ->lockForUpdate()->first(['agency']);
            $korean = DB::table('idol_localizations')->where('idol_idx', $idx)
                ->where('language_code', 'ko')->value('agency');
            if ($idol === null || trim((string) ($korean ?: $idol->agency)) !== $source) return 0;
            $before = DB::table('idol_localizations')->where('idol_idx', $idx)
                ->whereIn('language_code', array_diff(array_keys(config('locales.public')), ['ko']))
                ->where('agency', $english)->count();
            AgencyName::synchronize($idx, $source, $english, false);
            return count(config('locales.public')) - 1 - $before;
        });
    }

    private function saveMissing(int $idx, string $locale, string $field, string $value, string $source, string $original, bool $useBase): bool
    {
        return DB::transaction(function () use ($idx, $locale, $field, $value, $source, $original, $useBase): bool {
            $baseField = $field === 'description' ? 'content' : $field;
            $idol = DB::table('idols')->where('idx', $idx)->where('status', 'active')->lockForUpdate()->first([$baseField]);
            if ($idol === null) {
                return false;
            }
            $currentSource = DB::table('idol_localizations')->where('idol_idx', $idx)
                ->where('language_code', $source)->value($field);
            if (blank($currentSource) && $useBase) {
                $currentSource = $idol->$baseField;
            }
            if (trim((string) $currentSource) !== $original) {
                return false;
            }
            $query = DB::table('idol_localizations')->where('idol_idx', $idx)->where('language_code', $locale);
            $row = $query->lockForUpdate()->first(['idx', $field]);
            if (filled($row?->$field)) {
                return false;
            }
            if ($row === null) {
                DB::table('idol_localizations')->insert([
                    'idol_idx' => $idx, 'language_code' => $locale, $field => $value,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                $query->update([$field => $value, 'updated_at' => now()]);
            }

            return true;
        });
    }
}
