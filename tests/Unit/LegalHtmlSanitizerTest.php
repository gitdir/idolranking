<?php

namespace Tests\Unit;

use App\Support\LegalHtmlSanitizer;
use PHPUnit\Framework\TestCase;

class LegalHtmlSanitizerTest extends TestCase
{
    public function test_preserves_document_formatting_and_safe_links(): void
    {
        $html = (new LegalHtmlSanitizer)->clean('<h2 onclick="bad()">Title</h2><table><tr><td>Cell</td></tr></table><ul><li>Item</li></ul><a href="https://example.com" target="_blank">Link</a>');

        $this->assertStringContainsString('<h2>Title</h2>', $html);
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('<ul>', $html);
        $this->assertStringContainsString('href="https://example.com"', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('target=', $html);
    }

    public function test_removes_scripts_and_unsafe_urls(): void
    {
        $html = (new LegalHtmlSanitizer)->clean('<script>alert(1)</script><a href="javascript:alert(1)" onmouseover="bad()">Bad</a><iframe src="https://example.com"></iframe>');

        $this->assertStringNotContainsString('script', $html);
        $this->assertStringNotContainsString('alert(', $html);
        $this->assertStringNotContainsString('href=', $html);
        $this->assertStringNotContainsString('iframe', $html);
        $this->assertStringContainsString('Bad', $html);
    }

    public function test_keeps_suneditor_formatting_but_rejects_unsafe_styles(): void
    {
        $html = (new LegalHtmlSanitizer)->clean('<p style="text-align: center; position: fixed"><span style="font-size: 18px; color: #123abc; background-image: url(javascript:bad)">Text</span></p>');

        $this->assertStringContainsString('text-align: center', $html);
        $this->assertStringContainsString('font-size: 18px', $html);
        $this->assertStringContainsString('color: #123abc', $html);
        $this->assertStringNotContainsString('position:', $html);
        $this->assertStringNotContainsString('url(', $html);
    }
}
