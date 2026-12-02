@props(['url', 'title', 'modalTitle' => null, 'iconOnly' => false, 'platforms' => null, 'nativeLabel' => null])

@php
    $id = 'social-share-'.\Illuminate\Support\Str::uuid();
    $targets = [
        'x' => ['X', 'https://twitter.com/intent/tweet', ['url' => $url, 'text' => $title], 'M18.9 2H22l-6.8 7.8L23.2 22H17l-4.9-7.4L5.7 22H2.5l8-9.2L2.8 2h6.4l4.4 6.7L18.9 2Zm-1.1 18h1.7L8.2 4H6.4l11.4 16Z'],
        'facebook' => ['Facebook', 'https://www.facebook.com/sharer/sharer.php', ['u' => $url], 'M14 22v-9h3l.5-3.5H14V7c0-1 .3-1.5 1.7-1.5H18V2.4c-.7-.2-1.6-.4-2.9-.4C12 2 10 4 10 7v2.5H7V13h3v9z'],
        'whatsapp' => ['WhatsApp', 'https://wa.me/', ['text' => $title."\n".$url], 'M12 2a10 10 0 0 0-8.7 15L2 22l5.1-1.3A10 10 0 1 0 12 2Zm0 18a8 8 0 0 1-4.5-1.4l-2.7.7.7-2.7A8 8 0 1 1 12 20ZM8.4 7.5c-.4 0-1.2.7-1.2 1.9 0 2.4 3 5.7 5.8 6.6 1.5.5 2.7.1 3.2-.7.3-.6.4-1.2.2-1.3l-2.4-1.2c-.2-.1-.4 0-.6.2l-.7.9c-.2.4-2.8-1.2-3.4-2.8-.1-.2.8-.7.8-1.2L9.2 7.7c-.1-.2-.4-.2-.8-.2Z'],
        'telegram' => ['Telegram', 'https://t.me/share/url', ['url' => $url, 'text' => $title], 'M21.5 3.5 2.8 10.8c-.8.3-.8 1 .1 1.3l4.8 1.5 1.9 5.5c.2.6.5.7.9.3l2.6-2.5 5 3.7c.6.4 1.1.2 1.3-.6L23 4.6c.2-.9-.4-1.5-1.5-1.1ZM9.6 13l9.4-6-7.6 7.6-.5 3-1.3-4.6Z'],
        'line' => ['LINE', 'https://social-plugins.line.me/lineit/share', ['url' => $url, 'text' => $title], null],
    ];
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
        @foreach (($platforms === null ? $targets : array_intersect_key($targets, array_flip($platforms))) as $platform => [$label, $endpoint, $query, $icon])
            <a class="social-share-target" href="{{ $endpoint.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) }}"
                target="_blank" rel="noopener noreferrer">
                <span class="social-share-icon social-share-icon--{{ $platform }}" aria-hidden="true">
                    @if ($icon)
                        <svg viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                    @else
                        <svg viewBox="0 0 24 24"><path d="M22 10.9c0-4.4-4.5-8-10-8s-10 3.6-10 8c0 4 3.6 7.3 8.4 7.9.3.1.7.3.8.6l-.2 1.5c-.1.4 0 .8.7.4 1.1-.5 5.9-3.5 8.1-6 1.5-1.6 2.2-3 2.2-4.4Z"/><text x="12" y="13" text-anchor="middle" fill="#057b39" font-size="5.8" font-weight="800">LINE</text></svg>
                    @endif
                </span>
                <span>{{ $label }}</span>
            </a>
        @endforeach
    </div>
    <label class="social-share-label" for="{{ $id }}-url">{{ __('share.link') }}</label>
    <div class="social-share-copy-row">
        <input id="{{ $id }}-url" type="url" dir="ltr" value="{{ $url }}" data-social-share-url readonly>
        <button type="button" data-social-share-copy>{{ __('share.copy') }}</button>
    </div>
    <p class="social-share-status" role="status" data-social-share-status></p>
    <button class="social-share-native" type="button" data-social-share-native hidden>{{ $nativeLabel ?? __('share.native') }}</button>
</dialog>
