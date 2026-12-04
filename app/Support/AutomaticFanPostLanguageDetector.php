<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class AutomaticFanPostLanguageDetector
{
    private int $apiCalls = 0;

    public function __construct(private readonly LanguageDetector $local)
    {
    }

    public function detect(?string $content): ?string
    {
        $language = $this->local->detect($content);
        if ($language !== null) return $language;

        $text = mb_substr($this->local->prepare((string) $content), 0, 2000);
        // Very short captions are often only a repeated promotion or a name.
        // The remote detector can assign an unrelated language to that text.
        if (preg_match_all('/\p{L}/u', $text) < 12) return null;

        $key = config('services.google_translate.api_key');
        if (! is_string($key) || trim($key) === '') return null;

        $cacheKey = 'fan-post-language-detect:'.hash('sha256', $text);
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) return $cached === '' ? null : $cached;

        $this->apiCalls++;
        try {
            $response = Http::asJson()->withQueryParameters(['key' => $key])
                ->connectTimeout(3)->timeout(10)
                ->post('https://translation.googleapis.com/language/translate/v2/detect', ['q' => $text]);
        } catch (\Throwable $exception) {
            Log::warning('Automatic Fan Post language detection failed.', [
                'category' => 'connection', 'exception_type' => class_basename($exception),
            ]);
            Cache::put($cacheKey, '', now()->addMinutes(10));
            return null;
        }

        if (! $response->successful()) {
            Log::warning('Automatic Fan Post language detection failed.', [
                'category' => 'http', 'status' => $response->status(),
            ]);
            Cache::put($cacheKey, '', now()->addMinutes(10));
            return null;
        }

        $detected = $response->json('data.detections.0.0.language');
        $language = is_string($detected) && preg_match('/^[a-z]{2,3}(?:-[a-z0-9]+)*$/i', $detected)
            ? FanPostLanguages::canonicalCode($detected)
                ?? FanPostLanguages::canonicalCode(explode('-', $detected)[0])
            : null;

        // Cache unsuccessful or unsupported results briefly so retries do not repeat the request.
        Cache::put($cacheKey, $language ?? '', $language === null ? now()->addMinutes(10) : now()->addDays(30));
        return $language;
    }

    public function apiCallCount(): int
    {
        return $this->apiCalls;
    }

    public function detectOrKorean(?string $content): string
    {
        return LanguageDetector::storageCode(FanPostLanguages::canonicalCode($this->detect($content))) ?? 'ko';
    }
}
