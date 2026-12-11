<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use App\Support\HeartRewardManager;
use Tests\TestCase;

class GetHeartsTest extends TestCase
{
    private function database(): void
    {
        config(['features.quizzes' => true]);
        config(['services.google_ad_manager.rewarded_preview' => false]);

        DB::statement('CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, email TEXT, nickname TEXT, country_code TEXT, profile_image_path TEXT, heart_balance INTEGER DEFAULT 0, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT \'active\', deleted_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT (\'test-\' || lower(hex(randomblob(8)))), status TEXT DEFAULT \'active\')');
        DB::statement('CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY, fan_post_code TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT (\'Fp\' || hex(randomblob(5))), member_idx INTEGER, idol_idx INTEGER, status TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE fan_post_likes (fan_post_idx INTEGER, member_idx INTEGER)');
        DB::statement('CREATE TABLE heart_reward_settings (idx INTEGER PRIMARY KEY AUTOINCREMENT, action_code TEXT UNIQUE, action_name TEXT, heart_amount INTEGER, min_heart_amount INTEGER NULL, max_heart_amount INTEGER NULL, daily_limit INTEGER DEFAULT 0, is_enabled INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL, updated_by_member_idx INTEGER, updated_at TEXT)');
        DB::statement('CREATE TABLE heart_histories (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER, amount INTEGER, balance_after INTEGER, reason TEXT, vote_idx INTEGER, comment_idx INTEGER, reversal_of_history_idx INTEGER, operation_key TEXT, actor_member_idx INTEGER, memo TEXT, created_at TEXT, UNIQUE (member_idx, operation_key))');
        DB::statement('CREATE TABLE rewarded_ad_participations (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER NOT NULL UNIQUE, actor_member_idx INTEGER NOT NULL, token_hash TEXT NOT NULL UNIQUE, expires_at TEXT NOT NULL, used_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE daily_check_ins (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER NOT NULL, actor_member_idx INTEGER NOT NULL, language_code TEXT, content TEXT NOT NULL, awarded_hearts INTEGER NOT NULL, check_in_date TEXT NOT NULL, created_at TEXT, updated_at TEXT, deleted_at TEXT, UNIQUE (member_idx, check_in_date))');
        DB::statement('CREATE TABLE admin_activity_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE partner_banners (idx INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, image_path TEXT, target_url TEXT, heart_reward INTEGER DEFAULT 10, reward_enabled INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, display_order INTEGER DEFAULT 0, starts_at TEXT, ends_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE partner_banner_clicks (idx INTEGER PRIMARY KEY AUTOINCREMENT, banner_idx INTEGER NOT NULL, member_idx INTEGER NULL, clicked_at TEXT NOT NULL)');

        foreach ([
            ['daily_attendance', 30, 1], ['attendance_mission_bonus', 100, 0], ['attendance_days_11_19', 100, 0], ['attendance_day_20', 500, 0], ['watch_ads', 50, 10], ['fan_post_create', 30, 20],
            ['comment_create', 10, 20], ['fan_post_recommend_received', 1, 100],
            ['invite_friend', 1000, 0], ['idol_registration_approved', 3000, 0],
        ] as [$code, $amount, $limit]) {
            DB::table('heart_reward_settings')->insert([
                'action_code' => $code, 'heart_amount' => $amount,
                'daily_limit' => $limit, 'is_enabled' => 1,
            ]);
        }
        DB::table('heart_reward_settings')->insert([
            'action_code' => 'quiz_create', 'heart_amount' => 100,
            'min_heart_amount' => null, 'max_heart_amount' => null, 'daily_limit' => 20, 'is_enabled' => 1,
        ]);
        foreach ([1 => 3, 2 => 5, 3 => 10] as $count => $amount) {
            DB::table('heart_reward_settings')->insert([
                'action_code' => 'quiz_creator_reward_'.$count, 'heart_amount' => $amount,
                'min_heart_amount' => null, 'max_heart_amount' => null, 'daily_limit' => 0, 'is_enabled' => 1,
            ]);
        }
        DB::table('heart_reward_settings')->insert([
            'action_code' => 'quiz_perfect', 'heart_amount' => 20,
            'min_heart_amount' => 10, 'max_heart_amount' => 30, 'daily_limit' => 0, 'is_enabled' => 1,
        ]);
        foreach ([1 => 1000, 2 => 500, 3 => 100] as $rank => $amount) {
            DB::table('heart_reward_settings')->insert([
                'action_code' => 'quiz_weekly_rank_'.$rank, 'heart_amount' => $amount,
                'min_heart_amount' => null, 'max_heart_amount' => null, 'daily_limit' => 0, 'is_enabled' => 1,
            ]);
        }
    }

    private function setRewardedAdPayouts(bool $enabled): void
    {
        DB::table('site_settings')->updateOrInsert(['setting_key' => \App\Support\RewardedAdSettings::PAYOUTS_ENABLED],
            ['setting_value' => $enabled ? '1' : '0', 'updated_at' => now('UTC')]);
    }

    public function test_quiz_reward_cards_use_separate_settings_history_and_routes(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 7, 'member_code' => 'QuizHeartMember', 'email' => 'quiz-heart@example.test',
            'nickname' => 'quiz_heart', 'heart_balance' => 500, 'member_level' => 1,
            'is_dummy' => 0, 'status' => 'active',
        ]);
        DB::table('heart_reward_settings')->where('action_code', 'quiz_creator_reward_2')->update(['heart_amount' => 7]);
        DB::table('heart_reward_settings')->where('action_code', 'quiz_perfect')->update([
            'min_heart_amount' => 12, 'max_heart_amount' => 42, 'daily_limit' => 7,
        ]);
        DB::table('heart_reward_settings')->where('action_code', 'quiz_weekly_rank_2')->update(['heart_amount' => 725]);
        DB::table('heart_histories')->insert([
            ['member_idx' => 7, 'amount' => 150, 'reason' => 'quiz_create_reward', 'operation_key' => 'quiz_create:101', 'created_at' => now('UTC')],
            ['member_idx' => 7, 'amount' => 12, 'reason' => 'quiz_perfect', 'operation_key' => 'quiz_perfect:201', 'created_at' => now('UTC')],
            ['member_idx' => 7, 'amount' => 42, 'reason' => 'quiz_perfect', 'operation_key' => 'quiz_perfect:202', 'created_at' => now('UTC')],
        ]);

        $response = $this->withSession(['member_idx' => 7])->get('/get-hearts')->assertOk()
            ->assertSee('Quiz Creator Reward')->assertSee('Solve Quizzes')
            ->assertSee('+3 / +7 / +10')->assertSee('+12~42')
            ->assertSee(__('quiz.weekly_creator_rewards_title'))
            ->assertSee(__('quiz.weekly_creator_rewards_frequency'))
            ->assertSee(__('quiz.weekly_creator_rewards_description'))
            ->assertSee('+1,000 / +725 / +100')
            ->assertSee(__('quiz.weekly_creator_rewards_action'))
            ->assertDontSee(__('quiz.weekly_reward_activity_desc'))
            ->assertSee('Rewarded once per perfect quiz')
            ->assertSee('href="'.route('quizzes.create').'"', false)
            ->assertSee('href="'.route('quizzes.index').'"', false)
            ->assertSee('Paid once, whether answers are correct or not')
            ->assertSee('Each quiz can be attempted once per day in Korea Standard Time (KST). Incorrect attempts count.')
            ->assertDontSee('Publish a quiz and earn Hearts!');

        $document = new \DOMDocument();
        $previousErrorMode = libxml_use_internal_errors(true);
        $document->loadHTML($response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorMode);

        $xpath = new \DOMXPath($document);
        $creatorCards = $xpath->query('//article[.//strong[contains(., "Quiz Creator Reward") and not(contains(., "Weekly"))]]');
        $this->assertSame(1, $creatorCards->length);
        $this->assertSame(0, $xpath->query('.//p[contains(@class, "get-hearts-activity-note")]', $creatorCards->item(0))->length);
        $this->assertStringContainsString('+3 / +7 / +10', $creatorCards->item(0)->textContent);
        $weeklyCards = $xpath->query('//article[.//strong[contains(., "Weekly Popular Quiz Creator Reward")]]');
        $this->assertSame(1, $weeklyCards->length);
        $this->assertSame(0, $xpath->query('//article[.//strong[contains(., "Weekly Popular Quiz Creator Reward — 2nd Place")]]')->length);
        $this->assertSame(1, DB::table('heart_histories')->where('member_idx', 7)
            ->where('operation_key', 'quiz_create:101')->count());
        $this->assertSame(150, (int) DB::table('heart_histories')->where('member_idx', 7)
            ->where('operation_key', 'quiz_create:101')->value('amount'));
    }

    public function test_get_hearts_cards_follow_the_requested_display_order(): void
    {
        $this->database();

        $response = $this->get('/get-hearts')->assertOk();
        $document = new \DOMDocument();
        $previousErrorMode = libxml_use_internal_errors(true);
        $document->loadHTML($response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorMode);

        $names = (new \DOMXPath($document))->query(
            '//div[contains(concat(" ", normalize-space(@class), " "), " get-hearts-list ")]/article/div[contains(concat(" ", normalize-space(@class), " "), " get-hearts-activity-main ")]/span[2]/strong'
        );
        $actual = [];
        foreach ($names as $name) {
            $actual[] = trim($name->textContent);
        }

        $this->assertSame([
            __('attendance_mission.tab'),
            __('ui.activity_watch_ads'),
            __('ui.activity_fan_post'),
            __('ui.activity_comment'),
            __('ui.activity_recommend'),
            __('ui.activity_idol_registration'),
            __('ui.activity_quiz_creator_reward'),
            __('quiz.weekly_creator_rewards_title'),
            __('ui.activity_quiz_perfect'),
            __('ui.activity_invite'),
        ], array_slice($actual, 0, 10));
    }

    public function test_idol_registration_reward_description_uses_the_selected_locale(): void
    {
        $this->database();

        $this->withSession(['locale' => 'ko'])->get('/get-hearts')->assertOk()
            ->assertSee('아이돌 또는 그룹 등록 신청이 승인되면 지급받습니다.')
            ->assertSee('+3,000');

        $this->withSession(['locale' => 'en'])->get('/get-hearts')->assertOk()
            ->assertSee('You will receive the reward when your idol or group registration is approved.')
            ->assertSee('+3,000');
    }

    public function test_quiz_reward_cards_reflect_disabled_settings_without_hiding_quiz_links(): void
    {
        $this->database();
        DB::table('heart_reward_settings')->whereIn('action_code', ['quiz_creator_reward_1', 'quiz_creator_reward_2', 'quiz_creator_reward_3', 'quiz_perfect'])
            ->update(['is_enabled' => 0]);

        $this->get('/get-hearts')->assertOk()
            ->assertSee('Create Quiz')->assertSee('Solve Quizzes')
            ->assertSee('href="'.route('quizzes.create').'"', false)
            ->assertSee('href="'.route('quizzes.index').'"', false)
            ->assertSee('Unavailable');
    }

    public function test_feature_flag_hides_only_quiz_heart_mining_entries(): void
    {
        $this->database();
        config(['features.quizzes' => false]);

        $this->get('/get-hearts')->assertOk()
            ->assertDontSee('href="'.route('quizzes.index').'"', false)
            ->assertDontSee('href="'.route('quizzes.create').'"', false)
            ->assertDontSee('Quiz Creator Reward')
            ->assertDontSee('Solve Quizzes')
            ->assertSee(__('attendance_mission.tab'))
            ->assertSee(__('ui.activity_fan_post'));
    }

    public function test_missing_quiz_creator_reward_setting_is_unavailable_but_navigation_stays_available(): void
    {
        $this->database();
        DB::table('heart_reward_settings')->where('action_code', 'quiz_creator_reward_1')->delete();

        $this->get('/get-hearts')->assertOk()
            ->assertSee('Quiz Creator Reward')->assertSee('Unavailable')
            ->assertSee('href="'.route('quizzes.create').'"', false);
    }

    public function test_page_is_public_and_uses_configured_rewards_without_personal_values(): void
    {
        $this->database();

        $response = $this->get('/get-hearts')->assertOk()
            ->assertSee('Get Hearts')
            ->assertSee('Watch Ads')->assertSee(__('rewarded_ad.conditions'))
            ->assertSee('Invite Friends')->assertSee('+1,000')->assertSee('No daily limit')
            ->assertSee('Sign in to see your Hearts')->assertSee('data-watch-ad-open', false)
            ->assertSee('<link rel="canonical" href="'.route('get-hearts').'">', false);
        foreach (['calendar-check', 'play-circle', 'image-plus', 'message-circle', 'thumbs-up', 'user-plus', 'users'] as $icon) {
            $response->assertSee('href="#icon-'.$icon.'"', false);
        }
        $this->assertSame(0, DB::table('partner_banner_clicks')->count());
    }

    public function test_header_account_statistics_use_the_authenticated_member_in_dummy_mode(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 7, 'member_code' => 'DummyMember007', 'email' => 'dummy@example.test', 'nickname' => 'dummy', 'heart_balance' => 25, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
            ['idx' => 8, 'member_code' => 'AdminMember008', 'email' => 'admin@example.test', 'nickname' => 'admin', 'heart_balance' => 1234, 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active'],
            ['idx' => 9, 'member_code' => 'NormalMember009', 'email' => 'normal@example.test', 'nickname' => 'normal', 'heart_balance' => 456, 'member_level' => 1, 'is_dummy' => 0, 'status' => 'active'],
        ]);
        DB::table('members')->insert([
            'idx' => 10, 'member_code' => 'DummyMember010', 'email' => 'dummy-two@example.test', 'nickname' => 'dummy_two',
            'heart_balance' => 90, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active',
        ]);

        foreach ([
            [['member_idx' => 8, 'acting_dummy_member_idx' => 7, 'acting_dummy_member_enabled' => false, 'acting_dummy_member_actor_idx' => 8], 'true'],
            [['member_idx' => 8, 'acting_dummy_member_idx' => 7, 'acting_dummy_member_enabled' => true, 'acting_dummy_member_actor_idx' => 8], 'false'],
            [['member_idx' => 8, 'acting_dummy_member_idx' => 10, 'acting_dummy_member_enabled' => true, 'acting_dummy_member_actor_idx' => 8], 'false'],
            [['member_idx' => 9, 'acting_dummy_member_idx' => 7, 'acting_dummy_member_enabled' => true, 'acting_dummy_member_actor_idx' => 8], 'true'],
        ] as [$session, $activityIsAuthenticated]) {
            $response = $this->withSession($session)->get('/get-hearts')->assertOk();
            $response->assertSee('data-activity-member-is-authenticated="'.$activityIsAuthenticated.'"', false);
            $randomVoteMode = $session['member_idx'] === 8 && (bool) ($session['acting_dummy_member_enabled'] ?? false);
            $response->assertSee('data-random-dummy-mode="'.($randomVoteMode ? 'true' : 'false').'"', false);
            $response->assertSee('data-member-heart-balance>'.number_format($session['member_idx'] === 8 ? 1234 : 456).'</strong>', false);
            $response->assertSee('title="'.($session['member_idx'] === 8 ? 'admin@example.test' : 'normal@example.test').'"', false);
        }
    }

    public function test_write_comment_card_displays_its_saved_heart_range(): void
    {
        $this->database();
        DB::table('heart_reward_settings')->where('action_code', 'comment_create')->update([
            'min_heart_amount' => 10,
            'max_heart_amount' => 200,
        ]);

        $this->get('/get-hearts')->assertOk()->assertSee('+10~200');
    }

    public function test_member_summary_and_progress_use_today_positive_history_records(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 7, 'member_code' => 'HeartMember7', 'email' => 'heart@example.test',
            'nickname' => 'heart_fan', 'country_code' => 'KR', 'heart_balance' => 5320,
            'member_level' => 1, 'status' => 'active',
        ]);
        DB::table('heart_histories')->insert([
            ['member_idx' => 7, 'amount' => 100, 'reason' => 'daily_attendance', 'created_at' => now()],
            ['member_idx' => 7, 'amount' => 30, 'reason' => 'fan_post_reward', 'created_at' => now()],
            ['member_idx' => 7, 'amount' => 30, 'reason' => 'fan_post_reward', 'created_at' => now()],
            ['member_idx' => 7, 'amount' => 10, 'reason' => 'comment_reward', 'created_at' => now()],
            ['member_idx' => 7, 'amount' => 1, 'reason' => 'fan_post_recommend_received', 'created_at' => now()],
            ['member_idx' => 7, 'amount' => -50, 'reason' => 'idol_vote', 'created_at' => now()],
            ['member_idx' => 7, 'amount' => 999, 'reason' => 'event_reward', 'created_at' => now()->subDay()],
        ]);
        $this->withSession(['member_idx' => 7])->get('/get-hearts')->assertOk()
            ->assertSee('5,320')->assertSee('+171')->assertSee('1 / 1')->assertSee('2 / 20')
            ->assertSee('href="'.route('my-page', ['tab' => 'attendance']).'#my-page-lower-tabs"', false)->assertSee('data-watch-ad-open', false)
            ->assertDontSee('id="watch-ad-dialog"', false)
            ->assertViewHas('activities', fn ($activities) =>
                $activities->firstWhere('code', 'comment_create')->progress === 1
                && $activities->firstWhere('code', 'fan_post_recommend_received')->progress === 1
            );
    }

    public function test_daily_check_in_activity_links_to_the_attendance_page_without_submitting(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 7, 'member_code' => 'HeartMember7', 'email' => 'heart@example.test',
            'nickname' => 'heart_fan', 'country_code' => 'KR', 'heart_balance' => 500,
            'member_level' => 1, 'status' => 'active',
        ]);

        $this->withSession(['member_idx' => 7])->get('/get-hearts')->assertOk()
            ->assertSee('href="'.route('my-page', ['tab' => 'attendance']).'#my-page-lower-tabs"', false)
            ->assertDontSee('data-daily-check-in-form', false);
        $this->assertSame(0, DB::table('daily_check_ins')->count());
        $this->assertSame(0, DB::table('heart_histories')->count());
    }

    public function test_invite_activity_opens_the_existing_referral_ui_for_members_and_sign_in_for_guests(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 7, 'member_code' => 'HeartMember7', 'email' => 'heart@example.test',
            'nickname' => 'heart_fan', 'heart_balance' => 500, 'member_level' => 1, 'status' => 'active',
        ]);

        $memberPage = $this->withSession(['member_idx' => 7])->get('/get-hearts')->assertOk()
            ->assertSee('data-invite-friends-open', false)
            ->assertSee('data-signed-in="true"', false)
            ->assertSee('aria-controls="invite-friends-dialog"', false)
            ->assertSee(__('ui.share_invitation'))
            ->assertSee('id="invite-friends-dialog"', false)
            ->assertSee('data-referral-copy', false)
            ->assertSee('data-referral-copy-status', false)
            ->assertSee('href="https://twitter.com/intent/tweet?url='.rawurlencode(url('/?ref=HeartMember7')), false)
            ->assertSee('value="'.url('/?ref=HeartMember7').'" readonly data-referral-url', false);
        $this->assertSame(1, substr_count($memberPage->getContent(), 'id="invite-friends-dialog"'));

        $this->withSession(['member_idx' => null])->get('/get-hearts')->assertOk()
            ->assertSee('class="get-hearts-action" type="button" data-invite-friends-open', false)
            ->assertSee('data-signed-in="false"', false)
            ->assertSee('data-sign-in-open', false)
            ->assertSee('aria-controls="sign-in-modal"', false)
            ->assertSee(__('ui.sign_in'));
    }

    public function test_member_can_claim_configured_daily_check_in_once(): void
    {
        $this->database();
        DB::table('heart_reward_settings')->where('action_code', 'daily_attendance')
            ->update(['heart_amount' => 175, 'min_heart_amount' => 175, 'max_heart_amount' => 175, 'daily_limit' => 1]);
        DB::table('members')->insert([
            'idx' => 7, 'member_code' => 'HeartMember7', 'email' => 'heart@example.test',
            'nickname' => 'heart_fan', 'country_code' => 'KR', 'heart_balance' => 500,
            'member_level' => 1, 'status' => 'active',
        ]);

        $response = $this->withSession(['member_idx' => 7])
            ->postJson('/get-hearts/daily-check-in', ['content' => 'A lovely day with my favorite group.', 'language_code' => 'en']);

        $response->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.progress', 1);
        $this->assertSame(675, $response->json('data.heart_balance'));
        $history = DB::table('heart_histories')->where('member_idx', 7)->first();
        $checkIn = DB::table('daily_check_ins')->where('member_idx', 7)->first();
        $this->assertSame(175, (int) $history->amount);
        $this->assertSame('daily_attendance', $history->reason);
        $this->assertSame('daily_attendance:7:'.\App\Support\BusinessTime::today(), $history->operation_key);
        $this->assertSame((int) $history->amount, (int) $checkIn->awarded_hearts);
        $this->assertSame('A lovely day with my favorite group.', $checkIn->content);
        $this->assertSame('en', $checkIn->language_code);
        $this->assertSame(7, (int) $checkIn->actor_member_idx);
        $balanceAfterAward = (int) DB::table('members')->where('idx', 7)->value('heart_balance');

        $this->withSession(['member_idx' => 7])->postJson('/get-hearts/daily-check-in', ['content' => 'Another attempt', 'language_code' => 'en'])
            ->assertStatus(409)->assertJsonPath('already_claimed', true)
            ->assertJsonPath('data.heart_balance', $balanceAfterAward);
        $this->assertSame(1, DB::table('heart_histories')->count());
        $this->assertSame(1, DB::table('daily_check_ins')->count());
    }

    public function test_disabled_or_guest_daily_check_in_cannot_grant_hearts(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 7, 'member_code' => 'HeartMember7', 'email' => 'heart@example.test',
            'nickname' => 'heart_fan', 'country_code' => 'KR', 'heart_balance' => 500,
            'member_level' => 1, 'status' => 'active',
        ]);
        DB::table('heart_reward_settings')->where('action_code', 'daily_attendance')
            ->update(['is_enabled' => 0]);

        $this->withSession(['member_idx' => 7])->postJson('/get-hearts/daily-check-in', ['content' => 'Attempt', 'language_code' => 'en'])
            ->assertStatus(409)->assertJsonPath('success', false);
        $this->withSession(['member_idx' => null])->postJson('/get-hearts/daily-check-in')->assertUnauthorized();
        $this->assertSame(0, DB::table('heart_histories')->count());
        $this->assertSame(500, (int) DB::table('members')->where('idx', 7)->value('heart_balance'));
    }

    public function test_check_in_requires_message_and_stores_the_configured_fixed_amount(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 7, 'member_code' => 'HeartMember7', 'email' => 'heart@example.test',
            'nickname' => 'heart_fan', 'country_code' => 'KR', 'heart_balance' => 500,
            'member_level' => 1, 'status' => 'active',
        ]);
        $session = ['member_idx' => 7];

        $this->withSession($session)->postJson('/get-hearts/daily-check-in', ['content' => '   ', 'language_code' => 'en'])
            ->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->withSession($session)->postJson('/get-hearts/daily-check-in', ['content' => str_repeat('a', 201), 'language_code' => 'en'])
            ->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->withSession($session)->postJson('/get-hearts/daily-check-in', ['content' => 'Valid message', 'language_code' => 'xx'])
            ->assertUnprocessable()->assertJsonValidationErrors('language_code');

        DB::table('heart_reward_settings')->where('action_code', 'daily_attendance')
            ->update(['heart_amount' => 0]);
        $zero = $this->withSession($session)->postJson('/get-hearts/daily-check-in', ['content' => 'Zero boundary', 'language_code' => 'en']);
        $zero->assertOk()->assertJsonPath('data.amount', 0)->assertJsonPath('data.progress', 1);
        $this->assertDatabaseHas('heart_histories', ['amount' => 0, 'operation_key' => 'daily_attendance:7:'.\App\Support\BusinessTime::today()]);

        $this->travelTo(now('UTC')->addDay());
        DB::table('heart_reward_settings')->where('action_code', 'daily_attendance')
            ->update(['heart_amount' => 500]);
        $maximum = $this->withSession($session)->postJson('/get-hearts/daily-check-in', ['content' => 'Maximum boundary', 'language_code' => 'en']);
        $maximum->assertOk()->assertJsonPath('data.amount', 500);
        $this->assertSame(2, DB::table('daily_check_ins')->count());
    }

    public function test_check_in_and_heart_award_roll_back_together_when_post_insert_fails(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 7, 'member_code' => 'HeartMember7', 'email' => 'heart@example.test',
            'nickname' => 'heart_fan', 'country_code' => 'KR', 'heart_balance' => 500,
            'member_level' => 1, 'status' => 'active',
        ]);
        DB::statement("CREATE TRIGGER fail_daily_check_in BEFORE INSERT ON daily_check_ins BEGIN SELECT RAISE(ABORT, 'forced check-in insert failure'); END");

        $this->withSession(['member_idx' => 7])->postJson('/get-hearts/daily-check-in', ['content' => 'Rollback check', 'language_code' => 'en'])
            ->assertServerError();

        $this->assertSame(500, (int) DB::table('members')->where('idx', 7)->value('heart_balance'));
        $this->assertSame(0, DB::table('heart_histories')->count());
        $this->assertSame(0, DB::table('daily_check_ins')->count());
    }

    public function test_admin_can_configure_all_attendance_reward_stages(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 8, 'member_code' => 'AdminMember08', 'email' => 'admin@example.test',
            'nickname' => 'admin', 'country_code' => 'KR', 'member_level' => 10, 'status' => 'active',
        ]);
        $this->withSession(['member_idx' => 8])->get('/admin/hearts/settings')->assertOk()
            ->assertSee('aria-label="1~9일차 최소 하트"', false)
            ->assertSee('aria-label="1~9일차 최대 하트"', false)
            ->assertSee('aria-label="10일차 지급 하트"', false)
            ->assertSee('aria-label="11~19일차 최소 하트"', false)
            ->assertSee('aria-label="11~19일차 최대 하트"', false)
            ->assertSee('aria-label="20일차 지급 하트"', false);
        $this->withSession(['member_idx' => 8])->put('/admin/hearts/settings/daily_attendance', [
            'heart_amount' => 30, 'min_heart_amount' => 25, 'max_heart_amount' => 30, 'is_enabled' => 1,
        ])->assertRedirect();
        $this->put('/admin/hearts/settings/attendance_mission_bonus', ['heart_amount' => 75, 'is_enabled' => 1])
            ->assertRedirect();
        $this->assertDatabaseHas('heart_reward_settings', ['action_code' => 'daily_attendance', 'min_heart_amount' => 25, 'max_heart_amount' => 30, 'daily_limit' => 1]);
        $this->assertDatabaseHas('heart_reward_settings', ['action_code' => 'attendance_mission_bonus', 'heart_amount' => 75, 'daily_limit' => 0]);
        $this->put('/admin/hearts/settings/attendance_mission_bonus', ['heart_amount' => -1])->assertSessionHasErrors('heart_amount');
        $this->put('/admin/hearts/settings/daily_attendance', ['heart_amount' => '2.5'])->assertSessionHasErrors('heart_amount');
        $this->put('/admin/hearts/settings/attendance_days_11_19', [
            'heart_amount' => 100, 'min_heart_amount' => 301, 'max_heart_amount' => 300,
        ])->assertSessionHasErrors('max_heart_amount');
        $this->put('/admin/hearts/settings/attendance_days_11_19', [
            'heart_amount' => 100, 'min_heart_amount' => 110, 'max_heart_amount' => 290,
        ])->assertRedirect();
        $this->put('/admin/hearts/settings/attendance_day_20', ['heart_amount' => 550])->assertRedirect();
        $this->assertDatabaseHas('heart_reward_settings', ['action_code' => 'attendance_days_11_19', 'min_heart_amount' => 110, 'max_heart_amount' => 290]);
        $this->assertDatabaseHas('heart_reward_settings', ['action_code' => 'attendance_day_20', 'heart_amount' => 550]);
    }

    public function test_admin_comment_range_defaults_to_fixed_amount_and_validates_before_saving(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 8, 'member_code' => 'AdminMember08', 'email' => 'admin@example.test',
            'nickname' => 'admin', 'country_code' => 'KR', 'member_level' => 10, 'status' => 'active',
        ]);

        $settingsPage = $this->withSession(['member_idx' => 8])->get('/admin/hearts/settings')->assertOk()
            ->assertSee('name="heart_amount"', false);
        $this->assertMatchesRegularExpression('/name="min_heart_amount"[^>]*value="10"/', $settingsPage->getContent());
        $this->assertMatchesRegularExpression('/name="max_heart_amount"[^>]*value="10"/', $settingsPage->getContent());
        $this->assertSame(4, substr_count($settingsPage->getContent(), 'name="min_heart_amount"'));
        $this->assertSame(4, substr_count($settingsPage->getContent(), 'name="max_heart_amount"'));

        $payload = ['heart_amount' => 10, 'daily_limit' => 20, 'min_heart_amount' => 4, 'max_heart_amount' => 8, 'is_enabled' => 1];
        $this->withSession(['member_idx' => 8])->put('/admin/hearts/settings/comment_create', $payload)->assertRedirect();
        $setting = DB::table('heart_reward_settings')->where('action_code', 'comment_create')->first();
        $this->assertSame(4, (int) $setting->min_heart_amount);
        $this->assertSame(8, (int) $setting->max_heart_amount);
        $this->assertSame(10, (int) $setting->heart_amount);

        $this->withSession(['member_idx' => 8])->put('/admin/hearts/settings/comment_create', array_replace($payload, [
            'min_heart_amount' => 9, 'max_heart_amount' => 8,
        ]))->assertSessionHasErrors('max_heart_amount');
        $this->withSession(['member_idx' => 8])->put('/admin/hearts/settings/comment_create', array_replace($payload, [
            'min_heart_amount' => -1, 'max_heart_amount' => 8,
        ]))->assertSessionHasErrors('min_heart_amount');
        $this->assertSame(4, (int) DB::table('heart_reward_settings')->where('action_code', 'comment_create')->value('min_heart_amount'));
    }

    public function test_watch_ads_button_is_available_but_direct_reward_stays_blocked(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 7, 'member_code' => 'HeartMember7', 'email' => 'heart@example.test',
            'nickname' => 'heart_fan', 'country_code' => 'KR', 'heart_balance' => 0,
            'member_level' => 1, 'status' => 'active',
        ]);

        $this->assertSame(0, app(HeartRewardManager::class)->award(7, 'watch_ads', 'watch_ads:test-1'));
        $this->assertSame(0, app(HeartRewardManager::class)->award(7, 'watch_ads', 'watch_ads:test-1'));
        $this->assertSame(0, DB::table('heart_histories')->count());
        $this->assertSame(0, (int) DB::table('members')->where('idx', 7)->value('heart_balance'));

        $page = $this->withSession(['member_idx' => 7])->get('/get-hearts')->assertOk();
        $activities = $page->viewData('activities')->keyBy('code');
        $this->assertTrue($activities['watch_ads']->is_enabled);
        $this->assertStringContainsString('data-watch-ad-open', $page->getContent());
    }

    public function test_local_rewarded_ad_preview_respects_settings_and_kst_usage_but_stays_off_in_production(): void
    {
        $this->database();
        config([
            'services.google_ad_manager.rewarded_preview' => false,
            'services.google_ad_manager.rewarded_ad_unit' => '/23378428901/configured_live_unit',
        ]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-30 15:30:00 UTC'));
        DB::table('members')->insert([
            'idx' => 7, 'member_code' => 'AdMember0007', 'email' => 'preview@example.test',
            'nickname' => 'Preview Member', 'member_level' => 1, 'status' => 'active',
        ]);
        DB::table('heart_histories')->insert([
            ['member_idx' => 7, 'amount' => 50, 'reason' => 'ad_reward', 'created_at' => '2026-11-30 14:59:59'],
            ['member_idx' => 7, 'amount' => 50, 'reason' => 'ad_reward', 'created_at' => '2026-11-30 15:00:00'],
        ]);
        $this->get('/get-hearts')->assertOk()
            ->assertSee('data-watch-ad-open', false)
            ->assertSee('data-signed-in="false"', false)
            ->assertSee('data-login-required="'.__('rewarded_ad.login_required').'"', false);
        $this->withSession(['member_idx' => 7])->get('/get-hearts')->assertOk()
            ->assertSee('data-watch-ad-open', false)
            ->assertSee('data-signed-in="true"', false)
            ->assertSee('data-ad-unit="/22639388115/rewarded_web_example"', false)
            ->assertDontSee('/23378428901/configured_live_unit')
            ->assertSee('1 / 10');
        DB::table('members')->insert([
            ['idx' => 8, 'member_code' => 'AdAdmin00008', 'email' => 'admin@example.test', 'nickname' => 'Preview Admin', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 9, 'member_code' => 'AdDummy00009', 'email' => 'dummy@example.test', 'nickname' => 'Preview Dummy', 'member_level' => 1, 'is_dummy' => 1],
        ]);
        foreach ([8, 9] as $memberIdx) {
            $this->withSession(['member_idx' => $memberIdx])->get('/get-hearts')->assertOk()
                ->assertSee('data-watch-ad-open', false)->assertSee('data-signed-in="true"', false);
        }
        $this->withSession(['member_idx' => 8, \App\Http\Middleware\ResolveActivityMember::SESSION_KEY => 9])
            ->get('/get-hearts')->assertOk()->assertSee('data-watch-ad-open', false);

        DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->update(['daily_limit' => 1]);
        $this->get('/get-hearts')->assertOk()->assertSee('data-watch-ad-open', false);
        DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->update(['heart_amount' => 75, 'daily_limit' => 0]);
        $this->get('/get-hearts')->assertOk()->assertSee('data-watch-ad-open', false)
            ->assertSee('+75')->assertSee(__('rewarded_ad.conditions'));

        DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->update(['is_enabled' => 0]);
        $this->get('/get-hearts')->assertOk()->assertDontSee('data-watch-ad-open', false);
        DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->update(['is_enabled' => 1]);

        $this->app->instance('env', 'production');
        $this->get('/get-hearts')->assertOk()->assertDontSee('data-watch-ad-open', false)
            ->assertDontSee('data-ad-unit=', false)->assertDontSee('/23378428901/configured_live_unit');
        $this->assertSame(0, app(HeartRewardManager::class)->award(7, 'watch_ads', 'watch_ads:preview'));
        $this->assertDatabaseCount('heart_histories', 2);
    }

    public function test_production_rewarded_ad_uses_admin_availability_without_preview_flag_or_member_type(): void
    {
        $this->database();
        $this->withSession(['_token' => 'rewarded-ad-test-csrf'])->withHeader('X-CSRF-TOKEN', 'rewarded-ad-test-csrf');
        $this->app->instance('env', 'production');
        $unit = '/23378428901/idolranking_rewarded';
        config([
            'services.google_ad_manager.rewarded_ad_unit' => $unit,
            'services.google_ad_manager.rewarded_production_test' => false,
        ]);
        DB::table('members')->insert([
            ['idx' => 7, 'member_code' => 'AdAdmin00007', 'email' => 'admin-ad@example.test', 'nickname' => 'Ad Admin', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 8, 'member_code' => 'AdMember0008', 'email' => 'member-ad@example.test', 'nickname' => 'Ad Member', 'member_level' => 1, 'is_dummy' => 0],
            ['idx' => 9, 'member_code' => 'AdDummy00009', 'email' => 'dummy-ad@example.test', 'nickname' => 'Ad Dummy', 'member_level' => 1, 'is_dummy' => 1],
        ]);
        DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->update(['is_enabled' => 0]);

        $this->withSession(['member_idx' => 7])->get('/get-hearts')->assertOk()->assertDontSee($unit);

        DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->update(['is_enabled' => 1]);
        foreach ([null, 8, 9, 7] as $memberIdx) {
            $this->withSession(['member_idx' => $memberIdx])->get('/get-hearts')->assertOk()
                ->assertSee('data-watch-ad-open', false)
                ->assertSee('data-ad-unit="'.$unit.'"', false)
                ->assertSee('data-signed-in="'.($memberIdx === null ? 'false' : 'true').'"', false);
        }

        $this->withSession(['member_idx' => 7, \App\Http\Middleware\ResolveActivityMember::SESSION_KEY => 9])
            ->get('/get-hearts')->assertOk()
            ->assertSee('data-watch-ad-open', false)
            ->assertSee('data-ad-unit="'.$unit.'"', false)
            ->assertDontSee('data-watch-ad-diagnostics', false)
            ->assertSee(__('rewarded_ad.conditions'))
            ->assertSee('id="watch-ad-alert"', false)
            ->assertDontSee('id="watch-ad-dialog"', false)
            ->assertDontSee('securepubads.g.doubleclick.net/tag/js/gpt.js')
            ->assertDontSee('/22639388115/rewarded_web_example');

        $this->withSession(['member_idx' => 8, 'impersonator_member_idx' => 7, 'impersonated_member_idx' => 8])
            ->get('/get-hearts')->assertOk()->assertSee('data-watch-ad-open', false)
            ->assertSee('data-signed-in="true"', false);

        foreach ([8, 9, 7] as $memberIdx) {
            $token = $this->withSession(['member_idx' => $memberIdx,
                'impersonator_member_idx' => null, 'impersonated_member_idx' => null,
                \App\Http\Middleware\ResolveActivityMember::SESSION_KEY => null,
                \App\Http\Middleware\ResolveActivityMember::MODE_ENABLED_SESSION_KEY => false,
                \App\Http\Middleware\ResolveActivityMember::MODE_ACTOR_SESSION_KEY => $memberIdx,
            ])->postJson('/ads/rewarded/participations')
                ->assertOk()->json('token');
            $this->postJson('/ads/rewarded/rewards', ['token' => $token])->assertStatus(409);
            $this->postJson('/ads/rewarded/releases', ['token' => $token])->assertOk()
                ->assertJsonPath('released', true);
        }
        DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->update(['heart_amount' => 0]);
        $this->get('/get-hearts')->assertOk()->assertSee('data-watch-ad-open', false);
        $this->postJson('/ads/rewarded/participations')->assertOk();

        $this->assertSame(0, app(HeartRewardManager::class)->award(8, 'watch_ads', 'watch_ads:production-test'));
        $this->assertDatabaseCount('heart_histories', 0);
    }

    public function test_automatic_reward_manager_rejects_admin_and_dummy_recipients(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 7, 'member_code' => 'DummyMember007', 'email' => 'dummy@example.test', 'nickname' => 'dummy', 'heart_balance' => 0, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
            ['idx' => 8, 'member_code' => 'AdminMember008', 'email' => 'admin@example.test', 'nickname' => 'admin', 'heart_balance' => 0, 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active'],
        ]);

        foreach ([7, 8] as $memberIdx) {
            $this->assertSame(0, app(HeartRewardManager::class)->award($memberIdx, 'watch_ads', 'watch_ads:test-'.$memberIdx));
        }

        $this->assertSame(0, DB::table('heart_histories')->count());
        $this->assertSame(0, (int) DB::table('members')->whereIn('idx', [7, 8])->sum('heart_balance'));
    }

    public function test_rewarded_ad_token_pays_once_with_kst_limit_and_reuse(): void
    {
        $this->database();
        $this->withSession(['_token' => 'rewarded-ad-test-csrf'])->withHeader('X-CSRF-TOKEN', 'rewarded-ad-test-csrf');
        $this->app->instance('env', 'production');
        $this->setRewardedAdPayouts(true);
        config(['services.google_ad_manager.rewarded_ad_unit' => '/23378428901/idolranking_rewarded']);
        DB::table('members')->insert(['idx' => 7, 'member_code' => 'Rewarded0007', 'email' => 'rewarded@example.test',
            'nickname' => 'rewarded', 'heart_balance' => 0, 'member_level' => 1, 'status' => 'active']);
        DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->update(['daily_limit' => 2]);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 15:00:01 UTC'));
        $token = $this->withSession(['member_idx' => 7])->postJson('/ads/rewarded/participations')->assertOk()->json('token');
        $this->assertSame(hash('sha256', $token), DB::table('rewarded_ad_participations')->value('token_hash'));
        $this->assertDatabaseMissing('rewarded_ad_participations', ['token_hash' => $token]);
        $this->postJson('/ads/rewarded/participations')->assertStatus(409);
        $this->assertSame(hash('sha256', $token), DB::table('rewarded_ad_participations')->value('token_hash'));
        $this->postJson('/ads/rewarded/rewards', ['token' => $token])->assertOk()
            ->assertJsonPath('amount', 50)->assertJsonPath('heart_balance', 50)->assertJsonPath('progress', 1);
        $this->postJson('/ads/rewarded/rewards', ['token' => $token])->assertStatus(409);
        $this->assertDatabaseHas('heart_histories', ['member_idx' => 7, 'actor_member_idx' => 7,
            'reason' => 'ad_reward', 'amount' => 50, 'operation_key' => 'watch_ads:'.hash('sha256', $token)]);
        $this->assertSame(1, DB::table('heart_histories')->count());
        $next = $this->postJson('/ads/rewarded/participations')->assertOk()->json('token');
        DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->update(['daily_limit' => 1]);
        $this->postJson('/ads/rewarded/participations')->assertStatus(409)
            ->assertJsonPath('message', __('rewarded_ad.limit'));
        $this->postJson('/ads/rewarded/rewards', ['token' => $next])->assertStatus(409)
            ->assertJsonPath('message', __('rewarded_ad.limit'));
        $this->assertSame(50, (int) DB::table('members')->where('idx', 7)->value('heart_balance'));
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-11 15:00:01 UTC'));
        $this->postJson('/ads/rewarded/rewards', ['token' => $next])->assertStatus(409);
    }

    public function test_rewarded_ad_release_expiry_identity_and_payout_switch(): void
    {
        $this->database();
        $this->withSession(['_token' => 'rewarded-ad-test-csrf'])->withHeader('X-CSRF-TOKEN', 'rewarded-ad-test-csrf');
        $this->app->instance('env', 'production');
        $this->setRewardedAdPayouts(true);
        config(['services.google_ad_manager.rewarded_ad_unit' => '/23378428901/idolranking_rewarded']);
        DB::table('members')->insert([
            ['idx' => 7, 'member_code' => 'Rewarded0007', 'email' => 'seven@example.test', 'nickname' => 'seven', 'member_level' => 1, 'status' => 'active'],
            ['idx' => 8, 'member_code' => 'Rewarded0008', 'email' => 'eight@example.test', 'nickname' => 'eight', 'member_level' => 10, 'status' => 'active'],
        ]);
        $token = $this->withSession(['member_idx' => 7])->postJson('/ads/rewarded/participations')->assertOk()->json('token');
        $this->withSession(['member_idx' => 8])->postJson('/ads/rewarded/rewards', ['token' => $token])->assertStatus(409);
        $this->withSession(['member_idx' => 7])->postJson('/ads/rewarded/releases', ['token' => $token])->assertOk()->assertJsonPath('released', true);
        $this->postJson('/ads/rewarded/rewards', ['token' => $token])->assertStatus(409);
        $next = $this->postJson('/ads/rewarded/participations')->assertOk()->json('token');
        $this->setRewardedAdPayouts(false);
        $this->postJson('/ads/rewarded/rewards', ['token' => $next])->assertStatus(409);
        $this->setRewardedAdPayouts(true);
        DB::table('rewarded_ad_participations')->where('member_idx', 7)->update(['expires_at' => now('UTC')->subSecond()]);
        $this->postJson('/ads/rewarded/rewards', ['token' => $next])->assertStatus(409);
        $this->assertDatabaseCount('heart_histories', 0);
        $this->assertSame(0, (int) DB::table('members')->where('idx', 7)->value('heart_balance'));
    }

    public function test_rewarded_ad_keeps_activity_member_and_actor_for_all_account_modes(): void
    {
        $this->database();
        $this->withSession(['_token' => 'rewarded-ad-test-csrf'])->withHeader('X-CSRF-TOKEN', 'rewarded-ad-test-csrf');
        $this->app->instance('env', 'production');
        $this->setRewardedAdPayouts(true);
        config(['services.google_ad_manager.rewarded_ad_unit' => '/23378428901/idolranking_rewarded']);
        DB::table('members')->insert([
            ['idx' => 21, 'member_code' => 'AdNormal0021', 'email' => 'normal@example.test', 'nickname' => 'normal', 'member_level' => 1, 'is_dummy' => 0],
            ['idx' => 22, 'member_code' => 'AdDummy00022', 'email' => 'dummy@example.test', 'nickname' => 'dummy', 'member_level' => 1, 'is_dummy' => 1],
            ['idx' => 23, 'member_code' => 'AdAdmin00023', 'email' => 'admin@example.test', 'nickname' => 'admin', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 24, 'member_code' => 'AdImperson24', 'email' => 'imperson@example.test', 'nickname' => 'imperson', 'member_level' => 1, 'is_dummy' => 0],
        ]);
        $cases = [
            [['member_idx' => 21], 21, 21],
            [['member_idx' => 22], 22, 22],
            [['member_idx' => 23, \App\Http\Middleware\ResolveActivityMember::MODE_ENABLED_SESSION_KEY => false,
                \App\Http\Middleware\ResolveActivityMember::MODE_ACTOR_SESSION_KEY => 23], 23, 23],
            [['member_idx' => 23, \App\Http\Middleware\ResolveActivityMember::SESSION_KEY => 22,
                \App\Http\Middleware\ResolveActivityMember::MODE_ENABLED_SESSION_KEY => true,
                \App\Http\Middleware\ResolveActivityMember::MODE_ACTOR_SESSION_KEY => 23], 22, 23],
            [['member_idx' => 24, 'impersonator_member_idx' => 23, 'impersonated_member_idx' => 24], 24, 23],
        ];
        foreach ($cases as [$session, $recipient, $actor]) {
            $token = $this->withSession($session)->postJson('/ads/rewarded/participations')->assertOk()->json('token');
            $this->postJson('/ads/rewarded/rewards', ['token' => $token])->assertOk();
            $this->assertDatabaseHas('heart_histories', ['member_idx' => $recipient, 'actor_member_idx' => $actor,
                'operation_key' => 'watch_ads:'.hash('sha256', $token)]);
        }
    }

    public function test_rewarded_ad_history_failure_rolls_back_token_and_balance(): void
    {
        $this->database();
        $this->app->instance('env', 'production');
        $this->setRewardedAdPayouts(true);
        config(['services.google_ad_manager.rewarded_ad_unit' => '/23378428901/idolranking_rewarded']);
        DB::table('members')->insert(['idx' => 31, 'member_code' => 'AdRollback31', 'email' => 'rollback@example.test',
            'nickname' => 'rollback', 'heart_balance' => 5, 'member_level' => 1, 'status' => 'active']);
        $manager = app(HeartRewardManager::class);
        $token = $manager->startRewardedAd(31, 31)['token'];
        DB::statement("CREATE TRIGGER reject_ad_history BEFORE INSERT ON heart_histories WHEN NEW.reason = 'ad_reward' BEGIN SELECT RAISE(ABORT, 'test rollback'); END");
        try {
            $manager->finishRewardedAd(31, 31, $token, true);
            $this->fail('Expected the history write to fail.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertNull(DB::table('rewarded_ad_participations')->where('member_idx', 31)->value('used_at'));
            $this->assertSame(5, (int) DB::table('members')->where('idx', 31)->value('heart_balance'));
            $this->assertDatabaseCount('heart_histories', 0);
        }
    }

    public function test_sample_ad_token_never_pays_real_hearts(): void
    {
        $this->database();
        config(['services.google_ad_manager.rewarded_preview' => true]);
        $this->setRewardedAdPayouts(true);
        DB::table('members')->insert(['idx' => 41, 'member_code' => 'AdSample0041', 'email' => 'sample@example.test',
            'nickname' => 'sample', 'heart_balance' => 0, 'member_level' => 1, 'status' => 'active']);
        $token = $this->withSession(['member_idx' => 41])->postJson('/ads/rewarded/participations')->assertOk()->json('token');
        $this->postJson('/ads/rewarded/rewards', ['token' => $token])->assertStatus(409);
        $this->assertDatabaseCount('heart_histories', 0);
        $this->assertSame(0, (int) DB::table('members')->where('idx', 41)->value('heart_balance'));
    }

    public function test_rewarded_ad_start_is_rate_limited_on_the_server(): void
    {
        $this->database();
        config(['services.google_ad_manager.rewarded_preview' => true]);
        DB::table('members')->insert(['idx' => 51, 'member_code' => 'AdRate000051', 'email' => 'rate@example.test',
            'nickname' => 'rate', 'heart_balance' => 0, 'member_level' => 1, 'status' => 'active']);
        $this->withSession(['member_idx' => 51])->postJson('/ads/rewarded/participations')->assertOk();
        for ($attempt = 0; $attempt < 9; $attempt++) {
            $this->postJson('/ads/rewarded/participations')->assertStatus(409);
        }
        $this->postJson('/ads/rewarded/participations')->assertStatus(429);
        $this->assertDatabaseCount('rewarded_ad_participations', 1);
    }

    public function test_missing_watch_ads_setting_saves_from_spoofed_form_and_returns_to_settings(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 61, 'member_code' => 'AdAdmin00061', 'email' => 'admin61@example.test',
            'nickname' => 'admin61', 'member_level' => 10, 'is_dummy' => 0,
        ]);
        DB::table('heart_reward_settings')->where('action_code', 'watch_ads')->delete();
        $otherSetting = DB::table('heart_reward_settings')->where('action_code', 'daily_attendance')->first();
        $url = route('admin.hearts.settings.update', 'watch_ads');
        $this->withSession(['member_idx' => 61])->get(route('admin.hearts.settings'))
            ->assertOk()->assertSee($url);

        $this->post($url, ['_method' => 'PUT', 'heart_amount' => 75, 'daily_limit' => 2,
            'is_enabled' => 1, 'payouts_enabled' => 1])
            ->assertRedirect(route('admin.hearts.settings'))->assertSessionHas('admin_success');
        $this->assertDatabaseHas('heart_reward_settings', [
            'action_code' => 'watch_ads', 'heart_amount' => 75, 'daily_limit' => 2, 'is_enabled' => 1,
        ]);
        $this->assertTrue(\App\Support\RewardedAdSettings::payoutsEnabled());

        $this->post($url, ['_method' => 'PUT', 'heart_amount' => 80, 'daily_limit' => 3])
            ->assertRedirect(route('admin.hearts.settings'))->assertSessionHas('admin_success');
        $this->assertDatabaseHas('heart_reward_settings', [
            'action_code' => 'watch_ads', 'heart_amount' => 80, 'daily_limit' => 3, 'is_enabled' => 0,
        ]);
        $this->assertFalse(\App\Support\RewardedAdSettings::payoutsEnabled());
        $this->assertEquals($otherSetting, DB::table('heart_reward_settings')->where('action_code', 'daily_attendance')->first());
        $this->get(route('admin.hearts.settings'))->assertOk()->assertSee('하트 지급 설정을 저장했습니다.');
    }

    public function test_admin_watch_ads_payout_switch_applies_immediately_to_start_and_reward(): void
    {
        $this->database();
        $this->withSession(['_token' => 'rewarded-ad-test-csrf'])->withHeader('X-CSRF-TOKEN', 'rewarded-ad-test-csrf');
        $this->app->instance('env', 'production');
        config(['services.google_ad_manager.rewarded_ad_unit' => '/23378428901/idolranking_rewarded']);
        DB::table('members')->insert([
            ['idx' => 61, 'member_code' => 'AdAdmin00061', 'email' => 'admin61@example.test', 'nickname' => 'admin61', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 62, 'member_code' => 'AdMember0062', 'email' => 'member62@example.test', 'nickname' => 'member62', 'member_level' => 1, 'is_dummy' => 0],
        ]);
        $this->assertFalse(\App\Support\RewardedAdSettings::payoutsEnabled());
        $this->withSession(['member_idx' => 61])->get('/admin/hearts/settings')->assertOk()->assertSee('실제 하트 지급');
        $url = '/admin/hearts/settings/watch_ads';
        $this->put($url, ['heart_amount' => 75, 'daily_limit' => 2, 'is_enabled' => 1, 'payouts_enabled' => 1])->assertRedirect();
        $this->assertTrue(\App\Support\RewardedAdSettings::payoutsEnabled());
        $token = $this->withSession(['member_idx' => 62])->postJson('/ads/rewarded/participations')->assertOk()->json('token');
        $this->withSession(['member_idx' => 61])->put($url, ['heart_amount' => 75, 'daily_limit' => 2, 'is_enabled' => 1])->assertRedirect();
        $this->assertFalse(\App\Support\RewardedAdSettings::payoutsEnabled());
        $this->withSession(['member_idx' => 62])->postJson('/ads/rewarded/rewards', ['token' => $token])->assertStatus(409);
        $this->assertDatabaseCount('heart_histories', 0);
        $this->withSession(['member_idx' => 61])->put($url, ['heart_amount' => 75, 'daily_limit' => 2, 'is_enabled' => 1, 'payouts_enabled' => 1])->assertRedirect();
        $this->withSession(['member_idx' => 62])->postJson('/ads/rewarded/rewards', ['token' => $token])->assertOk()
            ->assertJsonPath('amount', 75);
        $next = $this->postJson('/ads/rewarded/participations')->assertOk()->json('token');
        $this->withSession(['member_idx' => 61])->put($url, ['heart_amount' => 75, 'daily_limit' => 2, 'payouts_enabled' => 1])->assertRedirect();
        $this->withSession(['member_idx' => 62])->postJson('/ads/rewarded/rewards', ['token' => $next])->assertStatus(409);
        $this->postJson('/ads/rewarded/participations')->assertStatus(409);
        $this->assertDatabaseCount('heart_histories', 1);
    }

    public function test_admin_checking_in_as_a_dummy_keeps_member_and_actor_attribution_separate(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 7, 'member_code' => 'DummyMember007', 'email' => 'dummy@example.test', 'nickname' => 'dummy', 'country_code' => 'KR', 'heart_balance' => 0, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
            ['idx' => 8, 'member_code' => 'AdminMember008', 'email' => 'admin@example.test', 'nickname' => 'admin', 'country_code' => 'KR', 'heart_balance' => 0, 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active'],
        ]);

        $this->withSession(['member_idx' => 8, 'acting_dummy_member_idx' => 7])
            ->postJson('/get-hearts/daily-check-in', ['content' => 'Working as the selected test member.', 'language_code' => 'en'])
            ->assertOk();

        $checkIn = DB::table('daily_check_ins')->first();
        $this->assertSame(7, (int) $checkIn->member_idx);
        $this->assertSame(8, (int) $checkIn->actor_member_idx);
        $this->assertSame(30, (int) $checkIn->awarded_hearts);
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 7, 'actor_member_idx' => 8, 'reason' => 'daily_attendance', 'amount' => 30,
        ]);

        $this->post(route('admin.acting-dummy-mode'), ['enabled' => '0'])->assertRedirect();
        $this->postJson('/get-hearts/daily-check-in', ['content' => 'Admin check-in for their own account.', 'language_code' => 'en'])
            ->assertOk()->assertJsonPath('data.reward_awarded', true)->assertJsonPath('data.amount', 30);
        $adminCheckIn = DB::table('daily_check_ins')->where('member_idx', 8)->first();
        $this->assertSame(30, (int) $adminCheckIn->awarded_hearts);
        $this->assertSame(8, (int) $adminCheckIn->actor_member_idx);
        $this->assertDatabaseHas('heart_histories', ['member_idx' => 8, 'actor_member_idx' => 8, 'reason' => 'daily_attendance', 'amount' => 30]);
        $this->assertDatabaseCount('heart_histories', 2);
    }

    public function test_admin_dummy_mode_claims_partner_banner_reward_for_selected_member_once(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 7, 'member_code' => 'DummyMember007', 'email' => 'dummy@example.test', 'nickname' => 'dummy', 'heart_balance' => 0, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
            ['idx' => 8, 'member_code' => 'AdminMember008', 'email' => 'admin@example.test', 'nickname' => 'admin', 'heart_balance' => 0, 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active'],
        ]);
        DB::table('partner_banners')->insert([
            'idx' => 1, 'title' => 'Partner', 'image_path' => 'storage/partner.png', 'target_url' => 'https://partner.example.test',
            'heart_reward' => 25, 'reward_enabled' => 1, 'is_active' => 1,
        ]);

        $route = route('get-hearts.partner-banners.claim', 1);
        $this->withSession(['member_idx' => 8, 'acting_dummy_member_idx' => 7])
            ->postJson($route)->assertOk()->assertJsonPath('data.heart_balance', 25);
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 7, 'actor_member_idx' => 8, 'amount' => 25,
            'reason' => HeartRewardManager::PARTNER_BANNER_REASON,
        ]);

        $this->postJson($route)->assertStatus(409)->assertJsonPath('already_claimed', true);
        $this->assertSame(25, (int) DB::table('members')->where('idx', 7)->value('heart_balance'));
        $this->assertSame(1, DB::table('heart_histories')->where('member_idx', 7)->count());
    }

    public function test_get_hearts_aggregates_use_the_kst_calendar_day(): void
    {
        $this->database();
        \Illuminate\Support\Carbon::setTestNow('2026-10-17 00:30:00 UTC');

        try {
            DB::table('members')->insert([
                'idx' => 7, 'member_code' => 'HeartMember7', 'email' => 'heart@example.test',
                'nickname' => 'heart_fan', 'country_code' => 'KR', 'heart_balance' => 500,
                'member_level' => 1, 'is_dummy' => 0, 'status' => 'active',
            ]);
            DB::table('heart_histories')->insert([
                ['member_idx' => 7, 'amount' => 80, 'reason' => 'fan_post_reward', 'operation_key' => 'old-day', 'created_at' => '2026-10-16 23:59:59'],
                ['member_idx' => 7, 'amount' => 25, 'reason' => 'fan_post_reward', 'operation_key' => 'utc-today', 'created_at' => '2026-10-17 00:00:01'],
            ]);
            DB::table('daily_check_ins')->insert([
                ['member_idx' => 7, 'actor_member_idx' => 7, 'content' => 'Previous UTC day', 'awarded_hearts' => 100, 'check_in_date' => '2026-10-16'],
                ['member_idx' => 7, 'actor_member_idx' => 7, 'content' => 'Current UTC day', 'awarded_hearts' => 0, 'check_in_date' => '2026-10-17'],
            ]);

            $response = $this->withSession(['member_idx' => 7])->get('/get-hearts')->assertOk();
            $response->assertViewHas('todayEarned', 105)
                ->assertViewHas('activities', fn ($activities) =>
                    $activities->firstWhere('code', 'fan_post_create')->progress === 2
                    && $activities->firstWhere('code', 'daily_attendance')->progress === 1
                );
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
        }
    }

    public function test_legacy_utc_date_key_cannot_repeat_attendance_in_the_same_kst_day(): void
    {
        $this->database();
        \Illuminate\Support\Carbon::setTestNow('2026-11-29 16:00:00 UTC');

        try {
            DB::table('members')->insert([
                'idx' => 7, 'member_code' => 'HeartMember7', 'email' => 'heart@example.test',
                'nickname' => 'heart_fan', 'heart_balance' => 100, 'member_level' => 1,
                'is_dummy' => 0, 'status' => 'active',
            ]);
            DB::table('daily_check_ins')->insert([
                'member_idx' => 7, 'actor_member_idx' => 7, 'content' => 'Previous UTC key',
                'awarded_hearts' => 100, 'check_in_date' => '2026-11-29',
                'created_at' => '2026-11-29 15:30:00',
            ]);

            $this->withSession(['member_idx' => 7])->postJson('/get-hearts/daily-check-in', [
                'content' => 'Another post', 'language_code' => 'en',
            ])->assertStatus(409)->assertJsonPath('already_claimed', true);
            $this->assertSame(1, DB::table('daily_check_ins')->count());
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
        }
    }
}
