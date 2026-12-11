<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    [, $phase, $snapshotPath] = $argv;
    if (! in_array($phase, ['before', 'after'], true)) {
        throw new RuntimeException('Invalid verification phase.');
    }

    $patch = '20261211_001_add_quiz_language_code.sql';
    $record = DB::table('schema_patch_history')->where('patch_name', $patch)->first();
    $column = DB::table('information_schema.columns')->whereRaw('table_schema = DATABASE()')
        ->where('table_name', 'quizzes')->where('column_name', 'language_code')
        ->first(['data_type', 'character_maximum_length', 'character_set_name', 'collation_name', 'is_nullable', 'column_comment']);
    if ($phase === 'before' && ($record !== null || $column !== null)) {
        throw new RuntimeException('Quiz language patch is already present.');
    }
    if ($phase === 'after') {
        $path = is_file(__DIR__.'/'.$patch) ? __DIR__.'/'.$patch : base_path('sql/patches/'.$patch);
        $checksum = hash_file('sha256', $path);
        if (! $record || ! $checksum || ! str_contains((string) $record->notes, $checksum)
            || $column?->data_type !== 'varchar' || (int) $column->character_maximum_length !== 10
            || $column->character_set_name !== 'ascii' || $column->collation_name !== 'ascii_bin'
            || $column->is_nullable !== 'YES' || ! str_contains((string) $column->column_comment, '원문 언어')) {
            throw new RuntimeException('Quiz language column or patch checksum differs from the reviewed patch.');
        }
    }

    $snapshot = [];
    foreach (['members', 'idol_votes', 'heart_histories', 'fan_posts', 'quizzes',
        'quiz_questions', 'quiz_question_choices', 'quiz_attempts', 'quiz_attempt_answers'] as $table) {
        $query = DB::table($table);
        if ($table === 'quizzes') {
            $query->select(['idx', 'member_idx', 'actor_member_idx', 'title', 'idol_idx',
                'cover_image_path', 'question_count', 'quiz_version', 'deleted_at', 'created_at', 'updated_at']);
        }
        $order = $table === 'quiz_question_choices' ? ['question_idx', 'choice_order']
            : ($table === 'quiz_attempt_answers' ? ['attempt_idx', 'question_idx'] : ['idx']);
        foreach ($order as $columnName) $query->orderBy($columnName);
        $hash = hash_init('sha256');
        foreach ($query->cursor() as $row) {
            hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR));
        }
        $snapshot[$table] = ['count' => DB::table($table)->count(), 'hash' => hash_final($hash)];
    }

    if ($phase === 'before') {
        if (file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Could not write preservation snapshot.');
        }
    } else {
        $before = json_decode(file_get_contents($snapshotPath), true, 512, JSON_THROW_ON_ERROR);
        if ($before !== $snapshot || DB::table('quizzes')->whereNotNull('language_code')->exists()) {
            throw new RuntimeException('Quiz patch changed application rows or assigned legacy languages.');
        }
    }

    fwrite(STDOUT, "Quiz language $phase verification passed.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Quiz language verification failed: '.$exception->getMessage()."\n");
    exit(1);
}
