<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteIconsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, nickname TEXT, profile_image_path TEXT, country_code TEXT, heart_balance INTEGER DEFAULT 0, member_level INTEGER, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT 'active', deleted_at TEXT)");
        DB::statement('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, updated_by_member_idx INTEGER, updated_at TEXT)');
        DB::statement('CREATE TABLE admin_activity_logs (actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)');
        DB::table('members')->insert(['idx' => 1, 'nickname' => 'Admin', 'member_level' => 10]);
    }

    public function test_site_icons_render_on_public_pages_and_can_be_replaced_or_removed(): void
    {
        $settings = route('admin.settings.edit', 'seo');
        $save = route('admin.settings.update', 'seo');
        $this->withSession(['member_idx' => 1])->put($save, [
            'favicon' => new UploadedFile(base_path('public/favicon.ico'), 'favicon.ico', null, null, true),
            'apple_touch_icon' => UploadedFile::fake()->image('apple.png', 180, 180),
            'pwa_icon_192' => UploadedFile::fake()->image('android.png', 192, 192),
            'pwa_icon_512' => UploadedFile::fake()->image('android-large.png', 512, 512),
            'pwa_maskable_icon' => UploadedFile::fake()->image('mask.png', 512, 512),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $paths = DB::table('site_settings')->pluck('setting_value', 'setting_key');
        foreach ($paths as $path) {
            $this->assertStringStartsWith('storage/site-settings/', $path);
            Storage::disk('public')->assertExists(substr($path, strlen('storage/')));
        }
        $this->assertCount(5, $paths);
        $this->get($settings)->assertOk()->assertSee('마스커블 아이콘 (선택)')
            ->assertSee('name="remove_apple_touch_icon"', false);
        $this->withSession(['member_idx' => null])->get(route('password.forgot'))->assertOk()
            ->assertSee('rel="icon" href="'.asset($paths['favicon_path']).'"', false)
            ->assertSee('rel="apple-touch-icon" sizes="180x180" href="'.asset($paths['apple_touch_icon_path']).'"', false)
            ->assertSee('rel="manifest" href="/site.webmanifest"', false);

        $this->app->instance('env', 'production');
        $this->get('/site.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonCount(3, 'icons')->assertJsonPath('icons.0.sizes', '192x192')
            ->assertJsonPath('icons.1.purpose', 'any')->assertJsonPath('icons.2.purpose', 'maskable')
            ->assertJsonPath('icons.2.src', secure_asset($paths['pwa_maskable_icon_path']));
        $this->app->instance('env', 'testing');

        $this->withSession(['member_idx' => 1])->put($save, [
            'favicon' => UploadedFile::fake()->image('favicon.png', 48, 48),
            'remove_apple_touch_icon' => '1',
            'remove_pwa_maskable_icon' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotSame($paths['favicon_path'], DB::table('site_settings')->where('setting_key', 'favicon_path')->value('setting_value'));
        $this->withSession(['member_idx' => null])->get(route('password.forgot'))->assertOk()->assertDontSee('rel="apple-touch-icon"', false);
        $this->get('/site.webmanifest')->assertOk()->assertJsonCount(2, 'icons');
    }

    public function test_invalid_icon_uploads_leave_registered_icons_intact(): void
    {
        DB::table('site_settings')->insert(['setting_key' => 'favicon_path', 'setting_value' => 'storage/site-settings/existing.ico']);
        $this->withSession(['member_idx' => 1])->put(route('admin.settings.update', 'seo'), [
            'favicon' => UploadedFile::fake()->image('wide.png', 48, 24),
            'apple_touch_icon' => UploadedFile::fake()->image('wrong.jpg', 180, 180),
            'pwa_icon_192' => UploadedFile::fake()->image('wrong-size.png', 180, 180),
            'pwa_icon_512' => UploadedFile::fake()->image('large.png', 512, 512)->size(2049),
        ])->assertSessionHasErrors(['favicon', 'apple_touch_icon', 'pwa_icon_192', 'pwa_icon_512']);
        $this->assertDatabaseHas('site_settings', ['setting_key' => 'favicon_path', 'setting_value' => 'storage/site-settings/existing.ico']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
