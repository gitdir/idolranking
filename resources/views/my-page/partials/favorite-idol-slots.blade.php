@foreach ($favoriteIdols as $favorite)
    <div class="my-favorite-slot" data-favorite-id="{{ $favorite['idol']['idx'] ?? '' }}">
        @if ($favorite)
            <x-idol-ranking-card :idol="$favorite['idol']" :rank="$favorite['rank']"
                :vote-month="$favorite['voteMonth']" :leader-hearts="$favorite['leaderHearts']" />
            <button type="button" data-favorite-remove aria-label="{{ __('favorites.remove') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        @else
            <button type="button" data-favorite-add aria-haspopup="dialog" aria-controls="favorite-idol-dialog">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 4v16M4 12h16"/></svg>
                <span>{{ __('favorites.add') }}</span>
            </button>
        @endif
    </div>
@endforeach
