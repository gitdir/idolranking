<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function requireReleaseCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new LogicException($message);
    }
}

try {
    [, $phase, $snapshotPath] = $argv;
    requireReleaseCheck(in_array($phase, ['before', 'after'], true), 'Invalid verification phase.');

    $patch = '20261204_003_expand_fan_post_source_language_codes.sql';
    $ledger = DB::table('schema_patch_history')->where('patch_name', $patch)->first();
    if ($phase === 'before') {
        requireReleaseCheck($ledger === null, 'Patch is already in the ledger.');
    } else {
        $checksum = hash_file('sha256', base_path('sql/patches/'.$patch));
        requireReleaseCheck($ledger && str_contains((string) $ledger->notes, $checksum), 'Patch ledger checksum missing or mismatched.');
    }

    $snapshot = [];
    $expectedType = $phase === 'before' ? 'char(2)' : 'varchar(10)';
    foreach (['fan_posts', 'fan_post_comments'] as $table) {
        $column = DB::selectOne("SHOW FULL COLUMNS FROM $table LIKE 'language_code'");
        requireReleaseCheck($column && strtolower($column->Type) === $expectedType
            && $column->Collation === 'ascii_bin' && $column->Null === 'YES' && $column->Default === null,
            "Unexpected source language column definition for $table.");

        $hash = hash_init('sha256');
        $count = 0;
        $legacy = 0;
        foreach (DB::table($table)->select('idx', 'language_code')->orderBy('idx')->cursor() as $row) {
            hash_update($hash, json_encode([$row->idx, $row->language_code], JSON_THROW_ON_ERROR)."\n");
            $count++;
            $legacy += (int) ($row->language_code === 'zh');
        }
        $snapshot[$table] = ['count' => $count, 'legacy_zh' => $legacy, 'sha256' => hash_final($hash)];
    }

    if ($phase === 'before') {
        requireReleaseCheck(file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR)) !== false,
            'Could not save language preservation snapshot.');
    } else {
        requireReleaseCheck(json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR) === $snapshot,
            'Stored source language records changed during release.');
    }

    foreach ($snapshot as $table => $result) {
        printf("%s %s verified: %d source language records, %d legacy zh.\n", $phase, $table, $result['count'], $result['legacy_zh']);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Source language verification failed: '.($exception instanceof LogicException ? $exception->getMessage() : $exception::class)."\n");
    exit(1);
}
