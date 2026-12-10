<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    [, $phase, $snapshotPath] = $argv;
    if (! in_array($phase, ['before', 'after'], true)) {
        throw new RuntimeException('Invalid verification phase.');
    }

    $patch = '20261210_007_allow_multiple_idol_country_debuts.sql';
    $record = DB::table('schema_patch_history')->where('patch_name', $patch)->first();
    $indexes = [
        'idol_debuts' => ['old' => 'uq_idol_debuts_idol_country', 'new' => 'idx_idol_debuts_idol_country_date'],
        'idol_registration_request_debuts' => ['old' => 'uq_idol_request_debuts_request_country', 'new' => 'idx_idol_request_debuts_request_country_date'],
    ];
    foreach ($indexes as $table => $names) {
        $actual = DB::table('information_schema.STATISTICS')->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', $table)->whereIn('INDEX_NAME', array_values($names))
            ->orderBy('INDEX_NAME')->orderBy('SEQ_IN_INDEX')->get(['INDEX_NAME', 'NON_UNIQUE', 'COLUMN_NAME'])
            ->groupBy('INDEX_NAME');
        if ($phase === 'before' && ($record || $actual->has($names['new'])
            || $actual->get($names['old'])?->pluck('COLUMN_NAME')->all() !== [
                $table === 'idol_debuts' ? 'idol_idx' : 'request_idx', 'country_code',
            ])) {
            throw new RuntimeException("Unexpected pre-patch index state: $table");
        }
        if ($phase === 'after' && ($actual->has($names['old'])
            || $actual->get($names['new'])?->pluck('COLUMN_NAME')->all() !== [
                $table === 'idol_debuts' ? 'idol_idx' : 'request_idx', 'country_code', 'debut_date',
            ] || $actual->get($names['new'])?->contains(fn ($row) => (int) $row->NON_UNIQUE !== 1))) {
            throw new RuntimeException("Unexpected post-patch index state: $table");
        }
    }

    if ($phase === 'after') {
        $checksum = hash_file('sha256', base_path('sql/patches/'.$patch));
        if (! $record || ! $checksum || ! str_contains((string) $record->notes, $checksum)) {
            throw new RuntimeException('Patch ledger checksum is missing.');
        }
    }

    $snapshot = [];
    foreach (['members', 'idol_votes', 'heart_histories', 'fan_posts', 'idols',
        'idol_registration_requests', 'idol_debuts', 'idol_registration_request_debuts'] as $table) {
        $hash = hash_init('sha256');
        foreach (DB::table($table)->orderBy('idx')->cursor() as $row) {
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR));
        }
        $snapshot[$table] = ['count' => DB::table($table)->count(), 'hash' => hash_final($hash)];
    }
    if ($phase === 'before') {
        if (file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Could not write preservation snapshot.');
        }
    } elseif ($snapshot !== json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR)) {
        throw new RuntimeException('Application data changed during index patch.');
    }
    fwrite(STDOUT, "Idol debut indexes $phase verification passed.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Idol debut index verification failed: '.$exception->getMessage()."\n");
    exit(1);
}
