@props(['idol', 'voteMonth' => null, 'monthLabel' => '', 'countries' => [], 'lead' => null, 'detailImage' => null, 'detailCategory' => null, 'rank' => 1])
@php($detailUrl = \App\Support\PublicUrl::idol($idol, localized: true))
@php($representativeImage = $detailImage['url'] ?? $idol['representative_image_url'] ?? $idol['image_url'] ?? \App\Support\ManagedImageStorage::defaultUrl())
@php($representativeAlt = $representativeImage !== \App\Support\ManagedImageStorage::defaultUrl() ? __('ui.profile_image_alt', ['name' => $idol['name']]) : '')

<section @class(['ranking-featured', 'ranking-featured--neutral' => $rank !== 1]) aria-labelledby="ranking-featured-name">
    <div class="ranking-featured-main">
        @if ($detailImage)
            <div class="ranking-featured-portrait top-post-images">
                <img src="{{ $representativeImage }}" width="320" height="320" alt="{{ $representativeAlt }}"
                    aria-label="{{ __('ui.open_original_image') }}: {{ $idol['name'] }}"
                    role="button" tabindex="0" data-idol-image-popup data-original-src="{{ $detailImage['original_url'] }}">
                @php($actor = request()->attributes->get('currentMember'))
                @if ((int) ($actor->member_level ?? 0) === 10 && ! $actor->is_dummy && isset($detailImage['fan_post_idx']))
                    <button type="button" class="ranking-cover-exclude" data-cover-exclude
                        data-url="{{ route('idol.representative-image.exclude', $idol['idx']) }}"
                        data-fan-post-idx="{{ $detailImage['fan_post_idx'] }}" data-csrf="{{ csrf_token() }}"
                        data-confirm="{{ __('ranking_featured.exclude_confirmation') }}"
                        data-stale="{{ __('ranking_featured.exclude_stale') }}" data-error="{{ __('ranking_featured.exclude_failed') }}">
                        {{ __('ranking_featured.exclude_image') }}
                    </button>
                @endif
            </div>
        @else
        <a class="ranking-featured-portrait top-post-images" href="{{ $detailUrl }}" aria-label="{{ __('ui.popular_rank_details', ['name' => $idol['name']]) }}">
            <img src="{{ $representativeImage }}" width="320" height="320" alt="{{ $representativeAlt }}">
        </a>
        @endif
        <div class="ranking-featured-info">
            @if (is_int($rank) && $rank >= 1 && $rank <= 3)
            <div class="ranking-featured-title">
                <x-ranking-badge :rank="$rank" decorative />
                <span>{{ __('ranking_featured.monthly_rank', ['month' => $monthLabel, 'rank' => $rank]) }}</span>
            </div>
            @endif
            @if ($detailCategory !== null)
                <div class="idol-detail-name-row">
                    <h1 class="idol-detail-name" id="ranking-featured-name" translate="no">{{ $idol['name'] }}</h1>
                    <span>{{ $detailCategory }}</span>
                </div>
            @else
                <h2 id="ranking-featured-name" translate="no">@if ($detailImage){{ $idol['name'] }}@else<a href="{{ $detailUrl }}">{{ $idol['name'] }}</a>@endif</h2>
            @endif
            @if ($lead !== null)
                <p class="ranking-featured-lead"><span>{{ __('ranking_featured.lead') }}</span><strong>{{ number_format($lead) }}</strong><svg viewBox="0 0.5 24 24" aria-hidden="true"><use href="#icon-heart"/></svg></p>
            @endif
            <div class="ranking-featured-support">
                <h3>{{ __('ranking_featured.countries') }}</h3>
                @if ($countries)
                    <ul>
                        @foreach ($countries as $country)
                            <li><x-country-flag :code="$country['code']" decorative /><span>{{ $country['name'] }}</span><strong>{{ rtrim(rtrim(number_format($country['percentage'], 1), '0'), '.') }}%</strong></li>
                        @endforeach
                    </ul>
                @else
                    <p>{{ __('ranking_featured.no_countries') }}</p>
                @endif
            </div>
            <a class="ranking-featured-profile" href="{{ $detailImage ? '#profile-title' : $detailUrl }}">{{ __('ranking_featured.profile') }} <span aria-hidden="true">&rarr;</span></a>
        </div>
    </div>
    <dl class="ranking-featured-stats">
        <div>
            <dt>{{ __('ui.current_month_rank') }}</dt>
            <dd>@if ($rank === 1)<svg class="ranking-featured-crown" viewBox="0 1 24 24" aria-hidden="true"><path fill="currentColor" d="m2 6 5 4 5-7 5 7 5-4-3 13H5Zm3 15h14v2H5Z"/></svg>@endif{{ $rank }}</dd>
        </div>
        <div>
            <dt>{{ __('ui.monthly_votes') }}</dt>
            <dd><svg class="ranking-featured-heart" viewBox="0 0.5 24 24" aria-hidden="true"><use href="#icon-heart"/></svg><span data-vote-total-display="{{ $idol['idx'] }}">{{ number_format($idol['hearts']) }}</span></dd>
        </div>
        <div>
            <dt>{{ __('ui.total_fan_posts') }}</dt>
            <dd><a href="{{ $detailUrl }}#fan-posts-title" aria-label="{{ __('ui.fan_posts_count_aria', ['amount' => number_format($idol['posts'])]) }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8" cy="8" r="1.5"/><path d="m4 17 5-5 4 4 3-3 5 5"/></svg>{{ number_format($idol['posts']) }}</a></dd>
        </div>
    </dl>
    @if ($detailImage)
        <div class="idol-detail-actions">
    @endif
    <button class="idol-ranking-vote ranking-featured-vote{{ $detailImage ? ' idol-detail-vote' : '' }}" type="button" data-heart-vote-open data-vote-target-id="{{ $idol['idx'] }}" data-vote-name="{{ $idol['name'] }}" data-vote-meta="{{ $idol['group'] }}" data-vote-image="{{ $idol['image_url'] ?? \App\Support\ManagedImageStorage::defaultUrl() }}" data-vote-total="{{ $idol['hearts'] }}" data-vote-posts="{{ $idol['posts'] }}" data-vote-month="{{ $voteMonth ?? \App\Support\BusinessTime::now()->format('Y-m') }}" aria-haspopup="dialog" aria-controls="heart-vote-modal">
        <svg aria-hidden="true"><use href="#icon-heart"/></svg>
        @if ($detailImage)
            <span class="idol-detail-vote-label--desktop">{{ __('ui.vote_for_idol', ['name' => $idol['name']]) }}</span>
            <span class="idol-detail-vote-label--mobile">{{ app()->getLocale() === 'ko' ? trim(__('ui.vote_for_idol', ['name' => ''])) : __('ui.vote') }}</span>
        @else
            {{ __('ui.vote_for_idol', ['name' => $idol['name']]) }}
        @endif
    </button>
    @if ($detailImage)
            <x-social-share :url="$detailUrl" :title="$idol['name']"
                :modal-title="__('share.title').' · '.$idol['name']" class="social-share-trigger--outlined idol-detail-share" />
        </div>
    @endif
</section>
