<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        config(['services.google_translate.api_key' => null]);
        Http::preventStrayRequests();

        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT UNIQUE, email TEXT, nickname TEXT, country_code TEXT, profile_image_path TEXT, heart_balance INTEGER DEFAULT 0, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT 'active', deleted_at TEXT, updated_at TEXT)");
        DB::statement("CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT ('test-' || lower(hex(randomblob(8)))), status TEXT DEFAULT 'active')");
        DB::statement("CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY, fan_post_code TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT ('Fp' || hex(randomblob(5))), member_idx INTEGER, idol_idx INTEGER, status TEXT, deleted_at TEXT)");
        DB::statement('CREATE TABLE fan_post_likes (fan_post_idx INTEGER, member_idx INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE daily_check_ins (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER NOT NULL, actor_member_idx INTEGER NOT NULL, language_code TEXT, content TEXT NOT NULL, awarded_hearts INTEGER NOT NULL, check_in_date TEXT NOT NULL, mission_day INTEGER, created_at TEXT, updated_at TEXT, deleted_at TEXT, UNIQUE (member_idx, check_in_date))');
        DB::statement('CREATE TABLE daily_check_in_translations (idx INTEGER PRIMARY KEY AUTOINCREMENT, daily_check_in_idx INTEGER NOT NULL, source_language_code TEXT NOT NULL, target_language_code TEXT NOT NULL, translated_content TEXT NOT NULL, source_hash TEXT NOT NULL, created_at TEXT, updated_at TEXT, UNIQUE (daily_check_in_idx, source_language_code, target_language_code))');
        DB::statement('CREATE TABLE heart_reward_settings (idx INTEGER PRIMARY KEY AUTOINCREMENT, action_code TEXT UNIQUE, heart_amount INTEGER, min_heart_amount INTEGER, max_heart_amount INTEGER, daily_limit INTEGER, is_enabled INTEGER, updated_at TEXT)');
        DB::statement('CREATE TABLE heart_histories (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER, amount INTEGER, balance_after INTEGER, reason TEXT, vote_idx INTEGER, comment_idx INTEGER, reversal_of_history_idx INTEGER UNIQUE, operation_key TEXT UNIQUE, actor_member_idx INTEGER, memo TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE admin_activity_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE partner_banners (idx INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, image_path TEXT, target_url TEXT, heart_reward INTEGER DEFAULT 10, reward_enabled INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, display_order INTEGER DEFAULT 0, starts_at TEXT, ends_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE partner_banner_clicks (idx INTEGER PRIMARY KEY AUTOINCREMENT, banner_idx INTEGER NOT NULL, member_idx INTEGER NULL, clicked_at TEXT NOT NULL)');
        DB::table('heart_reward_settings')->insert([
            'action_code' => 'daily_attendance', 'heart_amount' => 10, 'min_heart_amount' => 10,
            'max_heart_amount' => 10, 'daily_limit' => 1, 'is_enabled' => 1,
        ]);
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'PublicMemberCode1', 'email' => 'one@example.test', 'nickname' => 'public_fan', 'country_code' => 'KR', 'status' => 'active'],
            ['idx' => 2, 'member_code' => 'HiddenMemberCode2', 'email' => 'two@example.test', 'nickname' => 'hidden_fan', 'country_code' => 'US', 'status' => 'inactive'],
        ]);
    }

    private function getAdminFeed(array $query = []): \Illuminate\Testing\TestResponse
    {
        DB::table('members')->insertOrIgnore(['idx' => 99, 'member_code' => 'AttendanceAdmin99',
            'nickname' => 'Attendance admin', 'member_level' => 10]);

        return $this->withSession(['member_idx' => 99])->get(route('admin.attendance.index', $query));
    }

    private function addCheckIn(int $memberIdx, string $content, string $language = 'en', ?string $date = null, ?string $createdAt = null): int
    {
        $checkInIdx = (int) DB::table('daily_check_ins')->insertGetId([
            'member_idx' => $memberIdx,
            'actor_member_idx' => $memberIdx,
            'language_code' => $language,
            'content' => $content,
            'awarded_hearts' => 17,
            'check_in_date' => $date ?? '2026-10-16',
            'created_at' => $createdAt ?? now('UTC'),
            'updated_at' => $createdAt ?? now('UTC'),
        ]);
        DB::table('heart_histories')->insert([
            'member_idx' => $memberIdx, 'amount' => 17, 'balance_after' => 17,
            'reason' => 'daily_attendance', 'operation_key' => 'daily_attendance:'.$memberIdx.':'.($date ?? '2026-10-16'),
            'actor_member_idx' => $memberIdx, 'created_at' => $createdAt ?? now('UTC'),
        ]);

        return $checkInIdx;
    }

    public function test_admin_can_delete_check_in_and_suspend_author_atomically(): void
    {
        DB::table('members')->insert(['idx' => 3, 'member_code' => 'AdminCheckIn3', 'email' => 'admin@example.test',
            'nickname' => 'admin', 'member_level' => 10, 'status' => 'active']);
        $idx = $this->addCheckIn(1, 'Suspend this author');
        $this->withSession(['member_idx' => 1])->delete(route('admin.attendance.suspend', $idx))->assertForbidden();
        $this->assertSame('active', DB::table('members')->where('idx', 1)->value('status'));
        $this->withSession(['member_idx' => 3])->get(route('admin.attendance.index'))->assertOk()
            ->assertSee(route('admin.attendance.suspend', $idx));
        $this->delete(route('admin.attendance.suspend', $idx))->assertRedirect(route('admin.attendance.index'));
        $this->assertDatabaseHas('members', ['idx' => 1, 'status' => 'suspended', 'heart_balance' => -17]);
        $this->assertNotNull(DB::table('daily_check_ins')->where('idx', $idx)->value('deleted_at'));
        $this->assertDatabaseHas('heart_histories', ['member_idx' => 1, 'reason' => 'daily_attendance_reversal', 'amount' => -17]);
    }

    public function test_admin_deletion_reverses_exact_reward_and_allows_negative_balance_once(): void
    {
        DB::table('members')->insert(['idx' => 3, 'member_code' => 'AdminCheckIn3', 'email' => 'admin@example.test',
            'nickname' => 'admin', 'country_code' => 'KR', 'member_level' => 10, 'status' => 'active']);
        $idx = $this->addCheckIn(1, 'Remove this check-in', 'en', \App\Support\BusinessTime::today());
        DB::table('members')->where('idx', 1)->update(['heart_balance' => 0]);

        $this->get(route('attendance'))->assertRedirect(route('my-page', ['tab' => 'attendance']).'#my-page-lower-tabs');
        $this->withSession(['member_idx' => 1])->get(route('admin.attendance.index'))->assertForbidden();
        $this->withSession(['member_idx' => 1])->delete(route('admin.attendance.destroy', $idx))->assertForbidden();
        $this->withSession(['member_idx' => 3])->get(route('admin.attendance.index'))->assertOk()
            ->assertSee('attendance-admin-delete', false)->assertSee('return confirm(', false);
        $this->withSession(['member_idx' => 3])->delete(route('admin.attendance.destroy', $idx))->assertRedirect(route('admin.attendance.index'));
        $this->assertSame(-17, (int) DB::table('members')->where('idx', 1)->value('heart_balance'));
        $this->assertDatabaseHas('heart_histories', ['member_idx' => 1, 'amount' => -17,
            'balance_after' => -17, 'reason' => 'daily_attendance_reversal']);
        $this->assertNotNull(DB::table('daily_check_ins')->where('idx', $idx)->value('deleted_at'));
        $adminFeed = $this->withSession(['member_idx' => 3])->get(route('admin.attendance.index'))->assertOk()
            ->assertSee('Remove this check-in')->assertSee('attendance-card--deleted', false)
            ->assertSee(__('ui.attendance_deleted_badge', [], 'ko'))->assertDontSee('attendance-admin-delete', false)->assertDontSee('+17');
        $this->assertSame(1, $adminFeed->viewData('checkIns')->total());
        $this->getJson(route('attendance.translation', ['idx' => $idx, 'language' => 'en']))->assertNotFound();
        $this->withSession(['member_idx' => 3])->delete(route('admin.attendance.destroy', $idx))->assertNotFound();
        $this->withSession(['member_idx' => 1])->postJson(route('get-hearts.daily-check-in'), ['content' => 'Retry', 'language_code' => 'en'])
            ->assertConflict()->assertJsonPath('data.card_html', null)->assertJsonPath('data.reward_awarded', false);
        $this->flushSession();
        $this->get(route('attendance'))->assertRedirect(route('my-page', ['tab' => 'attendance']).'#my-page-lower-tabs');
        $this->assertDatabaseCount('daily_check_ins', 1);
        $this->assertSame(2, DB::table('heart_histories')->count());
    }

    public function test_attendance_page_and_submission_work_before_the_soft_delete_patch(): void
    {
        DB::statement('ALTER TABLE daily_check_ins DROP COLUMN mission_day');
        DB::statement('ALTER TABLE daily_check_ins DROP COLUMN deleted_at');
        DB::table('members')->insert(['idx' => 3, 'member_code' => 'AdminCheckIn3', 'nickname' => 'admin', 'member_level' => 10]);
        $idx = $this->addCheckIn(1, 'Legacy schema post');

        $this->withSession(['member_idx' => 3])->get(route('admin.attendance.index'))->assertOk()->assertSee('Legacy schema post');
        $this->withSession(['member_idx' => 3])->get(route('admin.attendance.index'))->assertOk()->assertDontSee('attendance-admin-delete', false);
        $this->delete(route('admin.attendance.destroy', $idx))->assertServiceUnavailable();
        $this->postJson(route('get-hearts.daily-check-in'), [
            'content' => 'Mission check-in', 'language_code' => 'en', 'return_to_mission' => '1',
        ])->assertConflict();
        $this->assertDatabaseCount('daily_check_ins', 1);
        $this->assertDatabaseCount('heart_histories', 1);
        $this->postJson(route('get-hearts.daily-check-in'), ['content' => 'Admin check-in', 'language_code' => 'en'])
            ->assertOk()->assertJsonPath('data.reward_awarded', true)->assertJsonPath('data.amount', 10);
    }

    public function test_reversal_uses_original_reward_for_sufficient_insufficient_and_already_negative_balances(): void
    {
        DB::table('members')->insert(['idx' => 3, 'member_code' => 'AdminCheckIn3', 'email' => 'admin@example.test',
            'nickname' => 'admin', 'country_code' => 'KR', 'member_level' => 10, 'status' => 'active']);
        foreach ([30 => 13, 5 => -12, -4 => -21] as $before => $expected) {
            $idx = $this->addCheckIn(1, 'Reward to reverse '.$before, 'en', '2026-10-'.(16 + count(DB::table('daily_check_ins')->get())));
            DB::table('members')->where('idx', 1)->update(['heart_balance' => $before]);
            $this->withSession(['member_idx' => 3])->delete(route('admin.attendance.destroy', $idx))->assertRedirect(route('admin.attendance.index'));
            $this->assertSame($expected, (int) DB::table('members')->where('idx', 1)->value('heart_balance'));
            $original = DB::table('heart_histories')->where('operation_key', 'daily_attendance:1:'.DB::table('daily_check_ins')->where('idx', $idx)->value('check_in_date'))->first();
            $this->assertDatabaseHas('heart_histories', ['reversal_of_history_idx' => $original->idx, 'amount' => -17, 'balance_after' => $expected]);
        }
    }

    public function test_admin_feed_hides_unavailable_members_and_paginates_newest_first(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->addCheckIn(1, 'Public message '.$i, 'en', now('UTC')->subDays($i)->toDateString(), now('UTC')->subDays($i));
        }
        $this->addCheckIn(2, 'Private member message', 'en', '2025-01-01');

        $feedResponse = $this->getAdminFeed();
        $feedResponse
            ->assertOk()->assertSee('Public message 0')
            ->assertSee('<html lang="ko">', false)
            ->assertSee('<link rel="canonical" href="'.route('admin.attendance.index').'">', false)
            ->assertDontSee('class="drawer-category-link header-attendance"', false)
            ->assertDontSee('Private member message')->assertSee('+17')
            ->assertSee('title="EN" aria-label="EN"', false)
            ->assertDontSee('title="South Korea · EN"', false)
            ->assertSee('src="'.asset('images/flags/kr.svg').'"', false)
            ->assertDontSee('attendance-card-country')
            ->assertSee('href="'.route('admin.attendance.index').'?page=2"', false)
            ->assertDontSee('actor_member_idx');
        $this->getAdminFeed(['page' => 2])
            ->assertOk()->assertSee('Public message 24')->assertDontSee('Public message 0');
    }

    public function test_feed_renders_check_in_composer_and_links_to_existing_reward_endpoint(): void
    {
        $this->getAdminFeed()->assertOk()
            ->assertSee('data-attendance-check-in-form', false)
            ->assertSee('maxlength="200"', false)
            ->assertSee('data-endpoint="'.route('get-hearts.daily-check-in').'"', false);
        $this->withSession(['member_idx' => 1])->get(route('get-hearts'))->assertOk()
            ->assertSee('href="'.route('my-page', ['tab' => 'attendance']).'#my-page-lower-tabs"', false)
            ->assertDontSee('data-daily-check-in-form', false);
    }

    public function test_completed_utc_day_shows_the_actual_awarded_heart_amount(): void
    {
        DB::table('daily_check_ins')->insert([
            'member_idx' => 1, 'actor_member_idx' => 1, 'language_code' => 'en', 'content' => 'Today <script>alert(1)</script>',
            'awarded_hearts' => 17, 'check_in_date' => now('UTC')->toDateString(), 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
        DB::table('heart_histories')->insert([
            'member_idx' => 1, 'amount' => 17, 'balance_after' => 17, 'reason' => 'daily_attendance',
            'operation_key' => 'daily_attendance:1:'.now('UTC')->toDateString(), 'actor_member_idx' => 1,
            'created_at' => now('UTC'),
        ]);

        $this->getAdminFeed()->assertOk()->assertSee('+17')
            ->assertSee('Today &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_valid_zero_reward_is_recorded_and_displayed(): void
    {
        DB::table('heart_reward_settings')->where('action_code', 'daily_attendance')
            ->update(['heart_amount' => 0, 'min_heart_amount' => 0, 'max_heart_amount' => 0]);
        $zeroReward = $this->withSession(['member_idx' => 1])->postJson(route('get-hearts.daily-check-in'), [
            'content' => 'A valid zero reward check-in', 'language_code' => 'en',
        ]);
        $zeroReward->assertOk()->assertJsonPath('data.reward_awarded', true)
            ->assertJsonPath('data.amount', 0)->assertJsonPath('message', __('messages.daily_awarded', ['amount' => '0']));
        $this->assertStringContainsString('+0', $zeroReward->json('data.card_html'));
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 1, 'amount' => 0, 'reason' => 'daily_attendance',
            'operation_key' => 'daily_attendance:1:' . \App\Support\BusinessTime::today(),
        ]);
        $this->getAdminFeed()->assertSee('+0');
    }

    public function test_successful_check_in_response_drives_the_completed_page_state_and_retry_uses_saved_data(): void
    {
        $submittedMessage = 'My community check-in for today.';
        $session = ['member_idx' => 1];

        $response = $this->withSession($session)->postJson(route('get-hearts.daily-check-in'), [
            'content' => $submittedMessage,
            'language_code' => 'en',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.reward_awarded', true)
            ->assertJsonPath('data.amount', 10)
            ->assertJsonPath('data.content', $submittedMessage)
            ->assertJsonPath('data.language_code', 'en');
        $cardHtml = $response->json('data.card_html');
        $this->assertStringContainsString('id="attendance-card-1"', $cardHtml);
        $this->assertStringContainsString('data-check-in-id="1"', $cardHtml);
        $this->assertStringContainsString('+10', $cardHtml);
        $this->assertStringContainsString(e($submittedMessage), $cardHtml);

        $this->getAdminFeed()->assertOk()
            ->assertSee('+10')
            ->assertSee($submittedMessage);

        $retry = $this->withSession($session)->postJson(route('get-hearts.daily-check-in'), [
            'content' => 'A different retry message',
            'language_code' => 'ko',
        ]);
        $retry->assertStatus(409)
            ->assertJsonPath('already_claimed', true)
            ->assertJsonPath('data.reward_awarded', true)
            ->assertJsonPath('data.amount', 10)
            ->assertJsonPath('data.content', $submittedMessage)
            ->assertJsonPath('data.language_code', 'en')
            ->assertJsonPath('data.check_in_id', 1);
        $this->assertSame($cardHtml, $retry->json('data.card_html'));

        $this->assertSame(1, DB::table('daily_check_ins')->count());
        $this->assertSame(1, DB::table('heart_histories')->count());
    }

    public function test_twenty_day_mission_awards_each_stage_once_and_restarts_after_completion_or_a_gap(): void
    {
        $first = \Carbon\CarbonImmutable::parse('2026-12-05 00:01', 'Asia/Seoul');
        $this->addCheckIn(1, 'Historical check-in', 'en', '2026-12-04', '2026-12-04 00:00:00');
        DB::table('heart_reward_settings')->where('action_code', 'daily_attendance')->update(['max_heart_amount' => 30]);
        DB::table('heart_reward_settings')->insert([
            ['action_code' => 'attendance_mission_bonus', 'heart_amount' => 100, 'min_heart_amount' => null, 'max_heart_amount' => null, 'daily_limit' => 0, 'is_enabled' => 1],
            ['action_code' => 'attendance_days_11_19', 'heart_amount' => 100, 'min_heart_amount' => 100, 'max_heart_amount' => 300, 'daily_limit' => 0, 'is_enabled' => 1],
            ['action_code' => 'attendance_day_20', 'heart_amount' => 500, 'min_heart_amount' => null, 'max_heart_amount' => null, 'daily_limit' => 0, 'is_enabled' => 1],
        ]);
        $payload = ['content' => 'Checked in!', 'language_code' => 'en', 'return_to_mission' => '1'];
        $endpoint = route('get-hearts.daily-check-in');
        $balance = 0;
        $this->withSession(['member_idx' => 1]);
        for ($day = 1; $day <= 20; $day++) {
            $date = $first->addDays($day - 1);
            $this->travelTo($date);
            $response = $this->postJson($endpoint, $payload)->assertOk()
                ->assertJsonPath('data.mission.progress', $day)->assertJsonPath('data.mission.streak', $day + 1)
                ->assertJsonPath('data.bonus_amount', 0);
            [$minimum, $maximum] = match ($day) {
                10 => [100, 100],
                20 => [500, 500],
                default => $day < 10 ? [10, 30] : [100, 300],
            };
            $amount = $response->json('data.amount');
            $this->assertIsInt($amount);
            $this->assertGreaterThanOrEqual($minimum, $amount);
            $this->assertLessThanOrEqual($maximum, $amount);
            $balance += $amount;
            $response->assertJsonPath('data.heart_balance', $balance)->assertJsonPath('data.mission.awarded.'.($day - 1), $amount);
            $this->assertDatabaseHas('heart_histories', [
                'operation_key' => 'daily_attendance:1:'.$date->toDateString(), 'amount' => $amount,
            ]);
        }
        $this->assertStringContainsString('20-day mission complete!', $response->json('data.mission_html'));
        $this->postJson($endpoint, $payload)->assertConflict()
            ->assertJsonPath('data.mission.progress', 20)->assertJsonPath('data.heart_balance', $balance);
        $this->assertDatabaseCount('daily_check_ins', 21);
        $this->assertDatabaseCount('heart_histories', 21);

        $this->travelTo($first->addDays(20));
        $this->postJson($endpoint, $payload)->assertOk()
            ->assertJsonPath('data.mission.progress', 1)->assertJsonPath('data.mission.streak', 22);
        $this->travelTo($first->addDays(22));
        $this->postJson($endpoint, $payload)->assertOk()
            ->assertJsonPath('data.mission.progress', 1)->assertJsonPath('data.mission.streak', 1);
        $this->assertSame(0, DB::table('heart_histories')->where('reason', 'attendance_mission_bonus')->count());
    }


    public function test_saved_reward_amounts_update_the_mission_display_and_future_payouts(): void
    {
        $first = \Carbon\CarbonImmutable::parse('2026-12-05 12:00', 'Asia/Seoul');
        DB::table('heart_reward_settings')->where('action_code', 'daily_attendance')->update(['heart_amount' => 30, 'min_heart_amount' => 30, 'max_heart_amount' => 30]);
        DB::table('heart_reward_settings')->insert(['action_code' => 'attendance_mission_bonus', 'heart_amount' => 100, 'daily_limit' => 0, 'is_enabled' => 1]);
        DB::table('members')->insert(['idx' => 3, 'member_code' => 'AdminCheckIn3', 'nickname' => 'Admin', 'member_level' => 10]);
        $endpoint = route('get-hearts.daily-check-in');
        $payload = ['content' => 'Checked in!', 'language_code' => 'en', 'return_to_mission' => '1'];

        $this->withSession(['member_idx' => 1]);
        for ($day = 0; $day < 9; $day++) {
            $this->travelTo($first->addDays($day));
            $this->postJson($endpoint, $payload)->assertOk()->assertJsonPath('data.amount', 30);
        }

        $this->withSession(['member_idx' => 3])->put(route('admin.hearts.settings.update', 'daily_attendance'), [
            'heart_amount' => 45, 'min_heart_amount' => 45, 'max_heart_amount' => 65, 'is_enabled' => 1,
        ])->assertRedirect();
        $this->put(route('admin.hearts.settings.update', 'attendance_mission_bonus'), [
            'heart_amount' => 125, 'is_enabled' => 1,
        ])->assertRedirect();

        $this->withSession(['member_idx' => 1]);
        $updated = $this->postJson($endpoint, $payload)->assertConflict()
            ->assertJsonPath('data.mission.progress', 9)->assertJsonPath('data.heart_balance', 270);
        $html = $updated->json('data.mission_html');
        $this->assertSame(9, substr_count($html, '>+30</strong>'));
        $this->assertStringContainsString('<strong>+125</strong>', $html);

        $this->travelTo($first->addDays(9));
        $this->postJson($endpoint, $payload)->assertOk()
            ->assertJsonPath('data.mission.progress', 10)->assertJsonPath('data.amount', 125)
            ->assertJsonPath('data.bonus_amount', 0)->assertJsonPath('data.heart_balance', 395);
        $this->assertSame(9, DB::table('heart_histories')->where('reason', 'daily_attendance')->where('amount', 30)->count());
        $this->assertDatabaseHas('heart_histories', ['reason' => 'daily_attendance', 'amount' => 125]);
        $this->assertDatabaseMissing('heart_histories', ['reason' => 'attendance_mission_bonus']);
    }

    public function test_admin_deletion_reverses_the_day_ten_bonus_and_prevents_a_repeat_check_in(): void
    {
        $first = \Carbon\CarbonImmutable::parse('2026-12-05 12:00', 'Asia/Seoul');
        DB::table('heart_reward_settings')->insert(['action_code' => 'attendance_mission_bonus', 'heart_amount' => 100, 'daily_limit' => 0, 'is_enabled' => 1]);
        DB::table('members')->insert(['idx' => 3, 'member_code' => 'AdminCheckIn3', 'nickname' => 'Admin', 'member_level' => 10]);
        $payload = ['content' => 'Checked in!', 'language_code' => 'en'];
        $endpoint = route('get-hearts.daily-check-in');
        $this->withSession(['member_idx' => 1]);
        for ($day = 0; $day < 9; $day++) {
            $this->travelTo($first->addDays($day));
            $this->postJson($endpoint, $payload)->assertOk();
        }
        $this->travelTo($first->addDays(9));
        $legacyId = $this->addCheckIn(1, 'Legacy day ten', 'en', '2026-12-14');
        DB::table('daily_check_ins')->where('idx', $legacyId)->update(['mission_day' => 10]);
        DB::table('heart_histories')->insert([
            'member_idx' => 1, 'actor_member_idx' => 1, 'reason' => 'attendance_mission_bonus',
            'operation_key' => 'attendance_mission_bonus:1:2026-12-14', 'amount' => 100, 'balance_after' => 207,
        ]);
        DB::table('members')->where('idx', 1)->update(['heart_balance' => 207]);
        $this->postJson($endpoint, $payload)->assertConflict()
            ->assertJsonPath('data.mission.progress', 10)->assertJsonPath('data.mission.awarded.9', 117)
            ->assertJsonPath('data.heart_balance', 207);
        $this->assertSame(10, app(\App\Support\AttendanceMission::class)->state(1, $first->addDays(10))['progress']);
        $this->withSession(['member_idx' => 3])->delete(route('admin.attendance.destroy', $legacyId))
            ->assertRedirect(route('admin.attendance.index'));
        $this->assertDatabaseHas('heart_histories', ['reason' => 'attendance_bonus_reversal', 'amount' => -100, 'balance_after' => 90]);
        $this->withSession(['member_idx' => 1])->postJson($endpoint, $payload)->assertConflict()
            ->assertJsonPath('data.mission.checked_in', false)->assertJsonPath('data.mission.progress', 9)
            ->assertJsonPath('data.heart_balance', 90);
        $this->travelTo($first->addDays(10));
        $this->postJson($endpoint, $payload)->assertOk()->assertJsonPath('data.mission.progress', 1);
    }

    public function test_admin_and_dummy_accounts_receive_day_ten_rewards_with_correct_attribution(): void
    {
        DB::table('members')->insert([
            ['idx' => 3, 'member_code' => 'AdminAttendance3', 'email' => 'admin@example.test', 'nickname' => 'admin', 'country_code' => 'KR', 'heart_balance' => 0, 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active'],
            ['idx' => 4, 'member_code' => 'DummyAttendance4', 'email' => 'dummy@example.test', 'nickname' => 'dummy', 'country_code' => 'KR', 'heart_balance' => 0, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
            ['idx' => 5, 'member_code' => 'DummyAttendance5', 'email' => 'dummy2@example.test', 'nickname' => 'dummy2', 'country_code' => 'KR', 'heart_balance' => 0, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
        ]);

        $today = \Carbon\CarbonImmutable::parse('2026-12-15 00:30', 'Asia/Seoul');
        $this->travelTo($today);
        DB::table('heart_reward_settings')->where('action_code', 'daily_attendance')->update(['heart_amount' => 30, 'min_heart_amount' => 30, 'max_heart_amount' => 30]);
        DB::table('heart_reward_settings')->insert(['action_code' => 'attendance_mission_bonus', 'heart_amount' => 100, 'daily_limit' => 0, 'is_enabled' => 1]);
        foreach ([3, 4, 5] as $memberIdx) {
            for ($day = 1; $day <= 9; $day++) {
                DB::table('daily_check_ins')->insert([
                    'member_idx' => $memberIdx, 'actor_member_idx' => $memberIdx, 'content' => 'Earlier check-in',
                    'awarded_hearts' => 30, 'check_in_date' => $today->subDays(10 - $day)->toDateString(), 'mission_day' => $day,
                ]);
            }
        }

        $payload = ['content' => 'Day ten', 'language_code' => 'en', 'return_to_mission' => '1'];
        $endpoint = route('get-hearts.daily-check-in');
        foreach ([[4, 3], [3, 3], [5, 5]] as [$memberIdx, $actorIdx]) {
            $this->withSession([
                'member_idx' => $actorIdx, 'acting_dummy_member_idx' => 4,
                'acting_dummy_member_actor_idx' => 3, 'acting_dummy_member_enabled' => $memberIdx !== $actorIdx,
            ]);
            $response = $this->postJson($endpoint, $payload)->assertOk()
                ->assertJsonPath('data.amount', 100)->assertJsonPath('data.bonus_amount', 0)
                ->assertJsonPath('data.heart_balance', 100)->assertJsonPath('data.mission.progress', 10);
            $this->assertStringContainsString('+100', $response->json('data.mission_html'));
            $this->assertSame(100, (int) DB::table('members')->where('idx', $memberIdx)->value('heart_balance'));
            $this->assertDatabaseHas('daily_check_ins', [
                'member_idx' => $memberIdx, 'actor_member_idx' => $actorIdx, 'check_in_date' => '2026-12-15', 'mission_day' => 10,
            ]);
            foreach (['daily_attendance' => 100] as $reason => $amount) {
                $this->assertDatabaseHas('heart_histories', [
                    'member_idx' => $memberIdx, 'actor_member_idx' => $actorIdx,
                    'operation_key' => "$reason:$memberIdx:2026-12-15", 'reason' => $reason, 'amount' => $amount,
                    'balance_after' => 100,
                ]);
            }
            $this->postJson($endpoint, $payload)->assertConflict()->assertJsonPath('data.heart_balance', 100);
        }
        $this->assertDatabaseCount('heart_histories', 3);
        $this->assertDatabaseCount('daily_check_ins', 30);
    }

    public function test_day_one_reward_credits_the_effective_member_and_retry_cannot_credit_it_again(): void
    {
        DB::table('heart_reward_settings')->where('action_code', 'daily_attendance')
            ->update(['heart_amount' => 18, 'min_heart_amount' => 18, 'max_heart_amount' => 18]);
        DB::table('members')->insert([
            ['idx' => 3, 'member_code' => 'AdminAttendance3', 'nickname' => 'admin', 'heart_balance' => 80, 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active'],
            ['idx' => 4, 'member_code' => 'DummyAttendance4', 'nickname' => 'dummy', 'heart_balance' => 40, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
            ['idx' => 5, 'member_code' => 'DummyAttendance5', 'nickname' => 'direct_dummy', 'heart_balance' => 50, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
        ]);
        DB::table('members')->where('idx', 1)->update(['heart_balance' => 30]);

        $cases = [
            [1, 1, 30, ['member_idx' => 1]],
            [4, 3, 40, ['member_idx' => 3, 'acting_dummy_member_idx' => 4, 'acting_dummy_member_actor_idx' => 3, 'acting_dummy_member_enabled' => true]],
            [5, 5, 50, ['member_idx' => 5]],
            [3, 3, 80, ['member_idx' => 3, 'acting_dummy_member_enabled' => false, 'acting_dummy_member_actor_idx' => 3]],
        ];
        foreach ($cases as [$recipientIdx, $actorIdx, $before, $session]) {
            $this->withSession($session);
            $response = $this->postJson(route('get-hearts.daily-check-in'), [
                'content' => 'Day one', 'language_code' => 'en', 'return_to_mission' => '1',
            ])->assertOk()->assertJsonPath('data.amount', 18)
                ->assertJsonPath('data.heart_balance', $before + 18)
                ->assertJsonPath('data.mission.progress', 1);
            $this->assertStringContainsString('+18', $response->json('data.mission_html'));
            $this->assertSame($before + 18, (int) DB::table('members')->where('idx', $recipientIdx)->value('heart_balance'));
            $this->assertDatabaseHas('heart_histories', [
                'member_idx' => $recipientIdx, 'actor_member_idx' => $actorIdx,
                'operation_key' => 'daily_attendance:'.$recipientIdx.':'.\App\Support\BusinessTime::today(),
                'amount' => 18, 'balance_after' => $before + 18,
            ]);
            $this->assertDatabaseHas('daily_check_ins', [
                'member_idx' => $recipientIdx, 'actor_member_idx' => $actorIdx, 'awarded_hearts' => 18,
            ]);
            $this->postJson(route('get-hearts.daily-check-in'), [
                'content' => 'Retry', 'language_code' => 'en', 'return_to_mission' => '1',
            ])->assertConflict()->assertJsonPath('data.heart_balance', $before + 18);
            $this->assertSame($before + 18, (int) DB::table('members')->where('idx', $recipientIdx)->value('heart_balance'));
        }
        $this->assertSame(4, DB::table('daily_check_ins')->count());
        $this->assertSame(4, DB::table('heart_histories')->count());
        $this->assertSame(98, (int) DB::table('members')->where('idx', 3)->value('heart_balance'));
    }

    public function test_reward_history_failure_rolls_back_check_in_instead_of_recording_a_zero_reward(): void
    {
        DB::statement("CREATE TRIGGER fail_attendance_reward BEFORE INSERT ON heart_histories BEGIN SELECT RAISE(ABORT, 'forced reward insert failure'); END");

        $this->withSession(['member_idx' => 1])->postJson(route('get-hearts.daily-check-in'), [
            'content' => 'Reward failure must not look like zero', 'language_code' => 'en',
        ])->assertServerError();

        $this->assertSame(0, DB::table('daily_check_ins')->count());
        $this->assertSame(0, DB::table('heart_histories')->count());
        $this->assertSame(0, (int) DB::table('members')->where('idx', 1)->value('heart_balance'));
    }

    public function test_uncredited_balance_rolls_back_attendance_and_reward_history(): void
    {
        DB::statement('CREATE TRIGGER ignore_attendance_balance BEFORE UPDATE OF heart_balance ON members BEGIN SELECT RAISE(IGNORE); END');

        $this->withSession(['member_idx' => 1])->postJson(route('get-hearts.daily-check-in'), [
            'content' => 'Do not show a reward without a credit', 'language_code' => 'en',
        ])->assertServerError();

        $this->assertSame(0, (int) DB::table('members')->where('idx', 1)->value('heart_balance'));
        $this->assertDatabaseCount('heart_histories', 0);
        $this->assertDatabaseCount('daily_check_ins', 0);
    }

    public function test_attendance_card_shows_member_flag_by_nickname_and_language_code_only(): void
    {
        $this->addCheckIn(1, 'Japanese message', 'ja');

        $this->withSession(['locale' => 'ko'])->getAdminFeed()->assertOk()
            ->assertSee('title="JA" aria-label="JA"', false)
            ->assertSee('src="'.asset('images/flags/kr.svg').'"', false);
    }

    public function test_long_attendance_messages_remain_in_the_card_message_flow(): void
    {
        $message = str_repeat('LongAttendanceWord', 30);
        $this->addCheckIn(1, $message);

        $this->getAdminFeed()->assertOk()->assertSee($message, false);
        $stylesheet = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.attendance-card-message { margin: 0; overflow-wrap: anywhere; white-space: pre-wrap; }', $stylesheet);
        $this->assertStringContainsString('.attendance-card { display: block; width: 100%;', $stylesheet);
    }

    public function test_card_translation_returns_only_a_matching_cached_translation(): void
    {
        Http::fake();
        $checkInIdx = $this->addCheckIn(1, "  Original\nmessage  ", 'en');
        DB::table('daily_check_in_translations')->insert([
            'daily_check_in_idx' => $checkInIdx, 'source_language_code' => 'en', 'target_language_code' => 'ko',
            'translated_content' => '번역된 메시지', 'source_hash' => hash('sha256', "  Original\nmessage  "),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['locale' => 'ko'])->getJson(route('attendance.translation', ['idx' => $checkInIdx, 'language' => 'ko']))
            ->assertOk()->assertJsonPath('data.content', '번역된 메시지');
        Http::assertNothingSent();

        DB::table('daily_check_in_translations')->update(['source_hash' => str_repeat('0', 64)]);
        $this->withSession(['locale' => 'ko'])->getJson(route('attendance.translation', ['idx' => $checkInIdx, 'language' => 'ko']))
            ->assertStatus(503)->assertJsonPath('code', 'translation_error');
        Http::assertNothingSent();
    }

    public function test_translation_cache_miss_uses_plain_text_google_and_stores_exact_source_hash(): void
    {
        config(['services.google_translate.api_key' => 'test-translation-key']);
        Http::fake(['*translation.googleapis.com/language/translate/v2*' => Http::response([
            'data' => ['translations' => [['translatedText' => '안녕하세요']]],
        ])]);
        $checkInIdx = $this->addCheckIn(1, "Hi\nthere", 'en');

        $this->withSession(['locale' => 'ko'])->getJson(route('attendance.translation', ['idx' => $checkInIdx, 'language' => 'ko']))
            ->assertOk()->assertJsonPath('data.content', '안녕하세요');

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://translation.googleapis.com/language/translate/v2?key=test-translation-key'
            && $request['q'] === "Hi\nthere" && $request['source'] === 'en'
            && $request['target'] === 'ko' && $request['format'] === 'text');
        $this->assertDatabaseHas('daily_check_in_translations', [
            'daily_check_in_idx' => $checkInIdx,
            'source_language_code' => 'en',
            'target_language_code' => 'ko',
            'source_hash' => hash('sha256', "Hi\nthere"),
            'translated_content' => '안녕하세요',
        ]);
    }

    public function test_translation_uses_canonical_regional_source_and_active_target_locale_codes(): void
    {
        config(['services.google_translate.api_key' => 'test-translation-key']);
        Http::fake(['*translation.googleapis.com/language/translate/v2*' => Http::response([
            'data' => ['translations' => [['translatedText' => '你好']]],
        ])]);
        $checkInIdx = $this->addCheckIn(1, 'Olá', 'pt-br');

        $this->withSession(['locale' => 'zh-CN'])->getJson(route('attendance.translation', [
            'idx' => $checkInIdx,
            'language' => 'zh-CN',
        ]))->assertOk()->assertJsonPath('data.content', '你好')->assertJsonPath('data.language_code', 'zh-CN');

        Http::assertSent(fn ($request) => $request['source'] === 'pt-BR' && $request['target'] === 'zh-CN');
        $this->assertDatabaseHas('daily_check_in_translations', [
            'daily_check_in_idx' => $checkInIdx,
            'source_language_code' => 'pt-BR',
            'target_language_code' => 'zh-CN',
        ]);
    }

    public function test_translation_accepts_a_supported_target_independent_of_session_and_rejects_hidden_check_ins(): void
    {
        $hiddenIdx = $this->addCheckIn(2, 'Hidden message', 'en');
        $publicIdx = $this->addCheckIn(1, 'Public message', 'en', '2026-10-15');

        $this->withSession(['locale' => 'ko'])->getJson(route('attendance.translation', ['idx' => $hiddenIdx, 'language' => 'ko']))
            ->assertNotFound();
        $this->withSession(['locale' => 'ko'])->getJson(route('attendance.translation', ['idx' => $publicIdx, 'language' => 'en']))
            ->assertOk()->assertJsonPath('data.content', 'Public message')->assertSessionHas('locale', 'ko');
        $this->getJson(route('attendance.translation', ['idx' => $publicIdx, 'language' => 'fr']))
            ->assertUnprocessable()->assertJsonPath('code', 'translation_target_invalid');
        Http::assertNothingSent();
    }

    public function test_failed_google_response_is_not_cached(): void
    {
        config(['services.google_translate.api_key' => 'test-translation-key']);
        Http::fake(['*translation.googleapis.com/language/translate/v2*' => Http::response([
            'error' => ['code' => 429, 'message' => 'quota exceeded'],
        ], 429)]);
        $checkInIdx = $this->addCheckIn(1, 'Hello from the community', 'en');

        $this->withSession(['locale' => 'ko'])->getJson(route('attendance.translation', ['idx' => $checkInIdx, 'language' => 'ko']))
            ->assertStatus(503)->assertJsonPath('code', 'translation_error');
        $this->assertDatabaseCount('daily_check_in_translations', 0);
    }

    public function test_thai_and_vietnamese_explicit_targets_are_cached_without_altering_preference(): void
    {
        config(['services.google_translate.api_key' => 'test-translation-key']);
        Http::fake(['*translation.googleapis.com/language/translate/v2*' => Http::sequence()
            ->push(['data' => ['translations' => [['translatedText' => 'สวัสดี']]]])
            ->push(['data' => ['translations' => [['translatedText' => 'Xin chào']]]])]);
        $idx = $this->addCheckIn(1, 'Hello there', 'en');
        $this->withSession(['locale' => 'ko']);

        foreach (['th' => 'สวัสดี', 'vi' => 'Xin chào'] as $locale => $text) {
            $url = route('attendance.translation', ['idx' => $idx, 'language' => $locale]);
            $this->getJson($url)->assertOk()->assertJsonPath('data.content', $text)->assertSessionHas('locale', 'ko');
            $this->getJson($url)->assertOk()->assertJsonPath('data.content', $text);
            $this->assertDatabaseHas('daily_check_in_translations', ['daily_check_in_idx' => $idx, 'target_language_code' => $locale]);
            Http::assertSent(fn ($request) => $request['source'] === 'en' && $request['target'] === $locale);
        }
        Http::assertSentCount(2);
    }
}
