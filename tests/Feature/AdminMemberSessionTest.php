<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminMemberSessionTest extends TestCase
{
    private function database(): void
    {
        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, email TEXT, nickname TEXT, country_code TEXT, profile_image_path TEXT, heart_balance INTEGER DEFAULT 0, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT 'active', deleted_at TEXT, updated_at TEXT)");
        DB::statement('CREATE TABLE heart_histories (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER, amount INTEGER, balance_after INTEGER, reason TEXT, vote_idx INTEGER, comment_idx INTEGER, reversal_of_history_idx INTEGER, operation_key TEXT, actor_member_idx INTEGER, memo TEXT, created_at TEXT, UNIQUE (member_idx, operation_key))');
        DB::statement('CREATE TABLE admin_activity_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)');
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'Admin0000001', 'nickname' => 'Admin', 'heart_balance' => 0, 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active'],
            ['idx' => 2, 'member_code' => 'Member000002', 'nickname' => 'Member', 'heart_balance' => 100, 'member_level' => 1, 'is_dummy' => 0, 'status' => 'active'],
            ['idx' => 3, 'member_code' => 'Dummy0000003', 'nickname' => 'Dummy', 'heart_balance' => 25, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
            ['idx' => 4, 'member_code' => 'Paused000004', 'nickname' => 'Paused', 'heart_balance' => 0, 'member_level' => 1, 'is_dummy' => 0, 'status' => 'suspended'],
        ]);
    }

    public function test_adjustment_is_audited_idempotent_and_cannot_overdraw(): void
    {
        $this->database();
        $token = (string) Str::uuid();
        $payload = ['direction' => 'revoke', 'amount' => 20, 'reason' => 'Correction', 'operation_key' => $token];
        $this->withSession(['member_idx' => 1])->postJson(route('admin.members.hearts', 3), $payload)->assertOk()->assertJsonPath('balance', 5);
        $this->postJson(route('admin.members.hearts', 3), $payload)->assertOk()->assertJsonPath('created', false);
        $this->postJson(route('admin.members.hearts', 3), [...$payload, 'amount' => 21])->assertStatus(409);
        $this->postJson(route('admin.members.hearts', 3), [...$payload, 'operation_key' => (string) Str::uuid(), 'amount' => 6])->assertStatus(422);
        $this->assertSame(5, (int) DB::table('members')->where('idx', 3)->value('heart_balance'));
        $this->assertSame(1, DB::table('heart_histories')->where('member_idx', 3)->count());
        $this->assertSame(1, (int) DB::table('heart_histories')->where('member_idx', 3)->value('actor_member_idx'));
        $this->withSession(['member_idx' => 2])->postJson(route('admin.members.hearts', 3), $payload)->assertForbidden();
    }

    public function test_grant_and_revoke_require_a_non_empty_reason(): void
    {
        $this->database();
        foreach (['grant', 'revoke'] as $direction) {
            $this->withSession(['member_idx' => 1])->postJson(route('admin.members.hearts', 2), [
                'direction' => $direction, 'amount' => 5, 'reason' => '   ',
                'operation_key' => (string) Str::uuid(),
            ])->assertStatus(422);
        }
        $this->assertSame(100, (int) DB::table('members')->where('idx', 2)->value('heart_balance'));
        $this->assertSame(0, DB::table('heart_histories')->count());
    }

    public function test_impersonation_switches_identity_denies_admin_and_returns(): void
    {
        $this->database();
        $this->withSession(['member_idx' => 1])->post(route('admin.members.impersonate', 3), ['confirmed' => '1'])->assertRedirect(route('home'));
        $this->assertSame(3, session('member_idx'));
        $this->assertSame(1, session('impersonator_member_idx'));
        $this->get(route('admin.members.index'))->assertForbidden();
        $this->post(route('admin.members.impersonate', 2), ['confirmed' => '1'])->assertForbidden();
        $this->post(route('impersonation.end'))->assertRedirect(route('admin.members.index'));
        $this->assertSame(1, session('member_idx'));
        $this->assertFalse(session()->has('impersonator_member_idx'));
        $this->assertSame(2, DB::table('admin_activity_logs')->where('action', 'like', 'member_impersonation_%')->count());
    }

    public function test_ineligible_targets_and_unauthorized_starts_are_rejected(): void
    {
        $this->database();
        $this->withSession(['member_idx' => 1])->post(route('admin.members.impersonate', 4), ['confirmed' => '1'])->assertNotFound();
        $this->post(route('admin.members.impersonate', 2), [])->assertSessionHasErrors('confirmed');
        $this->withSession(['member_idx' => 2])->post(route('admin.members.impersonate', 3), ['confirmed' => '1'])->assertForbidden();
    }

    public function test_regular_member_switch_and_logout_record_end(): void
    {
        $this->database();
        $this->withSession(['member_idx' => 1])->post(route('admin.members.impersonate', 2), ['confirmed' => '1'])->assertRedirect();
        $this->assertSame(2, session('member_idx'));
        $this->post(route('logout'))->assertRedirect();
        $this->assertFalse(session()->has('impersonator_member_idx'));
        $this->assertSame(1, DB::table('admin_activity_logs')->where('action', 'member_impersonation_ended')->count());
    }
}
