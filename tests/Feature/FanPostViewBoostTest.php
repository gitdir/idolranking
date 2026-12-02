<?php

namespace Tests\Feature;

use App\Support\AutomaticFanPostLikes;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class FanPostViewBoostTest extends TestCase
{
    private function database(): void
    {
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('The isolated database tests require pdo_sqlite.');
        }

        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, email TEXT, nickname TEXT, country_code TEXT, profile_image_path TEXT, heart_balance INTEGER DEFAULT 0, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT 'active', deleted_at TEXT)");
        DB::statement("CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT ('test-' || lower(hex(randomblob(8)))), status TEXT DEFAULT 'active')");
        DB::statement("CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY, fan_post_code TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT ('Fp' || hex(randomblob(5))), member_idx INTEGER DEFAULT 2, idol_idx INTEGER, status TEXT, deleted_at TEXT, view_count INTEGER DEFAULT 0, media_type TEXT DEFAULT 'image')");
        DB::statement("CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, updated_by_member_idx INTEGER, updated_at TEXT)");
        DB::statement("CREATE TABLE admin_activity_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)");

        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'AdminCode001', 'email' => 'admin@example.test', 'nickname' => 'Admin', 'member_level' => 10],
            ['idx' => 2, 'member_code' => 'MemberCode001', 'email' => 'member@example.test', 'nickname' => 'Member', 'member_level' => 1],
        ]);
        DB::table('idols')->insert([
            ['idx' => 1, 'status' => 'active'],
            ['idx' => 2, 'status' => 'inactive'],
        ]);
        DB::table('fan_posts')->insert([
            ['idx' => 1, 'idol_idx' => 1, 'status' => 'published', 'deleted_at' => null],
            ['idx' => 2, 'idol_idx' => 1, 'status' => 'published', 'deleted_at' => null],
            ['idx' => 3, 'idol_idx' => 1, 'status' => 'hidden', 'deleted_at' => null],
            ['idx' => 4, 'idol_idx' => 1, 'status' => 'published', 'deleted_at' => '2026-10-01 00:00:00'],
            ['idx' => 5, 'idol_idx' => 2, 'status' => 'published', 'deleted_at' => null],
        ]);
    }

    public function test_admin_toggle_controls_one_random_view_increment_per_run(): void
    {
        $this->database();

        $this->withSession(['member_idx' => 1])->get(route('admin.settings.edit', 'management'))
            ->assertOk()->assertSee('팬포스트 조회수 자동 증가');

        Artisan::call('fan-posts:boost-views');
        $this->assertSame([0, 0, 0, 0, 0], DB::table('fan_posts')->orderBy('idx')->pluck('view_count')->all());

        $this->withSession(['member_idx' => 2])->put(route('admin.settings.update', 'management'), [
            'fan_post_view_boost_enabled' => '1',
            'dummy_auto_vote_enabled' => '0', 'dummy_auto_create_enabled' => '0', 'dummy_auto_vote_interval_minutes' => 5,
            'dummy_auto_vote_min_hearts' => 10, 'dummy_auto_vote_max_hearts' => 50,
        ])->assertForbidden();

        $this->withSession(['member_idx' => 1])->put(route('admin.settings.update', 'management'), [
            'fan_post_view_boost_enabled' => '1',
            'dummy_auto_vote_enabled' => '0', 'dummy_auto_create_enabled' => '0', 'dummy_auto_vote_interval_minutes' => 5,
            'dummy_auto_vote_min_hearts' => 10, 'dummy_auto_vote_max_hearts' => 50,
        ])->assertRedirect();
        $this->assertDatabaseHas('site_settings', ['setting_key' => 'fan_post_view_boost_enabled', 'setting_value' => '1']);

        Artisan::call('fan-posts:boost-views');
        $views = DB::table('fan_posts')->orderBy('idx')->pluck('view_count')->all();
        $this->assertSame(1, count(array_filter($views, fn ($count) => (int) $count > 0)));
        $this->assertGreaterThanOrEqual(1, (int) $views[0] + (int) $views[1]);
        $this->assertLessThanOrEqual(5, (int) $views[0] + (int) $views[1]);
        $this->assertSame([0, 0, 0], array_map('intval', array_slice($views, 2)));

        $this->withSession(['member_idx' => 1])->put(route('admin.settings.update', 'management'), [
            'fan_post_view_boost_enabled' => '0',
            'dummy_auto_vote_enabled' => '0', 'dummy_auto_create_enabled' => '0', 'dummy_auto_vote_interval_minutes' => 5,
            'dummy_auto_vote_min_hearts' => 10, 'dummy_auto_vote_max_hearts' => 50,
        ])->assertRedirect();
        Artisan::call('fan-posts:boost-views');
        $this->assertSame($views, DB::table('fan_posts')->orderBy('idx')->pluck('view_count')->all());
    }

    public function test_automatic_likes_persist_settings_and_only_record_eligible_pairs_at_the_configured_interval(): void
    {
        $this->database();
        DB::statement('CREATE TABLE fan_post_likes (fan_post_idx INTEGER, member_idx INTEGER, actor_member_idx INTEGER, created_at TEXT, PRIMARY KEY (fan_post_idx, member_idx))');
        DB::table('members')->insert([
            ['idx' => 3, 'is_dummy' => 1, 'status' => 'active'],
            ['idx' => 4, 'is_dummy' => 1, 'status' => 'inactive'],
        ]);
        DB::table('fan_posts')->where('idx', 2)->update(['member_idx' => 3]);
        DB::table('fan_posts')->insert([
            ['idx' => 6, 'idol_idx' => null, 'status' => 'published'],
            ['idx' => 7, 'idol_idx' => null, 'status' => 'published'],
        ]);
        DB::table('fan_post_likes')->insert(['fan_post_idx' => 6, 'member_idx' => 3]);
        DB::table('fan_posts')->where('idx', 7)->update(['media_type' => 'youtube']);
        Log::spy();

        $automation = app(AutomaticFanPostLikes::class);
        $automation->run();
        $this->assertDatabaseCount('fan_post_likes', 1);
        $this->withSession(['member_idx' => 1])->get(route('admin.settings.edit', 'management'))
            ->assertOk()->assertSeeInOrder(['팬포스트 조회수 자동 증가', '팬포스트 자동 좋아요', '더미 계정 자동투표']);
        $settings = [
            'fan_post_view_boost_enabled' => '0',
            AutomaticFanPostLikes::ENABLED => '1',
            AutomaticFanPostLikes::INTERVAL => '3',
            'dummy_auto_vote_enabled' => '0', 'dummy_auto_create_enabled' => '0',
            'dummy_auto_vote_interval_minutes' => 5, 'dummy_auto_vote_min_hearts' => 10, 'dummy_auto_vote_max_hearts' => 50,
        ];
        $this->put(route('admin.settings.update', 'management'), [AutomaticFanPostLikes::INTERVAL => 0] + $settings)
            ->assertSessionHasErrors(AutomaticFanPostLikes::INTERVAL);
        $this->put(route('admin.settings.update', 'management'), $settings)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('site_settings', ['setting_key' => AutomaticFanPostLikes::ENABLED, 'setting_value' => '1']);
        $this->assertDatabaseHas('site_settings', ['setting_key' => AutomaticFanPostLikes::INTERVAL, 'setting_value' => '3']);

        $this->travelTo(now('UTC')->startOfMinute(), function () use ($automation): void {
            $automation->run();
            $automation->run();
            $this->travel(2)->minutes();
            $automation->run();
            $this->assertDatabaseCount('fan_post_likes', 2);
            $this->travel(1)->minutes();
            $automation->run();
            $this->assertDatabaseCount('fan_post_likes', 3);
            $this->travel(3)->minutes();
            $automation->run();
            $this->assertDatabaseCount('fan_post_likes', 3);
        });
        $this->assertDatabaseHas('fan_post_likes', ['fan_post_idx' => 1, 'member_idx' => 3, 'actor_member_idx' => null]);
        $this->assertDatabaseHas('fan_post_likes', ['fan_post_idx' => 7, 'member_idx' => 3]);
        $this->put(route('admin.settings.update', 'management'), [AutomaticFanPostLikes::ENABLED => '0'] + $settings)
            ->assertSessionHasNoErrors();
        DB::table('fan_posts')->insert(['idx' => 8, 'status' => 'published']);
        $this->travelTo(now('UTC')->addDay(), fn () => $automation->run());
        $this->assertDatabaseCount('fan_post_likes', 3);
        Log::shouldHaveReceived('info')->with('Scheduled fan post like completed.', ['result' => 'no_eligible_pair'])->once();
    }
}
