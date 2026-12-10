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
    $patch = '20261210_004_reclassify_fan_garden_products.sql';
    $record = DB::table('schema_patch_history')->where('patch_name', $patch)->first();
    $counts = [];
    foreach (['members', 'idol_votes', 'heart_histories', 'fan_gardens', 'fan_garden_items',
        'fan_garden_inventory', 'fan_garden_placements', 'fan_garden_flowers', 'fan_posts'] as $table) {
        $counts[$table] = DB::table($table)->count();
    }
    $items = DB::table('fan_garden_items')->orderBy('idx')->get()->map(function ($item): array {
        $values = (array) $item;
        $category = $values['category_code'];
        unset($values['category_code']);
        return ['idx' => $item->idx, 'category' => $category, 'type' => $item->item_type,
            'other_hash' => hash('sha256', json_encode($values, JSON_THROW_ON_ERROR))];
    })->all();
    if ($phase === 'before') {
        if ($record || file_put_contents($snapshotPath, json_encode(['counts' => $counts, 'items' => $items], JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Patch already recorded or preservation snapshot failed.');
        }
    } else {
        $path = is_file(__DIR__.'/'.$patch) ? __DIR__.'/'.$patch : base_path('sql/patches/'.$patch);
        $checksum = hash_file('sha256', $path);
        if (!$record || !$checksum || !str_contains((string) $record->notes, $checksum)) {
            throw new RuntimeException('Patch history checksum is missing.');
        }
        $before = json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR);
        if ($before['counts'] !== $counts || count($before['items']) !== count($items)) {
            throw new RuntimeException('Application record counts changed.');
        }
        $map = ['pots' => 'accessories', 'fences' => 'buildings', 'trees' => 'plants',
            'paths' => 'others', 'decorations' => 'accessories', 'seasonal' => 'others',
            'background' => 'backgrounds'];
        $allowed = ['furniture', 'accessories', 'buildings', 'animals', 'plants', 'backgrounds', 'effects', 'others'];
        foreach ($items as $index => $item) {
            $original = $before['items'][$index];
            $expected = $original['category'];
            if (in_array($original['type'], ['placeable', 'background'], true) && !in_array($expected, $allowed, true)) {
                $expected = $map[$expected] ?? 'others';
            }
            if ($item['idx'] !== $original['idx'] || $item['type'] !== $original['type']
                || $item['other_hash'] !== $original['other_hash'] || $item['category'] !== $expected) {
                throw new RuntimeException('Unexpected item change at row '.$item['idx']);
            }
        }
    }
    fwrite(STDOUT, "Fan Garden categories $phase verification passed.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Fan Garden categories verification failed: '.$exception->getMessage()."\n");
    exit(1);
}
