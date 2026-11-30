@extends('layouts.app')

@section('title', __('ui.fan_posts').' | IdolRanking')

@section('content')
<div class="public-fan-posts-page">
    <x-fan-posts-hero />
    <x-fan-post-list :posts="$fanPosts" heading-id="public-fan-posts-title" layout="global" :empty-message="__('ui.no_fan_posts')"
        :detail-query="array_filter(['list' => 'all', 'category' => $category, 'sort' => $sort, 'posts_page' => $fanPosts->currentPage()])">
        <x-slot:heading>
            <div class="member-post-list-heading public-fan-posts-heading">
                <div><h2 id="public-fan-posts-title" class="sr-only">{{ __('ui.fan_posts') }}</h2></div>
                <div class="idol-detail-fan-post-actions member-fan-post-actions fan-post-toolbar">
                    <form method="get" action="{{ route('fan-posts.index') }}">
                        <label class="sr-only" for="public-fan-post-category">{{ __('ui.request_type') }}</label>
                        <select id="public-fan-post-category" class="fan-post-sort-select" name="category" onchange="this.form.submit()">
                            <option value="" @selected($category === null)>{{ __('ui.all') }}</option>
                            @foreach (['boy' => __('ui.boy'), 'boy_group' => __('ui.boy_group'), 'girl' => __('ui.girl'), 'girl_group' => __('ui.girl_group'), 'other' => __('ui.fan_post_category_other')] as $value => $label)
                                <option value="{{ $value }}" @selected($category === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <label class="sr-only" for="public-fan-post-sort">{{ __('ui.sort_fan_posts') }}</label>
                        <select id="public-fan-post-sort" class="fan-post-sort-select" name="sort" onchange="this.form.submit()">
                            <option value="latest" @selected($sort === 'latest')>{{ __('ui.latest') }}</option>
                            <option value="monthly_liked" @selected($sort === 'monthly_liked')>{{ __('ui.monthly_liked') }}</option>
                            <option value="liked" @selected($sort === 'liked')>{{ __('ui.most_liked') }}</option>
                            <option value="commented" @selected($sort === 'commented')>{{ __('ui.most_commented') }}</option>
                        </select>
                        <noscript><button type="submit">{{ __('ui.apply') }}</button></noscript>
                    </form>
                    @if (request()->attributes->get('currentMember'))
                        <a class="idol-detail-create-post" href="{{ route('fan-post.create') }}">+ {{ __('ui.create_fan_post') }}</a>
                    @else
                        <button class="idol-detail-create-post" type="button" data-sign-in-open aria-haspopup="dialog" aria-controls="sign-in-modal">+ {{ __('ui.create_fan_post') }}</button>
                    @endif
                </div>
            </div>
        </x-slot:heading>
    </x-fan-post-list>

    <x-number-pagination :paginator="$fanPosts" />
</div>
@endsection
