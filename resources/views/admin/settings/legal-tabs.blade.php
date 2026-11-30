<nav class="admin-settings-tabs" aria-label="관리 설정">
    <a href="{{ route('admin.settings.edit', 'general') }}">기본 설정</a>
    <a href="{{ route('admin.settings.edit', 'seo') }}">SEO 설정</a>
    <a href="{{ route('admin.settings.edit', 'management') }}">기능 관리</a>
    <a href="{{ route('admin.scraping.index') }}">스크래핑</a>
    <a href="{{ route('admin.settings.edit', 'custom-code') }}">추가 코드 설정</a>
    <a href="{{ route('admin.instagram.index') }}">인스타그램</a>
    <a href="{{ route('admin.youtube.index') }}">유튜브</a>
    <a href="{{ route('admin.legal.edit', 'privacy') }}" @if (($activeLegalType ?? null) === 'privacy') aria-current="page" @endif>개인정보 처리방침</a>
    <a href="{{ route('admin.legal.edit', 'terms') }}" @if (($activeLegalType ?? null) === 'terms') aria-current="page" @endif>이용약관</a>
</nav>
