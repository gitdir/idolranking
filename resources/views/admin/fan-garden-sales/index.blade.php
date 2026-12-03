@extends('layouts.admin')
@section('title', '팬 가든 판매 내역')
@section('content')
<section class="admin-garden-catalog admin-garden-sales">
    <header class="admin-page-heading"><h1>판매 내역</h1></header>
    @include('admin.partials.garden-catalog-nav')

    <form method="GET" action="{{ route('admin.fan-garden-sales.index') }}" class="admin-garden-sales-filters">
        <div class="admin-garden-sales-quick" aria-label="기간 빠른 선택">
            @foreach (['today' => '오늘', 'last7' => '최근 7일', 'month' => '이번 달', 'previous' => '지난달', 'all' => '전체'] as $key => $label)
                <a href="{{ route('admin.fan-garden-sales.index', array_filter(['period' => $key, 'search' => $search, 'sort' => $sort, 'direction' => $direction], fn ($value) => $value !== '')) }}" @if ($period === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <input type="hidden" name="period" value="custom">
        <label>시작일 <input type="date" name="from" value="{{ $from }}"></label>
        <label>종료일 <input type="date" name="to" value="{{ $to }}"></label>
        <label>검색 <input type="search" name="search" value="{{ $search }}" placeholder="상품명 또는 구매자 닉네임"></label>
        <label>정렬 <select name="sort"><option value="date" @selected($sort === 'date')>구매일</option><option value="price" @selected($sort === 'price')>결제 Heart</option></select></label>
        <label>순서 <select name="direction"><option value="desc" @selected($direction === 'desc')>내림차순</option><option value="asc" @selected($direction === 'asc')>오름차순</option></select></label>
        <button type="submit">조회</button>
    </form>
    @if ($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif

    <div class="admin-garden-sales-summary">
        <div><span>총 판매액 (Heart)</span><strong>{{ number_format($summary->hearts) }}</strong></div>
        <div><span>판매 아이템 수</span><strong>{{ number_format($summary->items) }}</strong></div>
        <div><span>구매 회원 수</span><strong>{{ number_format($summary->buyers) }}</strong></div>
    </div>

    <div class="admin-garden-catalog-card admin-table-scroll" tabindex="0" role="region" aria-label="판매 내역 목록">
        <table class="admin-garden-catalog-table admin-garden-sales-table">
            <thead><tr><th>상품 이미지</th><th>상품명</th><th>구매자</th><th>결제 Heart</th><th>구매일 (KST)</th></tr></thead>
            <tbody>
                @forelse ($sales as $sale)
                    @php
                        $path = (string) $sale->image_path;
                        $image = str_starts_with($path, 'fan-garden/') ? \Illuminate\Support\Facades\Storage::disk('public')->url($path) : (str_starts_with($path, 'images/fan-garden/') ? asset($path) : null);
                    @endphp
                    <tr>
                        <td>@if ($image)<img src="{{ $image }}" alt="" loading="lazy">@else 이미지 없음 @endif</td>
                        <td>{{ $names->get($sale->item_idx) ?: $sale->product_name ?: $sale->item_code }}</td>
                        <td><a href="{{ route('fan-garden.show', ['member_code' => $sale->member_code]) }}" target="_blank" rel="noopener noreferrer">{{ $sale->nickname }}</a></td>
                        <td>{{ number_format($sale->heart_amount) }}</td>
                        <td><time datetime="{{ \Carbon\CarbonImmutable::parse($sale->created_at, 'UTC')->toIso8601String() }}">{{ \App\Support\BusinessTime::display($sale->created_at) }}</time></td>
                    </tr>
                @empty
                    <tr><td colspan="5">조건에 맞는 판매 내역이 없습니다.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-admin-pagination :paginator="$sales" />
</section>
@endsection
