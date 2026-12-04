<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use App\Support\DatabaseAvailability;
use App\Support\VisitorStatistics;
use Carbon\CarbonImmutable;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        URL::useOrigin(config('app.url'));

        View::composer('partials.footer', function ($view): void {
            $member = request()->attributes->get('currentMember');
            $isAdmin = (int) ($member?->member_level ?? 0) === 10
                && (int) ($member?->is_dummy ?? 0) !== 1;

            if (! $isAdmin) {
                return;
            }

            $kstNow = CarbonImmutable::now(VisitorStatistics::TIMEZONE);
            $today = $kstNow->toDateString();
            $yesterday = $kstNow->subDay()->toDateString();
            $daily = [];

            try {
                if (DatabaseAvailability::isAvailable()) {
                    $daily = collect(VisitorStatistics::daily($yesterday, $today))->keyBy('date');
                }
            } catch (Throwable $exception) {
                report($exception);
            }

            $view->with('footerVisitorStats', [
                'yesterdayUv' => (int) ($daily[$yesterday]['uv'] ?? 0),
                'yesterdayPv' => (int) ($daily[$yesterday]['pv'] ?? 0),
                'todayUv' => (int) ($daily[$today]['uv'] ?? 0),
                'todayPv' => (int) ($daily[$today]['pv'] ?? 0),
            ]);
        });

        RateLimiter::for('change-password', function (Request $request) {
            return Limit::perMinute(6)->by('password:'.$request->session()->get('member_idx', 'guest').':'.$request->ip())
                ->response(fn (Request $request, array $headers) => response()->json([
                    'success' => false, 'message' => 'Too many attempts. Please wait a minute and try again.',
                ], 429, $headers));
        });

        RateLimiter::for('garden-product-translations', fn (Request $request) =>
            Limit::perMinute(6)->by('garden-product-translations:'.$request->session()->get('member_idx', 'guest')));
        RateLimiter::for('idol-profile-translations', fn (Request $request) =>
            Limit::perMinute(60)->by('idol-profile-translations:'.$request->session()->get('member_idx', 'guest')));

        RateLimiter::for('public-translations', function (Request $request) {
            $routeName = $request->route()?->getName() ?? 'unknown';

            return Limit::perMinute(60)->by('translation:'.$routeName.':'.$request->ip())
                ->response(fn (Request $request, array $headers) => response()->json([
                    'success' => false,
                    'code' => 'translation_rate_limited',
                    'message' => __('js.translation_error'),
                ], 429, $headers));
        });
    }
}
