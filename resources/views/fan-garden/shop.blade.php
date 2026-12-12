<section id="garden-shop" class="fan-garden-card fan-garden-shop" aria-labelledby="garden-shop-title"
    data-own-garden="{{ $isOwner ? 'true' : 'false' }}" data-stock-url="{{ route('fan-garden.shop.stock') }}"
    data-purchase-label="{{ __('fan_garden.purchase') }}" data-sold-out-label="{{ __('fan_garden.shop_sold_out') }}">
    <div class="fan-garden-shop-header">
        <h2 id="garden-shop-title">{{ __('fan_garden.garden_shop') }}</h2>
        @if ($shopItems->isNotEmpty())
            <select data-shop-sort aria-label="{{ __('fan_garden.shop_sort') }}">
                <option value="price_asc">{{ __('fan_garden.shop_sort_price_asc') }}</option>
                <option value="price_desc">{{ __('fan_garden.shop_sort_price_desc') }}</option>
                <option value="release" selected>{{ __('fan_garden.shop_sort_release') }}</option>
            </select>
        @endif
    </div>
    <div class="fan-garden-inventory-filters" data-shop-filters role="group" aria-label="{{ __('fan_garden.shop_categories') }}">
            <button type="button" class="is-active" aria-pressed="true" data-shop-filter="">{{ __('fan_garden.category_all') }}</button>
            @foreach ($shopCategories as $code => $label)
                <button type="button" aria-pressed="false" data-shop-filter="{{ $code }}"
                    @if (!$shopItems->contains(fn ($item) => $item['category'] === $code && $item['remaining_quantity'] !== 0)) hidden @endif>{{ $label }}</button>
            @endforeach
    </div>
    <p class="fan-garden-note" data-shop-empty @if ($shopItems->isNotEmpty()) hidden @endif>{{ __('fan_garden.shop_empty') }}</p>
    @if ($shopItems->isNotEmpty())
        <div class="fan-garden-shop-items" data-shop-grid tabindex="0" role="region" aria-labelledby="garden-shop-title">
            @foreach ($shopItems as $item)
                @php($soldOut = $item['remaining_quantity'] === 0)
                <article class="fan-garden-shop-item" data-shop-category="{{ $item['category'] }}" data-shop-item="{{ $item['id'] }}"
                    data-shop-available="{{ $soldOut ? 'false' : 'true' }}"
                    data-shop-price="{{ $item['price'] }}" data-shop-release="{{ $item['released_at'] }}">
                    @if ($item['is_new'])
                        <span class="fan-garden-shop-new" translate="no">NEW</span>
                    @endif
                    <div class="fan-garden-inventory-preview">
                        <img src="{{ $item['image'] }}" alt="" loading="lazy">
                    </div>
                    <strong data-shop-name title="{{ $item['name'] }}">{{ $item['name'] }}</strong>
                    <div class="fan-garden-shop-details">
                        <span data-shop-duration>{{ $item['duration_days'] === null
                            ? __('fan_garden.inventory_permanent')
                            : __('fan_garden.inventory_duration').' · '.$item['duration_days'].' '.__('fan_garden.inventory_days') }}</span>
                        <span data-shop-stock @if ($item['sales_limit'] === 0) hidden @endif>
                            <span class="sr-only">{{ __('fan_garden.shop_stock') }} </span>
                            <span data-shop-stock-count>{{ $item['sales_limit'] > 0 ? number_format($item['remaining_quantity']).' / '.number_format($item['sales_limit']) : '' }}</span>
                        </span>
                    </div>
                    <span class="ranking-voter-heart-count">
                        <svg class="heart-icon--default" aria-hidden="true"><use href="#icon-heart"/></svg>
                        <span class="sr-only">{{ __('ui.balance_hearts') }}</span>
                        <span data-shop-price>{{ number_format($item['price']) }}</span>
                    </span>
                    <button type="button" data-shop-action @disabled($soldOut)
                        @if ($shopBalance === null)
                            data-sign-in-open data-sign-in-return-url="{{ request()->fullUrl() }}" aria-controls="sign-in-modal"
                        @else
                            data-shop-buy="{{ $item['id'] }}" data-price="{{ $item['price'] }}" data-duration="{{ $item['duration_days'] }}"
                            aria-controls="garden-purchase-dialog"
                        @endif
                        aria-haspopup="dialog">{{ $soldOut ? __('fan_garden.shop_sold_out') : __('fan_garden.purchase') }}</button>
                </article>
            @endforeach
        </div>
        <nav class="fan-garden-shop-pagination" data-shop-pagination data-previous-label="{{ __('fan_garden.shop_previous_page') }}" data-next-label="{{ __('fan_garden.shop_next_page') }}" aria-label="{{ __('fan_garden.garden_shop') }}" hidden></nav>
    @endif

    @if ($shopBalance !== null && $shopItems->isNotEmpty())
        <x-confirmation-dialog id="garden-purchase-dialog" title-id="garden-purchase-title">
            <h2 id="garden-purchase-title">{{ __('fan_garden.shop_confirm') }}</h2>
            <div class="fan-garden-purchase-product">
                <img data-shop-confirm-image alt="" width="64" height="64">
                <div>
                    <strong data-shop-confirm-name></strong>
                    <span data-shop-confirm-duration></span>
                </div>
            </div>
            <dl class="fan-garden-purchase-summary">
                <div>
                    <dt>{{ __('fan_garden.shop_price') }}</dt>
                    <dd class="ranking-voter-heart-count">
                        <svg class="heart-icon--default" aria-hidden="true"><use href="#icon-heart"/></svg>
                        <span class="sr-only">{{ __('ui.balance_hearts') }}</span><span data-shop-confirm-price></span>
                    </dd>
                </div>
                <div>
                    <dt>{{ __('ui.my_hearts') }}</dt>
                    <dd class="ranking-voter-heart-count">
                        <svg class="heart-icon--default" aria-hidden="true"><use href="#icon-heart"/></svg>
                        <span data-member-heart-balance>{{ number_format($shopBalance) }}</span>
                    </dd>
                </div>
            </dl>
            <p class="fan-garden-edit-error" role="alert" data-shop-error hidden></p>
            <form class="drawer-logout-actions" method="post" action="{{ route('fan-garden.purchase') }}"
                data-success="{{ __('fan_garden.shop_success') }}" data-error="{{ __('fan_garden.shop_error') }}"
                data-shortage="{{ __('fan_garden.shop_shortage') }}">
                @csrf
                <button type="button" data-shop-cancel>{{ __('ui.cancel') }}</button>
                <button type="submit">{{ __('fan_garden.purchase') }}</button>
            </form>
        </x-confirmation-dialog>
    @endif
</section>
