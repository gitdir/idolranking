@extends('layouts.admin')

@section('title', '성장단계 관리')

@section('content')
<section class="admin-garden-catalog admin-growth-page">
    <header class="admin-page-heading"><h1>성장단계 관리</h1></header>
    @include('admin.partials.garden-catalog-nav')
    <form class="admin-growth-settings" action="{{ route('admin.growth-settings.update') }}" method="post" data-growth-settings>
        @csrf
        @method('PUT')
        @if (session('admin_success'))
            <p class="admin-alert-success admin-growth-status" role="status">{{ session('admin_success') }}</p>
        @endif
        <section class="admin-garden-catalog-card admin-growth-card" aria-labelledby="growth-common-heading">
            <h2 id="growth-common-heading">공통 설정</h2>
            <div class="admin-growth-fields">
                <div>
                    <label for="growth-rate">애정도 1°에 필요한 하트</label>
                    <div class="admin-growth-input">
                        <input id="growth-rate" type="number" name="rate" min="1" max="1000000" step="1" required value="{{ old('rate', $rate) }}">
                        <span aria-hidden="true">하트</span>
                    </div>
                    @error('rate')<p role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="growth-image-width">상품 이미지 최대 가로 크기</label>
                    <div class="admin-growth-input">
                        <input id="growth-image-width" type="number" name="maximum_image_width" min="1" max="{{ \App\Support\FanGardenWebp::MAX_WIDTH }}" step="1" required value="{{ old('maximum_image_width', $maximumImageWidth) }}" aria-describedby="growth-image-width-unit">
                        <span id="growth-image-width-unit">px</span>
                    </div>
                    @error('maximum_image_width')<p role="alert">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>
        <section class="admin-garden-catalog-card admin-growth-card" aria-labelledby="growth-stages-heading">
            <h2 id="growth-stages-heading">단계별 성장 기준</h2>
            <table class="admin-growth-table">
                <thead>
                    <tr><th scope="col">성장 단계</th><th scope="col">필요 애정도</th><th scope="col">누적 필요 하트</th></tr>
                </thead>
                <tbody>
                    @foreach ([1 => '씨앗', 2 => '새싹', 3 => '어린 줄기', 4 => '줄기와 잎 성장', 5 => '꽃봉오리', 6 => '완전 개화'] as $stage => $name)
                        <tr>
                            <th scope="row">
                                <span class="admin-growth-stage-number">{{ $stage }}단계</span>
                                <span class="admin-growth-stage-name">{{ $name }}</span>
                            </th>
                            <td>
                                <div class="admin-growth-input">
                                    <input type="number" name="thresholds[{{ $stage }}]" min="1" max="1000000" step="1" required value="{{ old('thresholds.'.$stage, $thresholds[$stage]) }}" aria-label="{{ $stage }}단계 필요 애정도 (도)">
                                    <span aria-hidden="true">°</span>
                                </div>
                            </td>
                            <td><output data-growth-hearts>{{ number_format($thresholds[$stage] * $rate) }}</output><span class="admin-growth-heart-unit"> 하트</span></td>
                        </tr>
                        @error('thresholds.'.$stage)<tr><td colspan="3" role="alert">{{ $message }}</td></tr>@enderror
                    @endforeach
                </tbody>
            </table>
            <div class="admin-growth-actions">
                <button class="admin-primary-button" type="submit">설정 저장</button>
            </div>
        </section>
    </form>
</section>
@endsection
