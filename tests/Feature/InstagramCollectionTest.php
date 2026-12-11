<?php

namespace Tests\Feature;

use App\Support\InstagramCollector;
use App\Support\PublicRanking;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstagramCollectionTest extends TestCase
{
    private function database(): void
    {
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) $this->markTestSkipped('pdo_sqlite is required.');
        DB::statement('CREATE TABLE instagram_settings (idx INTEGER PRIMARY KEY, graph_version TEXT, account_id TEXT, access_token_encrypted TEXT, is_enabled INTEGER, interval_minutes INTEGER, next_run_at TEXT, last_idol_idx INTEGER, last_success_at TEXT, last_error TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE instagram_imports (idx INTEGER PRIMARY KEY AUTOINCREMENT, instagram_media_id TEXT UNIQUE, shortcode TEXT UNIQUE, idol_idx INTEGER, fan_post_idx INTEGER, username TEXT, media_type TEXT, permalink TEXT, source_published_at TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT (\'test-\' || lower(hex(randomblob(8)))), name TEXT, sns TEXT, sns_links TEXT, sns_account_metadata TEXT, status TEXT)');
        DB::statement('CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, email TEXT, nickname TEXT, country_code TEXT, profile_image_path TEXT, heart_balance INTEGER DEFAULT 0, is_dummy INTEGER, member_level INTEGER, favorite_idol_1_idx INTEGER, favorite_idol_2_idx INTEGER, favorite_idol_3_idx INTEGER, status TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY AUTOINCREMENT, fan_post_code TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT (\'Fp\' || hex(randomblob(5))), idol_idx INTEGER, member_idx INTEGER, actor_member_idx INTEGER, media_type TEXT, language_code TEXT, language_is_auto INTEGER DEFAULT 0, title TEXT, content TEXT, image_path TEXT, is_cover_excluded INTEGER NOT NULL DEFAULT 0, youtube_video_id TEXT, status TEXT, published_at TEXT, view_count INTEGER, deleted_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE fan_post_likes (fan_post_idx INTEGER, member_idx INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)');
        DB::statement('CREATE TABLE admin_activity_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)');
        DB::table('instagram_settings')->insert(['idx' => 1, 'graph_version' => 'v27.0', 'account_id' => '17841425729477439', 'access_token_encrypted' => Crypt::encryptString('test-token'), 'is_enabled' => 1, 'interval_minutes' => 5, 'next_run_at' => null, 'updated_at' => now()]);
        DB::table('idols')->insert([
            ['idx' => 1, 'name' => 'Image idol', 'sns' => null, 'sns_links' => '["https://www.instagram.com/image_idol/"]', 'status' => 'active'],
            ['idx' => 2, 'name' => 'Video idol', 'sns' => null, 'sns_links' => '["https://www.instagram.com/video_idol/"]', 'status' => 'active'],
        ]);
        DB::table('members')->insert([
            ['idx' => 10, 'is_dummy' => 1, 'member_level' => 1, 'favorite_idol_1_idx' => null, 'status' => 'active'],
            ['idx' => 11, 'is_dummy' => 1, 'member_level' => 1, 'favorite_idol_1_idx' => 1, 'status' => 'active'],
        ]);
    }

    public function test_admin_settings_page_and_encrypted_token_update(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'ADMIN', 'nickname' => 'Admin', 'is_dummy' => 0, 'member_level' => 10, 'status' => 'active']);
        $this->withSession(['member_idx' => 1])->get(route('admin.instagram.index'))
            ->assertOk()->assertSee('인스타그램')->assertDontSee('test-token');
        $this->withSession(['member_idx' => 10])->get(route('admin.instagram.index'))->assertForbidden();
        $this->withSession(['member_idx' => 1])->put(route('admin.instagram.update'), [
            'graph_version' => 'v27.0', 'account_id' => '17841425729477439',
            'access_token' => 'replacement-secret', 'is_enabled' => '1', 'interval_minutes' => '5',
        ])->assertRedirect();
        $settings = DB::table('instagram_settings')->where('idx', 1)->first();
        $this->assertSame('replacement-secret', Crypt::decryptString($settings->access_token_encrypted));
        $this->assertStringNotContainsString('replacement-secret', $settings->access_token_encrypted);
        $this->assertSame(1, (int) $settings->is_enabled);
    }

    public function test_round_robin_duplicate_prevention_and_image_eligibility(): void
    {
        $this->database();
        DB::table('members')->where('idx', 11)->update(['country_code' => 'JP']);
        DB::table('idols')->where('idx', 1)->update([
            'sns_links' => '["https://www.instagram.com/image_japan/","https://www.instagram.com/image_idol/"]',
            'sns_account_metadata' => '{"instagram:image_japan":{"country_code":"JP","description":"공식"},"instagram:image_idol":{"country_code":"KR"}}',
        ]);
        Storage::fake('public');
        $this->travelTo(Carbon::parse('2026-11-29 00:00:00', 'UTC'));
        $collector = new class extends InstagramCollector {
            protected function downloadImage(string $url): array
            {
                return ['data' => 'test-image', 'extension' => 'jpg'];
            }
        };
        $this->app->instance(InstagramCollector::class, $collector);
        $imageId = 'image-1';
        Http::fake(function ($request) use (&$imageId) {
            $image = str_contains($request->url(), 'image_idol');
            return Http::response(['business_discovery' => [
                'username' => $image ? 'image_idol' : 'video_idol',
                'media' => ['data' => [[
                    'id' => $image ? $imageId : 'video-1',
                    'media_type' => $image ? 'IMAGE' : 'VIDEO',
                    'media_url' => $image ? 'https://scontent.cdninstagram.com/photo.jpg' : null,
                    'permalink' => $image ? 'https://www.instagram.com/p/abc123/' : 'https://www.instagram.com/reel/def456/',
                    'timestamp' => '2026-11-28T12:00:00+0000', 'caption' => $image ? 'Caption' : '',
                ]]],
            ]], 200);
        });

        $this->assertSame(0, Artisan::call('fan-posts:collect-instagram'));
        $this->assertDatabaseCount('fan_posts', 1);
        $imagePost = DB::table('fan_posts')->first();
        $this->assertSame(1, (int) $imagePost->idol_idx);
        $this->assertSame(11, (int) $imagePost->member_idx);
        $this->assertSame('image', $imagePost->media_type);
        $this->assertSame('Caption', $imagePost->title);
        $this->assertSame('ja', $imagePost->language_code);
        Storage::disk('public')->assertExists(substr($imagePost->image_path, 8));
        $this->assertSame(0, DB::table('fan_post_likes')->count());
        DB::table('fan_post_likes')->insert(['fan_post_idx' => $imagePost->idx, 'member_idx' => 10, 'created_at' => now()]);
        $this->assertCount(1, app(PublicRanking::class)->popularImages(1));

        Artisan::call('fan-posts:collect-instagram');
        $this->assertDatabaseCount('fan_posts', 1);
        $this->travel(5)->minutes();
        $this->assertSame(0, Artisan::call('fan-posts:collect-instagram'));
        $this->assertDatabaseCount('fan_posts', 2);
        $videoPost = DB::table('fan_posts')->where('idol_idx', 2)->first();
        $this->assertSame('text', $videoPost->media_type);
        $this->assertSame('Video idol Fan Post', $videoPost->title);
        $videoCountry = DB::table('members')->where('idx', $videoPost->member_idx)->value('country_code');
        $this->assertSame(\App\Support\FanPostLanguages::forMemberCountry($videoCountry) ?? 'ko', $videoPost->language_code);
        $this->assertNull($videoPost->image_path);
        $this->assertSame([], app(PublicRanking::class)->popularImages(2));

        DB::table('fan_posts')->where('idx', $imagePost->idx)->update(['deleted_at' => now()]);
        $imageId = 'image-2'; // The same shortcode must remain blocked even if a media ID changes.
        $this->travel(5)->minutes();
        Artisan::call('fan-posts:collect-instagram');
        $this->assertDatabaseCount('fan_posts', 2);
        $this->assertDatabaseCount('instagram_imports', 2);
        $this->assertSame('abc123', DB::table('instagram_imports')->where('instagram_media_id', 'image-1')->value('shortcode'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'image_japan'));
    }

    public function test_meta_error_is_korean_and_does_not_reveal_token(): void
    {
        $this->database();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => [
            'code' => 190, 'message' => 'Invalid OAuth access token: test-token',
        ]], 400)]);
        $this->assertSame(1, Artisan::call('fan-posts:collect-instagram'));
        $error = DB::table('instagram_settings')->where('idx', 1)->value('last_error');
        $this->assertStringContainsString('액세스 토큰이 유효하지 않거나 만료되었습니다.', $error);
        $this->assertStringNotContainsString('test-token', $error);
        $this->assertDatabaseCount('fan_posts', 0);
    }

    public function test_manual_button_collects_one_idol_per_click_without_changing_schedule(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'ADMIN', 'nickname' => 'Admin',
            'is_dummy' => 0, 'member_level' => 10, 'status' => 'active']);
        $nextRun = now('UTC')->addHour()->format('Y-m-d H:i:s');
        DB::table('instagram_settings')->where('idx', 1)->update(['is_enabled' => 0, 'next_run_at' => $nextRun]);
        Http::fake(function ($request) {
            $username = str_contains($request->url(), 'image_idol') ? 'image_idol' : 'video_idol';
            return Http::response(['business_discovery' => ['username' => $username, 'media' => ['data' => [[
                'id' => $username.'-media', 'media_type' => 'VIDEO',
                'permalink' => 'https://www.instagram.com/reel/'.$username.'/',
                'timestamp' => '2026-11-28T12:00:00+0000', 'caption' => 'Video caption',
            ]]]]], 200);
        });

        $this->withSession(['member_idx' => 10])->post(route('admin.instagram.collect'))->assertForbidden();
        $this->withSession(['member_idx' => 1])->post(route('admin.instagram.collect'))
            ->assertRedirect()->assertSessionHas('admin_success');
        $this->assertDatabaseCount('fan_posts', 1);
        $this->assertSame(1, (int) DB::table('fan_posts')->first()->idol_idx);
        $this->withSession(['member_idx' => 1])->post(route('admin.instagram.collect'))
            ->assertRedirect()->assertSessionHas('admin_success');
        $this->assertDatabaseCount('fan_posts', 2);
        $this->assertSame(2, (int) DB::table('fan_posts')->orderByDesc('idx')->first()->idol_idx);
        $this->assertSame($nextRun, DB::table('instagram_settings')->where('idx', 1)->value('next_run_at'));
    }

    public function test_manual_button_requires_saved_token_without_advancing_idol(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'ADMIN', 'nickname' => 'Admin',
            'is_dummy' => 0, 'member_level' => 10, 'status' => 'active']);
        DB::table('instagram_settings')->where('idx', 1)->update(['access_token_encrypted' => null, 'is_enabled' => 0]);
        $this->withSession(['member_idx' => 1])->post(route('admin.instagram.collect'))
            ->assertRedirect()->assertSessionHas('admin_error', 'Meta 액세스 토큰을 먼저 저장해 주세요.');
        $this->assertNull(DB::table('instagram_settings')->where('idx', 1)->value('last_idol_idx'));
        $this->assertDatabaseCount('fan_posts', 0);
    }

    public function test_scheduled_and_manual_collection_use_only_the_latest_post(): void
    {
        $this->database();
        Http::fake(function ($request) {
            $username = str_contains($request->url(), 'image_idol') ? 'image_idol' : 'video_idol';
            return Http::response(['business_discovery' => ['username' => $username, 'media' => ['data' => [
                ['id' => $username.'-latest', 'media_type' => 'VIDEO',
                    'permalink' => 'https://www.instagram.com/reel/'.$username.'_latest/',
                    'timestamp' => '2026-11-29T12:00:00+0000'],
                ['id' => $username.'-older', 'media_type' => 'VIDEO',
                    'permalink' => 'https://www.instagram.com/reel/'.$username.'_older/',
                    'timestamp' => '2026-11-28T12:00:00+0000'],
            ]]]], 200);
        });

        $this->assertSame(0, Artisan::call('fan-posts:collect-instagram'));
        $this->assertDatabaseCount('fan_posts', 1);
        $this->assertSame(0, Artisan::call('fan-posts:collect-instagram', ['--now' => true]));
        $this->assertDatabaseCount('fan_posts', 2);
        $this->assertSame(0, Artisan::call('fan-posts:collect-instagram', ['--now' => true]));
        $this->assertDatabaseCount('fan_posts', 2);
        $this->assertSame(0, DB::table('instagram_imports')->where('instagram_media_id', 'like', '%-older')->count());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'media.limit%281%29')
            || str_contains(urldecode($request->url()), 'media.limit(1)'));
    }

    public function test_reel_thumbnail_is_saved_without_becoming_a_representative_image(): void
    {
        $this->database();
        Storage::fake('public');
        $caption = 'This is a longer English sentence about music and the artists performing today. Fans enjoyed the performance together.';
        $this->app->instance(InstagramCollector::class, new class extends InstagramCollector {
            protected function downloadImage(string $url): array
            {
                return ['data' => 'thumbnail-bytes', 'extension' => 'jpg'];
            }
        });
        Http::fake(['graph.facebook.com/*' => Http::response(['business_discovery' => [
            'username' => 'image_idol', 'media' => ['data' => [[
                'id' => 'reel-1', 'media_type' => 'VIDEO',
                'thumbnail_url' => 'https://scontent.cdninstagram.com/reel-thumbnail.jpg',
                'permalink' => 'https://www.instagram.com/reel/Reel123/',
                'timestamp' => '2026-11-29T12:00:00+0000', 'caption' => $caption,
            ]]],
        ]], 200)]);

        $this->assertSame(0, Artisan::call('fan-posts:collect-instagram'));
        $post = DB::table('fan_posts')->first();
        $this->assertSame('text', $post->media_type);
        $this->assertSame($caption, $post->content);
        $this->assertSame('en', $post->language_code);
        $this->assertNotNull($post->image_path);
        Storage::disk('public')->assertExists(substr($post->image_path, 8));
        DB::table('fan_post_likes')->insert(['fan_post_idx' => $post->idx, 'member_idx' => 10, 'created_at' => now()]);
        $this->assertSame([], app(PublicRanking::class)->popularImages(1));
    }
}
