<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FanGardenPreviewTest extends TestCase
{
    public function test_fan_garden_is_directly_accessible_to_guests_but_not_listed_in_the_sitemap(): void
    {
        $this->database();
        $this->get(route('fan-garden.index'))->assertOk()
            ->assertSee('content="noindex, follow"', false)
            ->assertSee('data-sign-in-return-url="'.route('fan-garden.index').'"', false)
            ->assertDontSee('data-garden-edit-actions', false)
            ->assertDontSee('class="ranking-voter-heart-count"', false)
            ->assertSee('images/fan-garden/garden_grass_tile.webp', false)
            ->assertDontSee('SampleFan')->assertDontSee('HappyFan');
        $this->assertStringNotContainsString('/fan-garden', $this->get('/sitemap.xml')->assertOk()->streamedContent());
    }

    public function test_another_member_code_cannot_expose_a_garden_balance(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Other Owner', 'heart_balance' => 63482913],
            ['idx' => 2, 'member_code' => 'memberCode02', 'nickname' => 'Viewer', 'heart_balance' => -1234],
        ]);
        $url = route('fan-garden.index', ['member_code' => 'memberCode01']);

        $this->get($url)->assertOk()->assertDontSee('class="ranking-voter-heart-count"', false)
            ->assertDontSee('63,482,913')->assertDontSee('63482913');
        $this->withSession(['member_idx' => 2, 'acting_dummy_member_idx' => 1])->get($url)->assertOk()
            ->assertViewHas('ownerHeartBalance', -1234)->assertSee('-1,234')
            ->assertDontSee('63,482,913')->assertDontSee('63482913');
    }

    public function test_administrator_in_dummy_mode_keeps_the_actual_accounts_garden_balance(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'adminCode01', 'nickname' => 'Garden Admin', 'heart_balance' => 9348, 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 2, 'member_code' => 'dummyCode01', 'nickname' => 'Garden Dummy', 'heart_balance' => 2876, 'member_level' => 1, 'is_dummy' => 1],
        ]);
        $this->withSession([
            'member_idx' => 1, 'acting_dummy_member_idx' => 2,
            'acting_dummy_member_enabled' => true, 'acting_dummy_member_actor_idx' => 1,
        ])->get(route('fan-garden.index'))->assertOk()
            ->assertViewHas('ownerHeartBalance', 9348)
            ->assertSee('data-fan-garden-member="adminCode01"', false);
    }

    public function test_fan_garden_renders_in_every_public_locale(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Garden Member']);
        foreach (array_keys(config('locales.public')) as $locale) {
            $this->withSession(['locale' => $locale])->get(route('fan-garden.index'))->assertOk()
                ->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee(__('fan_garden.sign_in_note', [], $locale))
                ->assertSee(__('fan_garden.under_development', [], $locale));
        }
        foreach (array_keys(config('locales.public')) as $locale) {
            $this->withSession(['locale' => $locale, 'member_idx' => 1])->get(route('fan-garden.index'))->assertOk()
                ->assertSee('data-garden-edit-actions', false)
                ->assertSee(__('fan_garden.edit_save', [], $locale))
                ->assertSee(__('fan_garden.edit_cancel', [], $locale))
                ->assertSee(__('fan_garden.edit_flip', [], $locale))
                ->assertSee(__('fan_garden.edit_front', [], $locale))
                ->assertSee(__('fan_garden.edit_back', [], $locale));
        }
    }

    public function test_fan_garden_uses_the_authenticated_members_public_profile_and_balance(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Garden Member',
            'country_code' => 'KR', 'heart_balance' => 4312,
        ]);
        foreach (range(1, 7) as $idx) {
            DB::table('idols')->insert([
                'idx' => $idx, 'slug' => 'garden-'.$idx, 'type' => $idx === 2 ? 'group' : 'individual',
                'name' => 'Garden Idol '.$idx, 'english_name' => 'Garden Idol '.$idx, 'status' => $idx === 7 ? 'inactive' : 'active',
            ]);
            DB::table('idol_votes')->insert(['idol_idx' => $idx, 'member_idx' => 1, 'heart_amount' => $idx === 7 ? 999 : 100 - $idx * 10]);
        }
        DB::table('idol_votes')->insert([
            ['idol_idx' => 2, 'member_idx' => 1, 'heart_amount' => 50],
            ['idol_idx' => 6, 'member_idx' => 2, 'heart_amount' => 2000],
        ]);
        Storage::fake('public')->put('idol-profile.jpg', 'profile image fixture');
        Storage::disk('public')->put('first-representative.jpg', 'representative image fixture');
        DB::table('idols')->where('idx', 1)->update(['image_path' => 'storage/idol-profile.jpg']);
        DB::table('fan_posts')->insert(['idx' => 1, 'idol_idx' => 2, 'member_idx' => 1,
            'status' => 'published', 'media_type' => 'image', 'image_path' => 'storage/first-representative.jpg', 'created_at' => now()]);
        $this->withSession(['member_idx' => 1])->get(route('fan-garden.index'))->assertOk()
            ->assertSee('Garden Member')->assertSee('4,312')
            ->assertSee(route('member.fan-posts', ['member_code' => 'memberCode01']))
            ->assertSee('class="member-post-avatar"', false)
            ->assertSee('class="fan-garden-edit-button"', false)
            ->assertSeeInOrder(['Garden Idol 2', 'Garden Idol 1', 'Garden Idol 3', 'Garden Idol 4', 'Garden Idol 5'])
            ->assertSee('/group/garden-2')
            ->assertSee(\App\Support\FanPostThumbnail::url('storage/first-representative.jpg'))
            ->assertSee(asset('storage/idol-profile.jpg'))
            ->assertSee('aria-valuemax="100" aria-valuenow="100"', false)
            ->assertSee('aria-valuemax="100" aria-valuenow="90"', false)
            ->assertSee('data-garden-ripe="true"', false)
            ->assertSee('data-garden-ripe="false"', false)
            ->assertSee('images/fan-garden/seeds.png', false)
            ->assertDontSee('Garden Idol 6')->assertDontSee('Garden Idol 7')
            ->assertDontSee('data-sign-in-return-url="'.route('fan-garden.index').'"', false);
    }

    private function database(): void
    {
        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, email TEXT, nickname TEXT, country_code TEXT, profile_image_path TEXT, heart_balance INTEGER DEFAULT 0, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT 'active', deleted_at TEXT)");
        DB::statement('CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT, type TEXT, status TEXT, name TEXT, english_name TEXT, image_path TEXT)');
        DB::statement('CREATE TABLE idol_votes (idol_idx INTEGER, member_idx INTEGER, heart_amount INTEGER)');
        DB::statement('CREATE TABLE idol_localizations (idol_idx INTEGER, language_code TEXT, localized_name TEXT, description TEXT, agency TEXT, position TEXT, genre TEXT, leader TEXT)');
        DB::statement('CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY, fan_post_code TEXT, idol_idx INTEGER, member_idx INTEGER, status TEXT, deleted_at TEXT, media_type TEXT, image_path TEXT, youtube_video_id TEXT, created_at TEXT, published_at TEXT)');
        DB::statement('CREATE TABLE fan_post_likes (fan_post_idx INTEGER, member_idx INTEGER, created_at TEXT)');
    }
}
