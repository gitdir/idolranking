<?php

namespace Tests\Unit;

use App\Support\AutomaticFanPostLanguageDetector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AutomaticFanPostLanguageDetectorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_translate.api_key' => 'test-key', 'cache.default' => 'array']);
    }

    public function test_local_detection_does_not_call_google(): void
    {
        Http::fake();
        $detector = app(AutomaticFanPostLanguageDetector::class);

        $this->assertSame('en', $detector->detect('This is a longer English sentence about music and the artists performing today. Fans enjoyed the performance together.'));
        $this->assertSame(0, $detector->apiCallCount());
        Http::assertNothingSent();
    }

    public function test_google_fallback_uses_supported_code_and_caches_repeated_text(): void
    {
        Http::fake(['translation.googleapis.com/*' => Http::response([
            'data' => ['detections' => [[['language' => 'es', 'isReliable' => false]]]],
        ])]);
        $detector = app(AutomaticFanPostLanguageDetector::class);

        $this->assertSame('es', $detector->detectOrEnglish('Silhouette Tight Listen NA-sty'));
        $this->assertSame('es', $detector->detectOrEnglish('Silhouette Tight Listen NA-sty'));
        $this->assertSame(1, $detector->apiCallCount());
        Http::assertSentCount(1);
    }

    public function test_too_short_caption_does_not_call_google(): void
    {
        Http::fake();
        $this->assertNull(app(AutomaticFanPostLanguageDetector::class)->detect('🌬️💨🪽 Listen NA-sty #NAYEON'));
        Http::assertNothingSent();
    }

    public function test_social_fallback_uses_english_for_empty_failed_and_unsupported_detection(): void
    {
        Http::fake(['translation.googleapis.com/*' => Http::sequence()
            ->pushStatus(403)
            ->push(['data' => ['detections' => [[['language' => 'fil']]]]])]);
        $detector = app(AutomaticFanPostLanguageDetector::class);

        $this->assertSame('en', $detector->detectOrEnglish(''));
        Http::assertNothingSent();
        $this->assertSame('en', $detector->detectOrEnglish('Silhouette Tight Listen NA-sty'));
        $this->assertSame('en', $detector->detectOrEnglish('Listen to the soundtrack'));
        Http::assertSentCount(2);
    }

    public function test_failed_or_unsupported_google_response_keeps_language_null(): void
    {
        Http::fake(['translation.googleapis.com/*' => Http::response(['error' => ['code' => 403]], 403)]);
        $this->assertNull(app(AutomaticFanPostLanguageDetector::class)->detect('Silhouette Tight Listen NA-sty'));
        Http::assertSentCount(1);

        Cache::flush();
        Http::fake(['translation.googleapis.com/*' => Http::response([
            'data' => ['detections' => [[['language' => 'fil']]]],
        ])]);
        $this->assertNull(app(AutomaticFanPostLanguageDetector::class)->detect('Silhouette Tight Listen NA-sty'));
    }
}
