<?php

namespace Tests\Feature;

use App\Support\WeeklyMission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WeeklyMissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT 'active', deleted_at TEXT, heart_balance INTEGER DEFAULT 0, updated_at TEXT)");
        DB::statement('CREATE TABLE heart_reward_settings (idx INTEGER PRIMARY KEY, action_code TEXT UNIQUE, action_name TEXT, heart_amount INTEGER, daily_limit INTEGER, is_enabled INTEGER, updated_at TEXT)');
        DB::statement('CREATE TABLE admin_activity_logs (idx INTEGER PRIMARY KEY, actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE heart_histories (idx INTEGER PRIMARY KEY, member_idx INTEGER, actor_member_idx INTEGER, amount INTEGER, balance_after INTEGER, reason TEXT, operation_key TEXT, vote_idx INTEGER, comment_idx INTEGER, reversal_of_history_idx INTEGER, memo TEXT, created_at TEXT, UNIQUE (member_idx, operation_key))');
        DB::statement('CREATE TABLE idols (idx INTEGER PRIMARY KEY, type TEXT, status TEXT)');
        DB::statement('CREATE TABLE idol_votes (member_idx INTEGER, idol_idx INTEGER, heart_amount INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY, member_idx INTEGER, idol_idx INTEGER, status TEXT, deleted_at TEXT, media_type TEXT, image_path TEXT, youtube_video_id TEXT, published_at TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE fan_post_likes (fan_post_idx INTEGER, member_idx INTEGER, actor_member_idx INTEGER, created_at TEXT)');
        DB::table('members')->insert([['idx' => 1], ['idx' => 2], ['idx' => 99]]);
        DB::table('idols')->insert(['idx' => 1, 'type' => 'individual', 'status' => 'active']);
        foreach ([...WeeklyMission::MISSIONS, WeeklyMission::BONUS => ['count' => 0, 'amount' => WeeklyMission::BONUS_AMOUNT]] as $code => $setting) {
            DB::table('heart_reward_settings')->insert([
                'action_code' => $code, 'heart_amount' => $setting['amount'], 'daily_limit' => $setting['count'], 'is_enabled' => 1,
            ]);
        }
        $this->travelTo(CarbonImmutable::parse('2026-11-24 16:00:00', 'UTC'));
    }

    public function test_votes_use_distinct_korean_days_and_reset_at_monday_midnight(): void
    {
        DB::table('heart_reward_settings')->where('action_code', 'weekly_vote_days')->update(['daily_limit' => 2]);
        $this->vote('2026-11-22 14:59:59');
        $this->vote('2026-11-22 15:00:00');
        $this->vote('2026-11-23 14:59:59');
        $missions = app(WeeklyMission::class);
        $this->assertSame(1, $missions->state(1)['rows']['weekly_vote_days']['progress']);
        $this->assertSame(0, $missions->afterActivity('weekly_vote_days', 1, 99));

        $this->vote('2026-11-23 15:00:00');
        $this->assertSame(100, $missions->afterActivity('weekly_vote_days', 1, 99));
        $this->assertSame(100, $missions->afterActivity('weekly_vote_days', 1, 99));
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 1, 'actor_member_idx' => 99, 'amount' => 100, 'operation_key' => 'weekly_vote_days:1:2026-11-23',
        ]);
        $this->assertDatabaseHas('members', ['idx' => 99, 'heart_balance' => 0]);

        $this->travelTo(CarbonImmutable::parse('2026-11-29 15:00:00', 'UTC'));
        $this->assertSame(0, $missions->state(1)['rows']['weekly_vote_days']['progress']);
        $this->assertFalse($missions->state(1)['rows']['weekly_vote_days']['paid']);
        $this->assertDatabaseCount('heart_histories', 1);
    }

    public function test_default_rewards_require_five_days_and_twenty_distinct_likes(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 16:00:00', 'UTC'));
        foreach (range(22, 26) as $day) {
            $this->vote("2026-11-$day 15:00:00");
        }

        $missions = app(WeeklyMission::class);
        $this->assertSame(100, $missions->afterActivity('weekly_vote_days', 1, 99));

        foreach (range(1, 20) as $idx) {
            $this->postRecord($idx, 2);
        }
        $this->postRecord(21, 1);
        $this->postRecord(22, 2, '2026-11-24 00:00:00');
        foreach ([...range(1, 19), 1, 21, 22] as $idx) {
            $this->like($idx);
        }

        $this->assertSame([5, 19], array_column($missions->state(1)['rows'], 'progress'));
        $this->assertSame(100, $missions->afterActivity('weekly_likes', 1, 99));
        $this->assertFalse($missions->state(1)['bonus_paid']);

        $this->like(20);
        $this->assertSame(300, $missions->afterActivity('weekly_likes', 1, 99));
        $this->assertSame(300, $missions->afterActivity('weekly_likes', 1, 99));
        $this->assertTrue($missions->state(1)['bonus_paid']);
        $this->assertDatabaseCount('heart_histories', 3);
    }

    public function test_admin_settings_are_validated_and_used_for_future_rewards(): void
    {
        DB::table('members')->where('idx', 99)->update(['member_level' => 10]);
        $route = route('admin.hearts.settings.weekly-missions');
        $input = ['weekly_enabled' => 1, 'bonus_amount' => 43, 'missions' => []];
        foreach (WeeklyMission::MISSIONS as $code => $mission) {
            $input['missions'][$code] = ['enabled' => 0, 'count' => $mission['count'], 'amount' => $mission['amount']];
        }
        $input['missions']['weekly_vote_days'] = ['enabled' => 1, 'count' => 8, 'amount' => 17];
        $this->withSession(['member_idx' => 99])->putJson($route, $input)
            ->assertUnprocessable()->assertJsonValidationErrors('missions.weekly_vote_days.count');
        $input['missions']['weekly_vote_days']['count'] = 1;
        $this->put($route, $input)->assertRedirect(route('admin.hearts.settings').'#weekly-mission-settings');
        $this->assertDatabaseHas('admin_activity_logs', ['actor_member_idx' => 99, 'action' => 'heart_reward_setting_updated']);

        $this->vote('2026-11-24 00:00:00');
        $missions = app(WeeklyMission::class);
        $this->assertSame(17, $missions->state(1)['rows']['weekly_vote_days']['amount']);
        $this->assertSame(60, $missions->afterActivity('weekly_vote_days', 1, 1));
        $this->assertTrue($missions->state(1)['bonus_paid']);
        $this->assertDatabaseCount('heart_histories', 2);
    }

    private function vote(string $date): void
    {
        DB::table('idol_votes')->insert(['member_idx' => 1, 'idol_idx' => 1, 'heart_amount' => 1, 'created_at' => $date]);
    }

    private function postRecord(int $idx, int $member, ?string $deleted = null): void
    {
        DB::table('fan_posts')->insert([
            'idx' => $idx, 'member_idx' => $member, 'status' => 'published', 'media_type' => 'text', 'deleted_at' => $deleted,
            'created_at' => '2026-11-24 00:00:00', 'published_at' => '2026-11-24 00:00:00',
        ]);
    }

    private function like(int $postIdx): void
    {
        DB::table('fan_post_likes')->insert([
            'fan_post_idx' => $postIdx, 'member_idx' => 1, 'actor_member_idx' => 99,
            'created_at' => '2026-11-24 00:00:00',
        ]);
    }
}
