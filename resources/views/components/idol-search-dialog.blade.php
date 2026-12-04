@props(['id', 'endpoint', 'removeConfirmation' => null, 'favorites' => null])
<dialog id="{{ $id }}" class="search-dialog favorite-idol-dialog" aria-labelledby="{{ $id }}-title"
    data-endpoint="{{ $endpoint }}" data-no-results="{{ __('favorites.no_results') }}"
    data-error="{{ __('js.network_error') }}" data-guidance="{{ __('favorites.search_guidance') }}"
    @if($favorites !== null) data-favorites="{{ json_encode($favorites) }}" @endif
    @if($removeConfirmation) data-remove-confirmation="{{ $removeConfirmation }}" @endif>
    <div class="search-dialog-header">
        <h2 id="{{ $id }}-title">{{ __('favorites.search') }}</h2>
        <form method="dialog">
            <button class="search-dialog-close" aria-label="{{ __('ui.close') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </form>
    </div>
    <div class="favorite-idol-search-row">
        <label class="search-dialog-input-wrap">
            <svg class="search-dialog-input-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
            <span class="sr-only">{{ __('favorites.search') }}</span>
            <input type="search" maxlength="100" autocomplete="off" placeholder="{{ __('favorites.search') }}">
        </label>
        <button class="favorite-idol-search-button" type="button" data-favorite-search>{{ __('favorites.search_button') }}</button>
    </div>
    <div class="favorite-idol-result-area">
        <div class="favorite-idol-guidance" data-favorite-guidance>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/></svg>
            <p>{{ __('favorites.search_guidance') }}</p>
        </div>
        <p data-favorite-search-status role="status" hidden></p>
        @if($favorites)
            <h3 class="mb-2 text-sm font-bold" data-favorite-heading hidden>{{ __('favorites.my_favorites') }}</h3>
        @endif
        <div class="favorite-idol-results" data-favorite-results></div>
    </div>
</dialog>
