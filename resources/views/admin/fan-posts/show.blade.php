@extends('layouts.admin')
@section('title', '팬포스트 확인')
@section('content')
<header class="admin-page-heading"><h1>팬포스트 확인</h1></header>

@php
    $published = $post->status === 'published' && empty($post->deleted_at);
    $createdAt = \Carbon\CarbonImmutable::parse($post->created_at, 'UTC')->setTimezone(\App\Support\BusinessTime::ZONE);
@endphp

<article class="admin-detail-card admin-fan-post-detail">
    <header>
        <h2>{{ $post->title }}</h2>
        <dl>
            <div><dt>작성자</dt><dd><x-admin-dummy-name :nickname="$post->nickname" /></dd></div>
            <div><dt>분류</dt><dd>{{ $post->idol_name ?? '기타' }}</dd></div>
            <div><dt>작성일</dt><dd><time datetime="{{ $createdAt->toIso8601String() }}">{{ $createdAt->format('Y-m-d H:i') }} KST</time></dd></div>
            <div><dt>상태</dt><dd><span @class(['admin-status-badge', 'admin-status-active' => $published, 'admin-status-hidden' => !$published])>{{ !empty($post->deleted_at) ? '삭제됨' : ($published ? '공개' : '비공개') }}</span></dd></div>
        </dl>
    </header>

    @if ($instagramEmbedUrl || $youtubeEmbedUrl || $imageUrl)
        <div class="admin-fan-post-media">
            @if ($instagramEmbedUrl)
                <iframe class="admin-fan-post-instagram" src="{{ $instagramEmbedUrl }}" title="{{ $post->title }} · Instagram" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                <a class="admin-record-link" href="{{ \Illuminate\Support\Str::beforeLast($instagramEmbedUrl, 'embed/') }}" target="_blank" rel="noopener noreferrer">Instagram에서 열기</a>
            @elseif ($youtubeEmbedUrl)
                <iframe class="admin-fan-post-youtube" src="{{ $youtubeEmbedUrl }}" title="{{ $post->title }} · YouTube" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                <a class="admin-record-link" href="https://www.youtube.com/watch?v={{ $post->youtube_video_id }}" target="_blank" rel="noopener noreferrer">YouTube에서 열기</a>
            @else
                <a href="{{ $imageUrl }}" target="_blank" rel="noopener noreferrer" aria-label="원본 이미지 열기"><img src="{{ $imageUrl }}" alt="{{ $post->title }} 첨부 이미지"></a>
            @endif
        </div>
    @endif

    @if (filled($post->content))
        <section aria-labelledby="admin-fan-post-body">
            <h3 id="admin-fan-post-body">본문</h3>
            <p class="admin-preserve-text">{{ $post->content }}</p>
        </section>
    @elseif (!$instagramEmbedUrl && !$youtubeEmbedUrl && !$imageUrl)
        <p>표시할 본문이나 첨부 미디어가 없습니다.</p>
    @endif

    <section id="admin-fan-post-comments" class="admin-fan-post-comments" aria-labelledby="admin-fan-post-comments-title">
        <h3 id="admin-fan-post-comments-title">댓글 <span>{{ number_format($comments->total()) }}</span></h3>
        @if ($comments->isNotEmpty())
            <ul>
                @foreach ($comments as $comment)
                    @php($commentDate = \Carbon\CarbonImmutable::parse($comment->created_at, 'UTC')->setTimezone(\App\Support\BusinessTime::ZONE))
                    <li>
                        <div class="admin-fan-post-comment-meta">
                            <strong><x-admin-dummy-name :nickname="$comment->nickname" /></strong>
                            <time datetime="{{ $commentDate->toIso8601String() }}">{{ $commentDate->format('Y-m-d H:i') }} KST</time>
                            @if ($comment->status !== 'published')
                                <span class="admin-status-badge admin-status-hidden">비공개</span>
                            @endif
                        </div>
                        <p class="admin-preserve-text">{{ $comment->content }}</p>
                    </li>
                @endforeach
            </ul>
        @elseif ($comments->total() === 0)
            <p>댓글이 없습니다.</p>
        @endif
        <x-admin-pagination :paginator="$comments" />
    </section>
</article>
@endsection
