@extends('layouts.admin')

@section('title', '성장단계 관리')

@section('content')
<section class="admin-garden-catalog">
    <header class="admin-page-heading"><h1>성장단계 관리</h1></header>
    @include('admin.partials.garden-catalog-nav')
    <form class="admin-growth-settings" action="{{ route('admin.growth-settings.update') }}" method="post" data-growth-settings>
        @csrf
        @method('PUT')
        <section class="admin-garden-catalog-card admin-growth-card" aria-labelledby="growth-common-heading">
            <h2 id="growth-common-heading">공통 설정</h2>
            <div class="admin-growth-fields">
                <div>
                    <label for="growth-rate">애정도 1°에 필요한 하트</label>
                    <div class="admin-growth-input"><input id="growth-rate" type="number" name="rate" min="1" max="1000000" step="1" required value="{{ old('rate', $rate) }}"><span>하트</span></div>
                    @error('rate')<p role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="growth-image-width">상품 이미지 최대 가로 크기</label>
                    <div class="admin-growth-input"><input id="growth-image-width" type="number" name="maximum_image_width" min="1" max="{{ \App\Support\FanGardenWebp::MAX_WIDTH }}" step="1" required value="{{ old('maximum_image_width', $maximumImageWidth) }}"><span>px</span></div>
                    @error('maximum_image_width')<p role="alert">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>
        <section class="admin-garden-catalog-card admin-growth-card" aria-labelledby="growth-stages-heading">
            <h2 id="growth-stages-heading">단계별 성장 기준</h2>
            <table class="admin-growth-table">
                <thead><tr><th scope="col">성장 단계</th><th scope="col">필요 애정도(°)</th><th scope="col">누적 필요 하트</th></tr></thead>
                <tbody>
                    @foreach (range(1, 6) as $stage)
                        <tr><th scope="row">{{ $stage }}단계</th>
                            <td><input type="number" name="thresholds[{{ $stage }}]" min="1" max="1000000" step="1" required value="{{ old('thresholds.'.$stage, $thresholds[$stage]) }}" aria-label="{{ $stage }}단계 필요 애정도"></td>
                            <td><output data-growth-hearts>{{ number_format($thresholds[$stage] * $rate) }}</output> 하트</td>
                        </tr>
                        @error('thresholds.'.$stage)<tr><td colspan="3" role="alert">{{ $message }}</td></tr>@enderror
                    @endforeach
                </tbody>
            </table>
        </section>
        <button class="admin-primary-button" type="submit">저장</button>
    </form>
</section>
@endsection
