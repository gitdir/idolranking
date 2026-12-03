<?php

namespace App\Http\Controllers;

use App\Support\FanGardenProductNames;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

final class AdminFanGardenProductTranslationController extends Controller
{
    public function __invoke(Request $request)
    {
        $source = $request->validate(['product_name' => ['required', 'string', 'max:200']])['product_name'];
        $key = config('services.google_translate.api_key');
        if (!is_string($key) || $key === '') {
            return response()->json(['message' => '번역 서비스가 설정되어 있지 않습니다.'], 503);
        }

        $locales = array_keys(FanGardenProductNames::targetLocales());
        try {
            $responses = Http::pool(fn (Pool $pool) => array_map(fn (string $locale) => $pool->as($locale)
                ->asJson()->withQueryParameters(['key' => $key])->connectTimeout(3)->timeout(10)
                ->post('https://translation.googleapis.com/language/translate/v2', [
                    'q' => $source, 'source' => 'ko', 'target' => $locale, 'format' => 'text',
                ]), $locales));
        } catch (ConnectionException) {
            $responses = [];
        }

        $translations = [];
        foreach ($locales as $locale) {
            $response = $responses[$locale] ?? null;
            $name = $response instanceof Response && $response->successful() ? $response->json('data.translations.0.translatedText') : null;
            if (is_string($name) && ($name = trim($name)) !== '' && mb_strlen($name) <= 200) {
                $translations[$locale] = $name;
            }
        }

        if (!$translations) {
            return response()->json(['message' => '자동 번역에 실패했습니다. 다시 시도하거나 직접 입력해 주세요.'], 503);
        }

        return response()->json(['translations' => $translations, 'missing' => array_values(array_diff($locales, array_keys($translations)))]);
    }
}
