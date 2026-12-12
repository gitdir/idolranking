@extends('layouts.admin')
@section('title', '팬 가든 판매 내역')
@section('content')
<section class="admin-garden-catalog admin-garden-sales">
    <header class="admin-page-heading"><h1>판매 내역</h1></header>
    @include('admin.partials.garden-catalog-nav')

    <form method="GET" action="{{ route('admin.fan-garden-sales.index') }}" class="admin-garden-sales-filters">
        <div class="admin-garden-sales-quick" aria-label="기간 빠른 선택">
            @foreach (['today' => '오늘', 'last7' => '최근 7일', 'month' => '이번 달', 'previous' => '지난달', 'all' => '전체'] as $key => $label)
                <a href="{{ route('admin.fan-garden-sales.index', array_filter(['period' => $key, 'search' => $search, 'sort' => $sort, 'direction' => $direction, 'status' => $status], fn ($value) => $value !== '')) }}" @if ($period === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <input type="hidden" name="period" value="custom">
        <label>시작일 <input type="date" name="from" value="{{ $from }}"></label>
        <label>종료일 <input type="date" name="to" value="{{ $to }}"></label>
        <label>검색 <input type="search" name="search" value="{{ $search }}" placeholder="상품명 또는 구매자 닉네임"></label>
        <label>정렬 <select name="sort"><option value="date" @selected($sort === 'date')>구매일</option><option value="price" @selected($sort === 'price')>결제 Heart</option></select></label>
        <label>순서 <select name="direction"><option value="desc" @selected($direction === 'desc')>내림차순</option><option value="asc" @selected($direction === 'asc')>오름차순</option></select></label>
        <label>환불 상태 <select name="status"><option value="all" @selected($status === 'all')>전체</option><option value="normal" @selected($status === 'normal')>정상 구매</option><option value="refunded" @selected($status === 'refunded')>환불 완료</option></select></label>
        <button type="submit">조회</button>
    </form>
    @if ($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
    @if (session('admin_success')) <p role="status">{{ session('admin_success') }}</p> @endif

    <div class="admin-garden-sales-summary">
        <div><span>총 판매액 (Heart)</span><strong>{{ number_format($summary->hearts) }}</strong></div>
        <div><span>판매 아이템 수</span><strong>{{ number_format($summary->items) }}</strong></div>
        <div><span>구매 회원 수</span><strong>{{ number_format($summary->buyers) }}</strong></div>
        <div><span>총 환불액 (Heart)</span><strong>{{ number_format($summary->refunded_hearts) }}</strong></div>
        <div><span>환불 건수</span><strong>{{ number_format($summary->refund_count) }}</strong></div>
    </div>

    <div class="admin-garden-catalog-card admin-table-scroll" tabindex="0" role="region" aria-label="판매 내역 목록">
        <table class="admin-garden-catalog-table admin-garden-sales-table">
            <thead><tr><th>상품 이미지</th><th>상품명</th><th>구매자</th><th>결제 Heart</th><th>구매일 (KST)</th><th>아이템 상태</th><th>관리</th></tr></thead>
            <tbody>
                @forelse ($sales as $sale)
                    @php
                        $path = (string) $sale->image_path;
                        $image = str_starts_with($path, 'fan-garden/') ? \Illuminate\Support\Facades\Storage::disk('public')->url($path) : (str_starts_with($path, 'images/fan-garden/') ? asset($path) : null);
                        $validLink = $sale->inventory_idx !== null && (int) $sale->inventory_member_idx === (int) $sale->member_idx
                            && (int) $sale->inventory_item_idx === (int) $sale->item_idx
                            && $sale->acquisition_type === 'purchase' && (int) $sale->inventory_purchase_count === 1;
                        $expired = $sale->expired_at || ($sale->expires_at && \Carbon\CarbonImmutable::parse($sale->expires_at, 'UTC')->lessThanOrEqualTo(now('UTC')));
                        $itemStatus = $sale->refund_idx ? '환불 완료' : (!$validLink ? '연결 확인 필요' : ($sale->deleted_at ? '회원 삭제' : ($expired ? '기간 만료' : ($sale->placement_idx || (int) $sale->background_inventory_idx === (int) $sale->inventory_idx ? '사용 중' : '보관 중'))));
                        $productName = $names->get($sale->item_idx) ?: $sale->product_name ?: $sale->item_code;
                    @endphp
                    <tr>
                        <td>@if ($image)<a data-garden-original-image href="{{ $image }}" target="_blank" rel="noopener noreferrer" style="display: contents"><img src="{{ $image }}" alt="" loading="lazy" style="cursor: pointer"></a>@else 이미지 없음 @endif</td>
                        <td>{{ $productName }}</td>
                        <td>@if ($sale->buyer_status === 'active' && $sale->nickname)<a href="{{ route('fan-garden.show', ['member_code' => $sale->member_code]) }}" target="_blank" rel="noopener noreferrer">{{ $sale->nickname }}</a>@else{{ __('withdrawal.deleted_member') }}@endif</td>
                        <td>{{ number_format($sale->heart_amount) }}</td>
                        <td><time datetime="{{ \Carbon\CarbonImmutable::parse($sale->created_at, 'UTC')->toIso8601String() }}">{{ \App\Support\BusinessTime::display($sale->created_at) }}</time></td>
                        <td>{{ $itemStatus }}@if ($sale->duration_days !== null)<small>만료: {{ $sale->expires_at ? \App\Support\BusinessTime::display($sale->expires_at) : '만료일 미정' }}</small>@endif</td>
                        <td>
                            @if ($sale->refund_idx) 환불 완료
                            @elseif ($sale->buyer_status !== 'active') <span class="admin-garden-sales-warning">{{ __('withdrawal.deleted_member') }}</span>
                            @elseif (!$validLink) <span class="admin-garden-sales-warning">소유품 연결 확인 필요</span>
                            @else
                                <button type="button" class="admin-garden-refund-button" data-refund-open
                                    data-action="{{ route('admin.fan-garden-sales.refund', $sale->idx) }}"
                                    data-buyer="{{ $sale->nickname }}" data-product="{{ $productName }}"
                                    data-image="{{ $image }}" data-status="{{ $itemStatus }}"
                                    data-heart="{{ number_format($sale->heart_amount) }}"
                                    data-warning="{{ in_array($itemStatus, ['기간 만료', '회원 삭제'], true) ? '1' : '0' }}">환불</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7">조건에 맞는 판매 내역이 없습니다.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-admin-pagination :paginator="$sales" />
    <dialog class="admin-garden-refund-dialog" data-refund-dialog aria-labelledby="garden-refund-title">
        <form method="POST" data-refund-form>
            @csrf
            <h2 id="garden-refund-title">아이템 환불 확인</h2>
            <div class="admin-garden-refund-product"><a data-garden-original-image target="_blank" rel="noopener noreferrer" style="display: contents" hidden><img data-refund-image alt="" hidden></a><div><strong data-refund-product></strong><span data-refund-buyer></span></div></div>
            <p>아이템 상태: <strong data-refund-status></strong></p>
            <p>원래 결제액: <strong data-refund-heart></strong> Heart</p>
            <p class="admin-garden-sales-warning" data-refund-warning hidden>이미 만료되었거나 회원이 삭제한 아이템입니다. 환불하면 해당 구매의 소유품과 남은 배치가 완전히 회수됩니다.</p>
            <label>환불 사유 <textarea name="reason" maxlength="1000" required></textarea></label>
            <div class="admin-garden-refund-actions"><button type="button" data-refund-cancel>취소</button><button type="submit">환불 확정</button></div>
        </form>
    </dialog>
</section>
@include('admin.partials.fan-garden-original-image-links', ['selector' => '.admin-garden-sales'])
@endsection
