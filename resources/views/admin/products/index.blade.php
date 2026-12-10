@extends('layouts.admin')
@section('title', $welcome ? '웰컴 아이템 관리' : '일반 상품 관리')
@section('content')
<section class="admin-garden-catalog" data-garden-products data-welcome="{{ $welcome ? '1' : '0' }}" data-endpoint="{{ $welcome ? route('admin.welcome-items.index') : route('admin.products.index') }}" data-products="{{ json_encode($products, JSON_THROW_ON_ERROR) }}">
    <header class="admin-page-heading"><h1>{{ $welcome ? '웰컴 아이템 관리' : '일반 상품 관리' }}</h1><button class="admin-primary-button" type="button" data-register-product>상품 등록</button></header>
    @include('admin.partials.garden-catalog-nav')
    @if ($welcome)
        <p class="admin-welcome-note">사용 중인 신규 지급 상품은 새 정원에 한 번씩 지급됩니다. 배치가 꺼진 상품은 인벤토리에 보관됩니다.</p>
        <p role="status" data-welcome-status></p>
    @endif
    <div class="admin-garden-catalog-card admin-table-scroll" tabindex="0" role="region" aria-label="{{ $welcome ? '웰컴 아이템 목록' : '일반 상품 목록' }}"><table class="admin-garden-catalog-table admin-garden-product-table @if ($welcome) admin-welcome-table @endif">
        <thead><tr><th scope="col">상품명</th><th scope="col">카테고리</th><th scope="col">이미지</th><th scope="col">표시 크기</th>@unless ($welcome)<th scope="col">가격</th><th scope="col">사용기간</th><th scope="col">판매 여부</th>@endunless<th scope="col">사용 여부</th>@if ($welcome)<th scope="col">신규 지급</th><th scope="col">배치</th>@else<th scope="col">보유 회원</th><th scope="col">사용 회원</th>@endif<th scope="col">관리</th></tr></thead>
        <tbody data-product-rows></tbody>
    </table></div>
    <dialog class="admin-dialog admin-flower-dialog admin-garden-product-dialog" aria-labelledby="garden-product-title"><form>
        @csrf
        <h2 id="garden-product-title">상품 등록</h2>
        <fieldset>
            <legend>기본 정보</legend>
            <div class="admin-garden-product-fields admin-garden-product-identity">
                <label>상품명 (한국어) <input name="product_name" maxlength="200" required></label>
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
        </fieldset>
        @include('admin.partials.product-translations')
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
                <div class="admin-flower-preview"><a data-garden-original-image target="_blank" rel="noopener noreferrer" style="display: contents" hidden><img alt="상품 이미지 미리보기" hidden></a><span>이미지 미등록</span></div>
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
@include('admin.partials.fan-garden-original-image-links', ['selector' => '[data-garden-products]'])
@endsection
