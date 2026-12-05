<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    [, $phase, $snapshotPath] = $argv;
    if (!in_array($phase, ['before', 'after'], true)) {
        throw new RuntimeException('Invalid verification phase.');
    }

    $patch = '20261205_005_add_idol_sns_account_metadata.sql';
    $counts = [];
    foreach (['idols', 'members', 'idol_votes', 'heart_histories', 'fan_posts'] as $table) {
        $counts[$table] = DB::table($table)->count();
    }
    $hasColumn = Schema::hasColumn('idols', 'sns_account_metadata');
    $recorded = DB::table('schema_patch_history')->where('patch_name', $patch)->exists();

    if ($phase === 'before') {
        if ($hasColumn || $recorded) {
            throw new RuntimeException('SNS account patch is already present.');
        }
        file_put_contents($snapshotPath, json_encode($counts, JSON_THROW_ON_ERROR));
    } else {
        if (!$hasColumn || !$recorded || $counts !== json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR)) {
            throw new RuntimeException('SNS account schema or preserved record counts do not match.');
        }
        if (DB::table('idols')->whereNotNull('sns_account_metadata')->exists()) {
            throw new RuntimeException('Existing idol SNS account metadata was changed.');
        }
    }

    fwrite(STDOUT, "Idol SNS $phase verification passed.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Idol SNS verification failed: '.$exception->getMessage()."\n");
    exit(1);
}
