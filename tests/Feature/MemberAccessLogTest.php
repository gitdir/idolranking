<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MemberAccessLogTest extends TestCase
{
    public function test_access_log_hides_country_information_and_links_to_exact_ip_filter(): void
    {
        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, nickname TEXT, email TEXT, country_code TEXT, member_level INTEGER, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT 'active', deleted_at TEXT)");
        DB::statement('CREATE TABLE member_access_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER, country_code TEXT, ip_address TEXT, is_bot INTEGER, request_path TEXT, user_agent TEXT, created_at TEXT)');
        DB::table('members')->insert([
            ['idx' => 1, 'nickname' => 'Admin', 'email' => 'admin@example.test', 'country_code' => 'KR', 'member_level' => 10],
        ]);
        DB::table('member_access_logs')->insert([
            ['idx' => 1, 'member_idx' => 1, 'country_code' => 'JP', 'ip_address' => '8.8.8.8', 'is_bot' => 0, 'request_path' => '/first', 'created_at' => now()],
            ['idx' => 2, 'member_idx' => null, 'country_code' => null, 'ip_address' => null, 'is_bot' => 0, 'request_path' => '/second', 'created_at' => now()],
            ['idx' => 3, 'member_idx' => 1, 'country_code' => null, 'ip_address' => '18.8.8.8', 'is_bot' => 0, 'request_path' => '/similar-ip', 'created_at' => now()],
        ]);

        $response = $this->withSession(['member_idx' => 1])->get(route('admin.member-access-logs.index', ['country' => 'JP']))
            ->assertOk()->assertSee('/first')->assertSee('/second')
            ->assertSee(route('admin.member-access-logs.index', ['ip' => '8.8.8.8', 'page' => 1]))
            ->assertDontSee('name="country"', false)->assertDontSee('country=JP', false)
            ->assertDontSee('admin-access-country', false)->assertDontSee('확인 불가')
            ->assertDontSee('🇯🇵')->assertDontSee('일본');

        $this->assertSame(3, $response->viewData('logs')->total());
        $this->assertDatabaseHas('member_access_logs', ['idx' => 1, 'country_code' => 'JP']);
        $this->assertDatabaseHas('members', ['idx' => 1, 'country_code' => 'KR']);

        $filters = ['login_state' => 'member', 'member' => 'Admin', 'sort' => 'ip', 'direction' => 'asc'];
        $listing = route('admin.member-access-logs.index', $filters);
        $filtered = route('admin.member-access-logs.index', $filters + ['ip' => '8.8.8.8', 'page' => 1]);
        $this->get($listing)->assertOk()->assertSee($filtered);
        $this->get($filtered)->assertOk()
            ->assertSee('name="ip" value="8.8.8.8"', false)
            ->assertSee('href="'.e($listing).'">IP 검색 초기화', false)
            ->assertSee('/first')->assertDontSee('/similar-ip')->assertDontSee('/second');
        $this->get($listing)->assertOk()->assertSee('/similar-ip');
        $this->get(route('admin.member-access-logs.index', ['ip' => '8.8.8']))
            ->assertOk()->assertSee('/first')->assertSee('/similar-ip');
    }
}
