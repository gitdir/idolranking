@extends('layouts.admin')
@section('title', $kind === 'group' ? '아이돌 그룹 관리' : '아이돌 관리')
@section('content')
<header class="admin-page-heading"><div><h1>{{ $kind === 'group' ? '아이돌 그룹 관리' : '아이돌 관리' }}</h1><p>공개 여부를 변경해 공개 서비스 노출을 관리합니다.</p></div></header>
@if(session('admin_success'))<div class="admin-alert-success">{{ session('admin_success') }}</div>@endif
<div class="admin-alert-success admin-idol-save-notice" role="status" data-idol-save-notice hidden></div>
<form class="admin-compact-filter" method="get"><input name="q" value="{{ $search }}" placeholder="이름 검색"><button>검색</button></form>
<section class="admin-request-table-card" data-idol-auto-vote-weights data-csrf-token="{{ csrf_token() }}"><div class="admin-table-scroll"><table class="admin-management-table"><thead><tr><th>NO</th><th><x-admin-sort-link column="name" label="이름" :$sort :$direction/></th><th>구분</th><th><x-admin-sort-link column="created_at" label="등록일" :$sort :$direction/></th><th><x-admin-sort-link column="auto_vote_weight" label="자동투표 가중치" :$sort :$direction/></th><th><x-admin-sort-link column="status" label="상태" :$sort :$direction/></th><th>관리</th></tr></thead><tbody>@forelse($items as $item)<tr data-idol-list-row="{{ $item->idx }}"><td><x-admin-row-number :paginator="$items" :index="$loop->index" /></td>@include('admin.idols.partials.list-cells')</tr>@empty<tr><td colspan="7" class="admin-table-empty">등록된 항목이 없습니다.</td></tr>@endforelse</tbody></table></div><x-admin-pagination :paginator="$items" /></section>
<dialog class="admin-dialog admin-idol-edit-dialog" aria-labelledby="admin-idol-edit-dialog-title" data-idol-edit-dialog>
    <header>
        <h2 id="admin-idol-edit-dialog-title">{{ $kind === 'group' ? '그룹 정보 수정' : '아이돌 정보 수정' }}</h2>
        <button class="admin-action-button" type="button" data-close-admin-dialog aria-label="수정 창 닫기">×</button>
    </header>
    <p role="status" data-idol-edit-load-status hidden></p>
    <iframe title="등록 정보 수정" data-idol-edit-frame></iframe>
</dialog>
@endsection
