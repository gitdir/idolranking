<?php

namespace Tests\Feature;

use App\Support\PublicRanking;
use App\Support\YoutubeCollector;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class YoutubeCollectionTest extends TestCase
{
    private function database(): void
    {
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) $this->markTestSkipped('pdo_sqlite is required.');
        DB::statement('CREATE TABLE youtube_settings (idx INTEGER PRIMARY KEY, api_key_encrypted TEXT, is_enabled INTEGER, interval_minutes INTEGER, next_run_at TEXT, last_idol_idx INTEGER, last_success_at TEXT, last_error TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE youtube_channels (idol_idx INTEGER PRIMARY KEY, source_url TEXT, channel_id TEXT, uploads_playlist_id TEXT, resolved_at TEXT)');
        DB::statement('CREATE TABLE youtube_imports (idx INTEGER PRIMARY KEY AUTOINCREMENT, video_id TEXT UNIQUE, idol_idx INTEGER, fan_post_idx INTEGER, channel_id TEXT, source_published_at TEXT, thumbnail_url TEXT, thumbnail_metadata TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE youtube_collection_histories (idx INTEGER PRIMARY KEY AUTOINCREMENT, idol_idx INTEGER, status TEXT, message TEXT, video_id TEXT, fan_post_idx INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT (\'test-\' || lower(hex(randomblob(8)))), name TEXT, sns TEXT, sns_links TEXT, sns_account_metadata TEXT, status TEXT)');
        DB::statement('CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, email TEXT, nickname TEXT, country_code TEXT, profile_image_path TEXT, heart_balance INTEGER DEFAULT 0, is_dummy INTEGER, member_level INTEGER, favorite_idol_1_idx INTEGER, favorite_idol_2_idx INTEGER, favorite_idol_3_idx INTEGER, status TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY AUTOINCREMENT, fan_post_code TEXT COLLATE BINARY NOT NULL UNIQUE DEFAULT (\'Fp\' || hex(randomblob(5))), idol_idx INTEGER, member_idx INTEGER, actor_member_idx INTEGER, media_type TEXT, language_code TEXT, language_is_auto INTEGER DEFAULT 0, title TEXT, content TEXT, image_path TEXT, is_cover_excluded INTEGER NOT NULL DEFAULT 0, youtube_video_id TEXT, status TEXT, published_at TEXT, view_count INTEGER, deleted_at TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE fan_post_likes (fan_post_idx INTEGER, member_idx INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)');
        DB::statement('CREATE TABLE admin_activity_logs (idx INTEGER PRIMARY KEY AUTOINCREMENT, actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)');
        DB::table('youtube_settings')->insert(['idx' => 1, 'api_key_encrypted' => Crypt::encryptString('fake-key'), 'is_enabled' => 1, 'interval_minutes' => 5, 'next_run_at' => null, 'updated_at' => now()]);
        DB::table('idols')->insert([
            ['idx' => 1, 'name' => 'First', 'sns_links' => '["https://www.youtube.com/@FirstChannel"]', 'status' => 'active'],
            ['idx' => 2, 'name' => 'Second', 'sns_links' => '["https://www.youtube.com/channel/UCaaaaaaaaaaaaaaaaaaaaaa"]', 'status' => 'active'],
        ]);
        DB::table('members')->insert([
            ['idx' => 10, 'is_dummy' => 1, 'member_level' => 1, 'favorite_idol_1_idx' => null, 'status' => 'active'],
            ['idx' => 11, 'is_dummy' => 1, 'member_level' => 1, 'favorite_idol_1_idx' => 1, 'status' => 'active'],
        ]);
    }

    public function test_channel_urls_and_round_robin_import_without_duplicate_or_hearts(): void
    {
        $this->database();
        DB::table('members')->where('idx', 11)->update(['country_code' => 'TH']);
        $this->assertSame('https://www.youtube.com/@FirstChannel', YoutubeCollector::channelUrl('["https://www.youtube.com/@FirstChannel"]'));
        $this->assertSame('https://www.youtube.com/@FirstChannel/videos', YoutubeCollector::channelUrl('["https://www.youtube.com/@FirstChannel/videos"]'));
        $this->assertSame('https://www.youtube.com/user/Legacy', YoutubeCollector::channelUrl('["https://www.youtube.com/user/Legacy"]'));
        $this->assertNull(YoutubeCollector::channelUrl('["https://youtube.com.evil.test/@FirstChannel"]'));
        $calls = [];
        $currentChannel = 'UCbbbbbbbbbbbbbbbbbbbbbb';
        Http::fake(function ($request) use (&$calls, &$currentChannel) {
            $calls[] = $request->url();
            $resource = parse_url($request->url(), PHP_URL_PATH);
            $query = []; parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if ($resource === '/youtube/v3/channels') {
                $currentChannel = $query['id'] ?? 'UCbbbbbbbbbbbbbbbbbbbbbb';
                return Http::response(['items' => [[
                    'id' => $currentChannel,
                    'contentDetails' => ['relatedPlaylists' => ['uploads' => 'UU'.substr($currentChannel, 2)]],
                ]]]);
            }
            return match ($resource) {
                '/youtube/v3/playlistItems' => Http::response(['items' => [[
                    'contentDetails' => ['videoId' => 'abcdefghijk'], 'status' => ['privacyStatus' => 'public'],
                ], [
                    'contentDetails' => ['videoId' => 'lmnopqrstuv'], 'status' => ['privacyStatus' => 'public'],
                ]]]),
                '/youtube/v3/videos' => Http::response(['items' => array_map(fn ($id) => [
                    'id' => $id, 'snippet' => ['channelId' => $currentChannel,
                        'title' => $id === 'abcdefghijk' ? 'Official video' : '', 'description' => '',
                        'publishedAt' => '2026-11-28T09:00:00Z', 'thumbnails' => ['high' => ['url' => 'https://i.ytimg.com/test.jpg', 'width' => 480, 'height' => 360]]],
                    'status' => ['privacyStatus' => 'public', 'embeddable' => true, 'uploadStatus' => 'processed'],
                ], explode(',', $query['id']))]),
                default => Http::response([], 404),
            };
        });
        $this->assertSame(0, Artisan::call('fan-posts:collect-youtube'));
        $first = DB::table('fan_posts')->first();
        $this->assertSame('youtube', $first->media_type);
        $this->assertSame('Official video', $first->title);
        $this->assertSame('Official video', $first->content);
        $this->assertSame('abcdefghijk', $first->youtube_video_id);
        $this->assertSame(11, (int) $first->member_idx);
        $this->assertSame('th', $first->language_code);
        $this->assertDatabaseCount('youtube_imports', 1);
        $this->assertDatabaseCount('youtube_collection_histories', 1);
        DB::table('fan_post_likes')->insert(['fan_post_idx' => $first->idx, 'member_idx' => 10, 'created_at' => now('UTC')]);
        $this->assertSame([], app(PublicRanking::class)->popularImages(1));
        $this->assertFalse(collect($calls)->contains(fn ($url) => str_contains($url, '/search')));
        $this->assertSame(0, Artisan::call('fan-posts:collect-youtube')); // Interval not due.
        $this->assertDatabaseCount('fan_posts', 1);

        DB::table('youtube_settings')->where('idx', 1)->update(['is_enabled' => 0]);
        $this->assertSame(0, Artisan::call('fan-posts:collect-youtube', ['--now' => true]));
        $this->assertSame(2, (int) DB::table('youtube_settings')->where('idx', 1)->value('last_idol_idx'));
        $this->assertSame(0, Artisan::call('fan-posts:collect-youtube', ['--now' => true]));
        $this->assertDatabaseCount('fan_posts', 2);
        $this->assertSame('lmnopqrstuv', DB::table('fan_posts')->orderByDesc('idx')->value('youtube_video_id'));
        $this->assertSame('Second Fan Post', DB::table('fan_posts')->orderByDesc('idx')->value('title'));
        $this->assertSame('Second Fan Post', DB::table('fan_posts')->orderByDesc('idx')->value('content'));
        $this->assertDatabaseCount('youtube_imports', 2);
    }

    public function test_social_backfill_only_updates_missing_or_invalid_import_codes_without_http(): void
    {
        $this->database();
        Http::fake();
        DB::statement('CREATE TABLE instagram_imports (fan_post_idx INTEGER)');
        DB::statement('CREATE TABLE scrape_imports (fan_post_idx INTEGER)');
        foreach ([1 => null, 2 => 'zz', 3 => 'ko', 4 => null, 5 => null, 6 => ''] as $idx => $language) {
            DB::table('fan_posts')->insert([
                'idx' => $idx, 'content' => 'Original text', 'language_code' => $language,
                'media_type' => 'youtube', 'language_is_auto' => 1,
            ]);
        }
        DB::table('youtube_imports')->insert(['fan_post_idx' => 1]);
        DB::table('instagram_imports')->insert([['fan_post_idx' => 2], ['fan_post_idx' => 3], ['fan_post_idx' => 6]]);
        DB::table('scrape_imports')->insert(['fan_post_idx' => 4]);

        $this->artisan('fan-posts:backfill-import-languages', ['--social-only' => true])
            ->expectsOutput('YouTube/Instagram posts backfilled: 3.')->assertSuccessful();
        $this->assertSame(['en', 'en', 'ko', null, null, 'en'], DB::table('fan_posts')->orderBy('idx')->pluck('language_code')->all());
        $this->assertSame(['Original text'], DB::table('fan_posts')->distinct()->pluck('content')->all());
        $this->artisan('fan-posts:backfill-import-languages', ['--social-only' => true])
            ->expectsOutput('YouTube/Instagram posts backfilled: 0.')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_admin_key_is_encrypted_and_manual_posts_are_not_imported(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'ADMIN', 'nickname' => 'Admin', 'is_dummy' => 0, 'member_level' => 10, 'status' => 'active']);
        $this->withSession(['member_idx' => 1])->get(route('admin.youtube.index'))->assertOk()->assertDontSee('fake-key');
        $this->withSession(['member_idx' => 10])->get(route('admin.youtube.index'))->assertForbidden();
        $this->withSession(['member_idx' => 1])->put(route('admin.youtube.update'), [
            'api_key' => 'replacement-key', 'interval_minutes' => 7, 'is_enabled' => 0,
        ])->assertRedirect();
        $settings = DB::table('youtube_settings')->where('idx', 1)->first();
        $this->assertSame('replacement-key', Crypt::decryptString($settings->api_key_encrypted));
        $this->assertSame(7, (int) $settings->interval_minutes);
        $this->assertSame(0, (int) $settings->is_enabled);
    }

    public function test_existing_manual_video_and_unplayable_video_are_skipped(): void
    {
        $this->database();
        DB::table('fan_posts')->insert([
            'idol_idx' => 1, 'member_idx' => 10, 'actor_member_idx' => 10,
            'media_type' => 'youtube', 'youtube_video_id' => 'abcdefghijk',
            'title' => 'Manual post', 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake(function ($request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/youtube/v3/channels') return Http::response(['items' => [[
                'id' => 'UCbbbbbbbbbbbbbbbbbbbbbb',
                'contentDetails' => ['relatedPlaylists' => ['uploads' => 'UUbbbbbbbbbbbbbbbbbbbbbb']],
            ]]]);
            if ($path === '/youtube/v3/playlistItems') return Http::response(['items' => [
                ['contentDetails' => ['videoId' => 'abcdefghijk'], 'status' => ['privacyStatus' => 'public']],
                ['contentDetails' => ['videoId' => 'lmnopqrstuv'], 'status' => ['privacyStatus' => 'public']],
            ]]);
            return Http::response(['items' => [
                ['id' => 'abcdefghijk', 'snippet' => ['channelId' => 'UCbbbbbbbbbbbbbbbbbbbbbb'],
                    'status' => ['privacyStatus' => 'public', 'embeddable' => true, 'uploadStatus' => 'processed']],
                ['id' => 'lmnopqrstuv', 'snippet' => ['channelId' => 'UCbbbbbbbbbbbbbbbbbbbbbb'],
                    'status' => ['privacyStatus' => 'public', 'embeddable' => false, 'uploadStatus' => 'processed']],
            ]]);
        });
        $this->assertSame(0, Artisan::call('fan-posts:collect-youtube', ['--now' => true]));
        $this->assertDatabaseCount('fan_posts', 1);
        $this->assertDatabaseCount('youtube_imports', 0);
        $this->assertSame('skipped', DB::table('youtube_collection_histories')->value('status'));
    }

    public function test_quota_error_is_recorded_without_exposing_the_key(): void
    {
        $this->database();
        DB::table('idols')->where('idx', 1)->update([
            'sns_links' => '["https://www.youtube.com/@JapanChannel","https://www.youtube.com/@FirstChannel"]',
            'sns_account_metadata' => '{"youtube:@japanchannel":{"country_code":"JP","description":"공식"}}',
        ]);
        Http::fake(['www.googleapis.com/*' => Http::response([
            'error' => ['errors' => [['reason' => 'quotaExceeded']]],
        ], 403)]);
        $this->assertSame(1, Artisan::call('fan-posts:collect-youtube', ['--now' => true]));
        $history = DB::table('youtube_collection_histories')->first();
        $this->assertSame('failed', $history->status);
        $this->assertStringContainsString('할당량', $history->message);
        $this->assertStringNotContainsString('fake-key', $history->message);
        $this->assertDatabaseCount('fan_posts', 0);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => ($request['forHandle'] ?? null) === '@FirstChannel' || ($request['forHandle'] ?? null) === 'FirstChannel');
    }
}
