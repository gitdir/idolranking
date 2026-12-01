@extends('layouts.app')
@section('title', $seo['title'])

@section('content')
    <div class="fan-garden-page" @if ($member) data-fan-garden-member="{{ $member->member_code }}" @endif>
        <h1 class="sr-only">{{ __('fan_garden.page_title') }}</h1>
        <div class="fan-garden-layout">
            <div class="fan-garden-left">
                <section class="fan-garden-canvas" data-garden-viewport aria-label="{{ __('fan_garden.page_title') }}">
                    <div class="fan-garden-scene" data-garden-scene>
                        <div class="fan-garden-background" aria-hidden="true"
                            style="background-image: url('{{ asset('images/fan-garden/garden_grass_tile.webp') }}')"></div>
                        <div class="fan-garden-plots" aria-live="polite">
                            @for ($slot = 0; $slot < 3; $slot++)
                                <div data-garden-plot aria-label="{{ __('fan_garden.planted_pot') }}" hidden><span class="fan-garden-pot" role="img" aria-label="{{ __('fan_garden.planted_pot') }}"></span></div>
                            @endfor
                        </div>
                    </div>
                    <button type="button" class="fan-garden-edit-button"
                        aria-label="{{ __('fan_garden.edit_garden') }}" title="{{ __('fan_garden.edit_garden') }}"
                        @if ($member) data-garden-edit @else data-sign-in-open data-sign-in-return-url="{{ route('fan-garden.index') }}" aria-haspopup="dialog" aria-controls="sign-in-modal" @endif>
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <path d="M10 3h4l.6 2.4 1.5.9 2.4-.7 2 3.5-1.8 1.7v2.4l1.8 1.7-2 3.5-2.4-.7-1.5.9L14 21h-4l-.6-2.4-1.5-.9-2.4.7-2-3.5 1.8-1.7v-2.4L3.5 9.1l2-3.5 2.4.7 1.5-.9L10 3z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                    @if ($member)
                        <div class="fan-garden-edit-actions" data-garden-editor-controls data-garden-edit-actions hidden>
                            <button type="button" class="fan-garden-button" data-garden-save>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                                {{ __('fan_garden.edit_save') }}
                            </button>
                            <button type="button" class="fan-garden-button" data-garden-cancel>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                                {{ __('fan_garden.edit_cancel') }}
                            </button>
                        </div>
                        <div class="fan-garden-item-tools" data-garden-editor-controls data-garden-item-tools role="group" aria-label="{{ __('fan_garden.edit_item_tools') }}" hidden>
                            <button type="button" data-garden-item-action="flip" aria-label="{{ __('fan_garden.edit_flip') }}" title="{{ __('fan_garden.edit_flip') }}" aria-pressed="false">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18M4 16h5V8zm16 0h-5V8z"/></svg>
                            </button>
                            <button type="button" data-garden-item-action="front" aria-label="{{ __('fan_garden.edit_front') }}" title="{{ __('fan_garden.edit_front') }}">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14M12 20V8m-5 5 5-5 5 5"/></svg>
                            </button>
                            <button type="button" data-garden-item-action="back" aria-label="{{ __('fan_garden.edit_back') }}" title="{{ __('fan_garden.edit_back') }}">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 20h14M12 4v12m-5-5 5 5 5-5"/></svg>
                            </button>
                        </div>
                    @endif
                    <div class="fan-garden-zoom" data-garden-controls role="group" aria-label="{{ __('fan_garden.zoom_controls') }}">
                        <span class="fan-garden-zoom-value" data-garden-zoom-value aria-hidden="true">100%</span>
                        <input class="fan-garden-zoom-slider" type="range" min="100" max="300" value="100" data-garden-zoom-slider
                            aria-label="{{ __('fan_garden.zoom_controls') }}" aria-valuetext="100%">
                        <button type="button" data-garden-zoom="out" aria-label="{{ __('fan_garden.zoom_out') }}" disabled>−</button>
                        <button type="button" data-garden-zoom="in" aria-label="{{ __('fan_garden.zoom_in') }}">+</button>
                        <button type="button" data-garden-zoom="reset" aria-label="{{ __('fan_garden.zoom_reset') }}" disabled>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5"/></svg>
                        </button>
                    </div>
                </section>
                <div class="fan-garden-bottom-grid">
                    <section class="fan-garden-card" id="garden-shop" aria-labelledby="garden-shop-title">
                        <h2 id="garden-shop-title">{{ __('fan_garden.garden_shop') }}</h2>
                        <div class="fan-garden-shop-tabs" role="group" aria-label="{{ __('fan_garden.shop_categories') }}">
                            @foreach (['all', 'plants', 'decorations', 'backgrounds'] as $category)
                                <button type="button" @class(['is-active' => $category === 'all']) disabled>{{ __('fan_garden.category_'.$category) }}</button>
                            @endforeach
                        </div>
                        <div class="fan-garden-shop-items">
                            @foreach ($shopItems as $item)
                                <article class="fan-garden-shop-item">
                                    <img src="{{ asset('images/fan-garden/'.$item['image']) }}" width="180" height="170" alt="">
                                    <strong>{{ __('fan_garden.flower_'.$item['flower']) }}</strong>
                                    <span><svg aria-hidden="true"><use href="#icon-heart"/></svg> <span class="sr-only">{{ __('ui.balance_hearts') }}</span>{{ number_format($item['hearts']) }}</span>
                                    <button type="button" disabled>{{ __('fan_garden.purchase') }}</button>
                                </article>
                            @endforeach
                        </div>
                        <p class="fan-garden-note">{{ __('fan_garden.preview_unavailable') }}</p>
                    </section>

                    <section class="fan-garden-card" aria-labelledby="garden-guestbook-title">
                        <h2 id="garden-guestbook-title">{{ __('fan_garden.garden_guestbook') }}</h2>
                        <div class="fan-garden-guestbook-compose">
                            <input aria-label="{{ __('fan_garden.garden_guestbook') }}" placeholder="{{ __('fan_garden.guestbook_placeholder') }}" disabled>
                            <button type="button" class="fan-garden-button fan-garden-button--pink" disabled>{{ __('fan_garden.submit') }}</button>
                        </div>
                        <p class="fan-garden-placeholder">{{ __('fan_garden.under_development') }}</p>
                    </section>
                </div>
            </div>

            <div class="fan-garden-right">
                <aside class="fan-garden-sidebar">
                    <section class="fan-garden-card" aria-labelledby="garden-info-title">
                        <h2 id="garden-info-title">{{ __('fan_garden.my_garden_info') }}</h2>
                        @if ($member)
                            <div class="fan-garden-owner">
                                <x-member-avatar :member-code="$member->member_code" :nickname="$member->nickname"
                                    :image-url="\App\Support\ManagedImageStorage::publicUrl($member->profile_image_path)" />
                                <div class="fan-garden-owner-copy">
                                    <strong><x-member-link :member-code="$member->member_code">{{ $member->nickname }}</x-member-link></strong>
                                    @if ($member->country_code)
                                        <span class="fan-garden-country"><x-country-flag :code="$member->country_code" />
                                            {{ \App\Support\Countries::localizedName($member->country_code, app()->getLocale()) }}</span>
                                    @endif
                                    @if ($ownerHeartBalance !== null)
                                        <span class="ranking-voter-heart-count">
                                            <svg class="heart-icon--default" aria-hidden="true"><use href="#icon-heart"/></svg>
                                            <span @if ($isOwner) data-member-heart-balance @endif>{{ number_format($ownerHeartBalance) }}</span>
                                            <span class="sr-only">{{ __('ui.balance_hearts') }}</span>
                                        </span>
                                    @endif
                                </div>
                            </div>
                            <p class="fan-garden-note">{{ ($member->bio ?? null) ?: __('ui.no_bio') }}</p>
                        @else
                            <p class="fan-garden-note">{{ __('fan_garden.sign_in_note') }}</p>
                            <button type="button" class="fan-garden-button" data-sign-in-open
                                data-sign-in-return-url="{{ route('fan-garden.index') }}" aria-haspopup="dialog" aria-controls="sign-in-modal">{{ __('ui.sign_in') }}</button>
                        @endif
                    </section>
                    <section class="fan-garden-card" aria-labelledby="garden-top-voted-title">
                        <h2 id="garden-top-voted-title">{{ __('fan_garden.top_voted') }}</h2>
                        @if ($topVoted)
                            <p class="fan-garden-note">{{ __('fan_garden.affection') }}</p>
                            <ol class="fan-garden-vote-list" role="list">
                                @foreach ($topVoted as $idol)
                                    <li>
                                        <a class="fan-garden-vote-avatar" href="{{ $idol['url'] }}" tabindex="-1" aria-hidden="true">
                                            <img src="{{ $idol['image'] }}" width="40" height="40" alt="" loading="lazy">
                                        </a>
                                        <div class="fan-garden-vote-content">
                                            <div class="fan-garden-vote-heading">
                                                <a href="{{ $idol['url'] }}">{{ $idol['name'] }}</a>
                                            </div>
                                            @php($affection = min(100, max(0, $idol['hearts'])))
                                            <div class="fan-garden-vote-progress">
                                                <div class="fan-garden-vote-meter" role="meter" aria-valuemin="0"
                                                    aria-valuemax="100" aria-valuenow="{{ $affection }}" aria-valuetext="{{ $affection }}°"
                                                    aria-label="{{ $idol['name'] }} · {{ __('fan_garden.affection') }}">
                                                    <span style="width: {{ $affection }}%"></span>
                                                </div>
                                                <span class="fan-garden-vote-degree" aria-hidden="true">{{ $affection }}°</span>
                                            </div>
                                        </div>
                                        <button class="fan-garden-seed" type="button" data-garden-seed="{{ $idol['url'] }}"
                                            data-garden-ripe="{{ $affection === 100 ? 'true' : 'false' }}"
                                            aria-label="{{ __('fan_garden.plant_seed', ['name' => $idol['name']]) }}" disabled>
                                            <img src="{{ asset('images/fan-garden/seeds.png') }}" width="22" height="22" alt="">
                                        </button>
                                    </li>
                                @endforeach
                            </ol>
                        @else
                            <p class="fan-garden-note">{{ $member ? __('fan_garden.no_votes') : __('fan_garden.sign_in_note') }}</p>
                        @endif
                    </section>
                    <div class="fan-garden-toolbar">
                        <button type="button" class="fan-garden-button" disabled>{{ __('fan_garden.random_garden') }}</button>
                        <a class="fan-garden-button fan-garden-button--pink" href="#garden-shop">{{ __('fan_garden.garden_shop') }}</a>
                    </div>
                </aside>
                <section class="fan-garden-card" aria-labelledby="garden-visitors-title">
                    <h2 id="garden-visitors-title">{{ __('fan_garden.recent_visitors') }}</h2>
                    <p class="fan-garden-placeholder">{{ __('fan_garden.under_development') }}</p>
                </section>
            </div>
        </div>
    </div>
@endsection
