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
    $patch = '20261204_002_add_fan_garden_product_soft_deletion.sql';
    $recorded = DB::table('schema_patch_history')->where('patch_name', $patch)->exists();
    $column = (int) DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fan_garden_items' AND COLUMN_NAME = 'deleted_at'")->n;
    $tables = ['members', 'idol_votes', 'heart_histories', 'fan_garden_items', 'fan_garden_inventory',
        'fan_garden_placements', 'fan_garden_item_transactions', 'fan_garden_item_refunds'];
    $counts = [];
    foreach ($tables as $table) {
        $counts[$table] = DB::table($table)->count();
    }
    if ($phase === 'before') {
        if ($recorded || $column !== 0 || file_put_contents($snapshotPath, json_encode($counts, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Unexpected baseline.');
        }
    } else {
        if (!$recorded || $column !== 1 || $counts !== json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR)
            || DB::table('fan_garden_items')->whereNotNull('deleted_at')->exists()) {
            throw new RuntimeException('Patch or existing data verification failed.');
        }
    }
    fwrite(STDOUT, "Product deletion $phase verification passed.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Product deletion verification failed: '.$exception->getMessage()."\n");
    exit(1);
}
