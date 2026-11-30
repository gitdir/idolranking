<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockRestrictedIp;
use App\Http\Middleware\TrackVisitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VisitorClientIpTest extends TestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        parent::tearDown();
    }

    private function database(): void
    {
        DB::statement('CREATE TABLE members (idx INTEGER PRIMARY KEY, member_level INTEGER, is_dummy INTEGER, status TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE member_access_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER, visitor_id TEXT, is_bot INTEGER, ip_address TEXT, country_code TEXT, request_path TEXT, user_agent TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE blocked_ips (idx INTEGER PRIMARY KEY AUTOINCREMENT, ip_address TEXT, is_active INTEGER, expires_at TEXT)');
    }

    private function visit(string $remote, ?string $forwarded = null): Request
    {
        $server = ['REMOTE_ADDR' => $remote, 'HTTP_USER_AGENT' => 'Mozilla/5.0'];
        if ($forwarded !== null) $server['HTTP_X_FORWARDED_FOR'] = $forwarded;
        $request = Request::create('/', 'GET', [], [], [], $server);
        app(TrackVisitor::class)->handle($request, fn () => response('<html>OK</html>', 200)->header('Content-Type', 'text/html'));

        return $request;
    }

    public function test_direct_ipv4_ignores_spoofed_forwarded_header_and_ip_restriction_uses_same_address(): void
    {
        $this->database();
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        $request = $this->visit('198.51.100.10', '203.0.113.50');
        $this->assertSame('198.51.100.10', DB::table('member_access_logs')->value('ip_address'));

        DB::table('blocked_ips')->insert(['ip_address' => '198.51.100.10', 'is_active' => 1]);
        $response = app(BlockRestrictedIp::class)->handle($request, fn () => response('OK'));
        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_ipv6_is_stored_and_only_configured_proxy_can_supply_forwarded_ip(): void
    {
        $this->database();
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        $this->visit('2001:db8::42', '203.0.113.50');
        $this->assertSame('2001:db8::42', DB::table('member_access_logs')->value('ip_address'));

        Request::setTrustedProxies(['10.0.0.2'], Request::HEADER_X_FORWARDED_FOR);
        $this->visit('10.0.0.2', '203.0.113.50, 198.51.100.11');
        $this->assertSame('198.51.100.11', DB::table('member_access_logs')->orderByDesc('idx')->value('ip_address'));
    }
}
