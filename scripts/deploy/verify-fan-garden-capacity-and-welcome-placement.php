<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    [, $phase, $snapshotPath] = $argv;
    if (!in_array($phase, ['before', 'after'], true)) {
        throw new RuntimeException('Invalid verification phase.');
    }
    $patches = [
        '20261210_001_add_fan_garden_capacity_settings.sql',
        '20261210_002_add_fan_garden_welcome_auto_placements.sql',
    ];
    $settings = ['fan_garden_max_placed_items' => '50', 'fan_garden_max_inventory_items' => '100'];
    $recorded = DB::table('schema_patch_history')->whereIn('patch_name', $patches)
        ->orderBy('patch_name')->get(['patch_name', 'notes'])->keyBy('patch_name');
    $table = DB::table('information_schema.TABLES')->whereRaw('TABLE_SCHEMA = DATABASE()')
        ->where('TABLE_NAME', 'fan_garden_welcome_auto_placements')->exists();
    if ($phase === 'before' && ($recorded->isNotEmpty() || $table || DB::table('site_settings')
        ->whereIn('setting_key', array_keys($settings))->exists())) {
        throw new RuntimeException('A capacity or welcome placement patch is already present.');
    }
    if ($phase === 'after') {
        if (!$table) {
            throw new RuntimeException('Welcome placement marker table is missing.');
        }
        $keys = DB::table('information_schema.KEY_COLUMN_USAGE')->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'fan_garden_welcome_auto_placements');
        if ((clone $keys)->whereNotNull('REFERENCED_TABLE_NAME')->count() !== 3
            || (clone $keys)->where('CONSTRAINT_NAME', 'PRIMARY')->count() !== 2) {
            throw new RuntimeException('Welcome placement marker keys are incomplete.');
        }
        foreach ($patches as $patch) {
            $path = is_file(__DIR__.'/'.$patch) ? __DIR__.'/'.$patch : base_path('sql/patches/'.$patch);
            $checksum = hash_file('sha256', $path);
            if (!$recorded->has($patch) || !$checksum
                || !str_contains((string) $recorded[$patch]->notes, $checksum)) {
                throw new RuntimeException('Patch ledger checksum mismatch: '.$patch);
            }
        }
        foreach ($settings as $key => $value) {
            if (DB::table('site_settings')->where('setting_key', $key)->value('setting_value') !== $value) {
                throw new RuntimeException('Unexpected capacity setting: '.$key);
            }
        }
        if (DB::table('fan_garden_welcome_auto_placements')->exists()) {
            throw new RuntimeException('Schema patch unexpectedly placed welcome items.');
        }
    }

    $snapshot = [];
    foreach (['members', 'fan_gardens', 'fan_garden_items', 'fan_garden_inventory',
        'fan_garden_placements', 'fan_garden_flowers', 'fan_garden_item_transactions',
        'heart_histories'] as $tableName) {
        $hash = hash_init('sha256');
        foreach (DB::table($tableName)->orderBy('idx')->cursor() as $row) {
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR)."\n");
        }
        $snapshot[$tableName] = hash_final($hash);
    }
    $hash = hash_init('sha256');
    foreach (DB::table('site_settings')->whereNotIn('setting_key', array_keys($settings))
        ->orderBy('setting_key')->cursor() as $row) {
        hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR)."\n");
    }
    $snapshot['site_settings'] = hash_final($hash);
    if ($phase === 'before') {
        if (file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Could not save preservation snapshot.');
        }
    } elseif (json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR) !== $snapshot) {
        throw new RuntimeException('Existing member or garden data changed.');
    }
    fwrite(STDOUT, "Fan Garden capacity and welcome placement $phase verification passed.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Fan Garden release verification failed: '.$exception->getMessage()."\n");
    exit(1);
}
