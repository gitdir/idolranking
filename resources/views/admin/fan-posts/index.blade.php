@extends('layouts.admin')

@section('title', '팬포스트 관리')

@section('content')
<header class="admin-page-heading"><h1>팬포스트 관리</h1></header>

<form class="admin-compact-filter" role="search">
    <input type="search" name="q" value="{{ $search }}" placeholder="제목 또는 작성자 검색" aria-label="제목 또는 작성자 검색">
    <button type="submit">검색</button>
</form>

<section class="admin-request-table-card">
    <div class="admin-table-scroll">
        <table class="admin-management-table admin-fan-post-table">
            <thead>
                <tr>
                    <th scope="col">NO</th>
                    <th scope="col" class="admin-fan-post-title"><x-admin-sort-link column="title" label="제목" :$sort :$direction /></th>
                    <th scope="col">작성자</th>
                    <th scope="col"><x-admin-sort-link column="views" label="조회수" :$sort :$direction /></th>
                    <th scope="col"><x-admin-sort-link column="likes" label="추천수" :$sort :$direction /></th>
                    <th scope="col"><x-admin-sort-link column="comments" label="댓글수" :$sort :$direction /></th>
                    <th scope="col"><x-admin-sort-link column="created_at" label="등록일" :$sort :$direction /> <small>KST</small></th>
                    <th scope="col"><x-admin-sort-link column="status" label="상태" :$sort :$direction /></th>
                    <th scope="col">대표 이미지</th>
                </tr>
            </thead>
            <tbody>
                @forelse($posts as $post)
                    @php
                        $published = $post->status === 'published';
                        $createdAt = \Carbon\CarbonImmutable::parse($post->created_at, 'UTC')->setTimezone(\App\Support\BusinessTime::ZONE);
                    @endphp
                    <tr>
                        <td><x-admin-row-number :paginator="$posts" :index="$loop->index" /></td>
                        <td class="admin-fan-post-title"><a class="admin-record-link" href="{{ route('admin.fan-posts.show', $post->idx) }}">{{ $post->title }}</a></td>
                        <td><x-admin-dummy-name :nickname="$post->nickname" /></td>
                        <td>{{ number_format($post->view_count) }}</td>
                        <td>{{ number_format($post->likes) }}</td>
                        <td>{{ number_format($post->comments) }}</td>
                        <td><time datetime="{{ $createdAt->toIso8601String() }}">{{ $createdAt->format('Y-m-d H:i') }}</time></td>
                        <td><span @class(['admin-status-badge', 'admin-status-active' => $published, 'admin-status-hidden' => !$published])>{{ $published ? '공개' : '비공개' }}</span></td>
                        <td>
                            <form class="admin-fan-post-cover-action" method="post" action="{{ route('admin.fan-posts.cover-eligibility', $post->idx) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="excluded" value="{{ $post->is_cover_excluded ? 0 : 1 }}">
                                <span>{{ $post->is_cover_excluded ? '제외됨' : '기본' }}</span>
                                <button class="admin-action-button" type="submit">{{ $post->is_cover_excluded ? '복원' : '제외' }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="admin-table-empty">팬포스트가 없습니다.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-admin-pagination :paginator="$posts" />
</section>
@endsection
