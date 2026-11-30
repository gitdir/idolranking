<?php

namespace App\Http\Middleware;

use App\Support\BotUserAgentDetector;
use App\Support\BrowserAutomationDetector;
use App\Support\DatabaseAvailability;
use App\Support\ClientIp;
use App\Support\AccessCountryLocator;
use App\Support\VisitorStatistics;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Schema;

class TrackVisitor
{
    public function __construct(
        private readonly BotUserAgentDetector $botDetector,
        private readonly AccessCountryLocator $countryLocator,
        private readonly BrowserAutomationDetector $automationDetector,
    ) {
    }

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if ($this->shouldTrack($request, $response) && DatabaseAvailability::isAvailable()) {
            $now = CarbonImmutable::now('UTC');
            $date = VisitorStatistics::dateKey($now);
            $isBot = $this->botDetector->isBot($request->userAgent());
            $member = $request->attributes->get('currentMember');
            $ip = ClientIp::fromRequest($request);
            $path = '/'.ltrim($request->path(), '/');
            $isEligibleVisitor = $response->isSuccessful() && $this->isEligibleVisitor($request, $isBot);
            [$visitorId, $isNewVisitor] = $isEligibleVisitor ? $this->visitorId($request) : [null, false];

            if ($isEligibleVisitor && $member === null && $this->automationDetector->isAutomated(
                $ip, (string) $request->userAgent(), $path, $isNewVisitor, (float) $now->format('U.u'),
            )) {
                $isBot = true;
                $isEligibleVisitor = false;
                $visitorId = null;
                $isNewVisitor = false;
            }

            try {
                $accessLog = Schema::hasTable('member_access_logs') ? [
                    'member_idx' => $member?->idx,
                    'visitor_id' => $visitorId,
                    'is_bot' => (int) $isBot,
                    'ip_address' => $ip,
                    'country_code' => $this->countryLocator->countryCode($ip),
                    // Query strings may contain sensitive values.
                    'request_path' => mb_substr($path, 0, 1024),
                    'user_agent' => mb_substr((string) $request->userAgent(), 0, 1024) ?: null,
                    'created_at' => $now,
                ] : null;
                $recordPv = $isEligibleVisitor && Schema::hasTable('visitor_daily_stats');
                $recordUv = $recordPv && Schema::hasTable('visitor_daily_uniques');
                if ($recordPv) {
                    DB::transaction(function () use ($date, $visitorId, $now, $accessLog, $recordUv): void {
                        // UTC timestamps stay unchanged; the daily key follows KST midnight.
                        DB::table('visitor_daily_stats')->upsert(
                            [['stat_date' => $date, 'page_views' => 1, 'unique_visitors' => 0]],
                            ['stat_date'],
                            ['page_views' => DB::raw('page_views + 1')]
                        );

                        // UV is deduplicated by visitor identifier per KST day.
                        if ($recordUv) {
                            $isFirstVisitToday = DB::table('visitor_daily_uniques')->insertOrIgnore([
                                'stat_date' => $date,
                                'visitor_id' => $visitorId,
                                'created_at' => $now,
                            ]) === 1;

                            if ($isFirstVisitToday) {
                                DB::table('visitor_daily_stats')->where('stat_date', $date)->increment('unique_visitors');
                            }
                        }
                        if ($accessLog !== null) {
                            DB::table('member_access_logs')->insert($accessLog);
                        }
                    });
                } elseif ($accessLog !== null) {
                    DB::table('member_access_logs')->insert($accessLog);
                }
            } catch (\Throwable $exception) {
                report($exception);
            }

            if ($isNewVisitor) {
                $response->headers->setCookie(Cookie::make(
                    config('tracking.visitor_cookie_name'),
                    $visitorId,
                    (int) config('tracking.visitor_cookie_minutes'),
                    '/',
                    null,
                    $request->isSecure(),
                    true,
                    false,
                    'lax'
                ));
            }
        }

        return $response;
    }

    private function shouldTrack(Request $request, mixed $response): bool
    {
        if (!$request->isMethod('GET') || $request->is('admin*', 'api', 'api/*', 'up', 'storage/*') || $request->ajax() || $request->expectsJson()) {
            return false;
        }

        if ($request->headers->has('X-PJAX') || $request->headers->has('X-Inertia') || $request->headers->has('HX-Request')) {
            return false;
        }

        $fetchMode = $request->header('Sec-Fetch-Mode');
        $fetchDestination = $request->header('Sec-Fetch-Dest');
        if (($fetchMode !== null && strtolower($fetchMode) !== 'navigate')
            || ($fetchDestination !== null && strtolower($fetchDestination) !== 'document')) {
            return false;
        }

        if (preg_match('/\.(?:css|js|mjs|map|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot)$/i', $request->path())) {
            return false;
        }

        if (!method_exists($response, 'getStatusCode')) {
            return false;
        }

        $contentType = (string) $response->headers->get('Content-Type');

        return $response->getStatusCode() >= 200
            && $response->getStatusCode() < 400
            && str_contains($contentType, 'text/html');
    }

    private function isEligibleVisitor(Request $request, bool $isBot): bool
    {
        if ($isBot) {
            return false;
        }

        $member = $request->attributes->get('currentMember');

        return $member === null
            || ((int) $member->member_level < 10 && (int) ($member->is_dummy ?? 0) !== 1);
    }

    private function visitorId(Request $request): array
    {
        $cookieName = (string) config('tracking.visitor_cookie_name');
        $visitorId = $request->cookie($cookieName);

        if (is_string($visitorId) && preg_match('/^[a-f0-9]{64}$/', $visitorId)) {
            return [$visitorId, false];
        }

        // The random first-party identifier is independent of IP, member identity, and browser traits.
        return [bin2hex(random_bytes(32)), true];
    }
}
