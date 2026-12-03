@extends('layouts.admin')
@section('title','팬포스트 관리')
@section('content')
<header class="admin-page-heading"><div><h1>팬포스트 관리</h1><p>팬포스트 현황과 공개 상태를 확인합니다.</p></div></header>
<form class="admin-compact-filter"><input name="q" value="{{ $search }}" placeholder="제목 또는 작성자 검색"><button>검색</button></form>
<section class="admin-request-table-card"><div class="admin-table-scroll"><table class="admin-management-table"><thead><tr><th>NO</th><th><x-admin-sort-link column="title" label="제목" :$sort :$direction/></th><th>작성자</th><th><x-admin-sort-link column="views" label="조회수" :$sort :$direction/></th><th><x-admin-sort-link column="likes" label="추천수" :$sort :$direction/></th><th><x-admin-sort-link column="comments" label="댓글수" :$sort :$direction/></th><th><x-admin-sort-link column="created_at" label="등록일" :$sort :$direction/></th><th><x-admin-sort-link column="status" label="상태" :$sort :$direction/></th><th>대표 이미지</th></tr></thead><tbody>@forelse($posts as $post)<tr><td><x-admin-row-number :paginator="$posts" :index="$loop->index" /></td><td><a class="admin-record-link" href="{{ route('admin.fan-posts.show',$post->idx) }}">{{ $post->title }}</a></td><td><x-admin-dummy-name :nickname="$post->nickname" /></td><td>{{ number_format($post->view_count) }}</td><td>{{ number_format($post->likes) }}</td><td>{{ number_format($post->comments) }}</td><td>{{ $post->created_at }}</td><td>{{ $post->status==='published'?'공개':'비공개' }}</td><td>
    <form method="post" action="{{ route('admin.fan-posts.cover-eligibility', $post->idx) }}">
        @csrf
        @method('PATCH')
        <input type="hidden" name="excluded" value="{{ $post->is_cover_excluded ? 0 : 1 }}">
        <span>{{ $post->is_cover_excluded ? '제외됨' : '기본' }}</span>
        <button type="submit">{{ $post->is_cover_excluded ? '복원' : '제외' }}</button>
    </form>
</td></tr>@empty<tr><td colspan="9" class="admin-table-empty">팬포스트가 없습니다.</td></tr>@endforelse</tbody></table></div><x-admin-pagination :paginator="$posts" /></section>
@endsection
