@extends('layouts.admin')

@section('title', '씨앗 상품 관리')

@section('content')
<section class="admin-garden-catalog" data-seed-products data-endpoint="{{ route('admin.seed-products.index') }}" data-products="{{ json_encode($products, JSON_THROW_ON_ERROR) }}">
    <header class="admin-page-heading">
        <h1>씨앗 상품 관리</h1>
        <button class="admin-primary-button" type="button" data-register-seed>씨앗 등록</button>
    </header>
    @include('admin.partials.garden-catalog-nav')
    <div class="admin-garden-catalog-card admin-table-scroll" tabindex="0" role="region" aria-label="씨앗 상품 목록">
        <table class="admin-garden-catalog-table admin-seed-table">
            <thead><tr><th scope="col">이름</th><th scope="col">이미지</th><th scope="col">가중치</th><th scope="col">확률</th><th scope="col">사용 여부</th><th scope="col">관리</th></tr></thead>
            <tbody data-seed-rows></tbody>
        </table>
    </div>
    <dialog class="admin-dialog admin-flower-dialog admin-seed-dialog" aria-labelledby="seed-product-title">
        <form data-seed-form>
            @csrf
            <h2 id="seed-product-title">씨앗 등록</h2>
            <fieldset class="admin-garden-catalog-panel">
                <legend>기본 정보</legend>
                <div class="admin-review-grid admin-flower-details">
                    <label>이름 (한국어) <input name="product_name" maxlength="200" required></label>
                    <label>가중치 <input name="appearance_weight" type="number" min="0" max="4294967295" step="1" value="100" required></label>
                    <label>사용 여부 <select name="is_active"><option value="0">미사용</option><option value="1">사용</option></select></label>
                </div>
                <label class="admin-garden-admin-only"><input type="checkbox" name="is_admin_only" value="1"> 관리자 전용</label>
            </fieldset>
            @include('admin.partials.product-translations')
            <fieldset class="admin-garden-catalog-panel">
                <legend>상품 이미지</legend>
                <div class="admin-seed-image-fields">
                    <div class="admin-flower-preview"><a data-garden-original-image target="_blank" rel="noopener noreferrer" style="display: contents" hidden><img alt="씨앗 이미지 미리보기" hidden></a><span>이미지 미등록</span></div>
                    <div class="admin-flower-image-actions">
                        <label class="admin-image-upload" for="seed-product-image">이미지 선택</label>
                        <input id="seed-product-image" type="file" accept="image/png,image/gif,image/webp,.png,.gif,.webp">
                    </div>
                    <label>표시 너비(px) <input data-seed-width type="number" min="1" max="900" step="1" value="22" required></label>
                    <label>자동 높이 <output data-seed-height>22 px</output></label>
                </div>
                <p class="admin-garden-catalog-note">PNG·GIF는 무손실 WebP로 변환합니다. 이미지와 표시 크기는 즉시 저장됩니다.</p>
            </fieldset>
            <p class="admin-flower-error" role="alert" hidden></p>
            <div class="admin-dialog-actions">
                <button class="admin-action-button" type="button" data-close-admin-dialog>닫기</button>
                <button class="admin-primary-button" type="submit">저장</button>
            </div>
        </form>
    </dialog>
    <dialog class="admin-dialog admin-flower-dialog admin-seed-weights-dialog" aria-labelledby="seed-weights-title">
        <form data-weights-form>
            @csrf
            <h2 id="seed-weights-title">꽃 가중치 설정</h2>
            <p>배수 1은 기본값이며 별도 저장하지 않습니다. 0은 해당 꽃을 제외합니다.</p>
            <div class="admin-garden-catalog-card admin-table-scroll" tabindex="0" role="region" aria-label="꽃 가중치 목록"><table class="admin-garden-catalog-table admin-garden-weights-table">
                <thead><tr><th scope="col">꽃 이름</th><th scope="col">미리보기</th><th scope="col">기본 가중치</th><th scope="col">배수</th><th scope="col">유효 가중치</th><th scope="col">실제 선택 확률</th></tr></thead>
                <tbody data-weight-rows></tbody>
            </table></div>
            <p class="admin-flower-error" role="alert" hidden></p>
            <div class="admin-dialog-actions">
                <button class="admin-action-button" type="button" data-close-admin-dialog>닫기</button>
                <button class="admin-primary-button" type="submit">저장</button>
            </div>
        </form>
    </dialog>
</section>
@include('admin.partials.fan-garden-original-image-links', ['selector' => '[data-seed-products]'])
@endsection
