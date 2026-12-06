<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\IdolProfileTranslation;
use App\Support\AgencyName;
use App\Support\ShortProfileText;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

final class IdolProfileTranslationController extends Controller
{
    public function __invoke(Request $request, IdolProfileTranslation $translator)
    {
        $locales = array_keys(config('locales.public'));
        $data = $request->validate([
            'source' => ['required', Rule::in($locales)],
            'target' => ['required', 'different:source', Rule::in($locales)],
            'field' => ['required', Rule::in(IdolProfileTranslation::FIELDS)],
            'text' => ['required', 'string', 'max:'.($request->input('field') === 'description' ? 10000 : 200)],
            'names' => ['sometimes', 'array', 'max:40'],
            'names.*' => ['string', 'max:200'],
            'official_name' => ['nullable', 'string', 'max:200'],
            'retry_failed' => ['sometimes', 'boolean'],
        ]);
        if ($data['field'] === 'agency' && $data['target'] === 'ko') {
            return response()->json(['message' => '한국어 소속사 원본은 자동 번역하지 않습니다.'], 422);
        }
        $english = $data['field'] === 'agency' ? AgencyName::english($data['text']) : null;
        if ($english !== null) {
            return response()->json(['text' => $english]);
        }
        $job = $data['field'] === 'agency'
            ? $translator->prepare($data['text'], $data['source'], 'en', [])
            : $translator->prepare($data['text'], $data['source'], $data['target'], $data['names'] ?? [], $data['official_name'] ?? null);
        try {
            $text = $translator->generate($job, $data['retry_failed'] ?? false);
        } catch (RuntimeException|LockTimeoutException) {
            $text = null;
        }
        if ($text !== null && $data['field'] !== 'description') {
            $text = ShortProfileText::trim($text);
        }
        if ($text === null || ($data['field'] !== 'description' && $text === '')
            || mb_strlen($text) > ($data['field'] === 'description' ? 10000 : 200)) {
            return response()->json(['message' => '자동 번역을 완료하지 못했습니다. 실패 항목을 다시 시도하거나 직접 입력해 주세요.'], 503);
        }

        return response()->json(['text' => $text]);
    }
}
