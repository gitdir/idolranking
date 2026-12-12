<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class MyPageTest extends TestCase
{
    private function database(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('The isolated database tests require pdo_sqlite.');
        }
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', config('database.default'));
        // Test-only SQL, never applied to the application database.
        DB::statement('CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT UNIQUE, email TEXT, nickname TEXT, country_code TEXT, profile_image_path TEXT, favorite_idol_1_idx INTEGER, favorite_idol_2_idx INTEGER, favorite_idol_3_idx INTEGER, referred_by_member_idx INTEGER, heart_balance INTEGER DEFAULT 0, password_hash TEXT, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT \'active\', deleted_at TEXT, password_changed_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY, fan_post_code TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT (\'Fp\' || hex(randomblob(5))), idol_idx INTEGER DEFAULT 1, member_idx INTEGER, title TEXT, media_type TEXT DEFAULT \'text\', language_code TEXT, image_path TEXT, is_cover_excluded INTEGER DEFAULT 0, youtube_video_id TEXT, content TEXT, view_count INTEGER DEFAULT 0, status TEXT DEFAULT \'published\', queued_at TEXT, published_at TEXT, deleted_at TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE fan_post_likes (fan_post_idx INTEGER, member_idx INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE fan_post_comments (idx INTEGER PRIMARY KEY, fan_post_idx INTEGER, status TEXT DEFAULT \'published\', deleted_at TEXT)');
        DB::statement('CREATE TABLE heart_histories (idx INTEGER PRIMARY KEY, member_idx INTEGER, actor_member_idx INTEGER, amount INTEGER, reason TEXT, memo TEXT, operation_key TEXT, vote_idx INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE idol_votes (idx INTEGER PRIMARY KEY, idol_idx INTEGER, member_idx INTEGER, heart_amount INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT (\'test-\' || lower(hex(randomblob(8)))), type TEXT, gender TEXT, name TEXT, english_name TEXT, content TEXT, image_path TEXT, status TEXT DEFAULT \'active\')');
        DB::statement('CREATE TABLE idol_group_members (individual_idx INTEGER, group_idx INTEGER)');
        DB::statement('CREATE TABLE idol_localizations (idol_idx INTEGER, language_code TEXT, localized_name TEXT, description TEXT, agency TEXT, position TEXT, genre TEXT, leader TEXT)');
        DB::statement('CREATE TABLE idol_name_aliases (idol_idx INTEGER, alias_name TEXT)');
        DB::table('idols')->insert(['idx' => 1, 'type' => 'individual', 'gender' => 'male']);
        DB::table('members')->insert([
            'idx' => 1, 'member_code' => 'memberCodeA1', 'email' => 'member@example.test', 'nickname' => 'member_one', 'country_code' => 'KR',
            'password_hash' => Hash::make('Old-password1!'),
        ]);
        DB::table('members')->insert(['idx' => 2, 'member_code' => 'memberCodeB2', 'password_hash' => Hash::make('Other-password1!')]);
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['current_password' => 'Old-password1!', 'password' => 'New-password2!', 'password_confirmation' => 'New-password2!'], $changes);
    }

    public function test_my_page_password_button_uses_the_signed_in_members_password_availability(): void
    {
        $this->database();
        DB::statement('CREATE TABLE heart_reward_settings (action_code TEXT, is_enabled INTEGER, heart_amount INTEGER, daily_limit INTEGER)');
        DB::table('members')->insert([
            ['idx' => 3, 'member_code' => 'googleOnly3', 'email' => 'google@example.test', 'nickname' => 'google_member', 'password_hash' => null, 'is_dummy' => 0, 'member_level' => 1],
            ['idx' => 4, 'member_code' => 'dummyMember4', 'email' => 'dummy@example.test', 'nickname' => 'dummy_member', 'password_hash' => Hash::make('Dummy-password1!'), 'is_dummy' => 1, 'member_level' => 1],
            ['idx' => 5, 'member_code' => 'adminMember5', 'email' => 'admin@example.test', 'nickname' => 'admin_member', 'password_hash' => Hash::make('Admin-password1!'), 'is_dummy' => 0, 'member_level' => 10],
        ]);

        foreach ([1 => true, 3 => false, 4 => true, 5 => true] as $memberIdx => $canChangePassword) {
            $page = $this->withSession(['member_idx' => $memberIdx, \App\Http\Middleware\ResolveActivityMember::MODE_ENABLED_SESSION_KEY => false,
                \App\Http\Middleware\ResolveActivityMember::MODE_ACTOR_SESSION_KEY => $memberIdx])->get('/my-page')->assertOk()
                ->assertViewHas('canChangePassword', $canChangePassword);
            $memberIdx === 5 ? $page->assertDontSee('my-profile-withdrawal', false)
                : $page->assertSee('my-profile-withdrawal', false);
            $page->assertViewHas('currentMember', fn ($member) => ! property_exists($member, 'password_hash'));
            $canChangePassword
                ? $page->assertSee('class="my-profile-password"', false)
                : $page->assertDontSee('class="my-profile-password"', false);
        }

        $this->withSession(['member_idx' => 3, 'impersonator_member_idx' => 5, 'impersonated_member_idx' => 3])
            ->get('/my-page')->assertOk()->assertViewHas('canChangePassword', false)
            ->assertDontSee('data-change-password-open', false);
    }

    public function test_password_withdrawal_retains_email_and_history_and_revokes_garden_inventory(): void
    {
        $this->database();
        $this->withdrawalTables();
        DB::table('members')->where('idx', 1)->update(['heart_balance' => 125, 'profile_image_path' => null]);
        DB::table('fan_garden_inventory')->insert(['idx' => 1, 'member_idx' => 1, 'item_idx' => 1, 'duration_days' => 30, 'expires_at' => now()->addDays(30)]);
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        DB::table('fan_garden_placements')->insert(['idx' => 1, 'garden_idx' => 1, 'inventory_idx' => 1]);
        DB::table('fan_garden_item_transactions')->insert(['idx' => 1, 'member_idx' => 1, 'inventory_idx' => 1,
            'item_idx' => 1, 'heart_amount' => 20]);
        DB::table('fan_garden_item_refunds')->insert(['idx' => 1, 'purchase_transaction_idx' => 1,
            'inventory_idx' => 1, 'heart_amount' => 20]);
        DB::table('fan_garden_gifts')->insert(['idx' => 1, 'sender_member_idx' => 2,
            'recipient_member_idx' => 1, 'inventory_idx' => 1]);
        DB::table('fan_garden_guestbook_entries')->insert(['idx' => 1, 'owner_member_idx' => 1, 'author_member_idx' => 2]);
        DB::table('password_reset_tokens')->insert(['member_idx' => 1]);
        DB::table('fan_posts')->insert(['idx' => 1, 'member_idx' => 1, 'title' => 'Preserved post']);
        DB::table('idol_votes')->insert(['idx' => 1, 'member_idx' => 1, 'idol_idx' => 1,
            'heart_amount' => 5, 'country_code_at_vote' => 'KR']);

        $this->withSession(['member_idx' => 1])->post('/my-page/withdraw', ['confirm_withdrawal' => '1', 'password' => 'wrong'])
            ->assertSessionHasErrors('password');
        $this->assertDatabaseHas('members', ['idx' => 1, 'status' => 'active', 'heart_balance' => 125]);

        $withdrawal = $this->withSession(['member_idx' => 1])->post('/my-page/withdraw', ['confirm_withdrawal' => '1', 'password' => 'Old-password1!']);
        $withdrawal->assertRedirect()->assertSessionHas('withdrawal_complete');
        $this->get($withdrawal->headers->get('Location'))->assertOk()
            ->assertSee('id="withdrawal-complete-dialog"', false)
            ->assertSee(__('withdrawal.complete'))
            ->assertSee(__('fan_garden.alert_title'))
            ->assertSee(__('quiz.confirm_answer'))
            ->assertDontSee('class="withdrawal-complete"', false);
        $this->get($withdrawal->headers->get('Location'))->assertOk()
            ->assertDontSee('id="withdrawal-complete-dialog"', false);
        $this->assertDatabaseHas('members', ['idx' => 1, 'email' => 'member@example.test', 'nickname' => null,
            'password_hash' => null, 'heart_balance' => 0, 'status' => 'inactive', 'member_level' => 0]);
        $this->assertDatabaseHas('fan_posts', ['idx' => 1, 'member_idx' => 1, 'title' => 'Preserved post']);
        $this->assertDatabaseHas('idol_votes', ['idx' => 1, 'member_idx' => 1, 'country_code_at_vote' => 'KR']);
        $this->assertDatabaseHas('fan_garden_inventory', ['idx' => 1, 'member_idx' => 1, 'duration_days' => 30]);
        $this->assertDatabaseHas('fan_garden_item_transactions', ['idx' => 1, 'inventory_idx' => 1, 'heart_amount' => 20]);
        $this->assertDatabaseHas('fan_garden_item_refunds', ['idx' => 1, 'inventory_idx' => 1, 'heart_amount' => 20]);
        $this->assertDatabaseHas('fan_garden_gifts', ['idx' => 1, 'inventory_idx' => 1]);
        $this->assertDatabaseHas('fan_garden_placements', ['idx' => 1, 'inventory_idx' => 1]);
        $this->assertNotNull(DB::table('fan_garden_inventory')->where('idx', 1)->value('deleted_at'));
        $this->assertNotNull(DB::table('fan_garden_guestbook_entries')->where('idx', 1)->value('deleted_at'));
        $this->assertNotNull(DB::table('password_reset_tokens')->where('member_idx', 1)->value('used_at'));
        $this->assertDatabaseHas('heart_histories', ['member_idx' => 1, 'amount' => -125, 'balance_after' => 0,
            'reason' => 'account_withdrawal']);
        $this->assertMatchesRegularExpression('/^account_withdrawal:1:[0-9a-f-]{36}$/',
            DB::table('heart_histories')->where('member_idx', 1)->where('reason', 'account_withdrawal')->value('operation_key'));
        $this->withSession(['member_idx' => 1])->get('/my-page')->assertRedirect();
        $this->withSession(['member_idx' => 1])->post('/my-page/withdraw', ['confirm_withdrawal' => '1', 'password' => 'Old-password1!'])
            ->assertRedirect();
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'account_withdrawal')->count());
        $this->postJson('/register', ['email' => 'member@example.test'])->assertUnprocessable()
            ->assertJsonPath('message', __('withdrawal.email_blocked'));
        $this->postJson('/register/email-verification/send', ['email' => 'member@example.test'])
            ->assertUnprocessable()->assertJsonPath('message', __('withdrawal.email_blocked'));

        config()->set('withdrawal.email_retention_days', 1);
        DB::table('members')->where('idx', 1)->update(['deleted_at' => now()->subDays(2)]);
        $this->artisan('withdrawal:purge-emails', ['--dry-run' => true])->assertExitCode(0);
        $this->assertDatabaseHas('members', ['idx' => 1, 'email' => 'member@example.test']);
        $this->artisan('withdrawal:purge-emails')->assertExitCode(0);
        $this->assertDatabaseHas('members', ['idx' => 1, 'email' => null]);
    }

    private function withdrawalTables(): void
    {
        DB::statement('ALTER TABLE heart_histories ADD COLUMN balance_after INTEGER');
        DB::statement('ALTER TABLE idol_votes ADD COLUMN country_code_at_vote TEXT');
        DB::statement('ALTER TABLE members ADD COLUMN email_verified_at TEXT');
        DB::statement('ALTER TABLE members ADD COLUMN last_login_at TEXT');
        DB::statement('CREATE TABLE member_social_accounts (member_idx INTEGER, provider TEXT, provider_user_id TEXT)');
        DB::statement('CREATE TABLE password_reset_tokens (member_idx INTEGER, used_at TEXT)');
        DB::statement('CREATE TABLE fan_garden_inventory (idx INTEGER PRIMARY KEY, member_idx INTEGER, item_idx INTEGER, duration_days INTEGER, expires_at TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE fan_gardens (idx INTEGER PRIMARY KEY, member_idx INTEGER)');
        DB::statement('CREATE TABLE fan_garden_placements (idx INTEGER PRIMARY KEY, garden_idx INTEGER, inventory_idx INTEGER)');
        DB::statement('CREATE TABLE fan_garden_item_transactions (idx INTEGER PRIMARY KEY, member_idx INTEGER, inventory_idx INTEGER, item_idx INTEGER, heart_amount INTEGER)');
        DB::statement('CREATE TABLE fan_garden_item_refunds (idx INTEGER PRIMARY KEY, purchase_transaction_idx INTEGER, inventory_idx INTEGER, heart_amount INTEGER)');
        DB::statement('CREATE TABLE fan_garden_gifts (idx INTEGER PRIMARY KEY, sender_member_idx INTEGER, recipient_member_idx INTEGER, inventory_idx INTEGER)');
        DB::statement('CREATE TABLE fan_garden_guestbook_entries (idx INTEGER PRIMARY KEY, owner_member_idx INTEGER, author_member_idx INTEGER, deleted_at TEXT)');
    }

    public function test_manually_reactivated_member_can_withdraw_again_without_reusing_history_key(): void
    {
        $this->database();
        $this->withdrawalTables();
        DB::table('members')->where('idx', 1)->update(['heart_balance' => 125]);
        $credentials = ['confirm_withdrawal' => '1', 'password' => 'Old-password1!'];

        $this->withSession(['member_idx' => 1])->post('/my-page/withdraw', $credentials)
            ->assertRedirect()->assertSessionHas('withdrawal_complete');
        $first = DB::table('heart_histories')->where('member_idx', 1)->where('reason', 'account_withdrawal')->first();
        $this->assertSame(-125, (int) $first->amount);

        // Reproduce a manual members-table reactivation without changing historical rows.
        DB::table('members')->where('idx', 1)->update([
            'status' => 'active', 'member_level' => 1, 'deleted_at' => null,
            'password_hash' => Hash::make('Old-password1!'), 'heart_balance' => 75,
        ]);
        $this->withSession(['member_idx' => 1])->post('/my-page/withdraw', $credentials)
            ->assertRedirect()->assertSessionHas('withdrawal_complete');
        $histories = DB::table('heart_histories')->where('member_idx', 1)
            ->where('reason', 'account_withdrawal')->orderBy('idx')->get();
        $this->assertCount(2, $histories);
        $this->assertSame([-125, -75], $histories->pluck('amount')->map(fn ($amount) => (int) $amount)->all());
        $this->assertNotSame($histories[0]->operation_key, $histories[1]->operation_key);
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 0, 'status' => 'inactive']);

        $this->withSession(['member_idx' => 1])->post('/my-page/withdraw', $credentials)->assertRedirect();
        $this->assertSame(2, DB::table('heart_histories')->where('reason', 'account_withdrawal')->count());
    }

    public function test_zero_balance_withdrawal_does_not_write_heart_history(): void
    {
        $this->database();
        $this->withdrawalTables();
        DB::table('members')->where('idx', 1)->update(['heart_balance' => 0]);

        $this->withSession(['member_idx' => 1])->post('/my-page/withdraw', [
            'confirm_withdrawal' => '1', 'password' => 'Old-password1!',
        ])->assertRedirect()->assertSessionHas('withdrawal_complete');
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 0, 'status' => 'inactive']);
        $this->assertSame(0, DB::table('heart_histories')->where('reason', 'account_withdrawal')->count());
    }

    public function test_unexpected_withdrawal_failure_rolls_back_and_uses_existing_error_modal(): void
    {
        $this->database();
        $this->withdrawalTables();
        DB::table('members')->where('idx', 1)->update(['heart_balance' => 25]);
        DB::statement("CREATE TRIGGER fail_withdrawal_history BEFORE INSERT ON heart_histories
            WHEN NEW.reason = 'account_withdrawal'
            BEGIN SELECT RAISE(ABORT, 'simulated failure'); END");

        $this->withSession(['member_idx' => 1])->post('/my-page/withdraw', [
            'confirm_withdrawal' => '1', 'password' => 'Old-password1!',
        ])->assertRedirect()->assertSessionHas('withdrawal_error', __('withdrawal.failed'));
        $this->assertDatabaseHas('members', ['idx' => 1, 'status' => 'active', 'heart_balance' => 25]);
        $this->assertSame(0, DB::table('heart_histories')->where('reason', 'account_withdrawal')->count());
        $this->get('/my-page')->assertOk()->assertSee('data-open-on-load="true"', false)
            ->assertSee(__('withdrawal.failed'));
    }

    public function test_google_only_withdrawal_requires_recent_google_reauthentication(): void
    {
        $this->database();
        $this->withdrawalTables();
        DB::table('members')->where('idx', 1)->update(['password_hash' => null]);
        DB::table('member_social_accounts')->insert(['member_idx' => 1, 'provider' => 'google',
            'provider_user_id' => 'google-sub-123']);

        $this->withSession(['member_idx' => 1])->post('/my-page/withdraw', ['confirm_withdrawal' => '1'])
            ->assertSessionHasErrors('google');
        $this->assertDatabaseHas('members', ['idx' => 1, 'status' => 'active']);

        $this->withSession(['member_idx' => 1, \App\Http\Controllers\AccountWithdrawalController::GOOGLE_VERIFIED_SESSION_KEY =>
            ['member_idx' => 1, 'at' => now()->timestamp]])
            ->post('/my-page/withdraw', ['confirm_withdrawal' => '1'])->assertRedirect();
        $this->assertDatabaseMissing('member_social_accounts', ['member_idx' => 1]);
        $this->assertDatabaseHas('members', ['idx' => 1, 'status' => 'inactive', 'email' => 'member@example.test']);
    }

    public function test_administrator_and_impersonated_sessions_cannot_withdraw(): void
    {
        $this->database();
        DB::table('members')->where('idx', 1)->update(['member_level' => 10]);
        $this->withSession(['member_idx' => 1])->post('/my-page/withdraw', [
            'confirm_withdrawal' => '1', 'password' => 'Old-password1!',
        ])->assertForbidden();
        $this->assertDatabaseHas('members', ['idx' => 1, 'status' => 'active']);

        DB::table('members')->where('idx', 1)->update(['member_level' => 1]);
        DB::table('members')->where('idx', 2)->update(['member_level' => 10, 'is_dummy' => 0]);
        $this->withSession(['member_idx' => 1, 'impersonator_member_idx' => 2,
            'impersonated_member_idx' => 1])->post('/my-page/withdraw', [
                'confirm_withdrawal' => '1', 'password' => 'Old-password1!',
            ])->assertForbidden();
        $this->assertDatabaseHas('members', ['idx' => 1, 'status' => 'active']);
    }

    public function test_profile_favorites_use_public_search_images_and_the_authenticated_members_slots(): void
    {
        $this->database();
        DB::statement('CREATE TABLE heart_reward_settings (action_code TEXT, is_enabled INTEGER, heart_amount INTEGER, daily_limit INTEGER)');
        DB::table('idols')->where('idx', 1)->update(['name' => 'Singer', 'english_name' => 'Singer']);
        DB::table('idols')->insert([
            ['idx' => 2, 'name' => 'Group Name', 'type' => 'group', 'status' => 'active'],
            ['idx' => 3, 'name' => 'Hidden Singer', 'type' => 'individual', 'status' => 'inactive'],
        ]);
        DB::table('idol_group_members')->insert(['individual_idx' => 1, 'group_idx' => 2]);
        DB::table('idol_name_aliases')->insert([
            ['idol_idx' => 1, 'alias_name' => 'Stage Alias'],
            ['idol_idx' => 3, 'alias_name' => 'Stage Alias'],
        ]);
        DB::table('idol_localizations')->insert(['idol_idx' => 2, 'language_code' => 'es', 'localized_name' => 'Nombre del grupo']);
        DB::table('fan_posts')->insert([
            'idx' => 90, 'member_idx' => 1, 'idol_idx' => 1, 'media_type' => 'image',
            'image_path' => 'https://example.test/cover.jpg',
        ]);
        $search = '/my-page/favorite-idols/search';
        $this->getJson($search.'?q=Stage')->assertUnauthorized();
        $this->withSession(['member_idx' => 1])->getJson($search.'?q=Stage')->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0', [
                'idx' => '1', 'type' => 'individual', 'gender' => 'male', 'name' => 'Singer',
                'category' => 'Group Name', 'image_url' => asset('images/no-image.png'),
            ]);
        $this->getJson($search.'?q=Nombre')->assertOk()
            ->assertJsonPath('results.0.idx', '2')
            ->assertJsonPath('results.0.image_url', asset('images/no-image.png'));

        $profile = ['nickname' => 'member_one', 'country_code' => 'JP'];
        $favorites = '/my-page/favorite-idols';
        foreach ([[1 => 1, 2 => 1], [1 => 3], [1 => 999], [1 => 1, 2 => 2, 3 => 3, 4 => 4]] as $invalid) {
            $this->putJson($favorites, ['favorite_idols' => $invalid])->assertUnprocessable();
        }
        $this->assertDatabaseHas('members', ['idx' => 1, 'country_code' => 'KR', 'favorite_idol_1_idx' => null]);
        $this->putJson($favorites, ['member_idx' => 2, 'favorite_idols' => [1 => '1', 2 => null, 3 => '2']])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('html', fn (string $html) => str_contains($html, 'data-vote-target-id="1"')
                && str_contains($html, 'data-vote-target-id="2"'));
        $this->assertDatabaseHas('members', ['idx' => 1, 'country_code' => 'KR', 'favorite_idol_1_idx' => 1, 'favorite_idol_2_idx' => null, 'favorite_idol_3_idx' => 2]);
        $this->assertDatabaseHas('members', ['idx' => 2, 'favorite_idol_1_idx' => null, 'favorite_idol_3_idx' => null]);
        DB::table('fan_posts')->where('idx', 90)->update(['image_path' => 'https://example.test/new-cover.jpg']);
        DB::table('idols')->where('idx', 1)->update(['image_path' => 'https://example.test/profile.jpg']);
        $this->get('/my-page')->assertOk()->assertViewHas('favoriteIdols', fn ($slots) =>
            $slots[1]['idol']['representative_image_url'] === 'https://example.test/profile.jpg');
        DB::table('fan_post_likes')->insert([
            'fan_post_idx' => 90, 'member_idx' => 1, 'created_at' => \App\Support\BusinessTime::month()[0]->copy()->subDay(),
        ]);
        DB::table('idol_votes')->insert([
            'idol_idx' => 1, 'member_idx' => 1, 'heart_amount' => 42, 'created_at' => now(),
        ]);
        $this->get('/my-page')->assertOk()->assertViewHas('favoriteIdols', fn ($slots) =>
            $slots[1]['idol']['representative_image_url'] === 'https://example.test/new-cover.jpg'
            && $slots[1]['idol']['hearts'] === 42 && $slots[1]['idol']['posts'] === 1
            && $slots[1]['rank'] === 1 && $slots[1]['leaderHearts'] === 42
            && $slots[2] === null && $slots[3]['idol']['idx'] === 2 && $slots[3]['rank'] === 1);
        $this->get($favorites)->assertOk()->assertSee('data-vote-total="42"', false)
            ->assertSee('data-favorite-add', false)->assertSee('data-favorite-remove', false);
        $this->putJson('/my-page/profile', $profile + ['favorite_idols' => [1 => null, 2 => null, 3 => null]])->assertOk();
        $this->assertDatabaseHas('members', ['idx' => 1, 'favorite_idol_1_idx' => 1, 'favorite_idol_3_idx' => 2]);
        $this->putJson($favorites, ['favorite_idols' => [1 => null, 2 => null, 3 => null]])->assertOk();
        $this->assertDatabaseHas('members', ['idx' => 1, 'favorite_idol_1_idx' => null, 'favorite_idol_3_idx' => null]);
    }

    public function test_profile_rejects_new_reserved_nickname_but_can_keep_an_existing_one(): void
    {
        $this->database();
        DB::statement('CREATE TABLE heart_reward_settings (action_code TEXT, is_enabled INTEGER, heart_amount INTEGER, daily_limit INTEGER)');
        DB::table('idols')->where('idx', 1)->update(['name' => 'Member_One', 'english_name' => 'Jungkook']);
        $this->withSession(['member_idx' => 1])->postJson('/my-page/nickname/check', ['nickname' => 'JUNGKOOK'])
            ->assertUnprocessable()->assertJsonPath('message', __('messages.nickname_registered_name'));
        $this->putJson('/my-page/profile', ['nickname' => 'JUNGKOOK', 'country_code' => 'JP'])
            ->assertUnprocessable()->assertJsonPath('errors.nickname.0', __('messages.nickname_registered_name'));
        $this->putJson('/my-page/profile', ['nickname' => 'member_one', 'country_code' => 'JP'])->assertOk();
        $this->assertDatabaseHas('members', ['idx' => 1, 'nickname' => 'member_one', 'country_code' => 'JP']);
    }

    public function test_guest_is_redirected_and_password_access_is_denied(): void
    {
        $this->get('/my-page')->assertRedirect('/en')->assertSessionHas('open_sign_in');
        $this->postJson('/my-page/password', $this->payload())->assertUnauthorized()->assertJson(['success' => false]);
    }

    public function test_password_changes_only_session_member_and_records_timestamp(): void
    {
        $this->database();
        $otherHash = DB::table('members')->where('idx', 2)->value('password_hash');
        $this->withSession(['member_idx' => 1])->postJson('/my-page/password', $this->payload(['member_idx' => 2]))
            ->assertOk()->assertJson(['success' => true]);
        $member = DB::table('members')->where('idx', 1)->first();
        $this->assertTrue(Hash::check('New-password2!', $member->password_hash));
        $this->assertFalse(Hash::check('Old-password1!', $member->password_hash));
        $this->assertNotNull($member->password_changed_at);
        $this->assertSame($otherHash, DB::table('members')->where('idx', 2)->value('password_hash'));
        $this->postJson('/my-page/password', $this->payload())->assertUnprocessable();
    }

    public function test_wrong_current_password_validation_and_google_only_do_not_change_hash(): void
    {
        $this->database();
        $before = DB::table('members')->where('idx', 1)->value('password_hash');
        foreach ([['current_password' => 'wrong'], ['password_confirmation' => 'different'], ['password' => 'short', 'password_confirmation' => 'short'], ['password' => str_repeat('A1!', 25), 'password_confirmation' => str_repeat('A1!', 25)]] as $changes) {
            $this->withSession(['member_idx' => 1])->postJson('/my-page/password', $this->payload($changes))->assertUnprocessable()->assertJson(['success' => false]);
        }
        $this->assertSame($before, DB::table('members')->where('idx', 1)->value('password_hash'));
        DB::table('members')->where('idx', 1)->update(['password_hash' => null]);
        $this->postJson('/my-page/password', $this->payload())->assertConflict();
        $this->assertNull(DB::table('members')->where('idx', 1)->value('password_hash'));
    }

    public function test_invalid_members_are_rejected_and_session_cleared(): void
    {
        $this->database();
        foreach ([['member_level' => 0], ['status' => 'suspended'], ['deleted_at' => '2026-09-01 00:00:00']] as $changes) {
            DB::table('members')->where('idx', 1)->update(array_replace(['member_level' => 1, 'status' => 'active', 'deleted_at' => null], $changes));
            $this->withSession(['member_idx' => 1])->postJson('/my-page/password', $this->payload())->assertUnauthorized()->assertSessionMissing('member_idx');
        }
        $this->withSession(['member_idx' => 999])->postJson('/my-page/password', $this->payload())->assertUnauthorized()->assertSessionMissing('member_idx');
    }

    public function test_posts_are_owned_published_latest_ten_with_counts(): void
    {
        $this->database();
        for ($idx = 1; $idx <= 14; $idx++) {
            DB::table('fan_posts')->insert(['idx' => $idx, 'member_idx' => $idx === 14 ? 2 : 1,
                'content' => 'Post '.$idx, 'image_path' => 'uploads/fan-posts/'.$idx.'.png',
                'language_code' => 'en',
                'status' => $idx === 13 ? 'hidden' : 'published', 'deleted_at' => $idx === 12 ? '2026-09-01' : null,
                'created_at' => '2026-09-01 00:00:00']);
        }
        DB::table('fan_post_likes')->insert(['fan_post_idx' => 11, 'member_idx' => 2]);
        DB::table('fan_post_comments')->insert([['idx' => 1, 'fan_post_idx' => 11, 'status' => 'published'], ['idx' => 2, 'fan_post_idx' => 11, 'status' => 'hidden']]);
        $response = $this->withSession(['member_idx' => 1])->get('/my-page?tab=posts')->assertOk()
            ->assertSee('Like Ranking')
            ->assertSee('Fan Posts')
            ->assertSee('Comments')
            ->assertSee('fan-post-card-language-badge', false)
            ->assertSee('>EN</span>', false)
            ->assertViewHas('memberStats', fn ($stats) => $stats === [
                'like_ranking' => 'Top 5%',
                'fan_post_count' => 11,
                'comment_count' => 1,
            ])->assertViewHas('posts', function ($posts) {
            $this->assertCount(10, $posts);
            $this->assertSame('Post 11', $posts[0][2]);
            $this->assertSame('Post 2', $posts[9][2]);
            $this->assertSame(1, $posts[0][4]);
            $this->assertSame(1, $posts[0][5]);
            $this->assertSame(11, $posts[0]['fan_post_idx']);
            $this->assertSame(asset('images/no-image.png'), $posts[0]['image_url']);
            return true;
        })->assertSee(\App\Support\PublicUrl::fanPost((int) 11), false);

        $this->assertSame(
            3,
            substr_count($response->getContent(), 'href="'.\App\Support\PublicUrl::fanPost((int) 11).'"')
        );
        $response->assertSee(asset('images/flags/kr.svg'), false);

        $this->get('/my-page')->assertOk()->assertViewHas('activeTab', 'attendance')
            ->assertSee('id="attendance-mission-title"', false);
        $this->get('/my-page?tab=hearts')->assertOk()
            ->assertViewHas('activeTab', 'hearts')
            ->assertSee('id="my-heart-history-title"', false)
            ->assertSee(\App\Support\PublicUrl::fanPost((int) 11), false);
        $this->get('/my-page?tab=invites')->assertOk()
            ->assertViewHas('activeTab', 'invites')
            ->assertSee('id="my-invites-title"', false)
            ->assertSee(\App\Support\PublicUrl::fanPost((int) 11), false);
    }

    public function test_admin_my_page_uses_the_authenticated_member_even_in_dummy_activity_mode(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 10, 'member_code' => 'adminCode10', 'email' => 'admin@example.test',
            'nickname' => 'admin_user', 'country_code' => 'KR', 'heart_balance' => 150,
            'member_level' => 10, 'is_dummy' => 0,
        ]);
        DB::table('members')->insert([
            'idx' => 20, 'member_code' => 'dummyCode20', 'email' => 'dummy@example.test',
            'nickname' => 'dummy_user', 'country_code' => 'US', 'heart_balance' => 900,
            'member_level' => 1, 'is_dummy' => 1,
        ]);
        DB::table('fan_posts')->insert([
            ['idx' => 10, 'member_idx' => 10, 'content' => 'Admin own post'],
            ['idx' => 20, 'member_idx' => 20, 'content' => 'Selected dummy post'],
        ]);
        DB::table('heart_histories')->insert([
            ['idx' => 10, 'member_idx' => 10, 'amount' => 15, 'reason' => 'daily_attendance', 'created_at' => now()],
            ['idx' => 20, 'member_idx' => 20, 'amount' => 90, 'reason' => 'daily_attendance', 'created_at' => now()],
        ]);
        DB::statement('CREATE TABLE heart_reward_settings (action_code TEXT, is_enabled INTEGER, heart_amount INTEGER, min_heart_amount INTEGER, max_heart_amount INTEGER, daily_limit INTEGER)');
        DB::table('heart_reward_settings')->insert([
            'action_code' => 'profile_complete', 'is_enabled' => 1, 'heart_amount' => 50,
            'min_heart_amount' => null, 'max_heart_amount' => null, 'daily_limit' => 1,
        ]);

        $dummyModeSession = [
            'member_idx' => 10,
            'acting_dummy_member_idx' => 20,
            'acting_dummy_member_enabled' => true,
            'acting_dummy_member_actor_idx' => 10,
        ];

        $this->withSession($dummyModeSession)->get('/my-page?tab=attendance')->assertOk()
            ->assertViewHas('attendanceMember', fn ($member) => (int) $member->idx === 10)
            ->assertSee('data-member-heart-balance>150</strong>', false)
            ->assertDontSee('data-attendance-member-heart-balance', false);

        $this->withSession($dummyModeSession)->get('/my-page?tab=posts')->assertOk()
            ->assertViewHas('currentMember', fn ($member) => (int) $member->idx === 10)
            ->assertViewHas('posts', fn ($posts) => count($posts) === 1 && $posts[0][2] === 'Admin own post')
            ->assertViewHas('memberStats', fn ($stats) => $stats['fan_post_count'] === 1)
            ->assertSee('150')
            ->assertDontSee('Selected dummy post');

        $this->withSession($dummyModeSession)->get('/my-page?tab=hearts')->assertOk()
            ->assertViewHas('heartHistories', fn ($histories) => $histories->total() === 1
                && (int) $histories->items()[0]->amount === 15)
            ->assertSee('+15')->assertDontSee('+90');

        $this->withSession($dummyModeSession)->get('/my-page/heart-history')->assertOk()
            ->assertViewHas('currentMember', fn ($member) => (int) $member->idx === 10)
            ->assertViewHas('heartHistories', fn ($histories) => $histories->total() === 1
                && (int) $histories->items()[0]->amount === 15)
            ->assertSee('150 Heart')->assertSee('+15')->assertDontSee('+90');

        $this->withSession($dummyModeSession)->get('/my-page/fan-posts')
            ->assertRedirect('/member/adminCode10/fan-posts');

        $this->withSession($dummyModeSession)->putJson('/my-page/profile', [
            'member_idx' => 20,
            'nickname' => 'admin_updated',
            'country_code' => 'CA',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame('admin_updated', DB::table('members')->where('idx', 10)->value('nickname'));
        $this->assertSame('CA', DB::table('members')->where('idx', 10)->value('country_code'));
        $this->assertSame('dummy_user', DB::table('members')->where('idx', 20)->value('nickname'));
        $this->assertSame('US', DB::table('members')->where('idx', 20)->value('country_code'));
        $this->assertSame(900, (int) DB::table('members')->where('idx', 20)->value('heart_balance'));
        $this->assertSame(150, (int) DB::table('members')->where('idx', 10)->value('heart_balance'));
    }

    public function test_impersonated_my_page_uses_the_authenticated_member_for_history_and_invitations(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 10, 'member_code' => 'adminCode10', 'nickname' => 'admin',
            'member_level' => 10, 'is_dummy' => 0, 'heart_balance' => 500,
        ]);
        DB::table('members')->where('idx', 1)->update(['heart_balance' => 45]);
        DB::table('members')->where('idx', 2)->update(['referred_by_member_idx' => 1]);
        DB::table('heart_histories')->insert([
            ['idx' => 10, 'member_idx' => 10, 'amount' => 500, 'reason' => 'daily_attendance', 'memo' => null, 'created_at' => now()],
            ['idx' => 11, 'member_idx' => 1, 'amount' => 45, 'reason' => 'admin_adjustment', 'memo' => 'Member correction', 'created_at' => now()],
        ]);
        $session = ['member_idx' => 1, 'impersonator_member_idx' => 10, 'impersonated_member_idx' => 1];
        $this->withSession($session)->get('/my-page?tab=hearts')->assertOk()
            ->assertViewHas('currentMember', fn ($member) => (int) $member->idx === 1)
            ->assertSee('Member correction')->assertSee('+45')->assertDontSee('+500');
        $this->withSession($session)->get(route('my-page.heart-history'))->assertOk()
            ->assertSee('45 Heart')->assertSee('Member correction')->assertDontSee('+500');
        $this->withSession($session)->get('/my-page?tab=invites')->assertOk()
            ->assertViewHas('invitedMembers', fn ($members) => $members->total() === 1)
            ->assertSee('memberCodeB2');
    }

    public function test_heart_history_is_member_scoped_newest_first_and_keeps_tab_on_next_page(): void
    {
        $this->database();
        DB::table('idols')->insert(['idx' => 3, 'type' => 'group']);
        DB::table('idol_votes')->insert(['idx' => 4, 'idol_idx' => 3]);
        $recentDate = now()->subDay()->toDateTimeString();
        for ($idx = 1; $idx <= 21; $idx++) {
            DB::table('heart_histories')->insert([
                'idx' => $idx, 'member_idx' => 1, 'amount' => $idx === 21 ? -100 : 10,
                'reason' => $idx === 21 ? 'vote' : ($idx === 20 ? 'partner_banner_reward' : 'comment_reward'),
                'vote_idx' => $idx === 21 ? 4 : null,
                'created_at' => $recentDate,
            ]);
        }
        DB::table('heart_histories')->insert([
            'idx' => 22, 'member_idx' => 2, 'amount' => 9000,
            'reason' => 'invite_friend_reward', 'vote_idx' => null,
            'created_at' => now()->toDateTimeString(),
        ]);
        DB::table('heart_histories')->insert([
            'idx' => 23, 'member_idx' => 1, 'amount' => 8000,
            'reason' => 'signup_reward', 'vote_idx' => null,
            'created_at' => now()->subMonthsNoOverflow(3)->subDay()->toDateTimeString(),
        ]);

        $this->withSession(['member_idx' => 1])->get('/my-page?tab=hearts')->assertOk()
            ->assertViewHas('activeTab', 'hearts')
            ->assertViewHas('posts', [])
            ->assertViewHas('heartHistories', function ($histories) {
                $this->assertSame(21, $histories->items()[0]->idx);
                $this->assertSame(21, $histories->total());
                $this->assertCount(15, $histories->items());
                $this->assertStringContainsString('tab=hearts', $histories->url(2));
                $this->assertStringEndsWith('#my-page-lower-tabs', $histories->url(2));
                return true;
            })
            ->assertSee('Vote for Group')
            ->assertSee('Partner Banner')
            ->assertSee('-100')
            ->assertSee('Heart history from the last 3 months.')
            ->assertDontSee('+8,000')
            ->assertDontSee('+9,000');

        $this->withSession(['member_idx' => 1])->get('/my-page?tab=hearts&page=2')->assertOk()
            ->assertViewHas('heartHistories', fn ($histories) => count($histories->items()) === 6)
            ->assertSee('Write Comment')
            ->assertDontSee('Vote for Group');
    }

    public function test_heart_history_shows_empty_state_when_only_older_records_exist(): void
    {
        $this->database();
        DB::table('heart_histories')->insert([
            'idx' => 1, 'member_idx' => 1, 'amount' => 100,
            'reason' => 'daily_attendance', 'vote_idx' => null,
            'created_at' => now()->subMonthsNoOverflow(3)->subDay()->toDateTimeString(),
        ]);

        $this->withSession(['member_idx' => 1])->get('/my-page?tab=hearts')->assertOk()
            ->assertViewHas('heartHistories', fn ($histories) => $histories->total() === 0)
            ->assertSee('No Heart history yet.');
    }

    public function test_admin_adjustments_show_stored_reason_and_signed_amount_without_exposing_audit_fields(): void
    {
        $this->database();
        DB::table('members')->where('idx', 1)->update(['heart_balance' => 55]);
        DB::table('heart_histories')->insert([
            ['idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 9, 'amount' => 100,
                'reason' => 'admin_adjustment', 'memo' => '<b>Support & grant</b>',
                'operation_key' => 'secret-grant-key', 'created_at' => now()->subMinute()],
            ['idx' => 2, 'member_idx' => 1, 'actor_member_idx' => 9, 'amount' => -45,
                'reason' => 'admin_adjustment', 'memo' => 'Duplicate reward correction',
                'operation_key' => 'secret-revoke-key', 'created_at' => now()],
        ]);

        $this->withSession(['member_idx' => 1])->get('/my-page?tab=hearts')->assertOk()
            ->assertSee('&lt;b&gt;Support &amp; grant&lt;/b&gt;', false)
            ->assertSee('Duplicate reward correction')->assertSee('>+100</strong>', false)
            ->assertSee('>-45</strong>', false)->assertDontSee('<b>Support & grant</b>', false)
            ->assertDontSee('secret-grant-key')->assertDontSee('secret-revoke-key');
        $this->get(route('my-page.heart-history'))->assertOk()
            ->assertSee('55 Heart')->assertSee('&lt;b&gt;Support &amp; grant&lt;/b&gt;', false)
            ->assertSee('Duplicate reward correction')->assertDontSee('secret-grant-key');
        $this->get(route('my-page.heart-history', ['filter' => 'earned']))->assertOk()
            ->assertSee('>+100</strong>', false)->assertDontSee('>-45</strong>', false);
        $this->get(route('my-page.heart-history', ['filter' => 'spent']))->assertOk()
            ->assertSee('>-45</strong>', false)->assertDontSee('>+100</strong>', false);
    }

    public function test_dummy_member_heart_history_uses_its_own_adjustment_reason_and_balance(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 10, 'member_code' => 'adminCode10', 'nickname' => 'admin',
            'member_level' => 10, 'is_dummy' => 0, 'heart_balance' => 50,
        ]);
        DB::table('members')->insert([
            'idx' => 20, 'member_code' => 'dummyCode20', 'nickname' => 'dummy',
            'member_level' => 1, 'is_dummy' => 1, 'heart_balance' => 30,
        ]);
        DB::table('heart_histories')->insert([
            'idx' => 30, 'member_idx' => 20, 'actor_member_idx' => 10, 'amount' => -20,
            'reason' => 'admin_adjustment', 'memo' => 'Test correction',
            'operation_key' => 'secret-dummy-key', 'created_at' => now(),
        ]);
        $session = ['member_idx' => 20];
        $this->withSession($session)->get(route('my-page.heart-history'))->assertOk()
            ->assertSee('dummy')->assertSee('30 Heart')->assertSee('Test correction')
            ->assertSee('>-20</strong>', false)->assertDontSee('secret-dummy-key');
    }

    public function test_dedicated_heart_history_requires_login_and_is_not_indexed(): void
    {
        $this->get(route('my-page.heart-history'))->assertRedirect('/en')->assertSessionHas('open_sign_in');

        $this->database();
        $response = $this->withSession(['member_idx' => 1])->get(route('my-page.heart-history'))->assertOk()
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false)
            ->assertSee('Current Heart Balance')
            ->assertSee('0 Heart');
        $this->assertSame('all', $response->viewData('filter'));
    }

    public function test_dedicated_history_shows_only_the_current_members_transactions_and_zero_rewards(): void
    {
        $this->database();
        DB::table('idols')->insert(['idx' => 3, 'type' => 'group']);
        DB::table('idol_votes')->insert(['idx' => 4, 'idol_idx' => 3]);
        DB::table('heart_histories')->insert([
            ['idx' => 1, 'member_idx' => 1, 'amount' => 17, 'reason' => 'invite_friend_reward', 'vote_idx' => null, 'created_at' => now()->subMinutes(2)->toDateTimeString()],
            ['idx' => 2, 'member_idx' => 1, 'amount' => 0, 'reason' => 'comment_reward', 'vote_idx' => null, 'created_at' => now()->subMinute()->toDateTimeString()],
            ['idx' => 3, 'member_idx' => 1, 'amount' => -100, 'reason' => 'vote', 'vote_idx' => 4, 'created_at' => now()->toDateTimeString()],
            ['idx' => 4, 'member_idx' => 2, 'amount' => 9000, 'reason' => 'signup_reward', 'vote_idx' => null, 'created_at' => now()->toDateTimeString()],
        ]);

        $this->withSession(['member_idx' => 1])->get(route('my-page.heart-history'))->assertOk()
            ->assertSee('>+17</strong>', false)->assertSee('>+0</strong>', false)->assertSee('>-100</strong>', false)
            ->assertSee('Vote for Group')
            ->assertDontSee('>+9,000</strong>', false)->assertDontSee('operation_key')->assertDontSee('member_idx');
    }

    public function test_dedicated_history_earned_and_spent_filters_include_zero_rewards_as_earned(): void
    {
        $this->database();
        DB::table('heart_histories')->insert([
            ['idx' => 1, 'member_idx' => 1, 'amount' => 0, 'reason' => 'comment_reward', 'created_at' => now()->toDateTimeString()],
            ['idx' => 2, 'member_idx' => 1, 'amount' => 12, 'reason' => 'daily_attendance', 'created_at' => now()->toDateTimeString()],
            ['idx' => 3, 'member_idx' => 1, 'amount' => -25, 'reason' => 'vote', 'created_at' => now()->toDateTimeString()],
        ]);

        $this->withSession(['member_idx' => 1])->get(route('my-page.heart-history', ['filter' => 'earned']))
            ->assertOk()->assertSee('>+0</strong>', false)->assertSee('>+12</strong>', false)->assertDontSee('>-25</strong>', false)
            ->assertSee('aria-current="page"', false);
        $this->withSession(['member_idx' => 1])->get(route('my-page.heart-history', ['filter' => 'spent']))
            ->assertOk()->assertSee('>-25</strong>', false)->assertDontSee('>+12</strong>', false)->assertDontSee('>+0</strong>', false);
    }

    public function test_dedicated_history_is_paginated_newest_first_and_preserves_filter(): void
    {
        $this->database();
        for ($idx = 1; $idx <= 21; $idx++) {
            DB::table('heart_histories')->insert([
                'idx' => $idx, 'member_idx' => 1, 'amount' => $idx,
                'reason' => 'daily_attendance', 'created_at' => now()->subSeconds(21 - $idx)->toDateTimeString(),
            ]);
        }

        $this->withSession(['member_idx' => 1])->get(route('my-page.heart-history', ['filter' => 'earned']))
            ->assertOk()->assertViewHas('heartHistories', function ($histories) {
                $this->assertSame(21, $histories->total());
                $this->assertCount(20, $histories->items());
                $this->assertSame(21, (int) $histories->items()[0]->idx);
                $this->assertStringContainsString('filter=earned', $histories->url(2));
                return true;
            });
    }

    public function test_my_balance_card_shows_hearts_only_without_history_link(): void
    {
        $this->database();

        $this->withSession(['member_idx' => 1])->get('/my-page')->assertOk()
            ->assertDontSee('href="'.route('my-page.heart-history').'"', false)
            ->assertDontSee('View Heart History')
            ->assertSee('<span>Hearts</span>', false)
            ->assertDontSee('Stars')
            ->assertDontSee('Star Buy');
    }

    public function test_dedicated_history_uses_the_selected_korean_locale(): void
    {
        $this->database();

        $this->withSession(['member_idx' => 1, 'locale' => 'ko'])->get(route('my-page.heart-history'))->assertOk()
            ->assertSee('하트 내역')->assertSee('현재 하트 잔액')->assertSee('전체')
            ->assertSee('하트');
    }

    public function test_new_attendance_reward_appears_first_with_the_localized_activity_label(): void
    {
        $this->database();
        DB::table('members')->where('idx', 1)->update(['heart_balance' => 18]);
        DB::table('heart_histories')->insert([
            ['idx' => 1, 'member_idx' => 1, 'amount' => 18, 'reason' => 'daily_attendance', 'created_at' => now()->toDateTimeString()],
        ]);

        $this->withSession(['member_idx' => 1, 'locale' => 'ko'])->get('/my-page?tab=hearts')->assertOk()
            ->assertViewHas('heartHistories', fn ($histories) => $histories->total() === 1
                && $histories->items()[0]->activity === '일일 출석')
            ->assertSee('일일 출석')->assertSee('>+18</strong>', false);
        $this->withSession(['member_idx' => 1, 'locale' => 'ko'])->get(route('my-page.heart-history'))->assertOk()
            ->assertSee('일일 출석')->assertSee('>+18</strong>', false);
    }

    public function test_invites_show_actual_referrals_and_only_their_paid_rewards(): void
    {
        $this->database();
        for ($idx = 3; $idx <= 25; $idx++) {
            DB::table('members')->insert([
                'idx' => $idx, 'member_code' => 'invited'.str_pad((string) $idx, 5, '0', STR_PAD_LEFT),
                'nickname' => 'friend_'.$idx, 'referred_by_member_idx' => $idx === 21 ? 2 : 1,
                'created_at' => '2026-10-05 10:00:00',
            ]);
        }
        DB::table('heart_histories')->insert([
            ['idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 25, 'amount' => 1250,
                'reason' => 'invite_friend_reward', 'operation_key' => 'referral_reward:25'],
            ['idx' => 2, 'member_idx' => 1, 'actor_member_idx' => 24, 'amount' => 1250,
                'reason' => 'invite_friend_reward', 'operation_key' => 'referral_reward:999'],
            ['idx' => 3, 'member_idx' => 2, 'actor_member_idx' => 20, 'amount' => 3000,
                'reason' => 'invite_friend_reward', 'operation_key' => 'referral_reward:20'],
        ]);

        $this->withSession(['member_idx' => 1])->get('/my-page?tab=invites')->assertOk()
            ->assertViewHas('activeTab', 'invites')
            ->assertViewHas('posts', [])
            ->assertViewHas('heartHistories', null)
            ->assertViewHas('invitedMembers', function ($invites) {
                $this->assertSame(22, $invites->total());
                $this->assertCount(15, $invites->items());
                $this->assertSame(25, $invites->items()[0]->idx);
                $this->assertSame(1250, $invites->items()[0]->reward_amount);
                $this->assertNull($invites->items()[1]->reward_amount);
                $this->assertStringContainsString('tab=invites', $invites->url(2));
                $this->assertStringEndsWith('#my-page-lower-tabs', $invites->url(2));
                return true;
            })
            ->assertSee('+1,250')
            ->assertSee('—')
            ->assertDontSee('friend_21');

        $this->withSession(['member_idx' => 1])->get('/my-page?tab=invites&page=2')->assertOk()
            ->assertViewHas('activeTab', 'invites')
            ->assertViewHas('invitedMembers', fn ($invites) => count($invites->items()) === 7)
            ->assertSee('friend_3')
            ->assertDontSee('friend_25');
    }

    public function test_guest_member_pages_require_sign_in(): void
    {
        $this->get('/my-page')->assertRedirect('/en');
        $this->get('/my-page/fan-posts')->assertRedirect('/en');
    }

    public function test_profile_country_must_use_a_supported_iso_code(): void
    {
        $this->database();

        $this->withSession(['member_idx' => 1])->putJson('/my-page/profile', [
            'nickname' => 'member_one',
            'country_code' => 'ZZ',
        ])->assertUnprocessable()->assertJsonValidationErrors('country_code');
    }

    public function test_member_fan_post_view_renders_the_shared_list_and_summary(): void
    {
        $post = ['portrait-rose', 'member_one', 'A shared card', 12, 3, 4, 'square', 'member_code' => 'memberCodeA1'];
        $fanPosts = (new LengthAwarePaginator([$post, $post], 42, 20, 1, [
            'path' => url('/my-page/fan-posts'),
            'query' => ['sort' => 'liked'],
        ]))->withQueryString();
        $summary = [
            'member_code' => 'memberCodeA1',
            'profile_image_url' => asset('images/placeholders/portrait-rose.svg'),
            'nickname' => 'member_one', 'country' => 'South Korea', 'country_code' => 'KR',
            'bio' => 'Fan bio', 'like_ranking' => 'Top 5%', 'fan_post_count' => 42, 'comment_count' => 8,
        ];

        $html = view('members.fan-posts', [
            'memberSummary' => $summary, 'fanPosts' => $fanPosts, 'sort' => 'liked', 'member_code' => 'memberCodeA1',
        ])->render();

        $this->assertSame(2, substr_count($html, 'class="fan-post-card"'));
        $this->assertStringContainsString('fan-posts--member', $html);
        $this->assertStringContainsString('member-post-summary', $html);
        $this->assertStringContainsString('sort=liked', $html);
        $this->assertSame(6, substr_count($html, 'href="'.route('member.fan-posts', ['member_code' => 'memberCodeA1']).'"'));
    }

    public function test_member_fan_posts_are_paginated_twenty_eight_and_keep_sort_query(): void
    {
        $this->database();
        for ($idx = 1; $idx <= 30; $idx++) {
            DB::table('fan_posts')->insert([
                'idx' => $idx,
                'member_idx' => 1,
                'content' => 'Member post '.$idx,
                'language_code' => 'en',
                'image_path' => null,
                'status' => 'published',
                'created_at' => sprintf('2026-09-%02d 00:00:00', $idx),
            ]);
        }
        DB::table('fan_posts')->insert([
            'idx' => 99, 'member_idx' => 2, 'content' => 'Another member post',
            'status' => 'published', 'created_at' => '2026-09-30 00:00:00',
        ]);

        $this->withSession(['member_idx' => 1])->get('/my-page/fan-posts?sort=latest')
            ->assertRedirect('/member/memberCodeA1/fan-posts?sort=latest');

        $response = $this->get('/member/memberCodeA1/fan-posts?sort=latest')
            ->assertOk()
            ->assertSee('Posts written by member_one')
            ->assertSee('This Month Likes')
            ->assertSee('All-Time Likes')
            ->assertSee('Most Commented')
            ->assertSee('fan-post-card-language-badge', false)
            ->assertSee('>EN</span>', false)
            ->assertSee(asset('images/flags/kr.svg'), false)
            ->assertDontSee('Another member post');

        $response->assertViewHas('fanPosts', function ($posts) {
            $this->assertSame(28, $posts->count());
            $this->assertSame(30, $posts->total());
            $this->assertSame('Member post 30', $posts->items()[0][2]);
            $this->assertStringContainsString('sort=latest', $posts->url(2));
            return true;
        });
        $this->assertSame(28, substr_count($response->getContent(), 'class="fan-post-card"'));
    }

    public function test_canonical_member_page_is_public_empty_safe_and_rejects_inaccessible_members(): void
    {
        $this->database();
        DB::table('members')->where('idx', 2)->update([
            'email' => 'private@example.test',
            'nickname' => 'public_member',
            'country_code' => 'US',
        ]);

        $this->get('/member/memberCodeB2/fan-posts')->assertOk()
            ->assertSee('public_member')
            ->assertSee('United States')
            ->assertSee('No fan posts yet.')
            ->assertDontSee('+ Create Fan Post')
            ->assertDontSee('private@example.test');
        $this->withSession(['member_idx' => 1])->get('/member/memberCodeA1/fan-posts')
            ->assertOk()->assertSee('+ Create Fan Post');
        $this->withSession(['member_idx' => 1])->get('/member/memberCodeB2/fan-posts')
            ->assertOk()->assertDontSee('+ Create Fan Post');

        DB::table('members')->where('idx', 2)->update(['is_dummy' => 1]);
        $this->get('/member/memberCodeB2/fan-posts')->assertOk()->assertSee('public_member');

        foreach ([['member_level' => 0], ['status' => 'suspended'], ['deleted_at' => '2026-09-01 00:00:00']] as $changes) {
            DB::table('members')->where('idx', 2)->update(array_replace([
                'member_level' => 1,
                'status' => 'active',
                'deleted_at' => null,
            ], $changes));
            $this->get('/member/memberCodeB2/fan-posts')->assertRedirect(route('home'));
        }
        $this->get('/member/unknownCode1/fan-posts')->assertRedirect(route('home'));
        $this->get('/member/1/fan-posts')->assertRedirect(route('home'));
        $this->get('/member/demoMemberA1/fan-posts')->assertRedirect(route('home'));
    }

    public function test_member_fan_post_sorting_uses_like_and_published_comment_counts(): void
    {
        $this->database();
        foreach ([1, 2, 3] as $idx) {
            DB::table('fan_posts')->insert([
                'idx' => $idx, 'member_idx' => 1, 'content' => 'Sorted post '.$idx,
                'status' => 'published', 'created_at' => '2026-09-0'.$idx.' 00:00:00',
            ]);
        }
        DB::table('fan_post_likes')->insert([
            ['fan_post_idx' => 2, 'member_idx' => 1],
            ['fan_post_idx' => 2, 'member_idx' => 2],
        ]);
        DB::table('fan_post_likes')->insert([
            ['fan_post_idx' => 2, 'member_idx' => 3, 'created_at' => now('UTC')->subMonths(2)->format('Y-m-d H:i:s')],
            ['fan_post_idx' => 3, 'member_idx' => 4, 'created_at' => now('UTC')->startOfMonth()->format('Y-m-d H:i:s')],
            ['fan_post_idx' => 3, 'member_idx' => 5, 'created_at' => now('UTC')->format('Y-m-d H:i:s')],
        ]);
        DB::table('fan_post_comments')->insert([
            ['idx' => 1, 'fan_post_idx' => 3, 'status' => 'published'],
            ['idx' => 2, 'fan_post_idx' => 3, 'status' => 'published'],
            ['idx' => 3, 'fan_post_idx' => 2, 'status' => 'hidden'],
        ]);

        $this->get('/member/memberCodeA1/fan-posts?sort=liked')
            ->assertOk()->assertViewHas('fanPosts', fn ($posts) => $posts->items()[0][2] === 'Sorted post 2');
        $this->get('/member/memberCodeA1/fan-posts?sort=monthly_liked')
            ->assertOk()->assertViewHas('sort', 'monthly_liked')
            ->assertViewHas('fanPosts', fn ($posts) => $posts->items()[0][2] === 'Sorted post 3');
        $this->get('/member/memberCodeA1/fan-posts?sort=commented')
            ->assertOk()->assertViewHas('fanPosts', fn ($posts) => $posts->items()[0][2] === 'Sorted post 3')
            ->assertViewHas('memberSummary', fn ($summary) => $summary['fan_post_count'] === 3
                && $summary['comment_count'] === 2 && $summary['like_ranking'] === '—');
    }

    public function test_password_attempts_are_throttled(): void
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->postJson('/my-page/password', $this->payload())->assertUnauthorized();
        }
        $this->postJson('/my-page/password', $this->payload())->assertStatus(429);
    }
}
