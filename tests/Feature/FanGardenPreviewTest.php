<?php

namespace Tests\Feature;

use App\Support\FanGarden;
use App\Support\SiteSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FanGardenPreviewTest extends TestCase
{
    public function test_withdrawn_garden_is_not_public_and_its_soft_deleted_inventory_is_unavailable(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'withdrawnG01', 'nickname' => null,
            'member_level' => 0, 'status' => 'inactive', 'deleted_at' => now()]);
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        $itemIdx = DB::table('fan_garden_items')->value('idx');
        DB::table('fan_garden_inventory')->insert(['idx' => 1, 'member_idx' => 1, 'item_idx' => $itemIdx,
            'acquisition_type' => 'purchase', 'acquired_at' => now(), 'deleted_at' => now()]);

        $this->get(route('fan-garden.show', ['member_code' => 'withdrawnG01']))->assertNotFound();
        $this->assertFalse(FanGarden::accessibleMembers()->where('members.idx', 1)->exists());
        $this->assertFalse(FanGarden::availableInventory(DB::table('fan_garden_inventory as inv')->where('inv.member_idx', 1), now('UTC'))->exists());
    }
    public function test_welcome_sign_failed_capacity_grant_leaves_placement_retryable(): void
    {
        $this->database();
        DB::table('site_settings')->insert(['setting_key' => 'fan_garden_max_inventory_items', 'setting_value' => '1']);
        SiteSettings::forget();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'welcomeRetry1', 'member_level' => 1]);
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        $sign = DB::table('fan_garden_items')->insertGetId([
            'item_code' => 'welcome-'.str_repeat('r', 32), 'product_name' => 'Welcome sign',
            'category_code' => 'accessories', 'item_type' => 'placeable',
            'image_path' => 'images/fan-garden/seeds.webp', 'display_width' => 60,
            'display_height' => 40, 'is_active' => 1, 'welcome_enabled' => 1,
            'welcome_auto_place' => 1, 'is_on_sale' => 0, 'heart_price' => 0,
        ]);
        $other = DB::table('fan_garden_inventory')->insertGetId([
            'member_idx' => 1, 'item_idx' => DB::table('fan_garden_items')->where('item_code', 'system-pot')->value('idx'),
            'acquisition_type' => 'purchase', 'acquired_at' => now('UTC'),
        ]);
        $this->artisan('fan-gardens:backfill-welcome')->assertSuccessful();
        $this->assertDatabaseCount('fan_garden_welcome_auto_placements', 0);
        $this->assertDatabaseMissing('fan_garden_inventory', ['member_idx' => 1, 'item_idx' => $sign]);
        DB::table('fan_garden_inventory')->where('idx', $other)->update(['deleted_at' => now('UTC')]);
        $this->artisan('fan-gardens:backfill-welcome')->assertSuccessful();
        $this->assertDatabaseCount('fan_garden_welcome_auto_placements', 1);
        $this->assertSame(1, DB::table('fan_garden_placements')->count());
    }

    public function test_welcome_sign_auto_placement_is_one_time_and_reuses_untouched_inventory(): void
    {
        $this->database();
        foreach (range(1, 5) as $id) {
            DB::table('members')->insert(['idx' => $id, 'member_code' => 'welcomeSign'.$id, 'member_level' => 1]);
        }
        $sign = DB::table('fan_garden_items')->insertGetId([
            'item_code' => 'welcome-'.str_repeat('s', 32), 'product_name' => 'Welcome sign',
            'category_code' => 'accessories', 'item_type' => 'placeable',
            'image_path' => 'images/fan-garden/seeds.webp', 'display_width' => 60,
            'display_height' => 40, 'is_active' => 1, 'welcome_enabled' => 1,
            'welcome_auto_place' => 1, 'is_on_sale' => 0, 'heart_price' => 0,
        ]);

        FanGarden::createDefault(1);
        $this->assertDatabaseCount('fan_garden_welcome_auto_placements', 1);
        $this->assertSame(1, DB::table('fan_garden_placements')->count());
        FanGarden::createDefault(1);
        $this->assertSame(1, DB::table('fan_garden_inventory')->where('member_idx', 1)->count());

        DB::table('fan_gardens')->insert(['idx' => 2, 'member_idx' => 2]);
        $owned = DB::table('fan_garden_inventory')->insertGetId([
            'member_idx' => 2, 'item_idx' => $sign, 'acquisition_type' => 'grant',
            'acquired_at' => now('UTC'),
        ]);
        $this->artisan('fan-gardens:backfill-welcome')->assertSuccessful();
        $this->assertDatabaseHas('fan_garden_placements', ['garden_idx' => 2, 'inventory_idx' => $owned]);
        $this->assertSame(1, DB::table('fan_garden_inventory')->where('member_idx', 2)->count());
        DB::table('fan_garden_placements')->where('garden_idx', 2)->delete();
        app(FanGarden::class)->read(2, true);
        $this->artisan('fan-gardens:backfill-welcome')->assertSuccessful();
        $this->assertSame(0, DB::table('fan_garden_placements')->where('garden_idx', 2)->count());

        DB::table('fan_gardens')->insert(['idx' => 3, 'member_idx' => 3, 'revision' => 2]);
        DB::table('fan_gardens')->insert(['idx' => 4, 'member_idx' => 4, 'title' => 'Previously customized']);
        $this->artisan('fan-gardens:backfill-welcome')->assertSuccessful();
        $this->assertSame(0, DB::table('fan_garden_placements')->whereIn('garden_idx', [3, 4])->count());
        $this->assertSame(1, DB::table('fan_garden_placements')->where('garden_idx', 1)->count());

        DB::table('fan_gardens')->insert(['idx' => 5, 'member_idx' => 5]);
        DB::table('fan_garden_inventory')->insert([
            'member_idx' => 5, 'item_idx' => $sign, 'acquisition_type' => 'grant',
            'acquired_at' => now('UTC'), 'deleted_at' => now('UTC'),
        ]);
        $this->artisan('fan-gardens:backfill-welcome')->assertSuccessful();
        $this->assertSame(0, DB::table('fan_garden_placements')->where('garden_idx', 5)->count());
        $this->assertSame(1, DB::table('fan_garden_inventory')->where('member_idx', 5)->count());
    }

    public function test_inventory_title_counts_all_owned_instances_including_placed_skin_and_non_card_items(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('site_settings')->insert(['setting_key' => 'fan_garden_max_inventory_items', 'setting_value' => '4']);
        SiteSettings::forget();
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1, 'background_inventory_idx' => 13]);
        DB::table('fan_garden_placements')->insert([
            'garden_idx' => 1, 'inventory_idx' => 10, 'position_x' => 450, 'position_y' => 220, 'z_index' => 0,
        ]);
        DB::table('fan_garden_inventory')->insert([
            'idx' => 14, 'member_idx' => 1,
            'item_idx' => DB::table('fan_garden_items')->where('item_code', 'system-seed')->value('idx'),
            'acquisition_type' => 'grant', 'acquired_at' => now('UTC'),
        ]);

        $this->withSession(['member_idx' => 1, 'locale' => 'ko'])
            ->get(route('fan-garden.show', ['member_code' => 'memberCode01']))->assertOk()
            ->assertSee('data-garden-inventory-capacity data-limit="4" data-full="true">(4/4)</small>', false)
            ->assertViewHas('gardenState', fn ($state) => $state['inventory_count'] === 4 && count($state['inventory']) === 3);
    }

    public function test_new_garden_grants_only_available_welcome_slots_and_leaves_the_rest_pending(): void
    {
        $this->database();
        DB::table('site_settings')->insert(['setting_key' => 'fan_garden_max_inventory_items', 'setting_value' => '1']);
        SiteSettings::forget();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'newCapacity01', 'member_level' => 1]);
        $ids = [];
        foreach (['e', 'f'] as $letter) {
            $ids[] = DB::table('fan_garden_items')->insertGetId([
                'item_code' => 'welcome-'.str_repeat($letter, 32), 'product_name' => 'Welcome '.$letter,
                'category_code' => 'accessories', 'item_type' => 'placeable',
                'image_path' => 'images/fan-garden/garden_grass_tile.webp', 'display_width' => 60,
                'display_height' => 40, 'is_active' => 1, 'welcome_enabled' => 1,
                'is_on_sale' => 0, 'heart_price' => 0,
            ]);
        }

        FanGarden::createDefault(1);
        $this->assertDatabaseCount('fan_garden_inventory', 1);
        $this->assertDatabaseHas('fan_garden_item_transactions', ['item_idx' => $ids[0], 'acquisition_reason' => 'welcome']);
        $this->assertDatabaseMissing('fan_garden_item_transactions', ['item_idx' => $ids[1]]);
        $this->assertSame(0, FanGarden::grantWelcomeItems(1));
        DB::table('fan_garden_inventory')->where('member_idx', 1)->update(['deleted_at' => now('UTC')]);
        $this->assertSame(1, FanGarden::grantWelcomeItems(1));
        $this->assertDatabaseHas('fan_garden_item_transactions', ['item_idx' => $ids[1], 'acquisition_reason' => 'welcome']);
        $this->assertSame(0, FanGarden::grantWelcomeItems(1));
        $this->assertDatabaseCount('fan_garden_item_transactions', 2);
    }

    public function test_welcome_backfill_skips_full_inventory_and_retries_after_space_is_freed(): void
    {
        $this->database();
        DB::table('site_settings')->insert(['setting_key' => 'fan_garden_max_inventory_items', 'setting_value' => '1']);
        SiteSettings::forget();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'welcomeCapacity1', 'member_level' => 1]);
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        $owned = DB::table('fan_garden_inventory')->insertGetId([
            'member_idx' => 1, 'item_idx' => DB::table('fan_garden_items')->where('item_code', 'system-pot')->value('idx'),
            'acquisition_type' => 'purchase', 'acquired_at' => now('UTC'),
        ]);
        DB::table('fan_garden_placements')->insert([
            'garden_idx' => 1, 'inventory_idx' => $owned, 'position_x' => 450, 'position_y' => 220, 'z_index' => 0,
        ]);
        $welcome = DB::table('fan_garden_items')->insertGetId([
            'item_code' => 'welcome-'.str_repeat('c', 32), 'product_name' => 'Welcome',
            'category_code' => 'accessories', 'item_type' => 'placeable',
            'image_path' => 'images/fan-garden/garden_grass_tile.webp', 'display_width' => 60,
            'display_height' => 40, 'is_active' => 1, 'welcome_enabled' => 1, 'is_on_sale' => 0, 'heart_price' => 0,
        ]);

        $this->artisan('fan-gardens:backfill-welcome')->assertSuccessful();
        $this->assertDatabaseCount('fan_garden_inventory', 1);
        $this->assertDatabaseCount('fan_garden_item_transactions', 0);
        $this->assertTrue(FanGarden::pendingWelcomeItems('members.idx')->crossJoin('members')
            ->where('members.idx', 1)->where('item.idx', $welcome)->exists());
        $this->assertDatabaseHas('fan_garden_placements', ['inventory_idx' => $owned]);

        DB::table('fan_garden_inventory')->where('idx', $owned)->update(['deleted_at' => now('UTC')]);
        $this->artisan('fan-gardens:backfill-welcome')->assertSuccessful();
        $this->assertDatabaseHas('fan_garden_item_transactions', [
            'member_idx' => 1, 'item_idx' => $welcome, 'acquisition_reason' => 'welcome',
        ]);
        $this->artisan('fan-gardens:backfill-welcome')->assertSuccessful();
        $this->assertSame(1, DB::table('fan_garden_item_transactions')->where('item_idx', $welcome)->count());
    }

    public function test_admin_test_welcome_grant_checks_capacity_and_can_retry(): void
    {
        $this->database();
        DB::table('site_settings')->insert(['setting_key' => 'fan_garden_max_inventory_items', 'setting_value' => '1']);
        SiteSettings::forget();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'adminCapacity1', 'member_level' => 10, 'is_dummy' => 0]);
        $welcome = DB::table('fan_garden_items')->insertGetId([
            'item_code' => 'welcome-'.str_repeat('d', 32), 'product_name' => 'Welcome',
            'category_code' => 'accessories', 'item_type' => 'placeable',
            'image_path' => 'images/fan-garden/garden_grass_tile.webp', 'display_width' => 60,
            'display_height' => 40, 'is_active' => 1, 'is_on_sale' => 0, 'heart_price' => 0,
        ]);
        $this->withSession(['member_idx' => 1, 'locale' => 'ko']);
        $url = route('admin.welcome-items.grant.test', $welcome);
        $skin = DB::table('fan_garden_items')->insertGetId([
            'item_code' => 'capacity-background-skin', 'category_code' => 'background',
            'item_type' => 'background', 'image_path' => 'images/fan-garden/garden_grass_tile.webp',
            'display_width' => 900, 'display_height' => 440,
        ]);
        $skinInventory = DB::table('fan_garden_inventory')->insertGetId([
            'member_idx' => 1, 'item_idx' => $skin, 'acquisition_type' => 'purchase', 'acquired_at' => now('UTC'),
        ]);
        DB::table('fan_gardens')->insert(['member_idx' => 1, 'background_inventory_idx' => $skinInventory]);
        $this->postJson($url)->assertUnprocessable()->assertJsonPath('message', '보관함에 넣을 자리가 없습니다.');
        $this->assertDatabaseCount('fan_garden_item_transactions', 0);
        DB::table('fan_garden_inventory')->where('idx', $skinInventory)->update(['deleted_at' => now('UTC')]);
        $first = $this->postJson($url)->assertCreated()->json('inventory_idx');
        $this->postJson($url)->assertUnprocessable()->assertJsonPath('message', '보관함에 넣을 자리가 없습니다.');
        $this->assertDatabaseCount('fan_garden_inventory', 2);
        $this->assertDatabaseCount('fan_garden_item_transactions', 1);

        DB::table('fan_garden_inventory')->where('idx', $first)->update(['deleted_at' => now('UTC')]);
        $this->postJson($url)->assertCreated();
        $this->assertDatabaseCount('fan_garden_item_transactions', 2);
    }

    public function test_capacity_settings_limit_new_placements_and_purchase_quantities_without_removing_existing_items(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        $this->withSession(['member_idx' => 1, 'locale' => 'ko']);

        $settings = route('admin.fan-garden-settings.update');
        $this->get(route('admin.fan-garden-settings.edit'))->assertForbidden();
        $this->withSession(['member_idx' => 2])->get(route('admin.fan-garden-settings.edit'))->assertForbidden();
        DB::table('members')->where('idx', 1)->update(['member_level' => 10, 'is_dummy' => 0]);
        $this->withSession(['member_idx' => 1]);
        $this->get(route('admin.fan-garden-settings.edit'))->assertOk()->assertSee('value="50"', false)->assertSee('value="100"', false);
        $this->put($settings, ['placed_limit' => 0, 'inventory_limit' => 1])->assertSessionHasErrors('placed_limit');
        $this->put($settings, ['placed_limit' => 1, 'inventory_limit' => 3])->assertRedirect();

        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        $first = $this->placement(10);
        $second = $this->placement(11, true);
        $this->putJson($url, ['revision' => 0, 'items' => [$first, $second]])
            ->assertUnprocessable()->assertJsonPath('errors.items.0', '가든에는 1개 아이템 까지 배치 가능합니다.');
        $this->putJson($url, ['revision' => 0, 'items' => [$first]])->assertOk();
        $this->putJson($url, ['revision' => 1, 'items' => [$first]])->assertOk();

        DB::table('fan_garden_items')->where('idx', 101)->update(['is_active' => 1, 'is_on_sale' => 1, 'heart_price' => 10]);
        $purchase = ['item_id' => 101, 'price' => 10, 'duration_days' => null];
        $this->postJson(route('fan-garden.purchase'), $purchase + ['request_key' => str_repeat('a', 32)])
            ->assertUnprocessable()->assertJsonPath('message', '보관함에 넣을 자리가 없습니다.');
        $this->assertDatabaseCount('heart_histories', 0);
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 500]);
        $this->put($settings, ['placed_limit' => 1, 'inventory_limit' => 4])->assertRedirect();
        $batch = $purchase + ['request_key' => str_repeat('b', 32), 'quantity' => 2];
        $this->postJson(route('fan-garden.purchase'), $batch)->assertUnprocessable()
            ->assertJsonPath('message', '보관함에 넣을 자리가 없습니다.');
        $this->assertDatabaseCount('heart_histories', 0);
        $this->put($settings, ['placed_limit' => 1, 'inventory_limit' => 5])->assertRedirect();
        $this->postJson(route('fan-garden.purchase'), $batch)->assertOk()->assertJsonPath('balance', 480)
            ->assertJsonCount(2, 'inventory_items');
        $this->postJson(route('fan-garden.purchase'), $batch)->assertOk()->assertJsonPath('balance', 480)
            ->assertJsonCount(2, 'inventory_items');
        $this->assertDatabaseCount('heart_histories', 2);
    }

    public function test_product_name_auto_translation_uses_korean_and_all_nine_target_locales(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'adminCode01', 'nickname' => 'Admin', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 2, 'member_code' => 'dummyCode02', 'nickname' => 'Dummy', 'member_level' => 10, 'is_dummy' => 1],
        ]);
        config(['services.google_translate.api_key' => 'fixture-key']);
        Http::fake(['translation.googleapis.com/*' => function ($request) {
            $this->assertSame('ko', $request['source']);
            $this->assertSame('장식', $request['q']);
            return Http::response(['data' => ['translations' => [['translatedText' => 'Name '.$request['target']]]]]);
        }]);
        $url = route('admin.garden-product-translations.generate');
        $this->withSession(['member_idx' => 2])->postJson($url, ['product_name' => '장식'])->assertForbidden();
        $this->withSession(['member_idx' => 1])->postJson($url, ['product_name' => ''])->assertUnprocessable();
        $response = $this->postJson($url, ['product_name' => '장식'])->assertOk()->assertJsonPath('missing', []);
        $this->assertSame(array_keys(array_diff_key(config('locales.public'), ['ko' => true])),
            array_keys($response->json('translations')));
        $response->assertJsonPath('translations.pt-BR', 'Name pt-BR');
        Http::assertSentCount(9);
        $response->assertJsonPath('translations.zh-TW', 'Name zh-TW');
        $this->assertDatabaseCount('fan_garden_item_translations', 0);
    }

    public function test_product_name_translations_are_editable_for_every_catalog_and_preserve_existing_names(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'adminCode01', 'nickname' => 'Admin', 'member_level' => 10]);
        $this->withSession(['member_idx' => 1, 'locale' => 'ja']);
        $details = [
            'product_name' => '한국어 상품', 'category_code' => 'accessories', 'item_type' => 'placeable',
            'heart_price' => 0, 'duration_mode' => 'permanent', 'appearance_weight' => 100,
            'is_flippable' => 1, 'is_rotatable' => 0, 'is_removable' => 1, 'is_deletable' => 1,
            'is_active' => 0, 'is_on_sale' => 0,
        ];
        foreach (['products', 'welcome-items', 'seed-products', 'flower-products'] as $catalog) {
            $management = 'admin.'.$catalog;
            $this->get(route($management.'.index'))->assertOk()->assertSee('AI 자동 번역')
                ->assertSee('data-translation-locale="zh-CN"', false);
            $idx = $this->postJson(route($management.'.store'), $details + [
                'translations' => ['en' => 'English name', 'ja' => 'Japanese name'],
            ])->assertCreated()->json('idx');
            $this->assertDatabaseHas('fan_garden_item_translations', ['item_idx' => $idx, 'language_code' => 'ko', 'name' => '한국어 상품']);
            DB::table('fan_garden_item_translations')->where(['item_idx' => $idx, 'language_code' => 'ja'])
                ->update(['description' => 'Keep description']);
            $updated = $this->patchJson(route($management.'.update', $idx), $details + [
                'translations' => ['ja' => null, 'vi' => 'Vietnamese name'],
            ])->assertOk();
            $item = collect($updated->json('products'))->firstWhere('idx', $idx);
            $this->assertSame('한국어 상품', $item['name']);
            $this->assertSame('English name', $item['translations']['en']);
            $this->assertSame('Vietnamese name', $item['translations']['vi']);
            $this->assertDatabaseHas('fan_garden_item_translations', [
                'item_idx' => $idx, 'language_code' => 'ja', 'name' => '', 'description' => 'Keep description',
            ]);
            $this->patchJson(route($management.'.update', $idx), $details + ['translations' => ['xx' => 'Invalid']])
                ->assertUnprocessable();
        }
    }

    public function test_admin_welcome_product_is_free_permanent_private_and_supports_independent_grants(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'welcomeAdmin1', 'nickname' => 'Admin', 'member_level' => 10]);
        $fields = [
            'product_name' => '웰컴 장식', 'category_code' => 'accessories', 'item_type' => 'placeable',
            'heart_price' => 999, 'duration_mode' => 'days', 'duration_days' => 5,
            'is_flippable' => 1, 'is_rotatable' => 1, 'is_removable' => 1, 'is_deletable' => 1,
            'sales_limit' => 10, 'is_admin_only' => 1,
        ];
        $this->postJson(route('admin.welcome-items.store'), $fields)->assertRedirect();
        DB::table('members')->insert(['idx' => 2, 'member_code' => 'welcomeDummy2', 'nickname' => 'Dummy', 'member_level' => 10, 'is_dummy' => 1]);
        $this->withSession(['member_idx' => 2])->postJson(route('admin.welcome-items.store'), $fields)->assertForbidden();
        $this->withSession(['member_idx' => 1]);
        $this->get(route('admin.welcome-items.index'))->assertOk()
            ->assertDontSee('자동 지급 설정')->assertSee('신규 지급')->assertSee('웰컴 아이템 목록')
            ->assertDontSee('<th scope="col">가격</th>', false)
            ->assertDontSee('<th scope="col">판매 여부</th>', false);
        $idx = $this->postJson(route('admin.welcome-items.store'), $fields)->assertCreated()->json('idx');
        $this->assertDatabaseHas('fan_garden_items', ['idx' => $idx, 'heart_price' => 0,
            'duration_days' => null, 'sales_limit' => 0, 'is_admin_only' => 0, 'is_on_sale' => 0]);
        $this->assertStringStartsWith('welcome-', DB::table('fan_garden_items')->where('idx', $idx)->value('item_code'));
        $this->patchJson(route('admin.products.update', $idx), $fields + ['is_active' => 0, 'is_on_sale' => 0])->assertNotFound();
        $toggle = route('admin.welcome-items.grant.update', $idx);
        $testGrant = route('admin.welcome-items.grant.test', $idx);
        $this->withSession(['member_idx' => 2])->patchJson($toggle, ['enabled' => true])->assertForbidden();
        $this->patchJson($toggle, ['place' => true])->assertForbidden();
        $this->postJson($testGrant)->assertForbidden();
        $this->withSession(['member_idx' => 1])->patchJson($toggle, ['enabled' => 'invalid'])->assertUnprocessable();
        $this->patchJson(route('admin.welcome-items.grant.update', 101), ['enabled' => true])->assertNotFound();
        $this->postJson(route('admin.welcome-items.grant.test', 101))->assertNotFound();
        DB::table('fan_garden_items')->where('idx', $idx)->update([
            'image_path' => 'images/fan-garden/garden_grass_tile.webp',
            'display_width' => 60, 'display_height' => 40, 'is_active' => 1,
        ]);
        $this->patchJson($toggle, ['enabled' => true])->assertOk()->assertJsonPath('enabled', 1);
        $this->assertDatabaseHas('fan_garden_items', ['idx' => $idx, 'welcome_enabled' => 1, 'welcome_auto_place' => 0]);
        $this->patchJson($toggle, ['place' => true])->assertOk()->assertJsonPath('place', 1);
        $this->assertDatabaseHas('fan_garden_items', ['idx' => $idx, 'welcome_enabled' => 1, 'welcome_auto_place' => 1]);
        $this->patchJson($toggle, ['enabled' => false])->assertOk()->assertJsonPath('enabled', 0);
        $this->assertDatabaseHas('fan_garden_items', ['idx' => $idx, 'welcome_enabled' => 0, 'welcome_auto_place' => 1]);
        for ($i = 0; $i < 2; $i++) {
            $this->postJson($testGrant, ['member_idx' => 2])->assertCreated();
        }
        $this->assertSame(2, DB::table('fan_garden_inventory')->where('member_idx', 1)->where('item_idx', $idx)
            ->whereNull('duration_days')->whereNull('activated_at')->count());
        $this->assertDatabaseCount('fan_garden_inventory', 2);
        $this->assertDatabaseCount('fan_garden_placements', 0);
        $this->assertDatabaseCount('heart_histories', 0);
        $this->assertSame(0, FanGarden::successfulSales()->count());
        $this->assertSame(2, DB::table('fan_garden_item_transactions')->where('actor_member_idx', 1)
            ->where('acquisition_reason', 'admin_test_welcome')->where('heart_amount', 0)->count());
    }

    public function test_welcome_grant_is_once_only_and_backfill_respects_existing_placements(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'welcomeMem01', 'nickname' => 'New', 'member_level' => 1],
            ['idx' => 2, 'member_code' => 'welcomeMem02', 'nickname' => 'Existing', 'member_level' => 1],
            ['idx' => 3, 'member_code' => 'welcomeMem03', 'nickname' => 'Withdrawn', 'member_level' => 0],
        ]);
        $item = DB::table('fan_garden_items')->insertGetId([
            'item_code' => 'welcome-'.str_repeat('a', 32), 'product_name' => 'Welcome',
            'category_code' => 'accessories', 'item_type' => 'placeable',
            'image_path' => 'images/fan-garden/garden_grass_tile.webp', 'display_width' => 60,
            'display_height' => 40, 'is_active' => 1, 'is_on_sale' => 0, 'heart_price' => 0,
        ]);
        DB::table('fan_garden_items')->where('idx', $item)->update(['welcome_enabled' => 1, 'welcome_auto_place' => 1]);
        FanGarden::createDefault(1);
        $this->assertDatabaseHas('fan_garden_placements', ['position_x' => 450, 'position_y' => 240]);
        $this->assertDatabaseHas('fan_garden_item_transactions', ['member_idx' => 1, 'item_idx' => $item,
            'acquisition_reason' => 'welcome', 'heart_amount' => 0]);
        $this->assertCount(0, app(FanGarden::class)->shopProducts());
        FanGarden::createDefault(1);
        $this->assertSame(1, DB::table('fan_garden_item_transactions')->where('member_idx', 1)->count());

        DB::table('fan_gardens')->insert(['idx' => 20, 'member_idx' => 2]);
        $oldInventory = DB::table('fan_garden_inventory')->insertGetId([
            'member_idx' => 2, 'item_idx' => $item, 'acquisition_type' => 'purchase', 'acquired_at' => now(),
        ]);
        DB::table('fan_garden_placements')->insert(['garden_idx' => 20, 'inventory_idx' => $oldInventory,
            'position_x' => 1, 'position_y' => 1, 'z_index' => 0]);
        $this->artisan('fan-gardens:backfill-welcome')->assertSuccessful();
        $this->assertSame(1, DB::table('fan_garden_placements')->where('garden_idx', 20)->count());
        $this->assertDatabaseHas('fan_garden_inventory', ['member_idx' => 2, 'item_idx' => $item]);
        $this->assertDatabaseMissing('fan_garden_inventory', ['member_idx' => 3]);
        DB::table('fan_garden_inventory')->where('member_idx', 1)->update(['deleted_at' => now()]);
        DB::table('fan_garden_item_transactions')->where('member_idx', 1)
            ->update(['operation_key' => 'fan_garden:welcome:1']);
        $this->artisan('fan-gardens:backfill-welcome')->assertSuccessful();
        $this->assertSame(1, DB::table('fan_garden_item_transactions')->where('acquisition_reason', 'welcome')->count());
    }

    public function test_welcome_product_edits_follow_existing_grants_and_new_gardens_receive_all_enabled_items(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'welcomeOwner1', 'nickname' => 'First', 'member_level' => 1],
            ['idx' => 2, 'member_code' => 'welcomeOwner2', 'nickname' => 'Second', 'member_level' => 1],
            ['idx' => 3, 'member_code' => 'welcomeAdmin3', 'nickname' => 'Admin', 'member_level' => 10],
        ]);
        $first = DB::table('fan_garden_items')->insertGetId([
            'item_code' => 'welcome-'.str_repeat('a', 32), 'product_name' => 'First item',
            'category_code' => 'accessories', 'item_type' => 'placeable',
            'image_path' => 'images/fan-garden/garden_grass_tile.webp', 'display_width' => 60,
            'display_height' => 40, 'is_active' => 1, 'is_on_sale' => 0, 'heart_price' => 0,
        ]);
        $second = DB::table('fan_garden_items')->insertGetId([
            'item_code' => 'welcome-'.str_repeat('b', 32), 'product_name' => 'Second item',
            'category_code' => 'accessories', 'item_type' => 'placeable',
            'image_path' => 'images/fan-garden/seeds.webp', 'display_width' => 30,
            'display_height' => 30, 'is_active' => 1, 'is_on_sale' => 0, 'heart_price' => 0,
        ]);
        DB::table('fan_garden_items')->where('idx', $first)->update(['welcome_enabled' => 1, 'welcome_auto_place' => 1]);
        FanGarden::createDefault(1);
        $before = app(FanGarden::class)->read(1, true)['items'][0];
        $this->assertSame('First item', $before['name']);
        $this->withSession(['member_idx' => 3])->patchJson(route('admin.welcome-items.update', $first), [
            'product_name' => 'Edited item', 'category_code' => 'accessories', 'item_type' => 'placeable',
            'heart_price' => 100, 'duration_mode' => 'days', 'duration_days' => 3,
            'is_flippable' => 1, 'is_rotatable' => 1, 'is_removable' => 1, 'is_deletable' => 1,
            'is_active' => 1, 'is_on_sale' => 1,
        ])->assertOk();
        DB::table('fan_garden_items')->where('idx', $first)->update([
            'image_path' => 'images/fan-garden/seeds.webp', 'display_width' => 36, 'display_height' => 24,
        ]);
        $after = app(FanGarden::class)->read(1, true)['items'][0];
        $this->assertSame('Edited item', $after['name']);
        $this->assertSame(36, $after['width']);
        $this->assertSame(24, $after['height']);
        $this->assertNotSame($before['image'], $after['image']);
        $third = DB::table('fan_garden_items')->insertGetId([
            'item_code' => 'welcome-third', 'category_code' => 'accessories', 'item_type' => 'placeable',
            'image_path' => 'images/fan-garden/seeds.webp', 'display_width' => 450, 'display_height' => 440,
            'is_active' => 1, 'welcome_enabled' => 1,
        ]);
        DB::table('fan_garden_items')->where('idx', $second)->update(['welcome_enabled' => 1, 'welcome_auto_place' => 1]);
        DB::table('fan_garden_items')->insert([
            'item_code' => 'welcome-inactive', 'category_code' => 'accessories', 'item_type' => 'placeable',
            'image_path' => 'images/fan-garden/seeds.webp', 'display_width' => 30, 'display_height' => 30,
            'is_active' => 0, 'welcome_enabled' => 1,
        ]);
        FanGarden::createDefault(1);
        $this->assertSame(1, DB::table('fan_garden_inventory')->where('member_idx', 1)->count());
        FanGarden::createDefault(2);
        $this->assertDatabaseHas('fan_garden_inventory', ['member_idx' => 1, 'item_idx' => $first]);
        $this->assertDatabaseHas('fan_garden_inventory', ['member_idx' => 2, 'item_idx' => $second]);
        $this->assertSame([$first, $second, $third], DB::table('fan_garden_inventory')
            ->where('member_idx', 2)->orderBy('idx')->pluck('item_idx')->all());
        $garden = DB::table('fan_gardens')->where('member_idx', 2)->first();
        $placed = DB::table('fan_garden_placements as p')->join('fan_garden_inventory as i', 'i.idx', '=', 'p.inventory_idx')
            ->join('fan_garden_items as item', 'item.idx', '=', 'i.item_idx')->where('p.garden_idx', $garden->idx)
            ->orderBy('p.z_index')->get(['p.position_x', 'p.position_y', 'item.display_width', 'item.display_height']);
        $this->assertCount(2, $placed);
        $this->assertDatabaseHas('fan_garden_inventory', [
            'member_idx' => 2, 'item_idx' => $third, 'activated_at' => null,
        ]);
        foreach ($placed as $index => $a) {
            foreach ($placed->skip($index + 1) as $b) {
                $this->assertTrue(abs($a->position_x - $b->position_x) >= ($a->display_width + $b->display_width) / 2
                    || $a->position_y <= $b->position_y - $b->display_height
                    || $b->position_y <= $a->position_y - $a->display_height);
            }
        }
        $this->assertSame(0, FanGarden::grantWelcomeItems(2));

        $this->assertSame('Edited item', app(FanGarden::class)->read(1, true)['items'][0]['name']);
    }

    public function test_growth_settings_validate_and_recalculate_without_downgrading_flowers(): void
    {
        $this->database();
        SiteSettings::forget();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'adminCode01', 'nickname' => 'Admin', 'member_level' => 10]);
        $url = route('admin.growth-settings.update');
        $this->withSession(['member_idx' => 1])->get(route('admin.growth-settings.edit'))->assertOk()
            ->assertSee('10,000')->assertSee('100,000')->assertSee('상품 이미지 최대 가로 크기')
            ->assertSee('value="300"', false);
        $this->put($url, ['maximum_image_width' => 300, 'rate' => 0, 'thresholds' => [1 => 20, 2 => 30, 3 => 40, 4 => 50, 5 => 60, 6 => 70, 7 => 80]])
            ->assertSessionHasErrors('rate');
        $this->put($url, ['maximum_image_width' => 300, 'rate' => 50, 'thresholds' => [1 => 20, 2 => 20, 3 => 40, 4 => 50, 5 => 60, 6 => 70, 7 => 80]])
            ->assertSessionHasErrors('thresholds.2');
        $this->assertDatabaseCount('site_settings', 0);
        $settings = ['rate' => 50, 'thresholds' => [1 => 20, 2 => 30, 3 => 40, 4 => 50, 5 => 60, 6 => 70, 7 => 80]];
        foreach ([0, 2049, '120.5'] as $width) {
            $this->put($url, $settings + ['maximum_image_width' => $width])
                ->assertSessionHasErrors('maximum_image_width');
        }
        $this->put($url, $settings + ['maximum_image_width' => 420])
            ->assertRedirect();
        $this->assertDatabaseCount('site_settings', 9);
        $this->assertDatabaseHas('site_settings', ['setting_key' => 'fan_garden_product_image_max_width', 'setting_value' => '420']);
        $this->get(route('admin.growth-settings.edit'))->assertOk()->assertSee('value="420"', false);
        $this->assertSame(1, FanGarden::growthStage(1499));
        $this->assertSame(2, FanGarden::growthStage(1500));
        $this->assertSame(6, FanGarden::growthStage(3999));
        $this->assertSame(7, FanGarden::growthStage(4000));
        $service = app(FanGarden::class);
        $target = (object) ['hearts' => 999, 'affection_baseline' => 0, 'active_flower_idx' => null];
        $this->assertSame('19.98° / 20°', $service->affection($target, true)['label']);
        $this->assertFalse($service->affection($target, true)['can_plant']);
        $target->hearts = 1000;
        $this->assertTrue($service->affection($target, true)['can_plant']);
        $this->assertEquals(100, $service->affection($target, true)['progress']);

        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        DB::table('idols')->insert(['idx' => 2, 'slug' => 'growth-idol', 'type' => 'individual', 'status' => 'active', 'name' => '대상', 'english_name' => 'Growth Idol']);
        DB::table('fan_garden_flowers')->insert(['idx' => 1, 'garden_idx' => 1, 'idol_idx' => 2, 'item_idx' => 2,
            'name' => '꽃', 'species_code' => '', 'color_code' => '', 'rarity_code' => '',
            'growth_stage' => 6, 'planted_at' => now()]);
        $service->updateGrowthAfterVote(1, 2);
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => 1, 'growth_stage' => 6]);
        DB::table('idols')->insert(['idx' => 3, 'slug' => 'second-growth-idol', 'type' => 'individual', 'status' => 'active', 'name' => '다른 대상', 'english_name' => 'Second Growth Idol']);
        DB::table('fan_garden_flowers')->insert(['idx' => 2, 'garden_idx' => 1, 'idol_idx' => 3, 'item_idx' => 2,
            'name' => '다른 꽃', 'species_code' => '', 'color_code' => '', 'rarity_code' => '',
            'growth_stage' => 1, 'planted_at' => now()]);
        DB::table('idol_votes')->insert(['idol_idx' => 3, 'member_idx' => 1, 'heart_amount' => 4000]);
        $service->updateGrowthAfterVote(1, 3);
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => 2, 'growth_stage' => 7]);
        SiteSettings::forget();
    }

    public function test_fan_garden_entry_is_directly_accessible_to_guests(): void
    {
        $this->database();
        config(['features.quizzes' => false]);
        $this->get(route('fan-garden.index'))->assertOk()
            ->assertSee('content="noindex, follow"', false)
            ->assertSee('data-sign-in-return-url="'.route('fan-garden.index').'"', false)
            ->assertDontSee('data-garden-edit-actions', false)
            ->assertSee('data-garden-controls', false)
            ->assertSee('data-garden-zoom-slider', false)
            ->assertSee('data-garden-zoom="reset"', false)
            ->assertDontSee('class="fan-garden-edit-button"', false)
            ->assertDontSee('data-garden-item-tools', false)
            ->assertSee('class="fan-garden-controller-row"', false)
            ->assertDontSee('class="ranking-voter-heart-count"', false)
            ->assertSee('images/fan-garden/garden_grass_tile.webp', false)
            ->assertDontSee('SampleFan')->assertDontSee('HappyFan');
        $this->assertStringNotContainsString('/fan-garden', $this->get('/sitemap.xml')->assertOk()->streamedContent());
    }

    public function test_active_member_garden_is_indexable_and_listed_in_the_sitemap(): void
    {
        $this->database();
        config(['features.quizzes' => false]);
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'gardenOwner01', 'nickname' => 'Owner']);
        DB::table('fan_gardens')->insert(['member_idx' => 1]);

        $url = route('fan-garden.show', ['member_code' => 'gardenOwner01']);
        $this->get($url)->assertOk()->assertSee('content="index, follow"', false)
            ->assertSee('"@type":"WebPage"', false)->assertSee('"url":"'.$url.'"', false);
        $this->assertStringContainsString($url, $this->get('/sitemap.xml')->assertOk()->streamedContent());
        DB::table('members')->where('idx', 1)->update(['member_level' => 10]);
        $this->get($url)->assertOk()->assertSee('content="noindex, follow"', false)
            ->assertDontSee('"@type":"WebPage"', false);
        $this->assertStringNotContainsString($url, $this->get('/sitemap.xml')->assertOk()->streamedContent());
    }

    public function test_garden_ranking_displays_three_highest_current_affection_scores(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Owner']);
        $gardenIdx = DB::table('fan_gardens')->insertGetId(['member_idx' => 1]);

        foreach ([1 => 900, 2 => 800, 3 => 700, 4 => 600, 5 => 600, 6 => 550, 7 => 1000] as $idx => $hearts) {
            DB::table('idols')->insert([
                'idx' => $idx, 'slug' => 'target-'.$idx, 'type' => $idx === 4 ? 'group' : 'individual',
                'status' => $idx === 7 ? 'inactive' : 'active', 'name' => 'Target '.$idx, 'english_name' => 'Target '.$idx,
            ]);
            DB::table('idol_votes')->insert(['idol_idx' => $idx, 'member_idx' => 1, 'heart_amount' => $hearts]);
        }

        foreach ([1 => 850, 2 => 750, 3 => 650, 5 => 50] as $idx => $baseline) {
            DB::table('fan_garden_flowers')->insert([
                'garden_idx' => $gardenIdx, 'idol_idx' => $idx, 'item_idx' => 2, 'name' => 'Deleted flower',
                'species_code' => '', 'color_code' => '', 'rarity_code' => '', 'growth_stage' => 1,
                'planted_at' => now(), 'deleted_at' => now(), 'replant_vote_baseline' => $baseline,
            ]);
        }

        $response = $this->get(route('fan-garden.show', ['member_code' => 'memberCode01']))->assertOk()
            ->assertSeeInOrder(['data-garden-affection="4"', 'data-garden-affection="5"', 'data-garden-affection="6"'], false);
        $this->assertSame(3, substr_count($response->getContent(), 'data-garden-affection='));
        $this->assertEquals([1, 2, 3, 4, 5], app(FanGarden::class)->topVoted(1)->pluck('idx')->all());
    }

    public function test_another_member_code_cannot_expose_a_garden_balance(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Other Owner', 'heart_balance' => 63482913],
            ['idx' => 2, 'member_code' => 'memberCode02', 'nickname' => 'Viewer', 'heart_balance' => -1234],
        ]);
        $this->activateGarden(2);
        $url = route('fan-garden.show', ['member_code' => 'memberCode01']);
        DB::table('idols')->insert(['idx' => 2, 'slug' => 'public-affection-idol', 'type' => 'individual',
            'status' => 'active', 'name' => 'Public Affection Idol', 'english_name' => 'Public Affection Idol']);
        DB::table('idol_votes')->insert(['idol_idx' => 2, 'member_idx' => 1, 'heart_amount' => 125]);

        $this->get($url)->assertOk()->assertSee('data-garden-controls', false)
            ->assertDontSee('data-garden-edit', false)
            ->assertDontSee('class="ranking-voter-heart-count"', false)
            ->assertSee('id="garden-top-voted-title"', false)->assertSee('data-garden-affection="2"', false)
            ->assertDontSee('63,482,913')->assertDontSee('63482913');
        $this->withSession(['member_idx' => 2, 'acting_dummy_member_idx' => 1])->get($url.'?member_code=memberCode02')->assertOk()
            ->assertViewHas('member', fn ($member) => (int) $member->idx === 1)
            ->assertViewHas('ownerHeartBalance', null)->assertSee('Other Owner')
            ->assertSee('data-garden-affection="2"', false)->assertSee('data-garden-controls', false)
            ->assertDontSee('id="garden-plant-seed"', false)
            ->assertDontSee('data-garden-state', false)
            ->assertDontSee('data-fan-garden-member="memberCode01"', false)
            ->assertDontSee('63,482,913')->assertDontSee('63482913');
        $this->putJson($url, ['revision' => 0, 'items' => []])->assertForbidden();
        $this->assertDatabaseCount('fan_gardens', 0);
    }

    public function test_shared_metadata_escapes_special_characters_once(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 1, 'member_code' => 'specialTitle01',
            'nickname' => '관리자\'s "Garden" & <script>',
            'status' => 'active', 'member_level' => 1,
        ]);

        $response = $this->withSession(['locale' => 'en'])
            ->get(route('fan-garden.show', ['member_code' => 'specialTitle01']))->assertOk();
        $title = '관리자\'s "Garden" & <script>\'s Garden | IDOL RANKING';
        $escaped = e($title);
        $response->assertSee('<title>'.$escaped.'</title>', false)
            ->assertSee('property="og:title" content="'.$escaped.'"', false)
            ->assertSee('name="twitter:title" content="'.$escaped.'"', false)
            ->assertDontSee('&amp;#039;', false)
            ->assertDontSee('<script>\'s Garden', false);
    }

    public function test_member_garden_routes_redirect_and_reject_inaccessible_owners(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'memberCode01', 'status' => 'active', 'member_level' => 1, 'deleted_at' => null],
            ['idx' => 2, 'member_code' => 'memberCode02', 'status' => 'active', 'member_level' => 1, 'deleted_at' => null],
            ['idx' => 3, 'member_code' => 'inactiveCode', 'status' => 'inactive', 'member_level' => 1, 'deleted_at' => null],
            ['idx' => 4, 'member_code' => 'deletedCode', 'status' => 'active', 'member_level' => 1, 'deleted_at' => '2026-11-30 00:00:00'],
            ['idx' => 5, 'member_code' => 'blockedCode', 'status' => 'active', 'member_level' => 0, 'deleted_at' => null],
        ]);
        foreach (['missingCode', 'inactiveCode', 'deletedCode', 'blockedCode', 'bad-code'] as $code) {
            $this->get('/fan-garden/'.$code)->assertNotFound();
        }
        $own = route('fan-garden.show', ['member_code' => 'memberCode01']);
        $other = route('fan-garden.show', ['member_code' => 'memberCode02']);
        $random = route('fan-garden.random', ['from' => 'memberCode01']);
        $this->get($own.'?from=memberCode02')->assertOk()
            ->assertSee('rel="canonical" href="'.$own.'"', false)
            ->assertSee('property="og:url" content="'.$own.'"', false)
            ->assertSee('property="og:image" content="'.asset('images/fan-garden/garden-scene.webp').'"', false)
            ->assertSee('content="noindex, follow"', false)
            ->assertSee('value="'.$own.'" data-social-share-url', false)
            ->assertSee('data-garden-share-download', false)
            ->assertSee($random)
            ->assertDontSee('fan-garden-my-button');
        $this->get($other)->assertOk()->assertDontSee('fan-garden-my-button');
        $this->assertDatabaseCount('fan_gardens', 0);

        DB::table('fan_gardens')->insert([['member_idx' => 2], ['member_idx' => 3]]);
        $this->get(route('fan-garden.index'))->assertRedirect($other);
        $this->get($random)->assertRedirect($other);
        $this->get(route('fan-garden.random', ['from' => 'memberCode02']))->assertRedirect($other);
        DB::table('fan_gardens')->insert(['member_idx' => 1]);
        $this->get($random)->assertRedirect($other);
        $this->withSession(['member_idx' => 1])->get('/fan-garden?member_code=memberCode02')->assertRedirect($own);
        $this->get($own)->assertOk()->assertDontSee('fan-garden-my-button');
        $this->get($other)->assertOk()->assertSee('href="'.$own.'" class="fan-garden-random-button fan-garden-my-button"', false)
            ->assertSee(__('fan_garden.my_fan_garden'));
        DB::table('members')->insert(['idx' => 6, 'member_code' => 'memberCode06']);
        DB::table('fan_gardens')->insert(['member_idx' => 6]);
        $this->get(route('fan-garden.random', ['from' => 'memberCode02']))
            ->assertRedirect(route('fan-garden.show', 'memberCode06'));
    }

    public function test_random_candidates_rank_valid_placements_and_exclude_inaccessible_owners(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->freezeTime(function ($now) {
            DB::table('members')->insert([
                ['idx' => 3, 'member_code' => 'memberCode03', 'member_level' => 1, 'is_dummy' => 0],
                ['idx' => 4, 'member_code' => 'adminCode04', 'member_level' => 10, 'is_dummy' => 0],
                ['idx' => 5, 'member_code' => 'adminCode05', 'member_level' => 10, 'is_dummy' => 1],
            ]);
            DB::table('fan_gardens')->insert(array_map(fn ($idx) => ['idx' => $idx, 'member_idx' => $idx], range(1, 5)));
            DB::table('fan_gardens')->where('idx', 1)->update(['background_inventory_idx' => 13]);
            DB::table('fan_garden_inventory')->where('idx', 10)->update(['expires_at' => $now]);
            DB::table('fan_garden_inventory')->insert([
                ['idx' => 14, 'member_idx' => 1, 'item_idx' => 101, 'acquisition_type' => 'grant', 'expired_at' => $now, 'deleted_at' => null],
                ['idx' => 15, 'member_idx' => 1, 'item_idx' => 101, 'acquisition_type' => 'grant', 'expired_at' => null, 'deleted_at' => $now],
            ]);
            foreach ([2 => 1, 3 => 2, 4 => 2, 5 => 3] as $idol => $garden) {
                DB::table('idols')->insert(['idx' => $idol]);
                DB::table('fan_garden_flowers')->insert([
                    'idx' => $idol, 'garden_idx' => $garden, 'idol_idx' => $idol, 'item_idx' => 2,
                    'name' => 'Flower', 'species_code' => '', 'color_code' => '', 'rarity_code' => '',
                    'growth_stage' => $idol === 3 ? 1 : 2, 'deleted_at' => $idol === 2 ? $now : null,
                ]);
            }
            foreach ([[1, 10, null], [1, 13, null], [1, 14, null], [1, 15, null], [1, null, 2],
                [2, 12, null], [2, null, 3], [2, null, 4], [3, null, 5]] as [$garden, $inventory, $flower]) {
                DB::table('fan_garden_placements')->insert([
                    'garden_idx' => $garden, 'inventory_idx' => $inventory, 'flower_idx' => $flower,
                    'position_x' => 100, 'position_y' => 100, 'z_index' => 1,
                ]);
            }

            $gardens = app(FanGarden::class);
            $this->assertSame(['memberCode02', 'memberCode03', 'memberCode01'], $gardens->randomCandidates()->all());
            $this->get(route('fan-garden.show', 'adminCode04'))->assertOk();
            DB::table('members')->whereIn('idx', [1, 2, 3])->update(['status' => 'inactive']);
            $this->get(route('fan-garden.random', ['from' => 'adminCode04']))->assertOk()
                ->assertSee(__('fan_garden.random_empty'));
        });
    }

    public function test_random_candidate_limit_applies_after_ranking_and_exclusions(): void
    {
        $this->database();
        foreach (range(1, 102) as $idx) {
            DB::table('members')->insert(['idx' => $idx, 'member_code' => 'garden'.$idx]);
            DB::table('fan_gardens')->insert(['idx' => $idx, 'member_idx' => $idx]);
        }
        $gardens = app(FanGarden::class);
        $codes = fn ($first, $last) => array_map(fn ($idx) => 'garden'.$idx, range($first, $last));
        $this->assertSame($codes(1, 100), $gardens->randomCandidates()->all());
        $this->assertSame($codes(3, 102), $gardens->randomCandidates(['garden1', 'garden2'])->all());

        DB::table('idols')->insert(['idx' => 1]);
        DB::table('fan_garden_flowers')->insert([
            'idx' => 1, 'garden_idx' => 102, 'idol_idx' => 1, 'item_idx' => 2, 'name' => 'Seed',
            'species_code' => '', 'color_code' => '', 'rarity_code' => '', 'growth_stage' => 1,
        ]);
        DB::table('fan_garden_placements')->insert([
            'garden_idx' => 102, 'flower_idx' => 1, 'position_x' => 100, 'position_y' => 100, 'z_index' => 1,
        ]);
        $this->assertSame(['garden102', ...$codes(1, 99)], $gardens->randomCandidates()->all());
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
        ]);
        $own = route('fan-garden.show', ['member_code' => 'adminCode01']);
        $this->get(route('fan-garden.index'))->assertRedirect($own);
        $this->get($own)->assertOk()
            ->assertViewHas('canManageGarden', true)
            ->assertViewHas('ownerHeartBalance', 9348)
            ->assertSee('data-garden-controls', false)
            ->assertSee('data-fan-garden-member="adminCode01"', false);
    }

    public function test_fan_garden_renders_in_every_public_locale(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Garden Member']);
        $this->activateGarden(1);
        $garden = route('fan-garden.show', ['member_code' => 'memberCode01']);
        foreach (array_keys(config('locales.public')) as $locale) {
            $this->withSession(['locale' => $locale])->get(route('fan-garden.index'))->assertOk()
                ->assertSee('<html lang="'.$locale.'">', false)
                ->assertSee(__('fan_garden.random_empty', [], $locale))
                ->assertSee(__('fan_garden.sign_in_note', [], $locale))
                ->assertSee(__('fan_garden.recent_visitors_empty', [], $locale));
            $this->get($garden)->assertOk()->assertSee(__('fan_garden.garden_default_title', ['nickname' => 'Garden Member'], $locale))
                ->assertDontSee('data-garden-state', false)
                ->assertDontSee('id="garden-flower-delete-confirmation"', false);
        }
        foreach (array_keys(config('locales.public')) as $locale) {
            $this->withSession(['locale' => $locale, 'member_idx' => 1])->get($garden)->assertOk()
                ->assertViewHas('canManageGarden', true)
                ->assertSee('class="fan-garden-controller-row"', false)
                ->assertSee('data-garden-edit-actions', false)
                ->assertSee('id="garden-save-alert"', false)
                ->assertSee(__('ui.close', [], $locale))
                ->assertSee('id="garden-flower-delete-confirmation"', false)
                ->assertSee(__('fan_garden.flower_delete_title', [], $locale))
                ->assertSee(__('fan_garden.flower_delete_warning', [], $locale))
                ->assertSee(__('fan_garden.edit_save', [], $locale))
                ->assertSee(__('fan_garden.edit_cancel', [], $locale))
                ->assertSee(__('fan_garden.edit_flip', [], $locale))
                ->assertSee(__('fan_garden.edit_rotate', [], $locale))
                ->assertSee(__('fan_garden.edit_front', [], $locale))
                ->assertSee(__('fan_garden.edit_back', [], $locale));
        }
    }

    public function test_only_actual_administrator_can_plant_at_zero_affection_in_own_garden(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'adminCode01', 'nickname' => 'Admin', 'heart_balance' => 70, 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 2, 'member_code' => 'dummyCode01', 'nickname' => 'Dummy', 'heart_balance' => 90, 'member_level' => 1, 'is_dummy' => 1],
        ]);
        foreach (range(1, 5) as $id) {
            DB::table('idols')->insert([
                'idx' => $id, 'name' => 'Target '.$id, 'english_name' => 'Target '.$id, 'slug' => 'target-'.$id,
                'type' => $id === 2 ? 'group' : 'individual', 'status' => $id === 5 ? 'inactive' : 'active',
            ]);
        }
        DB::table('idol_votes')->insert(['member_idx' => 1, 'idol_idx' => 2, 'heart_amount' => 125]);
        $votes = DB::table('idol_votes')->get()->all();
        $plant = route('fan-garden.plant', ['member_code' => 'adminCode01']);
        $index = route('fan-garden.show', ['member_code' => 'adminCode01']);
        $this->postJson($plant, ['idol_idx' => 1])->assertForbidden();
        $this->withSession(['member_idx' => 2, 'acting_dummy_member_idx' => 1])
            ->get($index)->assertOk()->assertDontSee('garden-plant-seed');
        $this->postJson($plant, ['idol_idx' => 1])->assertForbidden();
        $this->withSession([
            'member_idx' => 1, 'acting_dummy_member_idx' => 2,
            'acting_dummy_member_enabled' => true, 'acting_dummy_member_actor_idx' => 1,
        ]);
        foreach (array_keys(config('locales.public')) as $locale) {
            $this->withSession(['locale' => $locale])->get($index)->assertOk()
                ->assertSee(__('fan_garden.plant_target', [], $locale))
                ->assertSee(__('fan_garden.plant_a_flower', [], $locale));
        }
        $this->get($index)->assertOk()->assertSee('garden-plant-seed')
            ->assertViewHas('plantTargets', fn ($targets) => $targets->has(1) && $targets->has(2) && !$targets->has(5))
            ->assertViewHas('topVoted', fn ($rows) => $rows[0]['affection']['label'] === '1.25° / 100°' && $rows[0]['affection']['can_plant']);
        $this->postJson(route('fan-garden.plant', ['member_code' => 'dummyCode01']), ['idol_idx' => 1])->assertForbidden();
        $this->postJson($plant, ['idol_idx' => 5])->assertUnprocessable();
        DB::table('fan_garden_items')->where('item_type', 'flower')->update(['is_active' => 0]);
        $variant = DB::table('fan_garden_items')->insertGetId([
            'item_code' => 'catalog-tulip-purple', 'item_type' => 'flower', 'category_code' => 'flowers',
            'image_path' => 'fan-garden/flowers/catalog-tulip-purple.webp', 'display_width' => 68, 'display_height' => 126,
            'flower_species_code' => 'tulip', 'flower_color_code' => 'purple',
        ]);
        DB::table('fan_garden_item_translations')->insert([
            'item_idx' => $variant, 'language_code' => 'en', 'name' => 'Purple tulip',
        ]);
        $this->postJson($plant, ['idol_idx' => 1])->assertUnprocessable();
        $disk = Storage::fake('public');
        $disk->put('fan-garden/flowers/common/step1.webp', 'seed');
        foreach (range(2, 7) as $stage) {
            $path = 'fan-garden/flowers/test-stage-'.$stage.'.webp';
            $disk->put($path, 'test');
            DB::table('fan_garden_growth_images')->insert([
                'item_idx' => $variant, 'growth_stage' => $stage, 'image_path' => $path,
                'display_width' => 54, 'display_height' => 100,
            ]);
        }
        $this->get($index)->assertOk()->assertSee('id="garden-shop"', false)
            ->assertSee('data-shop-filters', false)
            ->assertSee('data-shop-empty', false)
            ->assertSee(__('fan_garden.shop_empty'))
            ->assertViewHas('shopItems', fn ($items) => $items->isEmpty());
        $this->post($plant, ['idol_idx' => 1])->assertRedirect($index);
        $this->assertDatabaseHas('fan_garden_flowers', [
            'idol_idx' => 1, 'item_idx' => $variant, 'species_code' => 'tulip', 'color_code' => 'purple',
        ]);
        $this->postJson($plant, ['idol_idx' => 1])->assertUnprocessable();
        $this->post($plant, ['idol_idx' => 2])->assertRedirect($index);
        $this->get($index)->assertOk()->assertViewHas('topVoted', fn ($rows) => !$rows[0]['affection']['can_plant']);

        $flower = DB::table('fan_garden_flowers')->where('idol_idx', 2)->value('idx');
        $firstFlower = DB::table('fan_garden_flowers')->where('idol_idx', 1)->value('idx');
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => $flower, 'growth_stage' => 1, 'name' => 'Target 2']);
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => $firstFlower, 'growth_stage' => 1, 'name' => 'Target 1']);
        $preview = app(FanGarden::class)->affectionFlowerPreviews(1, [1, 2]);
        $this->assertStringEndsWith('/fan-garden/flowers/test-stage-2.webp', $preview->get(2));
        $this->get($index)->assertOk()->assertSee('fan-garden-seed-preview', false)
            ->assertDontSee('data-garden-seed="'.route('idol.show', ['slug' => 'target-2']).'"', false);
        DB::table('fan_garden_flowers')->where('idx', $flower)->update(['growth_stage' => 6]);
        $this->assertStringEndsWith('/fan-garden/flowers/test-stage-7.webp',
            app(FanGarden::class)->affectionFlowerPreviews(1, [2])->get(2));
        DB::table('fan_garden_flowers')->where('idx', $flower)->update(['growth_stage' => 7]);
        $this->assertStringEndsWith('/fan-garden/flowers/test-stage-7.webp',
            app(FanGarden::class)->affectionFlowerPreviews(1, [2])->get(2));
        DB::table('fan_garden_flowers')->where('idx', $flower)->update(['growth_stage' => 1]);
        DB::table('fan_garden_flowers')->where('idx', $flower)->update([
            'species_code' => 'rose', 'color_code' => 'red', 'rarity_code' => 'rare',
        ]);
        DB::table('fan_garden_flowers')->where('idx', $firstFlower)->update([
            'species_code' => 'hydrangea', 'color_code' => 'blue',
        ]);
        $this->get($index)->assertOk()->assertViewHas('gardenState', fn ($state) =>
            collect($state['items'])->pluck('image')->all() === array_fill(0, 2, \Illuminate\Support\Facades\Storage::disk('public')->url('fan-garden/flowers/common/step1.webp')));

        DB::table('idol_votes')->insert(['member_idx' => 1, 'idol_idx' => 2, 'heart_amount' => 15000]);
        $votes = DB::table('idol_votes')->get()->all();
        DB::table('fan_garden_flowers')->where('idx', $flower)->update(['growth_stage' => 2]);
        $this->get($index)->assertOk()->assertViewHas('gardenState', fn ($state) =>
            str_ends_with(collect($state['items'])->firstWhere('key', 'flower:'.$flower)['image'], '/fan-garden/flowers/test-stage-2.webp')
            && collect($state['items'])->firstWhere('key', 'flower:'.$flower)['width'] === 54
            && collect($state['items'])->firstWhere('key', 'flower:'.$firstFlower)['image'] === \Illuminate\Support\Facades\Storage::disk('public')->url('fan-garden/flowers/common/step1.webp'));

        $this->putJson(route('fan-garden.save', ['member_code' => 'adminCode01']), ['revision' => 2, 'delete_flowers' => [$flower], 'items' => [[
            'key' => 'flower:'.$firstFlower, 'position_x' => 450, 'position_y' => 330, 'flip_x' => false,
        ]]])->assertOk()->assertJsonPath('affection.2.label', '0° / 100°')->assertJsonPath('affection.2.can_plant', true);
        $this->get($index)->assertOk()->assertViewHas('topVoted', fn ($rows) => $rows[0]['affection']['label'] === '0° / 100°' && $rows[0]['affection']['can_plant']);
        $this->post($plant, ['idol_idx' => 2])->assertRedirect($index);
        $this->post($plant, ['idol_idx' => 3])->assertRedirect($index);
        $this->postJson($plant, ['idol_idx' => 4])->assertUnprocessable();
        $this->get($index)->assertOk()->assertViewHas('plantTargets', fn ($targets) => $targets->isEmpty());

        $this->assertDatabaseHas('fan_gardens', ['member_idx' => 1, 'revision' => 5]);
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => $flower, 'replant_vote_baseline' => 15125]);
        $this->assertDatabaseCount('fan_garden_placements', 3);
        $this->assertDatabaseCount('daily_check_ins', 0);
        $this->assertDatabaseCount('heart_histories', 0);
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 70]);
        $this->assertDatabaseHas('members', ['idx' => 2, 'heart_balance' => 90]);
        $this->assertEquals($votes, DB::table('idol_votes')->get()->all());
    }

    public function test_ordinary_member_plants_only_with_enough_votes_through_seed_button(): void
    {
        $this->database();
        $disk = Storage::fake('public');
        $disk->put('fan-garden/flowers/common/step1.webp', 'seed');
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'gardenOwner01', 'nickname' => 'Owner']);
        DB::table('idols')->insert(['idx' => 1, 'slug' => 'vote-target', 'name' => 'Vote Target',
            'english_name' => 'Vote Target', 'type' => 'individual', 'status' => 'active']);
        DB::table('idol_votes')->insert(['member_idx' => 1, 'idol_idx' => 1, 'heart_amount' => 9999]);
        $flower = DB::table('fan_garden_items')->where('item_type', 'flower')->orderBy('idx')->value('idx');
        DB::table('fan_garden_items')->where('item_type', 'flower')->where('idx', '<>', $flower)->update(['is_active' => 0]);
        foreach (range(2, 7) as $stage) {
            $path = "fan-garden/flowers/test-stage-{$stage}.webp";
            $disk->put($path, 'flower');
            DB::table('fan_garden_growth_images')->insert(['item_idx' => $flower, 'growth_stage' => $stage,
                'image_path' => $path, 'display_width' => 50, 'display_height' => 80]);
        }
        $url = route('fan-garden.show', ['member_code' => 'gardenOwner01']);
        $plant = route('fan-garden.plant', ['member_code' => 'gardenOwner01']);
        $this->withSession(['member_idx' => 1])->get($url)->assertOk()
            ->assertSee('form="garden-plant-seed"', false)->assertDontSee('data-garden-plant-form', false)
            ->assertSee('data-garden-edit', false)
            ->assertViewHas('topVoted', fn ($rows) => !$rows[0]['affection']['can_plant']);
        $this->postJson($plant, ['idol_idx' => 1])->assertUnprocessable();
        DB::table('idol_votes')->where('member_idx', 1)->update(['heart_amount' => 10000]);
        $this->get($url)->assertOk()->assertViewHas('topVoted', fn ($rows) => $rows[0]['affection']['can_plant']);
        $this->post($plant, ['idol_idx' => 1])->assertRedirect($url);
        $this->assertDatabaseHas('fan_garden_flowers', ['idol_idx' => 1, 'item_idx' => $flower]);
        $this->postJson($plant, ['idol_idx' => 1])->assertUnprocessable();
    }

    public function test_fan_garden_uses_the_authenticated_members_public_profile_and_balance(): void
    {
        $this->database();
        DB::table('members')->insert([
            'idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Garden Member',
            'country_code' => 'KR', 'heart_balance' => 4312,
        ]);
        $this->activateGarden(1);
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
        DB::table('fan_post_likes')->insert(['fan_post_idx' => 1, 'member_idx' => 1, 'created_at' => now()]);
        $this->withSession(['member_idx' => 1])->get(route('fan-garden.show', ['member_code' => 'memberCode01']))->assertOk()
            ->assertSee('Garden Member')->assertSee('4,312')
            ->assertSee(route('member.fan-posts', ['member_code' => 'memberCode01']))
            ->assertSee('class="member-post-avatar"', false)
            ->assertSee('class="fan-garden-edit-button"', false)
            ->assertSeeInOrder(['Garden Idol 2', 'Garden Idol 1', 'Garden Idol 3'])
            ->assertSee('/group/garden-2')
            ->assertSee(\App\Support\FanPostThumbnail::url('storage/first-representative.jpg'))
            ->assertSee(asset('storage/idol-profile.jpg'))
            ->assertSee('aria-valuemax="100" aria-valuenow="1.3"', false)
            ->assertSee('aria-valuemax="100" aria-valuenow="0.9"', false)
            ->assertDontSee('data-garden-ripe="true"', false)
            ->assertSee('data-garden-ripe="false"', false)
            ->assertSee('images/fan-garden/seeds.webp', false)
            ->assertDontSee('Garden Idol 4')->assertDontSee('Garden Idol 5')
            ->assertDontSee('Garden Idol 6')->assertDontSee('Garden Idol 7')
            ->assertDontSee('data-sign-in-return-url="'.route('fan-garden.index').'"', false);
    }

    protected function activateGarden(int $memberIdx): void
    {
        DB::table('daily_check_ins')->insert(array_map(fn ($days) => [
            'member_idx' => $memberIdx,
            'check_in_date' => now()->subDays($days)->toDateString(),
        ], range(1, 100)));
    }

    public function test_member_can_edit_own_garden_without_check_ins(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('fan_garden_items')->where('idx', 101)->update(['is_flippable' => 1, 'is_rotatable' => 1]);
        $this->withSession(['member_idx' => 1]);
        $show = route('fan-garden.show', ['member_code' => 'memberCode01']);
        $save = route('fan-garden.save', ['member_code' => 'memberCode01']);

        $this->assertDatabaseCount('daily_check_ins', 0);
        $this->get($show)->assertOk()->assertViewHas('canEdit', true)
            ->assertSee('data-can-place="true"', false)->assertSee('data-garden-edit-actions', false);
        $this->putJson($save, ['revision' => 0, 'items' => [$this->placement(10)]])
            ->assertOk()->assertJsonPath('items.0.key', 'item:10');
        $this->putJson($save, ['revision' => 1, 'items' => [[
            ...$this->placement(10, true), 'position_x' => 260, 'scale' => 1.2, 'rotation_angle' => 90,
        ]]])->assertOk()->assertJsonPath('items.0.flip_x', true)
            ->assertJsonPath('items.0.rotation_angle', 90)->assertJsonPath('items.0.scale', 1.2);
        $this->putJson($save, ['revision' => 2, 'items' => []])->assertOk()->assertJsonCount(0, 'items');
        $this->putJson(route('fan-garden.save', ['member_code' => 'memberCode02']),
            ['revision' => 0, 'items' => [$this->placement(12)]])->assertForbidden();
    }

    public function test_impersonated_dummy_edits_as_owner_without_admin_privileges_and_can_return(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('fan_garden_items')->where('idx', 101)->update(['is_flippable' => 1, 'is_rotatable' => 1]);
        DB::table('members')->insert([
            ['idx' => 3, 'member_code' => 'adminCode03', 'nickname' => 'Admin', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 4, 'member_code' => 'dummyCode04', 'nickname' => 'Dummy', 'member_level' => 1, 'is_dummy' => 1],
        ]);
        DB::table('fan_garden_inventory')->insert([
            'idx' => 14, 'member_idx' => 4, 'item_idx' => 101, 'acquisition_type' => 'grant',
        ]);
        $this->withSession(['member_idx' => 3]);
        $this->post(route('admin.members.impersonate', ['idx' => 4]), ['confirmed' => 1])->assertRedirect();

        $show = route('fan-garden.show', ['member_code' => 'dummyCode04']);
        $save = route('fan-garden.save', ['member_code' => 'dummyCode04']);
        $this->get($show)->assertOk()->assertViewHas('isOwner', true)->assertViewHas('canEdit', true)
            ->assertViewHas('canTestPlanting', false)->assertSee('data-can-place="true"', false)
            ->assertSee('data-garden-edit-actions', false);
        $this->get(route('admin.members.index'))->assertForbidden();
        $this->putJson($save, ['revision' => 0, 'items' => [$this->placement(14)]])
            ->assertOk()->assertJsonPath('items.0.key', 'item:14');
        $this->putJson($save, ['revision' => 1, 'items' => [[
            ...$this->placement(14, true), 'position_x' => 260, 'scale' => 1.2, 'rotation_angle' => 90,
        ]]])->assertOk()->assertJsonPath('items.0.flip_x', true)
            ->assertJsonPath('items.0.rotation_angle', 90)->assertJsonPath('items.0.scale', 1.2);
        $this->putJson($save, ['revision' => 2, 'items' => []])->assertOk()->assertJsonCount(0, 'items');
        $disk = Storage::fake('public');
        $disk->put('fan-garden/flowers/common/step1.webp', 'seed');
        $flower = DB::table('fan_garden_items')->where('item_type', 'flower')->orderBy('idx')->value('idx');
        DB::table('fan_garden_items')->where('item_type', 'flower')->where('idx', '<>', $flower)->update(['is_active' => 0]);
        foreach (range(2, 7) as $stage) {
            $path = "fan-garden/flowers/impersonated-stage-{$stage}.webp";
            $disk->put($path, 'flower');
            DB::table('fan_garden_growth_images')->insert([
                'item_idx' => $flower, 'growth_stage' => $stage, 'image_path' => $path,
                'display_width' => 50, 'display_height' => 80,
            ]);
        }
        DB::table('idols')->insert(['idx' => 1, 'slug' => 'dummy-vote-target', 'name' => 'Vote Target',
            'english_name' => 'Vote Target', 'type' => 'individual', 'status' => 'active']);
        $plant = route('fan-garden.plant', ['member_code' => 'dummyCode04']);
        $this->postJson($plant, ['idol_idx' => 1])->assertUnprocessable();
        DB::table('idol_votes')->insert(['member_idx' => 4, 'idol_idx' => 1, 'heart_amount' => 10000]);
        $this->post($plant, ['idol_idx' => 1])->assertRedirect($show);
        $this->assertDatabaseHas('fan_garden_flowers', ['idol_idx' => 1, 'item_idx' => $flower]);
        $planted = DB::table('fan_garden_placements')->whereNotNull('flower_idx')->first();
        $revision = DB::table('fan_gardens')->where('member_idx', 4)->value('revision');
        $this->putJson($save, ['revision' => $revision, 'items' => [[
            'key' => 'flower:'.$planted->flower_idx, 'position_x' => (float) $planted->position_x + 10,
            'position_y' => (float) $planted->position_y, 'flip_x' => false,
        ]]])->assertOk();
        $this->assertDatabaseHas('fan_garden_placements', [
            'flower_idx' => $planted->flower_idx, 'position_x' => (float) $planted->position_x + 10,
        ]);
        $this->putJson(route('fan-garden.save', ['member_code' => 'memberCode01']),
            ['revision' => 0, 'items' => [$this->placement(10)]])->assertForbidden();
        $this->assertDatabaseHas('admin_activity_logs', ['actor_member_idx' => 3, 'action' => 'member_impersonation_started']);
        $this->assertDatabaseMissing('admin_activity_logs', ['actor_member_idx' => 3, 'action' => 'fan_garden_saved']);
        $this->post(route('impersonation.end'))->assertRedirect(route('admin.members.index'))
            ->assertSessionHas('member_idx', 3)->assertSessionMissing('impersonator_member_idx');
        $this->assertDatabaseHas('admin_activity_logs', ['actor_member_idx' => 3, 'action' => 'member_impersonation_ended']);
    }

    public function test_impersonated_regular_member_uses_own_garden_permissions(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('members')->insert([
            'idx' => 3, 'member_code' => 'adminCode03', 'nickname' => 'Admin',
            'member_level' => 10, 'is_dummy' => 0,
        ]);
        $this->withSession(['member_idx' => 3]);
        $this->post(route('admin.members.impersonate', ['idx' => 1]), ['confirmed' => 1])->assertRedirect();
        $this->get(route('fan-garden.index'))
            ->assertRedirect(route('fan-garden.show', ['member_code' => 'memberCode01']));
        $this->get(route('fan-garden.show', ['member_code' => 'memberCode01']))
            ->assertOk()->assertViewHas('isOwner', true)->assertViewHas('canEdit', true)
            ->assertViewHas('canTestPlanting', false)->assertSee('data-can-place="true"', false);
        $this->putJson(route('fan-garden.save', ['member_code' => 'memberCode01']),
            ['revision' => 0, 'items' => [$this->placement(10)]])->assertOk();
        $this->putJson(route('fan-garden.save', ['member_code' => 'memberCode02']),
            ['revision' => 0, 'items' => [$this->placement(12)]])->assertForbidden();
        $this->post(route('impersonation.end'))->assertRedirect(route('admin.members.index'))
            ->assertSessionHas('member_idx', 3);
    }

    public function test_owned_item_can_be_placed_retrieved_and_placed_again_without_losing_inventory(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        $this->withSession(['member_idx' => 1]);

        $this->putJson($url, ['revision' => 0, 'items' => [$this->placement(10), $this->placement(11)]])
            ->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('inventory_count', 3);
        $acquiredAt = DB::table('fan_garden_inventory')->where('idx', 10)->value('acquired_at');
        $expiresAt = DB::table('fan_garden_inventory')->where('idx', 10)->value('expires_at');
        $this->putJson($url, ['revision' => 1, 'items' => [$this->placement(11)]])
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.key', 'item:11')
            ->assertJsonPath('inventory_count', 3)
            ->assertJsonPath('inventory.0.acquired_at', (string) $acquiredAt);
        $this->assertDatabaseMissing('fan_garden_placements', ['inventory_idx' => 10]);
        $this->assertDatabaseHas('fan_garden_inventory', ['idx' => 10, 'member_idx' => 1, 'deleted_at' => null]);
        $this->assertSame($expiresAt, DB::table('fan_garden_inventory')->where('idx', 10)->value('expires_at'));
        $this->assertSame($acquiredAt, DB::table('fan_garden_inventory')->where('idx', 10)->value('acquired_at'));
        $this->putJson($url, ['revision' => 2, 'items' => [$this->placement(11), $this->placement(10)]])
            ->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('inventory_count', 3);
        $this->assertDatabaseHas('fan_garden_placements', ['inventory_idx' => 10]);
        $this->assertSame($expiresAt, DB::table('fan_garden_inventory')->where('idx', 10)->value('expires_at'));
        $this->assertSame(0, DB::table('fan_garden_item_transactions')->where('transaction_type', 'refund')->count());
    }

    public function test_editor_activates_on_save_and_preserves_ownership_and_revision(): void
    {
        $this->database();
        $this->editorFixtures();
        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        $first = $this->placement(10);
        $second = $this->placement(11, true);
        $this->putJson($url, ['revision' => 0, 'items' => [$first]])->assertForbidden();
        $this->withSession(['member_idx' => 1])->get(route('fan-garden.show', ['member_code' => 'memberCode01']))
            ->assertOk()->assertSee('data-can-place="true"', false)->assertSee('data-garden-edit', false);
        $this->activateGarden(1);
        $this->get(route('fan-garden.show', ['member_code' => 'memberCode01']))->assertOk()->assertSee('data-garden-state', false);
        $this->assertNull(DB::table('fan_garden_inventory')->where('idx', 10)->value('activated_at'));
        $this->assertSame(0, DB::table('fan_gardens')->count());

        $this->putJson($url, ['revision' => 0, 'items' => [$first, $first]])->assertUnprocessable();
        $this->putJson($url, ['revision' => 0, 'items' => [$first, $this->placement(12)]])->assertUnprocessable();
        $this->assertSame(0, DB::table('fan_garden_placements')->count());
        $this->assertNull(DB::table('fan_garden_inventory')->where('idx', 10)->value('activated_at'));

        $this->putJson($url, ['revision' => 0, 'items' => [$first, $second]])->assertOk()
            ->assertJsonPath('revision', 1)->assertJsonPath('items.0.width', 68)->assertJsonPath('items.0.height', 57)
            ->assertJsonPath('items.1.flip_x', true)->assertJsonPath('items.1.z_index', 1);
        $expires = DB::table('fan_garden_inventory')->where('idx', 10)->value('expires_at');
        $this->assertNotNull($expires);
        $this->assertNull(DB::table('fan_garden_inventory')->where('idx', 11)->value('expires_at'));
        $this->putJson($url, ['revision' => 0, 'items' => []])->assertConflict();
        $this->putJson($url, ['revision' => 1, 'items' => [$first], 'delete_items' => [12]])->assertUnprocessable();
        $this->assertSame(2, DB::table('fan_garden_placements')->count());

        $this->putJson($url, ['revision' => 1, 'items' => [$second]])->assertOk()->assertJsonPath('revision', 2)
            ->assertJsonCount(3, 'inventory');
        $this->assertDatabaseHas('fan_garden_inventory', ['idx' => 10, 'member_idx' => 1, 'expires_at' => $expires, 'deleted_at' => null]);
        $this->putJson($url, ['revision' => 2, 'items' => [$second, $first]])->assertOk();
        $this->assertSame($expires, DB::table('fan_garden_inventory')->where('idx', 10)->value('expires_at'));
        $this->get(route('fan-garden.show', ['member_code' => 'memberCode01']))->assertOk()->assertSee('left: 200.125px', false);
        $this->putJson($url, ['revision' => 3, 'items' => [$second], 'delete_items' => [10]])->assertOk();
        $this->assertDatabaseMissing('fan_garden_placements', ['inventory_idx' => 10]);
        $this->assertNotNull(DB::table('fan_garden_inventory')->where('idx', 10)->value('deleted_at'));
        $this->assertDatabaseHas('fan_garden_item_transactions', ['operation_key' => 'fan_garden:delete:10', 'actor_member_idx' => 1, 'heart_amount' => 0]);
        $this->putJson($url, ['revision' => 4, 'items' => [$first]])->assertUnprocessable();
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 500]);
        $this->assertSame(0, DB::table('heart_histories')->count());
    }

    public function test_shop_purchases_are_private_idempotent_and_activate_only_on_save(): void
    {
        $this->freezeTime();
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        DB::table('fan_garden_items')->where('idx', 101)->update([
            'is_active' => 1, 'is_on_sale' => 1, 'heart_price' => 120, 'duration_days' => 7,
        ]);
        DB::table('fan_garden_items')->where('idx', 101)->update(['product_name' => 'Original pot']);
        DB::table('fan_garden_item_translations')->insert([
            ['item_idx' => 101, 'language_code' => 'en', 'name' => 'English pot'],
            ['item_idx' => 101, 'language_code' => 'ja', 'name' => 'Japanese pot'],
            ['item_idx' => 101, 'language_code' => 'vi', 'name' => ''],
        ]);
        $purchase = route('fan-garden.purchase');
        $garden = route('fan-garden.show', ['member_code' => 'memberCode01']);
        $data = ['item_id' => 101, 'price' => 120, 'duration_days' => 7, 'request_key' => str_repeat('a', 32)];

        foreach (['ja' => 'Japanese pot', 'vi' => 'English pot'] as $locale => $name) {
            $this->withSession(['locale' => $locale])->get($garden)->assertOk()->assertSee($name);
        }
        DB::table('fan_garden_item_translations')->where(['item_idx' => 101, 'language_code' => 'en'])->update(['name' => '']);
        $this->withSession(['locale' => 'vi'])->get($garden)->assertOk()->assertSee('Original pot');
        $this->withSession(['locale' => 'ja']);
        $this->get($garden)->assertOk()->assertViewHas('shopItems', fn ($items) => $items->pluck('id')->all() === [101])
            ->assertViewHas('shopBalance', null)->assertDontSee('data-shop-balance', false);
        $this->postJson($purchase, $data)->assertUnauthorized();
        $this->withSession(['member_idx' => 2])->get($garden)->assertOk()->assertViewHas('shopBalance', 900)
            ->assertViewHas('gardenState', fn ($state) => !isset($state['inventory']));
        $this->withSession(['member_idx' => 1]);
        $this->postJson($purchase, array_replace($data, ['price' => 1]))->assertConflict();
        $this->postJson($purchase, array_replace($data, ['duration_days' => 2]))->assertConflict();
        $this->postJson($purchase, array_replace($data, ['item_id' => 102]))->assertConflict();
        $this->assertDatabaseCount('heart_histories', 0);

        $id = $this->postJson($purchase, $data)->assertOk()->assertJsonPath('balance', 380)
            ->assertJsonPath('stock.sales_limit', 0)->assertJsonPath('stock.remaining_quantity', null)
            ->assertJsonPath('inventory_item.name', 'Japanese pot')->assertJsonPath('inventory_item.duration_days', 7)->assertJsonPath('inventory_item.activated', false)
            ->json('inventory_item.id');
        $firstExpiry = DB::table('fan_garden_inventory')->where('idx', $id)->value('expires_at');
        $this->assertSame(7, (int) round(now('UTC')->diffInDays(\Illuminate\Support\Carbon::parse($firstExpiry, 'UTC'))));
        $this->assertDatabaseMissing('fan_garden_placements', ['inventory_idx' => $id]);
        $this->assertDatabaseHas('heart_histories', ['member_idx' => 1, 'amount' => -120, 'reason' => 'fan_garden_purchase']);
        $this->assertDatabaseHas('fan_garden_item_transactions', [
            'member_idx' => 1, 'inventory_idx' => $id, 'heart_amount' => 120, 'heart_history_idx' => 1,
        ]);
        DB::table('fan_garden_items')->where('idx', 101)->update(['duration_days' => 1, 'is_on_sale' => 0]);
        $this->postJson($purchase, $data)->assertOk()->assertJsonPath('balance', 380)->assertJsonPath('inventory_item.id', $id);
        DB::table('fan_garden_items')->where('idx', 101)->update(['is_on_sale' => 1, 'duration_days' => 7]);
        $secondId = $this->postJson($purchase, array_replace($data, ['request_key' => str_repeat('b', 32)]))
            ->assertOk()->assertJsonPath('balance', 260)->json('inventory_item.id');
        $this->assertNotSame($id, $secondId);
        $this->assertDatabaseCount('heart_histories', 2);

        DB::table('members')->where('idx', 1)->update(['heart_balance' => -1]);
        $this->postJson($purchase, array_replace($data, ['request_key' => str_repeat('c', 32)]))->assertUnprocessable();
        $this->assertDatabaseCount('heart_histories', 2);
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => -1]);
        $this->putJson($garden, ['revision' => 0, 'items' => [$this->placement($id)]])->assertOk();
        $this->assertNotNull(DB::table('fan_garden_inventory')->where('idx', $id)->value('activated_at'));
        $this->assertDatabaseHas('fan_garden_inventory', ['idx' => $secondId, 'activated_at' => null, 'expires_at' => $firstExpiry]);
    }

    public function test_late_purchase_failure_rolls_back_the_debit_and_inventory(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('fan_garden_items')->where('idx', 101)->update(['is_active' => 1, 'is_on_sale' => 1, 'heart_price' => 100]);
        DB::unprepared("CREATE TRIGGER reject_purchase BEFORE INSERT ON fan_garden_item_transactions BEGIN SELECT RAISE(ABORT, 'test failure'); END");

        $this->withSession(['member_idx' => 1])->postJson(route('fan-garden.purchase'), [
            'item_id' => 101, 'price' => 100, 'duration_days' => null, 'request_key' => str_repeat('a', 32),
        ])->assertServerError();
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 500]);
        $this->assertDatabaseCount('heart_histories', 0);
        $this->assertDatabaseMissing('fan_garden_inventory', ['acquisition_type' => 'purchase']);
    }

    public function test_sales_limit_counts_only_successful_purchases_and_survives_inventory_deletion(): void
    {
        $this->database();
        $this->editorFixtures();
        $item = DB::table('fan_garden_items')->where('idx', 101);
        $item->update(['sales_limit' => 1, 'is_active' => 1, 'is_on_sale' => 1, 'heart_price' => 120]);
        $url = route('fan-garden.purchase');
        $stock = route('fan-garden.shop.stock');
        $first = ['item_id' => 101, 'price' => 120, 'duration_days' => null, 'request_key' => str_repeat('a', 32)];
        $next = array_replace($first, ['request_key' => str_repeat('b', 32)]);

        $this->getJson($stock)->assertOk()->assertJsonPath('101.remaining_quantity', 1);
        $this->withSession(['member_idx' => 1]);
        $id = $this->postJson($url, $first)->assertOk()->assertJsonPath('stock.remaining_quantity', 0)->json('inventory_item.id');
        $this->postJson($url, $first)->assertOk()->assertJsonPath('inventory_item.id', $id)->assertJsonPath('stock.remaining_quantity', 0);
        $this->postJson($url, $next)->assertConflict()->assertJsonPath('stock.remaining_quantity', 0);
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 380]);
        $this->assertDatabaseCount('heart_histories', 1);
        $this->assertDatabaseCount('fan_garden_item_transactions', 1);

        DB::table('fan_garden_inventory')->where('idx', $id)->update(['deleted_at' => now(), 'expired_at' => now()]);
        $this->getJson($stock)->assertJsonPath('101.remaining_quantity', 0);
        $this->get(route('fan-garden.show', ['member_code' => 'memberCode01']))->assertOk()
            ->assertSee('0 / 1')->assertSee(__('fan_garden.shop_sold_out'));
        $item->update(['sales_limit' => 2]);
        $this->getJson($stock)->assertJsonPath('101.remaining_quantity', 1);
        $this->postJson($url, $next)->assertOk()->assertJsonPath('stock.remaining_quantity', 0);
        $item->update(['sales_limit' => 0]);
        $this->postJson($url, array_replace($next, ['request_key' => str_repeat('c', 32)]))
            ->assertOk()->assertJsonPath('stock.sales_limit', 0)->assertJsonPath('stock.remaining_quantity', null);
        $this->assertDatabaseCount('fan_garden_item_transactions', 3);
    }

    public function test_admin_refund_revokes_only_the_purchased_instance_and_restores_stock(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('members')->insert([
            ['idx' => 3, 'member_code' => 'refundAdmin03', 'nickname' => '관리자', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 4, 'member_code' => 'refundDummy04', 'nickname' => '더미', 'member_level' => 10, 'is_dummy' => 1],
        ]);
        DB::table('fan_garden_items')->where('idx', 101)->update([
            'is_active' => 1, 'is_on_sale' => 1, 'heart_price' => 120, 'sales_limit' => 2,
        ]);
        $garden = DB::table('fan_gardens')->insertGetId(['member_idx' => 1]);
        $service = app(FanGarden::class);
        $first = $service->purchase(1, 101, 120, null, str_repeat('a', 32))['inventory_item']['id'];
        $second = $service->purchase(1, 101, 120, null, str_repeat('b', 32))['inventory_item']['id'];
        $this->assertNotSame($first, $second);
        DB::table('fan_garden_placements')->insert(['garden_idx' => $garden, 'inventory_idx' => $first,
            'position_x' => 200, 'position_y' => 200, 'z_index' => 0]);
        $purchase = DB::table('fan_garden_item_transactions')->where('inventory_idx', $first)->where('acquisition_reason', 'purchase')->first();
        $url = route('admin.fan-garden-sales.refund', $purchase->idx);
        $this->withSession(['member_idx' => 2])->postJson($url, ['reason' => '일반 회원 요청'])->assertForbidden();
        $this->withSession(['member_idx' => 4])->postJson($url, ['reason' => '시험 환불'])->assertForbidden();
        $this->withSession(['member_idx' => 3])->postJson($url, ['reason' => ' '])->assertUnprocessable();
        DB::table('fan_garden_items')->where('idx', 101)->update(['heart_price' => 999]);
        $this->postJson($url, ['reason' => '중복 구매 정정'])->assertRedirect();

        $this->assertDatabaseHas('fan_garden_item_refunds', ['purchase_transaction_idx' => $purchase->idx,
            'inventory_idx' => $first, 'heart_amount' => 120, 'administrator_idx' => 3, 'reason' => '중복 구매 정정']);
        $this->assertDatabaseHas('heart_histories', ['member_idx' => 1, 'amount' => 120,
            'reason' => 'fan_garden_refund', 'operation_key' => 'fan_garden:refund:'.$purchase->idx]);
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 380]);
        $this->assertDatabaseMissing('fan_garden_placements', ['inventory_idx' => $first]);
        $this->assertNotNull(DB::table('fan_garden_inventory')->where('idx', $first)->value('deleted_at'));
        $this->assertNull(DB::table('fan_garden_inventory')->where('idx', $second)->value('deleted_at'));
        $this->assertDatabaseHas('fan_garden_item_transactions', ['idx' => $purchase->idx, 'inventory_idx' => $first]);
        $this->assertSame(1, FanGarden::successfulSales()->where('item_idx', 101)->count());
        $this->assertSame(1, $service->shopStock()->get(101)['remaining_quantity']);
        $this->postJson($url, ['reason' => '두 번째 환불'])->assertUnprocessable();
        $this->assertDatabaseCount('fan_garden_item_refunds', 1);
        $this->get(route('admin.fan-garden-sales.index', ['period' => 'all']))->assertOk()
            ->assertViewHas('summary', fn ($summary) => (int) $summary->hearts === 120
                && (int) $summary->items === 1 && (int) $summary->buyers === 1
                && (int) $summary->refunded_hearts === 120 && (int) $summary->refund_count === 1)
            ->assertSee('환불 완료');
        $this->get(route('admin.fan-garden-sales.index', ['period' => 'all', 'status' => 'refunded']))
            ->assertOk()->assertViewHas('sales', fn ($sales) => $sales->total() === 1);
        $this->get(route('admin.fan-garden-sales.index', ['period' => 'all', 'status' => 'normal']))
            ->assertOk()->assertViewHas('sales', fn ($sales) => $sales->total() === 1);
        DB::table('fan_garden_items')->where('idx', 101)->update(['heart_price' => 120]);
        $third = $service->purchase(1, 101, 120, null, str_repeat('c', 32))['inventory_item']['id'];
        $this->assertNotSame($second, $third);
        $this->assertSame(2, FanGarden::successfulSales()->where('item_idx', 101)->count());
    }

    public function test_refund_handles_expired_deleted_and_ambiguous_purchase_links(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('members')->insert(['idx' => 3, 'member_code' => 'refundAdmin03', 'nickname' => '관리자', 'member_level' => 10]);
        DB::table('fan_garden_items')->where('idx', 101)->update([
            'is_active' => 1, 'is_on_sale' => 1, 'heart_price' => 50, 'duration_days' => 1,
        ]);
        $service = app(FanGarden::class);
        $ids = [];
        foreach (['a', 'b', 'c', 'd'] as $key) {
            $ids[] = $service->purchase(1, 101, 50, 1, str_repeat($key, 32))['inventory_item']['id'];
        }
        DB::table('fan_garden_inventory')->where('idx', $ids[0])->update(['expired_at' => now('UTC'), 'expires_at' => now('UTC')->subDay()]);
        DB::table('fan_garden_inventory')->where('idx', $ids[1])->update(['deleted_at' => now('UTC')]);
        DB::table('fan_garden_item_transactions')->where('inventory_idx', $ids[2])->where('acquisition_reason', 'purchase')
            ->update(['inventory_idx' => null]);
        $this->withSession(['member_idx' => 3]);
        $this->get(route('admin.fan-garden-sales.index', ['period' => 'all']))->assertOk()
            ->assertSee('소유품 연결 확인 필요')->assertSee('기간 만료')->assertSee('회원 삭제');
        $expiredPurchase = DB::table('fan_garden_item_transactions')->where('inventory_idx', $ids[0])
            ->where('acquisition_reason', 'purchase')->value('idx');
        $this->postJson(route('admin.fan-garden-sales.refund', $expiredPurchase), ['reason' => 'Expired purchase refund'])->assertRedirect();
        $deletedPurchase = DB::table('fan_garden_item_transactions')->where('inventory_idx', $ids[1])
            ->where('acquisition_reason', 'purchase')->value('idx');
        $this->postJson(route('admin.fan-garden-sales.refund', $deletedPurchase), ['reason' => 'Deleted inventory refund'])->assertUnprocessable();
        $ambiguous = DB::table('fan_garden_item_transactions')->where('operation_key', 'fan_garden:purchase:1:'.str_repeat('c', 32))->value('idx');
        $this->postJson(route('admin.fan-garden-sales.refund', $ambiguous), ['reason' => '연결 없는 구매'])->assertUnprocessable();
        DB::table('fan_garden_item_transactions')->insert([
            'member_idx' => 1, 'item_idx' => 101, 'inventory_idx' => $ids[3],
            'transaction_type' => 'acquire', 'acquisition_reason' => 'welcome', 'operation_key' => 'ambiguous-acquire',
        ]);
        $duplicate = DB::table('fan_garden_item_transactions')->where('operation_key', 'fan_garden:purchase:1:'.str_repeat('d', 32))->value('idx');
        $this->postJson(route('admin.fan-garden-sales.refund', $duplicate), ['reason' => '중복 연결'])->assertUnprocessable();
        $this->assertDatabaseCount('fan_garden_item_refunds', 1);
        $this->assertNull(DB::table('fan_garden_inventory')->where('idx', $ids[3])->value('deleted_at'));
    }

    public function test_refund_removes_the_exact_active_background_and_keeps_other_ownership(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('members')->insert(['idx' => 3, 'member_code' => 'refundAdmin03', 'nickname' => '관리자', 'member_level' => 10]);
        DB::table('fan_garden_items')->where('idx', 102)->update([
            'is_active' => 1, 'is_on_sale' => 1, 'heart_price' => 40,
        ]);
        $service = app(FanGarden::class);
        $inventoryIdx = $service->purchase(1, 102, 40, null, str_repeat('e', 32))['inventory_item']['id'];
        $gardenIdx = DB::table('fan_gardens')->insertGetId(['member_idx' => 1, 'background_inventory_idx' => $inventoryIdx]);
        $purchaseIdx = DB::table('fan_garden_item_transactions')->where('inventory_idx', $inventoryIdx)
            ->where('acquisition_reason', 'purchase')->value('idx');
        $this->withSession(['member_idx' => 3])->postJson(route('admin.fan-garden-sales.refund', $purchaseIdx),
            ['reason' => '배경 환불'])->assertRedirect();
        $this->assertDatabaseHas('fan_gardens', ['idx' => $gardenIdx, 'background_inventory_idx' => null, 'revision' => 1]);
        $this->assertDatabaseHas('fan_garden_inventory', ['idx' => 13, 'deleted_at' => null]);
        $this->assertNotNull(DB::table('fan_garden_inventory')->where('idx', $inventoryIdx)->value('deleted_at'));
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 500]);
    }

    public function test_refund_failure_rolls_back_inventory_placement_and_heart_credit(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('members')->insert(['idx' => 3, 'member_code' => 'refundAdmin03', 'nickname' => '관리자', 'member_level' => 10]);
        DB::table('fan_garden_items')->where('idx', 101)->update(['is_active' => 1, 'is_on_sale' => 1, 'heart_price' => 50]);
        $inventoryIdx = app(FanGarden::class)->purchase(1, 101, 50, null, str_repeat('f', 32))['inventory_item']['id'];
        $gardenIdx = DB::table('fan_gardens')->insertGetId(['member_idx' => 1]);
        DB::table('fan_garden_placements')->insert(['garden_idx' => $gardenIdx, 'inventory_idx' => $inventoryIdx,
            'position_x' => 200, 'position_y' => 200, 'z_index' => 0]);
        $purchaseIdx = DB::table('fan_garden_item_transactions')->where('inventory_idx', $inventoryIdx)
            ->where('acquisition_reason', 'purchase')->value('idx');
        DB::unprepared("CREATE TRIGGER reject_refund BEFORE INSERT ON fan_garden_item_refunds BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $this->withSession(['member_idx' => 3])->postJson(route('admin.fan-garden-sales.refund', $purchaseIdx),
            ['reason' => '실패 검증'])->assertStatus(500);
        $this->assertDatabaseHas('fan_garden_placements', ['inventory_idx' => $inventoryIdx]);
        $this->assertNull(DB::table('fan_garden_inventory')->where('idx', $inventoryIdx)->value('deleted_at'));
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 450]);
        $this->assertDatabaseCount('heart_histories', 1);
        $this->assertDatabaseCount('fan_garden_item_refunds', 0);
    }

    public function test_admin_only_shop_purchases_keep_test_identity_and_do_not_use_public_stock(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('members')->where('idx', 1)->update(['member_level' => 10]);
        DB::table('members')->insert(['idx' => 3, 'member_code' => 'dummyAdmin03', 'nickname' => 'Dummy',
            'member_level' => 10, 'is_dummy' => 1, 'heart_balance' => 500]);
        $item = DB::table('fan_garden_items')->where('idx', 101);
        $item->update(['is_admin_only' => 1, 'sales_limit' => 1, 'is_active' => 1, 'is_on_sale' => 1,
            'heart_price' => 120, 'duration_days' => 2]);
        $url = route('fan-garden.purchase');
        $stock = route('fan-garden.shop.stock');
        $garden = route('fan-garden.show', 'memberCode01');
        $data = ['item_id' => 101, 'price' => 120, 'duration_days' => 2, 'request_key' => str_repeat('a', 32)];

        $this->get($garden)->assertOk()->assertDontSee('data-shop-item="101"', false);
        $this->getJson($stock)->assertOk()->assertJsonMissingPath('101');
        $this->postJson($url, $data)->assertUnauthorized();
        foreach ([2, 3] as $memberIdx) {
            $this->withSession(['member_idx' => $memberIdx])->get($garden)->assertOk()->assertDontSee('data-shop-item="101"', false);
            $this->getJson($stock)->assertOk()->assertJsonMissingPath('101');
            $this->postJson($url, $data)->assertConflict();
        }
        $this->assertDatabaseCount('heart_histories', 0);

        $this->withSession(['member_idx' => 1])->get($garden)->assertOk()->assertSee('data-shop-item="101"', false);
        $this->getJson($stock)->assertJsonPath('101.sales_limit', 0);
        $id = $this->postJson($url, $data)->assertOk()->assertJsonPath('balance', 380)
            ->assertJsonPath('inventory_item.duration_days', 2)->assertJsonPath('inventory_item.activated', false)->json('inventory_item.id');
        $this->postJson($url, $data)->assertOk()->assertJsonPath('inventory_item.id', $id);
        $this->postJson($url, array_replace($data, ['request_key' => str_repeat('b', 32)]))
            ->assertOk()->assertJsonPath('balance', 260)->assertJsonPath('stock.remaining_quantity', null);
        $this->assertSame(0, \App\Support\FanGarden::successfulSales()->count());
        $this->assertSame(2, DB::table('fan_garden_item_transactions')->where('acquisition_reason', 'admin_test_purchase')->count());
        $this->putJson($garden, ['revision' => 0, 'items' => [$this->placement($id)]])->assertOk();
        $this->travel(3)->days();
        try {
            $this->assertSame(2, app(\App\Support\FanGarden::class)->expire());
            $this->assertNotNull(DB::table('fan_garden_inventory')->where('idx', $id)->value('expired_at'));
        } finally {
            $this->travelBack();
        }

        $item->update(['is_admin_only' => 0]);
        $this->withSession(['member_idx' => 2])->getJson($stock)->assertJsonPath('101.remaining_quantity', 1);
        $this->postJson($url, $data)->assertOk()->assertJsonPath('stock.remaining_quantity', 0);
        $this->assertSame(1, \App\Support\FanGarden::successfulSales()->count());

        $item->update(['sales_limit' => 2]);
        $this->withSession(['member_idx' => 1])->postJson($url, array_replace($data, ['request_key' => str_repeat('c', 32)]))
            ->assertOk()->assertJsonPath('stock.remaining_quantity', 0);
        $this->assertSame(2, \App\Support\FanGarden::successfulSales()->count());
        $this->assertSame(2, DB::table('fan_garden_item_transactions')->where('acquisition_reason', 'admin_test_purchase')->count());
    }

    public function test_owned_inventory_is_private_and_keeps_instance_duration_snapshots(): void
    {
        $this->database();
        $this->editorFixtures();
        $url = route('fan-garden.show', ['member_code' => 'memberCode01']);
        $this->get($url)->assertOk()->assertDontSee('data-garden-inventory-dialog', false)
            ->assertViewHas('gardenState', fn ($state) => !isset($state['inventory']));
        $this->withSession(['member_idx' => 2])->get($url)->assertOk()
            ->assertDontSee('data-garden-inventory-dialog', false);
        $this->withSession(['member_idx' => 1])->get($url)->assertOk()
            ->assertSee('data-garden-inventory-dialog', false)
            ->assertSee('data-garden-edit', false)
            ->assertViewHas('inventoryCategories', fn ($labels) => array_keys($labels) === config('fan_garden.product_categories'))
            ->assertViewHas('gardenState', function ($state) {
                $items = collect($state['inventory'])->keyBy('id');
                return $items->keys()->sort()->values()->all() === [10, 11, 13]
                    && $items[10]['category'] === 'accessories'
                    && $items[10]['duration_days'] === 3
                    && !$items[10]['activated']
                    && $items[11]['duration_days'] === null;
            });
        DB::table('fan_garden_items')->where('idx', 101)->update(['is_on_sale' => 0, 'is_active' => 0]);
        $this->get($url)->assertViewHas('gardenState', fn ($state) => count($state['inventory']) === 3);
        $this->assertDatabaseCount('fan_garden_placements', 0);
    }

    public function test_general_category_filters_use_ten_translated_codes_in_order(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('fan_garden_items')->where('idx', 101)->update([
            'category_code' => 'legacy_unknown', 'is_on_sale' => 1, 'is_active' => 1,
        ]);
        DB::table('fan_garden_items')->where('idx', 102)->update([
            'category_code' => 'others', 'is_on_sale' => 1, 'is_active' => 1,
        ]);

        $this->assertSame(['furniture', 'accessories', 'buildings', 'animals', 'plants',
            'backgrounds', 'effects', 'people', 'seasonal', 'others'], config('fan_garden.product_categories'));
        $this->withSession(['member_idx' => 1, 'locale' => 'ja'])
            ->get(route('fan-garden.show', ['member_code' => 'memberCode01']))->assertOk()
            ->assertViewHas('shopCategories', fn ($labels) => array_keys($labels->all()) === config('fan_garden.product_categories')
                && $labels['accessories'] === __('fan_garden.category_accessories', [], 'ja'))
            ->assertViewHas('inventoryCategories', fn ($labels) =>
                $labels['furniture'] === __('fan_garden.category_furniture', [], 'ja')
                && $labels['others'] === __('fan_garden.category_others', [], 'ja') && !isset($labels['flowers']))
            ->assertViewHas('shopItems', fn ($items) => $items->firstWhere('id', 101)['category'] === 'others')
            ->assertViewHas('gardenState', fn ($state) => collect($state['inventory'])->firstWhere('id', 10)['category'] === 'others')
            ->assertSeeInOrder(['value="price_asc"', 'value="price_desc"', 'value="release" selected'], false)
            ->assertDontSee('value="seasonal"', false);
        $this->assertDatabaseHas('fan_garden_items', ['idx' => 102, 'category_code' => 'others']);
        $this->assertDatabaseHas('fan_garden_items', ['idx' => 101, 'category_code' => 'legacy_unknown']);
    }

    public function test_new_owned_placement_requires_an_image_and_cannot_duplicate_an_instance(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        DB::table('fan_garden_items')->insert([
            'idx' => 104, 'item_code' => 'test-missing-image', 'category_code' => 'accessories',
            'item_type' => 'placeable', 'image_path' => '', 'display_width' => 50, 'display_height' => 50,
        ]);
        DB::table('fan_garden_inventory')->insert([
            'idx' => 14, 'member_idx' => 1, 'item_idx' => 104, 'acquisition_type' => 'grant',
            'duration_days' => null,
        ]);
        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        $this->withSession(['member_idx' => 1])->putJson($url, [
            'revision' => 0, 'items' => [$this->placement(14)],
        ])->assertUnprocessable();
        $this->putJson($url, [
            'revision' => 0, 'items' => [$this->placement(10), $this->placement(10)],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('fan_garden_placements', 0);
        $this->assertNull(DB::table('fan_garden_inventory')->where('idx', 10)->value('activated_at'));
    }

    public function test_expiration_falls_back_without_moving_the_flower_and_is_idempotent(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        DB::table('idols')->insert(['idx' => 1, 'status' => 'active', 'type' => 'individual']);
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        DB::table('fan_garden_flowers')->insert([
            'idx' => 1, 'garden_idx' => 1, 'idol_idx' => 1, 'name' => 'Fixture flower',
            'item_idx' => $this->flowerItem('rose'),
            'species_code' => 'rose', 'color_code' => 'pink', 'rarity_code' => 'rare',
            'affection' => 72, 'growth_stage' => 2,
        ]);
        DB::table('idol_votes')->insert(['member_idx' => 1, 'idol_idx' => 1, 'heart_amount' => 15000]);
        DB::table('fan_garden_placements')->insert([
            ['idx' => 1, 'garden_idx' => 1, 'inventory_idx' => null, 'flower_idx' => 1, 'position_x' => 310, 'position_y' => 280, 'z_index' => 0],
            ['idx' => 2, 'garden_idx' => 1, 'inventory_idx' => 11, 'flower_idx' => null, 'position_x' => 200, 'position_y' => 200, 'z_index' => 1],
        ]);
        $flower = ['key' => 'flower:1', 'position_x' => 310, 'position_y' => 280, 'flip_x' => false];
        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        $this->withSession(['member_idx' => 1])->putJson($url, [
            'revision' => 0, 'items' => [$flower + ['rotation_angle' => 90], $this->placement(11)], 'background_id' => 13,
        ])->assertOk()->assertJsonPath('background_id', 13)->assertJsonPath('items.0.rotation_angle', 90);
        $this->assertNotNull(DB::table('fan_garden_inventory')->where('idx', 13)->value('activated_at'));

        DB::table('fan_garden_inventory')->whereIn('idx', [10, 11, 13])
            ->update(['activated_at' => now()->subDays(4), 'expires_at' => now()->subDay()]);
        $service = app(\App\Support\FanGarden::class);
        $preview = $service->read(1, true);
        $this->assertNull($preview['background']);
        $this->assertSame([], $preview['inventory']);
        $this->assertCount(1, $preview['items']);
        $this->assertTrue($preview['items'][0]['grounded']);
        $this->assertStringEndsWith('/rose.webp', $preview['items'][0]['image']);
        $this->putJson($url, ['revision' => 1, 'items' => [$flower, $this->placement(11)]])->assertUnprocessable();
        $this->assertSame(3, $service->expire());
        $this->assertSame(0, $service->expire());
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => 1, 'name' => 'Fixture flower', 'rarity_code' => 'rare',
            'deleted_at' => null, 'affection' => 72, 'growth_stage' => 2]);
        $this->assertDatabaseHas('fan_garden_placements', ['idx' => 1, 'flower_idx' => 1, 'position_x' => 310, 'position_y' => 280]);
        $this->assertDatabaseMissing('fan_garden_placements', ['idx' => 2]);
        $this->assertDatabaseHas('fan_gardens', ['idx' => 1, 'background_inventory_idx' => null, 'revision' => 2]);
        $this->assertSame(3, DB::table('fan_garden_item_transactions')->where('transaction_type', 'expire')->count());
        DB::table('idol_votes')->insert(['member_idx' => 1, 'idol_idx' => 1, 'heart_amount' => 10500]);
        $this->putJson($url, ['revision' => 2, 'items' => []])->assertUnprocessable();
        $this->putJson($url, ['revision' => 2, 'items' => [], 'delete_flowers' => [1]])->assertOk();
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => 1, 'replant_vote_baseline' => 25500]);
        $this->assertNotNull(DB::table('fan_garden_flowers')->where('idx', 1)->value('deleted_at'));
    }

    public function test_a_late_database_failure_rolls_back_the_whole_edit(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        $service = app(\App\Support\FanGarden::class);
        $service->save(1, 1, false, ['revision' => 0, 'items' => [$this->placement(10), $this->placement(11)]]);
        DB::table('fan_garden_item_transactions')->insert([
            'member_idx' => 1, 'actor_member_idx' => 1, 'item_idx' => 101, 'inventory_idx' => 11,
            'transaction_type' => 'delete', 'operation_key' => 'fan_garden:delete:11',
        ]);

        try {
            $service->save(1, 1, false, ['revision' => 1, 'items' => [], 'delete_items' => [10, 11]]);
            $this->fail('Expected the duplicate transaction key to roll back the save.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertStringContainsString('operation_key', $exception->getMessage());
        }

        $this->assertDatabaseHas('fan_gardens', ['member_idx' => 1, 'revision' => 1]);
        $this->assertDatabaseHas('fan_garden_placements', ['inventory_idx' => 10]);
        $this->assertDatabaseHas('fan_garden_placements', ['inventory_idx' => 11]);
        $this->assertDatabaseHas('fan_garden_inventory', ['idx' => 10, 'deleted_at' => null]);
        $this->assertDatabaseHas('fan_garden_inventory', ['idx' => 11, 'deleted_at' => null]);
        $this->assertDatabaseMissing('fan_garden_item_transactions', ['operation_key' => 'fan_garden:delete:10']);
    }

    public function test_detaching_deleting_and_expiring_overlapping_pots_preserves_flower_state(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        DB::table('idols')->insert(['idx' => 1, 'status' => 'active', 'type' => 'individual']);
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        DB::table('fan_garden_flowers')->insert([
            'idx' => 1, 'garden_idx' => 1, 'idol_idx' => 1, 'item_idx' => $this->flowerItem('rose'),
            'name' => 'Ground flower', 'species_code' => 'rose', 'color_code' => 'red',
            'rarity_code' => 'common', 'affection' => 72, 'growth_stage' => 2,
        ]);
        $flower = ['key' => 'flower:1', 'position_x' => 200, 'position_y' => 200, 'flip_x' => true, 'rotation_angle' => 90];
        $pot = array_replace($this->placement(11), ['position_x' => 200, 'position_y' => 200]);
        $timedPot = $this->placement(10);
        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        $this->withSession(['member_idx' => 1])->putJson($url, ['revision' => 0, 'items' => [$pot, $timedPot, $flower]])
            ->assertOk()->assertJsonPath('items.0.grounded', false)->assertJsonPath('items.2.grounded', true);
        $original = DB::table('fan_garden_flowers')->where('idx', 1)->first();
        $this->putJson($url, ['revision' => 1, 'items' => [$timedPot, $flower]])
            ->assertOk()->assertJsonPath('items.1.z_index', 2);
        $this->putJson($url, ['revision' => 2, 'items' => [$timedPot, $flower], 'delete_items' => [11]])
            ->assertOk()->assertJsonPath('items.1.rotation_angle', 90)->assertJsonPath('items.1.flip_x', true);
        DB::table('fan_garden_inventory')->where('idx', 10)->update(['expires_at' => now()->subDay()]);
        $this->assertSame(1, app(\App\Support\FanGarden::class)->expire());
        $this->assertEquals($original, DB::table('fan_garden_flowers')->where('idx', 1)->first());
        $this->assertDatabaseHas('fan_garden_placements', [
            'flower_idx' => 1, 'position_x' => 200, 'position_y' => 200, 'rotation_angle' => 90, 'flip_x' => 1, 'z_index' => 2,
        ]);
        $this->assertDatabaseCount('fan_garden_placements', 1);
    }

    public function test_expanded_garden_corners_save_and_reload_with_fixed_limits(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        $this->withSession(['member_idx' => 1]);
        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        foreach ([[-416, -163], [1316, -163], [-416, 660], [1316, 660]] as $revision => [$x, $y]) {
            $position = $this->placement(10);
            $position['position_x'] = $x;
            $position['position_y'] = $y;
            $this->putJson($url, ['revision' => $revision, 'items' => [$position]])->assertOk();
            $state = $this->get(route('fan-garden.show', ['member_code' => 'memberCode01']))
                ->assertOk()->viewData('gardenState');
            $this->assertEquals($x, $state['items'][0]['position_x']);
            $this->assertEquals($y, $state['items'][0]['position_y']);
        }
        $position['position_x'] = 1351;
        $this->putJson($url, ['revision' => 4, 'items' => [$position]])->assertUnprocessable();
        $position['position_x'] = -417;
        $this->putJson($url, ['revision' => 4, 'items' => [$position]])->assertUnprocessable();
    }

    public function test_placeable_scale_persists_renders_and_rejects_invalid_values(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        $this->withSession(['member_idx' => 1]);
        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        $placed = $this->placement(10) + ['rotation_angle' => 0];
        $this->putJson($url, ['revision' => 0, 'items' => [$placed]])
            ->assertOk()->assertJsonPath('items.0.scale', 1);
        $this->assertDatabaseHas('fan_garden_placements', ['inventory_idx' => 10, 'scale' => 1]);

        DB::table('fan_garden_items')->where('idx', 101)->update(['is_rotatable' => 1]);
        $placed['rotation_angle'] = 90;
        $placed['flip_x'] = true;
        $placed['scale'] = 1.5;
        $this->putJson($url, ['revision' => 1, 'items' => [$placed]])
            ->assertOk()->assertJsonPath('items.0.scale', 1.5)->assertJsonPath('items.0.resizable', true);
        $this->assertDatabaseHas('fan_garden_placements', ['inventory_idx' => 10, 'scale' => 1.5, 'rotation_angle' => 90, 'flip_x' => 1]);
        $this->get(route('fan-garden.show', ['member_code' => 'memberCode01']))
            ->assertOk()->assertSee('--garden-item-width: '.(68 * 1.5).'px', false)
            ->assertSee('id="garden-save-alert"', false)
            ->assertSee(__('ui.close'))
            ->assertDontSee('data-garden-error', false);
        $this->flushSession()->get(route('fan-garden.show', ['member_code' => 'memberCode01']))
            ->assertOk()->assertSee('--garden-item-width: '.(68 * 1.5).'px', false)
            ->assertDontSee('data-garden-resize', false);
        $this->withSession(['member_idx' => 1]);

        foreach ([0.49, 2.01] as $invalid) {
            $this->putJson($url, ['revision' => 2, 'items' => [array_replace($placed, ['scale' => $invalid])]])
                ->assertUnprocessable();
        }
        $this->putJson($url, ['revision' => 2, 'items' => [array_replace($placed, ['position_x' => -400, 'scale' => 2])]])
            ->assertUnprocessable();
        DB::table('idols')->insert(['idx' => 1, 'status' => 'active', 'type' => 'individual']);
        $gardenIdx = DB::table('fan_gardens')->where('member_idx', 1)->value('idx');
        DB::table('fan_garden_flowers')->insert([
            'idx' => 1, 'garden_idx' => $gardenIdx, 'idol_idx' => 1, 'item_idx' => $this->flowerItem('rose'),
            'name' => 'Unscaled flower', 'species_code' => 'rose', 'color_code' => 'red',
            'rarity_code' => 'common', 'affection' => 0, 'growth_stage' => 2,
        ]);
        DB::table('fan_garden_placements')->insert([
            'garden_idx' => $gardenIdx, 'flower_idx' => 1, 'position_x' => 400,
            'position_y' => 300, 'z_index' => 1,
        ]);
        $flower = ['key' => 'flower:1', 'position_x' => 400, 'position_y' => 300, 'flip_x' => false, 'scale' => 1.5];
        $this->putJson($url, ['revision' => 2, 'items' => [$placed, $flower]])->assertUnprocessable();
        $this->assertDatabaseHas('fan_garden_placements', ['flower_idx' => 1, 'scale' => 1]);
        $this->assertFalse(collect(app(\App\Support\FanGarden::class)->read(1, true)['items'])
            ->firstWhere('key', 'flower:1')['resizable']);
        $this->assertDatabaseHas('fan_garden_placements', ['inventory_idx' => 10, 'scale' => 1.5]);
    }

    public function test_quarter_turns_persist_with_flip_and_use_rotated_bounds(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        $this->withSession(['member_idx' => 1]);
        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        $rotated = fn (int $angle, float $x = 200, float $y = 200) => [
            'key' => 'item:10', 'rotation_angle' => $angle, 'position_x' => $x, 'position_y' => $y, 'flip_x' => true,
        ];
        $this->putJson($url, ['revision' => 0, 'items' => [$rotated(90)]])->assertUnprocessable();
        DB::table('fan_garden_items')->where('idx', 101)->update(['is_rotatable' => 1]);
        foreach ([45, 360, -90] as $invalid) {
            $this->putJson($url, ['revision' => 0, 'items' => [$rotated($invalid)]])->assertUnprocessable();
        }
        $this->putJson($url, ['revision' => 0, 'items' => [$rotated(0, -416.001, -152)]])->assertUnprocessable();
        $this->putJson($url, ['revision' => 0, 'items' => [$rotated(90, -420, -152.001)]])->assertUnprocessable();
        $this->putJson($url, ['revision' => 0, 'items' => [$rotated(270, -421.501, -152)]])->assertUnprocessable();

        foreach ([0, 90, 180, 270] as $revision => $angle) {
            $position = $angle % 180 === 90 ? $rotated($angle, 28.5, 68) : $rotated($angle, 34, 57);
            $this->putJson($url, ['revision' => $revision, 'items' => [$position, $this->placement(11)]])->assertOk()
                ->assertJsonPath('items.0.rotation_angle', $angle)->assertJsonPath('items.0.flip_x', true)
                ->assertJsonPath('items.1.rotation_angle', 0)->assertJsonPath('items.1.z_index', 1);
            $this->get(route('fan-garden.show', ['member_code' => 'memberCode01']))->assertOk()->assertSee('--garden-item-angle: '.$angle.'deg', false);
        }
        $this->assertDatabaseHas('fan_garden_placements', ['inventory_idx' => 10, 'rotation_angle' => 270, 'flip_x' => 1]);
    }

    public function test_raster_bounds_exclude_asymmetric_transparency_and_follow_flip_and_rotation(): void
    {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP support is required to create the transparent fixture.');
        }
        $disk = Storage::fake('public');
        $path = 'fan-garden/decorations/asymmetric.webp';
        $disk->makeDirectory(dirname($path));
        $image = imagecreatetruecolor(20, 10);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 2, 1, 9, 5, imagecolorallocate($image, 100, 150, 200));
        imagewebp($image, $disk->path($path), IMG_WEBP_LOSSLESS);

        $bounds = \App\Support\FanGardenBounds::image($path, 60, 50);
        $this->assertEquals([6, 13, 30, 28], $bounds);
        $item = ['visible_bounds' => $bounds, 'width' => 60, 'height' => 50];
        $this->assertEquals([22, 30, 37, 54], \App\Support\FanGardenBounds::hitbox($item, 90, true));
        $this->assertEquals([13, 6, 28, 30], \App\Support\FanGardenBounds::hitbox($item, 270, true));
    }

    public function test_animated_webp_uses_its_full_canvas_for_the_hitbox(): void
    {
        $disk = Storage::fake('public');
        $path = 'fan-garden/decorations/animated.webp';
        // Two frames with visible pixels in different parts of a 16 × 12 canvas.
        $contents = base64_decode(
            'UklGRogAAABXRUJQVlA4WAoAAAASAAAADwAACwAAQU5JTQYAAAAAAAAAAABBTk1GKgAAAAAAAAAAAAYAAAYAAPoAAANWUDhMEgAAAC8GgAEQDxDzH/MfjPGL6H/4AUFOTUYqAAAABAAAAgAABgAABgAAXgEAAFZQOEwSAAAALwaAARAPEDH/8x+M+Yvof/gB',
            true,
        );
        $disk->put($path, $contents);

        $this->assertEquals([0, 8, 32, 32], \App\Support\FanGardenBounds::image($path, 32, 40));
        $this->assertSame($contents, $disk->get($path));
    }

    public function test_affection_uses_the_same_votes_before_and_after_planting_and_resets_only_on_commit(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        DB::table('idols')->insert([
            ['idx' => 1, 'slug' => 'first', 'type' => 'individual', 'status' => 'active', 'name' => 'First', 'english_name' => 'First'],
            ['idx' => 2, 'slug' => 'second', 'type' => 'group', 'status' => 'active', 'name' => 'Second', 'english_name' => 'Second'],
        ]);
        $service = app(\App\Support\FanGarden::class);
        $vote = fn ($id, $amount) => DB::table('idol_votes')->insert([
            'member_idx' => 1, 'idol_idx' => $id, 'heart_amount' => $amount,
        ]);
        $affection = fn ($id) => $service->affection($service->topVoted(1)->firstWhere('idx', $id), true);
        $vote(1, 9999);
        $vote(2, 10_000_000);
        $this->assertSame('99.99° / 100°', $affection(1)['label']);
        $this->assertFalse($affection(1)['can_plant']);
        $this->assertSame('100,000° / 100°', $affection(2)['label']);
        $vote(1, 1);
        $this->assertTrue($affection(1)['can_plant']);
        $vote(1, 5000);

        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        $plantFixture = function (int $id): void {
            DB::table('fan_garden_flowers')->insert([
                'item_idx' => $this->flowerItem('rose'),
                'idx' => $id, 'garden_idx' => 1, 'idol_idx' => 1, 'name' => 'Test Flower',
                'species_code' => 'rose', 'color_code' => 'pink', 'rarity_code' => 'normal',
            ]);
            DB::table('fan_garden_placements')->insert([
                'garden_idx' => 1, 'flower_idx' => $id, 'position_x' => 300, 'position_y' => 250, 'z_index' => 0,
            ]);
        };
        $plantFixture(1);
        $this->assertSame('150° / 100°', $affection(1)['label']);
        $this->assertFalse($affection(1)['can_plant']);
        $vote(1, 10_000);
        $this->assertSame('250° / 100°', $affection(1)['label']);
        $this->assertEquals(100, $affection(1)['progress']);
        foreach (array_keys(config('locales.public')) as $locale) {
            $this->withSession(['member_idx' => 1, 'locale' => $locale])->get(route('fan-garden.show', ['member_code' => 'memberCode01']))->assertOk()
                ->assertSee('aria-valuenow="100" aria-valuetext="250° / 100°"', false)
                ->assertSee('aria-valuenow="100" aria-valuetext="100,000° / 100°"', false);
        }
        $votesBeforeDeletion = DB::table('idol_votes')->get()->all();
        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        $this->putJson($url, ['revision' => 0, 'items' => [], 'delete_flowers' => [1], 'delete_items' => [12]])
            ->assertUnprocessable();
        $this->assertSame('250° / 100°', $affection(1)['label']);
        $this->putJson($url, ['revision' => 0, 'items' => [], 'delete_flowers' => [1]])->assertOk()
            ->assertJsonPath('affection.1.label', '0° / 100°')->assertJsonPath('affection.1.can_plant', false)
            ->assertJsonPath('affection.2.label', '100,000° / 100°');
        $this->assertEquals($votesBeforeDeletion, DB::table('idol_votes')->get()->all());

        $vote(1, 5000);
        $this->assertSame('50° / 100°', $affection(1)['label']);
        $this->assertFalse($affection(1)['can_plant']);
        $vote(1, 5000);
        $this->assertTrue($affection(1)['can_plant']);
        $plantFixture(2);
        $this->assertSame('100° / 100°', $affection(1)['label']);
        $vote(1, 177);
        $this->assertSame('101.77° / 100°', $affection(1)['label']);
        $this->putJson($url, ['revision' => 1, 'items' => [], 'delete_flowers' => [2]])->assertOk()
            ->assertJsonPath('affection.1.label', '0° / 100°');
        $vote(1, 5000);
        $this->assertSame('50° / 100°', $affection(1)['label']);
        $this->assertSame('100,000° / 100°', $affection(2)['label']);
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => 1, 'replant_vote_baseline' => 25000]);
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => 2, 'replant_vote_baseline' => 35177]);
        $this->assertDatabaseHas('members', ['idx' => 1, 'heart_balance' => 500]);
        $this->assertSame(0, DB::table('heart_histories')->count());
    }

    public function test_real_admin_can_edit_a_target_garden_without_using_dummy_ownership(): void
    {
        $this->database();
        $this->editorFixtures();
        DB::table('members')->insert([
            ['idx' => 3, 'member_code' => 'adminCode03', 'nickname' => 'Admin', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 4, 'member_code' => 'dummyCode04', 'nickname' => 'Dummy', 'member_level' => 1, 'is_dummy' => 1],
        ]);
        $this->withSession(['member_idx' => 3, 'acting_dummy_member_idx' => 4,
            'acting_dummy_member_enabled' => true, 'acting_dummy_member_actor_idx' => 3]);
        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        $this->putJson($url, ['revision' => 0, 'items' => [$this->placement(12)]])->assertUnprocessable();
        $this->putJson($url, ['revision' => 0, 'items' => [$this->placement(10)]])->assertOk();
        $this->assertDatabaseHas('fan_gardens', ['member_idx' => 1, 'revision' => 1]);
        $this->assertDatabaseHas('admin_activity_logs', ['actor_member_idx' => 3, 'action' => 'fan_garden_saved']);
        $this->get(route('fan-garden.show', ['member_code' => 'memberCode01']))
            ->assertOk()->assertSee('data-garden-inventory-dialog', false)
            ->assertViewHas('gardenState', fn ($state) => count($state['inventory']) === 3);
        $this->withSession(['member_idx' => 2])->get(route('fan-garden.show', ['member_code' => 'memberCode01']))
            ->assertOk()->assertDontSee('data-garden-state', false)->assertDontSee('data-item-key', false)
            ->assertViewHas('gardenState', fn ($state) => count($state['items']) === 1 && !isset($state['inventory']));
    }

    public function test_flower_information_is_public_and_nicknames_are_scoped_to_the_owner_or_real_admin(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-01 15:05:00', 'UTC'));
        DB::table('members')->insert([
            ['idx' => 3, 'member_code' => 'adminCode03', 'nickname' => 'Admin', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 4, 'member_code' => 'dummyCode04', 'nickname' => 'Dummy', 'member_level' => 10, 'is_dummy' => 1],
            ['idx' => 5, 'member_code' => 'dummyCode05', 'nickname' => 'Activity Dummy', 'member_level' => 1, 'is_dummy' => 1],
        ]);
        foreach ([1 => 'Idol One', 2 => 'Idol Two', 3 => 'Idol Three', 4 => 'The Group'] as $id => $name) {
            DB::table('idols')->insert(['idx' => $id, 'slug' => 'flower-idol-'.$id, 'english_name' => $name, 'status' => 'active', 'type' => $id === 4 ? 'group' : 'individual']);
        }
        DB::table('idol_group_members')->insert(['individual_idx' => 1, 'group_idx' => 4]);
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        foreach ([1 => '2026-12-01 15:01:00', 2 => '2026-12-01 14:59:00', 3 => '2026-11-29 15:00:00'] as $id => $planted) {
            DB::table('fan_garden_flowers')->insert([
                'idx' => $id, 'garden_idx' => 1, 'idol_idx' => $id, 'item_idx' => $this->flowerItem('rose'),
                'name' => '', 'species_code' => 'rose', 'color_code' => 'red', 'rarity_code' => 'common',
                'growth_stage' => $id === 3 ? 6 : 1, 'planted_at' => $planted,
            ]);
            DB::table('fan_garden_placements')->insert([
                'garden_idx' => 1, 'flower_idx' => $id, 'position_x' => 100 + 150 * $id, 'position_y' => 220, 'z_index' => $id,
            ]);
        }
        DB::table('fan_garden_flowers')->insert([
            'idx' => 4, 'garden_idx' => 1, 'idol_idx' => 1, 'item_idx' => $this->flowerItem('rose'), 'name' => '',
            'species_code' => 'rose', 'color_code' => 'red', 'rarity_code' => 'common',
            'deleted_at' => '2026-11-30 00:00:00', 'replant_vote_baseline' => 500,
        ]);
        DB::table('idol_votes')->insert([
            ['idol_idx' => 1, 'member_idx' => 1, 'heart_amount' => 10500],
            ['idol_idx' => 3, 'member_idx' => 1, 'heart_amount' => 125000],
        ]);
        DB::table('fan_garden_item_translations')->insert([
            ['item_idx' => DB::table('fan_garden_items')->where('item_code', 'system-seed')->value('idx'), 'language_code' => 'en', 'name' => 'Garden seed'],
            ['item_idx' => $this->flowerItem('rose'), 'language_code' => 'en', 'name' => 'Garden rose'],
        ]);
        $index = route('fan-garden.show', ['member_code' => 'memberCode01']);
        $rename = route('fan-garden.nickname', ['member_code' => 'memberCode01']);
        $view = $this->withSession(['locale' => 'en'])->get($index)->assertOk()->assertSee('data-garden-flower="1"', false)
            ->assertDontSee('data-flower-add', false)->assertDontSee('data-flower-rename', false)
            ->assertDontSee('id="garden-flower-nickname"', false)->assertViewHas('ownerHeartBalance', null);
        $flowers = $view->viewData('flowerInformation');
        $this->assertArrayNotHasKey('product_name', $flowers[1]);
        $this->assertArrayNotHasKey('product_name', $flowers[3]);
        $this->assertSame('The Group', $flowers[1]['group']);
        $this->assertSame('First Meeting', $flowers[1]['duration']);
        $this->assertSame('+1 Day', $flowers[2]['duration']);
        $this->assertSame('+2 Days', $flowers[3]['duration']);
        $this->assertSame('Garden seed 1/7', $flowers[1]['stage']);
        $this->assertSame('100°', $flowers[1]['affection']);
        $this->assertSame('150°', $flowers[1]['next']);
        $this->assertEqualsWithDelta(66.67, $flowers[1]['progress'], 0.01);
        $this->assertSame('Blooming 6/7', $flowers[3]['stage']);
        $this->assertSame('1,250°', $flowers[3]['affection']);
        $this->assertSame('1,500°', $flowers[3]['next']);
        $this->assertEqualsWithDelta(83.33, $flowers[3]['progress'], 0.01);
        $view->assertDontSee('Garden rose');

        $fullBloomImage = 'fan-garden/flowers/test-full-bloom.webp';
        Storage::disk('public')->put($fullBloomImage, 'stage 7 fixture');
        DB::table('fan_garden_growth_images')->insert([
            'item_idx' => $this->flowerItem('rose'), 'growth_stage' => 7, 'image_path' => $fullBloomImage,
            'display_width' => 106, 'display_height' => 82,
        ]);
        DB::table('idol_votes')->where('idol_idx', 3)->update(['heart_amount' => 175000]);
        $flowers = $this->get($index)->assertOk()->assertSee($fullBloomImage)->viewData('flowerInformation');
        $this->assertSame('Garden rose', $flowers[3]['stage']);
        $this->assertSame('1,750°', $flowers[3]['affection']);
        $this->assertNull($flowers[3]['next']);
        $this->assertNull($flowers[3]['progress']);

        $this->putJson($rename, ['flower_idx' => 1, 'nickname' => 'Bloom'])->assertForbidden();
        $this->withSession(['member_idx' => 2])->putJson($rename, ['flower_idx' => 1, 'nickname' => 'Bloom'])->assertForbidden();
        $this->withSession(['member_idx' => 4])->putJson($rename, ['flower_idx' => 1, 'nickname' => 'Bloom'])->assertForbidden();
        $this->withSession(['member_idx' => 1])->get($index)->assertOk()
            ->assertSee('data-flower-rename', false)->assertDontSee('data-flower-add', false);
        $this->get(route('fan-garden.show', ['member_code' => 'memberCode02']))->assertOk()
            ->assertDontSee('data-flower-add', false)->assertDontSee('data-flower-rename', false)
            ->assertDontSee('id="garden-flower-nickname"', false);
        $this->putJson($rename, ['flower_idx' => 1, 'nickname' => str_repeat('가', 21)])->assertUnprocessable();
        $this->putJson($rename, ['flower_idx' => 1, 'nickname' => 'Bloom'])->assertOk()->assertJsonPath('nickname', 'Bloom');
        foreach ([2, 4] as $visitorIdx) {
            $this->withSession(['member_idx' => $visitorIdx])->get($index)->assertOk()
                ->assertSee('Bloom')->assertDontSee('data-flower-add', false)->assertDontSee('data-flower-rename', false)
                ->assertDontSee('id="garden-flower-nickname"', false);
        }
        $this->withSession(['member_idx' => 3, 'acting_dummy_member_idx' => 5])->get($index)->assertOk()
            ->assertSee('data-flower-rename', false)->assertDontSee('data-flower-add', false);
        $this->assertSame(5, (int) session('acting_dummy_member_idx'));
        $this->putJson($rename, ['flower_idx' => 2, 'nickname' => 'Bloom'])->assertOk();
        $this->assertDatabaseCount('fan_garden_placements', 3);
        $this->putJson($rename, ['flower_idx' => 4, 'nickname' => 'Bloom'])->assertNotFound();
        $this->putJson($rename, ['flower_idx' => 1, 'nickname' => null])->assertOk()->assertJsonPath('nickname', '');
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => 2, 'name' => 'Bloom']);
    }

    protected function editorFixtures(): void
    {
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Owner', 'heart_balance' => 500],
            ['idx' => 2, 'member_code' => 'memberCode02', 'nickname' => 'Visitor', 'heart_balance' => 900],
        ]);
        DB::table('fan_garden_items')->insert([
            ['idx' => 101, 'item_code' => 'test-pot', 'category_code' => 'accessories', 'item_type' => 'placeable',
                'image_path' => 'images/fan-garden/default-pot.webp', 'display_width' => 68, 'display_height' => 57, 'is_active' => 0],
            ['idx' => 102, 'item_code' => 'test-bg', 'category_code' => 'backgrounds', 'item_type' => 'background',
                'image_path' => 'images/fan-garden/garden_grass_tile.webp', 'display_width' => 512, 'display_height' => 512, 'is_active' => 1],
        ]);
        DB::table('fan_garden_inventory')->insert([
            ['idx' => 10, 'member_idx' => 1, 'item_idx' => 101, 'acquisition_type' => 'grant', 'duration_days' => 3],
            ['idx' => 11, 'member_idx' => 1, 'item_idx' => 101, 'acquisition_type' => 'grant', 'duration_days' => null],
            ['idx' => 12, 'member_idx' => 2, 'item_idx' => 101, 'acquisition_type' => 'grant', 'duration_days' => null],
            ['idx' => 13, 'member_idx' => 1, 'item_idx' => 102, 'acquisition_type' => 'grant', 'duration_days' => 3],
        ]);
    }

    private function placement(int $id, bool $flip = false): array
    {
        return ['key' => 'item:'.$id, 'position_x' => 200.125, 'position_y' => 200.75, 'flip_x' => $flip];
    }

    private function flowerItem(string $species): int
    {
        return DB::table('fan_garden_items')->where('item_code', 'system-flower-'.$species)->value('idx');
    }

    public function test_master_permissions_control_flower_and_owned_item_edits_without_resetting_saved_orientation(): void
    {
        $this->database();
        $this->editorFixtures();
        $this->activateGarden(1);
        DB::table('idols')->insert(['idx' => 1, 'status' => 'active', 'type' => 'individual']);
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        $master = $this->flowerItem('rose');
        DB::table('fan_garden_flowers')->insert([
            'idx' => 1, 'garden_idx' => 1, 'idol_idx' => 1, 'item_idx' => $master, 'name' => 'Master flower',
            'species_code' => 'rose', 'color_code' => 'red', 'rarity_code' => 'common',
        ]);
        $flowers = DB::table('fan_garden_items')->where('idx', $master);
        $owned = DB::table('fan_garden_items')->where('idx', 101);
        $flowers->update(['display_width' => 70, 'display_height' => 130]);
        $url = route('fan-garden.save', ['member_code' => 'memberCode01']);
        $flower = ['key' => 'flower:1', 'position_x' => 65, 'position_y' => 70, 'flip_x' => true, 'rotation_angle' => 90];
        $pot = $this->placement(11);
        $this->withSession(['member_idx' => 1])->putJson($url, ['revision' => 0, 'items' => [$flower, $pot]])
            ->assertOk()->assertJsonPath('items.0.width', 22)->assertJsonPath('items.0.height', 22)
            ->assertJsonPath('items.0.rotation_angle', 90)->assertJsonPath('items.0.flip_x', true)
            ->assertJsonPath('items.0.is_removable', false);

        $flowers->update(['is_rotatable' => 0, 'is_flippable' => 0, 'is_deletable' => 0]);
        $owned->update(['is_removable' => 0, 'is_deletable' => 0]);
        $this->get(route('fan-garden.show', ['member_code' => 'memberCode01']))->assertOk()->assertViewHas('gardenState', fn ($state) =>
            $state['items'][0]['rotation_angle'] === 90 && $state['items'][0]['flip_x'] && !$state['items'][0]['is_rotatable']);
        foreach (['rotation_angle' => 270, 'flip_x' => false] as $field => $value) {
            $this->putJson($url, ['revision' => 1, 'items' => [array_replace($flower, [$field => $value]), $pot]])->assertUnprocessable();
        }
        $this->putJson($url, ['revision' => 1, 'items' => [$flower]])->assertUnprocessable();
        $this->putJson($url, ['revision' => 1, 'items' => [$flower], 'delete_items' => [11]])->assertUnprocessable();
        $this->putJson($url, ['revision' => 1, 'items' => [$pot], 'delete_flowers' => [1]])->assertUnprocessable();
        $this->putJson($url, ['revision' => 1, 'items' => [array_replace($flower, ['position_x' => 200]), $pot]])->assertOk();

        $flowers->update(['is_removable' => 1]);
        $this->putJson($url, ['revision' => 2, 'items' => [$pot]])->assertOk()
            ->assertJsonPath('active_flower_count', 1)->assertJsonPath('flowers.0.key', 'flower:1');
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => 1, 'deleted_at' => null, 'replant_vote_baseline' => null]);
        $this->assertDatabaseMissing('fan_garden_placements', ['flower_idx' => 1]);
        $this->putJson($url, ['revision' => 3, 'items' => [$pot, array_replace($flower, [
            'position_y' => 200, 'flip_x' => false, 'rotation_angle' => 0,
        ])]])->assertOk()->assertJsonPath('items.1.key', 'flower:1');
    }

    public function test_garden_title_uses_the_owner_and_can_only_be_changed_by_the_owner_or_real_admin(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Garden Owner', 'member_level' => 1, 'is_dummy' => 0],
            ['idx' => 2, 'member_code' => 'memberCode02', 'nickname' => 'Visitor', 'member_level' => 1, 'is_dummy' => 0],
            ['idx' => 3, 'member_code' => 'adminCode03', 'nickname' => 'Admin', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 4, 'member_code' => 'dummyCode04', 'nickname' => 'Dummy', 'member_level' => 1, 'is_dummy' => 1],
        ]);
        $show = route('fan-garden.show', 'memberCode01');
        $edit = route('fan-garden.title', 'memberCode01');
        foreach (array_keys(config('locales.public')) as $locale) {
            $this->withSession(['locale' => $locale])->get($show)->assertOk()
                ->assertSee(__('fan_garden.garden_default_title', ['nickname' => 'Garden Owner'], $locale))
                ->assertDontSee('data-garden-title-edit', false);
        }
        $this->putJson($edit, ['title' => 'Guest title'])->assertForbidden();
        $this->withSession(['member_idx' => 2])->putJson($edit, ['title' => 'Visitor title'])->assertForbidden();
        $this->assertDatabaseCount('fan_gardens', 0);
        $this->withSession(['member_idx' => 1, 'locale' => 'en'])->get($show)->assertOk()
            ->assertSee('data-garden-title-edit', false)->assertSee('0 / 30');
        $this->putJson($edit, ['title' => str_repeat('a', 31)])->assertUnprocessable();
        $this->putJson($edit, ['title' => null])->assertOk()->assertJsonPath('title', "Garden Owner's Garden");
        $this->assertDatabaseCount('fan_gardens', 0);
        $custom = str_pad('<b>Custom Garden</b>', 30, '!');
        $this->putJson($edit, ['title' => $custom])->assertOk()->assertJsonPath('title', $custom);
        $this->get($show)->assertOk()->assertSee($custom)->assertDontSee($custom, false);
        $this->assertDatabaseHas('fan_gardens', ['member_idx' => 1, 'title' => $custom, 'revision' => 0]);
        $this->withSession(['member_idx' => 3, 'acting_dummy_member_idx' => 4,
            'acting_dummy_member_enabled' => true, 'acting_dummy_member_actor_idx' => 3])
            ->putJson($edit, ['title' => '  '])->assertOk()->assertJsonPath('title', "Garden Owner's Garden");
        $this->assertDatabaseHas('fan_gardens', ['member_idx' => 1, 'title' => null, 'revision' => 0]);
    }

    public function test_garden_description_is_independent_public_and_owner_editable(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'ownerCode01', 'nickname' => 'Owner', 'member_level' => 1],
            ['idx' => 2, 'member_code' => 'guestCode02', 'nickname' => 'Guest', 'member_level' => 1],
            ['idx' => 3, 'member_code' => 'adminCode03', 'nickname' => 'Admin', 'member_level' => 10],
        ]);
        $show = route('fan-garden.show', 'ownerCode01');
        $edit = route('fan-garden.description', 'ownerCode01');
        $this->get($show)->assertOk()->assertSee(__('fan_garden.garden_description_empty'))
            ->assertDontSee('data-garden-description-edit', false);
        $this->putJson($edit, ['description' => 'Guest'])->assertForbidden();
        $this->withSession(['member_idx' => 2])->putJson($edit, ['description' => 'Guest'])->assertForbidden();
        $this->withSession(['member_idx' => 3])->putJson($edit, ['description' => 'Admin'])->assertForbidden();
        $this->assertDatabaseCount('fan_gardens', 0);
        $this->withSession(['member_idx' => 1])->get($show)->assertOk()
            ->assertSee('data-garden-description-edit', false)->assertSee('0 / 200');
        $this->putJson($edit, ['description' => str_repeat('a', 201)])->assertUnprocessable();
        $description = "Garden <script>alert(1)</script>\nSecond line";
        $this->putJson($edit, ['description' => $description])->assertOk()
            ->assertJsonPath('custom_description', $description);
        $this->assertDatabaseHas('fan_gardens', ['member_idx' => 1, 'description' => $description, 'revision' => 0]);
        $this->withSession(['member_idx' => 2])->get($show)->assertOk()
            ->assertSee(e($description), false)->assertDontSee($description, false)
            ->assertDontSee('data-garden-description-edit', false);
        foreach (array_keys(config('locales.public')) as $locale) {
            $this->withSession(['member_idx' => 2, 'locale' => $locale])->get($show)->assertOk()
                ->assertSee(e($description), false);
            $this->assertNotSame('fan_garden.garden_description_edit', __('fan_garden.garden_description_edit', [], $locale));
            $this->assertNotSame('fan_garden.garden_description_empty', __('fan_garden.garden_description_empty', [], $locale));
        }
        $this->withSession(['member_idx' => 1])->putJson($edit, ['description' => ''])->assertOk()
            ->assertJsonPath('custom_description', null);
        $this->assertDatabaseHas('fan_gardens', ['member_idx' => 1, 'description' => null, 'revision' => 0]);
    }

    public function test_guestbook_writing_reporting_and_deletion_use_the_authenticated_member(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Garden Owner', 'member_level' => 1, 'is_dummy' => 0],
            ['idx' => 2, 'member_code' => 'memberCode02', 'nickname' => 'Writer', 'member_level' => 1, 'is_dummy' => 0],
            ['idx' => 3, 'member_code' => 'adminCode03', 'nickname' => 'Admin', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 4, 'member_code' => 'dummyCode04', 'nickname' => 'Dummy', 'member_level' => 1, 'is_dummy' => 1],
        ]);
        $garden = ['member_code' => 'memberCode01'];
        $show = route('fan-garden.show', $garden);
        $store = route('fan-garden.guestbook.store', $garden);
        $this->postJson($store, ['guestbook_body' => 'Hello'])->assertForbidden();
        $this->withSession(['member_idx' => 2, 'locale' => 'en']);
        foreach (['https://example.com', 'example.com', '例え。テスト', '//example.com/path', 'examp'."\u{200B}".'le.org', '192.0.2.1'] as $link) {
            $this->postJson($store, ['guestbook_body' => $link])->assertUnprocessable()
                ->assertJsonPath('errors.guestbook_body.0', __('fan_garden.guestbook_links_forbidden'));
        }
        $this->postJson($store, ['guestbook_body' => str_repeat('a', 101)])->assertUnprocessable()
            ->assertJsonPath('errors.guestbook_body.0', __('fan_garden.guestbook_too_long', ['max' => 100]));
        $body = str_pad("<script>alert(1)</script>\nHello!", 100, '!');
        $this->post($store, ['guestbook_body' => $body])->assertRedirect($show.'#garden-guestbook');
        $this->assertDatabaseCount('fan_gardens', 0);
        $this->assertDatabaseHas('fan_garden_guestbook_entries', ['owner_member_idx' => 1, 'author_member_idx' => 2, 'body' => $body]);
        $this->get($show)->assertOk()->assertSee($body)->assertDontSee($body, false)
            ->assertSee('0 / 100', false)
            ->assertSee('data-guestbook-delete=', false)->assertDontSee('data-comment-report-open', false)
            ->assertSee(route('member.fan-posts', 'memberCode02'));

        $entry = $garden + ['entry' => 1];
        $report = route('fan-garden.guestbook.report', $entry);
        $delete = route('fan-garden.guestbook.destroy', $entry);
        $this->postJson($report, ['reason' => 'spam'])->assertUnprocessable();
        $this->withSession(['member_idx' => 4])->get($show)->assertOk()
            ->assertDontSee('data-guestbook-delete=', false)->assertSee('data-comment-report-open', false);
        $this->deleteJson($delete)->assertForbidden();
        $this->withSession(['member_idx' => 1])->get($show)->assertOk()
            ->assertSee('data-guestbook-delete=', false)->assertSee('data-comment-report-open', false);
        $this->postJson($report, ['reason' => 'spam'])->assertCreated();
        $this->postJson($report, ['reason' => 'spam'])->assertConflict();
        $this->assertDatabaseHas('fan_garden_guestbook_reports', ['reporter_member_idx' => 1, 'entry_idx' => 1]);
        $this->withSession(['member_idx' => 3, 'acting_dummy_member_idx' => 4])->get($show)->assertOk()
            ->assertSee('data-guestbook-delete=', false)->assertSee('data-comment-report-open', false);
        $this->delete(route('fan-garden.guestbook.destroy', ['member_code' => 'memberCode02', 'entry' => 1]))->assertNotFound();
        $this->withSession(['member_idx' => 1])->delete($delete)->assertRedirect($show.'#garden-guestbook');
        $this->get($show)->assertOk()->assertDontSee('Hello!');
        $this->assertDatabaseCount('fan_garden_guestbook_reports', 1);
    }

    public function test_admin_suspends_guestbook_author_and_deletes_entry(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Owner', 'member_level' => 1],
            ['idx' => 2, 'member_code' => 'memberCode02', 'nickname' => 'Writer', 'member_level' => 1],
            ['idx' => 3, 'member_code' => 'adminCode03', 'nickname' => 'Admin', 'member_level' => 10],
        ]);
        $garden = ['member_code' => 'memberCode01'];
        $this->withSession(['member_idx' => 2])->post(route('fan-garden.guestbook.store', $garden),
            ['guestbook_body' => 'Remove this'])->assertRedirect();
        $url = route('fan-garden.guestbook.suspend', $garden + ['entry' => 1]);
        $this->delete($url)->assertForbidden();
        $this->withSession(['member_idx' => 3])->get(route('fan-garden.show', $garden))->assertOk()
            ->assertSee($url);
        $this->delete($url)->assertRedirect();
        $this->assertDatabaseHas('members', ['idx' => 2, 'status' => 'suspended']);
        $this->assertNotNull(DB::table('fan_garden_guestbook_entries')->where('idx', 1)->value('deleted_at'));
    }

    public function test_guestbook_paginates_newest_first_for_guests(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'memberCode01', 'nickname' => 'Garden Owner']);
        foreach (range(1, 13) as $idx) {
            DB::table('fan_garden_guestbook_entries')->insert([
                'idx' => $idx, 'owner_member_idx' => 1, 'author_member_idx' => 1,
                'body' => sprintf('Garden note %02d.', $idx), 'created_at' => '2026-12-01 00:00:00',
            ]);
        }
        $url = route('fan-garden.show', 'memberCode01');
        $this->get($url)->assertOk()->assertSeeInOrder(['Garden note 13.', 'Garden note 12.', 'Garden note 02.'])
            ->assertDontSee('Garden note 01.')->assertDontSee('data-comment-report-open', false)
            ->assertDontSee('data-guestbook-delete=', false);
        $this->get($url.'?guestbook_page=2')->assertOk()->assertSee('Garden note 01.')->assertDontSee('Garden note 02.');
    }

    public function test_recent_visitors_records_unique_other_members_and_throttles_refreshes(): void
    {
        $this->database();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-01 12:00:00', 'UTC'));
        foreach (range(1, 14) as $idx) {
            DB::table('members')->insert(['idx' => $idx, 'member_code' => 'visitor'.$idx, 'nickname' => 'Visitor '.$idx]);
        }
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        $url = route('fan-garden.show', 'visitor1');
        $this->withSession(['locale' => 'en'])->get($url)->assertOk()->assertSee('No recent visitors yet.');
        $this->withSession(['member_idx' => 1])->get($url)->assertOk();
        $this->withSession(['member_idx' => 2])->head($url)->assertOk();
        $this->get(route('fan-garden.show', 'visitor3'))->assertOk();
        $this->assertDatabaseCount('fan_garden_visitors', 0);
        $this->assertDatabaseCount('fan_gardens', 1);

        $this->get($url)->assertOk()->assertSee(route('fan-garden.show', 'visitor2'));
        $this->travel(30)->seconds();
        $this->get($url)->assertOk();
        $this->assertDatabaseHas('fan_garden_visitors', ['visitor_member_idx' => 2, 'last_visited_at' => '2026-12-01 12:00:00']);
        $this->travel(31)->seconds();
        $this->get($url)->assertOk();
        $this->assertDatabaseCount('fan_garden_visitors', 1);
        $this->assertDatabaseHas('fan_garden_visitors', ['visitor_member_idx' => 2, 'last_visited_at' => '2026-12-01 12:01:01']);

        foreach (range(3, 14) as $idx) {
            DB::table('fan_garden_visitors')->insert([
                'garden_idx' => 1, 'visitor_member_idx' => $idx, 'last_visited_at' => sprintf('2026-12-01 12:00:%02d', $idx),
            ]);
        }
        DB::table('members')->where('idx', 13)->update(['member_level' => 10]);
        DB::table('members')->insert(['idx' => 15, 'member_code' => 'adminVisitor15', 'nickname' => 'Admin', 'member_level' => 10]);
        $this->withSession(['member_idx' => 15])->get($url)->assertOk();
        $this->assertDatabaseMissing('fan_garden_visitors', ['visitor_member_idx' => 15]);
        $this->withSession(['member_idx' => 13])->get($url)->assertOk();
        $this->assertDatabaseHas('fan_garden_visitors', ['visitor_member_idx' => 13, 'last_visited_at' => '2026-12-01 12:00:13']);
        DB::table('members')->where('idx', 14)->update(['status' => 'inactive']);
        $this->withSession(['member_idx' => 1])->get($url)->assertOk()
            ->assertViewHas('recentVisitors', fn ($visitors) => $visitors->pluck('member_code')->all()
                === ['visitor2', 'visitor12', 'visitor11', 'visitor10', 'visitor9', 'visitor8', 'visitor7', 'visitor6', 'visitor5', 'visitor4']);
    }

    public function test_recent_visitor_deletion_checks_owner_and_visitor_permissions_without_retracking(): void
    {
        $this->database();
        foreach (range(1, 4) as $idx) {
            DB::table('members')->insert(['idx' => $idx, 'member_code' => 'visitor'.$idx, 'nickname' => 'Visitor '.$idx]);
        }
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        DB::table('fan_garden_visitors')->insert([
            ['idx' => 1, 'garden_idx' => 1, 'visitor_member_idx' => 2, 'last_visited_at' => '2026-12-01 12:00:00'],
            ['idx' => 2, 'garden_idx' => 1, 'visitor_member_idx' => 3, 'last_visited_at' => '2026-12-01 12:01:00'],
        ]);
        $first = route('fan-garden.visitors.destroy', ['member_code' => 'visitor1', 'visit' => 1]);
        $second = route('fan-garden.visitors.destroy', ['member_code' => 'visitor1', 'visit' => 2]);

        $this->withSession(['member_idx' => null])->deleteJson($first)->assertForbidden();
        $this->withSession(['member_idx' => 4])->deleteJson($first)->assertForbidden();
        $this->withSession(['member_idx' => 2])->deleteJson($second)->assertForbidden();
        $this->withSession(['member_idx' => 2])->deleteJson($first)->assertNoContent();
        $this->assertDatabaseMissing('fan_garden_visitors', ['idx' => 1]);
        $this->assertDatabaseHas('fan_garden_visitors', ['idx' => 2]);
        $this->withSession(['member_idx' => 1])->deleteJson($second)->assertNoContent();
        $this->assertDatabaseCount('fan_garden_visitors', 0);
    }

    public function test_admin_manages_flower_products_and_uploads_stages_without_changing_planted_identity(): void
    {
        if (!extension_loaded('imagick') || !\Imagick::queryFormats('WEBP')) {
            $this->markTestSkipped('Imagick with WebP support is required for the flower upload endpoints.');
        }
        $this->database();
        $disk = Storage::fake('public');
        $disk->put('fan-garden/flowers/common/step1.webp', 'seed');
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'actualAdmin', 'nickname' => 'Admin', 'member_level' => 10, 'is_dummy' => 0],
            ['idx' => 2, 'member_code' => 'dummyAdmin', 'nickname' => 'Dummy', 'member_level' => 10, 'is_dummy' => 1],
        ]);
        $list = route('admin.flower-products.index');
        $details = ['product_name' => '하얀 라벤더', 'appearance_weight' => 100];
        $this->withSession(['member_idx' => 2])->postJson($list, $details)->assertForbidden();
        $this->withSession(['member_idx' => 1])->get($list)->assertOk()->assertSee('꽃 상품 관리');
        $idx = $this->postJson($list, $details)->assertCreated()->json('idx');
        $product = route('admin.flower-products.update', $idx);
        $this->assertDatabaseHas('fan_garden_items', ['idx' => $idx, 'is_active' => 0, 'is_on_sale' => 0]);
        $this->patchJson($product, $details + ['is_active' => 1])->assertUnprocessable();

        // 16×12 WebP 애니메이션과 같은 파일의 첫 VP8L 청크로 만든 7×7 정적 WebP.
        $animation = base64_decode('UklGRogAAABXRUJQVlA4WAoAAAASAAAADwAACwAAQU5JTQYAAAAAAAAAAABBTk1GKgAAAAAAAAAAAAYAAAYAAPoAAANWUDhMEgAAAC8GgAEQDxDzH/MfjPGL6H/4AUFOTUYqAAAABAAAAgAABgAABgAAXgEAAFZQOEwSAAAALwaAARAPEDH/8x+M+Yvof/gB', true);
        $firstFrame = strpos($animation, 'ANMF');
        $secondFrame = strpos($animation, 'ANMF', $firstFrame + 4);
        $animation = substr_replace($animation, "\xfb\0\0", $firstFrame + 20, 3);
        $animation = substr_replace($animation, "\x5f\x01\0", $secondFrame + 20, 3);
        $animation = substr_replace($animation, pack('v', 3), strpos($animation, 'ANIM') + 12, 2);
        $chunk = substr($animation, strpos($animation, 'VP8L'), 26);
        $static = 'RIFF'.pack('V', 4 + strlen($chunk)).'WEBP'.$chunk;
        foreach (range(2, 7) as $stage) {
            $this->postJson(route('admin.flower-products.images.update', [$idx, $stage]), [
                'width' => 80, 'image' => UploadedFile::fake()->createWithContent('animated.webp', $animation),
            ])->assertOk();
        }
        $stage2 = route('admin.flower-products.images.update', [$idx, 2]);
        $images = DB::table('fan_garden_growth_images')->where('item_idx', $idx)->where('growth_stage', 2);
        $initial = $images->first();
        $this->assertSame(57, $initial->display_height);
        $cropped = new \Imagick($disk->path($initial->image_path));
        $cropped->setFirstIterator();
        $this->assertSame([14, 10, 2], [$cropped->getImageWidth(), $cropped->getImageHeight(), $cropped->getNumberImages()]);
        $output = $disk->get($initial->image_path);
        $firstFrame = strpos($output, 'ANMF');
        $secondFrame = $firstFrame + 8 + unpack('V', $output, $firstFrame + 4)[1];
        $this->assertSame("\xfb\0\0", substr($output, $firstFrame + 20, 3));
        $this->assertSame("\x5f\x01\0", substr($output, $secondFrame + 20, 3));
        $this->assertSame(pack('v', 3), substr($output, strpos($output, 'ANIM') + 12, 2));
        $this->assertEquals(1, $cropped->getImagePixelColor(0, 0)->getColorValue(\Imagick::COLOR_ALPHA));
        $cropped->setLastIterator();
        $this->assertEquals(1, $cropped->getImagePixelColor(13, 9)->getColorValue(\Imagick::COLOR_ALPHA));
        $this->postJson($stage2, ['width' => 80, 'image' => UploadedFile::fake()
            ->createWithContent('truncated.webp', substr($animation, 0, -1))])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->postJson($stage2, ['width' => 900, 'image' => UploadedFile::fake()->createWithContent('static.webp', $static)])
            ->assertUnprocessable()->assertJsonValidationErrors('width');
        $this->assertSame($initial->image_path, $images->value('image_path'));
        $this->postJson($stage2, ['width' => 51, 'image' => UploadedFile::fake()->createWithContent('static.webp', $static)])->assertOk();
        $replacement = $images->first();
        $this->assertSame([6, 6], array_slice(getimagesize($disk->path($replacement->image_path)), 0, 2));
        $disk->assertMissing($initial->image_path);
        $this->assertSame(51, $replacement->display_height);
        $this->postJson($stage2, ['width' => 64])->assertOk();
        $this->assertSame(64, $images->value('display_height'));

        $other = DB::table('fan_garden_items')->where('item_code', 'system-flower-rose')->value('idx');
        DB::table('fan_garden_items')->where('idx', $other)->update(['appearance_weight' => 300]);
        foreach (DB::table('fan_garden_growth_images')->where('item_idx', $idx)->get() as $image) {
            DB::table('fan_garden_growth_images')->insert([
                'item_idx' => $other, 'growth_stage' => $image->growth_stage, 'image_path' => $image->image_path,
                'display_width' => $image->display_width, 'display_height' => $image->display_height,
            ]);
        }
        $updated = ['product_name' => '보라 라벤더', 'is_active' => 1, 'appearance_weight' => 100];
        $products = collect($this->patchJson($product, $updated)->assertOk()->json('products'))->keyBy('idx');
        $this->assertSame('25.00', $products[$idx]['probability']);
        $this->assertSame('75.00', $products[$other]['probability']);
        $this->assertSame('보라 라벤더', $products[$idx]['name']);
        DB::table('fan_garden_items')->where('idx', $other)->update(['appearance_weight' => 0]);

        DB::table('idols')->insert(['idx' => 1, 'type' => 'individual', 'status' => 'active', 'name' => 'Idol']);
        $this->post(route('fan-garden.plant', 'actualAdmin'), ['idol_idx' => 1])->assertRedirect(route('fan-garden.show', 'actualAdmin'));
        $this->assertDatabaseHas('fan_garden_flowers', ['item_idx' => $idx, 'growth_stage' => 1]);
        $this->deleteJson($stage2)->assertUnprocessable();
        $this->assertSame($replacement->image_path, $images->value('image_path'));
        $flower = DB::table('fan_garden_flowers')->where('item_idx', $idx)->value('idx');
        DB::table('idol_votes')->insert(['member_idx' => 1, 'idol_idx' => 1, 'heart_amount' => 15000]);
        DB::table('fan_garden_flowers')->where('idx', $flower)->update(['growth_stage' => 2]);
        $this->postJson($stage2, ['width' => 400])->assertOk();
        $this->putJson(route('fan-garden.save', 'actualAdmin'), ['revision' => 1, 'items' => [[
            'key' => 'flower:'.$flower, 'position_x' => 450, 'position_y' => 330, 'flip_x' => false,
        ]]])->assertOk();
        $this->assertDatabaseHas('fan_garden_placements', ['flower_idx' => $flower, 'position_x' => 450, 'position_y' => 330]);
        $removed = collect($this->deleteJson(route('admin.flower-products.images.destroy', [$other, 2]))
            ->assertOk()->json('products'))->keyBy('idx');
        $disk->assertExists($replacement->image_path);
        $this->assertFalse($removed[$other]['is_active']);
        $this->assertArrayNotHasKey(2, $removed[$other]['stages']);
        $this->assertSame('100.00', $removed[$idx]['probability']);
    }

    public function test_admin_copies_flower_product_with_independent_stage_rows_and_shared_files(): void
    {
        $this->database();
        $disk = Storage::fake('public');
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'copyAdmin01', 'nickname' => 'Admin', 'member_level' => 10]);
        $source = $this->flowerItem('rose');
        DB::table('fan_garden_items')->where('idx', $source)->update(['product_name' => '해바라기', 'appearance_weight' => 35]);
        DB::table('fan_garden_item_translations')->insert([
            ['item_idx' => $source, 'language_code' => 'ko', 'name' => '해바라기'],
            ['item_idx' => $source, 'language_code' => 'en', 'name' => 'Sunflower'],
        ]);
        $path = "fan-garden/flowers/products/{$source}/stage7/123e4567-e89b-12d3-a456-426614174000.webp";
        $disk->put($path, file_get_contents(public_path('images/fan-garden/rose.webp')));
        DB::table('fan_garden_growth_images')->insert([
            'item_idx' => $source, 'growth_stage' => 7, 'image_path' => $path,
            'display_width' => 80, 'display_height' => 60,
        ]);

        $this->postJson(route('admin.flower-products.copy', $source))->assertRedirect();
        $this->withSession(['member_idx' => 1])->get(route('admin.flower-products.index'))
            ->assertOk()->assertSee('data-copy-flower', false);
        $copy = $this
            ->postJson(route('admin.flower-products.copy', $source))->assertCreated()->json('idx');
        $this->assertNotSame($source, $copy);
        $this->assertDatabaseHas('fan_garden_items', [
            'idx' => $copy, 'product_name' => '[복사]해바라기', 'appearance_weight' => 35, 'is_active' => 0,
        ]);
        $this->assertDatabaseHas('fan_garden_item_translations', [
            'item_idx' => $copy, 'language_code' => 'en', 'name' => '[복사]Sunflower',
        ]);
        $this->assertDatabaseHas('fan_garden_growth_images', [
            'item_idx' => $copy, 'growth_stage' => 7, 'image_path' => $path,
            'display_width' => 80, 'display_height' => 60,
        ]);
        $this->postJson(route('admin.flower-products.images.update', [$copy, 7]), ['width' => 90])->assertOk();
        [$imageWidth, $imageHeight] = getimagesize($disk->path($path));
        $this->assertDatabaseHas('fan_garden_growth_images', [
            'item_idx' => $copy, 'growth_stage' => 7, 'display_width' => 90,
            'display_height' => (int) round(90 * $imageHeight / $imageWidth),
        ]);
        $this->assertDatabaseHas('fan_garden_growth_images', [
            'item_idx' => $source, 'growth_stage' => 7, 'display_width' => 80,
        ]);
        $this->deleteJson(route('admin.flower-products.images.destroy', [$copy, 7]))->assertOk();
        $disk->assertExists($path);
        $this->assertDatabaseHas('fan_garden_growth_images', ['item_idx' => $source, 'growth_stage' => 7]);
    }

    public function test_existing_flower_reconciles_stage_and_keeps_placement_and_growth_image(): void
    {
        $this->database();
        $this->editorFixtures();
        $disk = Storage::fake('public');
        DB::table('idols')->insert(['idx' => 1, 'status' => 'active', 'type' => 'individual', 'name' => 'Idol']);
        DB::table('fan_gardens')->insert(['idx' => 1, 'member_idx' => 1]);
        $itemIdx = $this->flowerItem('rose');
        DB::table('fan_garden_flowers')->insert([
            'idx' => 1, 'garden_idx' => 1, 'idol_idx' => 1, 'item_idx' => $itemIdx,
            'name' => 'Flower', 'species_code' => 'rose', 'color_code' => 'red',
            'rarity_code' => 'common', 'growth_stage' => 1,
        ]);
        DB::table('fan_garden_placements')->insert([
            'idx' => 1, 'garden_idx' => 1, 'flower_idx' => 1, 'position_x' => 340,
            'position_y' => 330, 'rotation_angle' => 90, 'flip_x' => 1, 'z_index' => 7,
        ]);
        DB::table('idol_votes')->insert(['member_idx' => 1, 'idol_idx' => 1, 'heart_amount' => 40000]);
        $path = 'fan-garden/flowers/test-growth-stage-4.webp';
        $disk->put($path, 'test');
        DB::table('fan_garden_growth_images')->insert([
            'item_idx' => $itemIdx, 'growth_stage' => 4, 'image_path' => $path,
            'display_width' => 100, 'display_height' => 180,
        ]);

        $state = app(\App\Support\FanGarden::class)->read(1, true);
        $flower = $state['items'][0];
        $this->assertSame(4, (int) DB::table('fan_garden_flowers')->where('idx', 1)->value('growth_stage'));
        $this->assertStringEndsWith('/test-growth-stage-4.webp', $flower['image']);
        $this->assertSame([100, 180, 340.0, 330.0, 90, true, 7], [
            $flower['width'], $flower['height'], $flower['position_x'], $flower['position_y'],
            $flower['rotation_angle'], $flower['flip_x'], $flower['z_index'],
        ]);
        $this->assertSame(1, DB::table('fan_garden_placements')->where('idx', 1)->count());
    }

    public function test_flower_upload_converts_png_and_gif_and_preserves_animation_and_shared_files(): void
    {
        if (!extension_loaded('imagick') || !\Imagick::queryFormats('WEBP')) {
            $this->markTestSkipped('Imagick with animated WebP support is required.');
        }
        $this->database();
        $disk = Storage::fake('public');
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'actualAdmin', 'nickname' => 'Admin', 'member_level' => 10]);
        $idx = DB::table('fan_garden_items')->where('item_code', 'system-flower-cherry')->value('idx');
        $stage = route('admin.flower-products.images.update', [$idx, 2]);
        $images = DB::table('fan_garden_growth_images')->where('item_idx', $idx)->where('growth_stage', 2);

        $png = new \Imagick;
        $png->newImage(16, 12, 'transparent', 'PNG');
        $draw = new \ImagickDraw;
        $draw->setFillColor('rgba(255,0,0,0.5)');
        $draw->rectangle(4, 3, 10, 8);
        $png->drawImage($draw);
        $this->withSession(['member_idx' => 1])->postJson($stage, [
            'width' => 80, 'image' => UploadedFile::fake()->createWithContent('transparent.png', $png->getImageBlob()),
        ])->assertOk();
        $pngPath = $images->value('image_path');
        $decoded = new \Imagick($disk->path($pngPath));
        $this->assertSame([7, 6, 'WEBP'], [$decoded->getImageWidth(), $decoded->getImageHeight(), $decoded->getImageFormat()]);
        $this->assertStringContainsString('VP8L', $disk->get($pngPath));
        $this->assertEqualsWithDelta(0.5, $decoded->getImagePixelColor(0, 0)->getColorValue(\Imagick::COLOR_ALPHA), 0.01);
        DB::table('fan_garden_growth_images')->insert([
            'item_idx' => $idx, 'growth_stage' => 3, 'image_path' => $pngPath, 'display_width' => 80, 'display_height' => 60,
        ]);

        foreach ([3, 0, 1] as $iterations) {
            $gif = new \Imagick;
            foreach ([[0, 'red'], [7, 'red'], [21, 'blue']] as [$delay, $color]) {
                $frame = new \Imagick;
                $frame->newImage(16, 12, 'transparent', 'GIF');
                $frame->setImageDelay($delay);
                $frame->setImageDispose(\Imagick::DISPOSE_BACKGROUND);
                $frameDraw = new \ImagickDraw;
                $frameDraw->setFillColor($color);
                if ($color === 'blue') {
                    $frameDraw->rectangle(8, 5, 14, 10);
                } else {
                    $frameDraw->rectangle(4, 3, 10, 8);
                }
                $frame->drawImage($frameDraw);
                $gif->addImage($frame);
            }
            $gif->setFirstIterator();
            $gif->setImageIterations($iterations);
            $previous = $images->value('image_path');
            $this->postJson($stage, [
                'width' => 80, 'image' => UploadedFile::fake()->createWithContent('animated.gif', $gif->getImagesBlob()),
            ])->assertOk();
            $saved = $images->first();
            $webp = $disk->get($saved->image_path);
            $this->assertSame(58, $saved->display_height);
            $this->assertSame($iterations, unpack('v', $webp, strpos($webp, 'ANIM') + 12)[1]);
            $this->assertSame(3, substr_count($webp, 'ANMF'));
            $offset = strpos($webp, 'ANMF');
            foreach ([0, 70, 210] as $delay) {
                $this->assertSame(pack('V', $delay), substr($webp, $offset + 20, 3)."\0");
                $offset += 8 + unpack('V', $webp, $offset + 4)[1];
            }
            $decoded = new \Imagick($disk->path($saved->image_path));
            $decoded->setFirstIterator();
            $this->assertSame(3, $decoded->getNumberImages());
            $this->assertSame([11, 8], [$decoded->getImageWidth(), $decoded->getImageHeight()]);
            $this->assertEquals(1, $decoded->getImagePixelColor(0, 0)->getColorValue(\Imagick::COLOR_RED));
            $decoded->setLastIterator();
            $this->assertEquals(0, $decoded->getImagePixelColor(0, 0)->getColorValue(\Imagick::COLOR_ALPHA));
            $this->assertEquals(1, $decoded->getImagePixelColor(10, 7)->getColorValue(\Imagick::COLOR_BLUE));
            if ($previous !== $pngPath) {
                $disk->assertMissing($previous);
            }
        }
        $disk->assertExists($pngPath);
        $this->assertCount(2, $disk->allFiles('fan-garden/flowers/products'));
        foreach ($disk->allFiles('fan-garden/flowers/products') as $path) {
            $this->assertStringEndsWith('.webp', $path);
        }

        DB::table('site_settings')->insert(['setting_key' => 'fan_garden_product_image_max_width', 'setting_value' => '6']);
        $this->postJson($stage, [
            'width' => 80, 'image' => UploadedFile::fake()->createWithContent('animated.gif', $gif->getImagesBlob()),
        ])->assertOk();
        $resized = new \Imagick($disk->path($images->value('image_path')));
        $resized->setFirstIterator();
        $this->assertSame([6, 4, 3], [$resized->getImageWidth(), $resized->getImageHeight(), $resized->getNumberImages()]);
        $this->assertGreaterThan(0.9, $resized->getImagePixelColor(0, 0)->getColorValue(\Imagick::COLOR_RED));
        $resized->setLastIterator();
        $this->assertGreaterThan(0.9, $resized->getImagePixelColor(5, 3)->getColorValue(\Imagick::COLOR_BLUE));
        $this->assertEqualsWithDelta(0, $resized->getImagePixelColor(0, 0)->getColorValue(\Imagick::COLOR_ALPHA), 0.03);
        $this->assertSame(210, $resized->getImageDelay() * 1000 / $resized->getImageTicksPerSecond());
        $resized->setFirstIterator();
        $this->assertSame(1, $resized->getImageIterations());
    }

    public function test_admin_cannot_plant_a_legacy_flower_before_growth_images_are_registered(): void
    {
        $this->database();
        $disk = Storage::fake('public');
        $disk->put('fan-garden/flowers/common/step1.webp', 'seed');
        $disk->put('fan-garden/flowers/legacy/cherry-blossom.webp', 'legacy flower');
        DB::table('members')->insert([
            'idx' => 1, 'member_code' => 'legacyAdmin01', 'nickname' => 'Admin', 'member_level' => 10,
        ]);
        DB::table('idols')->insert([
            'idx' => 1, 'slug' => 'legacy-target', 'name' => 'Legacy Target',
            'english_name' => 'Legacy Target', 'type' => 'individual', 'status' => 'active',
        ]);
        DB::table('fan_garden_items')->where('item_type', 'flower')
            ->where('item_code', '<>', 'system-flower-cherry')->update(['is_active' => 0]);
        $legacy = DB::table('fan_garden_items')->where('item_code', 'system-flower-cherry')->first();
        $seed = DB::table('fan_garden_items')->where('item_code', 'system-seed')->first();
        $this->assertDatabaseCount('fan_garden_growth_images', 1);
        $this->assertSame(100, \App\Support\FanGardenFlowerProducts::catalog()->firstWhere('idx', $legacy->idx)->eligible_weight);
        $this->assertSame(100, \App\Support\FanGardenSeedProducts::catalog()['seeds']->firstWhere('idx', $seed->idx)->eligible_weight);
        $this->withSession(['member_idx' => 1])->patchJson(route('admin.flower-products.update', $legacy->idx), [
            'product_name' => '기존 벚꽃', 'appearance_weight' => 100, 'is_active' => 1,
        ])->assertOk();

        $this->assertSame(0, \App\Support\FanGardenFlowerProducts::catalog(forPlanting: true)
            ->firstWhere('idx', $legacy->idx)->eligible_weight);
        $this->post(route('fan-garden.plant', 'legacyAdmin01'), ['idol_idx' => 1])
            ->assertSessionHasErrors('idol_idx');
        $this->assertDatabaseCount('fan_garden_flowers', 0);
        $this->assertNull(\App\Support\FanGardenSeedProducts::chooseFlowerForSeed((int) $seed->idx, true));

        $disk->delete('fan-garden/flowers/legacy/cherry-blossom.webp');
        $this->assertSame(0, \App\Support\FanGardenFlowerProducts::catalog()->firstWhere('idx', $legacy->idx)->eligible_weight);
    }

    public function test_admin_only_seeds_and_flowers_are_filtered_before_weighted_selection(): void
    {
        $this->database();
        $disk = Storage::fake('public');
        $disk->put('fan-garden/flowers/common/step1.webp', 'seed');
        $disk->put('fan-garden/flowers/legacy/cherry-blossom.webp', 'flower');
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'seedAdmin01', 'nickname' => 'Admin', 'member_level' => 10]);
        DB::table('idols')->insert(['idx' => 1, 'slug' => 'seed-target', 'name' => 'Target', 'english_name' => 'Target',
            'type' => 'individual', 'status' => 'active']);
        DB::table('fan_garden_items')->where('item_type', 'flower')->where('item_code', '<>', 'system-flower-cherry')
            ->update(['is_active' => 0]);
        $seed = DB::table('fan_garden_items')->where('item_code', 'system-seed')->value('idx');
        $flower = DB::table('fan_garden_items')->where('item_code', 'system-flower-cherry')->value('idx');
        foreach (range(2, 7) as $stage) {
            $path = "fan-garden/flowers/products/{$flower}/stage{$stage}/test.webp";
            $disk->put($path, 'stage image');
            DB::table('fan_garden_growth_images')->insert([
                'item_idx' => $flower, 'growth_stage' => $stage, 'image_path' => $path,
                'display_width' => 68, 'display_height' => 68,
            ]);
        }
        $fields = ['product_name' => '테스트 상품', 'appearance_weight' => 100, 'is_active' => 1, 'is_admin_only' => 1];
        $this->withSession(['member_idx' => 1])->patchJson(route('admin.seed-products.update', $seed), $fields)->assertOk();
        $this->patchJson(route('admin.flower-products.update', $flower), $fields)->assertOk();
        $this->assertNull(\App\Support\FanGardenSeedProducts::choose());
        $this->assertNull(\App\Support\FanGardenFlowerProducts::choose());
        $finalImage = "fan-garden/flowers/products/{$flower}/stage7/test.webp";
        $disk->delete($finalImage);
        $this->post(route('fan-garden.plant', 'seedAdmin01'), ['idol_idx' => 1])->assertSessionHasErrors('idol_idx');
        $this->assertDatabaseCount('fan_garden_flowers', 0);

        $disk->put($finalImage, 'final stage image');
        $this->post(route('fan-garden.plant', 'seedAdmin01'), ['idol_idx' => 1])->assertRedirect();
        $this->assertDatabaseHas('fan_garden_flowers', ['seed_item_idx' => $seed, 'item_idx' => $flower]);
        $this->patchJson(route('admin.seed-products.update', $seed), array_replace($fields, ['is_admin_only' => 0]))->assertOk();
        $this->assertNull(\App\Support\FanGardenSeedProducts::choose());
        $this->patchJson(route('admin.flower-products.update', $flower), array_replace($fields, ['is_admin_only' => 0]))->assertOk();
        $this->assertSame([$seed, $flower], array_map(fn ($product) => $product->idx, \App\Support\FanGardenSeedProducts::choose()));
    }

    public function test_seed_weights_select_persist_and_render_the_selected_products(): void
    {
        $this->database();
        $disk = Storage::fake('public');
        $disk->put('fan-garden/flowers/common/step1.webp', 'seed');
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'seedAdmin01', 'nickname' => 'Admin', 'member_level' => 10]);
        DB::table('idols')->insert([
            ['idx' => 1, 'slug' => 'seed-target-one', 'name' => 'Target One', 'english_name' => 'Target One', 'type' => 'individual', 'status' => 'active'],
            ['idx' => 2, 'slug' => 'seed-target-two', 'name' => 'Target Two', 'english_name' => 'Target Two', 'type' => 'individual', 'status' => 'active'],
        ]);
        $defaultSeed = DB::table('fan_garden_items')->where('item_code', 'system-seed')->value('idx');
        DB::table('fan_garden_items')->where('idx', $defaultSeed)->update(['appearance_weight' => 0]);
        $seed = DB::table('fan_garden_items')->insertGetId([
            'item_code' => 'test-seed', 'item_type' => 'seed', 'category_code' => 'flowers',
            'product_name' => '테스트 씨앗', 'image_path' => 'fan-garden/flowers/common/step1.webp',
            'display_width' => 22, 'display_height' => 22, 'appearance_weight' => 100,
        ]);
        $seedImage = "fan-garden/flowers/seeds/{$seed}/123e4567-e89b-12d3-a456-426614174000.webp";
        $disk->put($seedImage, 'seed image');
        DB::table('fan_garden_items')->where('idx', $seed)->update(['image_path' => $seedImage, 'display_width' => 30, 'display_height' => 40]);
        $flowers = DB::table('fan_garden_items')->where('item_type', 'flower')->orderBy('idx')->pluck('idx');
        $first = $flowers[0];
        $second = $flowers[1];
        DB::table('fan_garden_items')->whereNotIn('idx', [$first, $second])->where('item_type', 'flower')->update(['is_active' => 0]);
        foreach ([$first, $second] as $flowerIdx) {
            foreach (range(2, 7) as $stage) {
                $path = "fan-garden/flowers/test-{$flowerIdx}-stage-{$stage}.webp";
                $disk->put($path, 'flower image');
                DB::table('fan_garden_growth_images')->insert([
                    'item_idx' => $flowerIdx, 'growth_stage' => $stage, 'image_path' => $path,
                    'display_width' => 50, 'display_height' => 80,
                ]);
            }
        }
        DB::table('fan_garden_items')->where('idx', $defaultSeed)->update(['appearance_weight' => 100]);
        DB::table('fan_garden_items')->where('idx', $seed)->update(['appearance_weight' => 300]);
        $seedCatalog = \App\Support\FanGardenSeedProducts::catalog()['seeds'];
        $this->assertEquals(25, 100 * $seedCatalog->firstWhere('idx', $defaultSeed)->eligible_weight / $seedCatalog->sum('eligible_weight'));
        $this->assertEquals(75, 100 * $seedCatalog->firstWhere('idx', $seed)->eligible_weight / $seedCatalog->sum('eligible_weight'));
        DB::table('fan_garden_items')->where('idx', $defaultSeed)->update(['appearance_weight' => 0]);
        DB::table('fan_garden_items')->where('idx', $seed)->update(['appearance_weight' => 100]);

        $url = route('admin.seed-products.flower-weights.update', $seed);
        $this->withSession(['member_idx' => 1])->putJson($url, ['multipliers' => [
            $first => '0.5', $second => '2',
        ]])->assertOk();
        $this->assertDatabaseCount('fan_garden_seed_flower_weights', 2);
        $catalog = \App\Support\FanGardenSeedProducts::catalog()['seeds']->firstWhere('idx', $seed);
        $this->assertEquals(20.0, 100 * $catalog->flowers[0]->effective_units / $catalog->flower_weight_total);
        $this->assertEquals(80.0, 100 * $catalog->flowers[1]->effective_units / $catalog->flower_weight_total);
        $newFlower = $this->postJson(route('admin.flower-products.store'), [
            'product_name' => '새 꽃', 'appearance_weight' => 100,
        ])->assertCreated()->json('idx');
        $this->assertSame('1.000', \App\Support\FanGardenSeedProducts::catalog()['seeds']
            ->firstWhere('idx', $seed)->flowers->firstWhere('idx', $newFlower)->multiplier);
        $modalFlowers = collect($this->getJson(route('admin.seed-products.index'))->assertOk()->json('products'))
            ->firstWhere('idx', $seed)['flowers'];
        $this->assertSame('새 꽃', collect($modalFlowers)->firstWhere('idx', $newFlower)['name']);
        $this->assertNull(collect($modalFlowers)->firstWhere('idx', $newFlower)['image']);
        $this->assertSame('벚꽃', collect($modalFlowers)->firstWhere('idx', $first)['name']);
        $this->assertStringContainsString("test-{$first}-stage-7.webp", collect($modalFlowers)->firstWhere('idx', $first)['image']);
        $this->assertEquals(0.5, collect($modalFlowers)->firstWhere('idx', $first)['multiplier']);
        $this->assertDatabaseMissing('fan_garden_seed_flower_weights', ['seed_item_idx' => $seed, 'flower_item_idx' => $newFlower]);
        $this->putJson($url, ['multipliers' => [$first => '1', $second => '10']])->assertOk();
        $this->assertDatabaseCount('fan_garden_seed_flower_weights', 1);
        $this->assertDatabaseHas('fan_garden_seed_flower_weights', [
            'seed_item_idx' => $seed, 'flower_item_idx' => $second, 'multiplier' => 10,
        ]);
        $this->putJson($url, ['multipliers' => [$first => '0', $second => '0.5']])->assertOk();
        $this->assertDatabaseHas('fan_garden_seed_flower_weights', [
            'seed_item_idx' => $seed, 'flower_item_idx' => $second, 'multiplier' => 0.5,
        ]);
        $this->get(route('admin.seed-products.index'))->assertOk()->assertViewHas('products', fn ($rows) =>
            collect($rows)->firstWhere('idx', $seed)['probability'] === '100.00'
            && collect($rows)->firstWhere('idx', $seed)['flowers'][1]['probability'] === '100.00');

        $garden = app(\App\Support\FanGarden::class);
        $garden->plant(1, 1);
        $planted = DB::table('fan_garden_flowers')->where('idol_idx', 1)->first();
        $this->assertSame([$seed, $second], [(int) $planted->seed_item_idx, (int) $planted->item_idx]);
        $stageOne = $garden->read(1, true)['items'][0];
        $this->assertSame([30, 40], [$stageOne['width'], $stageOne['height']]);
        $this->assertStringEndsWith('123e4567-e89b-12d3-a456-426614174000.webp', $stageOne['image']);
        $this->assertStringNotContainsString("test-{$second}-stage-2.webp", json_encode($stageOne));
        $this->assertArrayNotHasKey('item_idx', $stageOne);
        $this->assertStringNotContainsString("test-{$second}-stage-2.webp", (string) $stageOne['fallback_image']);
        $changedSeedImage = "fan-garden/flowers/seeds/{$seed}/123e4567-e89b-12d3-a456-426614174001.webp";
        $disk->put($changedSeedImage, 'replacement seed');
        DB::table('fan_garden_items')->where('idx', $seed)->update([
            'image_path' => $changedSeedImage, 'display_width' => 36, 'display_height' => 48,
        ]);
        $changedStageOne = $garden->read(1, true)['items'][0];
        $this->assertSame([36, 48], [$changedStageOne['width'], $changedStageOne['height']]);
        $this->assertStringEndsWith('123e4567-e89b-12d3-a456-426614174001.webp', $changedStageOne['image']);
        $placement = DB::table('fan_garden_placements')->where('flower_idx', $planted->idx)->first();
        DB::table('idol_votes')->insert(['member_idx' => 1, 'idol_idx' => 1, 'heart_amount' => 15000]);
        $stageTwo = $garden->read(1, true)['items'][0];
        $this->assertStringEndsWith("test-{$second}-stage-2.webp", $stageTwo['image']);
        $this->assertSame([50, 80, (float) $placement->position_x, (float) $placement->position_y, (int) $placement->z_index], [
            $stageTwo['width'], $stageTwo['height'], $stageTwo['position_x'], $stageTwo['position_y'], $stageTwo['z_index'],
        ]);
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => $planted->idx, 'growth_stage' => 2, 'seed_item_idx' => $seed, 'item_idx' => $second]);
        $this->putJson($url, ['multipliers' => [$first => '0', $second => '0']])->assertOk();
        $this->postJson(route('fan-garden.plant', 'seedAdmin01'), ['idol_idx' => 2])->assertUnprocessable();
        $this->assertDatabaseHas('fan_garden_flowers', ['idx' => $planted->idx, 'item_idx' => $second]);
        DB::table('fan_garden_items')->where('idx', $seed)->update(['is_active' => 0]);
        $this->assertStringEndsWith("test-{$second}-stage-2.webp", $garden->read(1, true)['items'][0]['image']);
    }

    public function test_seed_upload_replaces_only_the_final_webp_after_success(): void
    {
        if (!extension_loaded('imagick') || !\Imagick::queryFormats('WEBP')) {
            $this->markTestSkipped('Imagick with WebP support is required for seed image uploads.');
        }
        $this->database();
        $disk = Storage::fake('public');
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'seedAdmin01', 'nickname' => 'Admin', 'member_level' => 10]);
        $this->withSession(['member_idx' => 1]);
        $idx = $this->postJson(route('admin.seed-products.store'), [
            'product_name' => '새 씨앗', 'appearance_weight' => 100,
        ])->assertCreated()->json('idx');
        $this->patchJson(route('admin.seed-products.update', $idx), [
            'product_name' => '새 씨앗', 'appearance_weight' => 100, 'is_active' => 1,
        ])->assertUnprocessable();
        $imageRoute = route('admin.seed-products.image.update', $idx);
        $png = new \Imagick;
        $png->newImage(16, 12, 'transparent', 'PNG');
        $transparent = $png->getImageBlob();
        $png->importImagePixels(3, 2, 1, 1, 'RGBA', \Imagick::PIXEL_CHAR, [192, 95, 37, 1]);
        $png->importImagePixels(10, 6, 1, 1, 'RGBA', \Imagick::PIXEL_CHAR, [67, 103, 197, 127]);
        $png->setImagePage(16, 12, 7, 9);
        $this->postJson($imageRoute, ['width' => 80, 'image' => UploadedFile::fake()
            ->createWithContent('seed.png', $png->getImageBlob())])->assertOk();
        $initial = DB::table('fan_garden_items')->where('idx', $idx)->first();
        $this->assertSame([80, 50], [(int) $initial->display_width, (int) $initial->display_height]);
        $this->assertStringContainsString('VP8L', $disk->get($initial->image_path));
        $decoded = new \Imagick($disk->path($initial->image_path));
        $this->assertSame([8, 5], [$decoded->getImageWidth(), $decoded->getImageHeight()]);
        $this->assertSame([192, 95, 37, 1], $decoded->exportImagePixels(0, 0, 1, 1, 'RGBA', \Imagick::PIXEL_CHAR));
        $this->assertSame([67, 103, 197, 127], $decoded->exportImagePixels(7, 4, 1, 1, 'RGBA', \Imagick::PIXEL_CHAR));
        $this->assertSame([0], $decoded->exportImagePixels(3, 2, 1, 1, 'A', \Imagick::PIXEL_CHAR));
        $this->postJson($imageRoute, ['width' => 100, 'image' => UploadedFile::fake()
            ->createWithContent('transparent.png', $transparent)])->assertUnprocessable()
            ->assertJsonPath('errors.image.0', '이미지가 완전히 투명합니다. 보이는 픽셀이 있는 이미지를 선택해 주세요.');
        $this->assertDatabaseHas('fan_garden_items', [
            'idx' => $idx, 'image_path' => $initial->image_path, 'display_width' => 80, 'display_height' => 50,
        ]);
        $disk->assertExists($initial->image_path);
        $pngChunk = static fn (string $name, string $bytes): string =>
            pack('N', strlen($bytes)).$name.$bytes.pack('N', crc32($name.$bytes));
        $highDepth = "\x89PNG\r\n\x1a\n"
            .$pngChunk('IHDR', pack('NNCCCCC', 1, 1, 16, 6, 0, 0, 0))
            .$pngChunk('IDAT', gzcompress("\0".pack('nnnn', 32768, 0, 0, 1)))
            .$pngChunk('IEND', '');
        $this->postJson($imageRoute, ['width' => 100, 'image' => UploadedFile::fake()
            ->createWithContent('16-bit.png', $highDepth)])->assertUnprocessable()
            ->assertJsonPath('errors.image.0', '이 PNG의 16비트 색상 또는 투명도를 WebP에 그대로 저장할 수 없습니다. 8비트 PNG를 선택해 주세요.');
        $this->assertDatabaseHas('fan_garden_items', [
            'idx' => $idx, 'image_path' => $initial->image_path, 'display_width' => 80, 'display_height' => 50,
        ]);
        $this->postJson($imageRoute, ['width' => 80, 'image' => UploadedFile::fake()
            ->createWithContent('broken.webp', 'invalid')])->assertUnprocessable();
        $this->assertSame($initial->image_path, DB::table('fan_garden_items')->where('idx', $idx)->value('image_path'));
        $gif = new \Imagick;
        foreach (['red', 'blue'] as $color) {
            $frame = new \Imagick;
            $frame->newImage(16, 12, $color, 'GIF');
            $frame->setImageDelay(7);
            $gif->addImage($frame);
        }
        DB::table('site_settings')->insert(['setting_key' => 'fan_garden_product_image_max_width', 'setting_value' => '8']);
        $this->postJson($imageRoute, ['width' => 64, 'image' => UploadedFile::fake()
            ->createWithContent('seed.gif', $gif->getImagesBlob())])->assertOk();
        $replacement = DB::table('fan_garden_items')->where('idx', $idx)->first();
        $this->assertSame([64, 48], [(int) $replacement->display_width, (int) $replacement->display_height]);
        $this->assertSame([8, 6], array_slice(getimagesize($disk->path($replacement->image_path)), 0, 2));
        $this->assertSame(2, substr_count($disk->get($replacement->image_path), 'ANMF'));
        $disk->assertMissing($initial->image_path);
        $this->assertCount(1, $disk->allFiles("fan-garden/flowers/seeds/{$idx}"));
        $this->patchJson(route('admin.seed-products.update', $idx), [
            'product_name' => '새 씨앗', 'appearance_weight' => 100, 'is_active' => 1,
        ])->assertOk();
    }

    public function test_admin_ordinary_products_keep_catalog_and_duration_rules(): void
    {
        $this->database();
        Storage::fake('public');
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'productAdmin01', 'nickname' => 'Admin', 'member_level' => 10]);
        $this->withSession(['member_idx' => 1]);
        $fields = [
            'product_name' => '장식 화분', 'category_code' => 'accessories', 'item_type' => 'placeable',
            'heart_price' => 120, 'duration_mode' => 'days', 'duration_days' => 30,
            'is_flippable' => 1, 'is_rotatable' => 0, 'is_removable' => 1, 'is_deletable' => 1,
        ];
        $this->get(route('admin.products.index'))->assertOk()
            ->assertViewHas('products', fn ($items) =>
                collect($items)->every(fn ($item) => in_array($item['item_type'], ['placeable', 'background'], true)))
            ->assertViewHas('categories', fn ($categories) => $categories === config('fan_garden.product_categories'))
            ->assertSeeInOrder(['value="people"', 'value="seasonal"', 'value="others"'], false);
        foreach (['flowers', 'night_scenes', 'pots', 'POTS'] as $code) {
            $this->postJson(route('admin.products.store'), array_replace($fields, ['category_code' => $code]))
                ->assertUnprocessable()->assertJsonValidationErrors('category_code');
        }
        $idx = $this->postJson(route('admin.products.store'), $fields)->assertCreated()->json('idx');
        $this->assertDatabaseHas('fan_garden_items', ['idx' => $idx, 'duration_days' => 30, 'heart_price' => 120, 'is_active' => 0]);
        $this->patchJson(route('admin.products.update', $idx), $fields + ['is_active' => 1, 'is_on_sale' => 1])->assertUnprocessable();
        $this->patchJson(route('admin.products.update', $idx), array_replace($fields, ['item_type' => 'background'])
            + ['is_active' => 0, 'is_on_sale' => 0])->assertUnprocessable();
        $this->patchJson(route('admin.products.update', $idx), array_replace($fields, ['category_code' => 'night_scenes'])
            + ['is_active' => 0, 'is_on_sale' => 0])->assertUnprocessable()->assertJsonValidationErrors('category_code');
        $this->patchJson(route('admin.products.update', $idx), array_replace($fields, [
            'heart_price' => 220, 'duration_mode' => 'permanent', 'sales_limit' => 20,
        ]) + ['is_active' => 0, 'is_on_sale' => 0])->assertOk();
        $this->assertDatabaseHas('fan_garden_items', ['idx' => $idx, 'heart_price' => 220, 'duration_days' => null, 'sales_limit' => 20]);
        $this->patchJson(route('admin.products.update', $idx), $fields + [
            'is_active' => 0, 'is_on_sale' => 0, 'sales_limit' => -1,
        ])->assertUnprocessable()->assertJsonValidationErrors('sales_limit');
        $this->assertDatabaseHas('fan_garden_item_translations', ['item_idx' => $idx, 'language_code' => 'ko', 'name' => '장식 화분']);
        $background = $this->postJson(route('admin.products.store'), array_replace($fields, [
            'product_name' => '밤하늘', 'category_code' => 'backgrounds', 'item_type' => 'background',
            'is_flippable' => 1, 'is_rotatable' => 1,
        ]))->assertCreated()->json('idx');
        $this->assertDatabaseHas('fan_garden_items', [
            'idx' => $background, 'category_code' => 'backgrounds', 'item_type' => 'background',
            'display_width' => 900, 'display_height' => 440, 'is_flippable' => 0, 'is_rotatable' => 0,
        ]);
        $this->patchJson(route('admin.products.update', $background), array_replace($fields, [
            'product_name' => '장식 배경', 'category_code' => 'accessories', 'item_type' => 'background',
        ]) + ['is_active' => 0, 'is_on_sale' => 0])->assertOk();
        $this->assertDatabaseHas('fan_garden_items', [
            'idx' => $background, 'category_code' => 'accessories', 'item_type' => 'background',
        ]);
        foreach (['people', 'seasonal'] as $category) {
            $this->patchJson(route('admin.products.update', $idx), array_replace($fields, [
                'category_code' => $category,
            ]) + ['is_active' => 0, 'is_on_sale' => 0])->assertOk();
            $this->assertDatabaseHas('fan_garden_items', ['idx' => $idx, 'category_code' => $category]);
        }
    }

    public function test_admin_copies_general_product_without_copying_ownership_and_keeps_shared_image(): void
    {
        $this->database();
        $disk = Storage::fake('public');
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'productCopy01', 'nickname' => 'Admin', 'member_level' => 10]);
        $source = DB::table('fan_garden_items')->where('item_code', 'system-pot')->value('idx');
        $this->assertNotNull($source);
        $path = "fan-garden/products/{$source}/123e4567-e89b-12d3-a456-426614174000.webp";
        $disk->put($path, file_get_contents(public_path('images/fan-garden/default-pot.webp')));
        DB::table('fan_garden_items')->where('idx', $source)->update([
            'product_name' => '장식 화분', 'image_path' => $path, 'display_width' => 68,
            'display_height' => 57, 'heart_price' => 250, 'duration_days' => 30,
            'sales_limit' => 5, 'is_admin_only' => 1, 'is_active' => 1, 'is_on_sale' => 1,
        ]);
        DB::table('fan_garden_item_translations')->insert([
            ['item_idx' => $source, 'language_code' => 'ko', 'name' => '장식 화분'],
            ['item_idx' => $source, 'language_code' => 'en', 'name' => 'Decorative Pot'],
        ]);
        $this->postJson(route('admin.products.copy', $source))->assertRedirect();
        $copy = $this->withSession(['member_idx' => 1])->postJson(route('admin.products.copy', $source))
            ->assertCreated()->json('idx');
        $this->assertNotSame($source, $copy);
        $this->assertDatabaseHas('fan_garden_items', [
            'idx' => $copy, 'product_name' => '[복사]장식 화분', 'category_code' => 'accessories',
            'image_path' => $path, 'display_width' => 68, 'display_height' => 57,
            'heart_price' => 250, 'duration_days' => 30, 'sales_limit' => 5, 'is_admin_only' => 1,
            'is_active' => 0, 'is_on_sale' => 0, 'welcome_enabled' => 0, 'welcome_auto_place' => 0,
        ]);
        $this->assertDatabaseHas('fan_garden_item_translations', [
            'item_idx' => $copy, 'language_code' => 'en', 'name' => '[복사]Decorative Pot',
        ]);
        $this->postJson(route('admin.products.image.update', $copy), ['width' => 70])->assertOk();
        $this->assertDatabaseHas('fan_garden_items', ['idx' => $source, 'display_width' => 68, 'image_path' => $path]);
        $this->assertDatabaseHas('fan_garden_items', ['idx' => $copy, 'display_width' => 70, 'image_path' => $path]);
        $disk->assertExists($path);
        $this->assertDatabaseCount('fan_garden_inventory', 0);
        $this->assertDatabaseCount('fan_garden_placements', 0);
    }

    public function test_ordinary_product_upload_trims_pots_and_decorations_but_keeps_background_canvas(): void
    {
        if (!extension_loaded('imagick') || !\Imagick::queryFormats('WEBP')) {
            $this->markTestSkipped('Imagick with WebP support is required for product image uploads.');
        }
        $this->database();
        $disk = Storage::fake('public');
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'productAdmin01', 'nickname' => 'Admin', 'member_level' => 10]);
        $this->withSession(['member_idx' => 1]);
        $png = new \Imagick;
        $png->newImage(16, 12, 'transparent', 'PNG');
        $png->importImagePixels(3, 2, 1, 1, 'RGBA', \Imagick::PIXEL_CHAR, [192, 95, 37, 1]);
        $png->importImagePixels(10, 6, 1, 1, 'RGBA', \Imagick::PIXEL_CHAR, [67, 103, 197, 255]);

        $pot = DB::table('fan_garden_items')->where('item_code', 'system-pot');
        $potRoute = route('admin.products.image.update', $pot->value('idx'));
        $wide = new \Imagick;
        $wide->newImage(400, 20, 'rgba(67,103,197,0.5)', 'PNG');
        $this->postJson($potRoute, [
            'width' => 80, 'image' => UploadedFile::fake()->createWithContent('wide.png', $wide->getImageBlob()),
        ])->assertOk();
        $original = $pot->first();
        $this->assertSame([300, 15], array_slice(getimagesize($disk->path($original->image_path)), 0, 2));
        $originalBytes = $disk->get($original->image_path);
        $this->put(route('admin.growth-settings.update'), [
            'maximum_image_width' => 4, 'rate' => 100, 'thresholds' => [1 => 100, 2 => 150, 3 => 250, 4 => 400, 5 => 700, 6 => 1000, 7 => 1500],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals($original, $pot->first());
        $this->assertSame($originalBytes, $disk->get($original->image_path));
        $this->postJson($potRoute, [
            'width' => 80, 'image' => UploadedFile::fake()->createWithContent('padded.png', $png->getImageBlob()),
        ])->assertOk();
        $replacement = $pot->first();
        $this->assertSame([80, 60], [$replacement->display_width, $replacement->display_height]);
        $resized = new \Imagick($disk->path($replacement->image_path));
        $this->assertSame([4, 3], [$resized->getImageWidth(), $resized->getImageHeight()]);
        $this->assertStringContainsString('VP8L', $disk->get($replacement->image_path));
        $alpha = $resized->exportImagePixels(0, 0, 4, 3, 'A', \Imagick::PIXEL_CHAR);
        $this->assertNotEmpty(array_filter($alpha, fn ($value) => $value > 0 && $value < 255));

        $tall = new \Imagick;
        $tall->newImage(3, 12, 'rgba(67,103,197,0.5)', 'PNG');
        foreach ([
            ['accessories', 'placeable', $tall, [3, 12], [80, 320]],
            ['backgrounds', 'background', $png, [16, 12], [900, 440]],
        ] as [$category, $type, $image, $pixels, $display]) {
            $idx = $this->postJson(route('admin.products.store'), [
                'product_name' => '이미지 시험', 'category_code' => $category, 'item_type' => $type,
                'heart_price' => 0, 'duration_mode' => 'permanent', 'is_flippable' => 0,
                'is_rotatable' => 0, 'is_removable' => 1, 'is_deletable' => 1,
            ])->assertCreated()->json('idx');
            $this->postJson(route('admin.products.image.update', $idx), [
                'width' => 80, 'image' => UploadedFile::fake()->createWithContent('product.png', $image->getImageBlob()),
            ])->assertOk();
            $product = DB::table('fan_garden_items')->where('idx', $idx)->first();
            $this->assertSame($pixels, array_slice(getimagesize($disk->path($product->image_path)), 0, 2));
            $this->assertSame($display, [$product->display_width, $product->display_height]);
        }
    }

    public function test_general_product_member_counts_use_valid_distinct_inventory_and_active_placements(): void
    {
        $this->database();
        DB::table('members')->insert([
            ['idx' => 1, 'member_code' => 'countAdmin01', 'nickname' => 'Admin', 'member_level' => 10],
            ['idx' => 2, 'member_code' => 'countMember02', 'nickname' => 'Member', 'member_level' => 1],
        ]);
        DB::table('fan_garden_items')->insert([
            ['idx' => 100, 'item_code' => 'product-count-a', 'product_name' => '소품', 'category_code' => 'accessories',
                'item_type' => 'placeable', 'image_path' => '', 'display_width' => 68, 'display_height' => 68],
            ['idx' => 101, 'item_code' => 'product-count-b', 'product_name' => '배경', 'category_code' => 'backgrounds',
                'item_type' => 'background', 'image_path' => '', 'display_width' => 900, 'display_height' => 440],
        ]);
        foreach ([
            ['idx' => 1, 'member_idx' => 1, 'item_idx' => 100, 'acquisition_type' => 'purchase'],
            ['idx' => 2, 'member_idx' => 1, 'item_idx' => 100, 'acquisition_type' => 'grant'],
            ['idx' => 3, 'member_idx' => 2, 'item_idx' => 100, 'acquisition_type' => 'purchase', 'expired_at' => now()],
            ['idx' => 4, 'member_idx' => 2, 'item_idx' => 100, 'acquisition_type' => 'grant', 'deleted_at' => now()],
            ['idx' => 5, 'member_idx' => 2, 'item_idx' => 100, 'acquisition_type' => 'purchase'],
            ['idx' => 6, 'member_idx' => 2, 'item_idx' => 101, 'acquisition_type' => 'grant'],
        ] as $inventory) {
            DB::table('fan_garden_inventory')->insert($inventory);
        }
        DB::table('fan_garden_item_transactions')->insert([
            'idx' => 1, 'member_idx' => 2, 'item_idx' => 100, 'inventory_idx' => 5,
            'transaction_type' => 'acquire', 'acquisition_reason' => 'purchase',
            'heart_amount' => 0, 'operation_key' => 'count-refund',
        ]);
        DB::table('fan_garden_item_refunds')->insert([
            'purchase_transaction_idx' => 1, 'inventory_idx' => 5, 'member_idx' => 2,
            'administrator_idx' => 1, 'heart_amount' => 0, 'reason' => '검증',
        ]);
        foreach ([
            ['idx' => 1, 'member_idx' => 1],
            ['idx' => 2, 'member_idx' => 2, 'background_inventory_idx' => 6],
        ] as $garden) {
            DB::table('fan_gardens')->insert($garden);
        }
        DB::table('fan_garden_placements')->insert([
            ['garden_idx' => 1, 'inventory_idx' => 1, 'position_x' => 100, 'position_y' => 200, 'z_index' => 1],
            ['garden_idx' => 1, 'inventory_idx' => 2, 'position_x' => 200, 'position_y' => 200, 'z_index' => 2],
        ]);

        $products = $this->withSession(['member_idx' => 1])->get(route('admin.products.index'))->assertOk()->viewData('products');
        $byId = collect($products)->keyBy('idx');
        $this->assertSame([1, 1], [$byId[100]['owning_members'], $byId[100]['using_members']]);
        $this->assertSame([1, 1], [$byId[101]['owning_members'], $byId[101]['using_members']]);
    }

    public function test_general_product_deletion_preserves_references_and_shared_images(): void
    {
        $this->database();
        $disk = Storage::fake('public');
        $path = 'fan-garden/products/100/123e4567-e89b-12d3-a456-426614174000.webp';
        $disk->put($path, 'shared image');
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'deleteAdmin01', 'nickname' => 'Admin', 'member_level' => 10]);
        $base = ['category_code' => 'accessories', 'item_type' => 'placeable', 'image_path' => $path,
            'display_width' => 68, 'display_height' => 68];
        DB::table('fan_garden_items')->insert(['idx' => 100, 'item_code' => 'product-original', 'product_name' => '원본 상품'] + $base);
        DB::table('fan_garden_items')->insert(['idx' => 101, 'item_code' => 'product-copy', 'product_name' => '복사 상품'] + $base);
        $url = route('admin.products.destroy', 100);
        $this->deleteJson($url)->assertRedirect();
        $this->withSession(['member_idx' => 1])->deleteJson($url)->assertOk()->assertJsonPath('permanent', true);
        $this->assertDatabaseMissing('fan_garden_items', ['idx' => 100]);
        $disk->assertExists($path);

        DB::table('fan_garden_inventory')->insert(['idx' => 1, 'member_idx' => 1, 'item_idx' => 101,
            'acquisition_type' => 'purchase', 'acquired_at' => now()]);
        $this->deleteJson(route('admin.products.destroy', 101))->assertOk()->assertJsonPath('permanent', false);
        $this->assertDatabaseHas('fan_garden_items', ['idx' => 101, 'is_active' => 0, 'is_on_sale' => 0]);
        $this->assertNotNull(DB::table('fan_garden_items')->where('idx', 101)->value('deleted_at'));
        $disk->assertExists($path);
        $this->get(route('admin.products.index'))->assertOk()->assertDontSee('복사 상품');

        $privatePath = 'fan-garden/products/102/123e4567-e89b-12d3-a456-426614174001.webp';
        $disk->put($privatePath, 'unshared image');
        DB::table('fan_garden_items')->insert(['idx' => 102, 'item_code' => 'product-unshared',
            'product_name' => '독립 상품', 'image_path' => $privatePath] + array_diff_key($base, ['image_path' => true]));
        $this->deleteJson(route('admin.products.destroy', 102))->assertOk()->assertJsonPath('permanent', true);
        $disk->assertMissing($privatePath);
        $this->deleteJson(route('admin.products.destroy', 102))->assertNotFound();
    }

    public function test_unused_legacy_pot_can_be_deleted_but_other_system_products_remain_protected(): void
    {
        $this->database();
        DB::table('members')->insert(['idx' => 1, 'member_code' => 'potDeleteAdmin', 'nickname' => 'Admin', 'member_level' => 10]);
        $pot = DB::table('fan_garden_items')->where('item_code', 'system-pot')->value('idx');
        $this->assertNotNull($pot);
        $this->withSession(['member_idx' => 1]);

        $this->deleteJson(route('admin.products.destroy', $pot))->assertOk()->assertJsonPath('permanent', true);
        $this->assertDatabaseMissing('fan_garden_items', ['idx' => $pot]);
        $this->assertDatabaseMissing('fan_garden_item_translations', ['item_idx' => $pot]);

        DB::table('fan_garden_items')->insert([
            'idx' => 200, 'item_code' => 'system-required-decoration', 'product_name' => '필수 상품',
            'category_code' => 'accessories', 'item_type' => 'placeable', 'image_path' => '',
            'display_width' => 68, 'display_height' => 68,
        ]);
        $this->deleteJson(route('admin.products.destroy', 200))->assertUnprocessable()
            ->assertJsonValidationErrors(['product' => '필수 시스템 상품은 삭제할 수 없습니다.']);
        $this->assertDatabaseHas('fan_garden_items', ['idx' => 200, 'deleted_at' => null]);
    }

    protected function database(): void
    {
        DB::statement('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, updated_by_member_idx INTEGER, updated_at TEXT)');
        DB::statement("CREATE TABLE members (idx INTEGER PRIMARY KEY, member_code TEXT, email TEXT, nickname TEXT, country_code TEXT, profile_image_path TEXT, heart_balance INTEGER DEFAULT 0, member_level INTEGER DEFAULT 1, is_dummy INTEGER DEFAULT 0, status TEXT DEFAULT 'active', deleted_at TEXT, updated_at TEXT)");
        DB::statement('CREATE TABLE idols (idx INTEGER PRIMARY KEY, slug TEXT, type TEXT, status TEXT, name TEXT, english_name TEXT, image_path TEXT)');
        DB::statement('CREATE TABLE idol_votes (idol_idx INTEGER, member_idx INTEGER, heart_amount INTEGER)');
        DB::statement('CREATE TABLE idol_group_members (individual_idx INTEGER, group_idx INTEGER)');
        DB::statement('CREATE TABLE idol_localizations (idol_idx INTEGER, language_code TEXT, localized_name TEXT, description TEXT, agency TEXT, position TEXT, genre TEXT, leader TEXT)');
        DB::statement('CREATE TABLE fan_posts (idx INTEGER PRIMARY KEY, fan_post_code TEXT, idol_idx INTEGER, member_idx INTEGER, status TEXT, deleted_at TEXT, media_type TEXT, image_path TEXT, is_cover_excluded INTEGER NOT NULL DEFAULT 0, youtube_video_id TEXT, created_at TEXT, published_at TEXT)');
        DB::statement('CREATE TABLE fan_post_likes (fan_post_idx INTEGER, member_idx INTEGER, created_at TEXT)');
        DB::statement('CREATE TABLE daily_check_ins (member_idx INTEGER, check_in_date TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE heart_histories (idx INTEGER PRIMARY KEY, member_idx INTEGER, amount INTEGER, balance_after INTEGER, reason TEXT, operation_key TEXT, actor_member_idx INTEGER, memo TEXT, created_at TEXT, UNIQUE (member_idx, operation_key))');
        DB::statement('CREATE TABLE admin_activity_logs (actor_member_idx INTEGER, action TEXT, target_type TEXT, target_idx INTEGER, reason TEXT, summary TEXT, created_at TEXT)');

        $schema = file_get_contents(base_path('sql/schema/fan_garden.sql'));
        $schema = preg_replace("/ COMMENT(?:=| )'[^']*'/u", '', $schema);
        $schema = preg_replace('/^    idx BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\R/m', "    idx INTEGER PRIMARY KEY AUTOINCREMENT,\n", $schema);
        $schema = preg_replace('/^    (?:PRIMARY KEY \(idx\)|KEY ix_fg_).*\R/m', '', $schema);
        $schema = preg_replace('/UNIQUE KEY \w+ /', 'UNIQUE ', $schema);
        $schema = preg_replace('/(?: CHARACTER SET ascii COLLATE ascii_bin| UNSIGNED| ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci)/', '', $schema);
        $schema = str_replace('CURRENT_TIMESTAMP(6)', 'CURRENT_TIMESTAMP', $schema);
        DB::unprepared(preg_replace('/,\s*\);/', "\n);", $schema));
        [, $catalog] = explode('INSERT INTO fan_garden_items', file_get_contents(base_path('sql/deploy/mariadb11_seed.sql')), 2);
        DB::unprepared('INSERT INTO fan_garden_items'.strstr($catalog, 'ON DUPLICATE KEY', true).';');
        [, $growthImages] = explode('INSERT INTO fan_garden_growth_images', file_get_contents(base_path('sql/deploy/mariadb11_seed.sql')), 2);
        DB::unprepared('INSERT INTO fan_garden_growth_images'.strstr($growthImages, 'ON DUPLICATE KEY', true).';');
    }
}
