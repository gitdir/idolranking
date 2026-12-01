<?php

declare(strict_types=1);

use App\Support\FanGarden;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function requireReleaseState(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function gardenFingerprint(): array
{
    $fingerprint = [];
    foreach ([
        'fan_gardens', 'fan_garden_flowers', 'fan_garden_placements', 'fan_garden_inventory',
        'fan_garden_item_transactions', 'fan_garden_gifts', 'idol_votes',
    ] as $table) {
        $hash = hash_init('sha256');
        $count = 0;
        $query = DB::table($table)->orderBy('idx');
        if ($table === 'idol_votes') {
            $query->whereIn('member_idx', DB::table('fan_gardens')->select('member_idx'));
        }
        foreach ($query->cursor() as $row) {
            if ($table === 'fan_garden_flowers') {
                unset($row->item_idx, $row->pot_inventory_idx);
            }
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR)."\n");
            $count++;
        }
        $fingerprint[$table] = ['rows' => $count, 'sha256' => hash_final($hash)];
    }

    return $fingerprint;
}

function exerciseGarden(FanGarden $garden, int $potItem): void
{
    $admin = DB::table('members')->where('member_level', 10)->where('is_dummy', 0)
        ->where('status', 'active')->whereNull('deleted_at')->orderBy('idx')->value('idx');
    requireReleaseState($admin !== null, 'No active administrator is available for the planting check.');
    $admin = (int) $admin;

    // Keep every smoke-test change inside the same MariaDB transaction.
    DB::beginTransaction();
    try {
        $target = $garden->plantTargets($admin)->first();
        requireReleaseState($target !== null, 'No idol is available for the planting check.');
        $garden->plant($admin, (int) $target->idx);
        $gardenId = DB::table('fan_gardens')->where('member_idx', $admin)->value('idx');
        $flowerId = DB::table('fan_garden_flowers')->where('garden_idx', $gardenId)
            ->where('idol_idx', $target->idx)->whereNull('deleted_at')->value('idx');
        requireReleaseState($flowerId !== null, 'Planting failed to create an active flower.');
        $pot = DB::table('fan_garden_inventory')->insertGetId([
            'member_idx' => $admin, 'item_idx' => $potItem, 'acquisition_type' => 'release_check',
        ]);
        $flowerKey = 'flower:'.$flowerId;
        $potKey = 'item:'.$pot;
        $state = $garden->read($admin, true);
        $items = array_map(static fn (array $item) => array_intersect_key($item, array_flip([
            'key', 'position_x', 'position_y', 'rotation_angle', 'flip_x',
        ])), $state['items']);
        $items[] = ['key' => $potKey, 'position_x' => 600, 'position_y' => 330, 'rotation_angle' => 90, 'flip_x' => true];
        $saved = $garden->save($admin, $admin, true, [
            'revision' => $state['revision'], 'items' => $items, 'background_id' => $state['background_id'],
        ]);
        $placed = collect($saved['items'])->keyBy('key');
        requireReleaseState($placed->get($flowerKey)['grounded'] && !$placed->get($potKey)['grounded']
            && $placed->get($potKey)['rotation_angle'] === 90 && $placed->get($potKey)['flip_x']
            && $placed->get($flowerKey)['image'] && $placed->get($potKey)['image'],
            'Independent flower/pot placement or editing did not persist.');
        $saved = $garden->save($admin, $admin, true, [
            'revision' => $saved['revision'], 'background_id' => $saved['background_id'],
            'items' => array_values(array_filter($items, static fn ($item) => !in_array($item['key'], [$flowerKey, $potKey], true))),
            'delete_flowers' => [(int) $flowerId], 'delete_items' => [$pot],
        ]);
        requireReleaseState(!collect($saved['items'])->contains('key', $flowerKey)
            && !collect($saved['items'])->contains('key', $potKey)
            && DB::table('fan_garden_flowers')->where('idx', $flowerId)->whereNotNull('deleted_at')->exists()
            && DB::table('fan_garden_inventory')->where('idx', $pot)->whereNotNull('deleted_at')->exists(),
            'The flower or pot deletion did not persist inside the test transaction.');
    } finally {
        DB::rollBack();
    }
}

try {
    [, $phase, $snapshot] = $argv;
    requireReleaseState(in_array($phase, ['before', 'intermediate', 'after'], true), 'Unknown verification phase.');
    $schema = DB::connection()->getSchemaBuilder();
    $hasObsoleteColumn = $schema->hasColumn('fan_garden_flowers', 'pot_inventory_idx');
    requireReleaseState($hasObsoleteColumn === ($phase !== 'after'), 'Unexpected flower-pot schema state.');
    $actual = gardenFingerprint();
    if ($phase === 'before') {
        requireReleaseState(!DB::table('fan_garden_flowers')->whereNotNull('pot_inventory_idx')->exists(),
            'The verified rollback baseline requires zero existing flower-pot links.');
        requireReleaseState(file_put_contents($snapshot, json_encode($actual, JSON_THROW_ON_ERROR)) !== false,
            'Could not save the pre-release record fingerprints.');
    } else {
        requireReleaseState($actual === json_decode(file_get_contents($snapshot), true, 512, JSON_THROW_ON_ERROR),
            'An existing garden record or vote changed during deployment.');
        $itemColumn = collect($schema->getColumns('fan_garden_flowers'))->firstWhere('name', 'item_idx');
        requireReleaseState($itemColumn !== null && !$itemColumn['nullable'], 'Flower catalog reference must be required.');
        $foreignKeys = collect($schema->getForeignKeys('fan_garden_flowers'));
        $itemKey = $foreignKeys->firstWhere('name', 'fk_fg_flowers_item');
        requireReleaseState($itemKey !== null && $itemKey['foreign_table'] === 'fan_garden_items'
            && $itemKey['columns'] === ['item_idx'] && $itemKey['foreign_columns'] === ['idx'],
            'Flower catalog foreign key is missing or incorrect.');
        if ($phase === 'after') {
            requireReleaseState(!$foreignKeys->contains('name', 'fk_fg_flowers_5')
                && !collect($schema->getIndexes('fan_garden_flowers'))->contains('name', 'uq_fg_flower_pot'),
                'Obsolete flower-pot key or index remains.');
        }
        $garden = $app->make(FanGarden::class);
        $catalog = $garden->systemItems();
        requireReleaseState($catalog->count() === 5, 'Built-in flowers or seed are missing.');
        $pot = DB::table('fan_garden_items')->where('item_code', 'system-pot')->first();
        requireReleaseState($pot?->item_type === 'placeable' && $pot->category_code === 'pots', 'Independent pot is missing.');
        if ($phase === 'after') {
            foreach ($catalog->push($pot) as $item) {
                requireReleaseState(is_file(public_path($item->image_path)), 'A built-in garden image is missing.');
            }
        }
        requireReleaseState($app['router']->getRoutes()->getByName('fan-garden.plant') !== null,
            'The planting route is unavailable.');
        $owner = DB::table('fan_gardens')->orderBy('idx')->value('member_idx')
            ?? DB::table('members')->where('status', 'active')->orderBy('idx')->value('idx');
        if ($owner !== null) {
            $garden->read((int) $owner, true);
            $garden->topVoted((int) $owner);
        }
        if ($phase === 'after') {
            exerciseGarden($garden, (int) $pot->idx);
            requireReleaseState(gardenFingerprint() === $actual, 'Garden smoke-test data was not rolled back.');
            fwrite(STDOUT, "Planting, independent placement, editing, saving and deletion verified; test rows rolled back.\n");
        }
    }
    fwrite(STDOUT, "Fan Garden verification passed ($phase).\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error instanceof RuntimeException && !$error instanceof PDOException
        ? $error->getMessage()."\n"
        : "Fan Garden verification failed. Inspect the application and database during maintenance.\n");
    exit(1);
}
