<?php

declare(strict_types=1);

use App\Support\FanGardenSeedProducts;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function requireSeedRelease(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function gardenRecordHashes(): array
{
    $result = [];
    foreach (['fan_garden_flowers', 'fan_garden_placements', 'fan_garden_items'] as $table) {
        $hash = hash_init('sha256');
        $count = 0;
        $query = DB::table($table)->orderBy('idx');
        if ($table === 'fan_garden_items') {
            $query->where('item_code', '<>', 'system-seed');
        }
        foreach ($query->cursor() as $row) {
            if ($table === 'fan_garden_flowers') {
                unset($row->seed_item_idx);
            }
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR)."\n");
            $count++;
        }
        $result[$table] = ['rows' => $count, 'sha256' => hash_final($hash)];
    }
    return $result;
}

try {
    [, $phase, $snapshotPath] = $argv;
    requireSeedRelease(in_array($phase, ['before', 'after'], true), 'Unknown seed release phase.');
    $seed = DB::table('fan_garden_items')->where('item_code', 'system-seed')->first();
    requireSeedRelease($seed !== null, 'The existing default seed is missing.');
    $seedColumn = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'fan_garden_flowers')->where('column_name', 'seed_item_idx')->exists();
    $weightTable = DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())
        ->where('table_name', 'fan_garden_seed_flower_weights')->exists();

    if ($phase === 'before') {
        requireSeedRelease(!$seedColumn && !$weightTable, 'Seed schema already exists.');
        requireSeedRelease(file_put_contents($snapshotPath, json_encode([
            'records' => gardenRecordHashes(),
            'seed_idx' => (int) $seed->idx,
            'flower_count' => DB::table('fan_garden_flowers')->count(),
        ], JSON_THROW_ON_ERROR)) !== false, 'Could not save the pre-release snapshot.');
    } else {
        $before = json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR);
        requireSeedRelease($seedColumn && $weightTable, 'Seed schema is incomplete.');
        requireSeedRelease(gardenRecordHashes() === $before['records'], 'Existing garden records changed unexpectedly.');
        requireSeedRelease((int) $seed->idx === $before['seed_idx'] && $seed->item_type === 'seed'
            && $seed->category_code === 'flowers' && (int) $seed->appearance_weight === 100
            && $seed->image_path === 'fan-garden/flowers/common/step1.webp'
            && (int) $seed->display_width === 22 && (int) $seed->display_height === 22,
            'The default seed product is incorrect.');
        requireSeedRelease(DB::table('fan_garden_flowers')->where('seed_item_idx', '<>', $seed->idx)->count() === 0
            && DB::table('fan_garden_flowers')->whereNull('seed_item_idx')->count() === 0,
            'An existing flower is missing its default seed assignment.');
        requireSeedRelease(FanGardenSeedProducts::validImage($seed), 'The default seed image is unavailable.');
        requireSeedRelease(FanGardenSeedProducts::catalog()['seeds']->contains('idx', $seed->idx),
            'The seed catalog cannot load the default seed.');
        requireSeedRelease(DB::table('schema_patch_history')
            ->where('patch_name', '20261202_002_manage_fan_garden_seeds.sql')->exists(),
            'The seed patch is absent from the ledger.');
    }
    fwrite(STDOUT, "Fan Garden seed release verification passed ($phase).\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error instanceof RuntimeException ? $error->getMessage()."\n"
        : "Fan Garden seed release verification failed. Inspect the schema during maintenance.\n");
    exit(1);
}
