<div class="admin-sns-account-fields">
    <label>국가
        <select name="sns_countries[]">
            <option value="">공통</option>
            @foreach ($countryCodes as $code)
                <option value="{{ $code }}" @selected($country === $code)>{{ \App\Support\Countries::localizedName($code, 'ko') }} ({{ $code }})</option>
            @endforeach
        </select>
        @if ($country && !in_array($country, $countryCodes, true))
            <small role="status">기존 국가 코드 {{ $country }}: 검토 필요. 새 국가를 선택하지 않으면 기존 값이 유지됩니다.</small>
        @endif
    </label>
    <label>계정 설명
        <input name="sns_descriptions[]" value="{{ $description }}" maxlength="100" placeholder="예: 공식, 멤버, 세계관">
    </label>
    <span data-social-collection-status @class(['admin-status-badge', 'admin-status-active' => $collectionStatus === '수집 대상']) @if (!$collectionStatus) hidden @endif>{{ $collectionStatus }}</span>
</div>
