<?php

namespace App\Http\Controllers;

use App\Support\Countries;
use App\Support\AdminActivityLogger;
use App\Support\AttendanceMission;
use App\Support\FanPostLanguages;
use App\Support\ManagedImageStorage;
use App\Support\PublicRssFeed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AttendanceController extends Controller
{
    public function index(Request $request)
    {
        $member = $request->attributes->get('activityMember');
        $currentMember = $request->attributes->get('currentMember');
        $isAdmin = (int) ($currentMember?->member_level ?? 0) === 10 && (int) ($currentMember?->is_dummy ?? 0) === 0;
        $supportsDeletion = Schema::hasColumn('daily_check_ins', 'deleted_at');
        $deletedAt = $supportsDeletion ? 'check_in.deleted_at' : DB::raw('NULL AS deleted_at');
        $today = \App\Support\BusinessTime::today();
        [$todayStart, $tomorrowStart] = \App\Support\BusinessTime::day();
        $todayCheckIn = $member === null ? null : DB::table('daily_check_ins as check_in')
            ->where('member_idx', $member->idx)
            ->where(fn ($query) => $query->where('check_in_date', $today)
                ->orWhere(fn ($legacy) => $legacy->where('created_at', '>=', $todayStart)->where('created_at', '<', $tomorrowStart)))
            ->orderByDesc('created_at')->first(['content', 'language_code', 'awarded_hearts', $deletedAt, 'check_in_date']);
        if ($todayCheckIn !== null) {
            if ($todayCheckIn->deleted_at !== null) {
                $todayCheckIn->content = '';
                $todayCheckIn->reward_awarded = false;
            }
            $reward = DB::table('heart_histories')
                ->where('member_idx', $member->idx)
                ->where('reason', 'daily_attendance')
                ->where('operation_key', 'daily_attendance:'.$member->idx.':'.$todayCheckIn->check_in_date)
                ->first(['amount']);
            $todayCheckIn->reward_awarded = $reward !== null && $todayCheckIn->deleted_at === null;
            if ($reward !== null && $todayCheckIn->deleted_at === null) {
                $todayCheckIn->awarded_hearts = (int) $reward->amount;
            }
        }
        $checkInEnabled = (bool) DB::table('heart_reward_settings')
            ->where('action_code', 'daily_attendance')->value('is_enabled');

        $checkIns = $this->checkIns($supportsDeletion, $isAdmin)
            ->select([
                'check_in.idx', 'check_in.content', 'check_in.language_code', 'check_in.awarded_hearts', 'check_in.created_at',
                'check_in.member_idx', 'check_in.check_in_date', $deletedAt,
                'member.member_code', 'member.nickname', 'member.member_level', 'member.country_code', 'member.profile_image_path',
            ])
            ->orderByDesc('check_in.created_at')->orderByDesc('check_in.idx')
            ->paginate(24);
        $operationKeys = $checkIns->getCollection()->map(
            fn (object $checkIn): string => 'daily_attendance:'.$checkIn->member_idx.':'.$checkIn->check_in_date
        );
        $rewardAmounts = $operationKeys->isEmpty() ? collect() : DB::table('heart_histories')
            ->where('reason', 'daily_attendance')->whereIn('operation_key', $operationKeys)
            ->pluck('amount', 'operation_key');

        $checkIns->through(function ($checkIn) use ($rewardAmounts, $currentMember) {
                $operationKey = 'daily_attendance:'.$checkIn->member_idx.':'.$checkIn->check_in_date;
                $rewardAwarded = $checkIn->deleted_at === null && $rewardAmounts->has($operationKey);

                return [
                    'idx' => (int) $checkIn->idx,
                    'member_code' => $checkIn->member_code,
                    'nickname' => $checkIn->nickname,
                    'can_suspend' => (int) ($currentMember?->member_level ?? 0) === 10
                        && (int) ($currentMember?->is_dummy ?? 0) === 0
                        && (int) $checkIn->member_level !== 10
                        && (int) $checkIn->member_idx !== (int) $currentMember->idx,
                    'member_url' => route('member.fan-posts', ['member_code' => $checkIn->member_code]),
                    'profile_image_url' => ManagedImageStorage::publicUrl($checkIn->profile_image_path),
                    'country_name' => Countries::localizedName($checkIn->country_code, app()->getLocale()),
                    'country_code' => $checkIn->country_code,
                    'language_code' => FanPostLanguages::canonicalCode($checkIn->language_code),
                    'content' => $checkIn->content,
                    'reward_awarded' => $rewardAwarded,
                    'awarded_hearts' => $rewardAwarded ? (int) $rewardAmounts->get($operationKey) : null,
                    'created_at' => $checkIn->created_at,
                    'deleted_at' => $checkIn->deleted_at,
                ];
            });

        return view('attendance.index', [
            'member' => $member,
            'todayCheckIn' => $todayCheckIn,
            'checkInEnabled' => $checkInEnabled,
            'checkIns' => $checkIns,
            'showDelete' => $isAdmin && $supportsDeletion,
            'seo' => [
                'title' => __('ui.attendance_title').' | IdolRanking',
                'description' => __('ui.attendance_description'),
                'url' => route('admin.attendance.index'),
                'robots' => 'noindex, nofollow',
            ],
        ]);
    }

    public function destroy(Request $request, string $idx)
    {
        abort_unless(Schema::hasColumn('daily_check_ins', 'deleted_at'), 503);
        $suspend = $request->routeIs('admin.attendance.suspend');
        $adminIdx = (int) $request->attributes->get('currentMember')->idx;
        DB::transaction(function () use ($idx, $adminIdx, $suspend): void {
            $ownerIdx = DB::table('daily_check_ins')->where('idx', $idx)->value('member_idx');
            abort_if($ownerIdx === null, 404);

            // Match the lock order used by check-in rewards and other Heart operations.
            $member = DB::table('members')->where('idx', $ownerIdx)->lockForUpdate()
                ->first(['idx', 'heart_balance', 'member_level']);
            abort_if($member === null, 404);
            abort_if($suspend && ((int) $member->member_level === 10 || (int) $member->idx === $adminIdx), 403);
            $checkIn = DB::table('daily_check_ins')->where('idx', $idx)->lockForUpdate()
                ->first(['idx', 'member_idx', 'check_in_date', 'awarded_hearts', 'deleted_at']);
            abort_if($checkIn === null || $checkIn->deleted_at !== null, 404);

            $reward = DB::table('heart_histories')
                ->where('member_idx', $member->idx)->where('reason', 'daily_attendance')
                ->where('operation_key', 'daily_attendance:'.$member->idx.':'.$checkIn->check_in_date)
                ->first(['idx', 'amount']);
            abort_if($reward === null && (int) $checkIn->awarded_hearts > 0, 409);

            $bonus = DB::table('heart_histories')->where('member_idx', $member->idx)
                ->where('reason', AttendanceMission::BONUS)
                ->where('operation_key', AttendanceMission::BONUS.':'.$member->idx.':'.$checkIn->check_in_date)
                ->first(['idx', 'amount']);
            $balance = (int) $member->heart_balance;
            // 삭제하는 출석에 연결된 지급액만 원본 이력별로 회수한다.
            foreach (['daily_attendance_reversal' => $reward, 'attendance_bonus_reversal' => $bonus] as $reason => $original) {
                if ($original === null) {
                    continue;
                }
                abort_if(DB::table('heart_histories')->where('reversal_of_history_idx', $original->idx)->exists(), 409);
                $balance -= (int) $original->amount;
                DB::table('members')->where('idx', $member->idx)
                    ->update(['heart_balance' => $balance, 'updated_at' => now('UTC')]);
                DB::table('heart_histories')->insert([
                    'member_idx' => $member->idx, 'amount' => -(int) $original->amount,
                    'balance_after' => $balance, 'reason' => $reason,
                    'vote_idx' => null, 'comment_idx' => null,
                    'reversal_of_history_idx' => $original->idx,
                    'operation_key' => $reason.':'.$checkIn->idx,
                    'actor_member_idx' => $adminIdx, 'memo' => 'Administrator deleted Daily Check-in',
                    'created_at' => now('UTC'),
                ]);
            }

            DB::table('daily_check_ins')->where('idx', $idx)
                ->update(['deleted_at' => now('UTC'), 'updated_at' => now('UTC')]);
            if ($suspend) {
                DB::table('members')->where('idx', $member->idx)->update(['status' => 'suspended', 'updated_at' => now('UTC')]);
                DB::afterCommit([PublicRssFeed::class, 'invalidate']);
                AdminActivityLogger::record($adminIdx, 'member_restricted', 'member', (int) $member->idx,
                    'Daily Check-in '.$idx.' deleted', 'Check-in and account suspended');
            }
            AdminActivityLogger::record($adminIdx, 'daily_check_in_deleted', 'daily_check_in', (int) $idx,
                null, '출석 글 삭제 및 하트 '.number_format((int) ($reward->amount ?? 0) + (int) ($bonus->amount ?? 0)).'개 회수');
        });

        return redirect()->route('admin.attendance.index')->with('attendance_deleted', __('ui.attendance_delete_success'));
    }

    public function translation(Request $request, string $idx)
    {
        $targetLanguage = $request->query('language', app()->getLocale());
        if (!is_string($targetLanguage) || !array_key_exists($targetLanguage, config('locales.public', []))) {
            return $this->translationError('translation_target_invalid', 422);
        }

        $supportsDeletion = Schema::hasColumn('daily_check_ins', 'deleted_at');
        $checkIn = $this->checkIns($supportsDeletion)->where('check_in.idx', $idx)
            ->first(['check_in.content', 'check_in.language_code']);
        if ($checkIn === null) {
            return $this->translationError('attendance_not_found', 404);
        }

        $sourceLanguage = FanPostLanguages::canonicalCode($checkIn->language_code);
        if ($sourceLanguage === null) {
            return $this->translationError('translation_unavailable', 404);
        }
        if ($sourceLanguage === $targetLanguage || $checkIn->content === '') {
            return $this->translationResponse($checkIn->content, $targetLanguage);
        }

        // Hash the exact stored message; even whitespace changes make the cache stale.
        $sourceHash = hash('sha256', $checkIn->content);
        $cached = $this->validTranslation($idx, $sourceLanguage, $targetLanguage, $sourceHash);
        if ($cached !== null) {
            return $this->translationResponse($cached->translated_content, $targetLanguage);
        }

        $lock = Cache::lock('attendance-translation:'.hash('sha256', $idx.'|'.$sourceLanguage.'|'.$targetLanguage.'|'.$sourceHash), 60);
        if (!$lock->get()) {
            return $this->translationError('translation_retry', 503);
        }

        try {
            // Recheck after acquiring the lock so concurrent requests share the saved result.
            $cached = $this->validTranslation($idx, $sourceLanguage, $targetLanguage, $sourceHash);
            if ($cached !== null) {
                return $this->translationResponse($cached->translated_content, $targetLanguage);
            }

            $apiKey = config('services.google_translate.api_key');
            if (!is_string($apiKey) || trim($apiKey) === '') {
                Log::warning('Daily Check-in translation is missing its API key.', ['failure_category' => 'missing_api_key']);
                return $this->translationError('translation_error', 503);
            }

            try {
                $response = Http::asJson()->withQueryParameters(['key' => $apiKey])
                    ->connectTimeout(3)->timeout(10)
                    ->post('https://translation.googleapis.com/language/translate/v2', [
                        'q' => $checkIn->content,
                        'source' => $sourceLanguage,
                        'target' => $targetLanguage,
                        'format' => 'text',
                    ]);
            } catch (\Throwable $exception) {
                Log::warning('Daily Check-in translation transport failed.', [
                    'failure_category' => 'transport_error',
                    'exception_type' => class_basename($exception),
                    'source_language' => $sourceLanguage,
                    'target_language' => $targetLanguage,
                ]);
                return $this->translationError('translation_error', 503);
            }

            $translatedContent = $response->json('data.translations.0.translatedText');
            if (!$response->successful() || !is_string($translatedContent) || $translatedContent === '') {
                Log::warning('Daily Check-in translation returned an unusable response.', [
                    'failure_category' => $response->successful() ? 'invalid_response' : 'http_error',
                    'http_status' => $response->status(),
                    'source_language' => $sourceLanguage,
                    'target_language' => $targetLanguage,
                ]);
                return $this->translationError('translation_error', 503);
            }

            $saved = DB::transaction(function () use ($idx, $sourceLanguage, $targetLanguage, $sourceHash, $translatedContent, $supportsDeletion): bool {
                $current = $this->checkIns($supportsDeletion)->where('check_in.idx', $idx)->lockForUpdate()
                    ->first(['check_in.content', 'check_in.language_code']);
                if ($current === null || FanPostLanguages::canonicalCode($current->language_code) !== $sourceLanguage
                    || !hash_equals($sourceHash, hash('sha256', $current->content))) {
                    return false;
                }

                $now = now('UTC');
                DB::table('daily_check_in_translations')->updateOrInsert(
                    [
                        'daily_check_in_idx' => $idx,
                        'source_language_code' => $sourceLanguage,
                        'target_language_code' => $targetLanguage,
                    ],
                    [
                        'translated_content' => $translatedContent,
                        'source_hash' => $sourceHash,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );

                return true;
            });

            return $saved
                ? $this->translationResponse($translatedContent, $targetLanguage)
                : $this->translationError('translation_error', 503);
        } finally {
            $lock->release();
        }
    }

    private function checkIns(bool $supportsDeletion, bool $includeDeleted = false)
    {
        return DB::table('daily_check_ins as check_in')
            ->join('members as member', 'member.idx', '=', 'check_in.member_idx')
            ->where(function ($query) use ($supportsDeletion, $includeDeleted): void {
                $query->where(function ($public) use ($supportsDeletion): void {
                    $public->where('member.member_level', '>', 0)->where('member.status', 'active')->whereNull('member.deleted_at');
                    if ($supportsDeletion) {
                        $public->whereNull('check_in.deleted_at');
                    }
                });
                if ($supportsDeletion && $includeDeleted) {
                    $query->orWhereNotNull('check_in.deleted_at');
                }
            });
    }

    private function validTranslation(string $idx, string $sourceLanguage, string $targetLanguage, string $sourceHash): ?object
    {
        $translation = DB::table('daily_check_in_translations')
            ->where('daily_check_in_idx', $idx)->where('source_language_code', $sourceLanguage)
            ->where('target_language_code', $targetLanguage)
            ->first(['translated_content', 'source_hash']);

        return $translation !== null && hash_equals($sourceHash, $translation->source_hash) ? $translation : null;
    }

    private function translationResponse(string $content, string $targetLanguage)
    {
        return response()->json([
            'success' => true,
            'data' => ['content' => $content, 'language_code' => $targetLanguage],
        ])->header('Cache-Control', 'no-store');
    }

    private function translationError(string $code, int $status)
    {
        $key = match ($code) {
            'translation_target_invalid' => 'ui.translation_target_invalid',
            'translation_unavailable' => 'ui.translation_unavailable',
            'attendance_not_found' => 'ui.attendance_not_found',
            default => 'ui.attendance_translation_error',
        };

        return response()->json([
            'success' => false,
            'code' => $code,
            'message' => __($key),
        ], $status)->header('Cache-Control', 'no-store');
    }
}
