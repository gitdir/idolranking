@props(['panel', 'monthLabel'])

<section id="ranking-{{ $panel['key'] }}" class="ranking-panel ranking-panel--{{ $panel['theme'] }}" aria-labelledby="title-{{ $panel['key'] }}">
    <header class="ranking-heading">
        <h2 id="title-{{ $panel['key'] }}">{{ $panel['title'] }}</h2>
<a class="view-all" href="{{ \App\Support\PublicNavigation::url(str_contains($panel['key'], 'group') ? 'ranking.group' : 'ranking.idol', ['gender' => str_starts_with($panel['key'], 'boy') ? 'boy' : 'girl']) }}">{{ __('ui.homepage_ranking_view_all') }} <span aria-hidden="true">&#8250;</span></a>
    </header>
    <ol class="ranking-list">
        @foreach ($panel['members'] as $member)
            @php($detailUrl = \App\Support\PublicUrl::idol($member, localized: true))
            @php($voteImage = $member['image_url'] ?? \App\Support\ManagedImageStorage::defaultUrl())
            @php($singleImageLeader = $loop->first && count($panel['images']) === 1)
            <li @class(['ranking-entry', 'ranking-entry--first' => $loop->first, 'ranking-entry--single-leader' => $singleImageLeader])>
                @if ($loop->first)
                    {{-- Only real public Fan Post media is shown in this image strip. --}}
                    <a class="top-post-images" style="--image-count: {{ max(1, min(3, count($panel['images']))) }}" href="{{ $detailUrl }}" aria-label="{{ __('ui.popular_rank_details', ['name' => $member[0]]) }}">
                        @foreach ($panel['images'] as $image)
                            <img src="{{ $image }}" width="320" height="320" alt="{{ __('ui.fan_post_image_for', ['name' => $member[0]]) }}" loading="lazy">
                        @endforeach
                        <x-ranking-badge :rank="$loop->iteration" decorative />
                    </a>
                @else
                    @php($representativeImage = $member['representative_image_url'] ?? $voteImage)
                    <a class="ranking-thumbnail-wrap" href="{{ $detailUrl }}" aria-label="{{ __('ui.popular_rank_details', ['name' => $member[0]]) }}">
                        <img class="ranking-thumbnail" src="{{ $representativeImage }}" width="72" height="72" alt="{{ $representativeImage !== \App\Support\ManagedImageStorage::defaultUrl() ? __('ui.profile_image_alt', ['name' => $member[0]]) : '' }}">
                        <x-ranking-badge :rank="$loop->iteration" decorative />
                    </a>
                @endif
                <div class="ranking-member">
                    @if ($singleImageLeader)
                        <p class="ranking-leader-month">{{ __('ranking_featured.monthly_rank', ['month' => $monthLabel, 'rank' => 1]) }}</p>
                    @endif
                    <h3><a translate="no" href="{{ $detailUrl }}">{{ $member[0] }}</a></h3>
                        <div class="ranking-row-stats">
                            <p class="ranking-stat heart-total"><svg aria-hidden="true"><use href="#icon-heart"/></svg><span class="sr-only">{{ __('ui.hearts_aria') }}</span><span data-vote-total-display="{{ $member['idx'] }}">{{ number_format($member[1]) }}</span></p>
                            @if (($member[2] ?? 0) > 0)
                                <a class="ranking-stat ranking-row-posts" href="{{ $detailUrl }}#fan-posts-title" aria-label="{{ __('ui.fan_posts_count_aria', ['amount' => number_format($member[2])]) }}">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8" cy="8" r="1.5"/><path d="m4 17 5-5 4 4 3-3 5 5"/></svg><span>{{ number_format($member[2]) }}</span>
                                </a>
                            @endif
                            @if (!$loop->first)
                                <span class="ranking-home-gap-wrap" data-ranking-previous-hearts="{{ $member['previous_hearts'] }}">
                                    <span class="idol-ranking-gap">
                                        <span class="idol-ranking-gap-label">{{ __('ui.ranking_gap_to', ['rank' => $loop->iteration - 1]) }}</span>
                                        <strong data-ranking-gap-amount>+{{ number_format($member['previous_hearts'] - $member[1]) }}</strong>
                                        <svg aria-hidden="true"><use href="#icon-heart"/></svg>
                                    </span>
                                </span>
                            @endif
                        </div>
                </div>
                <button type="button" class="heart-vote" data-heart-vote-open data-vote-target-id="{{ $member['idx'] }}" data-vote-name="{{ $member[0] }}" data-vote-meta="{{ $member['group'] }}" data-vote-image="{{ $voteImage }}" data-vote-total="{{ $member[1] }}" data-vote-posts="{{ $member[2] ?? 0 }}" data-vote-month="{{ \App\Support\BusinessTime::now()->format('Y-m') }}" aria-label="{{ __('ui.vote_hearts_for', ['name' => $member[0]]) }}" aria-haspopup="dialog" aria-controls="heart-vote-modal">
                    <svg aria-hidden="true"><use href="#icon-heart"/></svg>
                </button>
            </li>
        @endforeach
    </ol>
    @if (count($panel['members']) === 0)
        <p class="fan-post-empty">{{ __('ui.no_active_ranking_records') }}</p>
    @endif
</section>
