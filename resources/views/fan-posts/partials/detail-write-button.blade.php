<a class="fan-detail-recommend fan-detail-write" href="{{ $writePostUrl }}" aria-label="{{ __('ui.create_fan_post') }}"
    @unless($canWritePost) data-sign-in-open data-sign-in-return-url="{{ $writePostUrl }}" aria-haspopup="dialog" aria-controls="sign-in-modal" @endunless>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
    <span>{{ __('ui.create_fan_post') }}</span>
</a>
