<?php

use App\Support\AutomaticFanPostLikes;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

/*
 * 예약 작업 관리 안내
 * - Hostinger에는 `artisan schedule:run` 크론 하나만 두고, 개별 작업은 이 파일에 등록합니다.
 * - 새 작업은 실행 주기와 함께 아래에 추가하세요. 복잡한 처리 로직은 Artisan 명령 클래스에 둡니다.
 * - 이름 지정과 `withoutOverlapping()`을 적용하고, 시간대가 중요하면 `timezone()`도 지정합니다.
 * - 등록된 작업과 다음 실행 시각은 `php artisan schedule:list`로 확인할 수 있습니다.
 */

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('fan-garden:expire', function (): void {
    $this->info('Expired garden items: '.app(\App\Support\FanGarden::class)->expire());
})->purpose('Expire activated Fan Garden inventory');

// 매일 03:20: 보관 기간(기본 90일)이 지난 member_access_logs 상세 기록을 삭제합니다.
// 보관 일수는 tracking.access_log_retention_days 설정으로 바꿀 수 있으며, 장기 방문자 집계 데이터는 삭제하지 않습니다.
Schedule::call(function (): void {
    if (Schema::hasTable('member_access_logs')) {
        // Detailed operational logs expire; long-term visitor aggregates remain untouched.
        DB::table('member_access_logs')
            ->where('created_at', '<', now()->subDays((int) config('tracking.access_log_retention_days', 90)))
            ->delete();
    }
})->dailyAt('03:20')->timezone(\App\Support\BusinessTime::ZONE)->name('member-access-log-retention')->withoutOverlapping();

Schedule::command('dummy-members:create-weekly')->mondays()->at('04:00')
    ->timezone(\App\Support\BusinessTime::ZONE)->name('dummy-member-weekly-creation')->withoutOverlapping();

// 매주 월요일 00:05 (한국 시간): 지난주의 참여 완료 수 기준 상위 3개 퀴즈를 정산합니다.
// 각 퀴즈 제작자에게 보상 설정에 따른 하트를 지급하고 결과를 기록합니다.
// 실제 처리 로직은 app/Console/Commands/SettleQuizWeeklyRanking.php에 있습니다.
Schedule::command('quizzes:settle-weekly-ranking')->mondays()->at('00:05')
    ->timezone(\App\Support\BusinessTime::ZONE)->name('quiz-weekly-ranking-settlement')->when(fn (): bool => (bool) config('features.quizzes'))->withoutOverlapping();

// One scheduler process runs all minute tasks in order, sharing its Laravel DB connection.
// Run quick local work first so bounded external collection cannot delay voting or publishing.
Schedule::call(static function (): bool {
    $allSucceeded = true;
    try {
        app(AutomaticFanPostLikes::class)->run();
    } catch (\Throwable $exception) {
        Log::error('Scheduled fan post like failed.', ['exception' => $exception::class]);
        $allSucceeded = false;
    }

    foreach ([
        'fan-posts:publish-queued',
        'fan-posts:boost-views',
        'dummy-members:auto-vote',
        'fan-garden:expire',
        'fan-posts:collect-instagram',
        'fan-posts:collect-youtube',
        'fan-posts:collect-communities',
    ] as $command) {
        try {
            if (Artisan::call($command) !== 0) {
                Log::warning('Scheduled command failed.', ['command' => $command]);
                $allSucceeded = false;
            }
        } catch (\Throwable $exception) {
            Log::error('Scheduled command threw an exception.', [
                'command' => $command, 'exception' => $exception::class,
            ]);
            $allSucceeded = false;
        }
    }

    return $allSucceeded;
})->everyMinute()->name('minute-automation')->withoutOverlapping();
