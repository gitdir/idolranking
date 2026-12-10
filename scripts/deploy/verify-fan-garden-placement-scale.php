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
    $patch = '20261210_003_add_fan_garden_placement_scale.sql';
    $column = DB::table('information_schema.COLUMNS')->whereRaw('TABLE_SCHEMA = DATABASE()')
        ->where('TABLE_NAME', 'fan_garden_placements')->where('COLUMN_NAME', 'scale')->first();
    $record = DB::table('schema_patch_history')->where('patch_name', $patch)->first();
    if ($phase === 'before' && ($column || $record)) {
        throw new RuntimeException('Placement scale patch is already present.');
    }
    if ($phase === 'after') {
        $path = is_file(__DIR__.'/'.$patch) ? __DIR__.'/'.$patch : base_path('sql/patches/'.$patch);
        $checksum = hash_file('sha256', $path);
        if (!$column || $column->COLUMN_TYPE !== 'decimal(4,3)' || $column->COLUMN_DEFAULT !== '1.000'
            || $column->IS_NULLABLE !== 'NO' || !$record || !$checksum
            || !str_contains((string) $record->notes, $checksum)) {
            throw new RuntimeException('Placement scale column or patch ledger is invalid.');
        }
        if (DB::table('fan_garden_placements')->where('scale', '<>', 1)->exists()) {
            throw new RuntimeException('Existing placements changed scale.');
        }
    }

    $snapshot = [];
    foreach (['members', 'fan_gardens', 'fan_garden_items', 'fan_garden_inventory',
        'fan_garden_placements', 'fan_garden_flowers', 'heart_histories'] as $table) {
        $hash = hash_init('sha256');
        $query = DB::table($table)->orderBy('idx');
        if ($table === 'fan_garden_placements') {
            $query->select(['idx', 'garden_idx', 'inventory_idx', 'flower_idx', 'position_x', 'position_y',
                'flip_x', 'rotation_angle', 'z_index', 'created_at', 'updated_at']);
        }
        foreach ($query->cursor() as $row) {
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR)."\n");
        }
        $snapshot[$table] = hash_final($hash);
    }
    if ($phase === 'before') {
        if (file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Could not save preservation snapshot.');
        }
    } elseif (json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR) !== $snapshot) {
        throw new RuntimeException('Existing garden or member data changed.');
    }
    fwrite(STDOUT, "Fan Garden placement scale $phase verification passed.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Fan Garden placement scale verification failed: '.$exception->getMessage()."\n");
    exit(1);
}
