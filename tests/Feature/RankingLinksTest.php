<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RankingLinksTest extends TestCase
{
    private function database(): void
    {
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('The isolated public-data tests require pdo_sqlite.');
        }

        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, email TEXT, nickname TEXT, profile_image_path TEXT, country_code TEXT, heart_balance INTEGER DEFAULT 0, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT 'active', deleted_at TEXT)");
        DB::statement('CREATE TABLE fan_gardens (idx INTEGER PRIMARY KEY, member_idx INTEGER)');
        DB::statement('CREATE TABLE quizzes (idx INTEGER PRIMARY KEY, member_idx INTEGER, idol_idx INTEGER, deleted_at TEXT)');
        DB::statement("CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT ('test-' || lower(hex(randomblob(8)))), type TEXT, gender TEXT, name TEXT, english_name TEXT, agency TEXT, birth_date TEXT, height_cm REAL, weight_kg REAL, blood_type TEXT, position TEXT, sns TEXT, image_path TEXT, content TEXT, status TEXT DEFAULT 'active', view_count INTEGER DEFAULT 0)");
        DB::statement("CREATE TABLE idol_debuts (idx INTEGER PRIMARY KEY AUTOINCREMENT, idol_idx INTEGER NOT NULL, country_code TEXT NOT NULL, debut_date TEXT NOT NULL, created_at TEXT, updated_at TEXT, UNIQUE(idol_idx, country_code))");
        DB::statement("CREATE TABLE idol_localizations (idx INTEGER PRIMARY KEY AUTOINCREMENT, idol_idx INTEGER NOT NULL, language_code TEXT NOT NULL, localized_name TEXT, description TEXT, agency TEXT, position TEXT, genre TEXT, leader TEXT, created_at TEXT, updated_at TEXT, UNIQUE(idol_idx, language_code))");
        DB::statement("CREATE TABLE idol_name_aliases (idx INTEGER PRIMARY KEY AUTOINCREMENT, idol_idx INTEGER NOT NULL, language_code TEXT NOT NULL, alias_name TEXT NOT NULL, created_at TEXT, updated_at TEXT)");
        DB::statement('CREATE TABLE idol_group_members (individual_idx INTEGER, group_idx INTEGER, PRIMARY KEY (individual_idx, group_idx))');
        DB::statement('CREATE TABLE idol_votes (idx INTEGER PRIMARY KEY, member_idx INTEGER, idol_idx INTEGER, heart_amount INTEGER, country_code_at_vote TEXT, request_key TEXT, created_at TEXT)');
        DB::statement("CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY, fan_post_code TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT ('Fp' || hex(randomblob(5))), idol_idx INTEGER, member_idx INTEGER, title TEXT, media_type TEXT, language_code TEXT, image_path TEXT, is_cover_excluded INTEGER NOT NULL DEFAULT 0, youtube_video_id TEXT, content TEXT, view_count INTEGER DEFAULT 0, status TEXT, queued_at TEXT, published_at TEXT, deleted_at TEXT, created_at TEXT)");
        DB::statement('CREATE TABLE fan_post_likes (fan_post_idx INTEGER, member_idx INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE fan_post_comments (idx INTEGER PRIMARY KEY, fan_post_idx INTEGER, member_idx INTEGER, content TEXT, language_code TEXT, status TEXT, deleted_at TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE fan_post_tags (idx INTEGER PRIMARY KEY, fan_post_idx INTEGER, tag TEXT)');
    }

    public function test_all_ranking_categories_share_one_featured_image_and_keep_voting_and_top_voters(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('idols')->insert([
            ['idx' => 31, 'type' => 'individual', 'gender' => 'male', 'name' => 'Second Boy', 'status' => 'active'],
            ['idx' => 32, 'type' => 'individual', 'gender' => 'female', 'name' => 'Second Girl', 'status' => 'active'],
            ['idx' => 33, 'type' => 'group', 'gender' => 'male', 'name' => 'Second Boy Group', 'status' => 'active'],
            ['idx' => 34, 'type' => 'group', 'gender' => 'female', 'name' => 'Second Girl Group', 'status' => 'active'],
        ]);
        foreach (array_keys(config('locales.public')) as $locale) {
            foreach (['idol', 'group'] as $type) {
                foreach (['boy', 'girl'] as $gender) {
                    $response = $this->withSession(['locale' => $locale])
                        ->get('/ranking/'.$type.'?gender='.$gender)->assertOk();
                    $document = new DOMDocument();
                    @$document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
                    $xpath = new DOMXPath($document);
                    $this->assertSame(1, $xpath->query('//a[contains(@class, "ranking-featured-portrait")]/img')->length);
                    $this->assertSame(1, $xpath->query('//section[contains(@class, "ranking-featured")]//button[@data-heart-vote-open]')->length);
                    $this->assertSame(1, $xpath->query('//aside[contains(@class, "ranking-top-voters")]')->length);
                    $this->assertSame(1, $xpath->query('//ol[contains(@class, "idol-ranking-grid")]//span[contains(@class, "idol-ranking-gap-wrap")]')->length);
                    $gapLabels = $xpath->query('//ol[contains(@class, "idol-ranking-grid")]//span[contains(@class, "idol-ranking-gap-label")]');
                    $this->assertSame(1, $gapLabels->length);
                    $this->assertSame(__('ui.ranking_gap_to', ['rank' => 1], $locale), $gapLabels->item(0)->textContent);
                    $response->assertDontSee('ranking_featured.');
                }
            }
        }
    }

    public function test_home_ranking_panels_show_adjacent_heart_gaps_in_every_locale(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'nickname' => 'voter', 'member_level' => 1, 'status' => 'active']);
        $categories = ['boy' => ['individual', 'male'], 'boy-group' => ['group', 'male'],
            'girl' => ['individual', 'female'], 'girl-group' => ['group', 'female']];
        $totals = [100, 78, 50, 49, 42];
        $idx = 0;
        foreach ($categories as [$type, $gender]) {
            foreach ($totals as $hearts) {
                $idx++;
                DB::table('idols')->insert(['idx' => $idx, 'type' => $type, 'gender' => $gender,
                    'name' => 'Ranked '.$idx, 'status' => 'active']);
                DB::table('idol_votes')->insert(['idx' => $idx, 'idol_idx' => $idx, 'member_idx' => 1,
                    'heart_amount' => $hearts, 'created_at' => now()]);
            }
        }

        foreach (array_keys(config('locales.public')) as $locale) {
            $this->withSession(['locale' => $locale]);
            $xpath = $this->page('/');
            foreach (array_keys($categories) as $category) {
                $rows = $xpath->query('//section[@id="ranking-'.$category.'"]//li[contains(@class,"ranking-entry")]');
                $this->assertCount(5, $rows);
                $this->assertSame(0, $xpath->query('.//*[@data-ranking-gap-amount]', $rows->item(0))->length);
                foreach ([22, 28, 1, 7] as $index => $gap) {
                    $row = $rows->item($index + 1);
                    $this->assertSame(__('ui.ranking_gap_to', ['rank' => $index + 1], $locale),
                        $xpath->evaluate('string(.//span[contains(@class,"idol-ranking-gap-label")])', $row));
                    $this->assertSame('+'.$gap,
                        $xpath->evaluate('string(.//strong[@data-ranking-gap-amount])', $row));
                    $this->assertSame(1, $xpath->query('.//span[contains(@class,"idol-ranking-gap")]//use[@href="#icon-heart"]', $row)->length);
                }
            }
        }
    }

    public function test_scheduled_auto_votes_count_in_current_and_historical_public_rankings(): void
    {
        $this->travelTo(Carbon::parse('2026-12-06 04:00:00', 'UTC'), function (): void {
            $this->database();
            $this->addRealRecords();
            DB::table('idol_votes')->insert([
                ['idx' => 10, 'member_idx' => 3, 'idol_idx' => 11, 'heart_amount' => 50,
                    'request_key' => 'auto-dummy-vote-100', 'country_code_at_vote' => 'US', 'created_at' => '2026-11-30 14:59:59'],
                ['idx' => 11, 'member_idx' => 3, 'idol_idx' => 11, 'heart_amount' => 50000,
                    'request_key' => 'auto-dummy-vote-101', 'country_code_at_vote' => 'US', 'created_at' => '2026-11-30 15:00:00'],
                ['idx' => 12, 'member_idx' => 3, 'idol_idx' => 13, 'heart_amount' => 200,
                    'request_key' => 'auto-dummy-vote-102', 'country_code_at_vote' => 'US', 'created_at' => '2026-11-30 15:00:00'],
            ]);

            $this->get('/')->assertOk()->assertViewHas('publicRankings',
                fn ($panels) => $panels['boy'][0]['hearts'] === 59180 && $panels['boy-group'][0]['hearts'] === 200);
            $this->get('/ranking/idol?gender=boy&month=2026-12')->assertOk()
                ->assertViewHas('featured', fn ($idol) => $idol['hearts'] === 59180)
                ->assertViewHas('topVoters', fn ($voters) => $voters[0]['hearts'] === 59000)
                ->assertViewHas('featuredCountries', fn ($countries) => $countries[0]['code'] === 'US');
            $this->get('/ranking/idol?gender=boy&month=2026-11')->assertOk()
                ->assertViewHas('featured', fn ($idol) => $idol['hearts'] === 50)
                ->assertViewHas('topVoters', fn ($voters) => $voters[0]['hearts'] === 50)
                ->assertViewHas('featuredCountries', fn ($countries) => $countries[0]['percentage'] === 100.0);
            $this->get('/ranking/group?gender=boy')->assertOk()
                ->assertViewHas('featured', fn ($group) => $group['hearts'] === 200);
            $this->get('/search?q=Actual+Idol')->assertOk()
                ->assertViewHas('idols', fn ($idols) => $idols[0]['hearts'] === 59180);
        });
    }

    public function test_ranking_pages_batch_twenty_entries_and_keep_the_order_when_votes_change(): void
    {
        $this->enablePrefixedPublicUrls();
        $this->database();
        $this->travelTo(Carbon::parse('2026-12-15 00:00:00', 'UTC'));
        $this->withSession(['locale' => 'ja']);
        DB::table('members')->insert(['idx' => 1, 'nickname' => 'voter']);

        foreach (['idol' => 'individual', 'group' => 'group'] as $routeType => $type) {
            $baseId = $type === 'individual' ? 100 : 200;
            $category = '/ja/ranking/'.$routeType.'?gender=boy&month=2026-12';
            DB::table('idols')->insert(array_map(
                fn ($idx) => ['idx' => $idx, 'slug' => 'ranked-'.$idx, 'type' => $type, 'name' => 'Ranked '.$idx, 'gender' => 'male'],
                range($baseId, $baseId + 44),
            ));
            DB::table('idols')->insert([
                'idx' => $baseId + 45, 'slug' => 'filtered-'.$baseId, 'type' => $type, 'name' => 'Filtered entry', 'gender' => 'female',
            ]);
            DB::table('idol_votes')->insert([
                ['member_idx' => 1, 'idol_idx' => $baseId, 'heart_amount' => 100, 'created_at' => '2026-12-10 00:00:00'],
                ['member_idx' => 1, 'idol_idx' => $baseId + 1, 'heart_amount' => 90, 'created_at' => '2026-12-11 00:00:00'],
                ['member_idx' => 1, 'idol_idx' => $baseId + 2, 'heart_amount' => 90, 'created_at' => '2026-12-12 00:00:00'],
                ['member_idx' => 1, 'idol_idx' => $baseId + 45, 'heart_amount' => 1000, 'created_at' => '2026-12-13 00:00:00'],
                ['member_idx' => 1, 'idol_idx' => $baseId + 3, 'heart_amount' => 1000, 'created_at' => '2026-11-13 00:00:00'],
            ]);
            $ordered = array_column(app(\App\Support\PublicRanking::class)->ranking($type, 'male', Carbon::parse('2026-12-01', 'Asia/Seoul')), 'idx');
            $this->assertSame([$baseId, $baseId + 1, $baseId + 2], array_slice($ordered, 0, 3));

            $first = $this->get($category)->assertOk()
                ->assertViewHas('idols', fn ($rows) => array_column($rows, 'idx') === array_slice($ordered, 0, 20))
                ->assertViewHas('firstRank', 2)
                ->assertViewHas('featured', fn ($row) => $row['idx'] === $baseId)
                ->assertSee('class="home-fan-post-spinner"', false)
                ->assertSee('class="number-pagination"', false)
                ->assertSee('data-next-url="', false);

            $fallback = $this->get($category.'&page=2')->assertOk()
                ->assertViewHas('firstRank', 21)
                ->assertViewHas('featured', null)
                ->assertViewHas('idols', fn ($rows) => array_column($rows, 'idx') === array_slice($ordered, 20, 20))
                ->assertViewHas('structuredData', fn ($data) => $data['itemListElement'][0]['position'] === 21)
                ->assertSee('rel="first"', false);
            $this->assertStringContainsString('page=2', $fallback->viewData('seo')['url']);
            $this->assertStringNotContainsString('ranking_snapshot', $fallback->viewData('seo')['url']);

            $secondUrl = $first->viewData('nextBatchUrl');
            $this->assertStringContainsString('/ja/ranking/'.$routeType.'?', $secondUrl);
            $this->assertStringContainsString('gender=boy&month=2026-12&page=2', $secondUrl);
            $this->travel(1)->day();
            DB::table('idol_votes')->insert([
                'member_idx' => 1, 'idol_idx' => $ordered[40], 'heart_amount' => 500, 'created_at' => now(),
            ]);
            $second = $this->getJson($secondUrl)->assertOk();
            $this->assertSame(array_slice($ordered, 20, 20), $this->rankingRowIds($second->json('html')));
            $this->assertStringContainsString('data-vote-month="2026-12"', $second->json('html'));
            $this->assertStringContainsString('class="idol-ranking-progress"', $second->json('html'));

            $last = $this->getJson($second->json('nextUrl'))->assertOk()->assertJsonPath('nextUrl', null);
            $this->assertSame(array_slice($ordered, 40), $this->rankingRowIds($last->json('html')));
            $this->getJson($category.'&page=4')->assertOk()->assertJsonPath('nextUrl', null);
        }
    }

    private function rankingRowIds(string $html): array
    {
        preg_match_all('/data-ranking-id="(\d+)"/', $html, $matches);

        return array_map('intval', $matches[1]);
    }

    public function test_ranking_gap_uses_adjacent_hearts_across_page_boundaries(): void
    {
        $this->database();
        $this->travelTo(Carbon::parse('2026-12-15 00:00:00', 'UTC'));
        DB::table('members')->insert(['idx' => 1, 'nickname' => 'voter', 'member_level' => 1, 'status' => 'active']);
        for ($rank = 1; $rank <= 21; $rank++) {
            DB::table('idols')->insert([
                'idx' => $rank, 'type' => 'individual', 'gender' => 'male',
                'name' => 'Idol '.$rank, 'status' => 'active',
            ]);
            DB::table('idol_votes')->insert([
                'idx' => $rank, 'member_idx' => 1, 'idol_idx' => $rank,
                'heart_amount' => $rank === 1 ? 5000 : 2100 - $rank * 100,
                'created_at' => now(),
            ]);
        }

        $first = $this->withSession(['locale' => 'en'])->get('/ranking/idol?gender=boy')->assertOk();
        $first->assertSee('Gap to #1')->assertSee('data-ranking-gap-amount>+3,100</strong>', false)
            ->assertDontSee('Gap to #0');
        $pageTwo = $this->get('/ranking/idol?gender=boy&page=2')->assertOk();
        $pageTwo->assertSee('Gap to #20')->assertSee('data-ranking-gap-amount>+100</strong>', false);
        $this->assertSame(100, $pageTwo->viewData('rankedRows')[0]['previous_hearts'] - $pageTwo->viewData('rankedRows')[0]['hearts']);

        foreach (array_keys(config('locales.public')) as $locale) {
            $this->assertNotSame('ui.ranking_gap_to', __('ui.ranking_gap_to', ['rank' => 1], $locale));
        }
    }

    public function test_public_fan_post_cards_use_localized_image_alts_and_name_text_only_links(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('fan_posts')->where('idx', 21)->update([
            'title' => 'Concert encore',
            'image_path' => 'https://example.test/encore.webp',
        ]);
        DB::table('fan_posts')->insert([
            'idx' => 22, 'idol_idx' => 11, 'member_idx' => 1, 'title' => 'Concert notes',
            'media_type' => 'text', 'content' => 'A text-only post.', 'status' => 'published', 'created_at' => now(),
        ]);

        foreach (array_keys(config('locales.public')) as $locale) {
            $this->withSession(['locale' => $locale]);
            $listing = $this->page('/fan-posts');
            $this->assertSame(
                __('ui.fan_post_image_alt', ['title' => 'Concert encore'], $locale),
                $listing->evaluate('string(//a[@aria-label="Concert encore"]/img/@alt)'),
            );
            $this->assertSame(1, $listing->query('//a[@aria-label="Concert notes" and not(img)]')->length);
            $this->assertSame(
                \App\Support\Countries::localizedName('KR', $locale),
                $listing->evaluate('string(//img[@class="country-flag"]/@alt)'),
            );
        }
    }

    public function test_featured_support_uses_monthly_heart_snapshots_and_all_votes_as_denominator(): void
    {
        $this->database();
        $this->addRealRecords();
        $this->travelTo(Carbon::parse('2026-12-15 00:00:00', 'UTC'));
        $month = Carbon::parse('2026-12-01', \App\Support\BusinessTime::ZONE);
        DB::table('idol_votes')->delete();
        foreach ([
            [1, 'KR', 450, '2026-11-30 15:00:00'],
            [2, 'JP', 300, '2026-12-10 00:00:00'],
            [3, 'US', 200, '2026-12-10 00:00:00'],
            [4, null, 50, '2026-12-10 00:00:00'],
            [5, 'US', 9999, '2026-11-30 14:59:59'],
            [6, 'US', 9999, '2026-12-31 15:00:00'],
        ] as [$idx, $country, $hearts, $created]) {
            DB::table('idol_votes')->insert([
                'idx' => $idx, 'member_idx' => 1, 'idol_idx' => 11, 'heart_amount' => $hearts,
                'country_code_at_vote' => $country, 'created_at' => $created,
            ]);
        }
        $countries = app(\App\Support\PublicRanking::class)->supportingCountries(11, $month, 1000);
        $this->assertSame(['KR', 'JP', 'US'], array_column($countries, 'code'));
        $this->assertSame([45.0, 30.0, 20.0], array_column($countries, 'percentage'));
        $this->assertSame([], app(\App\Support\PublicRanking::class)->supportingCountries(11, $month, 0));
        DB::table('idols')->insert([
            'idx' => 15, 'type' => 'individual', 'gender' => 'male', 'name' => 'Second idol',
            'english_name' => 'Second idol', 'status' => 'active',
        ]);
        DB::table('idol_votes')->insert([
            'idx' => 7, 'member_idx' => 1, 'idol_idx' => 15, 'heart_amount' => 300,
            'country_code_at_vote' => 'KR', 'created_at' => '2026-12-10 00:00:00',
        ]);
        $this->get('/ranking/idol?gender=boy')->assertOk()
            ->assertViewHas('featuredLead', 700)
            ->assertViewHas('featuredCountries', fn ($rows) => array_column($rows, 'percentage') === [45.0, 30.0, 20.0]);

        $ranking = $this->page('/ranking/idol?gender=boy');
        $secondCard = '//ol[@class="idol-ranking-grid"]/li[1]';
        $this->assertSame('0.3', $ranking->evaluate('string('.$secondCard.'//progress/@value)'));
        $this->assertSame(1, $ranking->query($secondCard.'//div[@class="idol-ranking-position"]/img[contains(@src,"rank2-glow.png")]')->length);

        $home = $this->withSession(['locale' => 'en'])->page('/');
        $this->assertSame(4, $home->query('//li[contains(@class,"ranking-entry--single-leader")]')->length);
        $leader = '//section[@id="ranking-boy"]//li[contains(@class,"ranking-entry--first")]';
        $this->assertSame('December NO.1', $home->evaluate('normalize-space('.$leader.'//p[@class="ranking-leader-month"])'));
        $this->assertSame('1,000', $home->evaluate('normalize-space('.$leader.'//*[@data-vote-total-display])'));
        $this->assertStringNotContainsString('+700', $home->evaluate('normalize-space('.$leader.')'));
        $this->assertSame(1, $home->query($leader.'//a[contains(@class,"top-post-images")]/img[not(contains(@class,"idol-ranking-badge"))]')->length);
    }

    private function addRealRecords(): void
    {
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'MemberCode01', 'nickname' => 'real_voter', 'country_code' => 'KR', 'member_level' => 1, 'is_dummy' => 0, 'status' => 'active'],
            ['idx' => 2, 'member_code' => 'MemberCode02', 'nickname' => 'second_voter', 'country_code' => 'JP', 'member_level' => 1, 'is_dummy' => 0, 'status' => 'active'],
            ['idx' => 3, 'member_code' => 'DummyCode003', 'nickname' => 'dummy_voter', 'country_code' => 'US', 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
        ]);
        DB::table('idols')->insert([
            ['idx' => 11, 'type' => 'individual', 'gender' => 'male', 'name' => 'Actual Idol', 'english_name' => 'Canonical English', 'image_path' => 'idols/actual.jpg', 'content' => 'Legacy description', 'status' => 'active'],
            ['idx' => 12, 'type' => 'individual', 'gender' => 'female', 'name' => 'Actual Girl', 'english_name' => null, 'content' => null, 'image_path' => null, 'status' => 'active'],
            ['idx' => 13, 'type' => 'group', 'gender' => 'male', 'name' => 'Actual Boy Group', 'english_name' => null, 'content' => null, 'image_path' => null, 'status' => 'active'],
            ['idx' => 14, 'type' => 'group', 'gender' => 'female', 'name' => 'Actual Girl Group', 'english_name' => null, 'content' => null, 'image_path' => null, 'status' => 'active'],
        ]);
        DB::table('idol_votes')->insert([
            ['idx' => 1, 'member_idx' => 1, 'idol_idx' => 11, 'heart_amount' => 100, 'created_at' => now()],
            ['idx' => 2, 'member_idx' => 2, 'idol_idx' => 11, 'heart_amount' => 80, 'created_at' => now()],
            ['idx' => 3, 'member_idx' => 3, 'idol_idx' => 11, 'heart_amount' => 9000, 'created_at' => now()],
        ]);
        DB::table('fan_posts')->insert([
            ['idx' => 21, 'idol_idx' => 11, 'member_idx' => 1, 'title' => 'Actual media post', 'media_type' => 'image', 'image_path' => 'fan-posts/actual.jpg', 'content' => 'Actual database post', 'view_count' => 20, 'status' => 'published', 'created_at' => now()],
        ]);
    }

    private function page(string $url): DOMXPath
    {
        $response = $this->get($url)->assertOk();
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($response->getContent());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return new DOMXPath($document);
    }

    public function test_empty_public_datasets_render_empty_states_and_fixture_ids_404(): void
    {
        $this->database();

        $this->get('/')->assertOk()
            ->assertSee('No active records are available for this ranking yet.')
            ->assertSee('No fan posts yet.')
            ->assertDontSee('Jungkook')->assertDontSee('golden_army');
        $this->get('/ranking/idol')->assertOk()
            ->assertSee('No active idols are available for this ranking yet.')
            ->assertDontSee('Jungkook')->assertDontSee('golden_army');
        $this->get('/idol/1')->assertRedirect(route('home'));
        $this->get('/fan-post/1')->assertRedirect(route('home'));
        $this->get('/member/demoMemberA1/fan-posts')->assertRedirect(route('home'));
    }

    public function test_public_url_language_persists_in_functional_navigation_and_preserves_endpoints(): void
    {
        $this->enablePrefixedPublicUrls();
        config(['features.quizzes' => true]);
        $this->database();
        $this->addRealRecords();
        foreach (range(100, 135) as $idx) {
            DB::table('fan_posts')->insert([
                'idx' => $idx, 'idol_idx' => 11, 'member_idx' => 1, 'title' => 'Post '.$idx,
                'status' => 'published', 'created_at' => now(),
            ]);
        }

        DB::statement('CREATE TABLE quizzes (idx INTEGER PRIMARY KEY, title TEXT, member_idx INTEGER, question_count INTEGER, created_at TEXT, idol_idx INTEGER, cover_image_path TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE quiz_likes (quiz_idx INTEGER)');
        DB::statement('CREATE TABLE quiz_attempts (idx INTEGER PRIMARY KEY, quiz_idx INTEGER, member_idx INTEGER, status TEXT, is_test_only INTEGER, completed_at TEXT)');
        DB::statement('CREATE TABLE heart_reward_settings (action_code TEXT, is_enabled INTEGER, min_heart_amount INTEGER, max_heart_amount INTEGER, heart_amount INTEGER, daily_limit INTEGER)');
        DB::statement('CREATE TABLE daily_check_ins (idx INTEGER PRIMARY KEY, member_idx INTEGER, check_in_date TEXT, content TEXT, language_code TEXT, awarded_hearts INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE partner_banners (idx INTEGER PRIMARY KEY, title TEXT, image_path TEXT, target_url TEXT, heart_reward INTEGER, reward_enabled INTEGER, is_active INTEGER, starts_at TEXT, ends_at TEXT, display_order INTEGER)');
        $this->createMemberFanGardenTables();
        DB::statement('CREATE TABLE fan_garden_flowers (idx INTEGER PRIMARY KEY, garden_idx INTEGER, item_idx INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE fan_garden_item_translations (item_idx INTEGER, language_code TEXT, name TEXT)');

        $this->withSession(['locale' => 'es']);
        $this->get('/')->assertOk()->assertSee('<html lang="ko">', false)->assertSessionHas('locale', 'ko');
        foreach (['en' => 'en', 'ja' => 'ja', 'es' => 'es', 'id' => 'id', 'pt-br' => 'pt-BR', 'zh-cn' => 'zh-CN', 'zh-tw' => 'zh-TW', 'th' => 'th', 'vi' => 'vi'] as $prefix => $locale) {
            $this->get('/'.$prefix)->assertOk()->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee('/'.$prefix.'/ranking/idol', false)
                ->assertSee('/'.$prefix.'/ranking/group', false)
                ->assertSessionHas('locale', $locale);

            $this->get('/quizzes')->assertOk()->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee(__('quiz.list_title', [], $locale))
                ->assertSee('href="'.url('/'.$prefix).'"', false);
            $this->get('/attendance')->assertRedirect(route('my-page', ['tab' => 'attendance']).'#my-page-lower-tabs')
                ->assertSessionHas('locale', $locale);
            foreach (['/fan-posts', '/get-hearts', '/fan-garden'] as $functionalPage) {
                $this->get($functionalPage)->assertOk()->assertSee('<html lang="'.$locale.'">', false)
                    ->assertSee('href="'.url('/'.$prefix).'"', false);
            }
        }

        $ranking = '/ja/ranking/group?gender=girl&month=2026-11';
        $this->get($ranking)->assertOk()->assertViewHas('rankingType', 'group')
            ->assertViewHas('gender', 'girl')->assertViewHas('monthValue', '2026-11')
            ->assertSee('<html lang="ja">', false)
            ->assertSee('aria-label="'.__('ui.previous_month', [], 'ja').'" aria-disabled="true"', false)
            ->assertSee('<link rel="canonical" href="'.e(url($ranking)).'">', false)
            ->assertSessionHas('locale', 'ja');
        $this->post('/language', ['locale' => 'pt-BR', 'return_to' => $ranking])
            ->assertRedirect('/pt-br/ranking/group?gender=girl&month=2026-11')->assertSessionHas('locale', 'pt-BR');
        $this->get('/ranking/idol')->assertOk()->assertSee('<html lang="ko">', false)->assertSessionHas('locale', 'ko');
        $this->get($ranking)->assertOk()->assertSee('<html lang="ja">', false)->assertSessionHas('locale', 'ja');
        $this->get('/privacy')->assertOk()->assertSee('<html lang="ja">', false);
        $this->post('/language', ['locale' => 'pt-BR', 'return_to' => '/quizzes'])->assertRedirect('/quizzes');
        $this->get('/quizzes')->assertOk()->assertSee('<html lang="pt-BR">', false);
        $this->get('/my-page')->assertRedirect('/pt-br')->assertSessionHas('locale', 'pt-BR');
        $this->get('/admin/settings/management')->assertRedirect('/pt-br')->assertSessionHas('locale', 'pt-BR');
        $this->get('/register')->assertOk()->assertSee('<html lang="pt-BR">', false);
        $this->withSession(['member_idx' => 1])->post('/logout')->assertRedirect('/pt-br')
            ->assertSessionMissing('member_idx')->assertSessionHas('locale', 'pt-BR');
        $this->post('/language', ['locale' => 'th', 'return_to' => '/vi/ranking/group?gender=girl&month=2025-01'])
            ->assertRedirect('/th/ranking/group?gender=girl&month=2025-01')->assertSessionHas('locale', 'th');
        $this->post('/language', ['locale' => 'en', 'return_to' => '/ko?sort=liked'])
            ->assertRedirect('/en?sort=liked');
        $this->post('/language', ['locale' => 'ko', 'return_to' => '/en?sort=liked'])->assertRedirect('/?sort=liked');
        $this->get('/ko?sort=liked')->assertStatus(301)->assertRedirect(rtrim(url('/'), '/').'/?sort=liked');
        $this->get('/ko/')->assertStatus(301)->assertRedirect(rtrim(url('/'), '/').'/');
        $this->get('/ko/ranking/group?gender=girl&month=2025-01&page=4')->assertStatus(301)
            ->assertRedirect('/ranking/group?gender=girl&month=2025-01&page=4');
        $this->get('/ko/ranking/idol/?tag=two%20words&tag=three')->assertStatus(301)
            ->assertHeader('Location', url('/ranking/idol').'?tag=two%20words&tag=three');

        $home = $this->get('/en?sort=latest')->assertOk();
        $this->assertCount(18, $home->viewData('posts'));
        $this->withSession(['locale' => 'ko'])->getJson('/en?'.http_build_query([
            'sort' => 'latest', 'fan_posts_page' => 2, 'fan_posts_window' => $home->viewData('fanPostWindow'),
        ]))->assertOk()->assertSessionHas('locale', 'ko')->assertJsonPath('next', 3)
            ->assertJsonPath('moreUrl', route('fan-posts.index', ['sort' => 'latest', 'page' => 2]));

        $this->get('/en', ['Sec-Fetch-Mode' => 'cors', 'Sec-Fetch-Dest' => 'empty'])->assertOk()
            ->assertSee('<html lang="en">', false)->assertSessionHas('locale', 'ko');
        $this->get('/en', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSessionHas('locale', 'ko');
        $this->get('/en', ['Sec-Purpose' => 'prefetch'])->assertOk()->assertSessionHas('locale', 'ko');
        $this->get('/en', ['Sec-Purpose' => 'prefetch;prerender'])->assertOk()->assertSessionHas('locale', 'ko');
        $this->get('/en', ['Accept' => 'image/webp'])->assertOk()->assertSessionHas('locale', 'ko');
        $this->head('/en')->assertOk()->assertSessionHas('locale', 'ko');
        $this->get('/en/idol/missing')->assertNotFound()->assertSessionHas('locale', 'ko');
        $this->get('/en/build/missing.css')->assertNotFound()->assertSessionHas('locale', 'ko');

        foreach (['/ko/fan-posts', '/ja/admin', '/ko/build/missing.js', '/fr/ranking/idol', '/en/votes', '/pt-BR'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->get('/ranking/boy?month=2025-01')->assertStatus(301)
            ->assertRedirect('/ranking/idol?gender=boy&month=2025-01');
        $this->assertSame('/votes', route('votes.store', absolute: false));
        $this->assertSame('/auth/google/callback', route('auth.google.callback', absolute: false));
    }

    private function enablePrefixedPublicUrls(): void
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
    }

    public function test_localized_home_metadata_uses_independent_settings_and_preserves_page_metadata(): void
    {
        $this->enablePrefixedPublicUrls();
        $this->database();
        $this->addRealRecords();
        DB::statement('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)');
        DB::table('site_settings')->insert([
            ['setting_key' => 'site_title', 'setting_value' => 'Global site title'],
            ['setting_key' => 'site_description', 'setting_value' => 'Global site description'],
            ['setting_key' => 'social_title', 'setting_value' => 'Global sharing title'],
            ['setting_key' => 'social_description', 'setting_value' => 'Global sharing description'],
        ]);
        \App\Support\SiteSettings::forget();

        foreach (array_keys(config('locales.public')) as $locale) {
            $url = \App\Support\PublicNavigation::url('home', locale: $locale);
            $page = $this->page($url);
            $this->assertSame(__('seo.title', [], $locale), $page->evaluate('string(//title)'));
            $this->assertSame(__('seo.homepage_description', [], $locale), $page->evaluate('string(//meta[@name="description"]/@content)'));
            $this->assertSame(__('seo.title', [], $locale), $page->evaluate('string(//meta[@property="og:title"]/@content)'));
            $this->assertSame(__('seo.homepage_description', [], $locale), $page->evaluate('string(//meta[@property="og:description"]/@content)'));
            $this->assertSame($url, $page->evaluate('string(//link[@rel="canonical"]/@href)'));
            $this->assertSame(\App\Support\PublicNavigation::OG_LOCALES[$locale], $page->evaluate('string(//meta[@property="og:locale"]/@content)'));

            foreach (\App\Support\SiteSettings::LOCALIZED_SEO_FIELDS as $field) {
                DB::table('site_settings')->insert([
                    'setting_key' => \App\Support\SiteSettings::localizedSeoKey($locale, $field),
                    'setting_value' => $locale.' '.$field,
                ]);
            }
            \App\Support\SiteSettings::forget();
            $page = $this->page($url);
            $this->assertSame($locale.' site_title', $page->evaluate('string(//title)'));
            $this->assertSame($locale.' site_description', $page->evaluate('string(//meta[@name="description"]/@content)'));
            $this->assertSame($locale.' social_title', $page->evaluate('string(//meta[@property="og:title"]/@content)'));
            $this->assertSame($locale.' social_description', $page->evaluate('string(//meta[@property="og:description"]/@content)'));
        }

        DB::table('site_settings')->where('setting_key', \App\Support\SiteSettings::localizedSeoKey('en', 'social_description'))
            ->update(['setting_value' => '']);
        \App\Support\SiteSettings::forget();
        $english = $this->page(\App\Support\PublicNavigation::url('home', locale: 'en'));
        $this->assertSame('en site_description', $english->evaluate('string(//meta[@name="description"]/@content)'));
        $this->assertSame(__('seo.homepage_description', [], 'en'), $english->evaluate('string(//meta[@property="og:description"]/@content)'));

        $ranking = $this->page(\App\Support\PublicNavigation::url('ranking.idol', locale: 'en'));
        $this->assertSame('Idol Ranking | IDOL RANKING', $ranking->evaluate('string(//title)'));
        $this->assertStringContainsString(__('seo.description', [], 'en'), $ranking->evaluate('string(//meta[@name="description"]/@content)'));
        $this->assertSame($ranking->evaluate('string(//title)'), $ranking->evaluate('string(//meta[@property="og:title"]/@content)'));
    }

    public function test_phase_two_publishes_reciprocal_seo_for_all_base_pages(): void
    {
        $this->enablePrefixedPublicUrls();
        $this->database();
        $this->addRealRecords();
        $this->withSession(['locale' => 'ko']);

        $prefixes = ['en' => '/en', 'ko' => '', 'ja' => '/ja', 'es' => '/es', 'id' => '/id', 'pt-BR' => '/pt-br', 'zh-CN' => '/zh-cn', 'zh-TW' => '/zh-tw', 'th' => '/th', 'vi' => '/vi'];
        $canonicalUrls = [];
        foreach (['home' => '/', 'idol' => '/ranking/idol', 'group' => '/ranking/group'] as $page => $path) {
            $expected = array_map(fn ($prefix) => url($prefix === '' ? $path : $prefix.rtrim($path, '/')), $prefixes);
            if ($page === 'home') {
                $expected['ko'] = rtrim(url('/'), '/').'/';
            }
            array_push($canonicalUrls, ...array_values($expected));
            $expected['x-default'] = $expected['ko'];

            foreach ($prefixes as $locale => $prefix) {
                $xpath = $this->page($expected[$locale]);
                $this->assertSame($locale, $xpath->evaluate('string(/html/@lang)'));
                $this->assertSame(0, $xpath->query('//meta[@name="robots" and contains(@content,"noindex")]')->length);
                $this->assertSame(1, $xpath->query('//link[@rel="canonical"]')->length);
                $this->assertSame($expected[$locale], $xpath->evaluate('string(//link[@rel="canonical"]/@href)'));
                $this->assertSame($expected[$locale], $xpath->evaluate('string(//meta[@property="og:url"]/@content)'));
                $this->assertSame(\App\Support\PublicNavigation::OG_LOCALES[$locale], $xpath->evaluate('string(//meta[@property="og:locale"]/@content)'));
                $this->assertSame(9, $xpath->query('//meta[@property="og:locale:alternate"]')->length);
                $localeHome = $locale === 'ko' ? rtrim(url('/'), '/').'/' : url($prefix);
                $this->assertSame($localeHome, $xpath->evaluate('string(//header//a[@class="brand"]/@href)'));
                $this->assertSame($localeHome, $xpath->evaluate('string(//footer//a[@class="footer-brand"]/@href)'));
                $this->assertSame(url($prefix.'/ranking/idol'), $xpath->evaluate('string(//a[contains(@class,"drawer-category-link") and contains(@href,"/ranking/idol")]/@href)'));
                $actual = [];
                foreach ($xpath->query('//link[@rel="alternate"][@hreflang]') as $tag) {
                    $language = $tag->getAttribute('hreflang');
                    $this->assertArrayNotHasKey($language, $actual);
                    $actual[$language] = $tag->getAttribute('href');
                }
                $this->assertSame($expected, $actual);

                $title = $page === 'home' ? __('seo.title', [], $locale) : __('seo.ranking_'.$page, [], $locale).' | IDOL RANKING';
                $description = $page === 'home'
                    ? __('seo.homepage_description', [], $locale)
                    : __('seo.ranking_'.$page, [], $locale).' — '.__('seo.description', [], $locale);
                $this->assertSame($title, $xpath->evaluate('string(//title)'));
                $this->assertSame($description, $xpath->evaluate('string(//meta[@name="description"]/@content)'));
                $this->assertSame($title, $xpath->evaluate('string(//meta[@property="og:title"]/@content)'));
                $this->assertSame($title, $xpath->evaluate('string(//meta[@name="twitter:title"]/@content)'));
                $this->assertSame($description, $xpath->evaluate('string(//meta[@property="og:description"]/@content)'));
                $this->assertSame($description, $xpath->evaluate('string(//meta[@name="twitter:description"]/@content)'));

                $heading = $page === 'home'
                    ? __('ui.ranking', [], $locale).' / '.__('ui.fan_posts', [], $locale)
                    : __('seo.ranking_'.$page, [], $locale);
                $this->assertSame($heading, $xpath->evaluate('normalize-space(//h1)'));
                if ($page === 'home') {
                    $bodyKey = 'ui.homepage_boy_group_ranking';
                    $bodyCopy = __($bodyKey, [], $locale);
                    $this->assertNotSame($bodyKey, $bodyCopy);
                    $this->assertStringContainsString($bodyCopy, $xpath->evaluate('normalize-space(//main)'));
                    if ($locale !== 'en') {
                        $this->assertNotSame(__($bodyKey, [], 'en'), $bodyCopy);
                    }
                } else {
                    $this->assertSame(1, $xpath->query('//h1[@class="ranking-page-title"]')->length);
                    $this->assertSame(0, $xpath->query('//*[@id="ranking-hero-title"]')->length);
                    $this->assertStringNotContainsString(
                        __('ui.idol_ranking_hero_subtitle', [], $locale),
                        $xpath->evaluate('normalize-space(//main)'),
                    );
                }

                $this->assertSame(1, $xpath->query('//script[@type="application/ld+json"]')->length);
                $data = json_decode($xpath->evaluate('string(//script[@type="application/ld+json"])'), true, flags: JSON_THROW_ON_ERROR);
                if ($page === 'home') {
                    $this->assertSame(route('home').'#website', $data[0]['@id']);
                    $this->assertSame($locale, $data[2]['inLanguage']);
                    $data = $data[2];
                }
                $this->assertSame($expected[$locale], $data['url']);
            }
        }

        $sitemap = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->streamedContent());
        $this->assertCount(30, $canonicalUrls);
        $listed = array_map('strval', $sitemap->xpath('//*[local-name()="loc"]'));
        $this->assertSame([], array_diff($canonicalUrls, $listed));
        $this->assertCount(count($listed), array_unique($listed));
        $this->assertStringNotContainsString(url('/ko'), implode(' ', $listed));
        $this->assertStringNotContainsString('hreflang=', $this->get('/fan-posts')->assertOk()->getContent());

        $filtered = $this->page('/pt-br/ranking/group?gender=girl&month=2025-01');
        $this->assertSame(url('/pt-br/ranking/group?gender=girl&month=2026-11'), $filtered->evaluate('string(//link[@rel="canonical"]/@href)'));
        $this->assertSame(url('/ranking/group?gender=girl&month=2026-11'), $filtered->evaluate('string(//link[@hreflang="x-default"]/@href)'));
        $default = $this->page('/pt-br/ranking/group?gender=all&month='.now(\App\Support\BusinessTime::ZONE)->format('Y-m'));
        $this->assertSame(url('/pt-br/ranking/group'), $default->evaluate('string(//link[@rel="canonical"]/@href)'));
    }

    public function test_disabled_phase_two_omits_alternates_and_localized_navigation_and_sitemap_entries(): void
    {
        $this->database();
        $this->withSession(['locale' => 'es']);
        foreach (['/', '/ranking/idol', '/ranking/group'] as $path) {
            $this->get($path)->assertOk()->assertDontSee('hreflang=', false)
                ->assertDontSee('href="'.url('/en'), false)->assertSee('<html lang="es">', false);
        }
        $this->assertStringNotContainsString('/en/ranking/', $this->get('/sitemap.xml')->assertOk()->streamedContent());
        $this->assertFalse(app('router')->getRoutes()->hasNamedRoute('localized.en.home'));
        $this->assertFalse(app('router')->getRoutes()->hasNamedRoute('localized.en.idol.show'));
        $this->assertFalse(app('router')->getRoutes()->hasNamedRoute('localized.en.group.show'));
        $this->assertFalse(app('router')->getRoutes()->hasNamedRoute('localized.th.home'));
        $this->assertFalse(app('router')->getRoutes()->hasNamedRoute('localized.vi.group.show'));
    }

    public function test_phase_three_detail_routes_share_translation_eligibility_navigation_and_seo(): void
    {
        $this->enablePrefixedPublicUrls();
        $this->database();
        $this->addRealRecords();
        DB::table('idols')->where('idx', 11)->update(['slug' => 'phase-idol']);
        DB::table('idols')->where('idx', 12)->update(['slug' => 'phase-english-only', 'content' => 'An English introduction for this idol.']);
        DB::table('idols')->where('idx', 13)->update(['slug' => 'phase-group']);
        DB::table('idols')->where('idx', 14)->update(['slug' => 'phase-hidden', 'status' => 'inactive']);
        DB::table('idol_group_members')->insert(['individual_idx' => 11, 'group_idx' => 13]);
        DB::table('idol_localizations')->insert([
            ['idol_idx' => 12, 'language_code' => 'en', 'localized_name' => null, 'description' => 'An English introduction for this idol.'],
            ['idol_idx' => 11, 'language_code' => 'en', 'localized_name' => 'Canonical English', 'description' => 'English introduction to this idol.'],
            ['idol_idx' => 11, 'language_code' => 'ko', 'localized_name' => '현지화 & 아이돌', 'description' => '이 아이돌은 무대와 음악을 통해 팬들과 소통합니다.'],
            ['idol_idx' => 11, 'language_code' => 'ja', 'localized_name' => 'アイドル名', 'description' => null],
            ['idol_idx' => 11, 'language_code' => 'pt-BR', 'localized_name' => 'Nome em português', 'description' => '<p>English introduction to this idol!</p>'],
            ['idol_idx' => 11, 'language_code' => 'id', 'localized_name' => 'Idol Aktif', 'description' => 'Idol Aktif'],
            ['idol_idx' => 13, 'language_code' => 'en', 'localized_name' => null, 'description' => 'The group performs at festivals and releases original music.'],
            ['idol_idx' => 13, 'language_code' => 'es', 'localized_name' => null, 'description' => 'El grupo actúa en festivales y publica música original.'],
            ['idol_idx' => 11, 'language_code' => 'th', 'localized_name' => 'ไอดอลตัวอย่าง', 'description' => 'ไอดอลคนนี้สื่อสารกับแฟนคลับผ่านดนตรีและการแสดงบนเวที'],
            ['idol_idx' => 13, 'language_code' => 'vi', 'localized_name' => 'Nhóm nhạc mẫu', 'description' => 'Nhóm biểu diễn tại các lễ hội âm nhạc và phát hành ca khúc tự sáng tác.'],
            ['idol_idx' => 14, 'language_code' => 'ko', 'localized_name' => '숨김 그룹', 'description' => '이 그룹의 다국어 소개는 공개 상태에서만 표시됩니다.'],
        ]);
        DB::table('idols')->where('idx', 11)->update([
            'content' => DB::table('idol_localizations')->where('idol_idx', 11)->where('language_code', 'ko')->value('description'),
        ]);
        foreach (range(100, 130) as $idx) {
            DB::table('fan_posts')->insert([
                'idx' => $idx, 'idol_idx' => 11, 'member_idx' => 1, 'title' => 'Post '.$idx,
                'status' => 'published', 'created_at' => now(),
            ]);
        }

        $this->withSession(['locale' => 'ja', 'member_idx' => 1]);
        $prefixes = ['en' => '/en', 'ko' => '', 'ja' => '/ja', 'es' => '/es', 'id' => '/id', 'pt-BR' => '/pt-br', 'zh-CN' => '/zh-cn', 'zh-TW' => '/zh-tw', 'th' => '/th', 'vi' => '/vi'];
        foreach ([
            ['/idol/phase-idol', 'ko', 'th', 11, 'Person', '현지화 & 아이돌', '이 아이돌은 무대와 음악을 통해 팬들과 소통합니다.'],
            ['/group/phase-group', 'es', 'vi', 13, 'MusicGroup', 'Actual Boy Group', 'El grupo actúa en festivales y publica música original.'],
        ] as [$path, $eligible, $newLocale, $id, $type, $translatedName, $translatedDescription]) {
            $alternates = ['en' => url('/en'.$path), $eligible => url($prefixes[$eligible].$path), $newLocale => url($prefixes[$newLocale].$path)];
            if ($eligible === 'ko') {
                $alternates['x-default'] = url($path);
            }
            foreach ($prefixes as $locale => $prefix) {
                $target = url($prefix.$path);
                $xpath = $this->page($target.'?page=1&sort=liked');
                $indexable = in_array($locale, ['en', $eligible, $newLocale], true);
                $this->assertSame($locale, $xpath->evaluate('string(/html/@lang)'));
                $this->assertSame($target, $xpath->evaluate('string(//link[@rel="canonical"]/@href)'));
                $this->assertSame($target, $xpath->evaluate('string(//meta[@property="og:url"]/@content)'));
                $this->assertSame($indexable ? '' : 'noindex, follow', $xpath->evaluate('string(//meta[@name="robots"]/@content)'));
                $this->assertSame(1, $xpath->query('//h1')->length);
                $actual = [];
                foreach ($xpath->query('//link[@rel="alternate"][@hreflang]') as $tag) {
                    $actual[$tag->getAttribute('hreflang')] = $tag->getAttribute('href');
                }
                $this->assertSame($indexable ? $alternates : [], $actual);
                $this->assertSame((string) $id, $xpath->evaluate('string(//button[@data-vote-target-id]/@data-vote-target-id)'));
                $this->assertSame(route('votes.store'), $xpath->evaluate('string(//form[contains(@class,"heart-vote-form")]/@action)'));
                $json = $xpath->evaluate('string(//script[@type="application/ld+json"])');
                if ($indexable) {
                    $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
                    $this->assertSame($type, $data['@type']);
                    $this->assertSame($target, $data['url']);
                } else {
                    $this->assertSame('', $json);
                }
                if ($locale === $eligible) {
                    $this->assertSame($translatedName, $xpath->evaluate('normalize-space(//h1)'));
                    $this->assertSame($translatedName.' | IDOL RANKING', $xpath->evaluate('string(//title)'));
                    $this->assertSame($translatedName.' | IDOL RANKING', $xpath->evaluate('string(//meta[@property="og:title"]/@content)'));
                    $this->assertSame($translatedName.' | IDOL RANKING', $xpath->evaluate('string(//meta[@name="twitter:title"]/@content)'));
                    $this->assertSame($translatedDescription, $xpath->evaluate('string(//meta[@name="description"]/@content)'));
                    $this->assertSame($translatedDescription, $xpath->evaluate('string(//meta[@property="og:description"]/@content)'));
                    $this->assertSame($translatedDescription, $xpath->evaluate('string(//meta[@name="twitter:description"]/@content)'));
                    $this->assertSame($translatedDescription, $xpath->evaluate('normalize-space(//span[@class="idol-profile-description"])'));
                    $this->assertSame($translatedDescription, $data['description']);
                }
            }
        }

        $this->get('/idol/phase-idol?sort=liked')->assertSessionHas('locale', 'ko')
            ->assertSee(url('/group/phase-group'), false)
            ->assertSee(url('/idol/phase-idol?sort=liked&amp;page=2').'#fan-posts-title', false)
            ->assertSee('list=idol&amp;list_key=phase-idol&amp;sort=liked', false);
        $this->get('/ranking/idol')->assertOk()->assertSee(url('/idol/phase-idol'), false);
        $this->get('/en/ranking/group')->assertOk()->assertSee(url('/en/group/phase-group'), false);
        $this->get('/en/idol/phase-idol?sort=liked')->assertOk()
            ->assertSee(url('/en/idol/phase-idol?sort=liked&amp;page=2').'#fan-posts-title', false);
        $this->get('/en/idol/phase-english-only')->assertOk()
            ->assertDontSee('noindex, follow', false)->assertDontSee('hreflang=', false);
        $this->get('/idol/phase-english-only')->assertOk()->assertSee('noindex, follow', false);
        $this->post('/language', ['locale' => 'es', 'return_to' => '/ko/idol/phase-idol?sort=liked&page=2&tracking=discard'])
            ->assertRedirect('/es/idol/phase-idol?sort=liked&page=2');
        $this->post('/language', ['locale' => 'en', 'return_to' => '/es/group/phase-group'])
            ->assertRedirect('/en/group/phase-group');
        $this->get('/ko/idol/phase-idol?sort=liked&page=2')->assertStatus(301)->assertRedirect('/idol/phase-idol?sort=liked&page=2');
        $this->head('/ko/group/phase-group')->assertStatus(301)->assertRedirect('/group/phase-group');
        $this->get('/idol/11?sort=liked')->assertStatus(301)->assertRedirect('/idol/phase-idol?sort=liked');
        $this->get('/idol/13')->assertStatus(301)->assertRedirect('/group/phase-group');
        foreach (['/ko/idol/phase-group', '/es/group/phase-idol', '/ko/group/phase-hidden', '/ko/idol/11', '/ko/idol/Phase-Idol'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $sitemap = $this->get('/sitemap.xml')->assertOk()->streamedContent();
        foreach (['/idol/phase-idol', '/en/idol/phase-idol', '/en/idol/phase-english-only', '/en/group/phase-group',
            '/es/group/phase-group', '/th/idol/phase-idol', '/vi/group/phase-group'] as $path) {
            $this->assertSame(1, substr_count($sitemap, '<loc>'.url($path).'</loc>'));
        }
        $this->assertStringNotContainsString('<loc>'.url('/group/phase-group').'</loc>', $sitemap);
        foreach (['/ja/idol/phase-idol', '/pt-br/idol/phase-idol', '/id/idol/phase-idol', '/ko/group/phase-group',
            '/ko/idol/phase-idol', '/group/phase-hidden', '/vi/idol/phase-idol', '/th/group/phase-group'] as $path) {
            $this->assertStringNotContainsString($path, $sitemap);
        }
    }

    public function test_korean_original_is_indexable_but_its_english_fallback_is_not(): void
    {
        $this->enablePrefixedPublicUrls();
        $this->database();
        $this->addRealRecords();
        $original = '한국어로 작성한 그룹의 공식 소개입니다.';
        DB::table('idols')->where('idx', 13)->update(['slug' => 'korean-original', 'content' => $original]);
        DB::table('idol_localizations')->insert([
            'idol_idx' => 13, 'language_code' => 'ko', 'description' => $original,
        ]);

        $this->get('/group/korean-original')->assertOk()->assertSee($original)->assertDontSee('noindex, follow', false);
        $this->get('/en/group/korean-original')->assertOk()->assertSee($original)->assertSee('noindex, follow', false)
            ->assertDontSee('hreflang=', false);
        $sitemap = $this->get('/sitemap.xml')->assertOk()->streamedContent();
        $this->assertStringContainsString('<loc>'.url('/group/korean-original').'</loc>', $sitemap);
        $this->assertStringNotContainsString('/en/group/korean-original', $sitemap);
    }

    public function test_ranking_share_keeps_the_selected_month_and_category_without_changing_canonical_urls(): void
    {
        $this->database();
        $month = now(\App\Support\BusinessTime::ZONE)->startOfMonth();
        $current = $month->format('Y-m');
        $previous = $month->copy()->subMonth()->format('Y-m');

        $this->get('/')->assertOk()->assertDontSee('data-social-share-open', false);

        foreach (['ranking.idol', 'ranking.group'] as $route) {
            foreach (['all', 'boy', 'girl'] as $gender) {
                foreach ([$current, $previous] as $selected) {
                    $query = ['gender' => $gender, 'month' => $selected];
                    $url = route($route, $query);
                    $canonical = route($route, array_filter($query, fn ($value) => ! in_array($value, ['all', $current], true)));
                    $entry = $selected === $current ? route($route, ['gender' => $gender]) : $url;

                    $this->get($entry)->assertOk()
                        ->assertViewHas('monthValue', $selected)
                        ->assertViewHas('gender', $gender)
                        ->assertSeeInOrder(['ranking-month-selector', 'data-social-share-open'], false)
                        ->assertSee('value="'.e($url).'" data-social-share-url', false)
                        ->assertSee('<link rel="canonical" href="'.e($canonical).'">', false);
                }
            }
        }
    }

    public function test_ranking_month_selection_clamps_to_november_2026_and_disables_previous_arrow(): void
    {
        $this->database();
        \Illuminate\Support\Carbon::setTestNow('2026-12-04 00:00:00 UTC');

        try {
            $minimum = config('ranking.minimum_month');
            $this->assertSame('2026-11', $minimum);
            foreach (['ranking.idol', 'ranking.group'] as $route) {
                foreach (['en', 'ja'] as $locale) {
                    $before = \App\Support\PublicNavigation::url($route, ['month' => '2026-10'], $locale, false);
                    $page = $this->get($before)->assertOk()->assertViewHas('monthValue', $minimum)
                        ->assertViewHas('previousMonth', null)->assertViewHas('nextMonth', '2026-12');
                    $this->assertStringContainsString('<span class="is-disabled" aria-label="', $page->getContent());
                    $this->assertStringContainsString('aria-disabled="true"', $page->getContent());
                    $this->assertStringNotContainsString('month=2026-10', $page->viewData('seo')['url']);
                    $this->get(\App\Support\PublicNavigation::url($route, ['month' => '2099-01'], $locale, false))
                        ->assertOk()->assertViewHas('monthValue', '2026-12')->assertViewHas('nextMonth', null);
                }
            }
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
        }
    }

    public function test_homepage_meta_description_is_localized_and_preserves_english_admin_precedence(): void
    {
        $this->database();

        foreach (array_keys(config('locales.public')) as $locale) {
            $description = __('seo.homepage_description', [], $locale);
            $this->assertNotSame('seo.homepage_description', $description);
            $response = $this->withSession(['locale' => $locale])->get(route('home'))->assertOk()
                ->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee('<meta name="description" content="'.e($description).'">', false)
                ->assertSee('<meta property="og:description" content="'.e(__('seo.description', [], $locale)).'">', false);
            preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $scripts);
            $this->assertCount(1, $scripts[1]);
            [$website, $organization, $page] = json_decode($scripts[1][0], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('WebSite', $website['@type']);
            $this->assertSame('Organization', $organization['@type']);
            $this->assertSame('WebPage', $page['@type']);
            $this->assertSame($organization['@id'], $website['publisher']['@id']);
            $this->assertSame($website['@id'], $page['isPartOf']['@id']);
            $this->assertSame($locale, $page['inLanguage']);
            $this->assertSame($description, $organization['description']);
            $this->assertSame('help@idolranking.com', $organization['contactPoint']['email']);
        }

        DB::statement('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)');
        DB::table('site_settings')->insert([
            ['setting_key' => 'site_description', 'setting_value' => 'Admin site description'],
            ['setting_key' => 'social_description', 'setting_value' => 'Admin social description'],
        ]);
        \App\Support\SiteSettings::forget();
        $this->withSession(['locale' => 'en'])->get(route('home'))->assertOk()
            ->assertSee('<meta name="description" content="Admin site description">', false)
            ->assertSee('<meta property="og:description" content="Admin social description">', false);
        $this->withSession(['locale' => 'ko'])->get(route('home'))->assertOk()
            ->assertSee('<meta name="description" content="'.e(__('seo.homepage_description', [], 'ko')).'">', false);

        $listingUrl = route('fan-posts.index', ['sort' => 'liked']);
        $listing = $this->get($listingUrl)->assertOk()
            ->assertSee('<link rel="canonical" href="'.e($listingUrl).'">', false);
        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $listing->getContent(), $script);
        $collection = json_decode($script[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('CollectionPage', $collection['@type']);
        $this->assertSame($listingUrl.'#webpage', $collection['@id']);
        $this->assertSame(route('home').'#website', $collection['isPartOf']['@id']);
    }

    public function test_home_fan_post_continuation_preserves_sort_and_includes_the_first_unseen_post(): void
    {
        $this->database();
        $this->addRealRecords();
        foreach (range(100, 169) as $idx) {
            DB::table('fan_posts')->insert([
                'idx' => $idx, 'member_idx' => 1, 'idol_idx' => 11, 'title' => 'Post '.$idx,
                'content' => 'Body '.$idx, 'status' => 'published', 'created_at' => now()->addSeconds($idx),
            ]);
        }
        DB::table('fan_post_likes')->insert(['fan_post_idx' => 100, 'member_idx' => 1, 'created_at' => now()]);

        foreach (['latest', 'liked', 'monthly_liked', 'commented'] as $sort) {
            $initial = $this->get(route('home', ['sort' => $sort]))->assertOk();
            $this->assertCount(18, $initial->viewData('posts'));
            $this->assertSame(route('fan-posts.index', ['sort' => $sort, 'page' => 1]), $initial->viewData('moreFanPostsUrl'));

            $seen = array_column($initial->viewData('posts'), 'fan_post_code');
            $window = $initial->viewData('fanPostWindow');
            foreach ([2, 3, 4] as $batch) {
                $fragment = $this->getJson(route('home', [
                    'sort' => $sort, 'fan_posts_page' => $batch, 'fan_posts_window' => $window,
                ]))->assertOk()->assertJsonPath('next', $batch < 4 ? $batch + 1 : null);
                preg_match_all('~<a class="fan-post-image-link[^"]*" href="[^"]*/fan-post/([A-Za-z0-9]{12})\?~', $fragment->json('html'), $matches);
                $this->assertCount(12, $matches[1]);
                array_push($seen, ...$matches[1]);
                $window = $fragment->json('window');
            }

            $more = route('fan-posts.index', ['sort' => $sort, 'page' => 3]);
            $fragment->assertJsonPath('moreUrl', $more)->assertJsonPath('window', null);
            $this->assertCount(54, array_unique($seen));
            $pageOne = $this->get(route('fan-posts.index', ['sort' => $sort]))->assertOk()->viewData('fanPosts');
            $pageTwo = $this->get(route('fan-posts.index', ['sort' => $sort, 'page' => 2]))->assertOk()->viewData('fanPosts');
            $listing = $this->get($more)->assertOk()->viewData('fanPosts');
            $this->assertSame(49, $listing->firstItem());
            $this->assertSame(array_slice(array_column([...$pageOne->items(), ...$pageTwo->items(), ...$listing->items()], 'fan_post_code'), 0, 54), $seen);
            $this->assertNotContains($listing->items()[6]['fan_post_code'], $seen);

            $this->getJson(route('home', ['sort' => $sort, 'fan_posts_page' => 5, 'fan_posts_window' => $initial->viewData('fanPostWindow')]))
                ->assertUnprocessable();
        }
    }

    public function test_home_fan_post_batches_keep_order_when_posts_change_and_stop_at_exhaustion(): void
    {
        $this->database();
        $this->addRealRecords();
        foreach (range(100, 124) as $idx) {
            DB::table('fan_posts')->insert([
                'idx' => $idx, 'member_idx' => 1, 'idol_idx' => 11, 'title' => 'Post '.$idx,
                'content' => 'Body '.$idx, 'status' => 'published', 'created_at' => now()->addSeconds($idx),
            ]);
        }
        $initial = $this->get('/')->assertOk();
        $this->assertCount(18, $initial->viewData('posts'));
        $last = $initial->viewData('posts')[17]['fan_post_idx'];
        $token = $initial->viewData('fanPostWindow');
        $this->getJson(route('home', ['sort' => 'liked', 'fan_posts_page' => 2, 'fan_posts_window' => $token]))
            ->assertUnprocessable();
        DB::table('fan_posts')->where('idx', $last)->update(['status' => 'hidden']);
        DB::table('fan_posts')->where('idx', 100)->update(['created_at' => now()->addDay()]);
        $fragment = $this->getJson(route('home', ['fan_posts_page' => 2, 'fan_posts_window' => $token]))
            ->assertOk()->assertJsonPath('next', null)->assertJsonPath('moreUrl', null);
        preg_match_all('~<a class="fan-post-image-link[^"]*" href="[^"]*/fan-post/([A-Za-z0-9]{12})\?~', $fragment->json('html'), $matches);
        $this->assertSame(DB::table('fan_posts')->whereIn('idx', [21, ...range(100, $last - 1)])
            ->orderByDesc('idx')->pluck('fan_post_code')->all(), $matches[1]);
    }

    public function test_shared_navigation_highlights_the_current_route_independently_of_referrer(): void
    {
        $this->database();
        DB::statement('CREATE TABLE heart_histories (idx INTEGER PRIMARY KEY, comment_idx INTEGER, member_idx INTEGER, reason TEXT, amount INTEGER)');
        $this->addRealRecords();

        foreach ([
            route('home') => null,
            route('ranking.idol') => 'ranking.idol',
            route('ranking.group') => 'ranking.group',
            \App\Support\PublicUrl::idol(11) => 'ranking.idol',
            \App\Support\PublicUrl::idol(14) => 'ranking.group',
            route('fan-posts.index') => 'fan-posts.index',
            \App\Support\PublicUrl::fanPost(21) => 'fan-posts.index',
        ] as $url => $activeRoute) {
            $this->withHeader('Referer', route($activeRoute === 'ranking.group' ? 'ranking.idol' : 'ranking.group'));
            $active = $this->page($url)->query('//*[@id="main-navigation"]//*[@aria-current="page"]');

            $this->assertSame($activeRoute === null ? 0 : 1, $active->length, $url);
            if ($activeRoute !== null) {
                $this->assertSame(route($activeRoute), $active->item(0)->getAttribute('href'), $url);
            }
        }
    }

    public function test_home_ranking_and_top_voters_render_only_real_active_records(): void
    {
        $this->database();
        $this->addRealRecords();

        $home = $this->page('/');
        $this->assertSame(1, $home->query('//section[@id="ranking-boy"]//li[contains(@class,"ranking-entry")]')->length);
        $this->assertSame('Canonical English', trim($home->query('//section[@id="ranking-boy"]//h3/a')->item(0)->textContent));

        $ranking = $this->get('/ranking/idol')->assertOk()
            ->assertSee('Canonical English')->assertSee('real_voter')->assertSee('second_voter')
            ->assertSee('dummy_voter')->assertDontSee('Jungkook')->assertDontSee('golden_army');
        $this->assertSame(9180, (int) DB::table('idol_votes')->sum('heart_amount'));
        $ranking->assertViewHas('idols', fn (array $idols): bool => count($idols) === 2 && $idols[0]['hearts'] === 9180);

        $detail = $this->get(\App\Support\PublicUrl::idol(11))->assertOk()
            ->assertSee('Canonical English')->assertSee('Actual database post')
            ->assertDontSee('Jungkook')->assertDontSee('golden_army');
    }

    public function test_home_and_full_ranking_images_fall_back_without_changing_fan_post_priority(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('fan_posts')->where('idx', 21)->update(['media_type' => 'text']);
        $profileImage = 'https://images.example.test/idols/actual.jpg';
        DB::table('idols')->where('idx', 11)->update(['image_path' => $profileImage]);

        $home = $this->get('/')->assertOk();
        $home->assertSee('src="'.$profileImage.'"', false)->assertDontSee('No Fan Post images yet.');
        $ranking = $this->get('/ranking/idol')->assertOk();
        $ranking->assertSee('src="'.$profileImage.'"', false)->assertDontSee('No Fan Post images yet.');

        $fanPostImage = 'https://images.example.test/fan-posts/ranking.jpg';
        DB::table('fan_posts')->insert([
            'idx' => 22, 'idol_idx' => 11, 'member_idx' => 1, 'title' => 'Representative photo',
            'media_type' => 'image', 'image_path' => $fanPostImage, 'content' => 'Image post',
            'view_count' => 0, 'status' => 'published', 'created_at' => now(),
        ]);

        $this->get('/ranking/idol')->assertOk()
            ->assertDontSee('src="'.$fanPostImage.'"', false);
        DB::table('fan_post_likes')->insert(['fan_post_idx' => 22, 'member_idx' => 2, 'created_at' => now('UTC')]);
        $this->get('/ranking/idol')->assertOk()->assertSee('src="'.$fanPostImage.'"', false);
        DB::table('fan_post_likes')->where('fan_post_idx', 22)->delete();
        $this->get('/ranking/idol')->assertOk()
            ->assertSee('src="'.$profileImage.'"', false)
            ->assertDontSee('src="'.$fanPostImage.'"', false);
    }

    public function test_home_and_full_ranking_use_global_crown_when_profile_and_fan_post_images_are_absent(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('fan_posts')->where('idx', 21)->update(['media_type' => 'text']);

        $fallback = asset('images/no-image.png');
        $this->get('/')->assertOk()->assertSee('src="'.$fallback.'"', false)
            ->assertDontSee('No Fan Post images yet.');
        $this->get('/ranking/idol')->assertOk()
            ->assertSee('src="'.$fallback.'"', false)
            ->assertDontSee('No Fan Post images yet.');
    }

    public function test_full_ranking_lower_cards_use_one_monthly_fan_post_image(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('idols')->insert([
            'idx' => 15, 'type' => 'individual', 'gender' => 'male', 'name' => 'Third Idol',
            'english_name' => 'Third Idol', 'image_path' => 'https://images.example.test/profile.jpg', 'status' => 'active',
        ]);
        DB::table('idol_votes')->insert([
            ['idx' => 10, 'member_idx' => 1, 'idol_idx' => 12, 'heart_amount' => 100, 'created_at' => now()],
            ['idx' => 11, 'member_idx' => 1, 'idol_idx' => 15, 'heart_amount' => 50, 'created_at' => now()],
        ]);
        $fanPostImage = 'https://images.example.test/fan-posts/third-idol.jpg';
        DB::table('fan_posts')->insert([
            'idx' => 22, 'idol_idx' => 15, 'member_idx' => 1, 'title' => 'Third idol photo',
            'media_type' => 'image', 'image_path' => $fanPostImage, 'content' => 'Photo',
            'status' => 'published', 'deleted_at' => null, 'created_at' => now(),
        ]);
        DB::table('fan_post_likes')->insert([
            'fan_post_idx' => 22, 'member_idx' => 2, 'created_at' => now('UTC'),
        ]);

        $this->get('/ranking/idol')->assertOk()
            ->assertViewHas('idols', fn (array $idols): bool => count($idols) === 3
                && $idols[2]['idx'] === 15 && $idols[2]['representative_image_url'] === $fanPostImage);

        $zeroVotes = $this->page('/ranking/idol?month=2000-01');
        $this->assertSame(2, $zeroVotes->query('//ol[@class="idol-ranking-grid"]//progress[@value="0"]')->length);
    }

    public function test_monthly_rankings_and_top_voters_use_kst_half_open_boundaries_without_resetting_history(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('idol_votes')->delete();
        DB::table('members')->where('idx', 1)->update(['heart_balance' => 321]);
        Carbon::setTestNow('2026-10-31 14:59:59 UTC');
        DB::table('idol_votes')->insert([
            ['idx' => 10, 'member_idx' => 1, 'idol_idx' => 11, 'heart_amount' => 10, 'created_at' => '2026-09-30 15:00:00'],
            ['idx' => 11, 'member_idx' => 1, 'idol_idx' => 11, 'heart_amount' => 900, 'created_at' => '2026-09-30 14:59:59'],
            ['idx' => 12, 'member_idx' => 1, 'idol_idx' => 11, 'heart_amount' => 1000, 'created_at' => '2026-10-31 15:00:00'],
            ['idx' => 13, 'member_idx' => 2, 'idol_idx' => 11, 'heart_amount' => 5, 'created_at' => '2026-10-31 14:59:59'],
            ['idx' => 14, 'member_idx' => 1, 'idol_idx' => 12, 'heart_amount' => 7, 'created_at' => '2026-10-15 12:00:00'],
            ['idx' => 15, 'member_idx' => 1, 'idol_idx' => 13, 'heart_amount' => 8, 'created_at' => '2026-10-31 14:59:59'],
            ['idx' => 16, 'member_idx' => 1, 'idol_idx' => 14, 'heart_amount' => 4, 'created_at' => '2026-09-30 15:00:00'],
        ]);

        try {
            $rankings = app(\App\Support\PublicRanking::class);
            $month = Carbon::parse('2026-09-30 15:00:00', 'UTC');
            $this->assertSame(15, $rankings->ranking('individual', 'male', $month)[0]['hearts']);
            $this->assertSame(7, $rankings->ranking('individual', 'female', $month)[0]['hearts']);
            $this->assertSame(8, $rankings->ranking('group', 'male', $month)[0]['hearts']);
            $this->assertSame(4, $rankings->ranking('group', 'female', $month)[0]['hearts']);
            $voters = $rankings->topVoters(11, $month);
            $this->assertSame([10, 5], array_column($voters, 'hearts'));
            $this->assertSame(['KR', 'JP'], array_column($voters, 'country_code'));

            Carbon::setTestNow('2026-10-31 15:00:00 UTC');
            $this->assertSame(1000, $rankings->category('boy')[0]['hearts']);
            $this->assertSame(1000, $rankings->topVoters(11, Carbon::now('UTC'))[0]['hearts']);
            $this->assertSame(1934, (int) DB::table('idol_votes')->sum('heart_amount'));
            $this->assertSame(7, DB::table('idol_votes')->count());
            $this->assertSame(321, (int) DB::table('members')->where('idx', 1)->value('heart_balance'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_zero_vote_items_use_a_daily_stable_order(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('idols')->insert([
            ['idx' => 30, 'type' => 'group', 'gender' => 'male', 'name' => 'Zero Group 30', 'status' => 'active'],
            ['idx' => 31, 'type' => 'group', 'gender' => 'male', 'name' => 'Zero Group 31', 'status' => 'active'],
            ['idx' => 32, 'type' => 'group', 'gender' => 'male', 'name' => 'Zero Group 32', 'status' => 'active'],
            ['idx' => 33, 'type' => 'group', 'gender' => 'male', 'name' => 'Zero Group 33', 'status' => 'active'],
        ]);
        Carbon::setTestNow('2026-10-17 12:00:00 UTC');

        try {
            $rankings = app(\App\Support\PublicRanking::class);
            $month = Carbon::now('UTC');
            $first = array_column($rankings->ranking('group', 'male', $month), 'idx');
            $this->assertSame($first, array_column($rankings->ranking('group', 'male', $month), 'idx'));

            Carbon::setTestNow('2026-10-18 12:00:00 UTC');
            $this->assertNotSame($first, array_column($rankings->ranking('group', 'male', Carbon::now('UTC')), 'idx'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_korean_and_english_localizations_render_in_detail_rankings_and_seo(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('idol_localizations')->insert([
            ['idol_idx' => 11, 'language_code' => 'ko', 'localized_name' => '별하', 'description' => "한국어 소개\n둘째 줄", 'created_at' => now(), 'updated_at' => now()],
            ['idol_idx' => 11, 'language_code' => 'en', 'localized_name' => 'Stella', 'description' => 'English bio', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $korean = $this->withSession(['locale' => 'ko'])->get(\App\Support\PublicUrl::idol(11))->assertOk()
            ->assertSee('별하')->assertSee('한국어 소개')
            ->assertSee('<meta property="og:title" content="별하 | IDOL RANKING">', false)
            ->assertSee('<meta name="description" content="한국어 소개', false);
        $korean->assertViewHas('seo', fn (array $seo): bool => $seo['title'] === '별하 | IDOL RANKING'
            && str_contains($seo['description'], '한국어 소개'));

        $this->withSession(['locale' => 'ko'])->get('/ranking/idol')->assertOk()->assertSee('별하');
        $this->withSession(['locale' => 'en'])->get('/ranking/idol')->assertOk()->assertSee('Canonical English');
        $this->withSession(['locale' => 'en'])->get(\App\Support\PublicUrl::idol(11))->assertOk()
            ->assertSee('Canonical English')->assertSee('English bio')
            ->assertSee('<meta property="og:title" content="Canonical English | IDOL RANKING">', false)
            ->assertSee('<meta property="og:description" content="English bio">', false);
    }

    public function test_member_fan_post_like_percentile_uses_public_likes_and_assigns_ties_consistently(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('fan_posts')->insert([
            'idx' => 22, 'idol_idx' => 11, 'member_idx' => 2, 'title' => 'Second member post',
            'media_type' => 'image', 'image_path' => 'fan-posts/second.jpg', 'content' => 'Second post',
            'status' => 'published', 'created_at' => now(),
        ]);
        DB::table('fan_post_likes')->insert([
            ['fan_post_idx' => 21, 'member_idx' => 2, 'created_at' => now()],
            ['fan_post_idx' => 21, 'member_idx' => 3, 'created_at' => now()],
            ['fan_post_idx' => 22, 'member_idx' => 1, 'created_at' => now()],
            ['fan_post_idx' => 22, 'member_idx' => 3, 'created_at' => now()],
        ]);

        $ranking = app(\App\Support\PublicRanking::class);

        $this->assertSame(34, $ranking->memberFanPostLikesPercentile(1));
        $this->assertSame(34, $ranking->memberFanPostLikesPercentile(2));
        $this->assertSame(100, $ranking->memberFanPostLikesPercentile(3));
        $this->assertNull($ranking->memberFanPostLikesPercentile(999));
    }

    public function test_idol_names_and_descriptions_are_escaped_in_document_title_and_seo_metadata(): void
    {
        $this->database();
        $this->addRealRecords();
        $unsafeName = '<script>alert(1)</script>';
        $unsafeDescription = '<img src=x onerror=alert(2)>';
        DB::table('idols')->where('idx', 11)->update(['english_name' => $unsafeName]);
        DB::table('idol_localizations')->insert([
            ['idol_idx' => 11, 'language_code' => 'en', 'localized_name' => $unsafeName, 'description' => $unsafeDescription, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $response = $this->withSession(['locale' => 'en'])->get(\App\Support\PublicUrl::idol(11))->assertOk();
        $response->assertSee('<title>&lt;script&gt;alert(1)&lt;/script&gt; | IDOL RANKING</title>', false)
            ->assertSee('<meta property="og:title" content="&lt;script&gt;alert(1)&lt;/script&gt; | IDOL RANKING">', false)
            ->assertSee('<meta name="description" content="&lt;img src=x onerror=alert(2)&gt;">', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<img src=x onerror=alert(2)>', false);
    }

    public function test_localization_fallback_uses_canonical_english_then_legacy_and_legacy_description(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('idol_localizations')->insert([
            ['idol_idx' => 11, 'language_code' => 'ko', 'localized_name' => '별하', 'description' => '한국어 소개', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->withSession(['locale' => 'en'])->get(\App\Support\PublicUrl::idol(11))->assertOk()
            ->assertSee('Canonical English')->assertSee('Legacy description');
        $this->get(\App\Support\PublicUrl::idol(12))->assertOk()->assertSee('Actual Girl');
    }

    public function test_search_matches_localized_names_and_aliases_once_and_excludes_inactive_entities(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('idol_localizations')->insert([
            ['idol_idx' => 11, 'language_code' => 'ko', 'localized_name' => 'Star Alias', 'description' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('idol_name_aliases')->insert([
            ['idol_idx' => 11, 'language_code' => 'en', 'alias_name' => 'Star Alias', 'created_at' => now(), 'updated_at' => now()],
            ['idol_idx' => 11, 'language_code' => 'ko', 'alias_name' => 'Star Alias Official', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->get('/search?q=Star%20Alias&type=idol')->assertOk()
            ->assertViewHas('counts', fn (array $counts): bool => $counts['idol'] === 1)
            ->assertViewHas('idols', fn (array $idols): bool => count($idols) === 1 && $idols[0]['name'] === 'Canonical English');

        DB::table('idols')->where('idx', 11)->update(['status' => 'inactive']);
        $this->get('/search?q=Star%20Alias&type=idol')->assertOk()
            ->assertViewHas('counts', fn (array $counts): bool => $counts['idol'] === 0)
            ->assertViewHas('idols', fn (array $idols): bool => $idols === []);
    }

    public function test_inactive_idols_and_their_public_details_are_not_rendered(): void
    {
        $this->database();
        $this->addRealRecords();
        DB::table('idols')->where('idx', 11)->update(['status' => 'inactive']);

        $this->get('/ranking/idol')->assertOk()->assertDontSee('Canonical English');
        $this->get('/idol/11')->assertRedirect(route('home'));
        $this->get('/fan-post/21')->assertRedirect(route('home'));
    }

    public function test_real_top_voter_avatar_and_nickname_link_to_the_member_page(): void
    {
        $html = view('components.ranking-top-voters', [
            'idolName' => 'Test Idol', 'monthLabel' => '2026.10',
            'voters' => [[
                'member_code' => 'MemberCode04', 'nickname' => 'real_member',
                'country_code' => 'KR', 'image_url' => null, 'bio' => '', 'hearts' => 100,
            ]],
        ])->render();
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $expected = route('member.fan-posts', ['member_code' => 'MemberCode04']);

        $this->assertSame($expected, $xpath->query('//a[contains(@class,"ranking-voter-avatar-link")]')->item(0)->getAttribute('href'));
        $this->assertSame($expected, $xpath->query('//a[contains(@class,"ranking-voter-name-link")]')->item(0)->getAttribute('href'));
        $this->assertSame(asset('images/flags/kr.svg'), $xpath->query('//h3//img[contains(@class,"country-flag")]')->item(0)->getAttribute('src'));
        $this->assertSame(0, $xpath->query('//p/a | //progress/ancestor::a')->length);
    }
}
