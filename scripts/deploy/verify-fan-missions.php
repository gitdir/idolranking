<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function verifyMissionRelease(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    [, $phase, $snapshotPath] = $argv;
    verifyMissionRelease(in_array($phase, ['before', 'after'], true), 'Invalid verification phase.');

    $patches = [
        '20261205_001_add_attendance_mission.sql',
        '20261205_002_upgrade_attendance_mission_rewards.sql',
        '20261205_003_add_weekly_mission_settings.sql',
        '20261205_004_simplify_weekly_missions.sql',
    ];
    $ledger = DB::table('schema_patch_history')->whereIn('patch_name', $patches)->pluck('notes', 'patch_name');
    $column = DB::selectOne("SHOW COLUMNS FROM daily_check_ins LIKE 'mission_day'");
    $settings = DB::table('heart_reward_settings')->where('action_code', 'like', 'weekly_%')->get()->keyBy('action_code');

    $snapshot = [];
    foreach (['daily_check_ins', 'heart_histories', 'members', 'idol_votes'] as $table) {
        $query = DB::table($table)->orderBy('idx');
        if ($table === 'members') {
            $query->select('idx', 'heart_balance');
        }
        $hash = hash_init('sha256');
        foreach ($query->cursor() as $row) {
            unset($row->mission_day);
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR)."\n");
        }
        $snapshot[$table] = hash_final($hash);
    }

    if ($phase === 'before') {
        verifyMissionRelease($ledger->isEmpty() && !$column && $settings->isEmpty(), 'Mission schema or settings already exist.');
        verifyMissionRelease(file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR)) !== false, 'Could not save preservation snapshot.');
    } else {
        foreach ($patches as $patch) {
            $checksum = hash_file('sha256', base_path('sql/patches/'.$patch));
            verifyMissionRelease($checksum !== false && str_contains((string) $ledger->get($patch), $checksum), 'Patch ledger checksum is missing or mismatched.');
        }
        verifyMissionRelease($column && str_contains($column->Type, 'tinyint') && str_contains($column->Type, 'unsigned') && $column->Null === 'YES', 'Unexpected mission_day definition.');
        verifyMissionRelease(!DB::table('daily_check_ins')->whereNotNull('mission_day')->exists(), 'Existing attendance rows have mission days.');
        verifyMissionRelease(json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR) === $snapshot, 'Attendance, balances, Heart history or votes changed during release.');

        $expected = [
            'daily_attendance' => [10, 10, 30, 1],
            'attendance_mission_bonus' => [100, null, null, 0],
            'attendance_days_11_19' => [100, 100, 300, 0],
            'attendance_day_20' => [500, null, null, 0],
            'weekly_vote_days' => [100, null, null, 5],
            'weekly_likes' => [100, null, null, 20],
            'weekly_mission_bonus' => [100, null, null, 0],
        ];
        verifyMissionRelease($settings->count() === 3, 'Unexpected weekly mission settings.');
        $settings = DB::table('heart_reward_settings')->whereIn('action_code', array_keys($expected))->get()->keyBy('action_code');
        foreach ($expected as $action => $amounts) {
            $setting = $settings->get($action);
            verifyMissionRelease($setting && [
                (int) $setting->heart_amount,
                $setting->min_heart_amount === null ? null : (int) $setting->min_heart_amount,
                $setting->max_heart_amount === null ? null : (int) $setting->max_heart_amount,
                (int) $setting->daily_limit,
            ] === $amounts, 'Unexpected reward settings for '.$action.'.');
            verifyMissionRelease($action === 'daily_attendance' || (bool) $setting->is_enabled, 'A mission reward is disabled.');
        }
    }
    fwrite(STDOUT, "Fan mission verification passed ($phase).\n");
} catch (Throwable $exception) {
    $message = $exception instanceof RuntimeException && !$exception instanceof \Illuminate\Database\QueryException
        ? $exception->getMessage() : $exception::class;
    fwrite(STDERR, "Fan mission verification failed: $message\n");
    exit(1);
}
