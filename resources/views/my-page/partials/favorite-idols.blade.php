<section class="my-favorite-idols" aria-labelledby="favorite-idols-title" data-save-url="{{ route('my-page.favorite-idols.update') }}" data-save-error="{{ __('favorites.save_error') }}" data-csrf="{{ csrf_token() }}">
    <div class="my-favorite-heading">
        <h2 id="favorite-idols-title">{{ __('favorites.title') }}</h2>
        <p>{{ __('favorites.description') }}</p>
    </div>
    <div class="my-favorite-slots" data-favorite-slots data-refresh-url="{{ route('my-page.favorite-idols.slots') }}">
        @include('my-page.partials.favorite-idol-slots')
    </div>
</section>
