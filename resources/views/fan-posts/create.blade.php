@extends('layouts.app')
@php($editing = $editingPost !== null)
@section('title', ($editing ? __('ui.edit_fan_post') : __('ui.create_fan_post_title')).' | IdolRanking')

@section('content')
<div class="fan-post-create">
    <header class="fan-post-create-header">
        <h1>{{ $editing ? __('ui.edit_fan_post') : __('ui.create_fan_post_title') }}</h1>
        <p>{{ __('ui.share_favorite') }}@unless ($editing) {{ __('fan_post_cover.description') }}@endunless</p>
    </header>
    <div class="fan-post-create-layout">
        <form class="fan-post-create-form{{ $editing ? ' fan-post-edit-form' : '' }}" method="POST" action="{{ $editing ? route('fan-post.update', ['idx' => $editingPost['idx']]) : route('fan-post.store') }}" @unless($editing) enctype="multipart/form-data" data-existing-image="" data-validation-alert-message="{{ __('ui.fan_post_validation_alert') }}" @endunless data-fan-post-create novalidate>
            @csrf
            @unless($editing)
                <input type="hidden" name="request_key" value="{{ $requestKey }}">
            @endunless
            @if($editing) @method('PUT') @endif
            @if ($editing && $errors->any())<div class="fan-post-create-errors" role="alert"><strong>{{ __('ui.check_form') }}</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

            @unless($editing)
            <div class="fan-post-create-field fan-post-idol-target">
                <div class="fan-post-create-label">{{ __('ui.idol') }} <span>*</span></div>
                <div>
                    <input type="hidden" name="idol_idx" value="{{ $selectedIdolIdx }}" data-post-idol-idx>
                    <input type="hidden" name="idol_category" value="{{ $idolCategory === 'other' ? 'other' : '' }}" data-post-idol-category>
                    <div class="fan-post-idol-selection" data-post-idol-selection data-choose-label="{{ __('fan_post_target.choose') }}" data-change-label="{{ __('fan_post_target.change') }}">
                        <div class="fan-post-idol-placeholder" data-post-idol-placeholder @if($selectedIdol || $idolCategory === 'other') hidden @endif>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4.5 21a7.5 7.5 0 0 1 15 0"/></svg>
                            <span>{{ __('fan_post_target.guidance') }}</span>
                        </div>
                        <div class="fan-post-idol-chosen" data-post-idol-chosen @unless($selectedIdol) hidden @endunless>
                            <img @if($selectedIdol) src="{{ $selectedIdol['image_url'] }}" @endif alt="" width="56" height="56" data-post-idol-image>
                            <span><strong data-post-idol-name>{{ $selectedIdol['name'] ?? '' }}</strong><small data-post-idol-group>{{ $selectedIdol['category'] ?? '' }}</small></span>
                        </div>
                        <div class="fan-post-idol-other" data-post-idol-other @unless($idolCategory === 'other') hidden @endunless>{{ __('ui.fan_post_category_other') }}</div>
                        <button type="button" data-post-idol-open aria-haspopup="dialog" aria-controls="fan-post-idol-dialog">{{ $selectedIdol ? __('fan_post_target.change') : __('fan_post_target.choose') }}</button>
                    </div>
                    <label class="fan-post-idol-other-option"><input type="checkbox" data-post-idol-other-toggle @checked($idolCategory === 'other')> {{ __('ui.fan_post_category_other') }}</label>
                    <small>{{ __('ui.choose_post_idol') }}</small>
                    <x-idol-registration-prompt :approval-reward-amount="$approvalRewardAmount" />
                </div>
            </div>
            @endunless
            @if($editing)
            <div class="fan-post-create-field" data-idol-field @if($editingPost['idol_idx'] === null) hidden @endif>
                <label for="fan-post-idol">{{ __('ui.idol') }} <span>*</span></label>
                <div>
                        <select id="fan-post-idol" class="fan-post-sort-select" disabled aria-disabled="true">
                            <option translate="no" selected>{{ $editingPost['idol_name'] ?? __('ui.fan_post_category_other') }}{{ $editingPost['idol_type'] === 'group' ? ' ('.__('ui.group_type').')' : '' }}</option>
                        </select>
                        <small>{{ __('ui.fan_post_edit_fields_immutable') }}</small>
                </div>
            </div>
            @endif
            <div class="fan-post-create-field">
                <label for="fan-post-language">{{ __('ui.post_language') }} <span>*</span></label>
                <div>
                    @if($editing)
                        <select id="fan-post-language" class="fan-post-sort-select" disabled aria-disabled="true">
                            <option selected>{{ $editingPost['language_name'] }}{{ $editingPost['language_code'] !== '' ? ' ('.strtoupper($editingPost['language_code']).')' : '' }}</option>
                        </select>
                        <small>{{ __('ui.fan_post_edit_fields_immutable') }}</small>
                    @else
                        <select id="fan-post-language" class="fan-post-sort-select" name="language_code" required>
                            <option value="auto" @selected(old('language_code', ($randomDummyMode ?? false) ? 'ko' : 'auto') === 'auto')>{{ __('ui.post_language_auto_detect') }}</option>
                            @foreach($postLanguages as $code => $name)
                                <option value="{{ $code }}" @selected(old('language_code', ($randomDummyMode ?? false) ? 'ko' : 'auto') === $code)>{{ $name }} ({{ strtoupper($code) }})</option>
                            @endforeach
                        </select><small>{{ __('ui.post_language_help') }}</small>
                    @endif
                </div>
            </div>
            <div class="fan-post-create-field fan-post-media-field">
                <div id="fan-post-media-label" class="fan-post-create-label">{{ __('ui.media') }}</div>
                <div role="group" aria-labelledby="fan-post-media-label">
                    @if ($editing)
                        @if (($editingPost['media_type'] ?? null) === 'image')
                            <div class="fan-post-image-selection fan-post-image-readonly">
                                <img src="{{ $editingPost['image_url'] }}" alt="{{ __('ui.selected_fan_post_image') }}">
                                <p>{{ __('ui.fan_post_media_immutable') }}</p>
                            </div>
                        @elseif (($editingPost['media_type'] ?? null) === 'youtube')
                            <p class="fan-post-media-readonly-note"><a href="{{ $editingPost['youtube_url'] }}" target="_blank" rel="noopener noreferrer">{{ __('ui.youtube_video') }}</a> · {{ __('ui.fan_post_media_immutable') }}</p>
                        @else
                            <p class="fan-post-media-readonly-note">{{ __('ui.fan_post_media_immutable') }}</p>
                        @endif
                    @else
                        <input type="hidden" name="media_type" value="{{ old('media_type', $editingPost['media_type'] ?? 'text') }}" data-media-type>
                        <div class="fan-post-media-tabs" role="tablist" aria-label="{{ __('ui.media_type') }}">
                            <button type="button" role="tab" data-media-tab="image" @disabled($editing && empty($editingPost['image_url']))><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m4 18 5-5 4 4 3-3 4 4"/></svg>{{ __('ui.image') }}</button>
                            <button type="button" role="tab" data-media-tab="youtube"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m10 9 5 3-5 3Z"/></svg>YouTube</button>
                        </div>
                        <section data-media-panel="image">
                            @unless($editing)<label class="fan-post-upload" for="fan-post-image"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m4 18 5-5 4 4 3-3 4 4"/></svg><strong>{{ __('ui.upload_image_prompt') }}</strong><span>{{ __('ui.image_help') }}</span></label>@endunless
                            <input id="fan-post-image" class="visually-hidden" type="file" name="image" accept="image/jpeg,image/png,image/gif" data-image-input @disabled($editing)>
                            <div class="fan-post-image-selection" data-image-selection @if(empty($editingPost['image_url'])) hidden @endif><img src="{{ $editingPost['image_url'] ?? '' }}" alt="{{ __('ui.selected_fan_post_image') }}" data-image-preview><div><button type="button" data-crop-open @disabled($editing)>{{ __('ui.edit_crop') }}</button><button type="button" data-image-remove @disabled($editing)>{{ __('ui.remove') }}</button></div></div>
                        </section>
                        <section data-media-panel="youtube" hidden><label class="visually-hidden" for="fan-post-youtube">{{ __('ui.youtube_url') }}</label><input id="fan-post-youtube" name="youtube_url" value="{{ old('youtube_url', $editingPost['youtube_url'] ?? '') }}" placeholder="https://www.youtube.com/watch?v=..."><small>{{ __('ui.youtube_url_help') }}</small></section>
                    @endif
                </div>
            </div>
            <div class="fan-post-create-field">
                <label for="fan-post-content">{{ __('ui.content') }}</label>
                <div><textarea id="fan-post-content" name="content" maxlength="2000" rows="6" placeholder="{{ __('ui.content_placeholder') }}">{{ old('content', $editingPost['content'] ?? '') }}</textarea><output class="fan-post-counter" for="fan-post-content">{{ mb_strlen(old('content', $editingPost['content'] ?? '')) }}/2000</output></div>
            </div>
            <div class="fan-post-create-field">
                <label for="fan-post-tag-entry">{{ __('ui.tags') }}</label>
                <div><div class="fan-post-tags-input" data-tags-input><div data-tag-chips></div><input id="fan-post-tag-entry" placeholder="{{ __('ui.tag_placeholder') }}"></div><input type="hidden" name="tags" value="{{ old('tags', $editingPost['tags'] ?? '') }}" data-tags-value><small>{{ __('ui.tag_help') }}</small></div>
            </div>
            @if(!$editing && ($isAdmin ?? false))
                <div class="fan-post-create-field fan-post-auto-distribute">
                    <span aria-hidden="true"></span>
                    <div><label><input type="checkbox" name="auto_distribute" value="1" @checked(old('auto_distribute', true))> 자동 분산 발행</label><small>선택하면 게시물이 즉시 공개되지 않고 자동 분산 발행 대기열에 등록됩니다.</small></div>
                </div>
            @endif
            <div class="fan-post-create-actions"><button type="submit">{{ $editing ? __('ui.save_changes') : __('ui.post_fan_post') }}</button><a href="{{ $editing ? \App\Support\PublicUrl::fanPost((int) $editingPost['idx']) : \App\Support\PublicNavigation::url('home') }}">{{ __('ui.cancel') }}</a></div>
        </form>

        <aside class="fan-post-guidelines" aria-label="{{ __('ui.fan_post_guidelines') }}">
            <section><h2>{{ __('ui.posting_tips') }}</h2><ul><li>{{ __('ui.be_respectful_positive') }}</li><li>{{ __('ui.use_relevant_tags') }}</li><li>{{ __('ui.avoid_harmful_content') }}</li><li>{{ __('ui.fan_post_representative_image_tip') }}</li></ul>
                @if(!$editing && $fanPostRewardAmount > 0)
                    <div class="idol-request-reward-notice fan-post-writing-reward"><p>{{ __('ui.fan_post_reward_tip_before') }}<span class="fan-post-writing-reward-amount"><svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><use href="#icon-heart"/></svg>+{{ number_format($fanPostRewardAmount) }}</span>{{ __('ui.fan_post_reward_tip_after') }}@if($fanPostRewardDailyLimit > 0){{ ' ' }}<span>{{ __('ui.fan_post_reward_daily_limit', ['limit' => number_format($fanPostRewardDailyLimit)]) }}</span>@endif</p></div>
                @endif
            </section>
            @unless($editing)<section><h2>{{ __('ui.media_guidelines') }}</h2><h3>{{ __('ui.image') }}</h3><ul><li>JPG, PNG or GIF</li><li>{{ __('ui.maximum_5mb') }}</li><li>{{ __('ui.one_image') }}</li><li>{{ __('ui.images_editable') }}</li></ul><h3>{{ __('ui.youtube_video') }}</h3><ul><li>{{ __('ui.youtube_url_help') }}</li><li>{{ __('ui.one_youtube_video') }}</li><li>{{ __('ui.youtube_embedded') }}</li></ul></section>@endunless
            <section><h2>{{ __('ui.community_guidelines') }}</h2><ul><li>{{ __('ui.no_hate_speech') }}</li><li>{{ __('ui.no_illegal_content') }}</li><li>{{ __('ui.friendly_community') }}</li></ul></section>
        </aside>
    </div>
</div>

@unless($editing)
<x-idol-search-dialog id="fan-post-idol-dialog" :endpoint="route('my-page.favorite-idols.search')" :favorites="$favoriteIdols" />
<dialog class="fan-post-crop-dialog" data-crop-dialog aria-labelledby="crop-image-title">
    <form method="dialog" class="fan-post-crop-modal">
        <header><h2 id="crop-image-title">{{ __('ui.crop_image') }}</h2><button type="button" data-crop-cancel aria-label="{{ __('ui.close_crop_image') }}"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M18 6 6 18"/></svg></button></header>
        <div class="fan-post-crop-stage" data-crop-stage><canvas data-crop-canvas></canvas><span aria-hidden="true"></span></div>
        <div class="fan-post-crop-zoom"><button type="button" data-zoom-out aria-label="{{ __('ui.zoom_out') }}"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 12h14"/></svg></button><input type="range" min="1" max="3" step="0.01" value="1" data-crop-zoom aria-label="{{ __('ui.image_zoom') }}"><button type="button" data-zoom-in aria-label="{{ __('ui.zoom_in') }}"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 5v14M5 12h14"/></svg></button></div>
        <div class="fan-post-crop-actions"><button type="button" data-crop-cancel>{{ __('ui.cancel') }}</button><button type="button" data-crop-apply>{{ __('ui.apply') }}</button></div>
    </form>
</dialog>
@endunless
@if(!$editing && $errors->any())
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.querySelector('[data-fan-post-create]');
            const errors = @json($errors->all());
            const firstErrorKey = @json($errors->keys()[0] ?? null);
            window.alert([@json(__('ui.fan_post_validation_alert')), '', ...errors.map((message) => `- ${message}`)].join('\n'));
            const field = firstErrorKey ? form?.elements.namedItem(firstErrorKey) : null;
            const target = firstErrorKey === 'idol_idx' || firstErrorKey === 'idol_category'
                ? form?.querySelector('[data-post-idol-open], [data-post-idol-other-toggle]')
                : field instanceof RadioNodeList ? field[0] : field;
            if (target instanceof HTMLElement && !target.disabled) {
                target.focus({ preventScroll: true });
                target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    </script>
@endif
@endsection
