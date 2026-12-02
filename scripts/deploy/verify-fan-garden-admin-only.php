<?php

declare(strict_types=1);

use App\Support\FanGarden;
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
    $patch = '20261202_007_add_fan_garden_admin_only_products.sql';
    $ledger = DB::table('schema_patch_history')->where('patch_name', $patch)->first();
    $column = DB::selectOne("SHOW FULL COLUMNS FROM fan_garden_items LIKE 'is_admin_only'");

    $snapshot = [];
    foreach ([
        'fan_garden_items' => ['*'],
        'fan_garden_inventory' => ['*'],
        'fan_garden_item_transactions' => ['*'],
        'members' => ['idx', 'heart_balance'],
        'heart_histories' => ['*'],
    ] as $table => $columns) {
        $hash = hash_init('sha256');
        foreach (DB::table($table)->select($columns)->orderBy('idx')->cursor() as $row) {
            unset($row->is_admin_only);
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR)."\n");
        }
        $snapshot[$table] = hash_final($hash);
    }

    if ($phase === 'before') {
        releaseCheck(!$ledger && !$column, 'The admin-only patch is already present or partially applied.');
        releaseCheck(file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR)) !== false,
            'Could not save the preservation snapshot.');
    } else {
        $checksum = hash_file('sha256', base_path('sql/patches/'.$patch));
        releaseCheck($ledger && str_contains((string) $ledger->notes, $checksum), 'Patch ledger checksum mismatch.');
        releaseCheck($column && strtolower($column->Type) === 'tinyint(4)' && $column->Null === 'NO'
            && (string) $column->Default === '0', 'Unexpected admin-only column definition.');
        releaseCheck(!DB::table('fan_garden_items')->where('is_admin_only', '<>', 0)->exists(),
            'An existing product did not retain public visibility.');
        releaseCheck(json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR) === $snapshot,
            'Product, inventory, purchase, or Heart data changed during release.');
        $expectedSales = DB::table('fan_garden_item_transactions')
            ->where('transaction_type', 'acquire')->where('acquisition_reason', 'purchase')->count();
        releaseCheck(FanGarden::successfulSales()->count() === $expectedSales, 'Public purchase count differs from the ledger.');
    }

    fwrite(STDOUT, "Fan Garden admin-only release $phase verification passed.\n");
} catch (Throwable $exception) {
    $message = $exception instanceof RuntimeException && !$exception instanceof \Illuminate\Database\QueryException
        ? $exception->getMessage() : $exception::class;
    fwrite(STDERR, "Fan Garden admin-only release verification failed: $message\n");
    exit(1);
}
