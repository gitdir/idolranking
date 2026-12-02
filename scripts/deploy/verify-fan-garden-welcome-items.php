<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function releaseCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    [, $phase, $snapshotPath] = $argv;
    releaseCheck(in_array($phase, ['before', 'intermediate', 'after'], true), 'Invalid verification phase.');
    $columns = [
        'welcome_enabled' => '20261203_001_enable_per_item_welcome_grants.sql',
        'welcome_auto_place' => '20261203_002_add_welcome_item_auto_placement.sql',
    ];
    $selected = DB::table('site_settings')->where('setting_key', 'fan_garden_welcome_item_idx')->value('setting_value');
    $enabled = DB::table('site_settings')->where('setting_key', 'fan_garden_welcome_enabled')->value('setting_value') === '1';
    $expected = $enabled && ctype_digit((string) $selected)
        ? DB::table('fan_garden_items')->where('idx', $selected)->where('item_type', 'placeable')
            ->where('item_code', 'like', 'welcome-%')->pluck('idx')->all()
        : [];
    foreach ($columns as $column => $patch) {
        $definition = DB::table('information_schema.COLUMNS')->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'fan_garden_items')->where('COLUMN_NAME', $column)
            ->first(['COLUMN_TYPE', 'IS_NULLABLE', 'COLUMN_DEFAULT']);
        $ledger = DB::table('schema_patch_history')->where('patch_name', $patch)->first();
        $applied = $phase === 'after' || ($phase === 'intermediate' && $column === 'welcome_enabled');
        if (!$applied) {
            releaseCheck(!$definition && !$ledger, "$column is already present or partially applied.");
            continue;
        }
        releaseCheck($definition && strtolower($definition->COLUMN_TYPE) === 'tinyint(4)'
            && $definition->IS_NULLABLE === 'NO' && (string) $definition->COLUMN_DEFAULT === '0', "Unexpected $column definition.");
        $checksum = hash_file('sha256', base_path('sql/patches/'.$patch));
        releaseCheck($ledger && $checksum && str_contains((string) $ledger->notes, $checksum), "$patch ledger checksum mismatch.");
        releaseCheck(DB::table('fan_garden_items')->where($column, '<>', 0)->orderBy('idx')
            ->get(['idx', $column])->map(fn ($row) => [$row->idx, (int) $row->{$column}])->all()
            === array_map(fn ($idx) => [$idx, 1], $expected), "$column does not match the legacy selection.");
    }

    $snapshot = ['selected' => $selected, 'enabled' => $enabled];
    foreach (['fan_garden_items', 'fan_gardens', 'fan_garden_inventory', 'fan_garden_placements',
        'fan_garden_item_transactions', 'members', 'idol_votes', 'heart_histories'] as $table) {
        $hash = hash_init('sha256');
        foreach (DB::table($table)->orderBy('idx')->cursor() as $row) {
            unset($row->welcome_enabled, $row->welcome_auto_place);
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR)."\n");
        }
        $snapshot[$table] = hash_final($hash);
    }
    if ($phase === 'before') {
        releaseCheck(file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR)) !== false,
            'Could not write preservation snapshot.');
    } else {
        releaseCheck(json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR) === $snapshot,
            'A preserved setting or table changed during deployment.');
    }

    if ($phase === 'after') {
        releaseCheck($app['router']->getRoutes()->getByName('admin.welcome-items.grant.update') !== null
            && $app['router']->getRoutes()->getByName('admin.welcome-items.grant.test') !== null,
            'Welcome Item management routes are missing.');
    }
    fwrite(STDOUT, "Welcome Item release $phase verification passed. Migrated selection: ".count($expected)."\n");
} catch (Throwable $exception) {
    $message = $exception instanceof RuntimeException && !$exception instanceof QueryException
        ? $exception->getMessage() : $exception::class.' (code '.$exception->getCode().')';
    fwrite(STDERR, "Welcome Item release verification failed: $message\n");
    exit(1);
}
