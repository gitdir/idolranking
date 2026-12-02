@props(['checkIn', 'showDelete' => false])
@php
    $sourceLanguage = $checkIn['language_code'] ?? null;
    $sourceLanguage = \App\Support\FanPostLanguages::canonicalCode($sourceLanguage);
    $isDeleted = ($checkIn['deleted_at'] ?? null) !== null;
    $canTranslate = !$isDeleted && $sourceLanguage && $sourceLanguage !== app()->getLocale();
    $badgeLanguage = strtoupper((string) $sourceLanguage);
    $createdAt = \Illuminate\Support\Carbon::parse($checkIn['created_at'], 'UTC')->timezone(\App\Support\BusinessTime::ZONE);
@endphp
<article id="attendance-card-{{ $checkIn['idx'] }}" @class(['attendance-card', 'attendance-card--deleted' => $isDeleted]) data-attendance-card
    data-check-in-id="{{ $checkIn['idx'] }}" @if($canTranslate)
    data-attendance-translation data-endpoint="{{ route('attendance.translation', ['idx' => $checkIn['idx']]) }}"
    data-target-language="{{ app()->getLocale() }}" @endif>
    <header class="attendance-card-author">
        <x-member-link :member-code="$checkIn['member_code'] ?? null" :label="__('ui.member_view_posts_label', ['name' => $checkIn['nickname']])" class="attendance-card-avatar-link">
            <img src="{{ $checkIn['profile_image_url'] }}" width="40" height="40" loading="lazy" alt="">
        </x-member-link>
        <div class="attendance-card-author-details">
            <x-member-link :member-code="$checkIn['member_code'] ?? null" class="attendance-card-nickname"><x-country-flag :code="$checkIn['country_code'] ?? null" />{{ $checkIn['nickname'] }}</x-member-link>
        </div>
        @if ($sourceLanguage)
            <span class="attendance-card-language" title="{{ $badgeLanguage }}" aria-label="{{ $badgeLanguage }}">{{ $badgeLanguage }}</span>
        @endif
    </header>
    <div class="attendance-card-message-row">
        <p class="attendance-card-message"><span @if($canTranslate) data-attendance-content @endif>{{ $checkIn['content'] }}</span>@if ($canTranslate) <button class="attendance-translate-toggle" type="button" data-attendance-translate-toggle
                aria-expanded="false" aria-label="{{ __('ui.translate') }}">{{ __('ui.translate') }}</button>@endif</p>
    </div>
    <p class="attendance-card-translation-status" data-attendance-translation-status role="status" aria-live="polite" hidden></p>
    <footer class="attendance-card-footer">
        <time datetime="{{ $createdAt->toIso8601String() }}">{{ $createdAt->locale(app()->getLocale())->diffForHumans() }}</time>
        @if ($isDeleted)
            <span class="attendance-card-deleted-badge">{{ __('ui.attendance_deleted_badge') }}</span>
        @elseif ($showDelete)
            <form method="post" action="{{ route('admin.attendance.destroy', ['idx' => $checkIn['idx']]) }}" onsubmit="return confirm(@js(__('ui.attendance_delete_confirm')))">
                @csrf
                @method('DELETE')
                <button class="attendance-admin-delete" type="submit">{{ __('ui.attendance_delete') }}</button>
            </form>
            @if ($checkIn['can_suspend'] ?? false)
                <form method="post" action="{{ route('admin.attendance.suspend', ['idx' => $checkIn['idx']]) }}" onsubmit="return confirm(@js(__('ui.suspend_confirm')))">
                    @csrf
                    @method('DELETE')
                    <button class="attendance-admin-delete" type="submit">{{ __('ui.suspend_account') }}</button>
                </form>
            @endif
        @endif
        @if ($checkIn['reward_awarded'])
            <strong class="attendance-card-reward"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#icon-heart"/></svg>+{{ number_format($checkIn['awarded_hearts']) }}</strong>
        @endif
    </footer>
</article>
