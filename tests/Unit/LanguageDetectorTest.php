<?php

namespace Tests\Unit;

use App\Support\LanguageDetector;
use App\Support\FanPostLanguages;
use PHPUnit\Framework\TestCase;

class LanguageDetectorTest extends TestCase
{
    public function test_detects_supported_scripts_and_latin_languages(): void
    {
        $detector = new LanguageDetector();

        $this->assertSame('ko', $detector->detect('오늘 무대에서 정말 멋진 공연을 보여줬어요. 많은 팬들이 함께 노래를 부르며 즐거운 시간을 보냈습니다.'));
        $this->assertSame('ja', $detector->detect('今日は素晴らしい音楽のステージを見ました。たくさんのファンが一緒に歌って楽しい時間を過ごしました。'));
        $this->assertSame('zh-CN', $detector->detect('今天我们看了一场精彩的音乐演出。很多粉丝一起唱歌，度过了非常快乐的时光。'));
        $this->assertSame('zh-TW', $detector->detect('今天我們看了一場精彩的音樂表演。很多粉絲一起唱歌，度過了非常愉快的時光。'));
        $this->assertSame('zh', $detector->detect('今天大家一起看精彩的表演，一起唱歌。'));
        $this->assertSame('en', $detector->detect('This is a longer English sentence about music and the artists performing today. Fans enjoyed the performance together.'));
        $this->assertSame('es', $detector->detect('Hoy vimos una presentación musical maravillosa. Todos los seguidores cantaron juntos y disfrutaron del espectáculo.'));
        $this->assertSame('pt', $detector->detect('Hoje vimos uma apresentação musical maravilhosa. Todos os fãs cantaram juntos e aproveitaram o espetáculo.'));
    }

    public function test_ignores_markup_links_tags_mentions_and_emoji_without_changing_source(): void
    {
        $detector = new LanguageDetector();
        $body = '<p>Dreamy vacation can go wherever ✨ #NAYEON @twice</p> https://example.com/long-korean-text';

        $this->assertSame('en', $detector->detect($body));
        $this->assertStringContainsString('#NAYEON', $body);
    }

    public function test_uses_the_dominant_language_in_multilingual_content(): void
    {
        $detector = new LanguageDetector();

        $this->assertSame('ko', $detector->detect('오늘 무대에서 정말 멋진 공연을 보여줬어요. 많은 팬들이 함께 노래를 부르며 즐거운 시간을 보냈습니다. Thank you fans!'));
    }

    public function test_returns_null_for_short_ambiguous_or_unsupported_text(): void
    {
        $detector = new LanguageDetector();

        $this->assertNull($detector->detect('Hello! #NAYEON 🎵'));
        $this->assertNull($detector->detect('https://example.com #music @artist 🎵'));
        $this->assertNull($detector->detect('나연 & 뮤직뱅크. BABY ANGEL at Music Bank. So happy to see ONCE again!'));
        $this->assertNull($detector->detect('Hari ini kami menyaksikan pertunjukan musik yang sangat indah. Semua penggemar bernyanyi bersama dan menikmati acaranya.'));
    }

    public function test_preserves_chinese_script_variants_in_storage(): void
    {
        $this->assertSame('pt', LanguageDetector::storageCode('pt-BR'));
        $this->assertSame('zh-CN', LanguageDetector::storageCode('zh-CN'));
        $this->assertSame('zh-TW', LanguageDetector::storageCode('zh-TW'));
        $this->assertSame('zh-TW', FanPostLanguages::canonicalCode('zh-Hant'));
        $this->assertFalse(FanPostLanguages::matchesUiLocale('zh-CN', 'zh-TW'));
        $this->assertSame('id', LanguageDetector::storageCode('id'));
        $this->assertTrue(FanPostLanguages::matchesUiLocale('pt', 'pt-BR'));
        $this->assertTrue(FanPostLanguages::matchesUiLocale('zh', 'zh-CN'));
    }

    public function test_detects_thai_without_spaces_and_preserves_manual_vietnamese_selection(): void
    {
        $detector = new LanguageDetector();

        $this->assertSame('th', $detector->detect('ภาษาไทยมีคำหลายคำที่เขียนต่อกันโดยไม่เว้นวรรคและต้องใช้พจนานุกรมเพื่อแบ่งคำให้ถูกต้อง'));
        $this->assertNull($detector->detect('Tôi rất thích nghe nhạc và thường đọc các bài viết tiếng Việt của những người hâm mộ nhóm nhạc này.'));
        $this->assertSame('vi', FanPostLanguages::canonicalCode('vi'));
        $this->assertSame('th', FanPostLanguages::canonicalCode('th'));
    }
}
