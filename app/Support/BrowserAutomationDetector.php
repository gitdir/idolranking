<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

final class BrowserAutomationDetector
{
    public function isAutomated(?string $ip, string $userAgent, string $path, bool $newCookie, float $now): bool
    {
        if (! $newCookie || ! str_starts_with($userAgent, 'Mozilla/')
            || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        $key = 'visitor-automation:'.hash('sha256', $ip."\n".$userAgent."\n".$path);

        try {
            $cache = Cache::store('file');
            return $cache->lock($key.':lock', 5)->get(function () use ($cache, $key, $now): bool {
                $times = array_values(array_filter($cache->get($key, []), fn (float $time): bool => $time >= $now - 300));
                $times[] = $now;
                sort($times);
                $times = array_slice($times, -20);
                $rapid = 0;
                for ($i = 1; $i < count($times); $i++) {
                    $rapid += (int) ($times[$i] - $times[$i - 1] < 1);
                }
                $cache->put($key, $times, 300);

                return count($times) === 20 && $rapid >= 8;
            });
        } catch (\Throwable $exception) {
            report($exception);
            return false;
        }
    }
}
