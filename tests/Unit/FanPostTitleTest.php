<?php

namespace Tests\Unit;

use App\Support\FanPostTitle;
use Tests\TestCase;

class FanPostTitleTest extends TestCase
{
    public function test_display_content_preserves_title_only_body_only_and_distinct_parts(): void
    {
        $this->assertSame('Original title', FanPostTitle::displayContent('Original title', null));
        $this->assertSame('Original body', FanPostTitle::displayContent(null, 'Original body'));
        $this->assertSame("Original title\n\nOriginal body", FanPostTitle::displayContent('Original title', 'Original body'));
        $this->assertSame('Original title. More detail', FanPostTitle::displayContent('Original title', 'Original title. More detail'));
        $this->assertSame("First line\nSecond line", FanPostTitle::displayContent('First line', "First line\nSecond line"));
        $this->assertSame('A caption with more words', FanPostTitle::displayContent('A caption', 'A caption with more words'));
    }

    public function test_plain_excerpt_source_title_and_localized_fallback(): void
    {
        $this->assertSame('A & B were on stage', FanPostTitle::make("<p>A &amp; B\n were on stage</p>", 'Group'));
        $this->assertSame('Original video title', FanPostTitle::make('Description', 'Group', 'Original video title'));
        $this->assertSame('Group Fan Post', FanPostTitle::make(null, 'Group'));
        $this->assertSame('Fan Post', FanPostTitle::make(null));

        app()->setLocale('ko');
        $this->assertSame('그룹 팬 포스트', FanPostTitle::make('', '그룹'));
        $this->assertSame('팬 포스트', FanPostTitle::make(null));
    }

    public function test_seo_adds_target_and_brand_only_once(): void
    {
        $this->assertSame('Group · Concert update | IDOL RANKING', FanPostTitle::seoTitle('Concert update', 'Group'));
        $this->assertSame('Group concert | IDOL RANKING', FanPostTitle::seoTitle('Group concert', 'Group'));
        $this->assertSame('Group concert | IDOL RANKING', FanPostTitle::seoTitle('Group concert | IDOL RANKING', 'Group'));
        $this->assertSame('Group · Concert photos', FanPostTitle::seoDescription('Concert photos', 'Post', 'Group'));
    }
}
