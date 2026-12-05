<?php

namespace App\Console\Commands;

use App\Support\AgencyName;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class NormalizeIdolAgencies extends Command
{
    protected $signature = 'idols:normalize-agencies {--apply} {--backup= : Private JSON backup path required for applying}';
    protected $description = 'Align known idol and group agency names across non-Korean localizations';

    public function handle(): int
    {
        $locales = array_values(array_diff(array_keys(config('locales.public')), ['ko']));
        $idols = DB::table('idols')->whereNotNull('agency')->where('agency', '<>', '')
            ->orderBy('idx')->get(['idx', 'type', 'name', 'agency']);
        $ids = $idols->pluck('idx')->all();
        $localizations = DB::table('idol_localizations')->whereIn('idol_idx', $ids)
            ->orderBy('idol_idx')->orderBy('language_code')->get()
            ->groupBy('idol_idx')->map(fn ($rows) => $rows->keyBy('language_code'));
        $pending = [];
        $unresolved = [];
        $needsChange = 0;
        foreach ($idols as $idol) {
            $rows = $localizations->get($idol->idx, collect());
            $source = $rows->get('ko')?->agency ?: $idol->agency;
            if (AgencyName::requiresManualReview($source)) {
                $unresolved[] = "{$idol->idx} {$idol->name}: {$source}";
                continue;
            }
            $english = AgencyName::english($source, $rows->get('en')?->agency);
            if ($english === null) {
                $unresolved[] = "{$idol->idx} {$idol->name}: {$source}";
                continue;
            }
            $pending[] = [$idol, $english, $rows];
            foreach ($locales as $locale) {
                if ($rows->get($locale)?->agency !== $english) {
                    $needsChange++;
                    break;
                }
            }
        }

        $this->line('Agency profiles: '.$idols->count().'. Resolved: '.count($pending).'. Need update: '.$needsChange.'. Unresolved: '.count($unresolved).'.');
        foreach ($unresolved as $item) {
            $this->warn($item);
        }
        if (!$this->option('apply')) {
            return self::SUCCESS;
        }
        $backupPath = $this->option('backup');
        if (!is_string($backupPath) || $backupPath === '' || file_exists($backupPath)) {
            throw new RuntimeException('Provide a new private backup path with --backup.');
        }
        $backup = [];
        foreach ($idols as $idol) {
            $backup[] = ['idol' => $idol, 'localizations' => $localizations->get($idol->idx, collect())->values()->all()];
        }
        $json = json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($backupPath, $json, LOCK_EX) !== strlen($json)) {
            throw new RuntimeException('Agency backup was not written completely.');
        }
        $this->line('Backup SHA-256: '.hash_file('sha256', $backupPath));

        $changed = 0;
        foreach ($pending as [$idol, $english, $rows]) {
            DB::transaction(function () use ($idol, $english, $rows, $locales, &$changed): void {
                $current = DB::table('idols')->where('idx', $idol->idx)->lockForUpdate()->first(['agency']);
                $korean = DB::table('idol_localizations')->where('idol_idx', $idol->idx)
                    ->where('language_code', 'ko')->value('agency');
                if ($current?->agency !== $idol->agency || trim((string) ($korean ?: $current?->agency))
                    !== trim((string) ($rows->get('ko')?->agency ?: $idol->agency))) {
                    throw new RuntimeException("Agency source changed during update for profile {$idol->idx}.");
                }
                $updated = false;
                foreach ($locales as $locale) {
                    $row = $rows->get($locale);
                    if ($row === null) {
                        DB::table('idol_localizations')->insert([
                            'idol_idx' => $idol->idx, 'language_code' => $locale, 'agency' => $english,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $updated = true;
                    } elseif ($row->agency !== $english) {
                        DB::table('idol_localizations')->where('idx', $row->idx)
                            ->update(['agency' => $english, 'updated_at' => now()]);
                        $updated = true;
                    }
                }
                if ($updated) $changed++;
            });
        }
        $this->info("Updated profiles: {$changed}.");
        return self::SUCCESS;
    }
}
