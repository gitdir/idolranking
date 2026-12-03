@props(['url', 'title', 'modalTitle' => null, 'iconOnly' => false, 'platforms' => null, 'nativeLabel' => null])

@php
    $id = 'social-share-'.\Illuminate\Support\Str::uuid();

@endphp

<button {{ $attributes->class(['social-share-trigger']) }} type="button" data-social-share-open
    aria-haspopup="dialog" aria-controls="{{ $id }}" @if ($iconOnly) aria-label="{{ __('share.title') }}" title="{{ __('share.title') }}" @endif>
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 10.5 6.8-4m-6.8 7 6.8 4"/></svg>
    @unless ($iconOnly)<span>{{ __('share.title') }}</span>@endunless
</button>

<dialog id="{{ $id }}" class="social-share-dialog" data-social-share data-title="{{ $title }}"
    data-copied="{{ __('share.copied') }}" data-copy-error="{{ __('share.copy_error') }}"
    aria-labelledby="{{ $id }}-title">
    <div class="social-share-header">
        <h2 id="{{ $id }}-title">{{ $modalTitle ?? __('share.title') }}</h2>
        <form method="dialog">
            <button class="social-share-close" type="submit" aria-label="{{ __('share.close') }}" autofocus>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </form>
    </div>
    {{ $slot }}
    <div class="social-share-targets">
        @include('partials.social-share-targets')
    </div>
    <label class="social-share-label" for="{{ $id }}-url">{{ __('share.link') }}</label>
    <div class="social-share-copy-row">
        <input id="{{ $id }}-url" type="url" dir="ltr" value="{{ $url }}" data-social-share-url readonly>
        <button type="button" data-social-share-copy>{{ __('share.copy') }}</button>
    </div>
    <p class="social-share-status" role="status" data-social-share-status></p>
    <button class="social-share-native" type="button" data-social-share-native hidden>{{ $nativeLabel ?? __('share.native') }}</button>
</dialog>
