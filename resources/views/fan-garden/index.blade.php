@extends('layouts.app')
@section('title', $seo['title'])

@section('content')
    @php($initialZoom = 200)
    <script type="application/json" id="garden-flower-information">@json($flowerInformation)</script>
    <aside id="garden-flower-info" class="fan-garden-flower-info" aria-label="{{ __('fan_garden.flower_information') }}" hidden>
        <div class="fan-garden-flower-heading">
            <strong data-flower-nickname></strong>
            @if ($gardenNicknameUrl)
                <button type="button" data-flower-rename aria-label="{{ __('fan_garden.nickname_edit') }}" title="{{ __('fan_garden.nickname_edit') }}">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m5 16-1 4 4-1L20 7l-3-3L5 16Zm10-10 3 3"/></svg>
                </button>
            @endif
            <span data-flower-duration></span>
        </div>
        <div class="fan-garden-flower-idol">
            <span data-flower-idol></span><span data-flower-group></span>
        </div>
        <div class="fan-garden-flower-growth">
            <strong data-flower-stage></strong>
            <span class="fan-garden-flower-affection">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="M20.8 8.7c0 4.4-5.3 8-8.8 10.2-3.5-2.2-8.8-5.8-8.8-10.2a4.5 4.5 0 0 1 8-2.8l.8 1 .8-1a4.5 4.5 0 0 1 8 2.8Z"/>
                </svg>
                <span data-flower-affection></span>
            </span>
        </div>
        <div data-flower-next>
            <progress max="100" value="0" aria-label="{{ __('fan_garden.growth_progress') }}"></progress>
            <div class="fan-garden-flower-growth"><span data-flower-current></span><span data-flower-threshold></span></div>
        </div>
    </aside>
    @if ($gardenNicknameUrl)
        @include('fan-garden.text-edit-dialog', [
            'id' => 'garden-flower-nickname', 'label' => __('fan_garden.nickname_edit'), 'field' => 'nickname',
            'url' => $gardenNicknameUrl, 'error' => __('fan_garden.nickname_error'), 'limit' => 20,
        ])
    @endif
    <div class="fan-garden-page" @if ($canManageGarden) data-fan-garden-member="{{ $member->member_code }}" @endif>
        @if ($canManageGarden)
            <script type="application/json" data-garden-state>@json($gardenState)</script>
            <dialog id="garden-inventory-dialog" class="fan-garden-inventory-dialog" data-garden-inventory-dialog data-can-place="{{ $canEdit ? 'true' : 'false' }}"
                data-placed-limit="{{ \App\Support\FanGardenCapacity::placed() }}" data-placement-full="{{ __('fan_garden.placement_full', ['limit' => \App\Support\FanGardenCapacity::placed()]) }}" aria-labelledby="garden-inventory-title">
                <div class="fan-garden-inventory-header">
                    <h2 id="garden-inventory-title">{{ __('fan_garden.inventory') }} <small class="fan-garden-inventory-capacity" data-garden-inventory-capacity data-limit="{{ \App\Support\FanGardenCapacity::inventory() }}" data-full="{{ $gardenState['inventory_count'] >= \App\Support\FanGardenCapacity::inventory() ? 'true' : 'false' }}">({{ $gardenState['inventory_count'] }}/{{ \App\Support\FanGardenCapacity::inventory() }})</small></h2>
                    <button type="button" data-garden-inventory-close aria-label="{{ __('fan_garden.inventory_close') }}">×</button>
                </div>
                <div class="fan-garden-inventory-filters" data-garden-inventory-filters role="group" aria-label="{{ __('fan_garden.inventory_categories') }}"></div>
                <div class="fan-garden-inventory-grid" data-garden-inventory-grid></div>
                <p class="fan-garden-inventory-empty" data-garden-inventory-empty hidden>{{ __('fan_garden.inventory_empty') }}</p>
                <script type="application/json" data-garden-inventory-labels>@json($inventoryLabels)</script>
                <script type="application/json" data-garden-inventory-categories>@json($inventoryCategories)</script>
            </dialog>
        @endif
        @if ($canEdit)
            <x-confirmation-dialog id="garden-save-alert" title-id="garden-save-alert-title" description-id="garden-save-alert-message">
                <h2 id="garden-save-alert-title">{{ __('fan_garden.alert_title') }}</h2>
                <p id="garden-save-alert-message" data-garden-save-alert-message role="alert"></p>
                <form method="dialog" class="drawer-logout-actions">
                    <button type="submit" value="ok">{{ __('ui.close') }}</button>
                </form>
            </x-confirmation-dialog>
            <x-confirmation-dialog id="garden-flower-delete-confirmation" title-id="garden-flower-delete-title" description-id="garden-flower-delete-description">
                <h2 id="garden-flower-delete-title">{{ __('fan_garden.flower_delete_title') }}</h2>
                <div id="garden-flower-delete-description">
                    <p>{{ __('fan_garden.flower_delete_message') }}</p>
                    <p class="fan-garden-flower-delete-warning">{{ __('fan_garden.flower_delete_warning') }}</p>
                    <p>{{ __('fan_garden.flower_delete_note') }}</p>
                </div>
                <form method="dialog" class="drawer-logout-actions">
                    <button type="button" data-garden-flower-delete-cancel autofocus>{{ __('fan_garden.edit_cancel') }}</button>
                    <button type="submit" value="delete">{{ __('fan_garden.flower_delete_action') }}</button>
                </form>
            </x-confirmation-dialog>
        @endif
        <h1 class="sr-only">{{ __('fan_garden.page_title') }}</h1>
        <div class="fan-garden-layout">
            <div class="fan-garden-left">
                <div class="fan-garden-stage">
                    <section class="fan-garden-canvas" data-garden-viewport data-garden-initial-zoom="{{ $initialZoom }}" aria-label="{{ __('fan_garden.page_title') }}">
                        <div class="fan-garden-scene" data-garden-scene
                            data-min-x="{{ \App\Support\FanGarden::MIN_X }}" data-max-x="{{ \App\Support\FanGarden::MAX_X }}"
                            data-min-y="{{ \App\Support\FanGarden::MIN_Y }}" data-max-y="{{ \App\Support\FanGarden::MAX_Y }}">
                            <div class="fan-garden-background" aria-hidden="true"
                                data-default-background="{{ asset('images/fan-garden/garden_grass_tile.webp') }}"
                                style="background-image: url('{{ $gardenState['background'] ?? asset('images/fan-garden/garden_grass_tile.webp') }}')"></div>
                            <div class="fan-garden-plots" aria-live="polite">
                                @foreach ($gardenState['items'] as $item)
                                    @include('fan-garden.item', ['item' => $item])
                                @endforeach
                            </div>
                        </div>
                        @if ($member)
                            <x-social-share :url="$seo['url']" :title="$seo['title']" :icon-only="true"
                                :platforms="['x', 'facebook', 'whatsapp']" :native-label="__('fan_garden.share_native')"
                                class="fan-garden-edit-button fan-garden-share-button">
                                <div class="fan-garden-share-preview" data-garden-share-preview>
                                    <img data-garden-share-image alt="{{ __('fan_garden.page_title') }}" hidden>
                                    <p data-garden-share-message role="status" data-loading="{{ __('fan_garden.share_loading') }}"
                                        data-error="{{ __('fan_garden.share_image_error') }}"></p>
                                    <a class="social-share-native" data-garden-share-download download="idol-ranking-fan-garden.png" hidden>
                                        <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                            <path d="M15 12a1 1 0 0 1-1 1H2a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h1.172a3 3 0 0 0 2.12-.879l.83-.828A1 1 0 0 1 6.827 3h2.344a1 1 0 0 1 .707.293l.828.828A3 3 0 0 0 12.828 5H14a1 1 0 0 1 1 1zM2 4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-1.172a2 2 0 0 1-1.414-.586l-.828-.828A2 2 0 0 0 9.172 2H6.828a2 2 0 0 0-1.414.586l-.828.828A2 2 0 0 1 3.172 4z"/>
                                            <path d="M8 11a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5m0 1a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M3 6.5a.5.5 0 1 1-1 0 .5.5 0 0 1 1 0"/>
                                        </svg>
                                        {{ __('fan_garden.share_download') }}
                                    </a>
                                </div>
                            </x-social-share>
                        @endif
                        @if ($canEdit)
                            <div class="fan-garden-item-tools" data-garden-editor-controls data-garden-item-tools role="group" aria-label="{{ __('fan_garden.edit_item_tools') }}" hidden>
                                <button type="button" data-garden-item-action="flip" aria-label="{{ __('fan_garden.edit_flip') }}" title="{{ __('fan_garden.edit_flip') }}" aria-pressed="false">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18M4 16h5V8zm16 0h-5V8z"/></svg>
                                </button>
                                <button type="button" data-garden-item-action="rotate" aria-label="{{ __('fan_garden.edit_rotate') }}" title="{{ __('fan_garden.edit_rotate') }}" hidden>
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 4v6h-6m6 0a8 8 0 1 0 0 5"/></svg>
                                </button>
                                <button type="button" data-garden-item-action="front" aria-label="{{ __('fan_garden.edit_front') }}" title="{{ __('fan_garden.edit_front') }}">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14M12 20V8m-5 5 5-5 5 5"/></svg>
                                </button>
                                <button type="button" data-garden-item-action="back" aria-label="{{ __('fan_garden.edit_back') }}" title="{{ __('fan_garden.edit_back') }}">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 20h14M12 4v12m-5-5 5 5 5-5"/></svg>
                                </button>
                                <button type="button" data-garden-item-action="remove" aria-label="{{ __('fan_garden.edit_remove') }}" title="{{ __('fan_garden.edit_remove') }}">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/></svg>
                                </button>
                                <button type="button" data-garden-item-action="delete" aria-label="{{ __('fan_garden.delete') }}" title="{{ __('fan_garden.delete') }}">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 10v7m4-7v7"/></svg>
                                </button>
                            </div>
                        @endif
                    </section>
                    <div class="fan-garden-controller-row">
                            <div class="fan-garden-zoom" data-garden-controls role="group" aria-label="{{ __('fan_garden.zoom_controls') }}">
                                <span class="fan-garden-zoom-value" data-garden-zoom-value aria-hidden="true">{{ $initialZoom }}%</span>
                                <input class="fan-garden-zoom-slider" type="range" min="100" max="300" value="{{ $initialZoom }}" data-garden-zoom-slider
                                    aria-label="{{ __('fan_garden.zoom_controls') }}" aria-valuetext="{{ $initialZoom }}%">
                                <button type="button" data-garden-zoom="out" aria-label="{{ __('fan_garden.zoom_out') }}">−</button>
                                <button type="button" data-garden-zoom="in" aria-label="{{ __('fan_garden.zoom_in') }}">+</button>
                                <button type="button" data-garden-zoom="reset" aria-label="{{ __('fan_garden.zoom_reset') }}">
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5"/></svg>
                                </button>
                            </div>
                            @if ($canManageGarden)
                            <div class="fan-garden-primary-actions">
                                @if ($canEdit)
                                <button type="button" class="fan-garden-edit-button"
                                    aria-label="{{ __('fan_garden.edit_garden') }}" title="{{ __('fan_garden.edit_garden') }}"
                                    data-garden-edit>
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                        <path d="M10 3h4l.6 2.4 1.5.9 2.4-.7 2 3.5-1.8 1.7v2.4l1.8 1.7-2 3.5-2.4-.7-1.5.9L14 21h-4l-.6-2.4-1.5-.9-2.4.7-2-3.5 1.8-1.7v-2.4L3.5 9.1l2-3.5 2.4.7 1.5-.9L10 3z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </button>
                                @endif
                                <button type="button" class="fan-garden-edit-button"
                                    data-garden-inventory-open aria-haspopup="dialog" aria-controls="garden-inventory-dialog"
                                    aria-label="{{ __('fan_garden.inventory') }}" title="{{ __('fan_garden.inventory') }}">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                        <rect x="5" y="5" width="14" height="16" rx="3"/>
                                        <path d="M9 5V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v1M5 11h14m-10 0v2"/>
                                        <rect x="8" y="15" width="8" height="3" rx="1"/>
                                    </svg>
                                </button>
                            </div>
                            @endif
                            @if ($canEdit)
                            <div class="fan-garden-edit-actions" data-garden-editor-controls data-garden-edit-actions
                                data-save-url="{{ $gardenSaveUrl }}" data-csrf="{{ csrf_token() }}" data-conflict="{{ __('fan_garden.edit_conflict') }}"
                                data-invalid="{{ __('fan_garden.edit_invalid') }}" data-confirm-delete="{{ __('fan_garden.edit_confirm_delete') }}" hidden>
                                <button type="button" class="fan-garden-button" data-garden-save>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                                    {{ __('fan_garden.edit_save') }}
                                </button>
                                <button type="button" class="fan-garden-button" data-garden-cancel>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                                    {{ __('fan_garden.edit_cancel') }}
                                </button>
                            </div>
                            @endif
                    </div>
                </div>
                @include('fan-garden.guestbook')
                @include('fan-garden.shop')
            </div>

            <div class="fan-garden-right">
                <aside class="fan-garden-sidebar">
                    <section class="fan-garden-card" aria-labelledby="garden-info-title">
                        @if ($gardenTitle !== null)
                            <h2 id="garden-info-title" class="fan-garden-info-title">
                                <svg class="fan-garden-title-sprout" width="20" height="20" viewBox="0 0 24 24"
                                    stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <path d="M4.8 13.5 6.1 20a2 2 0 0 0 2 1.6h7.8a2 2 0 0 0 2-1.6l1.3-6.5Z" fill="#fff0d5" stroke="#a77a5f"/>
                                    <rect x="3.2" y="10.5" width="17.6" height="4.2" rx="1.7" fill="#fff8e8" stroke="#a77a5f"/>
                                    <path d="M12 10.5V7.8" fill="none" stroke="#51763b"/>
                                    <path d="M12 8.4C8.4 8.7 5.4 6.5 5.3 2.9c3.7-.1 6.3 2.1 6.7 5.5Zm0 0c.4-3.4 3-5.6 6.7-5.5-.1 3.6-3.1 5.8-6.7 5.5Z" fill="#a8c766" stroke="#51763b"/>
                                    <path d="M12 19.9 9.8 18a1.3 1.3 0 0 1 2.2-1.4 1.3 1.3 0 0 1 2.2 1.4Z" fill="#ec809a"/>
                                </svg>
                                <span data-garden-title aria-live="polite">{{ $gardenTitle }}</span>
                                @if ($canManageGarden)
                                    <button type="button" data-garden-title-edit aria-label="{{ __('fan_garden.garden_title_edit') }}"
                                        title="{{ __('fan_garden.garden_title_edit') }}" aria-haspopup="dialog" aria-controls="garden-title-dialog">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m5 16-1 4 4-1L20 7l-3-3L5 16Zm10-10 3 3"/></svg>
                                    </button>
                                @endif
                            </h2>
                        @else
                            <h2 id="garden-info-title">{{ __('fan_garden.my_garden_info') }}</h2>
                        @endif
                        @if ($member)
                            <div class="fan-garden-owner">
                                <x-member-avatar :member-code="$member->member_code" :nickname="$member->nickname"
                                    :image-url="\App\Support\ManagedImageStorage::publicUrl($member->profile_image_path)" />
                                <div class="fan-garden-owner-copy">
                                    <strong><x-member-link :member-code="$member->member_code">{{ $member->nickname }}</x-member-link></strong>
                                    @if ($member->country_code)
                                        <span class="fan-garden-country"><x-country-flag :code="$member->country_code" decorative />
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
                            <p class="fan-garden-note"><span data-garden-description>{{ $gardenDescription ?? __('fan_garden.garden_description_empty') }}</span>@if ($isOwner)<button type="button" class="fan-garden-description-edit" data-garden-description-edit aria-label="{{ __('fan_garden.garden_description_edit') }}" title="{{ __('fan_garden.garden_description_edit') }}" aria-haspopup="dialog" aria-controls="garden-description-dialog"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m5 16-1 4 4-1L20 7l-3-3L5 16Zm10-10 3 3"/></svg></button>@endif</p>
                        @else
                            <p class="fan-garden-note">{{ __('fan_garden.sign_in_note') }}</p>
                            <button type="button" class="fan-garden-button" data-sign-in-open
                                data-sign-in-return-url="{{ route('fan-garden.index') }}" aria-haspopup="dialog" aria-controls="sign-in-modal">{{ __('ui.sign_in') }}</button>
                        @endif
                    </section>
                    <section class="fan-garden-card" aria-labelledby="garden-top-voted-title">
                        <h2 id="garden-top-voted-title">{{ __('fan_garden.top_voted') }}</h2>
                        <p class="fan-garden-vote-description">{{ __('fan_garden.top_voted_description') }}</p>
                        @if ($canPlant)
                            <form id="garden-plant-seed" method="post" action="{{ route('fan-garden.plant', ['member_code' => $member->member_code]) }}" hidden>@csrf</form>
                            <x-confirmation-dialog id="garden-plant-confirmation" title-id="garden-plant-confirmation-title">
                                <p id="garden-plant-confirmation-title">{{ __('fan_garden.plant_confirmation') }}</p>
                                <form method="dialog" class="drawer-logout-actions">
                                    <button type="button" data-garden-plant-cancel autofocus>{{ __('fan_garden.plant_no') }}</button>
                                    <button type="submit" value="yes">{{ __('fan_garden.plant_yes') }}</button>
                                </form>
                            </x-confirmation-dialog>
                            @error('idol_idx')
                                <p class="fan-garden-note" role="alert">{{ $message }}</p>
                            @enderror
                            @if ($canTestPlanting && $plantTargets->isNotEmpty())
                                <form class="fan-garden-plant-form" data-garden-plant-form method="post" action="{{ route('fan-garden.plant', ['member_code' => $member->member_code]) }}">
                                    @csrf
                                    <select name="idol_idx" required aria-label="{{ __('fan_garden.plant_target') }}">
                                        <option value="">{{ __('fan_garden.plant_target') }}</option>
                                        @foreach ($plantTargets as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                    <button class="fan-garden-button" type="submit">{{ __('fan_garden.plant_a_flower') }}</button>
                                </form>
                            @endif
                        @endif
                        @if ($topVoted)
                            <ol class="fan-garden-vote-list" role="list">
                                @foreach ($topVoted as $idol)
                                    <li data-garden-affection="{{ $idol['idx'] }}">
                                        <a class="fan-garden-vote-avatar" href="{{ $idol['url'] }}" tabindex="-1" aria-hidden="true">
                                            <img src="{{ $idol['image'] }}" width="40" height="40" alt="" loading="lazy">
                                        </a>
                                        <div class="fan-garden-vote-content">
                                            @php($affection = $idol['affection'])
                                            <div class="fan-garden-vote-heading">
                                                <a href="{{ $idol['url'] }}">{{ $idol['name'] }}</a>
                                                <span class="fan-garden-vote-degree" aria-hidden="true">{{ $affection['label'] }}</span>
                                            </div>
                                            <div class="fan-garden-vote-meter" role="meter" aria-valuemin="0"
                                                aria-valuemax="100" aria-valuenow="{{ $affection['progress'] }}" aria-valuetext="{{ $affection['label'] }}"
                                                aria-label="{{ $idol['name'] }} · {{ __('fan_garden.affection') }}">
                                                <span style="width: {{ $affection['progress'] }}%"></span>
                                            </div>
                                        </div>
                                        @if ($idol['has_flower'])
                                            <span class="fan-garden-seed fan-garden-seed-preview" aria-hidden="true">
                                                <img src="{{ $idol['flower_preview'] ?? asset('images/fan-garden/seeds.webp') }}" width="22" height="22" alt="">
                                            </span>
                                        @else
                                            <button class="fan-garden-seed" data-garden-seed="{{ $idol['url'] }}"
                                                @if ($canPlant) type="submit" form="garden-plant-seed" name="idol_idx" value="{{ $idol['idx'] }}"
                                                    aria-haspopup="dialog" aria-controls="garden-plant-confirmation"
                                                @else type="button" @endif
                                                data-garden-ripe="{{ $affection['can_plant'] ? 'true' : 'false' }}"
                                                aria-label="{{ __('fan_garden.plant_seed', ['name' => $idol['name']]) }}"
                                                @disabled(!$canPlant || !$affection['can_plant'])>
                                                <img src="{{ asset('images/fan-garden/seeds.webp') }}" width="22" height="22" alt="">
                                            </button>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        @else
                            <p class="fan-garden-note">{{ $member ? __('fan_garden.no_votes') : __('fan_garden.sign_in_note') }}</p>
                        @endif
                    </section>
                    <div class="fan-garden-toolbar">
                        @unless ($member)
                            <p class="fan-garden-note" role="status">{{ __('fan_garden.random_empty') }}</p>
                        @endunless
                        @if ($myGardenUrl)
                            <a href="{{ $myGardenUrl }}" class="fan-garden-random-button fan-garden-my-button">{{ __('fan_garden.my_fan_garden') }}</a>
                        @endif
                        <a href="{{ route('fan-garden.random', $member ? ['from' => $member->member_code] : []) }}" class="fan-garden-random-button">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M3 7h3c4 0 6 10 10 10h5m-4-4 4 4-4 4M3 17h3c1.5 0 2.7-1.4 3.8-3.2M14 8.4C14.6 7.5 15.3 7 16 7h5m-4-4 4 4-4 4"/>
                            </svg>
                            {{ __('fan_garden.random_garden') }}
                        </a>
                    </div>
                </aside>
                @production
                    <x-idol-detail-horizontal-ad />
                @endproduction
                <section class="fan-garden-card" aria-labelledby="garden-visitors-title" data-garden-visitors data-empty="{{ __('fan_garden.recent_visitors_empty') }}">
                    <h2 id="garden-visitors-title">{{ __('fan_garden.recent_visitors') }}</h2>
                    @if ($recentVisitors->isEmpty())
                        <p class="fan-garden-note">{{ __('fan_garden.recent_visitors_empty') }}</p>
                    @else
                        @php([$before, $after] = explode(':nickname', __('fan_garden.recent_visitor_message'), 2))
                        <ul class="fan-garden-visitor-list">
                            @foreach ($recentVisitors as $visitor)
                                @php($visitedAt = \Illuminate\Support\Carbon::parse($visitor->last_visited_at, 'UTC'))
                                <li>
                                    <span>{{ $before }}<a href="{{ route('fan-garden.show', ['member_code' => $visitor->member_code]) }}"
                                        translate="no">{{ $visitor->nickname }}</a>{{ $after }}</span>
                                    <span class="fan-garden-visitor-meta">
                                        <time datetime="{{ $visitedAt->toIso8601String() }}">{{ $visitedAt->diffForHumans() }}</time>
                                        @if ($visitorViewerIdx !== null && ((int) $visitorViewerIdx === (int) $member->idx || (int) $visitorViewerIdx === (int) $visitor->visitor_member_idx))
                                            <button type="button" data-visitor-delete="{{ route('fan-garden.visitors.destroy', ['member_code' => $member->member_code, 'visit' => $visitor->idx]) }}"
                                                aria-label="{{ __('fan_garden.delete') }}" aria-haspopup="dialog" aria-controls="garden-visitor-delete">×</button>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($visitorViewerIdx !== null)
                            <x-confirmation-dialog id="garden-visitor-delete" title-id="garden-visitor-delete-title">
                                <p id="garden-visitor-delete-title">{{ __('fan_garden.recent_visitor_delete_confirm') }}</p>
                                <form class="drawer-logout-actions" data-error="{{ __('fan_garden.recent_visitor_delete_error') }}">
                                    @csrf
                                    <button type="button" data-visitor-delete-cancel autofocus>{{ __('ui.cancel') }}</button>
                                    <button type="submit">{{ __('fan_garden.delete') }}</button>
                                </form>
                            </x-confirmation-dialog>
                        @endif
                    @endif
                </section>
            </div>
        </div>
    </div>
    @if ($canManageGarden)
        @include('fan-garden.text-edit-dialog', [
            'id' => 'garden-title-dialog', 'label' => __('fan_garden.garden_title_edit'), 'field' => 'title',
            'url' => route('fan-garden.title', ['member_code' => $member->member_code]), 'error' => __('fan_garden.garden_title_error'),
            'limit' => $gardenTitleLimit, 'value' => $customGardenTitle,
        ])
    @endif
    @if ($isOwner)
        @include('fan-garden.text-edit-dialog', [
            'id' => 'garden-description-dialog', 'label' => __('fan_garden.garden_description_edit'), 'field' => 'description',
            'url' => route('fan-garden.description', ['member_code' => $member->member_code]), 'error' => __('fan_garden.garden_description_error'),
            'limit' => $gardenDescriptionLimit, 'value' => $gardenDescription, 'multiline' => true,
        ])
    @endif
@endsection
