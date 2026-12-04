@php
    $languageLabels = [
        'en' => '영어', 'ja' => '일본어', 'es' => '스페인어', 'id' => '인도네시아어',
        'pt-BR' => '브라질 포르투갈어', 'zh-CN' => '중국어 간체', 'zh-TW' => '중국어 번체', 'th' => '태국어', 'vi' => '베트남어',
    ];
@endphp
<div class="admin-product-translations" data-product-translations data-url="{{ route('admin.garden-product-translations.generate') }}">
    <button class="admin-action-button" type="button" data-translate-product>AI 자동 번역</button>
    <details>
        <summary>상품명 번역</summary>
        <div class="admin-garden-product-fields admin-product-translation-fields">
            @foreach (\App\Support\FanGardenProductNames::targetLocales() as $locale => $label)
                <label>{{ $languageLabels[$locale] ?? $label }} <input type="text" data-translation-locale="{{ $locale }}" lang="{{ $locale }}" maxlength="200"></label>
            @endforeach
        </div>
    </details>
    <p role="status" data-translation-status hidden></p>
</div>
