<section class="my-favorite-idols" aria-labelledby="favorite-idols-title" data-save-url="{{ route('my-page.favorite-idols.update') }}" data-save-error="{{ __('favorites.save_error') }}" data-csrf="{{ csrf_token() }}">
    <div class="my-favorite-heading">
        <h2 id="favorite-idols-title">{{ __('favorites.title') }}</h2>
        <p>{{ __('favorites.description') }}</p>
    </div>
    <div class="my-favorite-slots" data-favorite-slots data-saved="{{ json_encode(array_values($favoriteIdols)) }}">
        @foreach ($favoriteIdols as $slot => $favorite)
            <div class="my-favorite-slot">
                <input type="hidden" value="{{ $favorite['idx'] ?? '' }}">
                <button type="button" data-favorite-add aria-haspopup="dialog" aria-controls="favorite-idol-dialog" @if ($favorite) hidden @endif>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 4v16M4 12h16"/></svg>
                    <span>{{ __('favorites.add') }}</span>
                </button>
                <div class="my-favorite-selection" @unless ($favorite) hidden @endunless>
                    <img @if ($favorite) src="{{ $favorite['image_url'] }}" @endif alt="" width="80" height="80">
                    <span>{{ $favorite['name'] ?? '' }}</span>
                    <button type="button" data-favorite-remove aria-label="{{ __('favorites.remove') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                    </button>
                </div>
            </div>
        @endforeach
    </div>
</section>
