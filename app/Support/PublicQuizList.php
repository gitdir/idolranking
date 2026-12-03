<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PublicQuizList
{
    public static function query(): Builder
    {
        return DB::table('quizzes as quiz')
            ->join('members as creator', 'creator.idx', '=', 'quiz.member_idx')
            ->leftJoin('idols as idol', 'idol.idx', '=', 'quiz.idol_idx')
            ->whereNull('quiz.deleted_at');
    }
}
