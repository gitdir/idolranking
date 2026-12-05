@props(['values' => [], 'disabled' => false, 'label' => null, 'idPrefix' => 'social-link', 'admin' => false, 'accountMetadata' => null, 'collectionUrls' => [], 'saveUrl' => null])
@php
    $values = old('sns_links', $values);
    $countryCodes = $accountMetadata !== null ? \App\Support\IdolSocialAccounts::EDITABLE_COUNTRIES : [];
    $values = is_array($values) ? array_slice(array_values($values), 0, 10) : [];
    if ($values === []) $values = [''];
    $addLabel = $admin ? '링크 추가' : __('ui.social_add_link');
    $removeLabel = $admin ? 'SNS 링크 삭제' : __('ui.social_remove_link');
    $placeholder = $admin ? 'https://…' : __('ui.social_url_placeholder');
    $inputLabel = $admin ? 'SNS 링크 :number' : __('ui.social_link_number', ['number' => ':number']);
@endphp
<div class="social-link-fields" data-social-link-list data-id-prefix="{{ $idPrefix }}" data-disabled="{{ $disabled ? 'true' : 'false' }}" data-add-label="{{ $addLabel }}" data-remove-label="{{ $removeLabel }}" data-placeholder="{{ $placeholder }}" data-input-label="{{ $inputLabel }}" data-max-links="10" data-duplicate-message="{{ __('ui.social_links_duplicate') }}">
    @if ($label)<label class="social-link-fields-label" for="{{ $idPrefix }}-0">{{ $label }}</label>@endif
    @if ($accountMetadata !== null)
        <input type="hidden" name="sns_metadata_present" value="1">
        <template data-social-account-template>
            @include('admin.idols.partials.social-account-fields', ['country' => null, 'description' => '', 'collectionStatus' => null])
        </template>
    @endif
    <div class="social-link-items" data-social-link-items>
        @foreach ($values as $index => $value)
            <div class="social-link-input-row" data-social-link-row>
                <input id="{{ $idPrefix }}-{{ $index }}" name="sns_links[]" type="url" value="{{ $value }}" maxlength="2048" placeholder="{{ $placeholder }}" aria-label="{{ str_replace(':number', (string) ($index + 1), $inputLabel) }}" @disabled($disabled)>
                @if ($index > 0)
                    <button type="button" class="social-link-remove" data-social-link-remove aria-label="{{ $removeLabel }}" @disabled($disabled)>×</button>
                @endif
                @if ($accountMetadata !== null)
                    @php
                        $key = \App\Support\IdolSocialAccounts::key((string) $value);
                        $account = $accountMetadata[$key] ?? [];
                        $collectable = str_starts_with((string) $key, 'instagram:') || str_starts_with((string) $key, 'youtube:');
                    @endphp
                    @include('admin.idols.partials.social-account-fields', [
                        'country' => old('sns_countries.'.$index, $account['country_code'] ?? null),
                        'description' => old('sns_descriptions.'.$index, $account['description'] ?? ''),
                        'collectionStatus' => $collectable ? (in_array($value, $collectionUrls, true) ? '수집 대상' : '수집 제외') : null,
                    ])
                @endif
            </div>
        @endforeach
    </div>
    @if ($saveUrl)
        <div class="admin-sns-actions">
    @endif
    <button type="button" class="social-link-add" data-social-link-add @disabled($disabled || count($values) >= 10)>+ {{ $addLabel }}</button>
    @if ($saveUrl)
            <button type="button" class="admin-sns-save" data-social-link-save="{{ $saveUrl }}">링크 저장</button>
            <span data-social-link-save-status role="status"></span>
        </div>
    @endif
</div>
