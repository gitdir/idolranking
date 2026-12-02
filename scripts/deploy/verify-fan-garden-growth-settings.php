<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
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
    releaseCheck(in_array($phase, ['before', 'after'], true), 'Invalid verification phase.');
    $patch = '20261202_003_manage_fan_garden_growth_settings.sql';
    $defaults = [
        'fan_garden_hearts_per_degree' => '100',
        'fan_garden_stage_1_degrees' => '100',
        'fan_garden_stage_2_degrees' => '150',
        'fan_garden_stage_3_degrees' => '250',
        'fan_garden_stage_4_degrees' => '400',
        'fan_garden_stage_5_degrees' => '700',
        'fan_garden_stage_6_degrees' => '1000',
    ];
    $tables = ['members', 'idol_votes', 'heart_histories', 'fan_gardens', 'fan_garden_flowers', 'fan_garden_placements', 'fan_garden_inventory'];
    $counts = [];
    foreach ($tables as $table) {
        $counts[$table] = DB::table($table)->count();
    }
    $settings = DB::table('site_settings')->whereIn('setting_key', array_keys($defaults))
        ->orderBy('setting_key')->pluck('setting_value', 'setting_key')->all();
    $recorded = DB::table('schema_patch_history')->where('patch_name', $patch)->exists();
    if ($phase === 'before') {
        releaseCheck(!$recorded && $settings === [], 'Growth settings patch is already present.');
        releaseCheck(file_put_contents($snapshotPath, json_encode($counts, JSON_THROW_ON_ERROR)) !== false,
            'Could not save preservation snapshot.');
    } else {
        releaseCheck($recorded && $settings === $defaults, 'Growth settings are incomplete or incorrect.');
        $before = json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR);
        releaseCheck($counts === $before, 'Application record counts changed during the patch.');
        releaseCheck(\App\Support\FanGardenGrowthSettings::rate() === 100
            && \App\Support\FanGardenGrowthSettings::thresholds() === [1 => 100, 2 => 150, 3 => 250, 4 => 400, 5 => 700, 6 => 1000]
            && \App\Support\FanGarden::growthStage(15000) === 2,
            'The new growth settings cannot be read by the application.');
    }
    fwrite(STDOUT, "Growth settings $phase verification passed.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Growth settings verification failed: '.$exception->getMessage()."\n");
    exit(1);
}
