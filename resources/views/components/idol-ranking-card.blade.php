@props(['idol', 'rank' => null, 'voteMonth' => null, 'leaderHearts' => 0])
@php($detailUrl = \App\Support\PublicUrl::idol($idol, localized: true))
@php($representativeImage = $idol['representative_image_url'] ?? $idol['image_url'] ?? \App\Support\ManagedImageStorage::defaultUrl())

<article class="idol-ranking-card">
    @if ($rank !== null)
        <div class="idol-ranking-position"><x-ranking-badge :rank="$rank" /></div>
    @endif
    <a class="idol-ranking-media" href="{{ $detailUrl }}" aria-label="{{ __('ui.idol_details', ['name' => $idol['name']]) }}">
        <img class="idol-ranking-image" src="{{ $representativeImage }}" width="320" height="320" alt="{{ $representativeImage !== \App\Support\ManagedImageStorage::defaultUrl() ? __('ui.profile_image_alt', ['name' => $idol['name']]) : '' }}" loading="lazy">
    </a>
    <div class="idol-ranking-info">
        <div class="idol-ranking-name">
            <h2><a translate="no" href="{{ $detailUrl }}">{{ $idol['name'] }}</a></h2>
            <span translate="no">@if (!empty($idol['group_idx']))<a href="{{ \App\Support\PublicUrl::idol(['slug' => $idol['group_slug'], 'type' => 'group'], localized: true) }}">{{ $idol['group'] }}</a>@elseif ($rank !== null && in_array($idol['group'], ['Solo', 'Boy Group', 'Girl Group'], true)){{ __('ui.'.str_replace(' ', '_', strtolower($idol['group']))) }}@else{{ $idol['group'] }}@endif</span>
        </div>
        <div class="idol-ranking-stats">
            <span class="idol-ranking-hearts" aria-label="{{ __('ui.voter_hearts_aria', ['amount' => number_format($idol['hearts'])]) }}"
                data-vote-total-label="{{ __('ui.voter_hearts_aria', ['amount' => ':amount']) }}">
                <svg @if ($rank !== null) viewBox="0 0.5 24 24" @endif aria-hidden="true"><use href="#icon-heart"/></svg>
                <span data-vote-total-display="{{ $idol['idx'] }}">{{ number_format($idol['hearts']) }}</span>
            </span>
            @if ($idol['posts'] > 0 || $rank !== null)
                <a class="idol-ranking-posts" href="{{ $detailUrl }}#fan-posts-title" aria-label="{{ __('ui.fan_posts_count_aria', ['amount' => number_format($idol['posts'])]) }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8" cy="8" r="1.5"/><path d="m4 17 5-5 4 4 3-3 5 5"/></svg>{{ number_format($idol['posts']) }}
                </a>
            @endif
            @if ($rank !== null && $rank > 1 && isset($idol['previous_hearts']))
                <span class="idol-ranking-gap-wrap" data-ranking-previous-hearts="{{ $idol['previous_hearts'] }}">
                    <span class="idol-ranking-gap">
                        <span class="idol-ranking-gap-label idol-ranking-gap-label--desktop">{{ __('ui.ranking_gap_to', ['rank' => $rank - 1]) }}</span>
                        <span class="idol-ranking-gap-label idol-ranking-gap-label--mobile">{{ __('ui.ranking_gap_to_mobile', ['rank' => $rank - 1]) }}</span>
                        <strong data-ranking-gap-amount>+{{ number_format($idol['previous_hearts'] - $idol['hearts']) }}</strong>
                        <svg aria-hidden="true"><use href="#icon-heart"/></svg>
                    </span>
                </span>
            @endif
        </div>
        @if ($rank !== null)
            <progress class="idol-ranking-progress" aria-hidden="true"
                value="{{ $leaderHearts > 0 ? min(1, $idol['hearts'] / $leaderHearts) : 0 }}" max="1"></progress>
        @endif
        <button class="idol-ranking-vote" type="button" data-heart-vote-open data-vote-target-id="{{ $idol['idx'] }}" data-vote-name="{{ $idol['name'] }}" data-vote-meta="{{ $idol['group'] }}" data-vote-image="{{ $idol['image_url'] ?? \App\Support\ManagedImageStorage::defaultUrl() }}" data-vote-total="{{ $idol['hearts'] }}" data-vote-posts="{{ $idol['posts'] }}" data-vote-month="{{ $voteMonth ?? \App\Support\BusinessTime::now()->format('Y-m') }}" aria-label="{{ __('ui.vote_idol_aria', ['name' => $idol['name']]) }}" aria-haspopup="dialog" aria-controls="heart-vote-modal">
            @if ($rank !== null)
                <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M12 21s-9-5.7-9-12a5 5 0 0 1 9-3 5 5 0 0 1 9 3c0 6.3-9 12-9 12Z"/></svg>
                <span>{{ __('ui.vote') }}</span>
            @else
                <svg aria-hidden="true"><use href="#icon-heart"/></svg>{{ __('ui.vote') }}
            @endif
        </button>
    </div>
</article>
