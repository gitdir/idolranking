@extends('layouts.admin')
@section('title', $welcome ? '웰컴 아이템 관리' : '일반 상품 관리')
@section('content')
<section class="admin-garden-catalog" data-garden-products data-welcome="{{ $welcome ? '1' : '0' }}" data-welcome-item-idx="{{ $welcomeItemIdx }}" data-endpoint="{{ $welcome ? route('admin.welcome-items.index') : route('admin.products.index') }}" data-products="{{ json_encode($products, JSON_THROW_ON_ERROR) }}">
    <header class="admin-page-heading"><h1>{{ $welcome ? '웰컴 아이템 관리' : '일반 상품 관리' }}</h1><button class="admin-primary-button" type="button" data-register-product>상품 등록</button></header>
    @include('admin.partials.garden-catalog-nav')
    @if ($welcome)
        <form method="POST" action="{{ route('admin.welcome-items.selection') }}" class="admin-garden-catalog-card admin-welcome-settings">
            @csrf @method('PUT')
            <div class="admin-welcome-settings-heading"><h2>자동 지급 설정</h2><p>새 정원이 만들어질 때 선택한 장식을 한 번 지급합니다.</p></div>
            <label class="admin-welcome-product-select">지급 상품 <select name="item_idx" required><option value="0">선택 안 함</option>
                @foreach ($products as $product)
                    <option value="{{ $product['idx'] }}" @selected($welcomeItemIdx === $product['idx'])>{{ $product['name'] }}</option>
                @endforeach
            </select></label>
            <label class="admin-welcome-enable"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked($welcomeEnabled)> 신규 정원 자동 지급</label>
            <button class="admin-primary-button" type="submit">설정 저장</button>
            @error('item_idx') <p role="alert">{{ $message }}</p> @enderror
        </form>
        <p class="admin-welcome-note">웰컴 아이템은 무료·영구 장식이며 공개 상점에 표시되지 않습니다. 상품 이미지 등록과 사용 설정을 마친 뒤 지급 상품을 선택해 주세요.</p>
    @endif
    <div class="admin-garden-catalog-card admin-table-scroll" tabindex="0" role="region" aria-label="{{ $welcome ? '웰컴 아이템 목록' : '일반 상품 목록' }}"><table class="admin-garden-catalog-table admin-garden-product-table @if ($welcome) admin-welcome-table @endif">
        <thead><tr><th scope="col">상품명</th><th scope="col">카테고리</th><th scope="col">이미지</th><th scope="col">표시 크기</th>@unless ($welcome)<th scope="col">가격</th><th scope="col">사용기간</th><th scope="col">판매 여부</th>@endunless<th scope="col">사용 여부</th><th scope="col">관리</th></tr></thead>
        <tbody data-product-rows></tbody>
    </table></div>
    <dialog class="admin-dialog admin-flower-dialog admin-garden-product-dialog" aria-labelledby="garden-product-title"><form>
        @csrf
        <h2 id="garden-product-title">상품 등록</h2>
        <fieldset>
            <legend>기본 정보</legend>
            <div class="admin-garden-product-fields admin-garden-product-identity">
                <label>상품명 <input name="product_name" maxlength="200" required></label>
                <label>카테고리
                    <select name="category_code" required>
                        <option value="" disabled selected>카테고리 선택</option>
                        @foreach ($categories as $code)
                            <option value="{{ $code }}">{{ __('fan_garden.category_'.$code, [], 'ko') }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="admin-garden-product-fields admin-garden-product-details" @if ($welcome) hidden @endif>
                <label>배치 유형 <select name="item_type"><option value="placeable">일반 배치</option><option value="background">배경</option></select></label>
                <label>하트 가격 <input name="heart_price" type="number" min="0" max="1000000000000" step="1" value="0" required></label>
                <label>사용기간 <select name="duration_mode"><option value="permanent">영구</option><option value="days">일수 지정</option></select></label>
                <label>사용 일수 <input name="duration_days" type="number" min="1" max="65535" step="1" value="30" disabled></label>
            </div>
            @unless ($welcome)<p>사용기간은 구매 시점부터 시작합니다.</p>@endunless
            @if ($welcome)<p>웰컴 아이템은 모든 회원에게 무료·영구 장식으로 지급됩니다.</p>@endif
        </fieldset>
        <fieldset>
            <legend>상품 옵션</legend>
            <div class="admin-garden-product-stock" @if ($welcome) hidden @endif>
                <label>판매 수량 제한
                    <input name="sales_limit" type="number" min="0" max="4294967295" step="1" value="0" required aria-describedby="garden-product-limit-help">
                    <small id="garden-product-limit-help">0 입력 시 무제한 판매</small>
                </label>
                <div>누적 판매 <output data-product-sold>0</output></div>
                <div>남은 수량 <output data-product-remaining>무제한</output></div>
            </div>
            <div class="admin-garden-product-options">
                <label><input class="admin-feature-switch" type="checkbox" role="switch" name="is_flippable" value="1" checked> 좌우 반전 허용</label>
                <label><input class="admin-feature-switch" type="checkbox" role="switch" name="is_rotatable" value="1"> 90도 회전 허용</label>
                <label><input class="admin-feature-switch" type="checkbox" role="switch" name="is_removable" value="1" checked> 정원에서 제거 허용</label>
                <label><input class="admin-feature-switch" type="checkbox" role="switch" name="is_deletable" value="1" checked> 영구 삭제 허용</label>
                <label @if ($welcome) hidden @endif><input class="admin-feature-switch" type="checkbox" role="switch" name="is_on_sale" value="1"> 판매 여부</label>
                <label><input class="admin-feature-switch" type="checkbox" role="switch" name="is_active" value="1"> 사용 여부</label>
                <label @if ($welcome) hidden @endif><input class="admin-feature-switch" type="checkbox" role="switch" name="is_admin_only" value="1"> 관리자 전용</label>
            </div>
        </fieldset>
        <fieldset>
            <legend>상품 이미지</legend>
            <div class="admin-garden-product-image-fields">
                <div class="admin-flower-preview"><img alt="상품 이미지 미리보기" hidden><span>이미지 미등록</span></div>
                <div class="admin-flower-image-actions"><label class="admin-image-upload" for="garden-product-image">이미지 선택</label><input id="garden-product-image" type="file" accept="image/png,image/gif,image/webp,.png,.gif,.webp"></div>
                <label>표시 너비(px) <input data-product-width type="number" min="1" max="900" step="1" value="68" required></label>
                <label for="garden-product-height">자동 높이 <output id="garden-product-height" data-product-height>이미지 선택 후 계산</output></label>
            </div>
            <p data-background-note hidden>배경은 정원 전체에 표시하며 일반 상품의 표시 크기, 반전, 회전을 사용하지 않습니다.</p>
            <p>이미지와 표시 크기는 저장 버튼을 눌러 반영합니다. PNG·GIF는 저장 시 무손실 WebP로 변환합니다.</p>
        </fieldset>
        <p class="admin-flower-error" role="alert" hidden></p>
        <div class="admin-dialog-actions"><button class="admin-action-button" type="button" data-close-admin-dialog>닫기</button><button class="admin-primary-button" type="submit">저장</button></div>
    </form></dialog>
</section>
@endsection
