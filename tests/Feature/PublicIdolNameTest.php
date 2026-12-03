<?php

namespace Tests\Feature;

use App\Support\IdolLocalizationResolver;
use Tests\TestCase;

class PublicIdolNameTest extends TestCase
{
    public function test_public_names_use_korean_or_english_while_descriptions_stay_localized(): void
    {
        $resolver = app(IdolLocalizationResolver::class);
        $idols = [
            (object) ['idx' => 1, 'name' => 'Original', 'english_name' => 'English'],
            (object) ['idx' => 2, 'name' => 'Original fallback', 'english_name' => '  '],
            (object) ['idx' => 3, 'name' => '', 'english_name' => 'English fallback'],
        ];
        foreach (array_keys(config('locales.public')) as $locale) {
            $profiles = collect([
                1 => collect([$locale => (object) [
                    'localized_name' => $locale === 'ko' ? 'Korean' : 'Translated alias',
                    'description' => 'Description '.$locale,
                ]]),
            ]);
            $names = $resolver->resolveMany($idols, $locale, $profiles);
            $this->assertSame($locale === 'ko' ? 'Korean' : 'English', $names[1]['name']);
            $this->assertSame('Description '.$locale, $names[1]['description']);
            $this->assertSame('Original fallback', $names[2]['name']);
            $this->assertSame('English fallback', $names[3]['name']);
        }
    }
}
