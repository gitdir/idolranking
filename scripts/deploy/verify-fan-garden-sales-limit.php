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
    $patch = '20261202_006_add_fan_garden_sales_limit.sql';
    $ledger = DB::table('schema_patch_history')->where('patch_name', $patch)->first();
    $column = DB::selectOne("SHOW FULL COLUMNS FROM fan_garden_items LIKE 'sales_limit'");
    $index = DB::select("SHOW INDEX FROM fan_garden_item_transactions WHERE Key_name = 'ix_fg_tx_item_purchase'");

    $snapshot = [];
    foreach (['fan_garden_items', 'fan_garden_inventory', 'fan_garden_item_transactions'] as $table) {
        $hash = hash_init('sha256');
        $count = 0;
        foreach (DB::table($table)->orderBy('idx')->cursor() as $row) {
            unset($row->sales_limit);
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR)."\n");
            $count++;
        }
        $snapshot[$table] = ['count' => $count, 'sha256' => hash_final($hash)];
    }
    $sales = DB::table('fan_garden_item_transactions')->where('transaction_type', 'acquire')
        ->where('acquisition_reason', 'purchase');
    $byItem = (clone $sales)->selectRaw('item_idx, COUNT(*) AS sales')->groupBy('item_idx')->orderBy('item_idx')
        ->pluck('sales', 'item_idx')->map(fn ($count) => (int) $count)->all();
    $snapshot['sales_by_item'] = $byItem;

    if ($phase === 'before') {
        releaseCheck(!$ledger && !$column && $index === [], 'The sales limit patch is already present or partially applied.');
        releaseCheck(file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR)) !== false,
            'Could not save the preservation snapshot.');
    } else {
        $checksum = hash_file('sha256', base_path('sql/patches/'.$patch));
        releaseCheck($ledger && str_contains((string) $ledger->notes, $checksum), 'The sales limit patch ledger checksum is missing or mismatched.');
        releaseCheck($column && strtolower($column->Type) === 'int(10) unsigned'
            && $column->Null === 'NO' && (string) $column->Default === '0' && $column->Comment !== '',
            'Unexpected sales limit column definition.');
        releaseCheck(array_column($index, 'Column_name') === ['item_idx', 'transaction_type', 'acquisition_reason'],
            'Unexpected purchase index definition.');
        releaseCheck(json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR) === $snapshot,
            'Stored products, inventory, or transaction history changed during release.');
        releaseCheck(!DB::table('fan_garden_items')->where('sales_limit', '<>', 0)->exists(),
            'An existing product has an unexpected limit.');
        releaseCheck(FanGarden::successfulSales()->count() === array_sum($byItem),
            'Application sales counts differ from the preserved records.');
        $stock = app(FanGarden::class)->shopStock();
        releaseCheck($stock->every(fn ($item) => $item === ['sales_limit' => 0, 'remaining_quantity' => null]),
            'Existing shop products do not report unlimited availability.');
    }
    fwrite(STDOUT, sprintf("Fan Garden stock %s verified: %d products, %d inventory rows, %d transactions, %d successful purchases.\n",
        $phase, $snapshot['fan_garden_items']['count'], $snapshot['fan_garden_inventory']['count'],
        $snapshot['fan_garden_item_transactions']['count'], array_sum($byItem)));
} catch (Throwable $exception) {
    $message = $exception instanceof RuntimeException && !$exception instanceof \Illuminate\Database\QueryException
        ? $exception->getMessage() : $exception::class;
    fwrite(STDERR, "Fan Garden stock verification failed: $message\n");
    exit(1);
}
