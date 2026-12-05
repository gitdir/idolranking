@extends('layouts.admin')
@section('title','회원 하트 내역')
@section('content')
<div class="admin-heart-grant-page">
<header class="admin-page-heading"><div><h1><span translate="no"><x-admin-dummy-name :nickname="$member->nickname" /></span> 하트 내역</h1><p>{{ $member->member_code }} · 현재 {{ number_format($member->heart_balance) }} 하트</p></div></header>
@if(session('admin_success'))<div class="admin-alert-success" role="status">{{ session('admin_success') }}</div>@endif
@if($errors->any())<div class="admin-alert-error" role="alert">{{ $errors->first() }}</div>@endif
<section class="admin-settings-card"><h2>관리자 하트 지급</h2><form method="POST" action="{{ route('admin.hearts.credit', $member->idx) }}" class="admin-settings-form" data-admin-heart-grant-form>@csrf<input type="hidden" name="grant_request_token" value="{{ $grantRequestToken }}"><div class="admin-settings-grid"><label><span>지급 하트</span><input type="number" name="amount" min="1" required></label><label><span>지급 사유</span><input type="text" name="reason" maxlength="1000" required></label></div><div class="admin-settings-actions"><button class="admin-primary-button" type="submit">하트 지급</button></div></form></section>
<section class="admin-request-table-card"><div class="admin-table-scroll"><table class="admin-management-table"><thead><tr><th>일시</th><th>구분</th><th>하트 수량</th><th>사유</th><th>관련 참조</th><th>작업 키</th><th>잔액</th></tr></thead><tbody>@forelse($histories as $history)<tr><td>{{ \Illuminate\Support\Carbon::parse($history->created_at, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->format('Y-m-d H:i:s') }}</td><td>{{ $history->amount > 0 ? '획득' : ($history->amount < 0 ? '사용' : '지급 없음') }}</td><td>{{ number_format(abs($history->amount)) }}</td><td>{{ $history->reason }}</td><td>{{ $history->vote_idx ? '투표 #'.$history->vote_idx : ($history->comment_idx ? '댓글 #'.$history->comment_idx : '-') }}</td><td>{{ $history->operation_key ?? '-' }}</td><td>{{ number_format($history->balance_after) }}</td></tr>@empty<tr><td colspan="7" class="admin-table-empty">하트 내역이 없습니다.</td></tr>@endforelse</tbody></table></div><x-admin-pagination :paginator="$histories" /></section>
</div>
@endsection
