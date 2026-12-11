<?php

namespace Tests\Unit;

use App\Support\FanPostLanguages;
use Tests\TestCase;

class FanPostMemberCountryLanguageTest extends TestCase
{
    public function test_supported_member_countries_map_to_fan_post_languages(): void
    {
        foreach (['KR' => 'ko', 'US' => 'en', 'JP' => 'ja', 'TH' => 'th', 'VN' => 'vi',
            'ID' => 'id', 'BR' => 'pt-BR', 'CN' => 'zh-CN', 'TW' => 'zh-TW', 'ES' => 'es'] as $country => $language) {
            $this->assertSame($language, FanPostLanguages::forMemberCountry($country));
        }
        $this->assertNull(FanPostLanguages::forMemberCountry(null));
        $this->assertNull(FanPostLanguages::forMemberCountry('ZZ'));
    }
}
