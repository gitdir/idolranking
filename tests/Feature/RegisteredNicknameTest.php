<?php

namespace Tests\Feature;

use App\Rules\AllowedNickname;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class RegisteredNicknameTest extends TestCase
{
    public function test_registered_names_are_reserved_by_unicode_equivalence_and_exact_match_only(): void
    {
        DB::statement('CREATE TABLE idols (idx INTEGER PRIMARY KEY, name TEXT, english_name TEXT, status TEXT)');
        DB::statement('CREATE TABLE idol_localizations (idol_idx INTEGER, localized_name TEXT)');
        DB::statement('CREATE TABLE idol_name_aliases (idol_idx INTEGER, alias_name TEXT)');
        DB::statement('CREATE TABLE restricted_nicknames (word TEXT, match_type TEXT, is_enabled INTEGER)');
        DB::table('idols')->insert([
            ['idx' => 1, 'name' => '정국', 'english_name' => 'Jungkook', 'status' => 'active'],
            ['idx' => 2, 'name' => '방탄소년단', 'english_name' => 'BTS', 'status' => 'inactive'],
        ]);
        DB::table('idol_localizations')->insert(['idol_idx' => 1, 'localized_name' => 'Café']);
        DB::table('idol_name_aliases')->insert(['idol_idx' => 2, 'alias_name' => '별 그룹']);
        DB::table('restricted_nicknames')->insert([
            ['word' => 'reserved', 'match_type' => 'exact', 'is_enabled' => 1],
            ['word' => 'forbidden', 'match_type' => 'contains', 'is_enabled' => 1],
        ]);

        $rule = new AllowedNickname;
        $validate = static fn (string $name, AllowedNickname $rule) => Validator::make(
            ['nickname' => $name], ['nickname' => [$rule]],
        );
        foreach (['정국', 'jUnGkOoK', '　ＢＴＳ　', "CAFE\u{0301}", '별 그룹'] as $name) {
            $this->assertSame(__('messages.nickname_registered_name'), $validate($name, $rule)->errors()->first('nickname'));
        }
        foreach (['JungkookFan', 'BTSForever', 'Cafe', '별그룹', 'reservedFan'] as $name) {
            $this->assertTrue($validate($name, $rule)->passes(), $name);
        }
        foreach (['RESERVED', 'aForbiddenName'] as $name) {
            $this->assertSame('This nickname is not available.', $validate($name, $rule)->errors()->first('nickname'));
        }
        DB::table('idols')->insert(['idx' => 3, 'name' => 'New Group', 'status' => 'active']);
        $this->assertFalse($validate('New Group', new AllowedNickname)->passes());
        $this->assertDatabaseCount('restricted_nicknames', 2);
    }
}
