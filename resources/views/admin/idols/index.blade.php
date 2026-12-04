@extends('layouts.admin')
@section('title', $kind === 'group' ? '아이돌 그룹 관리' : '아이돌 관리')
@section('content')
<header class="admin-page-heading"><div><h1>{{ $kind === 'group' ? '아이돌 그룹 관리' : '아이돌 관리' }}</h1><p>공개 여부를 변경해 공개 서비스 노출을 관리합니다.</p></div></header>
@if(session('admin_success'))<div class="admin-alert-success">{{ session('admin_success') }}</div>@endif
<form class="admin-compact-filter" method="get"><input name="q" value="{{ $search }}" placeholder="이름 검색"><button>검색</button></form>
<section class="admin-request-table-card"><div class="admin-table-scroll"><table class="admin-management-table"><thead><tr><th>NO</th><th><x-admin-sort-link column="name" label="이름" :$sort :$direction/></th><th>구분</th><th><x-admin-sort-link column="created_at" label="등록일" :$sort :$direction/></th><th><x-admin-sort-link column="status" label="상태" :$sort :$direction/></th><th>관리</th></tr></thead><tbody>@forelse($items as $item)<tr><td><x-admin-row-number :paginator="$items" :index="$loop->index" /></td><td>
    @php($socialPlatforms = array_column(\App\Support\SocialLinks::entries($item->sns_links, $item->sns), 'platform'))
    <strong class="admin-idol-name"><a class="admin-record-link" href="{{ route('admin.idols.edit',$item->idx) }}">{{ $item->name }}</a>
        @if(in_array('instagram', $socialPlatforms, true))
            <svg class="admin-idol-sns-icon admin-idol-sns-icon--instagram" viewBox="0 0 24 24" role="img" aria-label="인스타그램 등록"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8" class="social-link-icon-dot"/></svg>
        @endif
        @if(in_array('youtube', $socialPlatforms, true))
            <svg class="admin-idol-sns-icon admin-idol-sns-icon--youtube" viewBox="0 0 24 24" role="img" aria-label="유튜브 등록"><rect x="2.5" y="5" width="19" height="14" rx="4"/><path class="social-link-icon-fill" d="m10 9 6 3-6 3z"/></svg>
        @endif
    </strong>
</td><td>{{ $item->gender === 'male' ? '남자' : '여자' }} {{ $kind === 'group' ? '그룹' : '아이돌' }}</td><td>{{ $item->created_at }}</td><td><span class="admin-status-badge admin-status-{{ $item->status }}">{{ $item->status === 'active' ? '공개' : '비공개' }}</span></td><td><form class="admin-inline-action" method="post" action="{{ route('admin.idols.visibility',$item->idx) }}">@csrf @method('patch')<input type="hidden" name="status" value="{{ $item->status === 'active' ? 'inactive' : 'active' }}"><input name="reason" required maxlength="1000" placeholder="조치 사유"><button>{{ $item->status === 'active' ? '비공개' : '공개 복원' }}</button></form></td></tr>@empty<tr><td colspan="6" class="admin-table-empty">등록된 항목이 없습니다.</td></tr>@endforelse</tbody></table></div><x-admin-pagination :paginator="$items" /></section>
@endsection
