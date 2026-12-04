<?php

namespace App\Http\Middleware;

use App\Support\PublicNavigation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SetPublicLocale
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->routeIs('admin.*')) {
            App::setLocale('ko');

            return $next($request);
        }

        if ($request->routeIs('fan-post.translation', 'fan-post.comments.translation', 'attendance.translation')) {
            $target = $request->query('language');
            if (is_string($target) && array_key_exists($target, config('locales.public', []))) {
                App::setLocale($target);

                return $next($request);
            }
        }

        $urlLocale = PublicNavigation::pageLocale($request);
        $savedLocale = $request->session()->get('locale');
        $document = $this->isDocumentNavigation($request);
        $detectedLocale = $urlLocale === null && $savedLocale === null && $document
            ? $this->localeForIp($request->ip()) : null;
        $locale = $urlLocale ?? $savedLocale ?? $detectedLocale ?? 'en';
        App::setLocale(is_string($locale) && array_key_exists($locale, config('locales.public', [])) ? $locale : 'en');

        $response = $next($request);
        $preference = $urlLocale ?? $detectedLocale;

        // Wait for a rendered page so missing details and redirects cannot change the preference.
        if ($document && $preference !== null && $preference !== $savedLocale
            && $response->getStatusCode() === 200
            && str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html')) {
            $request->session()->put('locale', $preference);
        }

        return $response;
    }

    private function isDocumentNavigation(Request $request): bool
    {
        return $request->isMethod('GET') && $request->accepts('text/html')
            && ! $request->ajax() && ! $request->expectsJson() && ! $request->prefetch()
            && ! str_starts_with(strtolower((string) $request->header('Sec-Purpose')), 'prefetch;')
            && ! $request->headers->has('X-PJAX') && ! $request->headers->has('X-Inertia') && ! $request->headers->has('HX-Request')
            && in_array($request->header('Sec-Fetch-Mode'), [null, 'navigate'], true)
            && in_array($request->header('Sec-Fetch-Dest'), [null, 'document'], true);
    }

    private function localeForIp(?string $ip): ?string
    {
        if (! is_string($ip) || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        $countries = ['KR' => 'ko', 'JP' => 'ja', 'ID' => 'id', 'BR' => 'pt-BR', 'CN' => 'zh-CN', 'TW' => 'zh-TW'];
        $spanishCountries = ['AR', 'BO', 'CL', 'CO', 'CR', 'CU', 'DO', 'EC', 'ES', 'GQ', 'GT', 'HN', 'MX', 'NI', 'PA', 'PE', 'PR', 'PY', 'SV', 'UY', 'VE'];

        try {
            $country = Cache::remember('locale_country:'.hash('sha256', $ip), now()->addDay(), function () use ($ip) {
                $response = Http::connectTimeout(1)->timeout(2)->get('https://ipwho.is/'.rawurlencode($ip));

                return $response->successful() && $response->json('success') === true
                    ? $response->json('country_code') : null;
            });
        } catch (\Throwable $exception) {
            report($exception);
            return null;
        }

        if (! is_string($country) || ! preg_match('/^[A-Z]{2}$/', $country)) {
            return null;
        }

        return $countries[$country] ?? (in_array($country, $spanishCountries, true) ? 'es' : 'en');
    }
}
