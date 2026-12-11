<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FanPostDetailTest extends TestCase
{
    private function database(): void
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('The isolated database tests require pdo_sqlite.');
        }
        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT UNIQUE, email TEXT, nickname TEXT, country_code TEXT, profile_image_path TEXT, heart_balance INTEGER DEFAULT 0, password_hash TEXT, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, favorite_idol_1_idx INTEGER, favorite_idol_2_idx INTEGER, favorite_idol_3_idx INTEGER, status TEXT DEFAULT 'active', deleted_at TEXT, updated_at TEXT)");
        DB::statement("CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT ('test-' || lower(hex(randomblob(8)))), name TEXT, english_name TEXT, agency TEXT, birth_date TEXT, height_cm REAL, weight_kg REAL, blood_type TEXT, position TEXT, sns TEXT, image_path TEXT, content TEXT, gender TEXT DEFAULT 'male', type TEXT DEFAULT 'individual', status TEXT DEFAULT 'active', view_count INTEGER DEFAULT 0)");
        DB::statement("CREATE TABLE idol_debuts (idx INTEGER PRIMARY KEY AUTOINCREMENT, idol_idx INTEGER NOT NULL, country_code TEXT NOT NULL, debut_date TEXT NOT NULL, created_at TEXT, updated_at TEXT, UNIQUE(idol_idx, country_code))");
        DB::statement("CREATE TABLE idol_localizations (idx INTEGER PRIMARY KEY AUTOINCREMENT, idol_idx INTEGER NOT NULL, language_code TEXT NOT NULL, localized_name TEXT, description TEXT, agency TEXT, position TEXT, genre TEXT, leader TEXT, created_at TEXT, updated_at TEXT, UNIQUE(idol_idx, language_code))");
        DB::statement('CREATE TABLE idol_name_aliases (idol_idx INTEGER, alias_name TEXT)');
        DB::statement('CREATE TABLE idol_group_members (individual_idx INTEGER, group_idx INTEGER, PRIMARY KEY (individual_idx, group_idx))');
        DB::statement('CREATE TABLE idol_votes (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER, idol_idx INTEGER, heart_amount INTEGER, request_key TEXT, created_at TEXT)');
        DB::statement("CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY AUTOINCREMENT, fan_post_code TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT ('Fp' || hex(randomblob(5))), idol_idx INTEGER, member_idx INTEGER, actor_member_idx INTEGER, title TEXT, media_type TEXT DEFAULT 'text', language_code TEXT, language_is_auto INTEGER DEFAULT 0, image_path TEXT, is_cover_excluded INTEGER NOT NULL DEFAULT 0, youtube_video_id TEXT, content TEXT, view_count INTEGER DEFAULT 0, status TEXT DEFAULT 'published', queued_at TEXT, published_at TEXT, deleted_at TEXT, created_at TEXT, updated_at TEXT)");
        DB::statement('CREATE TABLE fan_post_tags (idx INTEGER PRIMARY KEY AUTOINCREMENT, fan_post_idx INTEGER, tag TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE fan_post_likes (fan_post_idx INTEGER, member_idx INTEGER, actor_member_idx INTEGER, created_at TEXT, PRIMARY KEY (fan_post_idx, member_idx))');
        DB::statement("CREATE TABLE fan_post_comments (idx INTEGER PRIMARY KEY AUTOINCREMENT, fan_post_idx INTEGER, member_idx INTEGER, actor_member_idx INTEGER, request_key TEXT, content TEXT, language_code TEXT, status TEXT DEFAULT 'published', deleted_at TEXT, created_at TEXT, updated_at TEXT, UNIQUE (actor_member_idx, request_key))");
        DB::statement("CREATE TABLE heart_histories (idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER, amount INTEGER, balance_after INTEGER, reason TEXT, vote_idx INTEGER, comment_idx INTEGER, reversal_of_history_idx INTEGER, operation_key TEXT, actor_member_idx INTEGER, memo TEXT, created_at TEXT, UNIQUE (member_idx, operation_key))");
        DB::statement("CREATE TABLE heart_reward_settings (idx INTEGER PRIMARY KEY AUTOINCREMENT, action_code TEXT UNIQUE, heart_amount INTEGER, min_heart_amount INTEGER NULL, max_heart_amount INTEGER NULL, daily_limit INTEGER DEFAULT 0, is_enabled INTEGER DEFAULT 1)");
        DB::statement("CREATE TABLE fan_post_reports (idx INTEGER PRIMARY KEY AUTOINCREMENT, fan_post_idx INTEGER, member_idx INTEGER, actor_member_idx INTEGER, reason TEXT, details TEXT, status TEXT DEFAULT 'pending', created_at TEXT, updated_at TEXT, UNIQUE (fan_post_idx, member_idx))");
        DB::statement("CREATE TABLE fan_post_comment_reports (idx INTEGER PRIMARY KEY AUTOINCREMENT, comment_idx INTEGER, member_idx INTEGER, actor_member_idx INTEGER, reason TEXT, details TEXT, status TEXT DEFAULT 'pending', created_at TEXT, updated_at TEXT, UNIQUE (comment_idx, member_idx))");
        DB::statement("CREATE TABLE admin_activity_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)");
        DB::statement("CREATE TABLE admin_dummy_activity_requests (idx INTEGER PRIMARY KEY AUTOINCREMENT, actor_member_idx INTEGER, member_idx INTEGER, action_code TEXT, request_key TEXT, payload_hash TEXT, result_type TEXT, result_idx INTEGER, created_at TEXT, completed_at TEXT, updated_at TEXT, UNIQUE(actor_member_idx, action_code, request_key))");
        DB::statement("CREATE TABLE fan_post_translations (idx INTEGER PRIMARY KEY AUTOINCREMENT, fan_post_idx INTEGER, language_code TEXT, translated_title TEXT NOT NULL, translated_content TEXT, source_hash TEXT NOT NULL, created_at TEXT, updated_at TEXT, UNIQUE (fan_post_idx, language_code))");
        DB::statement("CREATE TABLE fan_post_comment_translations (idx INTEGER PRIMARY KEY AUTOINCREMENT, comment_idx INTEGER, language_code TEXT, translated_content TEXT NOT NULL, source_hash TEXT NOT NULL, created_at TEXT, updated_at TEXT, UNIQUE (comment_idx, language_code))");
        DB::table('members')->insert([
            'idx' => 1, 'member_code' => 'memberCodeA1', 'email' => 'member@example.test', 'nickname' => 'member_one', 'country_code' => 'KR',
            'password_hash' => Hash::make('Password1!'),
        ]);
        DB::table('idols')->insert(['idx' => 1, 'name' => 'Demo Idol', 'status' => 'active']);
        DB::table('heart_reward_settings')->insert([
            ['action_code' => 'fan_post_create', 'heart_amount' => 30, 'daily_limit' => 20, 'is_enabled' => 1],
            ['action_code' => 'comment_create', 'heart_amount' => 10, 'daily_limit' => 20, 'is_enabled' => 1],
            ['action_code' => 'fan_post_recommend_received', 'heart_amount' => 1, 'daily_limit' => 100, 'is_enabled' => 1],
        ]);
    }

    public function test_create_uses_shared_idol_search_and_derives_selected_group_category(): void
    {
        $this->database();
        DB::table('idols')->insert(['idx' => 2, 'name' => 'Sample Group', 'type' => 'group', 'gender' => 'female', 'status' => 'active']);
        DB::table('idol_name_aliases')->insert(['idol_idx' => 2, 'alias_name' => 'Group Alias']);
        DB::table('members')->where('idx', 1)->update(['favorite_idol_2_idx' => 1]);

        $this->withSession(['member_idx' => 1])->get('/fan-post/create')->assertOk()
            ->assertViewHas('favoriteIdols', fn (array $favorites) => array_column($favorites, 'idx') === ['1'])
            ->assertSee('data-favorite-heading', false)
            ->assertSee('name="idol_idx"', false)
            ->assertSee('id="fan-post-content"', false)
            ->assertDontSee('id="fan-post-title"', false)
            ->assertSee('id="fan-post-idol-dialog"', false)
            ->assertDontSee('data-idol-category-options', false)
            ->assertDontSee('data-idol-select', false);
        $this->getJson(route('my-page.favorite-idols.search', ['q' => 'Alias']))->assertOk()
            ->assertJsonPath('results.0.idx', '2');

        $this->post('/fan-post', [
            'idol_category' => '', 'idol_idx' => '', 'title' => 'Missing target',
            'media_type' => 'text', 'content' => 'A draft with no target.', 'language_code' => 'en',
        ])->assertSessionHasErrors('idol_category');

        $this->post('/fan-post', [
            'idol_idx' => 2, 'idol_category' => 'boy', 'title' => 'Group story',
            'media_type' => 'text', 'content' => 'A fan post about the group.', 'language_code' => 'en',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('fan_posts', ['idol_idx' => 2, 'title' => 'A fan post about the group.']);

        $this->post('/fan-post', [
            'idol_category' => 'other', 'idol_idx' => 2, 'title' => 'Invalid mixed target',
            'media_type' => 'text', 'content' => 'Rejected.', 'language_code' => 'en',
        ])->assertSessionHasErrors('idol_idx');
    }

    public function test_detail_write_button_preserves_the_group_selection_through_sign_in(): void
    {
        $this->database();
        DB::statement('ALTER TABLE members ADD COLUMN last_login_at TEXT');
        DB::statement('CREATE TABLE member_login_histories (idx INTEGER PRIMARY KEY, member_idx INTEGER, login_type TEXT, result TEXT, ip_address TEXT, user_agent TEXT, failure_reason TEXT, created_at TEXT)');
        DB::table('idols')->insert(['idx' => 2, 'name' => 'Sample Group', 'type' => 'group', 'gender' => 'female']);
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 2, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Group story',
            'content' => 'A post about the group.', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $detail = \App\Support\PublicUrl::fanPost($postIdx);
        $destination = route('fan-post.create', ['idol_idx' => 2], false);
        $guest = $this->get($detail)->assertOk()
            ->assertSeeInOrder(['social-share-trigger', 'data-fan-post-recommend', '</article>', 'fan-detail-write-actions', 'fan-detail-recommend fan-detail-write', 'id="comments"'], false);
        $this->assertSame(1, substr_count($guest->getContent(), 'data-sign-in-return-url="'.$destination.'"'));

        $this->postJson('/login', ['email' => 'member@example.test', 'password' => 'Password1!', 'return_url' => $destination])
            ->assertOk()->assertJsonPath('redirect', $destination);
        $this->get($destination)->assertOk()->assertViewHas('idolCategory', 'girl_group')
            ->assertViewHas('selectedIdolIdx', 2)->assertSee('Sample Group')
            ->assertSee('data-post-idol-open', false)->assertSee('data-post-idol-other-toggle', false);
        $member = $this->get($detail)->assertOk()->assertDontSee('data-sign-in-return-url="'.$destination.'"', false);
        $this->assertSame(1, substr_count($member->getContent(), 'class="fan-detail-recommend fan-detail-write" href="'.$destination.'"'));
        $this->get(route('fan-post.create', ['idol_idx' => 'invalid']))->assertNotFound();
        $this->get(route('fan-post.create', ['idol_idx' => 999]))->assertNotFound();
    }

    public function test_manual_post_without_body_uses_idol_name_and_edit_regenerates_title(): void
    {
        $this->database();
        $this->withSession(['member_idx' => 1])->post('/fan-post', [
            'idol_idx' => 1, 'media_type' => 'youtube',
            'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'language_code' => 'en',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $post = DB::table('fan_posts')->first();
        $this->assertSame('Demo Idol Fan Post', $post->title);
        $this->withSession(['member_idx' => 1])->put('/fan-post/'.$post->idx, [
            'content' => 'An updated concert note.',
        ])->assertRedirect();
        $this->assertSame('An updated concert note.', DB::table('fan_posts')->where('idx', $post->idx)->value('title'));
    }

    private function fanPostJsonLd(int $idx): ?array
    {
        $url = \App\Support\PublicUrl::fanPost($idx);
        $html = $this->get($url)->assertOk()->getContent();
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches);
        foreach ($matches[1] as $json) {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (($data['@type'] ?? null) === 'SocialMediaPosting') {
                $this->assertSame($url, $data['url']);
                $this->assertArrayNotHasKey('comment', $data);

                return $data;
            }
        }

        return null;
    }

    public function test_manual_post_structured_data_uses_body_or_actual_image(): void
    {
        $this->database();
        Storage::fake('public');
        $this->createCommentReportFixture(1, ['content' => "Visible <3 & caption\nSecond line"]);

        $data = $this->fanPostJsonLd(50);
        $this->assertSame('Visible <3 & caption Second line', $data['text']);
        $this->assertArrayNotHasKey('articleBody', $data);
        $this->assertArrayNotHasKey('image', $data);

        DB::table('fan_posts')->where('idx', 50)->update([
            'media_type' => 'image', 'content' => "\u{00A0} ", 'image_path' => 'storage/fan-posts/manual.jpg',
        ]);
        Storage::disk('public')->put('fan-posts/manual.jpg', 'post image');
        $data = $this->fanPostJsonLd(50);
        $this->assertSame(asset('storage/fan-posts/manual.jpg'), $data['image']);
        $this->assertArrayNotHasKey('text', $data);

        Storage::disk('public')->delete('fan-posts/manual.jpg');
        $this->assertNull($this->fanPostJsonLd(50));
        DB::table('fan_posts')->where('idx', 50)->update(['image_path' => 'images/no-image.png']);
        $this->assertNull($this->fanPostJsonLd(50));
    }

    public function test_media_only_youtube_import_uses_verified_source_video_metadata(): void
    {
        $this->database();
        $this->createCommentReportFixture(1, [
            'media_type' => 'youtube', 'content' => null, 'youtube_video_id' => 'aBc123_Ab-d',
            'title' => 'Original music video title',
        ]);
        $this->assertNull($this->fanPostJsonLd(50));

        DB::statement('CREATE TABLE youtube_imports (video_id TEXT PRIMARY KEY, fan_post_idx INTEGER, thumbnail_url TEXT, source_published_at TEXT)');
        DB::table('youtube_imports')->insert([
            'fan_post_idx' => 50,
            'video_id' => 'aBc123_Ab-d', 'thumbnail_url' => 'https://i.ytimg.com/vi/aBc123_Ab-d/hqdefault.jpg',
            'source_published_at' => '2026-10-02 09:30:00',
        ]);
        $data = $this->fanPostJsonLd(50);
        $this->assertArrayNotHasKey('text', $data);
        $this->assertArrayNotHasKey('image', $data);
        $this->assertSame([
            '@type' => 'VideoObject',
            'name' => 'Original music video title',
            'thumbnailUrl' => 'https://i.ytimg.com/vi/aBc123_Ab-d/hqdefault.jpg',
            'uploadDate' => '2026-10-02T09:30:00+00:00',
            'embedUrl' => 'https://www.youtube-nocookie.com/embed/aBc123_Ab-d',
        ], $data['video']);

        DB::table('youtube_imports')->update(['thumbnail_url' => '/relative-thumbnail.jpg']);
        $this->assertNull($this->fanPostJsonLd(50));
        DB::table('fan_posts')->where('idx', 50)->update(['content' => 'The visible YouTube caption']);
        $data = $this->fanPostJsonLd(50);
        $this->assertSame('The visible YouTube caption', $data['text']);
        $this->assertArrayNotHasKey('video', $data);
    }

    public function test_instagram_reel_shows_thumbnail_on_card_and_player_on_detail(): void
    {
        $this->database();
        Storage::fake('public');
        Storage::disk('public')->put('fan-posts/reel-thumb.jpg', 'thumbnail');
        DB::statement('CREATE TABLE instagram_imports (idx INTEGER PRIMARY KEY, fan_post_idx INTEGER, media_type TEXT, shortcode TEXT, permalink TEXT, source_published_at TEXT)');
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1,
            'title' => 'Instagram reel', 'media_type' => 'text', 'content' => 'Reel caption',
            'image_path' => 'storage/fan-posts/reel-thumb.jpg', 'status' => 'published',
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('instagram_imports')->insert(['idx' => 1, 'fan_post_idx' => $postIdx,
            'media_type' => 'VIDEO', 'shortcode' => 'Reel123',
            'permalink' => 'https://www.instagram.com/reel/Reel123/?source=graph', 'source_published_at' => '2026-10-01 08:00:00']);

        $this->get(\App\Support\PublicUrl::fanPost((int) $postIdx))->assertOk()
            ->assertSee('https://www.instagram.com/reel/Reel123/embed/', false)
            ->assertSee('Reel caption');
        $this->get(route('fan-posts.index'))->assertOk()
            ->assertSee('storage/fan-posts/reel-thumb.jpg', false)
            ->assertSee('fan-post-video-play', false);
        $data = $this->fanPostJsonLd($postIdx);
        $this->assertSame('Reel caption', $data['text']);
        $this->assertArrayNotHasKey('image', $data);
        $this->assertSame('https://www.instagram.com/reel/Reel123/embed/', $data['video']['embedUrl']);
        $this->assertSame(asset('storage/fan-posts/reel-thumb.jpg'), $data['video']['thumbnailUrl']);
        $this->assertSame('2026-10-01T08:00:00+00:00', $data['video']['uploadDate']);

        DB::table('fan_posts')->where('idx', $postIdx)->update([
            'content' => \App\Support\InstagramCollector::EMPTY_CAPTION_FALLBACK,
        ]);
        $this->assertArrayNotHasKey('text', $this->fanPostJsonLd($postIdx));
        Storage::disk('public')->delete('fan-posts/reel-thumb.jpg');
        $this->assertNull($this->fanPostJsonLd($postIdx));
    }

    public function test_admin_can_review_hidden_post_body_and_attachments(): void
    {
        $this->database();
        $this->insertOtherMember(2);
        DB::table('members')->where('idx', 2)->update(['member_level' => 10]);
        Storage::fake('public');
        Storage::disk('public')->put('fan-posts/review.jpg', 'image');
        DB::statement('CREATE TABLE instagram_imports (idx INTEGER PRIMARY KEY, fan_post_idx INTEGER, media_type TEXT, shortcode TEXT, permalink TEXT)');

        $idx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1,
            'title' => 'Hidden attachment', 'content' => "Review line\n<script>alert(1)</script>",
            'media_type' => 'image', 'image_path' => 'storage/fan-posts/review.jpg', 'status' => 'hidden',
            'created_at' => '2026-12-05 06:53:28', 'updated_at' => now(),
        ]);
        $url = route('admin.fan-posts.show', $idx);
        $commentRows = [];
        for ($number = 1; $number <= 21; $number++) {
            $commentRows[] = [
                'fan_post_idx' => $idx, 'member_idx' => 1, 'status' => $number === 21 ? 'hidden' : 'published',
                'content' => sprintf('Review comment %02d', $number), 'created_at' => '2026-12-05 07:00:00', 'deleted_at' => null,
            ];
        }
        $commentRows[] = [
            'fan_post_idx' => $idx, 'member_idx' => 1, 'status' => 'published',
            'content' => 'Deleted review comment', 'created_at' => '2026-12-05 07:00:00', 'deleted_at' => now(),
        ];
        DB::table('fan_post_comments')->insert($commentRows);
        $this->withSession(['member_idx' => 1])->get($url)->assertForbidden();
        $this->withSession(['member_idx' => 2])->get($url)->assertOk()
            ->assertSee('storage/fan-posts/review.jpg', false)->assertSee('2026-12-05 15:53 KST')
            ->assertSee("Review line\n<script>alert(1)</script>")->assertDontSee('<script>alert(1)</script>', false)
            ->assertSeeInOrder(['2026-12-05 16:00 KST', '비공개', 'Review comment 21', 'Review comment 20'])
            ->assertDontSee('Review comment 01')->assertDontSee('Deleted review comment')
            ->assertSee('comments_page=2#admin-fan-post-comments', false);
        $this->get($url.'?comments_page=2')->assertOk()->assertSee('Review comment 01')->assertDontSee('Review comment 21');

        DB::table('fan_posts')->where('idx', $idx)->update(['media_type' => 'youtube', 'youtube_video_id' => 'dQw4w9WgXcQ', 'image_path' => null]);
        $this->get($url)->assertOk()->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false);

        DB::table('fan_posts')->where('idx', $idx)->update(['media_type' => 'text', 'youtube_video_id' => null]);
        DB::table('instagram_imports')->insert([
            'fan_post_idx' => $idx, 'media_type' => 'VIDEO', 'shortcode' => 'Reel123',
            'permalink' => 'https://www.instagram.com/reel/Reel123/',
        ]);
        $this->get($url)->assertOk()->assertSee('https://www.instagram.com/reel/Reel123/embed/', false);
    }

    public function test_legacy_title_only_and_distinct_title_body_render_consistently(): void
    {
        $this->database();
        $titleOnly = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1,
            'title' => 'Legacy video title', 'content' => '', 'media_type' => 'youtube',
            'youtube_video_id' => 'abcdefghijk', 'status' => 'published',
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $both = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1,
            'title' => 'Distinct title', 'content' => 'Distinct body', 'media_type' => 'text',
            'status' => 'published', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get(route('fan-posts.index'))->assertOk()
            ->assertSee('Legacy video title')->assertSee('Distinct title')->assertSee('Distinct body');
        $this->get(\App\Support\PublicUrl::fanPost((int) $titleOnly))->assertOk()
            ->assertSee('data-fan-post-content>Legacy video title</div>', false)
            ->assertDontSee('data-fan-post-title', false);
        $this->get(\App\Support\PublicUrl::fanPost((int) $both))->assertOk()
            ->assertSee("Distinct title\n\nDistinct body")
            ->assertDontSee('data-fan-post-title', false);
        $this->assertSame('', DB::table('fan_posts')->where('idx', $titleOnly)->value('content'));
    }

    private function createTranslatableComment(string $content = 'Original comment', ?string $language = 'en'): array
    {
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Public post',
            'language_code' => 'en', 'content' => 'Post body', 'status' => 'published',
        ]);
        $commentIdx = DB::table('fan_post_comments')->insertGetId([
            'fan_post_idx' => $postIdx, 'member_idx' => 1, 'actor_member_idx' => 1,
            'content' => $content, 'language_code' => $language, 'status' => 'published',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$postIdx, $commentIdx];
    }

    private function insertOtherMember(int $idx = 2): void
    {
        DB::table('members')->insert([
            'idx' => $idx, 'member_code' => 'memberCode'.str_pad((string) $idx, 4, '0', STR_PAD_LEFT),
            'email' => 'member'.$idx.'@example.test', 'nickname' => 'member_'.$idx,
        ]);
    }

    public function test_random_dummy_fan_post_reward_is_atomic_attributed_and_idempotent(): void
    {
        $this->database();
        Storage::fake('public');
        DB::table('members')->insert([
            ['idx' => 2, 'member_code' => 'adminCode02', 'email' => 'admin@example.test', 'nickname' => 'Admin', 'country_code' => 'KR', 'profile_image_path' => null, 'heart_balance' => 0, 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active', 'deleted_at' => null],
            ['idx' => 3, 'member_code' => 'dummyCode03', 'email' => 'dummy@example.test', 'nickname' => 'Dummy', 'country_code' => 'KR', 'profile_image_path' => null, 'heart_balance' => 5, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active', 'deleted_at' => null],
        ]);
        $payload = [
            'request_key' => str_repeat('a', 64), 'idol_category' => 'boy', 'idol_idx' => 1, 'title' => 'Random mode post',
            'content' => 'A media post created in random mode.', 'language_code' => 'en', 'media_type' => 'image',
            'image' => UploadedFile::fake()->image('post.png'), 'tags' => 'test',
        ];

        $this->withSession(['member_idx' => 2, 'locale' => 'ja', \App\Support\RandomDummyActivity::SESSION_KEY => true])
            ->post(route('fan-post.store'), $payload)->assertRedirect();
        $post = DB::table('fan_posts')->first();
        $this->assertSame(3, (int) $post->member_idx);
        $this->assertSame(2, (int) $post->actor_member_idx);
        $this->assertSame('ja', $post->language_code);
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 3, 'actor_member_idx' => 2, 'amount' => 30,
            'operation_key' => 'fan_post_reward:'.$post->idx,
        ]);
        $this->assertSame(35, (int) DB::table('members')->where('idx', 3)->value('heart_balance'));

        $this->post(route('fan-post.store'), $payload)->assertRedirect(\App\Support\PublicUrl::fanPost((int) $post->idx));
        $this->assertSame(1, DB::table('fan_posts')->count());
        $this->assertSame(1, DB::table('heart_histories')->where('operation_key', 'fan_post_reward:'.$post->idx)->count());
        $this->assertSame(35, (int) DB::table('members')->where('idx', 3)->value('heart_balance'));
    }

    public function test_admin_manual_post_uses_selected_site_locale(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 2, 'member_code' => 'adminCode02', 'email' => 'admin@example.test',
            'nickname' => 'Admin', 'country_code' => 'KR', 'profile_image_path' => null,
            'heart_balance' => 0, 'member_level' => 10, 'is_dummy' => 0,
            'status' => 'active', 'deleted_at' => null,
        ]);

        $this->withSession(['member_idx' => 2, 'locale' => 'vi'])->post('/fan-post', [
            'idol_category' => 'other', 'media_type' => 'text', 'content' => 'Admin post',
            'language_code' => 'en',
        ])->assertRedirect();

        $this->assertDatabaseHas('fan_posts', [
            'member_idx' => 2, 'actor_member_idx' => 2, 'language_code' => 'vi',
            'language_is_auto' => 0,
        ]);
    }

    public function test_random_dummy_comment_uses_korean_and_gets_only_one_eligible_reward(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 2, 'member_code' => 'adminCode02', 'email' => 'admin@example.test', 'nickname' => 'Admin', 'country_code' => 'KR', 'profile_image_path' => null, 'heart_balance' => 0, 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active', 'deleted_at' => null],
            ['idx' => 3, 'member_code' => 'dummyCode03', 'email' => 'dummy@example.test', 'nickname' => 'Dummy', 'country_code' => 'KR', 'profile_image_path' => null, 'heart_balance' => 5, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active', 'deleted_at' => null],
        ]);
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Public post',
            'language_code' => 'en', 'content' => 'Post body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $payload = ['request_key' => 'random-comment-action-key-01', 'content' => 'A useful comment.', 'language_code' => 'en'];

        $this->withSession(['member_idx' => 2, \App\Support\RandomDummyActivity::SESSION_KEY => true])
            ->postJson(route('fan-post.comments.store', ['idx' => $postIdx]), $payload)
            ->assertCreated()->assertJsonPath('data.reward_recorded', true)->assertJsonPath('data.rewarded_hearts', 10);
        $comment = DB::table('fan_post_comments')->first();
        $this->assertSame(3, (int) $comment->member_idx);
        $this->assertSame(2, (int) $comment->actor_member_idx);
        $this->assertSame('ko', $comment->language_code);
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 3, 'actor_member_idx' => 2, 'amount' => 10,
            'operation_key' => 'comment_reward:'.$comment->idx,
        ]);

        $this->postJson(route('fan-post.comments.store', ['idx' => $postIdx]), $payload)
            ->assertOk()->assertJsonPath('data.reward_recorded', true)->assertJsonPath('data.rewarded_hearts', 10);
        $this->assertSame(1, DB::table('fan_post_comments')->count());
        $this->assertSame(1, DB::table('heart_histories')->where('operation_key', 'comment_reward:'.$comment->idx)->count());

        $this->postJson(route('fan-post.comments.store', ['idx' => $postIdx]), [
            'request_key' => 'random-comment-action-key-02', 'content' => '좋아요', 'language_code' => 'ko',
        ])->assertCreated()->assertJsonPath('data.rewarded_hearts', 0);
        $this->assertDatabaseCount('heart_histories', 1);
    }

    public function test_random_dummy_recommendation_is_attributed_and_keeps_per_member_duplicate_protection(): void
    {
        $this->database();
        DB::table('heart_reward_settings')->insert([
            ['action_code' => 'weekly_likes', 'heart_amount' => 100, 'daily_limit' => 1, 'is_enabled' => 1],
            ['action_code' => 'weekly_mission_bonus', 'heart_amount' => 100, 'daily_limit' => 0, 'is_enabled' => 1],
        ]);
        DB::table('members')->insert([
            ['idx' => 2, 'member_code' => 'adminCode02', 'email' => 'admin@example.test', 'nickname' => 'Admin', 'country_code' => 'KR', 'profile_image_path' => null, 'heart_balance' => 0, 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active', 'deleted_at' => null],
            ['idx' => 3, 'member_code' => 'dummyCode03', 'email' => 'dummy@example.test', 'nickname' => 'Dummy', 'country_code' => 'KR', 'profile_image_path' => null, 'heart_balance' => 5, 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active', 'deleted_at' => null],
        ]);
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Recommendation target',
            'language_code' => 'en', 'content' => 'Post body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['member_idx' => 2, \App\Support\RandomDummyActivity::SESSION_KEY => true])
            ->postJson(route('fan-post.recommendation', ['idx' => $postIdx]), ['request_key' => str_repeat('b', 64)])
            ->assertOk()->assertJsonPath('data.recommendations', 1);
        $this->assertDatabaseHas('fan_post_likes', [
            'fan_post_idx' => $postIdx, 'member_idx' => 3, 'actor_member_idx' => 2,
        ]);
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 1, 'amount' => 1,
            'operation_key' => 'fan_post_recommend_received:'.$postIdx.':3',
        ]);

        $this->postJson(route('fan-post.recommendation', ['idx' => $postIdx]), ['request_key' => str_repeat('b', 64)])
            ->assertOk()->assertJsonPath('data.recommendations', 1);
        $this->assertSame(1, DB::table('admin_dummy_activity_requests')->where('action_code', 'fan_post_recommend')->count());
        $this->assertSame(1, DB::table('fan_post_likes')->count());
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'fan_post_recommend_received')->count());

        $this->postJson(route('fan-post.recommendation', ['idx' => $postIdx]), ['request_key' => str_repeat('c', 64)])
            ->assertOk()->assertJsonPath('data.recommendations', 1);
        $this->assertSame(1, DB::table('fan_post_likes')->count());
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'fan_post_recommend_received')->count());
        $this->assertSame(2, DB::table('admin_dummy_activity_requests')->where('action_code', 'fan_post_recommend')->count());
        $this->assertDatabaseHas('members', ['idx' => 3, 'heart_balance' => 205]);
        $this->assertDatabaseHas('members', ['idx' => 2, 'heart_balance' => 0]);
        $this->assertDatabaseHas('heart_histories', ['member_idx' => 3, 'actor_member_idx' => 2, 'reason' => 'weekly_likes', 'amount' => 100]);
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'weekly_mission_bonus')->count());
    }

    public function test_weekly_missions_use_the_same_rewards_for_each_account_mode(): void
    {
        $this->database();
        DB::table('heart_reward_settings')->insert([
            ['action_code' => 'weekly_likes', 'heart_amount' => 100, 'daily_limit' => 1, 'is_enabled' => 1],
            ['action_code' => 'weekly_mission_bonus', 'heart_amount' => 100, 'daily_limit' => 0, 'is_enabled' => 1],
        ]);
        foreach ([2 => [10, 0], 3 => [1, 1], 4 => [1, 1], 5 => [1, 0]] as $idx => [$level, $dummy]) {
            DB::table('members')->insert([
                'idx' => $idx, 'member_code' => 'WeeklyMember'.$idx, 'email' => "weekly$idx@example.test",
                'nickname' => 'Weekly '.$idx, 'country_code' => 'KR', 'heart_balance' => 0,
                'member_level' => $level, 'is_dummy' => $dummy, 'status' => 'active',
            ]);
        }
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Weekly target',
            'language_code' => 'en', 'content' => 'Post body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $route = route('fan-post.recommendation', ['idx' => $postIdx]);
        foreach ([[5, 5], [3, 3], [2, 2], [2, 4]] as [$actor, $member]) {
            $this->flushSession();
            $this->withSession([
                'member_idx' => $actor,
                \App\Http\Middleware\ResolveActivityMember::MODE_ACTOR_SESSION_KEY => $actor,
                \App\Http\Middleware\ResolveActivityMember::MODE_ENABLED_SESSION_KEY => $actor !== $member,
                \App\Http\Middleware\ResolveActivityMember::SESSION_KEY => $member,
            ]);
            $this->postJson($route)->assertOk();
            $this->postJson($route)->assertOk();
            $this->assertDatabaseHas('members', ['idx' => $member, 'heart_balance' => 200]);
            foreach (['weekly_likes' => 100, 'weekly_mission_bonus' => 100] as $reason => $amount) {
                $this->assertSame(1, DB::table('heart_histories')->where([
                    'member_idx' => $member, 'actor_member_idx' => $actor, 'reason' => $reason, 'amount' => $amount,
                ])->count());
            }
            $state = app(\App\Support\WeeklyMission::class)->state($member);
            $this->assertSame(1, $state['rows']['weekly_likes']['progress']);
            $this->assertTrue($state['bonus_paid']);
        }
    }

    public function test_detail_shows_the_associated_monthly_ranking_card_for_guests(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-08-15 12:00:00', 'UTC'));
        $this->database();
        DB::table('idols')->where('idx', 1)->update(['slug' => 'demo-idol']);
        DB::table('idols')->insert([
            'idx' => 2, 'slug' => 'demo-group', 'name' => 'Original Group Name',
            'english_name' => 'Demo Group', 'type' => 'group',
        ]);
        DB::table('idol_localizations')->insert(['idol_idx' => 2, 'language_code' => 'ko', 'localized_name' => '데모 그룹']);
        DB::table('idols')->insert(['idx' => 3, 'slug' => 'ranking-leader', 'name' => 'Ranking Leader', 'type' => 'individual']);
        DB::table('idol_votes')->insert([
            ['idol_idx' => 1, 'member_idx' => 1, 'heart_amount' => 25, 'created_at' => now('UTC')->subSecond()],
            ['idol_idx' => 3, 'member_idx' => 1, 'heart_amount' => 100, 'created_at' => now('UTC')->subSecond()],
        ]);

        $urls = [];
        foreach ([1, 2, null] as $idolIdx) {
            $idx = DB::table('fan_posts')->insertGetId([
                'idol_idx' => $idolIdx, 'member_idx' => 1, 'title' => 'Post', 'content' => 'Post body',
                'status' => 'published', 'created_at' => now(),
            ]);
            $urls[] = \App\Support\PublicUrl::fanPost((int) $idx);
        }
        [$idolPost, $groupPost, $unassociatedPost] = $urls;

        $this->withSession(['locale' => 'en'])->get($idolPost)->assertOk()
            ->assertViewHas('idolRankingCard', fn (array $card) => $card['rank'] === 2 && $card['leaderHearts'] === 100
                && $card['idol']['hearts'] === 25 && $card['idol']['posts'] === 1)
            ->assertSee('class="idol-ranking-media" href="'.route('idol.show', ['slug' => 'demo-idol']).'"', false)
            ->assertSee('data-vote-name="Demo Idol"', false);
        $this->get($groupPost)->assertOk()->assertSee('data-vote-name="Demo Group"', false);
        $this->withSession(['locale' => 'ko'])->get($groupPost)->assertOk()
            ->assertSee('class="idol-ranking-media" href="'.route('group.show', ['slug' => 'demo-group']).'"', false)
            ->assertSee('data-vote-name="데모 그룹"', false);
        $this->get($unassociatedPost)->assertOk()->assertDontSee('fan-detail-ranking', false);

        DB::table('idols')->where('idx', 2)->update(['status' => 'inactive']);
        $this->get($groupPost)->assertRedirect(route('home'))->assertDontSee('fan-detail-ranking', false);
    }

    public function test_detail_main_image_opens_only_an_available_original_image_in_a_new_tab(): void
    {
        $this->database();
        Storage::fake('public');
        Storage::disk('public')->put('fan-posts/full-resolution.png', 'image-bytes');
        $withImageIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Image post',
            'media_type' => 'image', 'image_path' => 'storage/fan-posts/full-resolution.png',
            'content' => 'Full size upload', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get(\App\Support\PublicUrl::fanPost((int) $withImageIdx))->assertOk()
            ->assertSee('class="fan-detail-image-link" href="'.e(asset('storage/fan-posts/full-resolution.png')).'" target="_blank" rel="noopener noreferrer"', false);

        $withoutImageIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Missing image post',
            'media_type' => 'image', 'image_path' => 'storage/fan-posts/missing.png',
            'content' => 'Missing upload', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->get(\App\Support\PublicUrl::fanPost((int) $withoutImageIdx))->assertOk()
            ->assertDontSee('class="fan-detail-image-link"', false);
    }

    public function test_comment_translation_uses_valid_cache_without_calling_google(): void
    {
        $this->database();
        Http::fake();
        [$postIdx, $commentIdx] = $this->createTranslatableComment("  Original\ncomment  ");
        DB::table('fan_post_comment_translations')->insert([
            'comment_idx' => $commentIdx, 'language_code' => 'ko', 'translated_content' => '캐시??번역',
            'source_hash' => hash('sha256', "  Original\ncomment  "), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
            'idx' => $postIdx, 'commentIdx' => $commentIdx, 'language' => 'ko',
        ]))->assertOk()->assertJsonPath('data.content', '캐시??번역');
        Http::assertNothingSent();
    }

    public function test_comment_translation_returns_original_when_source_matches_target(): void
    {
        $this->database();
        Http::fake();
        [$postIdx, $commentIdx] = $this->createTranslatableComment("  Original\ntext  ", 'ko');

        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
            'idx' => $postIdx, 'commentIdx' => $commentIdx, 'language' => 'ko',
        ]))->assertOk()->assertJsonPath('data.content', "  Original\ntext  ");
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('fan_post_comment_translations')->count());
    }

    public function test_comment_translation_generates_and_caches_plain_text_using_exact_source_hash(): void
    {
        $this->database();
        Config::set('services.google_translate.api_key', 'test-secret-key');
        $source = "  Original\ncomment  ";
        [$postIdx, $commentIdx] = $this->createTranslatableComment($source);
        Http::fake(['*translation.googleapis.com/language/translate/v2*' => Http::response([
            'data' => ['translations' => [['translatedText' => '<b>Translated</b>']]],
        ])]);

        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
            'idx' => $postIdx, 'commentIdx' => $commentIdx, 'language' => 'ko',
        ]))->assertOk()->assertJsonPath('data.content', '<b>Translated</b>');

        Http::assertSent(fn ($request) => $request['q'] === [$source]
            && $request['source'] === 'en' && $request['target'] === 'ko' && $request['format'] === 'text');
        $this->assertDatabaseHas('fan_post_comment_translations', [
            'comment_idx' => $commentIdx,
            'language_code' => 'ko',
            'translated_content' => '<b>Translated</b>',
            'source_hash' => hash('sha256', $source),
        ]);
    }

    public function test_comment_translation_ignores_stale_cache_and_does_not_save_after_source_edit(): void
    {
        $this->database();
        Config::set('services.google_translate.api_key', 'test-secret-key');
        [$postIdx, $commentIdx] = $this->createTranslatableComment('Before edit');
        DB::table('fan_post_comment_translations')->insert([
            'comment_idx' => $commentIdx, 'language_code' => 'ko', 'translated_content' => 'Stale translation',
            'source_hash' => hash('sha256', 'Old source'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake(function () use ($commentIdx) {
            DB::table('fan_post_comments')->where('idx', $commentIdx)->update(['content' => 'Edited during request']);

            return Http::response(['data' => ['translations' => [['translatedText' => 'New translation']]]]);
        });

        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
            'idx' => $postIdx, 'commentIdx' => $commentIdx, 'language' => 'ko',
        ]))->assertStatus(503)->assertJsonPath('code', 'translation_error');
        $this->assertSame('Stale translation', DB::table('fan_post_comment_translations')->where('comment_idx', $commentIdx)->value('translated_content'));
    }

    public function test_comment_translation_handles_api_failure_and_missing_key_without_saving(): void
    {
        $this->database();
        Config::set('services.google_translate.api_key', 'test-secret-key');
        [$postIdx, $commentIdx] = $this->createTranslatableComment();
        Http::fake(['*translation.googleapis.com/language/translate/v2*' => Http::response(['error' => ['code' => 403]], 403)]);

        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
            'idx' => $postIdx, 'commentIdx' => $commentIdx, 'language' => 'ko',
        ]))->assertStatus(503)->assertJsonPath('code', 'translation_error');
        $this->assertSame(0, DB::table('fan_post_comment_translations')->count());

        Config::set('services.google_translate.api_key', null);
        Http::fake();
        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
            'idx' => $postIdx, 'commentIdx' => $commentIdx, 'language' => 'ko',
        ]))->assertStatus(503)->assertJsonPath('code', 'translation_error');
        Http::assertNothingSent();
    }

    public function test_comment_translation_rejects_unknown_language_invalid_target_and_hidden_comments(): void
    {
        $this->database();
        Http::fake();
        [$postIdx, $unknownCommentIdx] = $this->createTranslatableComment('Unknown language', null);
        [$secondPostIdx, $hiddenCommentIdx] = $this->createTranslatableComment('Hidden comment');
        DB::table('fan_post_comments')->where('idx', $hiddenCommentIdx)->update(['status' => 'hidden', 'deleted_at' => now()]);
        [$hiddenPostIdx, $hiddenPostCommentIdx] = $this->createTranslatableComment('On hidden post');
        DB::table('fan_posts')->where('idx', $hiddenPostIdx)->update(['status' => 'hidden']);
        DB::table('members')->insert([
            'idx' => 2, 'member_code' => 'memberCodeB2', 'email' => 'inactive@example.test',
            'nickname' => 'inactive_member', 'password_hash' => Hash::make('Password1!'), 'status' => 'inactive',
        ]);
        $inactiveAuthorCommentIdx = DB::table('fan_post_comments')->insertGetId([
            'fan_post_idx' => $postIdx, 'member_idx' => 2, 'actor_member_idx' => 2,
            'content' => 'Hidden author comment', 'language_code' => 'en', 'status' => 'published',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
            'idx' => $postIdx, 'commentIdx' => $unknownCommentIdx, 'language' => 'ko',
        ]))->assertNotFound()->assertJsonPath('code', 'translation_unavailable');
        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
            'idx' => $secondPostIdx, 'commentIdx' => $hiddenCommentIdx, 'language' => 'ko',
        ]))->assertNotFound()->assertJsonPath('code', 'comment_not_found');
        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
            'idx' => $hiddenPostIdx, 'commentIdx' => $hiddenPostCommentIdx, 'language' => 'ko',
        ]))->assertNotFound()->assertJsonPath('code', 'comment_not_found');
        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
            'idx' => $postIdx, 'commentIdx' => $inactiveAuthorCommentIdx, 'language' => 'ko',
        ]))->assertNotFound()->assertJsonPath('code', 'comment_not_found');
        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
            'idx' => $postIdx, 'commentIdx' => $unknownCommentIdx, 'language' => 'fr',
        ]))->assertUnprocessable()->assertJsonPath('code', 'translation_target_invalid');
        Http::assertNothingSent();
    }

    public function test_comment_translation_lock_contention_returns_retryable_response_without_google_call(): void
    {
        $this->database();
        Http::fake();
        [$postIdx, $commentIdx] = $this->createTranslatableComment();
        $sourceHash = hash('sha256', 'Original comment');
        $lock = Cache::lock('fan-post-comment-translation:'.hash('sha256', $commentIdx.'|ko|'.$sourceHash), 60);
        $this->assertTrue($lock->get());

        try {
            $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.comments.translation', [
                'idx' => $postIdx, 'commentIdx' => $commentIdx, 'language' => 'ko',
            ]))->assertStatus(503)->assertJsonPath('code', 'translation_retry');
        } finally {
            $lock->release();
        }
        Http::assertNothingSent();
    }

    public function test_comment_translation_control_is_rendered_only_for_known_foreign_source_language(): void
    {
        $this->database();
        [$postIdx, $knownCommentIdx] = $this->createTranslatableComment('English source', 'en');
        $unknownCommentIdx = DB::table('fan_post_comments')->insertGetId([
            'fan_post_idx' => $postIdx, 'member_idx' => 1, 'actor_member_idx' => 1,
            'content' => 'Unknown source', 'language_code' => null, 'status' => 'published',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->withSession(['locale' => 'ko'])->get(\App\Support\PublicUrl::fanPost((int) $postIdx))->assertOk();
        $response->assertSee(route('fan-post.comments.translation', ['idx' => $postIdx, 'commentIdx' => $knownCommentIdx]), false)
            ->assertDontSee(route('fan-post.comments.translation', ['idx' => $postIdx, 'commentIdx' => $unknownCommentIdx]), false);
        $document = new DOMDocument();
        @$document->loadHTML($response->getContent());
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query('//div[@data-fan-post-translation]/button[@data-translation-toggle]')->length);
        $this->assertSame(0, $xpath->query('//div[contains(@class, "fan-detail-main")]//h1')->length);
        $this->assertSame(1, $xpath->query('//p[contains(@class, "fan-post-comment-body")][.//span and .//button[@data-comment-translation-toggle]]')->length);
        $this->assertStringContainsString('comment.textContent = translated;', file_get_contents(resource_path('js/fan-post-comment-translation.js')));
    }

    public function test_other_fan_post_has_no_idol_and_keeps_detail_edit_reward_and_image_isolation(): void
    {
        $this->database();
        $this->withSession(['member_idx' => 1])->post('/fan-post', [
            'idol_category' => 'other', 'title' => 'Other community story',
            'media_type' => 'youtube', 'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ])->assertRedirect();

        $post = DB::table('fan_posts')->first();
        $this->assertNull($post->idol_idx);
        DB::table('fan_post_likes')->insert(['fan_post_idx' => $post->idx, 'member_idx' => 1, 'actor_member_idx' => 1, 'created_at' => now()]);
        $this->assertDatabaseHas('heart_histories', ['operation_key' => 'fan_post_reward:'.$post->idx]);
        $this->get('/fan-posts?category=other')->assertOk()
            ->assertSee('href="'.e(\App\Support\PublicUrl::fanPost((int) $post->idx, [
                'list' => 'all', 'category' => 'other', 'sort' => 'latest', 'posts_page' => 1,
            ])).'"', false);
        $this->assertSame([], app(\App\Support\PublicFanPostList::class)->forIdol(1, 'liked'));
        $this->get(\App\Support\PublicUrl::fanPost((int) $post->idx))->assertOk()->assertSee('Fan Post');
        $this->withSession(['member_idx' => 1])->get(route('fan-post.edit', ['idx' => $post->idx]))->assertOk();
        $this->withSession(['member_idx' => 1])->put('/fan-post/'.$post->idx, [
            'title' => 'Edited other story', 'content' => 'Updated content',
        ])->assertRedirect();
        $this->assertSame('Updated content', DB::table('fan_posts')->value('title'));
        $this->assertSame([], app(\App\Support\PublicRanking::class)->popularImages(1, 3));
    }

    public function test_other_rejects_idol_association_and_existing_category_requires_matching_idol(): void
    {
        $this->database();
        $base = ['title' => 'Category validation', 'media_type' => 'text', 'content' => 'Story'];
        $this->withSession(['member_idx' => 1])->post('/fan-post', $base + [
            'idol_category' => 'other', 'idol_idx' => 1,
        ])->assertSessionHasErrors('idol_idx');
        $this->withSession(['member_idx' => 1])->post('/fan-post', $base + [
            'idol_category' => 'boy',
        ])->assertSessionHasErrors('idol_idx');
        $this->assertSame(0, DB::table('fan_posts')->count());
    }

    public function test_manual_posts_use_selected_site_locale_and_preserve_it_when_edited(): void
    {
        $this->database();
        Http::fake();
        $english = 'This is a longer English sentence about music and the artists performing today. Fans enjoyed the performance together.';
        $this->withSession(['member_idx' => 1, 'locale' => 'ja'])->get('/fan-post/create')->assertOk()
            ->assertSee('id="fan-post-language"', false)->assertSee('(JA)', false);

        $this->post('/fan-post', [
            'idol_category' => 'other', 'title' => 'Auto language post',
            'media_type' => 'text', 'content' => $english, 'language_code' => 'auto',
        ])->assertRedirect();
        $auto = DB::table('fan_posts')->orderBy('idx')->first();
        $this->assertSame('ja', $auto->language_code);
        $this->assertSame(0, (int) $auto->language_is_auto);
        $this->get('/fan-posts')->assertOk()
            ->assertSee('class="fan-post-card-language-badge" title="JA" aria-label="JA">JA</span>', false);

        $this->withSession(['member_idx' => 1, 'locale' => 'pt-BR'])->post('/fan-post', [
            'idol_category' => 'other', 'title' => 'Explicit language post',
            'media_type' => 'text', 'content' => $english, 'language_code' => 'en',
        ])->assertRedirect();
        $explicit = DB::table('fan_posts')->orderByDesc('idx')->first();
        $this->assertSame('pt-BR', $explicit->language_code);

        $this->withSession(['member_idx' => 1])->put('/fan-post/'.$explicit->idx, [
            'title' => 'Explicit language post', 'content' => 'Updated English body with many clear words about today and tomorrow.',
        ])->assertRedirect();
        $this->assertSame('pt-BR', DB::table('fan_posts')->where('idx', $explicit->idx)->value('language_code'));

        $this->withSession(['member_idx' => 1])->put('/fan-post/'.$auto->idx, [
            'title' => 'Auto language post',
            'content' => '오늘 무대에서 정말 멋진 공연을 보여줬어요. 많은 팬들이 함께 노래를 부르며 즐거운 시간을 보냈습니다.',
        ])->assertRedirect();
        $this->assertSame('ja', DB::table('fan_posts')->where('idx', $auto->idx)->value('language_code'));
        $this->assertSame(0, (int) DB::table('fan_posts')->where('idx', $auto->idx)->value('language_is_auto'));
        Http::assertNothingSent();
    }

    public function test_editing_an_import_keeps_its_language_badge_when_text_is_too_short_to_detect(): void
    {
        $this->database();
        Http::fake();
        $this->createCommentReportFixture(1, ['language_code' => 'es', 'language_is_auto' => 1]);
        DB::statement('CREATE TABLE youtube_imports (fan_post_idx INTEGER)');
        DB::table('youtube_imports')->insert(['fan_post_idx' => 50]);

        $this->withSession(['member_idx' => 1])->put('/fan-post/50', [
            'title' => 'Edited import',
            'content' => 'Hello',
        ])->assertRedirect();

        $this->assertDatabaseHas('fan_posts', ['idx' => 50, 'language_code' => 'es', 'content' => 'Hello']);
        $this->get('/fan-posts')->assertOk()
            ->assertSee('class="fan-post-card-language-badge" title="ES" aria-label="ES">ES</span>', false);
        Http::assertNothingSent();
    }

    public function test_authenticated_member_can_create_a_youtube_fan_post(): void
    {
        $this->database();

        $response = $this->withSession(['member_idx' => 1])->post('/fan-post', [
            'idol_category' => 'boy', 'idol_idx' => 1,
            'title' => 'A new fan post',
            'content' => 'A thoughtful post for this idol.',
            'media_type' => 'youtube',
            'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'tags' => 'concert,comeback',
        ]);

        $post = DB::table('fan_posts')->first();
        $response->assertRedirect(\App\Support\PublicUrl::fanPost((int) $post->idx));
        $response->assertSessionHas('global_notification.message', 'Fan Post created! +30 Hearts');
        $this->assertSame(1, $post->member_idx);
        $this->assertSame(1, $post->actor_member_idx);
        $this->assertSame('dQw4w9WgXcQ', $post->youtube_video_id);
        $this->assertSame('youtube', $post->media_type);
        $this->assertSame('en', $post->language_code);
        $this->assertNull($post->image_path);
        $this->assertSame(['concert', 'comeback'], DB::table('fan_post_tags')->orderBy('idx')->pluck('tag')->all());
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 1, 'amount' => 30, 'reason' => 'fan_post_reward',
            'operation_key' => 'fan_post_reward:'.$post->idx,
        ]);
        $this->get(\App\Support\PublicUrl::fanPost((int) $post->idx))->assertOk()
            ->assertSee('Fan Post')->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertDontSee('data-fan-post-translation', false);

        $this->withSession(['member_idx' => 1])->put('/fan-post/'.$post->idx, [
            'idol_idx' => 1, 'title' => 'Text only now', 'content' => 'No media remains.',
            'media_type' => 'text', 'tags' => '',
        ])->assertSessionHasErrors('media_type');
        $post = DB::table('fan_posts')->where('idx', $post->idx)->first();
        $this->assertSame('youtube', $post->media_type);
        $this->assertSame('en', $post->language_code, 'Editing without a language change preserves the original language.');
        $this->assertNull($post->image_path);

        $this->withSession(['member_idx' => 1])->put('/fan-post/'.$post->idx, [
            'idol_idx' => 1, 'title' => 'Shorts now', 'content' => 'A Shorts video.',
            'media_type' => 'youtube', 'youtube_url' => 'https://www.youtube.com/watch?v=abcdefghijk', 'tags' => '',
        ])->assertSessionHasErrors('media_type');
        $this->withSession(['member_idx' => 1])->put('/fan-post/'.$post->idx, [
            'title' => 'Edited video post', 'content' => 'The video remains attached.',
        ])->assertRedirect(\App\Support\PublicUrl::fanPost((int) $post->idx));
        $post = DB::table('fan_posts')->where('idx', $post->idx)->first();
        $this->assertSame('youtube', $post->media_type);
        $this->assertNull($post->image_path);
        $this->assertSame('dQw4w9WgXcQ', $post->youtube_video_id);
        $this->assertSame('The video remains attached.', $post->title);
        $this->assertSame(['concert', 'comeback'], DB::table('fan_post_tags')->where('fan_post_idx', $post->idx)->orderBy('idx')->pluck('tag')->all());
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'fan_post_reward')->count());
    }

    public function test_fan_post_accepts_content_or_youtube_media_and_rejects_neither(): void
    {
        $this->database();
        $base = ['idol_category' => 'boy', 'idol_idx' => 1, 'title' => 'Media or content'];

        $this->withSession(['member_idx' => 1, 'locale' => 'th'])->post('/fan-post', $base + [
            'media_type' => 'youtube', 'youtube_url' => 'https://www.youtube.com/shorts/dQw4w9WgXcQ',
        ])->assertRedirect();
        $video = DB::table('fan_posts')->where('media_type', 'youtube')->first();
        $this->assertNotNull($video);
        $this->assertNull($video->content);
        $this->assertSame('dQw4w9WgXcQ', $video->youtube_video_id);
        $this->assertSame('th', $video->language_code);

        Storage::fake('public');
        $this->withSession(['member_idx' => 1])->post('/fan-post', $base + [
            'media_type' => 'image', 'image' => UploadedFile::fake()->image('post.jpg'),
        ])->assertRedirect();
        $image = DB::table('fan_posts')->where('media_type', 'image')->first();
        $this->assertNotNull($image);
        $this->assertNull($image->content);
        $this->assertNotNull($image->image_path);
        $this->assertSame('th', $image->language_code);

        $this->withSession(['member_idx' => 1])->post('/fan-post', $base + [
            'media_type' => 'text', 'content' => 'Text without media',
        ])->assertRedirect();
        $this->assertDatabaseHas('fan_posts', ['media_type' => 'text', 'content' => 'Text without media', 'language_code' => 'th']);
        $this->get('/fan-posts')->assertOk()->assertSee('aria-label="TH">TH</span>', false);

        $this->withSession(['member_idx' => 1])->post('/fan-post', $base + [
            'media_type' => 'text',
        ])->assertSessionHasErrors('content');

        $this->withSession(['member_idx' => 1])->put('/fan-post/'.$video->idx, [
            'title' => 'Updated media only', 'content' => '',
        ])->assertRedirect();
        $this->assertDatabaseHas('fan_posts', ['idx' => $video->idx, 'content' => null]);
    }

    public function test_fan_post_reward_failure_is_logged_and_post_remains_saved(): void
    {
        $this->database();
        Log::spy();
        DB::statement("CREATE TRIGGER fail_fan_post_reward BEFORE INSERT ON heart_histories
            WHEN NEW.reason = 'fan_post_reward'
            BEGIN SELECT RAISE(ABORT, 'simulated fan post reward failure'); END");

        $this->withSession(['member_idx' => 1])->post('/fan-post', [
            'idol_category' => 'boy', 'idol_idx' => 1, 'title' => 'Saved without optional reward', 'content' => 'The post must remain available.',
            'media_type' => 'youtube', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ', 'tags' => 'saved',
        ])->assertRedirect();

        $post = DB::table('fan_posts')->where('content', 'The post must remain available.')->first();
        $this->assertNotNull($post);
        $this->assertSame(['saved'], DB::table('fan_post_tags')->where('fan_post_idx', $post->idx)->pluck('tag')->all());
        $this->assertSame(0, DB::table('heart_histories')->count());
        $this->assertSame(0, (int) DB::table('members')->where('idx', 1)->value('heart_balance'));

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) use ($post): bool {
            return $message === 'Automatic Heart reward processing failed.'
                && $context['reward_action'] === 'fan_post_create'
                && $context['recipient_member_id'] === 1
                && $context['actor_member_id'] === 1
                && $context['fan_post_id'] === (int) $post->idx
                && $context['comment_id'] === null
                && $context['operation_key'] === 'fan_post_reward:'.$post->idx
                && $context['exception_class'] === \Illuminate\Database\QueryException::class
                && str_contains($context['exception_message'], 'simulated fan post reward failure');
        });
    }

    public function test_japanese_content_badge_is_language_only_and_author_flag_precedes_nickname(): void
    {
        $this->database();
        app()->setLocale('en');
        $idx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => '?ζ?�沃?�겗?뺟㉮',
            'language_code' => 'ja', 'media_type' => 'text', 'content' => 'Original text',
            'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get(\App\Support\PublicUrl::fanPost((int) $idx))->assertOk()
            ->assertSee('title="JA" aria-label="JA"', false)
            ->assertDontSee('title="South Korea · JA"', false)
            ->assertSee('src="'.asset('images/flags/kr.svg').'"', false)
            ->assertSee('data-fan-post-translation', false);
    }

    public function test_comment_author_flag_uses_the_comment_members_country_code(): void
    {
        $this->database();
        [$postIdx] = $this->createTranslatableComment('Comment with member flag');

        $response = $this->get(\App\Support\PublicUrl::fanPost((int) $postIdx))->assertOk();
        $document = new DOMDocument();
        $previousErrorMode = libxml_use_internal_errors(true);
        $document->loadHTML($response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorMode);
        $xpath = new DOMXPath($document);
        $authorLinks = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " fan-detail-author-name ")]');

        $this->assertSame(2, $authorLinks->length);
        $commentAuthor = $authorLinks->item(1);
        $this->assertSame('member_one', trim($commentAuthor->textContent));
        $this->assertSame(asset('images/flags/kr.svg'), $xpath->query('.//img[contains(@class, "country-flag")]', $commentAuthor)->item(0)->getAttribute('src'));
        $flag = $xpath->query('.//img[contains(@class, "country-flag")]', $commentAuthor)->item(0);
        $this->assertSame('18', $flag->getAttribute('width'));
        $this->assertSame('13', $flag->getAttribute('height'));
        $stylesheet = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.fan-detail-comment-list img:not(.country-flag) { width: 38px; height: 38px;', $stylesheet);
    }

    public function test_cached_translation_is_returned_only_when_the_source_hash_matches(): void
    {
        $this->database();
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Original title',
            'language_code' => 'en', 'media_type' => 'text', 'content' => 'Original content',
            'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('fan_post_translations')->insert([
            'fan_post_idx' => $postIdx, 'language_code' => 'ko', 'translated_title' => '踰덉�???�ぉ',
            'translated_content' => '踰덉�?蹂몃Ц',
            'source_hash' => \App\Support\FanPostSourceHash::make('Original title', 'Original content'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['locale' => 'ko'])->get(route('fan-post.translation', ['idx' => $postIdx, 'language' => 'ko']))
            ->assertOk()->assertJsonPath('data.title', '踰덉�???�ぉ')->assertJsonPath('data.content', '踰덉�?蹂몃Ц');
        $this->assertDatabaseHas('fan_posts', ['idx' => $postIdx, 'title' => 'Original title', 'content' => 'Original content']);
        $this->assertSame(0, (int) DB::table('fan_posts')->where('idx', $postIdx)->value('view_count'));

        DB::table('fan_posts')->where('idx', $postIdx)->update(['content' => 'Updated original content']);
        Config::set('services.google_translate.api_key', 'test-secret-key');
        Http::fake(['*translation.googleapis.com/language/translate/v2*' => Http::response([
            'data' => ['translations' => [
                ['translatedText' => 'Updated translated title'],
                ['translatedText' => 'Updated translated content'],
            ]],
        ])]);
        $this->withSession(['locale' => 'ko'])->get(route('fan-post.translation', ['idx' => $postIdx, 'language' => 'ko']))
            ->assertOk()->assertJsonPath('data.content', 'Updated translated content');
        $this->assertDatabaseHas('fan_post_translations', [
            'fan_post_idx' => $postIdx,
            'source_hash' => \App\Support\FanPostSourceHash::make('Original title', 'Updated original content'),
        ]);
    }

    public function test_translation_endpoint_rejects_non_ui_targets_and_non_public_posts(): void
    {
        $this->database();
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Public title',
            'language_code' => 'en', 'media_type' => 'text', 'content' => 'Public content',
            'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['locale' => 'ko'])->get(route('fan-post.translation', ['idx' => $postIdx, 'language' => 'fr']))
            ->assertUnprocessable()->assertJsonPath('code', 'translation_target_invalid');
        $this->getJson(route('fan-post.translation', ['idx' => $postIdx, 'language' => 'en']))
            ->assertOk()->assertJsonPath('data.title', 'Public title')->assertSessionHas('locale', 'ko');

        DB::table('fan_posts')->where('idx', $postIdx)->update(['status' => 'hidden']);
        $this->withSession(['locale' => 'ko'])->get(route('fan-post.translation', ['idx' => $postIdx, 'language' => 'ko']))
            ->assertNotFound()->assertJsonPath('code', 'fan_post_not_found');
    }

    public function test_translation_cache_hit_does_not_call_google(): void
    {
        $this->database();
        Http::fake();
        Config::set('services.google_translate.api_key', 'test-secret-key');
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Cached title',
            'language_code' => 'en', 'content' => 'Cached body', 'status' => 'published',
        ]);
        DB::table('fan_post_translations')->insert([
            'fan_post_idx' => $postIdx, 'language_code' => 'ko', 'translated_title' => '???λ�???�ぉ',
            'translated_content' => '???λ�?蹂몃Ц',
            'source_hash' => \App\Support\FanPostSourceHash::make('Cached title', 'Cached body'),
        ]);

        $response = $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.translation', [
            'idx' => $postIdx, 'language' => 'ko',
        ]))->assertOk()->assertJsonPath('data.title', '???λ�???�ぉ');

        $this->assertStringNotContainsString('test-secret-key', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_translation_cache_miss_calls_google_and_saves_plain_text_translation(): void
    {
        $this->database();
        Config::set('services.google_translate.api_key', 'test-secret-key');
        Http::fake(['*translation.googleapis.com/language/translate/v2*' => Http::response([
            'data' => ['translations' => [
                ['translatedText' => '<b>踰덉�???�ぉ</b>'],
                ['translatedText' => '<script>踰덉�?蹂몃Ц</script>'],
            ]],
        ])]);
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Source title',
            'language_code' => 'en', 'content' => 'Source body', 'status' => 'published',
        ]);

        $response = $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.translation', [
            'idx' => $postIdx, 'language' => 'ko',
        ]))->assertOk()->assertJsonPath('data.title', '<b>踰덉�???�ぉ</b>')
            ->assertJsonPath('data.content', '<script>踰덉�?蹂몃Ц</script>');

        Http::assertSent(fn ($request) => $request->url() === 'https://translation.googleapis.com/language/translate/v2?key=test-secret-key'
            && $request['q'] === ['Source title', 'Source body']
            && $request['source'] === 'en' && $request['target'] === 'ko'
            && $request['format'] === 'text');
        $this->assertStringNotContainsString('test-secret-key', $response->getContent());
        $this->assertDatabaseHas('fan_post_translations', [
            'fan_post_idx' => $postIdx, 'language_code' => 'ko',
            'translated_title' => '<b>踰덉�???�ぉ</b>', 'translated_content' => '<script>踰덉�?蹂몃Ц</script>',
            'source_hash' => \App\Support\FanPostSourceHash::make('Source title', 'Source body'),
        ]);
    }

    public function test_fan_post_translation_uses_active_regional_target_and_canonical_source_codes(): void
    {
        $this->database();
        Config::set('services.google_translate.api_key', 'test-secret-key');
        Http::fake(['*translation.googleapis.com/language/translate/v2*' => Http::response([
            'data' => ['translations' => [
                ['translatedText' => 'Título traduzido'],
                ['translatedText' => 'Conteúdo traduzido'],
            ]],
        ])]);
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Título',
            'language_code' => 'pt-br', 'content' => 'Conteúdo', 'status' => 'published',
        ]);

        $this->withSession(['locale' => 'zh-CN'])->getJson(route('fan-post.translation', [
            'idx' => $postIdx, 'language' => 'zh-CN',
        ]))->assertOk()->assertJsonPath('data.language_code', 'zh-CN');

        $traditionalUrl = route('fan-post.translation', ['idx' => $postIdx, 'language' => 'zh-TW']);
        $this->getJson($traditionalUrl)->assertOk()->assertJsonPath('data.language_code', 'zh-TW');
        $this->getJson($traditionalUrl)->assertOk()->assertJsonPath('data.language_code', 'zh-TW');

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['source'] === 'pt-BR' && $request['target'] === 'zh-CN');
        Http::assertSent(fn ($request) => $request['source'] === 'pt-BR' && $request['target'] === 'zh-TW');
        $this->assertDatabaseHas('fan_post_translations', ['fan_post_idx' => $postIdx, 'language_code' => 'zh-TW']);
        $this->assertDatabaseHas('fan_post_translations', [
            'fan_post_idx' => $postIdx,
            'language_code' => 'zh-CN',
            'source_hash' => \App\Support\FanPostSourceHash::make('Título', 'Conteúdo'),
        ]);
    }

    public function test_translation_api_failure_is_retryable_and_does_not_save_cache(): void
    {
        $this->database();
        Config::set('services.google_translate.api_key', 'test-secret-key');
        Log::spy();
        Http::fake(['*translation.googleapis.com/language/translate/v2*' => Http::response([
            'error' => [
                'code' => 403,
                'status' => 'PERMISSION_DENIED',
                'message' => 'Key test-secret-key denied; https://private.example/?key=test-secret-key',
            ],
        ], 403)]);
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Source title',
            'language_code' => 'en', 'content' => 'Source body', 'status' => 'published',
        ]);

        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.translation', [
            'idx' => $postIdx, 'language' => 'ko',
        ]))->assertStatus(503)->assertJsonPath('code', 'translation_error');
        $this->assertSame(0, DB::table('fan_post_translations')->count());
        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            $safeContext = json_encode($context);

            return $context['http_status'] === 403
                && $context['google_error_status'] === 'PERMISSION_DENIED'
                && !str_contains($safeContext, 'test-secret-key')
                && !str_contains($safeContext, 'https://');
        });
    }

    public function test_translation_lock_contention_returns_retryable_response_without_google_call(): void
    {
        $this->database();
        Http::fake();
        Config::set('services.google_translate.api_key', 'test-secret-key');
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Source title',
            'language_code' => 'en', 'content' => 'Source body', 'status' => 'published',
        ]);
        $hash = \App\Support\FanPostSourceHash::make('Source title', 'Source body');
        $lock = Cache::lock('fan-post-translation:'.hash('sha256', $postIdx.'|ko|'.$hash), 60);
        $this->assertTrue($lock->get());

        try {
            $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.translation', [
                'idx' => $postIdx, 'language' => 'ko',
            ]))->assertStatus(503)->assertJsonPath('code', 'translation_retry');
        } finally {
            $lock->release();
        }

        Http::assertNothingSent();
    }

    public function test_source_edit_during_translation_prevents_stale_cache_save(): void
    {
        $this->database();
        Config::set('services.google_translate.api_key', 'test-secret-key');
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Source title',
            'language_code' => 'en', 'content' => 'Source body', 'status' => 'published',
        ]);
        Http::fake(function () use ($postIdx) {
            DB::table('fan_posts')->where('idx', $postIdx)->update(['content' => 'Edited while translating']);

            return Http::response(['data' => ['translations' => [
                ['translatedText' => 'Translated title'], ['translatedText' => 'Translated body'],
            ]]]);
        });

        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.translation', [
            'idx' => $postIdx, 'language' => 'ko',
        ]))->assertStatus(503)->assertJsonPath('code', 'translation_error');
        $this->assertSame(0, DB::table('fan_post_translations')->count());
    }

    public function test_missing_translation_api_key_does_not_call_google_or_save_translation(): void
    {
        $this->database();
        Config::set('services.google_translate.api_key', null);
        Http::fake();
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Source title',
            'language_code' => 'en', 'content' => 'Source body', 'status' => 'published',
        ]);

        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.translation', [
            'idx' => $postIdx, 'language' => 'ko',
        ]))->assertStatus(503)->assertJsonPath('code', 'translation_error');
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('fan_post_translations')->count());
    }

    public function test_null_content_is_preserved_without_an_extra_google_translation_item(): void
    {
        $this->database();
        Config::set('services.google_translate.api_key', 'test-secret-key');
        Http::fake(['*translation.googleapis.com/language/translate/v2*' => Http::response([
            'data' => ['translations' => [['translatedText' => '踰덉�???�ぉ']]],
        ])]);
        $postIdx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Title only',
            'language_code' => 'en', 'content' => null, 'status' => 'published',
        ]);

        $this->withSession(['locale' => 'ko'])->getJson(route('fan-post.translation', [
            'idx' => $postIdx, 'language' => 'ko',
        ]))->assertOk()->assertJsonPath('data.content', null);
        Http::assertSent(fn ($request) => $request['q'] === ['Title only']);
        $this->assertDatabaseHas('fan_post_translations', [
            'fan_post_idx' => $postIdx, 'translated_content' => null,
        ]);
    }

    public function test_editing_a_post_does_not_replace_or_remove_its_original_image(): void
    {
        $this->database();
        $idx = DB::table('fan_posts')->insertGetId([
            'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Image post',
            'language_code' => 'ko', 'media_type' => 'image', 'image_path' => 'storage/fan-posts/original.png',
            'content' => 'Original image remains stored.', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['member_idx' => 1])->put('/fan-post/'.$idx, [
            'idol_idx' => 1, 'title' => 'Edited post', 'content' => 'Keep its image.',
            'media_type' => 'text', 'tags' => '',
        ])->assertSessionHasErrors('media_type');

        $post = DB::table('fan_posts')->where('idx', $idx)->first();
        $this->assertSame('storage/fan-posts/original.png', $post->image_path);
        $this->assertSame('image', $post->media_type);
    }

    public function test_admin_dummy_mode_receives_eligible_fan_post_and_comment_rewards(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 2, 'member_code' => 'adminCode0001', 'email' => 'admin@example.test', 'nickname' => 'admin', 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active'],
            ['idx' => 3, 'member_code' => 'dummyCode0001', 'email' => 'dummy@example.test', 'nickname' => 'dummy', 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
        ]);

        $this->withSession(['member_idx' => 2])->post(route('admin.acting-dummy-member'), [
            'dummy_member_idx' => 3,
        ])->assertRedirect(route('home'));

        $response = $this->post('/fan-post', [
            'idol_category' => 'boy', 'idol_idx' => 1, 'title' => 'Delegated post', 'content' => 'Posted as a dummy member.',
            'media_type' => 'youtube', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ', 'tags' => '',
        ])->assertRedirect();
        $post = DB::table('fan_posts')->where('content', 'Posted as a dummy member.')->first();
        $this->assertSame(3, (int) $post->member_idx);
        $this->assertSame(2, (int) $post->actor_member_idx);
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 3, 'actor_member_idx' => 2, 'reason' => 'fan_post_reward', 'amount' => 30,
        ]);

        $this->postJson('/fan-post/'.$post->idx.'/comments', [
            'content' => 'Comment as dummy', 'request_key' => 'delegated-comment-self-01',
        ])->assertCreated()->assertJsonPath('data.comment.nickname', 'dummy')
            ->assertJsonPath('data.rewarded_hearts', 0);
        $this->assertDatabaseHas('fan_post_comments', [
            'fan_post_idx' => $post->idx, 'member_idx' => 3, 'actor_member_idx' => 2,
            'content' => 'Comment as dummy',
        ]);
        $this->assertSame(0, DB::table('heart_histories')->where('reason', 'comment_reward')->count());

        DB::table('fan_posts')->insert([
            'idx' => 51, 'idol_idx' => 1, 'member_idx' => 2, 'actor_member_idx' => 2,
            'title' => 'Admin-authored post', 'content' => 'Post body', 'status' => 'published',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson('/fan-post/51/comments', [
            'content' => 'Comment as dummy on admin post', 'request_key' => 'delegated-comment-other-01',
        ])->assertCreated()->assertJsonPath('data.rewarded_hearts', 10);
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 3, 'actor_member_idx' => 2, 'reason' => 'comment_reward', 'amount' => 10,
        ]);
        $this->assertSame(40, (int) DB::table('members')->where('idx', 3)->value('heart_balance'));
        $this->assertSame(0, (int) DB::table('members')->where('idx', 2)->value('heart_balance'));
        $this->assertSame(2, (int) session('member_idx'));

        $this->post(route('admin.acting-dummy-mode'), ['enabled' => '0'])->assertRedirect();
        $this->postJson('/fan-post/51/comments', [
            'content' => 'Administrator self comment', 'request_key' => 'admin-comment-self-0001',
        ])->assertCreated()->assertJsonPath('data.rewarded_hearts', 0);
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'comment_reward')->count());

        $this->withSession(['member_idx' => 3])->post('/fan-post', [
            'idol_category' => 'boy', 'idol_idx' => 1, 'title' => 'Direct dummy post', 'content' => 'Posted while signed in directly.',
            'media_type' => 'youtube', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ', 'tags' => '',
        ])->assertRedirect();
        $directPost = DB::table('fan_posts')->orderByDesc('idx')->first();
        $this->assertSame(3, (int) $directPost->member_idx);
        $this->assertSame(3, (int) $directPost->actor_member_idx);
        $this->assertDatabaseMissing('heart_histories', [
            'member_idx' => 3, 'operation_key' => 'fan_post_reward:'.$directPost->idx,
        ]);

        $this->withSession(['member_idx' => 2])->post('/fan-post', [
            'idol_category' => 'boy', 'idol_idx' => 1, 'title' => 'Direct admin post', 'content' => 'Posted by the administrator account.',
            'media_type' => 'youtube', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ', 'tags' => '',
        ])->assertRedirect();
        $adminPost = DB::table('fan_posts')->orderByDesc('idx')->first();
        $this->assertSame(3, (int) $adminPost->member_idx);
        $this->assertSame(2, (int) $adminPost->actor_member_idx);
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 3, 'actor_member_idx' => 2, 'operation_key' => 'fan_post_reward:'.$adminPost->idx,
        ]);

        $this->post(route('admin.acting-dummy-mode'), ['enabled' => '0'])->assertRedirect();
        $this->post('/fan-post', [
            'idol_category' => 'boy', 'idol_idx' => 1, 'title' => 'Direct admin account post', 'content' => 'Posted by the administrator account.',
            'media_type' => 'youtube', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ', 'tags' => '',
        ])->assertRedirect();
        $adminPost = DB::table('fan_posts')->orderByDesc('idx')->first();
        $this->assertSame(2, (int) $adminPost->member_idx);
        $this->assertSame(2, (int) $adminPost->actor_member_idx);
        $this->assertDatabaseMissing('heart_histories', [
            'member_idx' => 2, 'operation_key' => 'fan_post_reward:'.$adminPost->idx,
        ]);
    }

    public function test_queued_fan_post_uses_the_selected_dummy_as_member_and_admin_as_actor(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 2, 'member_code' => 'adminCode0001', 'email' => 'admin@example.test', 'nickname' => 'admin', 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active'],
            ['idx' => 3, 'member_code' => 'dummyCode0001', 'email' => 'dummy@example.test', 'nickname' => 'dummy', 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
        ]);

        $this->withSession(['member_idx' => 2])->post(route('admin.acting-dummy-member'), ['dummy_member_idx' => 3])
            ->assertRedirect(route('home'));
        $this->post('/fan-post', [
            'idol_category' => 'boy', 'idol_idx' => 1, 'title' => 'Queued as selected dummy', 'content' => 'The admin queued this post.',
            'media_type' => 'youtube', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ', 'tags' => '',
            'auto_distribute' => '1',
        ])->assertRedirect(route('admin.fan-post-distribution.index'));

        $post = DB::table('fan_posts')->where('content', 'The admin queued this post.')->first();
        $this->assertSame(3, (int) $post->member_idx);
        $this->assertSame(2, (int) $post->actor_member_idx);
        $this->assertSame('queued', $post->status);
        $this->assertNotNull($post->queued_at);
        $this->assertNull($post->published_at);
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 3, 'actor_member_idx' => 2, 'reason' => 'fan_post_reward', 'amount' => 30,
        ]);
    }

    public function test_all_valid_post_formats_share_the_creation_reward_and_daily_progress(): void
    {
        $this->database();
        Storage::fake('public');
        DB::statement('CREATE TABLE daily_check_ins (member_idx INTEGER, check_in_date TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE partner_banners (idx INTEGER PRIMARY KEY, title TEXT, image_path TEXT, target_url TEXT, heart_reward INTEGER, reward_enabled INTEGER, is_active INTEGER, display_order INTEGER, starts_at TEXT, ends_at TEXT)');
        DB::table('heart_reward_settings')->where('action_code', 'fan_post_create')
            ->update(['heart_amount' => 45, 'daily_limit' => 4]);

        $existing = DB::table('fan_posts')->insertGetId([
            'member_idx' => 1, 'title' => 'Existing text post', 'content' => 'Already published.',
            'created_at' => now('UTC'),
        ]);
        $this->withSession(['member_idx' => 1, 'locale' => 'en']);
        $this->get('/get-hearts')->assertOk()->assertViewHas('activities',
            fn ($activities) => $activities->firstWhere('code', 'fan_post_create')->progress === 0);

        $formats = [
            ['media_type' => 'text', 'content' => 'A text-only post.'],
            ['media_type' => 'image', 'image' => UploadedFile::fake()->image('fan.png')],
            ['media_type' => 'youtube', 'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
            ['media_type' => 'youtube', 'youtube_url' => 'https://youtu.be/dQw4w9WgXcQ', 'content' => 'Text with video.'],
        ];

        foreach ($formats as $index => $post) {
            $this->post('/fan-post', $post + ['idol_idx' => 1, 'language_code' => 'en'])
                ->assertRedirect()
                ->assertSessionHas('global_notification.message', 'Fan Post created! +45 Hearts');
            $postIdx = DB::table('fan_posts')->orderByDesc('idx')->value('idx');
            $this->assertDatabaseHas('heart_histories', [
                'member_idx' => 1, 'amount' => 45, 'reason' => 'fan_post_reward',
                'operation_key' => 'fan_post_reward:'.$postIdx,
            ]);
            $this->get('/get-hearts')->assertOk()->assertViewHas('activities',
                fn ($activities) => $activities->firstWhere('code', 'fan_post_create')->progress === $index + 1);
        }

        $this->post('/fan-post', ['idol_idx' => 1, 'media_type' => 'text', 'content' => 'Still valid above the limit.'])
            ->assertRedirect()->assertSessionMissing('global_notification');

        $this->assertDatabaseCount('fan_posts', 6);
        $this->assertDatabaseMissing('heart_histories', ['operation_key' => 'fan_post_reward:'.$existing]);
        $this->assertDatabaseCount('heart_histories', 4);
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 180]);
        $this->get('/get-hearts')->assertOk()->assertViewHas('activities',
            fn ($activities) => $activities->firstWhere('code', 'fan_post_create')->progress === 4);
    }

    public function test_shared_cards_link_content_and_known_member_authors_but_not_statistics(): void
    {
        $this->database();
        $this->get('/fan-post/1')->assertRedirect(route('home'));

        foreach (range(1, 14) as $idx) {
            DB::table('fan_posts')->insert([
                'idx' => $idx, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1,
                'title' => 'Post '.$idx, 'content' => 'A sample post body.', 'media_type' => 'text',
                'status' => 'published', 'created_at' => now()->subMinutes($idx),
            ]);
        }

        foreach (['/', \App\Support\PublicUrl::idol(1)] as $url) {
            $response = $this->get($url)->assertOk();
            $document = new DOMDocument;
            $previous = libxml_use_internal_errors(true);
            try {
                $document->loadHTML($response->getContent());
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            $xpath = new DOMXPath($document);
            $cards = $xpath->query('//article[contains(@class,"fan-post-card")]');
            $this->assertSame(14, $cards->length);
            foreach ($cards as $card) {
                $expected = $xpath->query('./a[contains(@class,"fan-post-image-link")]', $card)->item(0)->getAttribute('href');
                $this->assertMatchesRegularExpression('~/fan-post/[A-Za-z0-9]{12}$~', parse_url($expected, PHP_URL_PATH));
                $this->assertSame($expected, $xpath->query('.//p[@class="post-preview"]/a', $card)->item(0)->getAttribute('href'));
                $authorLinks = $xpath->query('./div[@class="post-body"]/div[@class="post-author"]/a', $card);
                $this->assertContains($authorLinks->length, [0, 2]);
                if ($authorLinks->length === 2) {
                    $this->assertSame($authorLinks->item(0)->getAttribute('href'), $authorLinks->item(1)->getAttribute('href'));
                    $this->assertMatchesRegularExpression('~/member/[A-Za-z0-9]{12}/fan-posts$~', $authorLinks->item(0)->getAttribute('href'));
                }
                $this->assertSame(0, $xpath->query('./div[@class="post-statistics"]//a | ./a//div[@class="post-statistics"]', $card)->length);
            }
        }

    }

    public function test_fixture_fan_post_ids_are_not_public_without_database_records(): void
    {
        $this->database();

        foreach ([1, 8, 14] as $idx) {
            $this->get('/fan-post/'.$idx)->assertRedirect(route('home'));
        }
    }

    public function test_database_detail_lists_real_public_posts_for_the_same_idol_and_highlights_current(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 2, 'member_code' => 'memberCodeB2', 'email' => 'author@example.test',
            'nickname' => 'real_author', 'profile_image_path' => null,
        ]);
        DB::table('idols')->insert(['idx' => 2, 'name' => 'Other Idol', 'status' => 'active']);
        DB::table('fan_posts')->insert([
            ['idx' => 50, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Current post', 'content' => 'Current body', 'media_type' => 'text', 'view_count' => 10, 'status' => 'published', 'created_at' => '2026-09-01 10:00:00'],
            ['idx' => 51, 'idol_idx' => 1, 'member_idx' => 2, 'actor_member_idx' => 2, 'title' => 'Related post', 'content' => 'Related body', 'media_type' => 'text', 'view_count' => 20, 'status' => 'published', 'created_at' => '2026-09-02 10:00:00'],
            ['idx' => 52, 'idol_idx' => 2, 'member_idx' => 2, 'actor_member_idx' => 2, 'title' => 'Other Idol post', 'content' => 'Other body', 'media_type' => 'text', 'view_count' => 0, 'status' => 'published', 'created_at' => '2026-09-03 10:00:00'],
            ['idx' => 53, 'idol_idx' => 1, 'member_idx' => 2, 'actor_member_idx' => 2, 'title' => 'Hidden related post', 'content' => 'Hidden body', 'media_type' => 'text', 'view_count' => 0, 'status' => 'hidden', 'created_at' => '2026-09-04 10:00:00'],
        ]);
        DB::table('fan_post_likes')->insert([
            ['fan_post_idx' => 50, 'member_idx' => 1],
            ['fan_post_idx' => 50, 'member_idx' => 2],
        ]);
        DB::table('fan_post_comments')->insert([
            'fan_post_idx' => 51, 'member_idx' => 1, 'actor_member_idx' => 1,
            'request_key' => 'detail-related-comment-0001', 'content' => 'Related comment',
            'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $publicUrl = \App\Support\PublicUrl::fanPost(50);
        $this->get($publicUrl)->assertOk()->assertViewHas('posts', fn ($posts) =>
            array_column($posts->items(), 'fan_post_idx') === [52, 51, 50]);
        $context = ['list' => 'idol', 'list_key' => DB::table('idols')->where('idx', 1)->value('slug'), 'sort' => 'liked'];
        $response = $this->withSession(['member_idx' => 1])->get(\App\Support\PublicUrl::fanPost(50, $context))->assertOk()
            ->assertViewHas('posts', fn ($posts): bool =>
                array_column($posts->items(), 'fan_post_idx') === [50, 51]
                && $posts->items()[0][4] === 2
                && $posts->items()[1][5] === 1
                && $posts->items()[1]['member_code'] === 'memberCodeB2'
            )
            ->assertSee(e(\App\Support\PublicUrl::fanPost(51, $context + ['posts_page' => 1])), false)
            ->assertSee('<link rel="canonical" href="'.$publicUrl.'">', false)
            ->assertSee('<meta property="og:url" content="'.$publicUrl.'">', false)
            ->assertSee('value="'.$publicUrl.'" data-social-share-url', false)
            ->assertSee('"@type":"SocialMediaPosting","@id":"'.$publicUrl.'"', false)
            ->assertSee(route('fan-post.create', ['idol_idx' => 1]), false)
            ->assertDontSee('Hidden related post');

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($response->getContent());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $this->assertSame(2, $xpath->query('//article[contains(@class,"fan-post-card")]')->length);
        $this->assertSame(1, $xpath->query('//article[contains(@class,"fan-post-card--current")]')->length);
        $this->assertSame(
            route('member.fan-posts', ['member_code' => 'memberCodeB2']),
            $xpath->query('//article[contains(@class,"fan-post-card")][2]//div[@class="post-author"]/a')->item(0)->getAttribute('href')
        );
    }

    public function test_originating_lists_carry_validated_context_into_fan_post_detail_pagination(): void
    {
        $this->database();
        DB::table('idols')->where('idx', 1)->update(['slug' => 'demo-idol']);
        DB::table('idols')->insert(['idx' => 2, 'slug' => 'demo-group', 'name' => 'Demo Group', 'type' => 'group', 'status' => 'active']);
        foreach ([90, ...range(100, 164)] as $idx) {
            DB::table('fan_posts')->insert([
                'idx' => $idx, 'idol_idx' => $idx === 90 ? 2 : 1, 'member_idx' => 1, 'actor_member_idx' => 1,
                'title' => 'Post '.$idx, 'content' => 'Body '.$idx, 'status' => 'published', 'created_at' => '2026-09-01 10:00:00',
            ]);
        }
        $url = \App\Support\PublicUrl::fanPost(...);
        $all = ['list' => 'all', 'sort' => 'latest'];
        $idol = ['list' => 'idol', 'list_key' => 'demo-idol', 'sort' => 'latest'];
        $group = ['list' => 'group', 'list_key' => 'demo-group', 'sort' => 'latest'];
        $member = ['list' => 'member', 'list_key' => 'memberCodeA1', 'sort' => 'latest'];
        $global = ['list' => 'all', 'category' => 'boy', 'sort' => 'latest', 'posts_page' => 2];
        $home = $this->get('/')->assertOk()->assertSee(e($url(164, $all + ['posts_page' => 1])), false);
        $second = $this->getJson(route('home', ['fan_posts_page' => 2, 'fan_posts_window' => $home->viewData('fanPostWindow')]))->assertOk();
        $this->assertStringContainsString(e($url(141, $all + ['posts_page' => 1])), $second->json('html'));
        $this->assertStringContainsString(e($url(140, $all + ['posts_page' => 2])), $second->json('html'));
        $third = $this->getJson(route('home', ['fan_posts_page' => 3, 'fan_posts_window' => $second->json('window')]))->assertOk();
        $fourth = $this->getJson(route('home', ['fan_posts_page' => 4, 'fan_posts_window' => $third->json('window')]))->assertOk();
        $this->assertStringContainsString(e($url(111, $all + ['posts_page' => 3])), $fourth->json('html'));
        $this->get('/fan-posts?category=boy&page=2')->assertOk()->assertSee(e($url(136, $global)), false);
        $this->get('/idol/demo-idol?page=2')->assertOk()->assertSee(e($url(136, $idol + ['posts_page' => 2])), false);
        $this->get('/group/demo-group')->assertOk()->assertSee(e($url(90, $group + ['posts_page' => 1])), false);
        $this->get('/member/memberCodeA1/fan-posts?page=2')->assertOk()
            ->assertViewHas('fanPosts', fn ($posts) => $posts->perPage() === 28)
            ->assertSee(e($url(136, $member + ['posts_page' => 2])), false)
            ->assertSee(e($url(116, $member + ['posts_page' => 3])), false);

        $this->get($url(136, $global))->assertOk()
            ->assertViewHas('posts', fn ($posts) => $posts->currentPage() === 2 && $posts->perPage() === 24 && $posts->total() === 65)
            ->assertSee(e($url(135, $global)), false)
            ->assertSee(e($url(136, array_replace($global, ['posts_page' => 3]))).'#detail-fan-posts-title', false)
            ->assertSee('name="posts_page" value="2"', false)
            ->assertSee('<meta property="og:url" content="'.$url(136).'">', false)
            ->assertSee('fan-post-card--current', false);
        $this->get($url(136, $all + ['category' => 'boy', 'posts_page' => 3]))->assertOk()
            ->assertSee('id="fan-post-translation-content"', false)
            ->assertDontSee('fan-post-card--current', false);
        $this->get($url(135, $global))->assertOk()
            ->assertViewHas('posts', fn ($posts) => $posts->currentPage() === 2);
        $this->get($url(90, $group + ['posts_page' => 999]))->assertOk()
            ->assertViewHas('posts', fn ($posts) => $posts->currentPage() === 1 && $posts->total() === 1)
            ->assertSee('Fan Posts for Demo Group');
        $this->get($url(136, ['list' => 'member', 'list_key' => 'memberCodeA1', 'sort' => 'commented', 'posts_page' => 2]))->assertOk()
            ->assertViewHas('fanPostSort', 'commented')
            ->assertViewHas('posts', fn ($posts) => $posts->total() === 66 && $posts->currentPage() === 2)
            ->assertSee('Fan Posts by member_one');
        $this->withHeader('Referer', route('group.show', ['slug' => 'demo-group']))->get($url(90))->assertOk()
            ->assertViewHas('posts', fn ($posts) => $posts->total() === 66);
        $this->get($url(90, ['list' => 'idol', 'list_key' => 'demo-group', 'sort' => ['invalid'], 'posts_page' => -1]))->assertOk()
            ->assertViewHas('fanPostSort', 'latest')
            ->assertViewHas('posts', fn ($posts) => $posts->total() === 66 && $posts->onFirstPage());
    }

    public function test_existing_lists_have_no_current_card_and_unknown_posts_are_not_found(): void
    {
        $this->database();

        foreach (['/', \App\Support\PublicUrl::idol(1)] as $url) {
            $this->get($url)->assertOk()->assertDontSee('fan-post-card--current');
        }
        $this->get('/fan-post/99999')->assertRedirect(route('home'));
        $this->get('/fan-post/not-an-idx')->assertRedirect(route('home'));
        foreach (range(1, 14) as $idx) {
            DB::table('fan_posts')->insert([
                'idx' => $idx, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1,
                'title' => 'Database post '.$idx, 'content' => 'Real database detail.', 'status' => 'published',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach (range(1, 14) as $idx) {
            $this->get(\App\Support\PublicUrl::fanPost($idx))->assertOk();
        }
    }

    public function test_mobile_detail_keeps_comments_before_the_remaining_sidebar_panels(): void
    {
        $this->database();
        DB::table('fan_posts')->insert([
            'idx' => 1, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1,
            'title' => 'Real mobile detail', 'content' => 'Actual database post.', 'media_type' => 'text',
            'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.fan-detail-main, .fan-detail-sidebar { display: contents; }', $css);
        $this->assertStringContainsString('.fan-detail-comments { order: 3; }', $css);
        $this->assertStringContainsString('.fan-detail-sidebar > :nth-child(1) { order: 4; }', $css);
        $this->assertStringContainsString('.fan-detail-sidebar > :nth-child(2) { order: 5; }', $css);

        $response = $this->get(\App\Support\PublicUrl::fanPost(1))->assertOk();
        $this->assertSame(0, substr_count($response->getContent(), 'id="author-info-title"'));
    }

    public function test_database_comments_are_paginated_ten_per_page_with_dedicated_query_parameter(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 2, 'member_code' => 'memberCodeB2', 'email' => 'commenter@example.test', 'nickname' => 'commenter',
            'country_code' => 'US', 'password_hash' => Hash::make('Password1!'),
        ]);
        DB::table('fan_posts')->insert(['idx' => 5, 'idol_idx' => 1, 'member_idx' => 1, 'status' => 'published']);
        foreach (range(1, 25) as $commentIdx) {
            DB::table('fan_post_comments')->insert([
                'idx' => $commentIdx,
                'fan_post_idx' => 5,
                'member_idx' => 2,
                'content' => 'Database comment '.$commentIdx,
                'status' => 'published',
                'created_at' => sprintf('2026-09-%02d 12:00:00', $commentIdx),
            ]);
        }

        $response = $this->get(\App\Support\PublicUrl::fanPost(5).'?filter=popular&comments_page=2')->assertOk();
        $response->assertViewHas('comments', fn ($comments) =>
            $comments->currentPage() === 2 && $comments->perPage() === 10
            && $comments->total() === 25 && $comments->count() === 10
        );
        $response->assertSee('Database comment 15')->assertDontSee('Database comment 16');
        $response->assertSee('comments_page=1', false)->assertSee('filter=popular', false);
        $this->assertSame(20, substr_count($response->getContent(), 'href="'.route('member.fan-posts', ['member_code' => 'memberCodeB2']).'"'));

        $this->get(\App\Support\PublicUrl::fanPost(5).'?comments_page=999')->assertOk()
            ->assertViewHas('comments', fn ($comments) => $comments->currentPage() === 3 && $comments->count() === 5);
        $this->get(\App\Support\PublicUrl::fanPost(5).'?comments_page=invalid')->assertOk()
            ->assertViewHas('comments', fn ($comments) => $comments->currentPage() === 1);
    }

    public function test_detail_recommendation_statistics_show_monthly_and_lifetime_counts(): void
    {
        $this->database();
        $this->travelTo(now()->startOfMonth()->addDays(10));
        DB::table('members')->insert([
            ['idx' => 2, 'member_code' => 'memberCodeB2', 'email' => 'member2@example.test', 'nickname' => 'member_two'],
            ['idx' => 3, 'member_code' => 'memberCodeC3', 'email' => 'member3@example.test', 'nickname' => 'member_three'],
        ]);
        DB::table('fan_posts')->insert([
            ['idx' => 70, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Counted post', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()],
            ['idx' => 71, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'No likes post', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('fan_post_likes')->insert([
            ['fan_post_idx' => 70, 'member_idx' => 1, 'actor_member_idx' => 1, 'created_at' => now()],
            ['fan_post_idx' => 70, 'member_idx' => 2, 'actor_member_idx' => 2, 'created_at' => now()->startOfMonth()],
            ['fan_post_idx' => 70, 'member_idx' => 3, 'actor_member_idx' => 3, 'created_at' => now()->startOfMonth()->subDay()],
        ]);
        DB::table('fan_post_likes')->insert(['fan_post_idx' => 71, 'member_idx' => 3, 'actor_member_idx' => null, 'created_at' => now()]);

        $english = $this->get(\App\Support\PublicUrl::fanPost(70))->assertOk();
        $english->assertSee('<span data-monthly-recommendation-count>2</span> (<span data-recommendation-count>3</span>)</span> <span>Likes', false);

        $korean = $this->withSession(['locale' => 'ko'])->get(\App\Support\PublicUrl::fanPost(71))->assertOk();
        $korean->assertSee('<span data-monthly-recommendation-count>1</span> (<span data-recommendation-count>1</span>)</span> <span>좋아요', false);
        $korean->assertDontSee('fan-detail-engagement-notice', false);
    }

    public function test_self_comment_is_saved_without_reward_and_can_still_be_deleted(): void
    {
        $this->database();
        DB::table('fan_posts')->insert(['idx' => 50, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Post', 'content' => 'Body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);

        $response = $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => 'A meaningful comment on my own post',
            'language_code' => 'en',
            'request_key' => 'self-comment-request-0001',
        ])->assertCreated()->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Comment posted.')
            ->assertJsonPath('data.rewarded_hearts', 0)
            ->assertJsonPath('data.reward_recorded', false)
            ->assertJsonPath('data.comment.language_code', 'en');

        $commentIdx = $response->json('data.comment.idx');
        $this->assertDatabaseHas('fan_post_comments', [
            'idx' => $commentIdx, 'fan_post_idx' => 50, 'member_idx' => 1,
            'actor_member_idx' => 1, 'content' => 'A meaningful comment on my own post',
        ]);
        $this->assertSame(0, DB::table('heart_histories')->where('reason', 'comment_reward')->count());
        $this->get(\App\Support\PublicUrl::fanPost(50))->assertOk()->assertDontSee('class="fan-detail-comment-reward"', false);
    }

    public function test_consecutive_comments_are_saved_after_reward_limit_and_duplicate_checks(): void
    {
        $this->database();
        $this->insertOtherMember();
        DB::table('fan_posts')->insert([
            'idx' => 50, 'idol_idx' => 1, 'member_idx' => 2, 'actor_member_idx' => 2,
            'title' => 'Post', 'content' => 'Body', 'status' => 'published',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('heart_reward_settings')->where('action_code', 'comment_create')->update(['daily_limit' => 1]);

        foreach ([
            ['An eligible comment to receive Hearts', 'consecutive-comment-0001', 10],
            ['An eligible comment to receive Hearts', 'consecutive-comment-0002', 0],
            ['short', 'consecutive-comment-0003', 0],
            ['Another eligible comment beyond the daily limit', 'consecutive-comment-0004', 0],
        ] as $index => [$content, $requestKey, $expectedReward]) {
            $response = $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
                'content' => $content, 'request_key' => $requestKey,
            ])->assertCreated()->assertJsonPath('data.rewarded_hearts', $expectedReward);
            $response->assertJsonPath('data.reward_recorded', $index === 0);
        }

        $this->assertSame(4, DB::table('fan_post_comments')->where('fan_post_idx', 50)->count());
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'comment_reward')->count());
    }

    public function test_member_can_receive_comment_reward_on_another_members_post_and_soft_delete_comment(): void
    {
        $this->database();
        $this->insertOtherMember();
        DB::table('fan_posts')->insert(['idx' => 50, 'idol_idx' => 1, 'member_idx' => 2, 'actor_member_idx' => 2, 'title' => 'Post', 'content' => 'Body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);

        $response = $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => "  First line\nSecond line  ",
            'language_code' => 'ja',
            'request_key' => 'comment-request-0001',
        ])->assertCreated()->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Comment posted! +10 Hearts')
            ->assertJsonPath('data.rewarded_hearts', 10);

        $commentIdx = $response->json('data.comment.idx');
        $this->assertSame("  First line\nSecond line  ", DB::table('fan_post_comments')->where('idx', $commentIdx)->value('content'));
        $this->assertSame('ja', DB::table('fan_post_comments')->where('idx', $commentIdx)->value('language_code'));
        $this->assertSame(10, (int) DB::table('members')->where('idx', 1)->value('heart_balance'));
        $history = DB::table('heart_histories')->first();
        $this->assertSame('comment_reward', $history->reason);
        $this->assertSame('comment_reward:'.$commentIdx, $history->operation_key);

        $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => "  First line\nSecond line  ",
            'language_code' => 'ja',
            'request_key' => 'comment-request-0001',
        ])->assertOk()->assertJsonPath('data.rewarded_hearts', 10)
            ->assertJsonPath('data.reward_recorded', true)
            ->assertJsonPath('data.created', false);
        $this->assertSame(1, DB::table('fan_post_comments')->count());
        $this->assertSame(1, DB::table('heart_histories')->count());

        $this->withSession(['member_idx' => 1])->deleteJson('/fan-post/50/comments/'.$commentIdx)
            ->assertOk()->assertJsonPath('data.comment_count', 0);
        $deleted = DB::table('fan_post_comments')->where('idx', $commentIdx)->first();
        $this->assertSame('hidden', $deleted->status);
        $this->assertNotNull($deleted->deleted_at);
        $this->assertSame(1, DB::table('heart_histories')->count());
    }

    public function test_admin_suspends_comment_author_and_deletes_comment(): void
    {
        $this->database();
        $this->insertOtherMember();
        DB::table('members')->insert(['idx' => 3, 'member_code' => 'adminCode03', 'nickname' => 'Admin',
            'member_level' => 10, 'status' => 'active']);
        DB::table('fan_posts')->insert(['idx' => 50, 'idol_idx' => 1, 'member_idx' => 2,
            'actor_member_idx' => 2, 'title' => 'Post', 'content' => 'Body', 'status' => 'published',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('fan_post_comments')->insert(['idx' => 20, 'fan_post_idx' => 50, 'member_idx' => 1,
            'actor_member_idx' => 1, 'content' => 'Bad comment', 'status' => 'published', 'created_at' => now()]);
        $url = route('fan-post.comments.suspend', ['idx' => 50, 'commentIdx' => 20]);
        $this->withSession(['member_idx' => 1])->deleteJson($url)->assertForbidden();
        $this->withSession(['member_idx' => 3])->deleteJson($url)->assertOk()->assertJsonPath('data.comment_count', 0);
        $this->assertDatabaseHas('members', ['idx' => 1, 'status' => 'suspended']);
        $this->assertDatabaseHas('fan_post_comments', ['idx' => 20, 'status' => 'hidden']);
        $this->assertNotNull(DB::table('fan_post_comments')->where('idx', 20)->value('deleted_at'));
    }

    public function test_comment_reward_failure_is_logged_and_comment_remains_saved(): void
    {
        $this->database();
        Log::spy();
        DB::table('fan_posts')->insert([
            'idx' => 50, 'idol_idx' => 1, 'member_idx' => 2, 'actor_member_idx' => 2,
            'title' => 'Post', 'content' => 'Body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::statement("CREATE TRIGGER fail_comment_reward BEFORE INSERT ON heart_histories
            WHEN NEW.reason = 'comment_reward'
            BEGIN SELECT RAISE(ABORT, 'simulated comment reward failure'); END");

        $response = $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => 'An eligible comment that should remain saved.', 'request_key' => 'comment-reward-failure-0001',
        ])->assertCreated()->assertJsonPath('success', true)->assertJsonPath('data.rewarded_hearts', 0)
            ->assertJsonPath('data.reward_recorded', false);

        $commentIdx = (int) $response->json('data.comment.idx');
        $this->assertDatabaseHas('fan_post_comments', [
            'idx' => $commentIdx, 'fan_post_idx' => 50, 'member_idx' => 1,
            'content' => 'An eligible comment that should remain saved.',
        ]);
        $this->assertSame(0, DB::table('heart_histories')->count());
        $this->assertSame(0, (int) DB::table('members')->where('idx', 1)->value('heart_balance'));

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context) use ($commentIdx): bool {
            return $message === 'Automatic Heart reward processing failed.'
                && $context['reward_action'] === 'comment_create'
                && $context['recipient_member_id'] === 1
                && $context['actor_member_id'] === 1
                && $context['fan_post_id'] === 50
                && $context['comment_id'] === $commentIdx
                && $context['operation_key'] === 'comment_reward:'.$commentIdx
                && $context['exception_class'] === \Illuminate\Database\QueryException::class
                && str_contains($context['exception_message'], 'simulated comment reward failure');
        });
    }

    public function test_comment_rewards_use_inclusive_range_and_equal_bounds_are_fixed(): void
    {
        $this->database();
        $this->insertOtherMember();
        DB::table('fan_posts')->insert(['idx' => 50, 'idol_idx' => 1, 'member_idx' => 2, 'actor_member_idx' => 2, 'title' => 'Post', 'content' => 'Body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('heart_reward_settings')->where('action_code', 'comment_create')
            ->update(['min_heart_amount' => 0, 'max_heart_amount' => 10]);

        $ranged = $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => 'Ranged reward', 'request_key' => 'comment-range-test-0001',
        ])->assertCreated()->json('data.rewarded_hearts');
        $this->assertGreaterThanOrEqual(0, $ranged);
        $this->assertLessThanOrEqual(10, $ranged);
        $this->assertDatabaseHas('heart_histories', [
            'amount' => $ranged, 'reason' => 'comment_reward', 'operation_key' => 'comment_reward:1',
        ]);

        DB::table('heart_reward_settings')->where('action_code', 'comment_create')
            ->update(['min_heart_amount' => 6, 'max_heart_amount' => 6]);
        $fixed = $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => 'Fixed reward', 'request_key' => 'comment-range-test-0002',
        ])->assertCreated()->json('data.rewarded_hearts');
        $this->assertSame(6, $fixed);
        $this->assertDatabaseHas('heart_histories', [
            'amount' => 6, 'reason' => 'comment_reward', 'operation_key' => 'comment_reward:2',
        ]);

        DB::table('heart_reward_settings')->where('action_code', 'comment_create')
            ->update(['min_heart_amount' => 0, 'max_heart_amount' => 0]);
        $zero = $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => 'A valid comment with a zero Heart reward', 'request_key' => 'comment-range-zero-0001',
        ])->assertCreated()->assertJsonPath('data.rewarded_hearts', 0)
            ->assertJsonPath('data.reward_recorded', true);
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 1, 'comment_idx' => $zero->json('data.comment.idx'), 'amount' => 0,
            'reason' => 'comment_reward',
        ]);
    }

    public function test_short_and_repeated_character_comments_are_saved_without_rewards(): void
    {
        $this->database();
        $this->insertOtherMember();
        DB::table('fan_posts')->insert(['idx' => 50, 'idol_idx' => 1, 'member_idx' => 2, 'actor_member_idx' => 2, 'title' => 'Post', 'content' => 'Body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);

        foreach ([
            '1234',
            str_repeat('a', 10),
            str_repeat('7', 10),
            str_repeat('ㅋ', 10),
            str_repeat("\u{1F602}", 10),
        ] as $index => $content) {
            $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
                'content' => $content, 'request_key' => 'comment-ineligible-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
            ])->assertCreated()->assertJsonPath('data.rewarded_hearts', 0);
        }

        $this->assertSame(5, DB::table('fan_post_comments')->count());
        $this->assertSame(0, DB::table('heart_histories')->count());
    }

    public function test_comment_reward_minimum_is_five_non_whitespace_unicode_graphemes(): void
    {
        $this->database();
        $this->insertOtherMember();
        DB::table('fan_posts')->insert(['idx' => 50, 'idol_idx' => 1, 'member_idx' => 2, 'actor_member_idx' => 2, 'title' => 'Post', 'content' => 'Body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);

        $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => ' 안 녕 하 세 ', 'request_key' => 'comment-five-grapheme-0001',
        ])->assertCreated()->assertJsonPath('data.rewarded_hearts', 0);
        $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => ' 안 녕 하 세 요 ', 'request_key' => 'comment-five-grapheme-0002',
        ])->assertCreated()->assertJsonPath('data.rewarded_hearts', 10);

        $this->assertSame(2, DB::table('fan_post_comments')->where('fan_post_idx', 50)->count());
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'comment_reward')->count());
    }

    public function test_normalized_duplicate_comment_content_is_rewarded_only_once_per_member(): void
    {
        $this->database();
        $this->insertOtherMember();
        DB::table('fan_posts')->insert(['idx' => 50, 'idol_idx' => 1, 'member_idx' => 2, 'actor_member_idx' => 2, 'title' => 'Post', 'content' => 'Body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('heart_reward_settings')->where('action_code', 'comment_create')
            ->update(['min_heart_amount' => 7, 'max_heart_amount' => 7]);

        $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => 'Meaningful useful comment', 'request_key' => 'comment-duplicate-0001',
        ])->assertCreated()->assertJsonPath('data.rewarded_hearts', 7);
        $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => '  MEANINGFUL   USEFUL COMMENT  ', 'request_key' => 'comment-duplicate-0002',
        ])->assertCreated()->assertJsonPath('data.rewarded_hearts', 0);

        $this->assertSame(2, DB::table('fan_post_comments')->count());
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'comment_reward')->count());
        $this->assertSame(7, (int) DB::table('members')->where('idx', 1)->value('heart_balance'));
    }

    public function test_public_comments_show_recorded_reward_amounts_including_zero_only_when_awarded(): void
    {
        $this->database();
        DB::table('fan_posts')->insert(['idx' => 50, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Post', 'content' => 'Body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        $rewardedIdx = DB::table('fan_post_comments')->insertGetId([
            'fan_post_idx' => 50, 'member_idx' => 1, 'actor_member_idx' => 1, 'content' => 'Rewarded comment',
            'language_code' => 'en', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $zeroRewardIdx = DB::table('fan_post_comments')->insertGetId([
            'fan_post_idx' => 50, 'member_idx' => 1, 'actor_member_idx' => 1, 'content' => 'Zero reward comment',
            'language_code' => 'en', 'status' => 'published', 'created_at' => now()->subSecond(), 'updated_at' => now(),
        ]);
        $unrewardedIdx = DB::table('fan_post_comments')->insertGetId([
            'fan_post_idx' => 50, 'member_idx' => 1, 'actor_member_idx' => 1, 'content' => 'Unrewarded comment',
            'language_code' => 'en', 'status' => 'published', 'created_at' => now()->subSeconds(2), 'updated_at' => now(),
        ]);
        foreach ([[$rewardedIdx, 7], [$zeroRewardIdx, 0]] as [$commentIdx, $amount]) {
            DB::table('heart_histories')->insert([
                'member_idx' => 1, 'amount' => $amount, 'balance_after' => 7, 'reason' => 'comment_reward',
                'comment_idx' => $commentIdx, 'operation_key' => 'comment_reward:'.$commentIdx,
                'created_at' => now(),
            ]);
        }

        $response = $this->get(\App\Support\PublicUrl::fanPost(50))->assertOk()
            ->assertSee('class="fan-detail-comment-reward"', false)
            ->assertSee('>+7</span>', false)
            ->assertSee('>+0</span>', false)
            ->assertDontSee('+7 Heart')
            ->assertDontSee('+0 Heart');
        preg_match('~<li data-comment-idx="'.$unrewardedIdx.'">(.*?)</li>~s', $response->getContent(), $unrewardedMarkup);
        $this->assertNotEmpty($unrewardedMarkup);
        $this->assertStringNotContainsString('fan-detail-comment-reward', $unrewardedMarkup[1]);
    }

    public function test_new_comment_defaults_to_current_locale_and_rejects_unknown_language_codes(): void
    {
        $this->database();
        DB::table('fan_posts')->insert([
            'idx' => 50, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1,
            'title' => 'Post', 'content' => 'Body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['member_idx' => 1, 'locale' => 'ko'])->postJson('/fan-post/50/comments', [
            'content' => '?�국???��?', 'request_key' => 'comment-language-default-01',
        ])->assertCreated();
        $this->assertDatabaseHas('fan_post_comments', [
            'fan_post_idx' => 50, 'content' => '?�국???��?', 'language_code' => 'ko',
        ]);

        $this->withSession(['member_idx' => 1, 'locale' => 'ko'])->postJson('/fan-post/50/comments', [
            'content' => 'Unsupported language', 'language_code' => 'zz',
            'request_key' => 'comment-language-invalid-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('language_code');
    }

    public function test_comment_creation_continues_when_reward_is_disabled_or_daily_limit_is_reached(): void
    {
        $this->database();
        $this->insertOtherMember();
        DB::table('fan_posts')->insert(['idx' => 50, 'idol_idx' => 1, 'member_idx' => 2, 'actor_member_idx' => 2, 'title' => 'Post', 'content' => 'Body', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('heart_reward_settings')->where('action_code', 'comment_create')
            ->update(['heart_amount' => 17, 'daily_limit' => 1]);

        $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => 'First rewarded comment', 'request_key' => 'comment-limit-test-01',
        ])->assertCreated()->assertJsonPath('data.rewarded_hearts', 17);
        $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => 'Comment after limit', 'request_key' => 'comment-limit-test-02',
        ])->assertCreated()->assertJsonPath('message', 'Comment posted.')
            ->assertJsonPath('data.rewarded_hearts', 0);

        DB::table('heart_reward_settings')->where('action_code', 'comment_create')->update(['is_enabled' => 0]);
        $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', [
            'content' => 'Comment while disabled', 'request_key' => 'comment-limit-test-03',
        ])->assertCreated()->assertJsonPath('data.rewarded_hearts', 0);

        $this->assertSame(3, DB::table('fan_post_comments')->count());
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'comment_reward')->count());
        $this->assertSame(17, (int) DB::table('members')->where('idx', 1)->value('heart_balance'));
    }

    public function test_comment_endpoints_enforce_authorship_and_published_post(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 2, 'member_code' => 'memberCodeB2', 'email' => 'other@example.test', 'nickname' => 'other', 'is_dummy' => 0, 'status' => 'active']);
        DB::table('fan_posts')->insert(['idx' => 50, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Hidden', 'content' => 'Body', 'status' => 'hidden', 'created_at' => now(), 'updated_at' => now()]);

        $this->postJson('/fan-post/50/comments', ['content' => 'No', 'request_key' => 'comment-request-0002'])->assertUnauthorized();
        $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', ['content' => 'No', 'request_key' => 'comment-request-0002'])->assertNotFound();

        DB::table('fan_posts')->where('idx', 50)->update(['status' => 'published']);
        $comment = $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments', ['content' => 'Mine', 'request_key' => 'comment-request-0003'])->json('data.comment');
        $this->withSession(['member_idx' => 2])->deleteJson('/fan-post/50/comments/'.$comment['idx'])->assertForbidden();
    }

    public function test_recommendations_are_irreversible_and_reward_the_post_author_once(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 2, 'member_code' => 'memberCodeB2', 'email' => 'recommender@example.test',
            'nickname' => 'recommender', 'country_code' => 'US', 'status' => 'active',
        ]);
        DB::table('fan_posts')->insert(['idx' => 5, 'idol_idx' => 1, 'member_idx' => 1, 'title' => 'Real post', 'content' => 'Database content', 'status' => 'published']);

        $this->withSession(['member_idx' => 1])->postJson('/fan-post/5/recommendation')
            ->assertOk()->assertJsonPath('data.recommended', true)->assertJsonPath('data.recommendations', 1)
            ->assertJsonPath('data.monthly_recommendations', 1);
        $this->get(\App\Support\PublicUrl::fanPost(5))->assertOk()->assertSee('Recommend')->assertDontSee('Recommended');
        $this->postJson('/fan-post/5/recommendation')
            ->assertOk()->assertJsonPath('data.recommended', true)->assertJsonPath('data.recommendations', 1);
        DB::table('heart_reward_settings')->where('action_code', 'fan_post_recommend_received')
            ->update(['heart_amount' => 7, 'daily_limit' => 1]);
        DB::table('fan_posts')->insert(['idx' => 50, 'idol_idx' => 1, 'member_idx' => 1, 'status' => 'published']);

        $this->withSession(['member_idx' => 2])->postJson('/fan-post/50/recommendation')
            ->assertOk()->assertJsonPath('data.recommended', true)->assertJsonPath('data.recommendations', 1);
        $this->assertSame(1, DB::table('fan_post_likes')->where('fan_post_idx', 50)->count());
        $this->assertSame(7, (int) DB::table('members')->where('idx', 1)->value('heart_balance'));
        $this->assertSame(0, (int) DB::table('members')->where('idx', 2)->value('heart_balance'));
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 1,
            'reason' => 'fan_post_recommend_received',
            'amount' => 7,
            'operation_key' => 'fan_post_recommend_received:50:2',
            'actor_member_idx' => 2,
        ]);

        $this->withSession(['member_idx' => 2])->postJson('/fan-post/50/recommendation')
            ->assertOk()->assertJsonPath('data.recommended', true)->assertJsonPath('data.recommendations', 1);
        $this->assertSame(1, DB::table('fan_post_likes')->where('fan_post_idx', 50)->count());
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'fan_post_recommend_received')->count());

        DB::table('fan_posts')->insert(['idx' => 51, 'idol_idx' => 1, 'member_idx' => 1, 'status' => 'published']);
        $this->withSession(['member_idx' => 2])->postJson('/fan-post/51/recommendation')
            ->assertOk()->assertJsonPath('data.recommendations', 1);
        $this->assertSame(1, DB::table('fan_post_likes')->where('fan_post_idx', 51)->count());
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'fan_post_recommend_received')->count());

        DB::table('fan_posts')->insert(['idx' => 52, 'idol_idx' => 1, 'member_idx' => 2, 'status' => 'published']);
        $this->withSession(['member_idx' => 2])->postJson('/fan-post/52/recommendation')
            ->assertOk()->assertJsonPath('data.recommendations', 1);
        $this->assertSame(0, DB::table('heart_histories')->where('member_idx', 2)
            ->where('reason', 'fan_post_recommend_received')->count());

        DB::table('heart_reward_settings')->where('action_code', 'fan_post_recommend_received')
            ->update(['is_enabled' => 0]);
        DB::table('fan_posts')->insert(['idx' => 53, 'idol_idx' => 1, 'member_idx' => 1, 'status' => 'published']);
        $this->withSession(['member_idx' => 2])->postJson('/fan-post/53/recommendation')
            ->assertOk()->assertJsonPath('data.recommendations', 1);
        $this->assertSame(1, DB::table('fan_post_likes')->where('fan_post_idx', 53)->count());
        $this->assertSame(1, DB::table('heart_histories')->where('reason', 'fan_post_recommend_received')->count());
    }

    public function test_admin_recommendation_as_dummy_is_owned_and_audited_separately(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 2, 'member_code' => 'adminCode0001', 'email' => 'admin@example.test', 'nickname' => 'admin', 'member_level' => 10, 'is_dummy' => 0, 'status' => 'active'],
            ['idx' => 3, 'member_code' => 'dummyCode0001', 'email' => 'dummy@example.test', 'nickname' => 'dummy', 'member_level' => 1, 'is_dummy' => 1, 'status' => 'active'],
            ['idx' => 4, 'member_code' => 'authorCode001', 'email' => 'author@example.test', 'nickname' => 'author', 'member_level' => 1, 'is_dummy' => 0, 'status' => 'active'],
        ]);
        DB::table('fan_posts')->insert([
            'idx' => 60, 'idol_idx' => 1, 'member_idx' => 4, 'title' => 'Delegated recommendation target',
            'content' => 'Public post', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withSession(['member_idx' => 2])->post(route('admin.acting-dummy-member'), [
            'dummy_member_idx' => 3,
        ])->assertRedirect(route('home'));
        $this->postJson('/fan-post/60/recommendation')->assertOk()
            ->assertJsonPath('data.recommended', true)->assertJsonPath('data.recommendations', 1);

        $this->assertDatabaseHas('fan_post_likes', [
            'fan_post_idx' => 60, 'member_idx' => 3, 'actor_member_idx' => 2,
        ]);
        $this->assertDatabaseHas('heart_histories', [
            'member_idx' => 4, 'actor_member_idx' => 2, 'reason' => 'fan_post_recommend_received',
            'operation_key' => 'fan_post_recommend_received:60:3',
        ]);
        $this->assertSame(1, (int) DB::table('members')->where('idx', 4)->value('heart_balance'));
        $this->assertSame(0, (int) DB::table('members')->where('idx', 3)->value('heart_balance'));
    }

    public function test_first_public_view_increments_once_and_sets_a_protected_cookie(): void
    {
        $this->database();
        $this->insertPublicViewPost(50);

        $response = $this->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $this->assertSame(1, $this->postViewCount(50));

        $cookie = collect($response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === 'fan_post_view_times');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertFalse($cookie->isSecure());
        $this->assertFalse(str_contains($cookie->getValue(), '"50"'));
        $this->assertSame([50], array_keys(json_decode($this->viewCookiePayload($response), true)));
    }

    public function test_view_cookie_is_secure_over_https(): void
    {
        $this->database();
        $this->insertPublicViewPost(50);
        $response = $this->get(\Illuminate\Support\Uri::of(\App\Support\PublicUrl::fanPost(50))->withScheme('https'))->assertOk();
        $cookie = collect($response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === 'fan_post_view_times');

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isSecure());
    }

    public function test_repeat_view_does_not_increment_or_reset_the_window(): void
    {
        $this->database();
        $this->travelTo(now()->startOfMinute());
        $this->insertPublicViewPost(50);

        $first = $this->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $payload = $this->viewCookiePayload($first);
        $this->travel(59)->minutes();
        $this->withCookie('fan_post_view_times', $payload)->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $this->assertSame(1, $this->postViewCount(50));

        $this->travel(1)->minutes();
        $this->withCookie('fan_post_view_times', $payload)->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $this->assertSame(2, $this->postViewCount(50));
    }

    public function test_view_tracking_is_independent_per_post(): void
    {
        $this->database();
        $this->insertPublicViewPost(50);
        $this->insertPublicViewPost(51);

        $first = $this->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $second = $this->withCookie('fan_post_view_times', $this->viewCookiePayload($first))
            ->get(\App\Support\PublicUrl::fanPost(51))->assertOk();
        $this->assertSame(1, $this->postViewCount(50));
        $this->assertSame(1, $this->postViewCount(51));

        $this->withCookie('fan_post_view_times', $this->viewCookiePayload($second))
            ->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $this->assertSame(1, $this->postViewCount(50));
    }

    public function test_view_cookie_is_independent_of_login_and_logout(): void
    {
        $this->database();
        $this->insertPublicViewPost(50);

        $first = $this->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $payload = $this->viewCookiePayload($first);
        $this->withCookie('fan_post_view_times', $payload)->withSession(['member_idx' => 1])
            ->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $this->assertSame(1, $this->postViewCount(50));

        $this->post('/logout')->assertRedirect();
        $this->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $this->assertSame(1, $this->postViewCount(50));
    }

    public function test_invalid_view_cookies_are_ignored_and_replaced(): void
    {
        $this->database();
        $this->insertPublicViewPost(50);

        $response = $this->withUnencryptedCookie('fan_post_view_times', 'not-a-valid-encrypted-cookie')
            ->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $this->assertSame(1, $this->postViewCount(50));
        $this->assertNotNull(collect($response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === 'fan_post_view_times'));

        $this->withCookie('fan_post_view_times', json_encode(['50' => now()->addHour()->timestamp]))
            ->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $this->assertSame(2, $this->postViewCount(50));
    }

    public function test_view_cookie_capacity_does_not_evict_active_entries(): void
    {
        $this->database();
        $this->insertPublicViewPost(50);
        $activeViews = array_fill_keys(range(100, 139), now()->timestamp);

        $response = $this->withCookie('fan_post_view_times', json_encode($activeViews))
            ->get(\App\Support\PublicUrl::fanPost(50))->assertOk();

        $this->assertSame(0, $this->postViewCount(50));
        $this->assertFalse(collect($response->headers->getCookies())
            ->contains(fn ($cookie) => $cookie->getName() === 'fan_post_view_times'));
    }

    private function insertPublicViewPost(int $idx): void
    {
        DB::table('fan_posts')->insert([
            'idx' => $idx, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1,
            'title' => 'View test '.$idx, 'content' => 'Public view-count test.', 'status' => 'published',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function postViewCount(int $idx): int
    {
        return (int) DB::table('fan_posts')->where('idx', $idx)->value('view_count');
    }

    private function viewCookiePayload($response): string
    {
        $cookie = collect($response->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === 'fan_post_view_times');
        $this->assertNotNull($cookie);
        $decrypted = app('encrypter')->decrypt($cookie->getValue(), false);
        $payload = CookieValuePrefix::validate('fan_post_view_times', $decrypted, app('encrypter')->getAllKeys());
        $this->assertIsString($payload);

        return $payload;
    }

    public function test_member_can_report_another_published_post_once_with_valid_details(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 2, 'member_code' => 'memberCodeB2', 'email' => 'reporter@example.test',
            'nickname' => 'reporter', 'country_code' => 'US', 'password_hash' => Hash::make('Password1!'),
        ]);
        DB::table('fan_posts')->insert([
            'idx' => 50, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1,
            'title' => 'Reportable post', 'content' => 'Post body', 'status' => 'published',
        ]);

        $this->postJson('/fan-post/50/report', ['reason' => 'spam'])->assertUnauthorized();
        $this->withSession(['member_idx' => 2])->postJson('/fan-post/50/report', [
            'reason' => 'other',
        ])->assertUnprocessable()->assertJsonValidationErrors('details');
        $this->postJson('/fan-post/50/report', [
            'reason' => 'other', 'details' => 'Additional context for review.',
        ])->assertCreated()->assertJsonPath('success', true);
        $this->assertDatabaseHas('fan_post_reports', [
            'fan_post_idx' => 50, 'member_idx' => 2, 'reason' => 'other',
            'details' => 'Additional context for review.', 'status' => 'pending',
        ]);
        $this->postJson('/fan-post/50/report', ['reason' => 'spam'])
            ->assertStatus(409);
        $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/report', ['reason' => 'spam'])
            ->assertUnprocessable()->assertJsonPath('message', 'You cannot report your own Fan Post.');
    }

    public function test_admin_fan_post_report_filters_and_moderation_actions(): void
    {
        $this->database();
        $this->insertCommentReportMember(2);
        $this->insertCommentReportMember(3, 10);
        $this->createCommentReportFixture();
        $this->withSession(['member_idx' => 2])->postJson('/fan-post/50/report', ['reason' => 'spam'])->assertCreated();

        $list = route('admin.fan-post-reports.index');
        $detail = route('admin.fan-posts.show', 50);
        $status = route('admin.fan-post-reports.status', 1);
        $visibility = route('admin.fan-posts.visibility', 50);
        $this->get($list)->assertForbidden();
        $this->patch($visibility, ['status' => 'hidden', 'reason' => 'Review'])->assertForbidden();
        $this->withSession(['member_idx' => 3])->get($list.'?q=reporter_2&status=pending&reason=spam&sort%5B%5D=status')
            ->assertOk()->assertSee('Reportable post')->assertSee($detail, false);
        $this->get($list.'?q=Reportable&reason=other')->assertOk()->assertDontSee('Reportable post');
        $this->get($list.'?status=reviewed')->assertOk()->assertDontSee('Reportable post');

        $this->patch($status, ['status' => 'reviewed', 'reason' => 'Reviewed'])->assertRedirect();
        $this->assertDatabaseHas('fan_post_reports', ['idx' => 1, 'status' => 'reviewed']);
        $this->patchJson($visibility, ['status' => 'hidden'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->patch($visibility, ['status' => 'hidden', 'reason' => 'Moderation'])->assertRedirect();
        $this->get($list.'?status=reviewed')->assertOk()->assertSee('공개 복원');
        $this->get($detail)->assertOk()->assertSee('Public post body');
        $this->get(\App\Support\PublicUrl::fanPost(50))->assertRedirect();

        $this->patch($visibility, ['status' => 'published', 'reason' => 'Restored'])->assertRedirect();
        $this->get(\App\Support\PublicUrl::fanPost(50))->assertOk();
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'report_status_changed', 'target_idx' => 1]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'fan_post_hidden', 'target_idx' => 50]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'fan_post_restored', 'target_idx' => 50]);

        DB::table('fan_posts')->where('idx', 50)->update(['deleted_at' => now()]);
        $this->get($list)->assertOk()->assertSee('삭제된 게시물')->assertDontSee($visibility, false);
        $this->patch($visibility, ['status' => 'hidden', 'reason' => 'Moderation'])->assertNotFound();
    }

    private function createCommentReportFixture(int $commentMemberIdx = 1, array $postChanges = [], array $commentChanges = []): int
    {
        $post = array_replace([
            'idx' => 50, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1,
            'title' => 'Reportable post', 'content' => 'Public post body', 'status' => 'published',
            'created_at' => now(), 'updated_at' => now(),
        ], $postChanges);
        if (!DB::table('fan_posts')->where('idx', $post['idx'])->exists()) {
            DB::table('fan_posts')->insert($post);
        }

        return (int) DB::table('fan_post_comments')->insertGetId(array_replace([
            'fan_post_idx' => $post['idx'], 'member_idx' => $commentMemberIdx, 'actor_member_idx' => $commentMemberIdx,
            'content' => 'A public comment to review.', 'language_code' => 'en', 'status' => 'published',
            'deleted_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ], $commentChanges));
    }

    private function insertCommentReportMember(int $idx, int $level = 1, int $dummy = 0): void
    {
        DB::table('members')->insert([
            'idx' => $idx, 'member_code' => 'reportMember'.str_pad((string) $idx, 3, '0', STR_PAD_LEFT),
            'email' => 'report'.$idx.'@example.test', 'nickname' => 'reporter_'.$idx,
            'member_level' => $level, 'is_dummy' => $dummy, 'status' => 'active',
        ]);
    }

    public function test_comment_reports_require_login_prevent_duplicates_and_keep_dummy_actor_attribution(): void
    {
        $this->database();
        $this->insertCommentReportMember(2, 1, 1);
        $this->insertCommentReportMember(3, 10);
        $commentIdx = $this->createCommentReportFixture();

        $this->postJson('/fan-post/50/comments/'.$commentIdx.'/report', ['reason' => 'spam'])->assertUnauthorized();
        $session = ['member_idx' => 3, 'acting_dummy_member_idx' => 2];
        $this->withSession($session)->postJson('/fan-post/50/comments/'.$commentIdx.'/report', ['reason' => 'other'])
            ->assertUnprocessable()->assertJsonValidationErrors('details');
        $this->withSession($session)->postJson('/fan-post/50/comments/'.$commentIdx.'/report', [
            'reason' => 'harassment_hate', 'details' => 'Please review this comment.',
        ])->assertCreated()->assertJsonPath('success', true);

        $this->assertDatabaseHas('fan_post_comment_reports', [
            'comment_idx' => $commentIdx, 'member_idx' => 2, 'actor_member_idx' => 3,
            'reason' => 'harassment_hate', 'status' => 'pending',
        ]);
        $this->withSession($session)->postJson('/fan-post/50/comments/'.$commentIdx.'/report', ['reason' => 'spam'])
            ->assertStatus(409);
        $this->assertSame('published', DB::table('fan_post_comments')->where('idx', $commentIdx)->value('status'));
    }

    public function test_comment_authors_cannot_report_their_own_comments(): void
    {
        $this->database();
        $commentIdx = $this->createCommentReportFixture();

        $this->withSession(['member_idx' => 1])->postJson('/fan-post/50/comments/'.$commentIdx.'/report', [
            'reason' => 'spam',
        ])->assertUnprocessable()->assertJsonPath('message', 'You cannot report your own comment.');
        $this->assertDatabaseMissing('fan_post_comment_reports', ['comment_idx' => $commentIdx]);
    }

    public function test_comment_report_button_is_only_shown_for_other_members_and_guests_get_sign_in_trigger(): void
    {
        $this->database();
        $this->insertCommentReportMember(2);
        $this->createCommentReportFixture(2);

        $this->get(\App\Support\PublicUrl::fanPost(50))->assertOk()
            ->assertSee('data-comment-report-open', false)
            ->assertSee('data-signed-in="false"', false)
            ->assertSee('data-sign-in-open', false);
        $this->withSession(['member_idx' => 1])->get(\App\Support\PublicUrl::fanPost(50))->assertOk()
            ->assertSee('data-comment-report-open', false)
            ->assertSee('data-signed-in="true"', false);
        $this->withSession(['member_idx' => 2])->get(\App\Support\PublicUrl::fanPost(50))->assertOk()
            ->assertSee('data-comment-delete', false)
            ->assertDontSee('data-comment-report-open', false);
    }

    public function test_comment_reports_reject_hidden_or_deleted_comments_and_inaccessible_posts(): void
    {
        $this->database();
        $this->insertCommentReportMember(2);
        $session = ['member_idx' => 2];

        $hiddenComment = $this->createCommentReportFixture(1, [], ['status' => 'hidden']);
        $deletedComment = $this->createCommentReportFixture(1, [], ['deleted_at' => now()]);
        $hiddenPostComment = $this->createCommentReportFixture(1, ['idx' => 51, 'status' => 'hidden']);

        foreach ([$hiddenComment, $deletedComment, $hiddenPostComment] as $commentIdx) {
            $postIdx = $commentIdx === $hiddenPostComment ? 51 : 50;
            $this->withSession($session)->postJson('/fan-post/'.$postIdx.'/comments/'.$commentIdx.'/report', [
                'reason' => 'spam',
            ])->assertNotFound();
        }
        $this->assertSame(0, DB::table('fan_post_comment_reports')->count());
    }

    public function test_comment_report_admin_permissions_status_and_soft_hide_preserve_heart_history(): void
    {
        $this->database();
        $this->insertCommentReportMember(2);
        $this->insertCommentReportMember(3, 10);
        $commentIdx = $this->createCommentReportFixture();
        DB::table('fan_post_comment_reports')->insert([
            'comment_idx' => $commentIdx, 'member_idx' => 2, 'actor_member_idx' => 2,
            'reason' => 'spam', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $historyCount = DB::table('heart_histories')->count();
        $reportUrl = route('admin.fan-post-comment-reports.index');
        $postIdx = DB::table('fan_post_comments')->where('idx', $commentIdx)->value('fan_post_idx');
        $adminPostUrl = route('admin.fan-posts.show', $postIdx);

        $this->get('/admin/fan-post-comment-reports')->assertRedirect('/');
        $this->withSession(['member_idx' => 2])->get('/admin/fan-post-comment-reports')->assertForbidden();
        $this->withSession(['member_idx' => 3])->get('/admin/fan-post-comment-reports')
            ->assertOk()->assertSee('reporter_2')->assertSee('A public comment to review.')
            ->assertSee($adminPostUrl.'#admin-fan-post-comments', false);
        $this->get($reportUrl.'?q=reporter_2&status=pending')->assertOk()->assertSee('A public comment to review.');
        $this->get($reportUrl.'?q=reporter_2&status=reviewed')->assertOk()->assertDontSee('A public comment to review.');
        $this->get($reportUrl.'?q=no-matching-comment')->assertOk()->assertDontSee('A public comment to review.');
        $this->withSession(['member_idx' => 3])->patch('/admin/fan-post-comment-reports/1/status', [
            'status' => 'reviewing', 'reason' => '검토 시작',
        ])->assertRedirect();
        $this->assertDatabaseHas('fan_post_comment_reports', ['idx' => 1, 'status' => 'reviewing']);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'fan_post_comment_report_status_changed']);

        $this->withSession(['member_idx' => 3])->patch('/admin/fan-post-comments/'.$commentIdx.'/visibility', [
            'reason' => '운영정책 위반',
        ])->assertRedirect();
        $this->assertDatabaseHas('fan_post_comments', ['idx' => $commentIdx, 'status' => 'hidden']);
        $this->assertNotNull(DB::table('fan_post_comments')->where('idx', $commentIdx)->value('deleted_at'));
        $this->assertSame($historyCount, DB::table('heart_histories')->count());
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'fan_post_comment_hidden']);
        $this->get($reportUrl.'?status=reviewing')->assertOk()
            ->assertSee('관리자 비공개 처리')->assertSee(route('admin.fan-post-comments.restore', $commentIdx), false);
        $this->get($adminPostUrl)->assertOk()->assertSeeInOrder(['댓글', '비공개', 'A public comment to review.']);
    }

    public function test_admin_can_restore_moderator_hidden_comment_without_changing_related_records(): void
    {
        $this->database();
        $this->insertCommentReportMember(2);
        $this->insertCommentReportMember(3, 10);
        $commentIdx = $this->createCommentReportFixture();
        DB::table('fan_post_comment_reports')->insert([
            'comment_idx' => $commentIdx, 'member_idx' => 2, 'actor_member_idx' => 2,
            'reason' => 'spam', 'status' => 'reviewing', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('fan_post_comment_translations')->insert([
            'comment_idx' => $commentIdx, 'language_code' => 'ko', 'translated_content' => '번역 보존',
            'source_hash' => hash('sha256', 'A public comment to review.'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $originalContent = DB::table('fan_post_comments')->where('idx', $commentIdx)->value('content');
        $heartHistoryCount = DB::table('heart_histories')->count();
        $adminSession = ['member_idx' => 3];

        $this->withSession($adminSession)->patch('/admin/fan-post-comments/'.$commentIdx.'/visibility', [
            'reason' => '운영 정책 위반',
        ])->assertRedirect();
        $this->assertDatabaseHas('fan_post_comments', ['idx' => $commentIdx, 'status' => 'hidden']);

        $this->withSession($adminSession)->patch('/admin/fan-post-comments/'.$commentIdx.'/restore', [
            'reason' => '재검토 결과 공개',
        ])->assertRedirect();

        $this->assertDatabaseHas('fan_post_comments', [
            'idx' => $commentIdx, 'status' => 'published', 'deleted_at' => null, 'content' => $originalContent,
        ]);
        $this->assertDatabaseHas('fan_post_comment_translations', [
            'comment_idx' => $commentIdx, 'translated_content' => '번역 보존',
        ]);
        $this->assertDatabaseHas('fan_post_comment_reports', ['comment_idx' => $commentIdx, 'status' => 'reviewing']);
        $this->assertSame($heartHistoryCount, DB::table('heart_histories')->count());
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'fan_post_comment_restored', 'target_idx' => $commentIdx]);
    }

    public function test_comment_restore_requires_admin_and_refuses_author_deleted_comments(): void
    {
        $this->database();
        $this->insertCommentReportMember(2);
        $this->insertCommentReportMember(3, 10);
        $moderatorHiddenIdx = $this->createCommentReportFixture();
        $authorDeletedIdx = $this->createCommentReportFixture(1, ['idx' => 51], [
            'status' => 'hidden', 'deleted_at' => now(),
        ]);
        DB::table('admin_activity_logs')->insert([
            'actor_member_idx' => 3, 'action' => 'fan_post_comment_hidden',
            'target_type' => 'fan_post_comment', 'target_idx' => $moderatorHiddenIdx,
            'reason' => 'moderation', 'summary' => 'hidden', 'created_at' => now(),
        ]);
        DB::table('fan_post_comments')->where('idx', $moderatorHiddenIdx)->update([
            'status' => 'hidden', 'deleted_at' => now(),
        ]);
        foreach ([$moderatorHiddenIdx, $authorDeletedIdx] as $commentIdx) {
            DB::table('fan_post_comment_reports')->insert([
                'comment_idx' => $commentIdx, 'member_idx' => 2, 'actor_member_idx' => 2,
                'reason' => 'spam', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->withSession(['member_idx' => 2])->patch('/admin/fan-post-comments/'.$moderatorHiddenIdx.'/restore', [
            'reason' => 'unauthorized',
        ])->assertForbidden();
        $this->withSession(['member_idx' => 3])->get('/admin/fan-post-comment-reports')
            ->assertOk()
            ->assertSee(route('admin.fan-post-comments.restore', $moderatorHiddenIdx), false)
            ->assertDontSee(route('admin.fan-post-comments.restore', $authorDeletedIdx), false)
            ->assertSee('작성자 삭제');
        $this->withSession(['member_idx' => 3])->patch('/admin/fan-post-comments/'.$authorDeletedIdx.'/restore', [
            'reason' => 'must remain deleted',
        ])->assertStatus(409);
        $this->assertDatabaseHas('fan_post_comments', [
            'idx' => $authorDeletedIdx, 'status' => 'hidden',
        ]);
        $this->assertNotNull(DB::table('fan_post_comments')->where('idx', $authorDeletedIdx)->value('deleted_at'));
    }

    public function test_comment_report_received_time_is_converted_from_utc_to_kst(): void
    {
        $this->database();
        $this->insertCommentReportMember(2);
        $this->insertCommentReportMember(3, 10);
        $commentIdx = $this->createCommentReportFixture();
        DB::table('fan_post_comment_reports')->insert([
            'comment_idx' => $commentIdx, 'member_idx' => 2, 'actor_member_idx' => 2,
            'reason' => 'spam', 'status' => 'pending',
            'created_at' => '2026-10-16 15:30:00', 'updated_at' => '2026-10-16 15:30:00',
        ]);

        $this->withSession(['member_idx' => 3])->get('/admin/fan-post-comment-reports')
            ->assertOk()->assertSee('2026-10-17 00:30')
            ->assertSee('datetime="2026-10-17T00:30:00+09:00"', false);
    }

    public function test_admin_hidden_fan_post_redirects_to_public_list_with_localized_one_time_message(): void
    {
        $this->database();
        $this->createCommentReportFixture(1, [
            'title' => 'Hidden from public', 'status' => 'hidden',
        ]);

        $this->withSession(['locale' => 'en'])->get(\App\Support\PublicUrl::fanPost(50).'?sort=liked&page=4')
            ->assertStatus(302)
            ->assertRedirect(route('fan-posts.index', ['sort' => 'liked', 'page' => 4]))
            ->assertSessionHas('global_notification', fn (array $notification) =>
                $notification['message'] === 'This Fan Post is no longer publicly available.'
            );

        $referer = route('fan-posts.index', ['sort' => 'monthly_liked', 'page' => 2]);
        $this->withSession(['locale' => 'ko'])->withHeader('referer', $referer)
            ->get(\App\Support\PublicUrl::fanPost(50))
            ->assertStatus(302)
            ->assertRedirect($referer)
            ->assertSessionHas('global_notification', fn (array $notification) =>
                $notification['message'] === '비공개 처리된 팬포스트입니다.'
            );
    }

    public function test_missing_deleted_and_inactive_fan_posts_redirect_to_home(): void
    {
        $this->database();
        $this->createCommentReportFixture(1, ['title' => 'Deleted hidden post', 'status' => 'hidden']);
        DB::table('fan_posts')->where('idx', 50)->update(['deleted_at' => now()]);
        $this->get('/fan-post/50')->assertRedirect(route('home'));
        $this->get('/fan-post/999999')->assertRedirect(route('home'));

        DB::table('fan_posts')->where('idx', 50)->update(['deleted_at' => null]);
        DB::table('members')->where('idx', 1)->update(['status' => 'suspended']);
        $this->get('/fan-post/50')->assertRedirect(route('home'));
    }

    public function test_queued_and_cancelled_fan_post_detail_urls_redirect_to_home(): void
    {
        $this->database();
        $this->createCommentReportFixture(1, ['title' => 'Private queued post', 'status' => 'queued']);
        $this->get('/fan-post/50')->assertRedirect(route('home'));

        DB::table('fan_posts')->where('idx', 50)->update(['status' => 'cancelled']);
        $this->get('/fan-post/50')->assertRedirect(route('home'));
    }

    public function test_author_can_edit_fan_post_text_without_changing_image_or_likes(): void
    {
        $this->database();
        Storage::fake('public');
        Storage::disk('public')->put('fan-posts/original.jpg', 'original-image');
        $this->createCommentReportFixture(1, [
            'media_type' => 'image', 'image_path' => 'storage/fan-posts/original.jpg', 'language_code' => 'ko', 'view_count' => 9,
        ]);
        DB::table('idols')->insert(['idx' => 2, 'name' => 'Another Idol', 'status' => 'active']);
        DB::table('fan_post_tags')->insert(['fan_post_idx' => 50, 'tag' => 'original-tag']);
        DB::table('fan_post_likes')->insert(['fan_post_idx' => 50, 'member_idx' => 1, 'actor_member_idx' => 1]);
        DB::table('fan_post_comments')->insert([
            'fan_post_idx' => 50, 'member_idx' => 1, 'actor_member_idx' => 1,
            'request_key' => 'edit-preserve-comment', 'content' => 'Existing comment', 'language_code' => 'ko',
            'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $editResponse = $this->withSession(['member_idx' => 1])->get('/fan-post/50/edit')->assertOk();
        $editHtml = $editResponse->getContent();
        $sectionPositions = array_map(fn (string $marker): int|false => strpos($editHtml, $marker), [
            'for="fan-post-idol"', 'for="fan-post-language"',
            'id="fan-post-media-label"', 'for="fan-post-content"', 'for="fan-post-tag-entry"',
        ]);
        $this->assertNotContains(false, $sectionPositions);
        $sortedPositions = $sectionPositions;
        sort($sortedPositions);
        $this->assertSame($sortedPositions, $sectionPositions);

        $editResponse
            ->assertDontSee('name="title"', false)
            ->assertSee('name="content"', false)
            ->assertSee('name="tags"', false)
            ->assertDontSee('name="idol_idx"', false)
            ->assertDontSee('name="language_code"', false)
            ->assertSee('Demo Idol')
            ->assertSee('(KO)')
            ->assertDontSee('data-media-panel', false)
            ->assertSee('disabled aria-disabled="true"', false)
            ->assertSee(asset('storage/fan-posts/original.jpg'), false)
            ->assertSee(__('ui.fan_post_media_immutable'))
            ->assertDontSee('data-image-input', false)
            ->assertDontSee('Media Guidelines')
            ->assertDontSee('이미지를 자르거나 편집할 수 있습니다.')
            ->assertDontSee('data-crop-dialog', false);

        $originalUrl = \App\Support\PublicUrl::fanPost(50);
        $this->put('/fan-post/50', [
            'title' => 'Updated title', 'content' => 'Updated body', 'tags' => 'updated-tag,second_tag',
        ])->assertRedirect($originalUrl);
        $this->assertSame($originalUrl, \App\Support\PublicUrl::fanPost(50));

        $this->assertDatabaseHas('fan_posts', [
            'idx' => 50, 'title' => 'Updated body', 'content' => 'Updated body',
            'idol_idx' => 1, 'language_code' => 'ko', 'media_type' => 'image',
            'image_path' => 'storage/fan-posts/original.jpg', 'view_count' => 9,
        ]);
        $this->assertSame(['updated-tag', 'second_tag'], DB::table('fan_post_tags')->where('fan_post_idx', 50)->orderBy('idx')->pluck('tag')->all());
        $this->assertSame(1, DB::table('fan_post_likes')->where('fan_post_idx', 50)->count());
        $this->assertSame(2, DB::table('fan_post_comments')->where('fan_post_idx', 50)->count());
    }

    public function test_fan_post_text_edit_is_allowed_with_zero_likes(): void
    {
        $this->database();
        $this->createCommentReportFixture(1, ['title' => 'No likes yet']);

        $this->withSession(['member_idx' => 1])->put('/fan-post/50', [
            'title' => 'Edited without likes', 'content' => 'Updated text',
        ])->assertRedirect(\App\Support\PublicUrl::fanPost((int) 50));

        $this->assertSame('Updated text', DB::table('fan_posts')->where('idx', 50)->value('title'));
    }

    public function test_fan_post_edit_shows_youtube_media_as_a_read_only_preview(): void
    {
        $this->database();
        $this->createCommentReportFixture(1, [
            'media_type' => 'youtube', 'youtube_video_id' => 'abcdefghijk', 'language_code' => 'en',
        ]);

        $this->withSession(['member_idx' => 1])->get('/fan-post/50/edit')->assertOk()
            ->assertSee('https://www.youtube.com/watch?v=abcdefghijk', false)
            ->assertSee(__('ui.youtube_video'))
            ->assertSee(__('ui.fan_post_media_immutable'))
            ->assertDontSee('name="youtube_url"', false)
            ->assertDontSee('name="media_type"', false);
    }

    public function test_fan_post_edit_rejects_protected_field_mutation_attempts(): void
    {
        $this->database();
        Storage::fake('public');
        $this->createCommentReportFixture(1, [
            'media_type' => 'image', 'image_path' => 'storage/fan-posts/original.jpg', 'language_code' => 'ko',
        ]);
        $session = $this->withSession(['member_idx' => 1]);

        $session->from('/fan-post/50/edit')->put('/fan-post/50', [
            'idol_idx' => 1, 'title' => 'Attempted replacement', 'content' => 'Body', 'language_code' => 'en',
            'media_type' => 'image', 'tags' => '', 'image' => \Illuminate\Http\UploadedFile::fake()->image('replacement.jpg'),
        ])->assertSessionHasErrors('image');
        $session->from('/fan-post/50/edit')->put('/fan-post/50', [
            'idol_idx' => 1, 'title' => 'Attempted removal', 'content' => 'Body', 'language_code' => 'en',
            'media_type' => 'youtube', 'youtube_url' => 'https://youtu.be/abcdefghijk', 'tags' => '',
        ])->assertSessionHasErrors('media_type');
        $session->from('/fan-post/50/edit')->put('/fan-post/50', [
            'idol_idx' => 1, 'title' => 'Attempted path edit', 'content' => 'Body', 'language_code' => 'en',
            'media_type' => 'image', 'image_path' => 'storage/fan-posts/other.jpg', 'tags' => '',
        ])->assertSessionHasErrors('image_path');
        $session->from('/fan-post/50/edit')->put('/fan-post/50', [
            'idol_idx' => 1, 'title' => 'Attempted reorder', 'content' => 'Body', 'language_code' => 'en',
            'media_type' => 'image', 'image_order' => [1], 'tags' => '',
        ])->assertSessionHasErrors('image_order');

        $this->createCommentReportFixture(1, ['idx' => 51, 'media_type' => 'text']);
        $session->from('/fan-post/51/edit')->put('/fan-post/51', [
            'idol_idx' => 1, 'title' => 'Attempted image addition', 'content' => 'Body', 'language_code' => 'en',
            'media_type' => 'image', 'tags' => '',
        ])->assertSessionHasErrors('media_type');

        $session->from('/fan-post/50/edit')->put('/fan-post/50', [
            'title' => 'Attempted idol change', 'content' => 'Body', 'idol_idx' => 2,
        ])->assertSessionHasErrors('idol_idx');
        $session->from('/fan-post/50/edit')->put('/fan-post/50', [
            'title' => 'Attempted language change', 'content' => 'Body', 'language_code' => 'en',
        ])->assertSessionHasErrors('language_code');
        $session->from('/fan-post/50/edit')->put('/fan-post/50', [
            'title' => 'Allowed tag change', 'content' => 'Body', 'tags' => 'new-tag',
        ])->assertRedirect(\App\Support\PublicUrl::fanPost((int) 50));

        $this->assertSame('storage/fan-posts/original.jpg', DB::table('fan_posts')->where('idx', 50)->value('image_path'));
        $this->assertSame(1, (int) DB::table('fan_posts')->where('idx', 50)->value('idol_idx'));
        $this->assertSame('ko', DB::table('fan_posts')->where('idx', 50)->value('language_code'));
        $this->assertSame(['new-tag'], DB::table('fan_post_tags')->where('fan_post_idx', 50)->pluck('tag')->all());
    }

    public function test_author_can_delete_a_fan_post_and_representative_images_fall_back_in_order(): void
    {
        $this->database();
        Storage::fake('public');
        Storage::disk('public')->put('fan-posts/first.jpg', 'first-image');
        Storage::disk('public')->put('fan-posts/second.jpg', 'second-image');
        DB::table('idols')->where('idx', 1)->update(['image_path' => 'storage/idols/profile.jpg']);
        DB::table('fan_posts')->insert([
            ['idx' => 50, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'First image', 'media_type' => 'image', 'image_path' => 'storage/fan-posts/first.jpg', 'content' => 'Body', 'status' => 'published', 'view_count' => 0, 'created_at' => '2026-10-01 10:00:00', 'updated_at' => '2026-10-01 10:00:00'],
            ['idx' => 51, 'idol_idx' => 1, 'member_idx' => 1, 'actor_member_idx' => 1, 'title' => 'Second image', 'media_type' => 'image', 'image_path' => 'storage/fan-posts/second.jpg', 'content' => 'Body', 'status' => 'published', 'view_count' => 0, 'created_at' => '2026-10-02 10:00:00', 'updated_at' => '2026-10-02 10:00:00'],
        ]);
        DB::table('fan_post_likes')->insert([
            ['fan_post_idx' => 50, 'member_idx' => 1], ['fan_post_idx' => 50, 'member_idx' => 2],
            ['fan_post_idx' => 51, 'member_idx' => 2],
        ]);
        $ranking = app(\App\Support\PublicRanking::class);
        $this->assertStringContainsString('first.jpg', $ranking->representativeImages(1, 'profile.jpg')[0]);

        $this->withSession(['member_idx' => 1])->delete('/fan-post/50')
            ->assertRedirect(route('fan-posts.index'));
        $this->assertNotNull(DB::table('fan_posts')->where('idx', 50)->value('deleted_at'));
        $this->assertSame(2, DB::table('fan_post_likes')->where('fan_post_idx', 50)->count());
        $this->get('/fan-post/50')->assertRedirect(route('home'));
        $this->get(route('fan-posts.index'))->assertOk()->assertDontSee('First image');
        $remaining = $ranking->representativeImages(1, 'profile.jpg');
        $this->assertCount(1, $remaining);
        $this->assertStringContainsString('second.jpg', $remaining[0]);

        $this->withSession(['member_idx' => 1])->delete('/fan-post/51')->assertRedirect(route('fan-posts.index'));
        $this->assertSame(['profile.jpg'], $ranking->representativeImages(1, 'profile.jpg'));
        $this->assertSame([\App\Support\ManagedImageStorage::defaultUrl()], $ranking->representativeImages(1, null));
    }

    public function test_admin_sees_delete_above_report_and_can_soft_delete_another_members_post(): void
    {
        $this->database();
        $this->insertOtherMember(2);
        DB::table('members')->where('idx', 2)->update(['member_level' => 10]);
        $this->insertPublicViewPost(50);

        $adminDeleteUrl = route('admin.fan-posts.destroy', ['idx' => 50]);
        $publicUrl = \App\Support\PublicUrl::fanPost(50);
        $this->get($publicUrl.'?comments_page=1')->assertOk()
            ->assertSee('data-social-share-open', false)
            ->assertSee('value="'.$publicUrl.'" data-social-share-url', false)
            ->assertDontSee($adminDeleteUrl);
        $this->withSession(['member_idx' => 1])->get($publicUrl)
            ->assertOk()->assertDontSee($adminDeleteUrl)
            ->assertSeeInOrder(['data-social-share-open', route('fan-post.destroy', ['idx' => 50])], false);
        $this->withSession(['member_idx' => 1])->delete($adminDeleteUrl)->assertForbidden();
        $this->withSession(['member_idx' => 2])->get(\App\Support\PublicUrl::fanPost(50))
            ->assertOk()->assertSee($adminDeleteUrl)
            ->assertSeeInOrder(['data-social-share-open', $adminDeleteUrl, 'data-fan-post-report-open'], false);

        DB::table('fan_posts')->where('idx', 50)->update(['member_idx' => 2]);
        $this->withSession(['member_idx' => 2])->get(\App\Support\PublicUrl::fanPost(50))
            ->assertOk()->assertSeeInOrder([route('fan-post.edit', ['idx' => 50]), $adminDeleteUrl]);

        $this->withSession(['member_idx' => 2])->delete($adminDeleteUrl)
            ->assertRedirect(route('fan-posts.index'));
        $this->assertNotNull(DB::table('fan_posts')->where('idx', 50)->value('deleted_at'));
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_member_idx' => 2, 'action' => 'fan_post_deleted',
            'target_type' => 'fan_post', 'target_idx' => 50,
        ]);
        $this->get('/fan-post/50')->assertRedirect(route('home'));
    }

    public function test_only_the_fan_post_author_can_edit_or_delete(): void
    {
        $this->database();
        $this->insertOtherMember(2);
        $this->createCommentReportFixture();

        $this->withSession(['member_idx' => 2])->get(\App\Support\PublicUrl::fanPost(50))
            ->assertOk()->assertSee('data-social-share-open', false)
            ->assertDontSee('fan-detail-owner-delete', false);
        $this->withSession(['member_idx' => 2])->get('/fan-post/50/edit')->assertNotFound();
        $this->withSession(['member_idx' => 2])->put('/fan-post/50', [])->assertNotFound();
        $this->withSession(['member_idx' => 2])->delete('/fan-post/50')->assertNotFound();
        $this->assertNull(DB::table('fan_posts')->where('idx', 50)->value('deleted_at'));
    }

    public function test_unknown_public_urls_redirect_to_home_for_each_locale(): void
    {
        $this->database();

        $this->withSession(['locale' => 'en'])->get('/this-page-does-not-exist')
            ->assertRedirect(route('home'));

        $this->withSession(['locale' => 'ko'])->get('/also-not-a-real-page')
            ->assertRedirect(route('home'));
    }
}
