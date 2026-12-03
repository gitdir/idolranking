<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $phase = $argv[1] ?? '';
    $snapshot = $argv[2] ?? '';
    $patch = '20261203_003_add_fan_post_cover_exclusion.sql';
    $recorded = DB::table('schema_patch_history')->where('patch_name', $patch)->exists();
    $column = DB::table('information_schema.columns')->where('table_schema', DB::connection()->getDatabaseName())
        ->where('table_name', 'fan_posts')->where('column_name', 'is_cover_excluded')
        ->first(['COLUMN_TYPE as type', 'IS_NULLABLE as nullable', 'COLUMN_DEFAULT as default_value']);

    $counts = [];
    foreach (['fan_posts', 'fan_post_likes', 'members'] as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    if ($phase === 'before' && ! $recorded && $column === null) {
        if (file_put_contents($snapshot, json_encode($counts, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Snapshot could not be written.');
        }
    } elseif ($phase === 'after' && $recorded && $column?->type === 'tinyint(1)'
        && $column->nullable === 'NO' && (string) $column->default_value === '0'
        && ! DB::table('fan_posts')->where('is_cover_excluded', '<>', 0)->exists()
        && $counts === json_decode(file_get_contents($snapshot), true, flags: JSON_THROW_ON_ERROR)) {
        fwrite(STDOUT, "Cover exclusion schema and preserved row counts verified.\n");
    } else {
        throw new RuntimeException('Unexpected schema or data state.');
    }
} catch (Throwable) {
    fwrite(STDERR, "Cover exclusion release verification failed.\n");
    exit(1);
}
