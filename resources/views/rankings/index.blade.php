@extends('layouts.app')

@section('title', $seo['title'])

@section('content')
    <div class="ranking-page ranking-page--{{ $theme }}">
        <h1 class="ranking-page-title">{{ $title }}</h1>

        <div class="ranking-controls">
            <nav class="ranking-gender-filter" aria-label="{{ __('ui.ranking_filter') }}">
                @foreach (['all' => __('ui.all'),
                    'boy' => $rankingType === 'group' ? __('ui.idol_duplicate_category_boy_group') : __('ui.boy'),
                    'girl' => $rankingType === 'group' ? __('ui.idol_duplicate_category_girl_group') : __('ui.girl')] as $value => $label)
                    <a href="{{ \App\Support\PublicNavigation::url('ranking.'.$rankingType, ['gender' => $value, 'month' => $monthValue]) }}" @if($gender === $value) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <div class="ranking-month-actions">
                <nav class="ranking-month-selector" aria-label="{{ __('ui.month') }}">
                    @if($previousMonth)
                        <a href="{{ \App\Support\PublicNavigation::url('ranking.'.$rankingType, ['gender' => $gender, 'month' => $previousMonth]) }}" aria-label="{{ __('ui.previous_month') }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m15 5-7 7 7 7"/></svg></a>
                    @else
                        <span class="is-disabled" aria-label="{{ __('ui.previous_month') }}" aria-disabled="true"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m15 5-7 7 7 7"/></svg></span>
                    @endif
                    <span>{{ $monthLabel }}</span>
                    @if($nextMonth)
                        <a href="{{ \App\Support\PublicNavigation::url('ranking.'.$rankingType, ['gender' => $gender, 'month' => $nextMonth]) }}" aria-label="{{ __('ui.next_month') }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 5 7 7-7 7"/></svg></a>
                    @else
                        <span class="is-disabled" aria-label="{{ __('ui.next_month_unavailable') }}" aria-disabled="true"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 5 7 7-7 7"/></svg></span>
                    @endif
                </nav>
                <x-social-share :url="\App\Support\PublicNavigation::url('ranking.'.$rankingType, ['gender' => $gender, 'month' => $monthValue])"
                    :$title :modal-title="__('share.title').' · '.$title"
                    class="social-share-trigger--outlined ranking-share" />
            </div>
        </div>

        @if ($featured)
            <div class="ranking-featured-layout">
                <x-ranking-featured :idol="$featured" :vote-month="$monthValue" :month-label="$featuredMonth" :countries="$featuredCountries" :lead="$featuredLead" />
                <x-ranking-top-voters :voters="$topVoters" :idol-name="$featured['name']" :month-label="$monthLabel" />
            </div>
        @elseif ($idols === [])
            <p class="fan-post-empty" role="status">{{ __('ui.no_active_rankings', ['type' => $rankingType === 'idol' ? __('ui.idols') : __('ui.groups')]) }}</p>
        @endif

        @if ($rankedRows !== [])
            <ol class="idol-ranking-grid" start="{{ $firstRank }}" aria-label="{{ $title }}" data-ranking-rows data-leader-hearts="{{ $leaderHearts }}">
                @include('rankings.rows')
            </ol>
        @endif

        @if ($paginator->hasPages())
            <div @if ($nextBatchUrl) data-ranking-scroll data-next-url="{{ $nextBatchUrl }}" @endif>
                @if ($nextBatchUrl)
                    <div class="home-fan-post-loader" data-ranking-loader aria-live="polite" hidden>
                        <span class="home-fan-post-spinner" role="status" aria-label="{{ __('ranking_featured.loading') }}"></span>
                    </div>
                    <div class="home-fan-post-more" data-ranking-retry aria-live="polite" hidden>
                        <button class="social-share-trigger social-share-trigger--outlined" type="button">{{ __('ranking_featured.retry') }}</button>
                    </div>
                @endif
                <div data-ranking-pagination>
                    <x-number-pagination :$paginator :label="$title" />
                </div>
            </div>
        @endif
    </div>
@endsection
