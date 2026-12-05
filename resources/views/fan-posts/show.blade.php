@extends('layouts.app')

@section('title', $seo['title'])

@section('content')
    @php
        $writePostUrl = route('fan-post.create', $post['idol_idx'] === null ? [] : ['idol_idx' => $post['idol_idx']], false);
        $canWritePost = request()->attributes->get('currentMember') !== null;
    @endphp
    <div class="fan-post-detail">
        <x-fan-posts-hero />
        <div class="fan-detail-columns">
            <div class="fan-detail-main">
                <article @class(['fan-detail-post', 'fan-detail-post--instagram' => filled($post['instagram_source_url'] ?? null)])>
                <div class="fan-detail-post-header">
                    <div class="fan-detail-author">
                        <x-member-link :member-code="$post['author']['member_code'] ?? null" :label="isset($post['author']['member_code']) ? __('ui.member_view_posts_label', ['name' => $post['author']['nickname']]) : null">
                            <img src="{{ \App\Support\ManagedImageStorage::publicUrl($post['author']['image_url'] ?? null) }}" width="42" height="42" alt="">
                        </x-member-link>
                        <div><span class="fan-detail-author-identity"><x-member-link :member-code="$post['author']['member_code'] ?? null" class="fan-detail-author-name"><x-country-flag :code="$post['author']['country_code'] ?? null" /><span translate="no">{{ $post['author']['nickname'] }}</span></x-member-link>
                            @if (\App\Support\FanPostLanguages::isValid($post['author']['language_code'] ?? null))
                                @php
                                    $authorLanguage = strtoupper($post['author']['language_code']);
                                @endphp
                                <span class="fan-post-author-badge" title="{{ $authorLanguage }}" aria-label="{{ $authorLanguage }}">{{ $authorLanguage }}</span>
                            @endif
                        </span>
                        <small class="fan-detail-time">{{ $post['time'] }}</small></div>
                    </div>
                    <div class="fan-detail-owner-actions">
                        @if ($isOwnPost)
                            <a class="fan-detail-report" href="{{ route('fan-post.edit', ['idx' => $post['idx']]) }}">{{ __('ui.edit') }}</a>
                        @endif
                        <x-social-share :url="$seo['url']" :title="$post['title']" class="fan-detail-report" :aria-label="__('share.title')" />
                        @if ($isAdmin)
                            <form method="post" action="{{ route('admin.fan-posts.destroy', ['idx' => $post['idx']]) }}"
                                data-confirm="{{ __('ui.confirm_delete_fan_post') }}" onsubmit="return confirm(this.dataset.confirm)">
                                @csrf
                                @method('DELETE')
                                <button class="fan-detail-report fan-detail-admin-delete" type="submit" title="{{ __('ui.delete_fan_post') }}">{{ __('ui.delete') }}</button>
                            </form>
                        @elseif ($isOwnPost)
                            <form method="post" action="{{ route('fan-post.destroy', ['idx' => $post['idx']]) }}"
                                data-confirm="{{ __('ui.confirm_delete_fan_post') }}" onsubmit="return confirm(this.dataset.confirm)">
                                @csrf
                                @method('DELETE')
                                <button class="fan-detail-report fan-detail-owner-delete" type="submit">{{ __('ui.delete') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
                @if ($post['instagram_embed_url'] ?? null)
                    <div class="fan-detail-instagram-video"><iframe src="{{ $post['instagram_embed_url'] }}" title="{{ $post['title'] }}" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe></div>
                @elseif (($post['media_type'] ?? (!empty($post['youtube_video_id']) ? 'youtube' : 'image')) === 'youtube')
                    <div class="fan-detail-video"><iframe src="https://www.youtube-nocookie.com/embed/{{ $post['youtube_video_id'] }}" title="{{ $post['title'] }}" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe></div>
                @elseif (($post['media_type'] ?? 'image') === 'image')
                    @php($detailImageUrl = \App\Support\ManagedImageStorage::publicUrl($post['image_url'] ?? null))
                    @php($hasDetailImage = $detailImageUrl !== \App\Support\ManagedImageStorage::defaultUrl())
                    @if (filled($post['original_image_url'] ?? null))
                        <a class="fan-detail-image-link" href="{{ $post['original_image_url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('ui.open_original_image') }}">
                    @endif
                    <img class="fan-detail-image" src="{{ $detailImageUrl }}"
                        alt="{{ $hasDetailImage ? __('ui.fan_post_image_alt', ['title' => $post['title']]) : '' }}"
                        @if ($hasDetailImage) data-fan-post-image-alt="{{ __('ui.fan_post_image_alt') }}" @endif>
                    @if (filled($post['original_image_url'] ?? null))</a>@endif
                @endif
                <div id="fan-post-translation-content" class="fan-detail-comment" data-fan-post-content>{{ $post['display_body'] }}</div>
                @php($showTranslationControl = \Illuminate\Support\Str::trim($post['display_body']) !== ''
                    && \App\Support\FanPostLanguages::isValid($post['language_code'] ?? null)
                    && !\App\Support\FanPostLanguages::matchesUiLocale($post['language_code'] ?? null, app()->getLocale()))
                @if ($showTranslationControl)
                    <div class="fan-post-title-translation" data-fan-post-translation
                        data-endpoint="{{ route('fan-post.translation', ['idx' => $post['idx']]) }}"
                        data-original-title="{{ $post['title'] }}"
                        data-target-language="{{ app()->getLocale() }}">
                        <button type="button" data-translation-toggle aria-expanded="false"
                                aria-controls="fan-post-translation-content">{{ __('ui.translate') }}</button>
                        <p class="fan-post-title-translation-status" data-translation-status role="status" aria-live="polite" hidden></p>
                    </div>
                @endif
                @if ($post['instagram_source_url'] ?? null)
                    <p><a href="{{ $post['instagram_source_url'] }}" target="_blank" rel="noopener noreferrer">{{ __('ui.instagram_original_post') }}</a></p>
                @endif
                <ul class="fan-detail-tags" aria-label="{{ __('ui.tags_label') }}">
                    @foreach ($post['tags'] as $tag)<li>#{{ $tag }}</li>@endforeach
                </ul>
                @if ($idolRankingCard)
                    <ol class="idol-ranking-grid fan-detail-ranking" start="{{ $idolRankingCard['rank'] }}"
                        data-ranking-rows data-leader-hearts="{{ $idolRankingCard['leaderHearts'] }}" data-refresh-vote-ranking>
                        <li>
                            <x-idol-ranking-card :idol="$idolRankingCard['idol']" :rank="$idolRankingCard['rank']"
                                :vote-month="$idolRankingCard['voteMonth']" :leader-hearts="$idolRankingCard['leaderHearts']" />
                        </li>
                    </ol>
                @endif
                <div class="fan-detail-statistics">
                    <div class="fan-detail-statistics-group">
                        <span><svg aria-hidden="true"><use href="#icon-eye"/></svg>{{ number_format($post['views']) }} <span>{{ __('ui.views_label') }}</span></span>
                        <span><svg aria-hidden="true"><use href="#icon-recommend"/></svg><span><span data-monthly-recommendation-count>{{ number_format($post['monthly_recommendations']) }}</span> (<span data-recommendation-count>{{ number_format($post['recommendations']) }}</span>)</span> <span>{{ __('ui.recommendations_label') }}</span></span>
                        <span><svg aria-hidden="true"><use href="#icon-comment"/></svg><span data-fan-post-comment-count>{{ $comments->total() }}</span> <span>{{ __('ui.comments') }}</span></span>
                    </div>
                    <div @class(['fan-detail-actions', 'fan-detail-actions--admin' => $isAdmin])>
                        <button class="fan-detail-recommend" type="button"
                            data-fan-post-recommend data-endpoint="{{ route('fan-post.recommendation', $post['idx']) }}"
                            data-signed-in="{{ request()->attributes->get('currentMember') ? 'true' : 'false' }}"
                            data-request-key="{{ $recommendationRequestKey }}"
                            data-csrf="{{ csrf_token() }}" aria-pressed="{{ $isRecommended ? 'true' : 'false' }}"
                            @disabled($isRecommended)>
                            <svg aria-hidden="true"><use href="#icon-recommend"/></svg>
                            <span>{{ __('ui.like') }}</span>
                        </button>
                        <button class="fan-detail-report" type="button" data-fan-post-report-open
                            data-endpoint="{{ route('fan-post.report', ['idx' => $post['idx']]) }}" data-report-title="{{ __('ui.report_fan_post') }}"
                            data-signed-in="{{ request()->attributes->get('currentMember') ? 'true' : 'false' }}"
                            @disabled($isOwnPost) @if ($isOwnPost) title="{{ __('ui.report_own_post_blocked') }}" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17V10a5 5 0 0 1 10 0v7M5 17h14v4H5zM12 1v2M4.2 3.7l1.5 1.5M19.8 3.7l-1.5 1.5M1 10h2m18 0h2"/></svg>
                            <span>{{ __('ui.report') }}</span>
                        </button>
                    </div>
                </div>
                <p class="fan-detail-report-success" data-fan-post-report-success role="status" hidden></p>
                </article>
                <div class="fan-detail-write-actions">
                    @include('fan-posts.partials.detail-write-button')
                </div>
                <section id="comments" class="fan-detail-comments" aria-labelledby="comments-title">
                    <h2 id="comments-title">{{ __('ui.comments') }} <span data-fan-post-comment-count>{{ $comments->total() }}</span></h2>
                    @php($commentMember = request()->attributes->get('currentMember'))
                    <form class="fan-detail-compose" action="{{ route('fan-post.comments.store', $post['idx']) }}" method="post"
                        data-fan-post-comment-form data-signed-in="{{ $commentMember ? 'true' : 'false' }}">
                        @csrf
                        <input type="hidden" name="request_key" value="">
                        @if ($commentMember)
                            <img class="fan-detail-compose-avatar" src="{{ \App\Support\ManagedImageStorage::publicUrl($commentMember->profile_image_path) }}" width="38" height="38" alt="">
                        @else
                            <span class="fan-detail-compose-avatar" aria-hidden="true">G</span>
                        @endif
                        <div class="fan-detail-compose-fields">
                            <label class="sr-only" for="comment-body">{{ __('ui.write_comment') }}</label>
                            <textarea id="comment-body" name="content" rows="1" maxlength="1000" placeholder="{{ __('ui.comment_placeholder') }}"></textarea>
                            <div class="fan-detail-compose-actions">
                                <label class="sr-only" for="comment-language">{{ __('ui.comment_language') }}</label>
                                <select id="comment-language" class="fan-detail-compose-language" name="language_code"
                                    aria-label="{{ __('ui.comment_language') }}">
                                    @foreach (\App\Support\FanPostLanguages::all() as $code => $name)
                                        <option value="{{ $code }}" @selected(old('language_code', ($randomDummyMode ?? false) ? 'ko' : app()->getLocale()) === $code)>{{ $name }} ({{ strtoupper($code) }})</option>
                                    @endforeach
                                </select>
                                <button type="submit">{{ __('ui.submit') }}</button>
                            </div>
                        </div>
                    </form>
                    <p class="fan-detail-comment-message" data-fan-post-comment-message role="status" hidden></p>
                    <ul @class(['fan-detail-comment-list', 'fan-detail-comment-list--has-pagination' => $comments->hasPages()]) data-fan-post-comment-list>
                        @foreach ($comments as $comment)
                            <li data-comment-idx="{{ $comment['idx'] ?? '' }}">
                                <x-member-link :member-code="$comment['member_code'] ?? null" :label="isset($comment['member_code']) ? __('ui.member_view_posts_label', ['name' => $comment['nickname']]) : null">
                                    <img src="{{ \App\Support\ManagedImageStorage::publicUrl($comment['image_url'] ?? null) }}" width="38" height="38" alt="" loading="lazy">
                                </x-member-link>
                                <div class="fan-detail-comment-content">
                                    <div class="fan-detail-comment-heading">
                                        <h3><x-member-link :member-code="$comment['member_code'] ?? null" class="fan-detail-author-name"><x-country-flag :code="$comment['country_code'] ?? null" /><span translate="no">{{ $comment['nickname'] }}</span></x-member-link> <small class="fan-detail-time">{{ $comment['time'] }}</small></h3>
                                        @if ($comment['can_delete'] ?? false)
                                            <button class="fan-detail-comment-delete" type="button" data-comment-delete
                                                data-endpoint="{{ route('fan-post.comments.destroy', ['idx' => $post['idx'], 'commentIdx' => $comment['idx']]) }}"
                                                data-csrf="{{ csrf_token() }}">{{ __('ui.delete_comment') }}</button>
                                        @elseif ($comment['can_report'] ?? false)
                                            <button class="fan-detail-comment-report" type="button" data-comment-report-open
                                                data-endpoint="{{ $comment['report_url'] }}" data-report-title="{{ __('ui.report_comment') }}"
                                                data-signed-in="{{ request()->attributes->get('currentMember') ? 'true' : 'false' }}"
                                                aria-haspopup="dialog" aria-controls="fan-post-report-modal"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17V10a5 5 0 0 1 10 0v7M5 17h14v4H5zM12 1v2M4.2 3.7l1.5 1.5M19.8 3.7l-1.5 1.5M1 10h2m18 0h2"/></svg>{{ __('ui.report') }}</button>
                                        @endif
                                        @if ($comment['can_suspend'] ?? false)
                                            <button class="fan-detail-comment-delete" type="button" data-comment-suspend
                                                data-endpoint="{{ route('fan-post.comments.suspend', ['idx' => $post['idx'], 'commentIdx' => $comment['idx']]) }}"
                                                data-csrf="{{ csrf_token() }}" data-confirm="{{ __('ui.suspend_confirm') }}">{{ __('ui.suspend_account') }}</button>
                                        @endif
                                    </div>
                                    @if (\App\Support\FanPostLanguages::canonicalCode($comment['language_code'] ?? null) !== null && \App\Support\FanPostLanguages::canonicalCode($comment['language_code'] ?? null) !== app()->getLocale())
                                        <div class="fan-post-comment-translation" data-comment-translation
                                            data-endpoint="{{ route('fan-post.comments.translation', ['idx' => $post['idx'], 'commentIdx' => $comment['idx']]) }}"
                                            data-target-language="{{ app()->getLocale() }}">
                                            <p class="fan-post-comment-body"><span id="fan-post-comment-{{ $comment['idx'] }}-content">{{ $comment['body'] }}</span> <button type="button" data-comment-translation-toggle aria-expanded="false"
                                                aria-controls="fan-post-comment-{{ $comment['idx'] }}-content">{{ __('ui.translate') }}</button></p>
                                            <p data-comment-translation-status role="status" aria-live="polite" hidden></p>
                                        </div>
                                    @else
                                        <p>{{ $comment['body'] }}</p>
                                    @endif
                                    @if ($comment['rewarded_hearts'] !== null)
                                        <span class="fan-detail-comment-reward"><svg aria-hidden="true"><use href="#icon-heart"/></svg><span>+{{ number_format($comment['rewarded_hearts']) }}</span></span>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <x-number-pagination :paginator="$comments" :window="0" :label="__('ui.comment_pages')" />
                </section>
            </div>
            <aside class="fan-detail-sidebar">
                <x-fan-post-sidebar-list :posts="$morePosts" :title="__('ui.more_posts_author')" heading-id="more-posts-title"
                    :see-all-url="isset($post['author']['member_code']) ? \App\Support\PublicNavigation::url('member.fan-posts', ['member_code' => $post['author']['member_code']]) : null" />
                <x-fan-post-sidebar-list :posts="$trendingPosts" :title="__('ui.trending_fan_posts')" heading-id="trending-posts-title" :see-all-url="route('fan-posts.index')" />
                @production
                    <div class="fan-detail-sidebar-ad">
                        <template id="fan-detail-sidebar-ad-slot">
                            <!-- 아이돌랭킹-사각형 -->
                            <ins class="adsbygoogle"
                                 data-adsense-slot
                                 style="display:block"
                                 data-ad-client="ca-pub-8090641293214380"
                                 data-ad-slot="9860451136"
                                 data-ad-format="auto"
                                 data-full-width-responsive="true"></ins>
                        </template>
                    </div>
                @endproduction
            </aside>
        </div>
        @production
            <div class="fan-detail-list-ad">
                <template id="fan-detail-list-ad-slot">
                    <x-idol-detail-horizontal-ad />
                </template>
            </div>
        @endproduction
        <x-fan-post-list :posts="$posts" :current-fan-post-idx="$post['idx']" heading-id="detail-fan-posts-title" layout="detail" :empty-message="__('ui.no_fan_posts')"
            :detail-query="$listQuery + ['posts_page' => $posts->currentPage()]">
            <x-slot:heading>
                <div class="member-post-list-heading public-fan-posts-heading">
                    <div><h2 id="detail-fan-posts-title">{{ $listContext->heading }}</h2></div>
                    <div class="idol-detail-fan-post-actions member-fan-post-actions fan-post-toolbar">
                        <form method="get" action="{{ \App\Support\PublicUrl::fanPost($post) }}#detail-fan-posts-title">
                            @foreach ($listContext->parameters as $key => $value)
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endforeach
                            <input type="hidden" name="posts_page" value="{{ $posts->currentPage() }}">
                            @if ($comments->currentPage() > 1)
                                <input type="hidden" name="comments_page" value="{{ $comments->currentPage() }}">
                            @endif
                            <label class="sr-only" for="detail-fan-post-sort">{{ __('ui.sort_fan_posts') }}</label>
                            <select id="detail-fan-post-sort" name="sort" onchange="this.form.submit()">
                                <option value="latest" @selected($fanPostSort === 'latest')>{{ __('ui.latest') }}</option>
                                <option value="monthly_liked" @selected($fanPostSort === 'monthly_liked')>{{ __('ui.monthly_liked') }}</option>
                                <option value="liked" @selected($fanPostSort === 'liked')>{{ __('ui.most_liked') }}</option>
                                <option value="commented" @selected($fanPostSort === 'commented')>{{ __('ui.most_commented') }}</option>
                            </select>
                            <noscript><button type="submit">{{ __('ui.apply') }}</button></noscript>
                        </form>
                        @if (request()->attributes->get('currentMember'))
                            <a class="idol-detail-create-post" href="{{ route('fan-post.create', $post['idol_idx'] === null ? ['idol_category' => 'other'] : ['idol_idx' => $post['idol_idx']]) }}">{{ $post['idol_idx'] === null ? __('ui.create_fan_post') : __('ui.more_idol_fan_posts') }}</a>
                        @else
                            <button class="idol-detail-create-post" type="button" data-sign-in-open aria-haspopup="dialog" aria-controls="sign-in-modal">{{ $post['idol_idx'] === null ? __('ui.create_fan_post') : __('ui.more_idol_fan_posts') }}</button>
                        @endif
                    </div>
                </div>
            </x-slot:heading>
        </x-fan-post-list>
        <x-number-pagination :paginator="$posts" />
    </div>
    <x-comment-report-dialog :title="__('ui.report_fan_post')" :action="route('fan-post.report', ['idx' => $post['idx']])" />
@endsection
