<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;
use Tests\TestCase;

class RssFeedTest extends TestCase
{
    private function database(): void
    {
        config(['features.quizzes' => true]);
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('RSS fixtures require pdo_sqlite.');
        }

        $this->travelTo(Carbon::parse('2026-12-03 12:00:00', 'UTC'));
        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, nickname TEXT, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT 'active', deleted_at TEXT, updated_at TEXT)");
        DB::statement("CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT, type TEXT DEFAULT 'individual', name TEXT, english_name TEXT, content TEXT, status TEXT DEFAULT 'active', created_at TEXT, updated_at TEXT)");
        DB::statement('CREATE TABLE idol_localizations (idol_idx INTEGER, language_code TEXT, localized_name TEXT, description TEXT, agency TEXT, position TEXT, genre TEXT, leader TEXT)');
        DB::statement("CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY, fan_post_code TEXT, member_idx INTEGER DEFAULT 2, idol_idx INTEGER, title TEXT, content TEXT, language_code TEXT, status TEXT DEFAULT 'published', created_at TEXT, published_at TEXT, deleted_at TEXT, updated_at TEXT)");
        DB::statement('CREATE TABLE quizzes (idx INTEGER PRIMARY KEY, member_idx INTEGER, idol_idx INTEGER, title TEXT, created_at TEXT, deleted_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE admin_activity_logs (actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)');
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'RssAdmin0001', 'nickname' => 'Admin', 'member_level' => 10, 'status' => 'active'],
            ['idx' => 2, 'member_code' => 'RssAuthor002', 'nickname' => 'Author', 'member_level' => 1, 'status' => 'active'],
            ['idx' => 3, 'member_code' => 'RssAuthor003', 'nickname' => 'Suspended', 'member_level' => 1, 'status' => 'suspended'],
        ]);
    }

    public function test_it_returns_the_latest_fifty_indexable_entries_with_absolute_links_and_valid_utf8(): void
    {
        $previous = $_ENV['PREFIXED_PUBLIC_URLS'] ?? null;
        $_ENV['PREFIXED_PUBLIC_URLS'] = 'true';
        try {
            $this->refreshApplication();
        } finally {
            if ($previous === null) {
                unset($_ENV['PREFIXED_PUBLIC_URLS']);
            } else {
                $_ENV['PREFIXED_PUBLIC_URLS'] = $previous;
            }
        }
        $this->database();
        config(['app.url' => 'https://idolranking.com']);

        DB::table('idols')->insert([
            ['idx' => 10, 'slug' => 'new-idol', 'type' => 'individual', 'name' => '새 아이돌', 'content' => '원래 소개', 'status' => 'active', 'created_at' => '2026-12-03 11:30:00'],
            ['idx' => 11, 'slug' => 'new-group', 'type' => 'group', 'name' => '새 그룹', 'content' => '그룹의 원래 소개', 'status' => 'active', 'created_at' => '2026-12-03 11:20:00'],
            ['idx' => 12, 'slug' => 'inactive-idol', 'type' => 'individual', 'name' => 'Inactive idol', 'content' => '', 'status' => 'inactive', 'created_at' => '2026-12-03 11:59:00'],
        ]);
        DB::table('idol_localizations')->insert([
            'idol_idx' => 11, 'language_code' => 'ko', 'localized_name' => '새 그룹',
            'description' => '무대와 음악을 통해 팬들과 만나는 그룹입니다.',
        ]);
        DB::table('quizzes')->insert([
            ['idx' => 20, 'member_idx' => 2, 'idol_idx' => 10, 'title' => 'Quiz & answers', 'created_at' => '2026-12-03 11:40:00', 'deleted_at' => null],
            ['idx' => 21, 'member_idx' => 2, 'idol_idx' => null, 'title' => 'Deleted quiz', 'created_at' => '2026-12-03 11:50:00', 'deleted_at' => '2026-12-03 11:51:00'],
            ['idx' => 22, 'member_idx' => 3, 'idol_idx' => null, 'title' => 'Suspended quiz', 'created_at' => '2026-12-03 11:50:00', 'deleted_at' => null],
            ['idx' => 23, 'member_idx' => 2, 'idol_idx' => 12, 'title' => 'Quiz for inactive idol', 'created_at' => '2026-12-03 11:50:00', 'deleted_at' => null],
        ]);
        $this->createPost(1, [
            'title' => '공연 <Live> & 앙코르',
            'content' => "한국어 &amp; <b>앙코르</b>\x01",
            'language_code' => 'ko',
            'created_at' => '2026-12-01 10:00:00',
            'published_at' => '2026-12-03 11:50:00.000001',
        ]);
        $this->createPost(2, ['status' => 'queued']);
        $this->createPost(3, ['status' => 'hidden']);
        $this->createPost(4, ['deleted_at' => '2026-12-03 11:59:00']);
        $this->createPost(5, ['member_idx' => 3]);
        $this->createPost(6, ['idol_idx' => 12]);
        $this->createPost(7, ['published_at' => '2026-12-04 00:00:00']);
        for ($idx = 100; $idx < 155; $idx++) {
            $this->createPost($idx, ['created_at' => '2026-12-02 00:00:00']);
        }

        DB::enableQueryLog();
        $response = $this->withSession(['locale' => 'ja'])->get('/rss.xml')
            ->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');
        $this->assertCount(4, $this->recordedFeedQueries());
        $raw = $response->getContent();
        $rss = new SimpleXMLElement($raw);
        $items = iterator_to_array($rss->channel->item, false);
        $this->assertSame('2.0', (string) $rss['version']);
        $this->assertCount(50, $items);
        $this->assertSame('공연 <Live> & 앙코르', (string) $items[0]->title);
        $this->assertSame('한국어 & 앙코르', (string) $items[0]->description);
        $this->assertSame('ko', (string) $items[0]->attributes('xml', true)['lang']);
        $this->assertSame('Thu, 03 Dec 2026 11:50:00 +0000', (string) $items[0]->pubDate);
        $this->assertSame('https://idolranking.com/fan-post/RssPost00001', (string) $items[0]->link);
        $this->assertSame('https://idolranking.com/quizzes/20', (string) $items[1]->link);
        $this->assertSame('https://idolranking.com/en/idol/new-idol', (string) $items[2]->link);
        $this->assertSame('https://idolranking.com/group/new-group', (string) $items[3]->link);
        $this->assertSame('새 아이돌', (string) $items[2]->title);
        $this->assertSame('Quiz & answers', (string) $items[1]->description);
        $this->assertSame('urn:idolranking:fan-post:RssPost00001', (string) $items[0]->guid);
        $this->assertSame('false', (string) $items[0]->guid['isPermaLink']);
        $dates = array_map(fn (SimpleXMLElement $item) => strtotime((string) $item->pubDate), $items);
        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates);
        $this->assertSame(50, count(array_unique(array_map(fn ($item) => (string) $item->guid, $items))));
        foreach ([2, 3, 4, 5, 6, 7] as $excluded) {
            $this->assertStringNotContainsString(sprintf('RssPost%05d', $excluded), $raw);
        }
        $this->assertStringNotContainsString('inactive-idol', $raw);
        $this->assertStringNotContainsString('Deleted quiz', $raw);
        $this->assertStringNotContainsString('Suspended quiz', $raw);
        $this->assertStringNotContainsString('Quiz for inactive idol', $raw);
        $this->get('/privacy')->assertOk()
            ->assertSee('<link rel="alternate" type="application/rss+xml" title="IdolRanking RSS" href="https://idolranking.com/rss.xml">', false)
            ->assertSee('<link rel="canonical"', false);
    }

    public function test_the_feed_regenerates_on_the_first_request_after_thirty_minutes(): void
    {
        $this->database();
        $this->createPost(1);
        $first = $this->get('/rss.xml')->assertOk()->getContent();
        $this->createPost(2);
        $this->travel(29)->minutes();
        DB::enableQueryLog();
        $cached = $this->withSession(['locale' => 'th'])->get('/rss.xml')->assertOk()->getContent();
        $this->assertSame($first, $cached);
        $this->assertSame([], $this->recordedFeedQueries());
        $this->travel(1)->minute();
        $this->get('/rss.xml')->assertOk()->assertSee('RssPost00002')->assertSee('RssPost00001');
    }

    public function test_quiz_toggle_removes_feed_entries_and_restores_them_without_stale_cache(): void
    {
        $this->database();
        DB::table('quizzes')->insert(['idx' => 20, 'member_idx' => 2, 'title' => 'Toggle quiz', 'created_at' => '2026-12-03 11:00:00']);

        $this->get('/rss.xml')->assertOk()->assertSee('Toggle quiz');
        config(['features.quizzes' => false]);
        $this->get('/rss.xml')->assertOk()->assertDontSee('Toggle quiz')->assertDontSee('/quizzes/');
        config(['features.quizzes' => true]);
        $this->get('/rss.xml')->assertOk()->assertSee('Toggle quiz');
    }

    public function test_moderation_and_owner_deletion_invalidate_the_cached_feed(): void
    {
        $this->database();
        DB::table('idols')->insert(['idx' => 10, 'slug' => 'new-idol', 'name' => 'New idol', 'created_at' => '2026-12-03 10:00:00']);
        DB::table('quizzes')->insert(['idx' => 20, 'member_idx' => 2, 'title' => 'Owner quiz', 'created_at' => '2026-12-03 10:00:00']);
        $this->createPost(1);
        $this->createPost(2);
        $this->createPost(3, ['idol_idx' => 10]);
        $this->createPost(4);
        $this->get('/rss.xml')->assertOk()->assertSee('RssPost00001')->assertSee('RssPost00002')->assertSee('RssPost00003')
            ->assertSee('RssPost00004')->assertSee('Owner quiz')->assertSee('New idol');

        $this->withSession(['member_idx' => 2])->delete(route('fan-post.destroy', ['idx' => 1]))->assertRedirect();
        $this->get('/rss.xml')->assertOk()->assertDontSee('RssPost00001');
        $this->delete(route('quizzes.destroy', ['idx' => 20]))->assertRedirect();
        $this->get('/rss.xml')->assertOk()->assertDontSee('Owner quiz');

        $this->withSession(['member_idx' => 1])->patch(route('admin.fan-posts.visibility', ['idx' => 2]), [
            'status' => 'hidden', 'reason' => 'Hide from public listings',
        ])->assertRedirect();
        $this->get('/rss.xml')->assertOk()->assertDontSee('RssPost00002');
        $this->patch(route('admin.idols.visibility', ['idx' => 10]), ['status' => 'inactive', 'reason' => 'Withdraw profile'])->assertRedirect();
        $this->get('/rss.xml')->assertOk()->assertDontSee('New idol')->assertDontSee('RssPost00003');
        $this->patch(route('admin.members.status', ['idx' => 2]), ['status' => 'suspended', 'reason' => 'Suspend author'])->assertRedirect();
        $this->get('/rss.xml')->assertOk()->assertDontSee('RssPost00004');
    }

    private function createPost(int $idx, array $fields = []): void
    {
        DB::table('fan_posts')->insert($fields + [
            'idx' => $idx,
            'fan_post_code' => sprintf('RssPost%05d', $idx),
            'title' => 'Fan Post '.$idx,
            'created_at' => '2026-12-03 11:55:00',
        ]);
    }

    private function recordedFeedQueries(): array
    {
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        DB::flushQueryLog();

        return array_values(array_filter($queries, fn (string $query): bool => (bool) preg_match(
            '/\bfrom "(fan_posts|idols|idol_localizations|quizzes)"/i', $query,
        )));
    }
}
