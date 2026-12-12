<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['features.quizzes' => true, 'locales.prefixed_public_urls' => true]);

        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, member_level INTEGER DEFAULT 1, status TEXT DEFAULT 'active', deleted_at TEXT)");
        DB::statement("CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT, type TEXT, name TEXT, english_name TEXT, content TEXT, status TEXT DEFAULT 'active')");
        DB::statement('CREATE TABLE idol_localizations (idol_idx INTEGER, language_code TEXT, localized_name TEXT, description TEXT, agency TEXT, position TEXT, genre TEXT, leader TEXT)');
        DB::statement('CREATE TABLE fan_gardens (idx INTEGER PRIMARY KEY, member_idx INTEGER)');
        DB::statement('CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY, fan_post_code TEXT, member_idx INTEGER, idol_idx INTEGER, status TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE quizzes (idx INTEGER PRIMARY KEY, member_idx INTEGER, idol_idx INTEGER, deleted_at TEXT)');
    }

    private function urls(): array
    {
        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->streamedContent());
        $this->assertNotFalse($xml);

        return array_map('strval', $xml->xpath('//*[local-name()="loc"]'));
    }

    public function test_withdrawn_member_content_remains_indexed_but_profile_and_garden_do_not(): void
    {
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'oldMember001',
            'member_level' => 0, 'status' => 'inactive', 'deleted_at' => now()]);
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        DB::table('fan_posts')->insert(['idx' => 1, 'fan_post_code' => 'AbCdEfGhIjKl',
            'member_idx' => 1, 'status' => 'published']);
        DB::table('quizzes')->insert(['idx' => 1, 'member_idx' => 1]);

        $urls = $this->urls();
        $this->assertContains(\App\Support\PublicUrl::fanPost((object) ['fan_post_code' => 'AbCdEfGhIjKl']), $urls);
        $this->assertContains(route('quizzes.show', 1), $urls);
        $this->assertNotContains(route('fan-garden.show', ['member_code' => 'oldMember001']), $urls);
        $this->assertNotContains(route('member.fan-posts', ['member_code' => 'oldMember001']), $urls);
    }

    public function test_quiz_urls_follow_feature_and_public_content_eligibility(): void
    {
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'active', 'member_level' => 1, 'status' => 'active'],
            ['idx' => 2, 'member_code' => 'inactive', 'member_level' => 1, 'status' => 'suspended'],
        ]);
        DB::table('idols')->insert([
            ['idx' => 1, 'slug' => 'active-idol', 'type' => 'individual', 'status' => 'active'],
            ['idx' => 2, 'slug' => 'inactive-idol', 'type' => 'individual', 'status' => 'inactive'],
        ]);
        DB::table('quizzes')->insert([
            ['idx' => 1, 'member_idx' => 1, 'idol_idx' => 1, 'deleted_at' => null],
            ['idx' => 2, 'member_idx' => 1, 'idol_idx' => null, 'deleted_at' => null],
            ['idx' => 3, 'member_idx' => 1, 'idol_idx' => 1, 'deleted_at' => '2026-01-01'],
            ['idx' => 4, 'member_idx' => 2, 'idol_idx' => 1, 'deleted_at' => null],
            ['idx' => 5, 'member_idx' => 1, 'idol_idx' => 2, 'deleted_at' => null],
        ]);

        $urls = $this->urls();
        $this->assertContains(route('quizzes.index'), $urls);
        $this->assertContains(route('quizzes.show', 1), $urls);
        $this->assertContains(route('quizzes.show', 2), $urls);
        foreach ([3, 4, 5] as $idx) $this->assertNotContains(route('quizzes.show', $idx), $urls);
        $this->assertCount(count(array_unique($urls)), $urls);
        $this->assertNotContains(route('quizzes.create'), $urls);
        $this->assertNotContains(route('quizzes.edit', 1), $urls);
        $this->assertNotContains(route('fan-garden.index'), $urls);

        DB::table('quizzes')->insert(['idx' => 6, 'member_idx' => 1]);
        $this->assertContains(route('quizzes.show', 6), $this->urls());

        config(['features.quizzes' => false]);
        $disabled = $this->urls();
        $this->assertNotContains(route('quizzes.index'), $disabled);
        $this->assertNotContains(route('quizzes.show', 1), $disabled);
    }

    public function test_canonical_ranking_variants_and_xml_validity(): void
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->streamedContent();
        $urls = $this->urls();
        foreach (['ranking.idol', 'ranking.group'] as $name) {
            foreach (['boy', 'girl'] as $gender) {
                foreach (array_keys(config('locales.public')) as $locale) {
                    $url = \App\Support\PublicNavigation::url($name, ['gender' => $gender], $locale);
                    $this->assertContains($url, $urls);
                }
            }
        }
        $this->assertContains(route('get-hearts'), $urls);
        $this->assertStringContainsString('?gender=boy</loc>', $xml);
        $this->assertCount(count(array_unique($urls)), $urls);
        $this->assertCount(75, $urls); // 7 fixed, 1 quiz listing, 27 localized bases, 40 ranking variants.
    }
}
