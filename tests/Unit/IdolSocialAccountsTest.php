<?php

namespace Tests\Unit;

use App\Support\IdolSocialAccounts;
use PHPUnit\Framework\TestCase;

final class IdolSocialAccountsTest extends TestCase
{
    public function test_preference_uses_country_then_official_label_then_saved_order(): void
    {
        $jp = 'https://www.youtube.com/@demoJP';
        $common = 'https://www.youtube.com/@demoGlobal';
        $kr = 'https://www.youtube.com/@demoKR';
        $krOfficial = 'https://www.youtube.com/@demoOfficial';
        $krLater = 'https://www.youtube.com/@demoLater';
        $metadata = json_encode([
            'youtube:@demojp' => ['country_code' => 'JP', 'description' => '공식'],
            'youtube:@demokr' => ['country_code' => 'KR', 'description' => '멤버'],
            'youtube:@demoofficial' => ['country_code' => 'KR', 'description' => '공식 계정'],
            'youtube:@demolater' => ['country_code' => 'KR', 'description' => '공식'],
        ]);

        self::assertSame($krOfficial, IdolSocialAccounts::preferred(json_encode([$jp, $common, $kr, $krOfficial, $krLater]), null, $metadata, 'youtube'));
        self::assertSame($common, IdolSocialAccounts::preferred(json_encode([$jp, $common]), null, $metadata, 'youtube'));
        self::assertSame($jp, IdolSocialAccounts::preferred(json_encode([$jp]), null, $metadata, 'youtube'));
        self::assertSame($common, IdolSocialAccounts::preferred(null, $common, null, 'youtube'));
        self::assertNull(IdolSocialAccounts::preferred(json_encode([$jp]), null, $metadata, 'instagram'));
    }

    public function test_account_identity_rejects_content_links_and_equates_x_and_twitter(): void
    {
        self::assertSame(IdolSocialAccounts::key('https://twitter.com/DEMO/?s=20'), IdolSocialAccounts::key('https://x.com/demo'));
        foreach (['https://x.com/demo/status/123', 'https://www.instagram.com/p/test/', 'https://youtu.be/abcdefghijk',
            'https://www.youtube.com/watch?v=abcdefghijk', 'https://www.instagram.com.evil.test/demo'] as $url) {
            self::assertNull(IdolSocialAccounts::key($url));
        }
    }
}
