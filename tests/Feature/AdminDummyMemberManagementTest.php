<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminDummyMemberManagementTest extends TestCase
{
    private function database(): void
    {
        DB::statement('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)');
        $this->createMemberFanGardenTables();
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('The isolated dummy member tests require pdo_sqlite.');
        }

        DB::statement('CREATE TABLE members (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_code TEXT UNIQUE, email TEXT UNIQUE, password_hash TEXT, nickname TEXT UNIQUE, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, favorite_idol_1_idx INTEGER, favorite_idol_2_idx INTEGER, favorite_idol_3_idx INTEGER, status TEXT DEFAULT \'active\', country_code TEXT, profile_image_path TEXT, heart_balance INTEGER DEFAULT 0, email_verified_at TEXT, last_login_at TEXT, password_changed_at TEXT, created_by_member_idx INTEGER, referred_by_member_idx INTEGER, deleted_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement("CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT ('test-' || lower(hex(randomblob(8)))), name TEXT, type TEXT, status TEXT)");
        DB::statement('CREATE TABLE admin_activity_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE member_login_histories (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER, login_type TEXT, result TEXT, ip_address TEXT, user_agent TEXT, failure_reason TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE member_social_accounts (member_idx INTEGER, provider TEXT, provider_user_id TEXT, UNIQUE (member_idx, provider))');
        DB::statement('CREATE TABLE heart_histories (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER, amount INTEGER, balance_after INTEGER, reason TEXT, vote_idx INTEGER, comment_idx INTEGER, reversal_of_history_idx INTEGER, operation_key TEXT, actor_member_idx INTEGER, memo TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY AUTOINCREMENT, fan_post_code TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT (\'Fp\' || hex(randomblob(5))), member_idx INTEGER, title TEXT, status TEXT, queued_at TEXT, published_at TEXT, deleted_at TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE restricted_nicknames (idx INTEGER PRIMARY KEY AUTOINCREMENT, word TEXT, match_type TEXT, is_enabled INTEGER)');

        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'AdminCode001', 'email' => 'admin@example.test', 'password_hash' => Hash::make('AdminPass123'), 'nickname' => 'admin_user', 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active'],
            ['idx' => 2, 'member_code' => 'NormalCode01', 'email' => 'member@example.test', 'password_hash' => Hash::make('MemberPass123'), 'nickname' => 'normal_user', 'member_level' => 1, 'is_dummy' => 0, 'status' => 'active'],
        ]);
    }

    private function validDummy(array $overrides = []): array
    {
        return array_replace([
            'email' => 'Dummy.Account@example.test',
            'nickname' => 'dummy_account',
            'country_code' => 'KR',
            'password' => 'DummyPass123',
            'password_confirmation' => 'DummyPass123',
        ], $overrides);
    }

    public function test_real_admin_can_assign_a_reserved_nickname_but_other_nickname_rules_still_apply(): void
    {
        $this->database();
        DB::statement('ALTER TABLE idols ADD COLUMN english_name TEXT');
        DB::table('idols')->insert(['idx' => 10, 'name' => '방탄소년단', 'english_name' => 'BTS', 'type' => 'group', 'status' => 'active']);
        DB::table('restricted_nicknames')->insert(['word' => 'blocked', 'match_type' => 'contains', 'is_enabled' => 1]);
        $route = route('admin.members.nickname', 2);

        $this->patch($route, ['nickname' => 'BTS'])->assertRedirect();
        $this->withSession(['member_idx' => 2])->patch($route, ['nickname' => 'BTS'])->assertForbidden();
        DB::table('members')->where('idx', 1)->update(['is_dummy' => 1]);
        $this->withSession(['member_idx' => 1])->patch($route, ['nickname' => 'BTS'])->assertForbidden();
        DB::table('members')->where('idx', 1)->update(['is_dummy' => 0]);

        $this->withSession(['member_idx' => 1])->from(route('admin.members.show', 2))
            ->patch($route, ['nickname' => ' BTS '])->assertRedirect(route('admin.members.show', 2));
        $this->assertDatabaseHas('members', ['idx' => 2, 'nickname' => 'BTS']);
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_member_idx' => 1, 'action' => 'member_nickname_changed', 'target_type' => 'member',
            'target_idx' => 2, 'summary' => 'normal_user → BTS',
        ]);
        $this->assertNotNull(DB::table('admin_activity_logs')->where('action', 'member_nickname_changed')->value('created_at'));
        $this->get(route('admin.members.show', 2))->assertOk()
            ->assertSee('data-open-admin-dialog="member-nickname-dialog"', false)
            ->assertSee('value="BTS"', false)->assertSee('normal_user → BTS');
        $this->get(route('admin.activity-logs.index'))->assertOk()->assertSee('닉네임 수정');
        $this->patch($route, ['nickname' => 'BTS'])->assertRedirect(route('admin.members.show', 2));
        $this->assertSame(1, DB::table('admin_activity_logs')->where('action', 'member_nickname_changed')->count());

        foreach (['admin_user', 'x', str_repeat('가', 21), 'blocked-name'] as $nickname) {
            $this->withSession(['member_idx' => 1])->patch($route, ['nickname' => $nickname])
                ->assertSessionHasErrors('nickname');
        }
        $this->assertDatabaseHas('members', ['idx' => 2, 'nickname' => 'BTS']);
        $this->assertSame(1, DB::table('admin_activity_logs')->where('action', 'member_nickname_changed')->count());

        DB::statement('CREATE TABLE idol_localizations (idol_idx INTEGER, language_code TEXT, localized_name TEXT)');
        DB::table('idol_localizations')->insert(['idol_idx' => 10, 'language_code' => 'ja', 'localized_name' => '防弾少年団']);
        $this->assertTrue(\Illuminate\Support\Facades\Validator::make(
            ['nickname' => '防弾少年団'], ['nickname' => [new \App\Rules\AllowedNickname]],
        )->fails());
        $this->withSession(['member_idx' => 1])->patch($route, ['nickname' => '防弾少年団'])
            ->assertRedirect(route('admin.members.show', 2));
        $this->assertDatabaseHas('members', ['idx' => 2, 'nickname' => '防弾少年団']);
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_member_idx' => 1, 'action' => 'member_nickname_changed',
            'target_idx' => 2, 'summary' => 'BTS → 防弾少年団',
        ]);
    }

    public function test_members_show_the_google_icon_only_for_linked_accounts(): void
    {
        $this->database();
        DB::table('members')->where('idx', 1)->update(['email' => 'unlinked@gmail.com']);
        DB::table('member_social_accounts')->insert([
            'member_idx' => 2, 'provider' => 'google', 'provider_user_id' => 'google-test-subject',
        ]);

        $this->withSession(['member_idx' => 1])->get(route('admin.members.index', ['q' => 'normal_user']))
            ->assertOk()->assertSee('class="admin-member-google-icon"', false)
            ->assertDontSee('google-test-subject');
        $this->get(route('admin.members.index', ['q' => 'unlinked@gmail.com']))
            ->assertOk()->assertSee('admin_user')->assertDontSee('class="admin-member-google-icon"', false);
    }

    public function test_member_search_and_pagination_keep_the_admin_layout(): void
    {
        $this->database();
        $rows = [];
        for ($idx = 3; $idx <= 27; $idx++) {
            $rows[] = [
                'idx' => $idx,
                'member_code' => 'Member'.str_pad((string) $idx, 6, '0', STR_PAD_LEFT),
                'email' => 'member'.$idx.'@example.test',
                'nickname' => $idx === 27 ? '은하리본' : 'member_'.$idx,
            ];
        }
        DB::table('members')->insert($rows);

        $this->withSession(['member_idx' => 1])->get(route('admin.members.index'))
            ->assertOk()->assertSee('aria-label="페이지 이동"', false)
            ->assertDontSee('Showing 1 to 20');
        $this->withSession(['member_idx' => 1])->get(route('admin.members.index', ['page' => 2]))
            ->assertOk()->assertSee('member_3');
        $this->withSession(['member_idx' => 1])->get(route('admin.members.index', ['q' => '은하리본']))
            ->assertOk()->assertSee('은하리본');
    }

    public function test_member_list_includes_withdrawn_accounts_and_combines_filters_without_management_actions(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 3, 'member_code' => 'Withdrawn0003', 'email' => 'retained@example.test',
            'nickname' => null, 'is_dummy' => 0, 'status' => 'inactive',
            'deleted_at' => '2026-12-13 02:30:00', 'created_at' => '2026-01-01 00:00:00',
        ]);

        $list = $this->withSession(['member_idx' => 1])->get(route('admin.members.index'));
        $list->assertOk()->assertSee('retained@example.test')->assertSee('Withdrawn0003')
            ->assertSee('admin-status-withdrawn')->assertSee('탈퇴일 2026-12-13 11:30')
            ->assertViewHas('members', fn ($members) => $members->total() === 3);
        $row = explode('</tr>', explode('Withdrawn0003', $list->getContent())[1])[0];
        $this->assertStringNotContainsString('data-heart-member=', $row);
        $this->assertStringNotContainsString('data-impersonate-member=', $row);
        $this->assertStringNotContainsString('admin-inline-action', $row);

        $this->get(route('admin.members.index', ['dummy' => '0', 'status' => 'withdrawn', 'q' => 'retained@example.test']))
            ->assertOk()->assertViewHas('members', fn ($members) => $members->total() === 1)
            ->assertSee('Withdrawn0003')->assertDontSee('normal_user');
        $this->get(route('admin.members.index', ['status' => 'active']))
            ->assertOk()->assertViewHas('members', fn ($members) => $members->total() === 2)
            ->assertDontSee('Withdrawn0003');
        $this->get(route('admin.members.index', ['status' => 'suspended']))
            ->assertOk()->assertViewHas('members', fn ($members) => $members->total() === 0);
        $this->get(route('admin.members.show', 3))->assertNotFound();
        $this->patch(route('admin.members.status', 3), ['status' => 'active', 'reason' => 'test'])->assertNotFound();
    }

    public function test_admin_creates_audited_dummy_account_that_can_log_in_normally(): void
    {
        $this->database();
        DB::table('idols')->insert(['idx' => 10, 'name' => 'Favorite Idol', 'type' => 'individual', 'status' => 'active']);

        $page = $this->withSession(['member_idx' => 1])->get(route('admin.members.dummy.create'))
            ->assertOk()->assertSee('더미 계정 생성');
        $this->assertStringContainsString('name="password_confirmation"', $page->getContent());

        $this->withSession(['member_idx' => 1])->post(route('admin.members.dummy.store'), $this->validDummy([
            'favorite_idol_1_idx' => 10,
        ]))
            ->assertRedirect();
        $dummy = DB::table('members')->where('email', 'dummy.account@example.test')->first();

        $this->assertNotNull($dummy);
        $this->assertSame(1, (int) $dummy->member_level);
        $this->assertSame(1, (int) $dummy->is_dummy);
        $this->assertSame(10, (int) $dummy->favorite_idol_1_idx);
        $this->assertSame(1, (int) $dummy->created_by_member_idx);
        $this->assertSame('active', $dummy->status);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{12}$/', $dummy->member_code);
        $this->assertTrue(Hash::check('DummyPass123', $dummy->password_hash));
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_member_idx' => 1, 'action' => 'dummy_member_created',
            'target_type' => 'dummy_member', 'target_idx' => $dummy->idx,
        ]);
        $this->assertSame(0, DB::table('heart_histories')->count());

        $this->withSession([])->postJson('/login', [
            'email' => 'dummy.account@example.test', 'password' => 'DummyPass123',
        ])->assertOk()->assertJson(['success' => true])->assertSessionHas('member_idx', $dummy->idx);
    }

    public function test_guests_and_normal_members_cannot_create_dummy_accounts(): void
    {
        $this->database();

        $this->post(route('admin.members.dummy.store'), $this->validDummy())->assertRedirect('/en');
        $this->withSession(['member_idx' => 2])->post(route('admin.members.dummy.store'), $this->validDummy())->assertForbidden();

        $this->assertSame(2, DB::table('members')->count());
        $this->assertSame(0, DB::table('admin_activity_logs')->count());
    }

    public function test_dummy_accounts_are_identified_filterable_and_use_existing_suspend_restore_audit(): void
    {
        $this->database();
        $this->withSession(['member_idx' => 1])->post(route('admin.members.dummy.store'), $this->validDummy())->assertRedirect();
        $dummy = DB::table('members')->where('is_dummy', 1)->first();

        $list = $this->withSession(['member_idx' => 1])->get(route('admin.members.index', ['dummy' => 1]))
            ->assertOk()->assertSee('dummy_account')->assertSee('더미 계정');
        $this->assertStringNotContainsString('normal_user', $list->getContent());
        $this->get(route('admin.members.index', ['dummy' => 0, 'q' => 'example.test', 'sort' => 'nickname', 'direction' => 'asc']))
            ->assertOk()->assertSeeInOrder(['admin_user', 'normal_user'])
            ->assertSee('<option value="0" selected>더미 계정 제외</option>', false)
            ->assertDontSee('dummy_account');
        $this->get(route('admin.members.show', $dummy->idx))->assertOk()->assertSee('생성 관리자 회원 ID')->assertSee('더미 계정 생성');
        $this->get(route('admin.activity-logs.index'))->assertOk()->assertSee('더미 계정 생성')->assertSee('더미 회원');

        $this->from(route('admin.members.show', $dummy->idx))->withSession(['member_idx' => 1])
            ->patch(route('admin.members.status', $dummy->idx), ['status' => 'suspended', 'reason' => '테스트 제한'])
            ->assertRedirect();
        $this->assertDatabaseHas('members', ['idx' => $dummy->idx, 'status' => 'suspended', 'is_dummy' => 1]);
        $this->assertDatabaseHas('admin_activity_logs', ['actor_member_idx' => 1, 'action' => 'member_restricted', 'target_idx' => $dummy->idx]);

        $this->from(route('admin.members.show', $dummy->idx))->withSession(['member_idx' => 1])
            ->patch(route('admin.members.status', $dummy->idx), ['status' => 'active', 'reason' => '테스트 복원'])
            ->assertRedirect();
        $this->assertDatabaseHas('members', ['idx' => $dummy->idx, 'status' => 'active', 'is_dummy' => 1]);
        $this->assertDatabaseHas('admin_activity_logs', ['actor_member_idx' => 1, 'action' => 'member_restored', 'target_idx' => $dummy->idx]);
    }

    public function test_dummy_creation_validates_credentials_and_never_accepts_client_role_flags(): void
    {
        $this->database();

        $this->withSession(['member_idx' => 1])->from(route('admin.members.dummy.create'))
            ->post(route('admin.members.dummy.store'), $this->validDummy([
                'email' => 'admin@example.test', 'nickname' => 'x', 'password' => 'weak',
                'password_confirmation' => 'different', 'member_level' => 10, 'is_dummy' => 0,
            ]))->assertSessionHasErrors(['email', 'nickname', 'password']);

        $this->withSession(['member_idx' => 1])->post(route('admin.members.dummy.store'), $this->validDummy([
            'member_level' => 10, 'is_dummy' => 0,
        ]))->assertRedirect();
        $created = DB::table('members')->where('email', 'dummy.account@example.test')->first();
        $this->assertSame(1, (int) $created->member_level);
        $this->assertSame(1, (int) $created->is_dummy);
        $this->assertSame(3, DB::table('members')->count());
    }

    public function test_restricted_nickname_validation_uses_korean_admin_feedback(): void
    {
        $this->database();
        DB::table('restricted_nicknames')->insert([
            'word' => 'blocked', 'match_type' => 'exact', 'is_enabled' => 1,
        ]);

        $this->withSession(['member_idx' => 1])->from(route('admin.members.dummy.create'))
            ->post(route('admin.members.dummy.store'), $this->validDummy(['nickname' => 'blocked']))
            ->assertSessionHasErrors('nickname');

        $message = session('errors')->getBag('default')->first('nickname');
        $this->assertSame('사용할 수 없는 닉네임입니다.', $message);
        $this->assertSame(2, DB::table('members')->count());
    }
}
