<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\MemberAccessLogController;
use App\Support\AccessCountryLocator;
use App\Support\Countries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccessCountryTest extends TestCase
{
    public function test_missing_database_and_private_addresses_are_unknown(): void
    {
        config()->set('geoip.country_database', storage_path('app/private/geoip/not-installed.mmdb'));
        $locator = app(AccessCountryLocator::class);

        $this->assertNull($locator->countryCode('127.0.0.1'));
        $this->assertNull($locator->countryCode('::1'));
        $this->assertNull($locator->countryCode('8.8.8.8'));
        $this->assertNull($locator->countryCode(null));
    }

    public function test_country_filter_uses_access_snapshot_not_member_profile_country(): void
    {
        DB::statement('CREATE TABLE members (idx INTEGER PRIMARY KEY, nickname TEXT, email TEXT, country_code TEXT)');
        DB::statement('CREATE TABLE member_access_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER, country_code TEXT, ip_address TEXT, is_bot INTEGER, created_at TEXT)');
        DB::table('members')->insert(['idx' => 1, 'nickname' => 'fan', 'email' => 'fan@example.test', 'country_code' => 'KR']);
        DB::table('member_access_logs')->insert([
            ['member_idx' => 1, 'country_code' => 'JP', 'ip_address' => '8.8.8.8', 'is_bot' => 0, 'created_at' => now()],
            ['member_idx' => null, 'country_code' => null, 'ip_address' => null, 'is_bot' => 0, 'created_at' => now()],
        ]);

        $japan = app(MemberAccessLogController::class)(Request::create('/admin/member-access-logs?country=JP'));
        $this->assertSame(1, $japan->getData()['logs']->total());
        $this->assertSame('JP', $japan->getData()['logs']->first()->country_code);

        $unknown = app(MemberAccessLogController::class)(Request::create('/admin/member-access-logs?country=unknown'));
        $this->assertSame(1, $unknown->getData()['logs']->total());
        $this->assertNull($unknown->getData()['logs']->first()->country_code);
        $this->assertSame('🇯🇵', Countries::flagEmoji('JP'));
        $this->assertNotNull(Countries::localizedName('JP', 'ko'));
    }
}
