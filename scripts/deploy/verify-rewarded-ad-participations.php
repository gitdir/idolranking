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

    $patch = '20261211_003_create_rewarded_ad_participations.sql';
    $record = DB::table('schema_patch_history')->where('patch_name', $patch)->first();
    $table = DB::table('information_schema.tables')->whereRaw('table_schema = DATABASE()')
        ->where('table_name', 'rewarded_ad_participations')->first();
    $snapshot = [];
    foreach (['members', 'heart_histories', 'heart_reward_settings', 'site_settings'] as $name) {
        $hash = hash_init('sha256');
        $order = $name === 'heart_reward_settings' ? 'action_code'
            : ($name === 'site_settings' ? 'setting_key' : 'idx');
        foreach (DB::table($name)->orderBy($order)->cursor() as $row) {
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR));
        }
        $snapshot[$name] = [DB::table($name)->count(), hash_final($hash)];
    }

    if ($phase === 'before') {
        if ($record || $table || file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Patch already exists or snapshot failed.');
        }
    } else {
        $checksum = hash_file('sha256', base_path('sql/patches/'.$patch));
        if (! $record || ! $table || ! $checksum || ! str_contains((string) $record->notes, $checksum)
            || DB::table('rewarded_ad_participations')->exists()
            || json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR) !== $snapshot) {
            throw new RuntimeException('Patch ledger, empty table, or preserved data differs.');
        }
        $columns = DB::table('information_schema.columns')->whereRaw('table_schema = DATABASE()')
            ->where('table_name', 'rewarded_ad_participations')->pluck('column_name')->all();
        foreach (['idx', 'member_idx', 'actor_member_idx', 'token_hash', 'expires_at', 'used_at', 'created_at', 'updated_at'] as $column) {
            if (! in_array($column, $columns, true)) throw new RuntimeException('Missing column: '.$column);
        }
        $indexes = DB::table('information_schema.statistics')->whereRaw('table_schema = DATABASE()')
            ->where('table_name', 'rewarded_ad_participations')->where('non_unique', 0)
            ->pluck('index_name')->all();
        foreach (['PRIMARY', 'uq_rewarded_ad_participations_member_idx', 'uq_rewarded_ad_participations_token_hash'] as $index) {
            if (! in_array($index, $indexes, true)) throw new RuntimeException('Missing unique index: '.$index);
        }
        $foreignKeys = DB::table('information_schema.key_column_usage')->whereRaw('table_schema = DATABASE()')
            ->where('table_name', 'rewarded_ad_participations')->whereNotNull('referenced_table_name')
            ->pluck('referenced_column_name', 'column_name')->all();
        if (($foreignKeys['member_idx'] ?? null) !== 'idx' || ($foreignKeys['actor_member_idx'] ?? null) !== 'idx') {
            throw new RuntimeException('Rewarded ad member foreign keys differ.');
        }
    }
    fwrite(STDOUT, "Rewarded ad participation verification passed ($phase).\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Rewarded ad participation verification failed: '.$exception->getMessage()."\n");
    exit(1);
}
