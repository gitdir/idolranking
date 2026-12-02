@extends('layouts.admin')
@section('title', '일반 상품 관리')
@section('content')
<section data-garden-products data-endpoint="{{ route('admin.products.index') }}" data-products="{{ json_encode($products, JSON_THROW_ON_ERROR) }}">
    <header class="admin-page-heading"><h1>일반 상품 관리</h1><button class="admin-primary-button" type="button" data-register-product>상품 등록</button></header>
    <div class="admin-request-table-card admin-table-scroll"><table class="admin-management-table admin-flower-table admin-garden-product-table">
        <thead><tr><th>상품명</th><th>카테고리</th><th>이미지</th><th>표시 크기</th><th>가격</th><th>사용기간</th><th>판매 여부</th><th>사용 여부</th><th>관리</th></tr></thead>
        <tbody data-product-rows></tbody>
    </table></div>
    <datalist id="garden-product-categories">@foreach ($categories as $category)<option value="{{ $category->category_code }}"></option>@endforeach</datalist>
    <dialog class="admin-dialog admin-flower-dialog admin-garden-product-dialog" aria-labelledby="garden-product-title"><form>
        @csrf
        <h2 id="garden-product-title">상품 등록</h2>
        <div class="admin-review-grid admin-garden-product-fields">
            <label>상품명 <input name="product_name" maxlength="200" required></label>
            <label>카테고리 코드 <input name="category_code" list="garden-product-categories" maxlength="24" pattern="[a-z][a-z0-9_-]*" required placeholder="예: pots"></label>
            <label>배치 유형 <select name="item_type"><option value="placeable">일반 배치</option><option value="background">배경</option></select></label>
            <label>하트 가격 <input name="heart_price" type="number" min="0" max="1000000000000" step="1" value="0" required></label>
            <label>사용기간 <select name="duration_mode"><option value="permanent">영구</option><option value="days">일수 지정</option></select></label>
            <label data-duration-days>사용 일수 <input name="duration_days" type="number" min="1" max="65535" step="1" value="30"></label>
            <label>좌우 반전 허용 <select name="is_flippable"><option value="1">허용</option><option value="0">허용 안 함</option></select></label>
            <label>90도 회전 허용 <select name="is_rotatable"><option value="0">허용 안 함</option><option value="1">허용</option></select></label>
            <label>정원에서 제거 허용 <select name="is_removable"><option value="1">허용</option><option value="0">허용 안 함</option></select></label>
            <label>영구 삭제 허용 <select name="is_deletable"><option value="1">허용</option><option value="0">허용 안 함</option></select></label>
            <label>판매 여부 <select name="is_on_sale"><option value="0">판매 안 함</option><option value="1">판매</option></select></label>
            <label>사용 여부 <select name="is_active"><option value="0">미사용</option><option value="1">사용</option></select></label>
        </div>
        <div class="admin-seed-image-fields admin-garden-product-image-fields">
            <div class="admin-flower-preview"><img alt="상품 이미지 미리보기" hidden><span>이미지 미등록</span></div>
            <div class="admin-flower-image-actions"><label class="admin-image-upload" for="garden-product-image">이미지 선택</label><input id="garden-product-image" type="file" accept="image/png,image/gif,image/webp,.png,.gif,.webp"></div>
            <label>표시 너비(px) <input data-product-width type="number" min="1" max="900" step="1" value="68" required></label>
            <span>자동 높이 <output data-product-height>이미지 선택 후 계산</output></span>
        </div>
        <p data-background-note hidden>배경은 정원 전체에 표시하며 일반 상품의 표시 크기, 반전, 회전을 사용하지 않습니다.</p>
        <p>PNG와 GIF는 무손실 WebP로 저장합니다. 이미지와 표시 크기는 업로드 후 즉시 저장됩니다. 사용기간은 소유자가 처음 배치하거나 배경으로 적용할 때 시작합니다.</p>
        <p class="admin-flower-error" role="alert" hidden></p>
        <div class="admin-dialog-actions"><button class="admin-action-button" type="button" data-close-admin-dialog>닫기</button><button class="admin-primary-button" type="submit">저장</button></div>
    </form></dialog>
</section>
@endsection
