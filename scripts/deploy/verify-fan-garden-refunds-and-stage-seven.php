<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    [, $phase, $snapshotPath] = $argv;
    if (!in_array($phase, ['before', 'intermediate', 'after'], true)) {
        throw new RuntimeException('Invalid verification phase.');
    }
    $first = '20261203_001_create_fan_garden_item_refunds.sql';
    $second = '20261204_001_add_fan_garden_growth_stage_seven.sql';
    $recorded = DB::table('schema_patch_history')->whereIn('patch_name', [$first, $second])->pluck('patch_name')->all();
    $tables = ['members', 'idol_votes', 'heart_histories', 'fan_gardens', 'fan_garden_flowers', 'fan_garden_placements', 'fan_garden_inventory', 'fan_garden_item_transactions'];
    $counts = [];
    foreach ($tables as $table) {
        $counts[$table] = DB::table($table)->count();
    }
    $refundExists = (int) DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fan_garden_item_refunds'")->n === 1;
    $stageSetting = DB::table('site_settings')->where('setting_key', 'fan_garden_stage_7_degrees')->value('setting_value');
    $constraint = DB::selectOne("SELECT CHECK_CLAUSE AS clause FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'ck_fg_growth_image_stage_variant'");
    if ($phase === 'before') {
        if ($recorded !== [] || $refundExists || $stageSetting !== null || $constraint !== null) {
            throw new RuntimeException('Unexpected baseline.');
        }
        file_put_contents($snapshotPath, json_encode($counts, JSON_THROW_ON_ERROR));
    } else {
        $expected = $phase === 'intermediate' ? [$first] : [$first, $second];
        if ($recorded !== $expected || !$refundExists || DB::table('fan_garden_item_refunds')->count() !== 0) {
            throw new RuntimeException('Refund patch state differs.');
        }
        if (($phase === 'intermediate' && ($stageSetting !== null || $constraint !== null))
            || ($phase === 'after' && ($stageSetting !== '1500' || !str_contains($constraint?->clause ?? '', 'between 2 and 7')))) {
            throw new RuntimeException('Growth patch state differs.');
        }
        if ($counts !== json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR)) {
            throw new RuntimeException('Application row counts changed.');
        }
    }
    fwrite(STDOUT, "Fan Garden $phase verification passed.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Fan Garden verification failed: '.$exception->getMessage()."\n");
    exit(1);
}
