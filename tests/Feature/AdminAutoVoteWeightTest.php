<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAutoVoteWeightTest extends TestCase
{
    private function database(): void
    {
        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, email TEXT, nickname TEXT, country_code TEXT, profile_image_path TEXT, heart_balance INTEGER DEFAULT 0, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT 'active', deleted_at TEXT)");
        DB::statement("CREATE TABLE idols (idx INTEGER PRIMARY KEY, type TEXT, gender TEXT, name TEXT, english_name TEXT, sns TEXT, sns_links TEXT, status TEXT DEFAULT 'active', auto_vote_weight INTEGER NOT NULL DEFAULT 0, created_at TEXT, updated_at TEXT)");
        DB::statement('CREATE TABLE admin_activity_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)');
        DB::table('members')->insert([
            ['idx' => 1, 'member_level' => 10, 'is_dummy' => 0, 'nickname' => 'Admin'],
            ['idx' => 2, 'member_level' => 1, 'is_dummy' => 0, 'nickname' => 'Member'],
            ['idx' => 3, 'member_level' => 10, 'is_dummy' => 1, 'nickname' => 'Dummy admin'],
        ]);
        DB::table('idols')->insert([
            ['idx' => 10, 'type' => 'individual', 'gender' => 'male', 'name' => 'First', 'created_at' => now()],
            ['idx' => 11, 'type' => 'individual', 'gender' => 'male', 'name' => 'Second', 'created_at' => now()],
            ['idx' => 12, 'type' => 'group', 'gender' => 'female', 'name' => 'Group', 'created_at' => now()],
        ]);
    }

    public function test_admin_can_save_weights_for_idols_and_groups_and_sort_the_list(): void
    {
        $this->database();
        $this->assertSame([0, 0, 0], DB::table('idols')->orderBy('idx')->pluck('auto_vote_weight')->all());
        $this->withSession(['member_idx' => 1]);
        $this->patchJson(route('admin.idols.auto-vote-weight', 10), ['auto_vote_weight' => 5])
            ->assertOk()->assertJsonPath('auto_vote_weight', 5);
        $this->patchJson(route('admin.idols.auto-vote-weight', 12), ['auto_vote_weight' => 2])
            ->assertOk()->assertJsonPath('auto_vote_weight', 2);
        $this->assertDatabaseHas('idols', ['idx' => 10, 'auto_vote_weight' => 5]);
        $this->assertDatabaseHas('idols', ['idx' => 12, 'auto_vote_weight' => 2]);
        $this->assertDatabaseCount('admin_activity_logs', 2);

        $this->get(route('admin.idols.index', ['sort' => 'auto_vote_weight', 'direction' => 'asc', 'q' => '']))
            ->assertOk()->assertViewHas('items', fn ($items) => $items->pluck('idx')->all() === [11, 10])
            ->assertSee('자동투표 가중치');
        $this->get(route('admin.idols.index', ['sort' => 'auto_vote_weight', 'direction' => 'desc']))
            ->assertOk()->assertViewHas('items', fn ($items) => $items->pluck('idx')->all() === [10, 11]);
        $this->get(route('admin.groups.index', ['sort' => 'auto_vote_weight', 'direction' => 'desc']))
            ->assertOk()->assertSee('value="2" selected', false);
    }

    public function test_weight_saving_rejects_other_members_invalid_values_and_missing_targets(): void
    {
        $this->database();
        $url = route('admin.idols.auto-vote-weight', 10);
        $this->withSession(['member_idx' => 2])->patchJson($url, ['auto_vote_weight' => 4])->assertForbidden();
        $this->withSession(['member_idx' => 3])->patchJson($url, ['auto_vote_weight' => 4])->assertForbidden();
        $this->withSession(['member_idx' => 1]);
        foreach ([-1, 6, '2.5', 'wrong', null] as $invalid) {
            $this->patchJson($url, ['auto_vote_weight' => $invalid])->assertUnprocessable()
                ->assertJsonValidationErrors('auto_vote_weight');
        }
        $this->patchJson(route('admin.idols.auto-vote-weight', 999), ['auto_vote_weight' => 4])->assertNotFound();
        $this->assertDatabaseHas('idols', ['idx' => 10, 'auto_vote_weight' => 0]);
        $this->assertDatabaseCount('admin_activity_logs', 0);
    }
}
