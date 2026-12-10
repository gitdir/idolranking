@extends('layouts.admin')

@section('title', '꽃 상품 관리')

@section('content')
<section class="admin-garden-catalog" data-flower-products data-endpoint="{{ route('admin.flower-products.index') }}" data-products="{{ json_encode($products, JSON_THROW_ON_ERROR) }}">
    <header class="admin-page-heading">
        <h1>꽃 상품 관리</h1>
        <button class="admin-primary-button" type="button" data-register-flower>꽃 등록</button>
    </header>
    @include('admin.partials.garden-catalog-nav')
    <div class="admin-garden-catalog-card admin-table-scroll" tabindex="0" role="region" aria-label="꽃 상품 목록">
        <table class="admin-garden-catalog-table admin-garden-flower-table">
            <thead><tr>
                <th scope="col">상품명</th>
                @foreach ($stages as $stage)<th scope="col">{{ $stage }}단계 <small>{{ __('fan_garden.growth_stage_'.$stage, [], 'ko') }}</small></th>@endforeach
                <th scope="col">등장 가중치</th>
                <th scope="col">실제 등장 확률</th>
                <th scope="col">사용 여부</th>
                <th scope="col">관리</th>
            </tr></thead>
            <tbody data-flower-rows>
                @foreach ($products as $product)
                    <tr data-product="{{ $product['idx'] }}">
                        <td>{{ $product['name'] }}</td>
                        @foreach ($stages as $stage)
                            @php($image = $product['stages'][$stage] ?? null)
                            <td>
                                @if ($image)
                                    <a data-garden-original-image href="{{ $image['url'] }}" target="_blank" rel="noopener noreferrer" style="display: contents"><img src="{{ $image['url'] }}" alt="{{ $stage }}단계" loading="lazy" style="cursor: pointer"></a>
                                    <small>{{ $image['width'] }} × {{ $image['height'] }} px</small>
                                @else <small>미등록</small> @endif
                            </td>
                        @endforeach
                        <td>{{ $product['appearance_weight'] }}</td>
                        <td>{{ $product['probability'] }}%</td>
                        <td>{{ $product['is_active'] ? '사용' : '미사용' }}@if ($product['is_admin_only']) · 관리자 전용 @endif</td>
                        <td><button type="button" class="admin-action-button" data-edit-flower>수정</button> <button type="button" class="admin-action-button" data-copy-flower>복사</button></td>
                    </tr>
                @endforeach
                <tr data-flower-empty @if($products) hidden @endif><td class="admin-table-empty" colspan="{{ count($stages) + 5 }}">등록된 꽃 상품이 없습니다.</td></tr>
            </tbody>
        </table>
    </div>
    <template data-flower-row>
        <tr>
            <td></td>
            @foreach ($stages as $stage)
                <td><a data-garden-original-image target="_blank" rel="noopener noreferrer" style="display: contents" hidden><img alt="{{ $stage }}단계" loading="lazy" hidden></a><small></small></td>
            @endforeach
            <td></td><td></td><td></td>
            <td><button type="button" class="admin-action-button" data-edit-flower>수정</button> <button type="button" class="admin-action-button" data-copy-flower>복사</button></td>
        </tr>
    </template>
    <dialog class="admin-dialog admin-flower-dialog admin-garden-flower-dialog" aria-labelledby="flower-product-title">
        <form>
            @csrf
            <h2 id="flower-product-title">꽃 등록</h2>
            <fieldset class="admin-garden-catalog-panel">
                <legend>기본 정보</legend>
                <div class="admin-review-grid admin-flower-details">
                    <label>상품명 (한국어) <input name="product_name" type="text" maxlength="200" required placeholder="예: 하얀 라벤더"></label>
                    <label>등장 가중치 <input name="appearance_weight" type="number" min="0" max="4294967295" step="1" value="100" required></label>
                    <label>사용 여부 <select name="is_active"><option value="0">미사용</option><option value="1">사용</option></select></label>
                </div>
                <label class="admin-garden-admin-only"><input type="checkbox" name="is_admin_only" value="1"> 관리자 전용</label>
            </fieldset>
            @include('admin.partials.product-translations')
            <section class="admin-garden-catalog-panel" aria-labelledby="flower-images-heading">
                <h3 id="flower-images-heading">단계별 이미지</h3>
                <p class="admin-garden-catalog-note">1단계 이미지는 씨앗 상품에서 관리합니다. PNG·GIF는 무손실 WebP로 변환합니다. 첫 업로드 시 새 상품은 미사용으로 등록되며, 이미지와 표시 크기는 즉시 저장됩니다.</p>
                <div class="admin-flower-stages" style="--flower-image-stage-count: {{ count($stages) }}">
                    @foreach ($stages as $stage)
                        <fieldset data-stage="{{ $stage }}">
                            <legend>{{ $stage }}단계 · {{ __('fan_garden.growth_stage_'.$stage, [], 'ko') }}</legend>
                            <div class="admin-flower-preview"><a data-garden-original-image target="_blank" rel="noopener noreferrer" style="display: contents" hidden><img alt="{{ $stage }}단계 미리보기" hidden></a><span>미등록</span></div>
                            <div class="admin-flower-image-actions">
                                <label class="admin-image-upload" for="flower-stage-{{ $stage }}">파일 선택</label>
                                <input id="flower-stage-{{ $stage }}" type="file" accept="image/png,image/gif,image/webp,.png,.gif,.webp">
                                <button class="admin-action-button" type="button" data-delete-image disabled>삭제</button>
                            </div>
                            <label>표시 너비(px) <input data-width type="number" min="1" max="900" step="1" value="68"></label>
                            <div class="admin-garden-stage-height">자동 높이 <output>—</output></div>
                        </fieldset>
                    @endforeach
                </div>
            </section>
            <p class="admin-flower-error" role="alert" hidden></p>
            <div class="admin-dialog-actions">
                <button class="admin-action-button" type="button" data-close-admin-dialog>닫기</button>
                <button class="admin-primary-button" type="submit">저장</button>
            </div>
        </form>
    </dialog>
</section>
@include('admin.partials.fan-garden-original-image-links', ['selector' => '[data-flower-products]'])
@endsection
