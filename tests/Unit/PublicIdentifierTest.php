<?php

namespace Tests\Unit;

use App\Support\MemberCodeGenerator;
use App\Support\PublicIdentifier;
use PHPUnit\Framework\TestCase;

class PublicIdentifierTest extends TestCase
{
    public function test_canonical_english_names_become_safe_slugs(): void
    {
        self::assertSame('jung-kook', PublicIdentifier::slugBase('Jung--Kook!!', 'individual'));
        self::assertSame('cha-eun-woo', PublicIdentifier::slugBase('Cha Eun Woo', 'individual'));
        self::assertSame('blackpink', PublicIdentifier::slugBase('BLACKPINK', 'group'));
        self::assertSame('idol-123', PublicIdentifier::slugBase('123', 'individual'));
        self::assertSame('group', PublicIdentifier::slugBase('!!!', 'group'));
    }

    public function test_shared_member_code_generator_produces_base62_codes(): void
    {
        $codes = array_map(fn () => (new MemberCodeGenerator())->generate(), range(1, 100));
        self::assertCount(100, array_unique($codes));
        foreach ($codes as $code) self::assertMatchesRegularExpression('/^[A-Za-z0-9]{12}$/', $code);
    }
}
