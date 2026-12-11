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

    public function test_localized_seo_settings_save_only_selected_language_and_clear_to_defaults(): void
    {
        DB::table('site_settings')->insert(['setting_key' => 'site_title', 'setting_value' => 'Existing global title']);
        \App\Support\SiteSettings::forget();

        $page = $this->withSession(['member_idx' => 1])->get(route('admin.settings.edit', ['section' => 'seo', 'locale' => 'en']))->assertOk();
        foreach (array_keys(config('locales.public')) as $locale) {
            $page->assertSee(route('admin.settings.edit', ['section' => 'seo', 'locale' => $locale]), false);
        }
        $page->assertSee('placeholder="IdolRanking | Idol rankings and fan community"', false);

        $save = route('admin.settings.update', 'seo');
        $this->withSession(['member_idx' => 1])->put($save, [
            'seo_locale' => 'en',
            'site_title' => 'Must not replace global title',
            'remove_favicon' => '1',
            'localized_site_title' => 'English site title',
            'localized_site_description' => 'English site description',
            'localized_site_keywords' => 'idol, ranking',
            'localized_social_title' => 'English sharing title',
            'localized_social_description' => 'English sharing description',
        ])->assertRedirect()->assertSessionHasNoErrors();

        foreach (\App\Support\SiteSettings::LOCALIZED_SEO_FIELDS as $field) {
            $this->assertDatabaseHas('site_settings', [
                'setting_key' => \App\Support\SiteSettings::localizedSeoKey('en', $field),
            ]);
            $this->assertDatabaseMissing('site_settings', [
                'setting_key' => \App\Support\SiteSettings::localizedSeoKey('ko', $field),
            ]);
        }
        $this->assertDatabaseHas('site_settings', ['setting_key' => 'site_title', 'setting_value' => 'Existing global title']);

        $this->withSession(['member_idx' => 1])->put($save, [
            'seo_locale' => 'en', 'localized_site_title' => '', 'localized_site_description' => '',
            'localized_site_keywords' => '',
            'localized_social_title' => '', 'localized_social_description' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('site_settings', ['setting_key' => \App\Support\SiteSettings::localizedSeoKey('en', 'site_title')]);
        $this->assertDatabaseHas('site_settings', ['setting_key' => 'site_title', 'setting_value' => 'Existing global title']);
    }

    public function test_localized_keywords_accept_3000_characters_and_load_without_truncation(): void
    {
        $keywords = str_repeat('idol, ', 499).'idols!';
        $key = \App\Support\SiteSettings::localizedSeoKey('en', 'site_keywords');
        $save = route('admin.settings.update', 'seo');

        $this->withSession(['member_idx' => 1])->put($save, [
            'seo_locale' => 'en',
            'localized_site_keywords' => $keywords,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($keywords, DB::table('site_settings')->where('setting_key', $key)->value('setting_value'));
        $this->get(route('admin.settings.edit', ['section' => 'seo', 'locale' => 'en']))->assertOk()
            ->assertSee('<textarea name="localized_site_keywords" maxlength="3000" rows="5" style="resize: vertical;">'.$keywords.'</textarea>', false);

        $this->put($save, [
            'seo_locale' => 'en',
            'localized_site_keywords' => $keywords.'x',
        ])->assertSessionHasErrors('localized_site_keywords');
        $this->assertSame($keywords, DB::table('site_settings')->where('setting_key', $key)->value('setting_value'));
    }

    public function test_settings_default_to_images_and_seo_contains_only_localized_text(): void
    {
        DB::table('site_settings')->insert([
            ['setting_key' => 'site_title', 'setting_value' => 'Existing global title'],
            ['setting_key' => 'site_description', 'setting_value' => 'Existing global description'],
        ]);
        \App\Support\SiteSettings::forget();

        $this->withSession(['member_idx' => 1])->get(route('admin.settings.edit'))->assertOk()
            ->assertSeeInOrder(['이미지 설정', 'SEO 설정', '기능 관리'])
            ->assertSee('aria-current="page"', false)
            ->assertSee('name="social_image"', false)
            ->assertDontSee('name="localized_site_title"', false)
            ->assertDontSee('기본 설정');
        $this->get(route('admin.settings.edit', 'seo'))->assertOk()
            ->assertSee('name="localized_site_title"', false)
            ->assertDontSee('name="social_image"', false)
            ->assertDontSee('data-site-icon', false);
        $this->get('/admin/settings/general')->assertNotFound();
        $this->put('/admin/settings/general', ['site_title' => 'Changed'])->assertNotFound();
        $this->assertDatabaseHas('site_settings', ['setting_key' => 'site_title', 'setting_value' => 'Existing global title']);
        $this->assertDatabaseHas('site_settings', ['setting_key' => 'site_description', 'setting_value' => 'Existing global description']);
    }

    public function test_site_and_social_descriptions_use_independent_global_values(): void
    {
        DB::table('site_settings')->insert([
            ['setting_key' => 'site_description', 'setting_value' => 'Site description'],
            ['setting_key' => 'social_description', 'setting_value' => 'Sharing description'],
        ]);
        \App\Support\SiteSettings::forget();

        $this->get(route('password.forgot'))->assertOk()
            ->assertSee('<meta name="description" content="Site description">', false)
            ->assertSee('<meta property="og:description" content="Sharing description">', false)
            ->assertSee('<meta name="twitter:description" content="Sharing description">', false);
    }

    public function test_site_icons_render_on_public_pages_and_can_be_replaced_or_removed(): void
    {
        $settings = route('admin.settings.edit', 'images');
        $save = route('admin.settings.update', 'images');
        $this->withSession(['member_idx' => 1])->put($save, [
            'seo_locale' => 'en',
            'localized_site_title' => 'Must not replace English title',
            'site_title' => 'Must not replace global title',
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
        $this->assertDatabaseMissing('site_settings', ['setting_key' => \App\Support\SiteSettings::localizedSeoKey('en', 'site_title')]);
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
        $this->withSession(['member_idx' => 1])->put(route('admin.settings.update', 'images'), [
            'favicon' => UploadedFile::fake()->image('wide.png', 48, 24),
            'apple_touch_icon' => UploadedFile::fake()->image('wrong.jpg', 180, 180),
            'pwa_icon_192' => UploadedFile::fake()->image('wrong-size.png', 180, 180),
            'pwa_icon_512' => UploadedFile::fake()->image('large.png', 512, 512)->size(2049),
        ])->assertSessionHasErrors(['favicon', 'apple_touch_icon', 'pwa_icon_192', 'pwa_icon_512']);
        $this->assertDatabaseHas('site_settings', ['setting_key' => 'favicon_path', 'setting_value' => 'storage/site-settings/existing.ico']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
