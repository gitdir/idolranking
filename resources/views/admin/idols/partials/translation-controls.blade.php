<div data-profile-translation data-url="{{ route('admin.idol-profile-translations.generate') }}">
    <label>
        <span>번역 원문 언어</span>
        <select data-translation-source>
            @foreach (array_keys(config('locales.public')) as $code)
                <option value="{{ $code }}" @selected($code === ($defaultSource ?? 'ko'))>{{ config('locales.admin_labels')[$code] }}</option>
            @endforeach
        </select>
    </label>
    <label><input type="checkbox" data-translation-base> 선택한 언어로 작성된 기본 프로필 원문도 사용</label>
    <label><input type="checkbox" data-translation-replace> 원문 변경으로 기존 번역 다시 생성</label>
    <label><input type="checkbox" data-translation-retry> 이전에 실패한 항목 다시 시도</label>
    <button class="admin-action-button" type="button" data-profile-translate>AI 자동 번역</button>
    <p>번역 결과를 확인하고 수정한 뒤 저장하세요. 기본 정보의 이름은 번역하지 않습니다.</p>
    <p role="status" aria-live="polite" data-profile-translation-status></p>
</div>
