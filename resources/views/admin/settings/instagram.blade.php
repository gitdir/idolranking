@extends('layouts.admin')

@section('title', '인스타그램 수집 설정')

@section('content')
<div class="admin-instagram">
    <header class="admin-page-heading"><div><h1>인스타그램</h1><p>공식 Meta Graph API로 아이돌 계정의 새 게시물을 수집합니다.</p></div></header>
    <nav class="admin-settings-tabs" aria-label="관리 설정">
        <a href="{{ route('admin.settings.edit', 'general') }}">기본 설정</a>
        <a href="{{ route('admin.settings.edit', 'seo') }}">SEO 설정</a>
        <a href="{{ route('admin.settings.edit', 'management') }}">기능 관리</a>
        <a href="{{ route('admin.scraping.index') }}">스크래핑</a>
        <a href="{{ route('admin.settings.edit', 'custom-code') }}">추가 코드 설정</a>
        <a href="{{ route('admin.instagram.index') }}" aria-current="page">인스타그램</a>
        <a href="{{ route('admin.youtube.index') }}">유튜브</a>
        <a href="{{ route('admin.legal.edit', 'privacy') }}">개인정보 처리방침</a>
        <a href="{{ route('admin.legal.edit', 'terms') }}">이용약관</a>
    </nav>

    @if (session('admin_success')) <div class="admin-alert-success">{{ session('admin_success') }}</div> @endif
    @if (session('admin_error')) <div class="admin-alert-error" role="alert">{{ session('admin_error') }}</div> @endif
    @unless ($ready)
        <div class="admin-alert-error">Instagram SQL 패치를 적용한 뒤 설정할 수 있습니다.</div>
    @else
        <div class="admin-instagram-summary" aria-label="인스타그램 수집 현황">
            <div><span>자동 수집</span><strong class="{{ $settings?->is_enabled ? 'is-active' : '' }}">{{ $settings?->is_enabled ? '사용 중' : '중지' }}</strong></div>
            <div><span>다음 조회</span><strong>{{ $settings?->next_run_at ? \Illuminate\Support\Carbon::parse($settings->next_run_at, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->format('m.d H:i') : '미정' }}</strong></div>
            <div><span>마지막 성공</span><strong>{{ $settings?->last_success_at ? \Illuminate\Support\Carbon::parse($settings->last_success_at, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->format('m.d H:i') : '없음' }}</strong></div>
        </div>

        <form class="admin-instagram-card admin-instagram-form" method="post" action="{{ route('admin.instagram.update') }}">
            @csrf @method('put')
            <div class="admin-instagram-heading"><div><h2>수집 설정</h2><p>Meta 연결 정보와 아이돌별 조회 간격을 관리합니다.</p></div></div>
            <div class="admin-instagram-fields">
            <label>Graph API 버전
                <input name="graph_version" required maxlength="10" value="{{ old('graph_version', $settings->graph_version ?? 'v27.0') }}" placeholder="v27.0">
                @error('graph_version') <small class="admin-instagram-error">{{ $message }}</small> @enderror
            </label>
            <label>Instagram 비즈니스 계정 ID
                <input name="account_id" required inputmode="numeric" maxlength="32" value="{{ old('account_id', $settings->account_id ?? '') }}" placeholder="17841425729477439">
                @error('account_id') <small class="admin-instagram-error">{{ $message }}</small> @enderror
            </label>
            <label class="admin-instagram-wide">Meta 액세스 토큰
                <input type="password" name="access_token" maxlength="4096" autocomplete="new-password" placeholder="{{ $settings?->access_token_encrypted ? '저장된 토큰이 있습니다. 변경할 때만 입력하세요.' : '액세스 토큰 입력' }}">
                @error('access_token') <small class="admin-instagram-error">{{ $message }}</small> @enderror
            </label>
            <label>수집 간격 (분)
                <input type="number" name="interval_minutes" required min="1" max="1440" value="{{ old('interval_minutes', $settings->interval_minutes ?? 5) }}">
                <small>설정한 간격마다 Instagram 주소가 있는 아이돌 한 명을 순서대로 조회합니다.</small>
                @error('interval_minutes') <small class="admin-instagram-error">{{ $message }}</small> @enderror
            </label>
            </div>
            <div class="admin-instagram-footer">
            <input type="hidden" name="is_enabled" value="0">
            <label class="admin-instagram-check"><input type="checkbox" name="is_enabled" value="1" @checked((int) old('is_enabled', $settings->is_enabled ?? 0) === 1)> 자동 수집 사용</label>
            <button class="admin-settings-save" type="submit">설정 저장</button>
            </div>
        </form>

        <form class="admin-instagram-collect" method="post" action="{{ route('admin.instagram.collect') }}" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = '수집 중...';">
            @csrf
            <div><strong>바로 수집</strong><p>클릭할 때마다 다음 아이돌 한 명의 Instagram 게시물을 조회합니다. 자동 수집이 꺼져 있어도 실행할 수 있습니다.</p></div>
            <button class="admin-settings-save" type="submit">바로 수집</button>
        </form>

        @if ($settings?->last_error) <div class="admin-alert-error admin-instagram-alert" role="alert">{{ $settings->last_error }}</div> @endif
        <section class="admin-instagram-card admin-instagram-history">
            <div class="admin-instagram-heading"><div><h2>최근 등록</h2><p>Instagram에서 팬포스트로 등록된 게시물입니다.</p></div></div>
            <div class="admin-table-scroll"><table><thead><tr><th>아이돌</th><th>유형</th><th>등록 시각</th><th>게시물</th></tr></thead><tbody>
                @forelse ($recent as $item)
                    <tr><td>{{ $item->idol_name }}</td><td>{{ $item->media_type }}</td><td>{{ \Illuminate\Support\Carbon::parse($item->created_at, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->format('Y-m-d H:i') }}</td><td>
                        @if ($item->fan_post_idx) <a href="{{ \App\Support\PublicUrl::fanPost((int) $item->fan_post_idx) }}" target="_blank" rel="noopener noreferrer">팬포스트 보기</a>
                        @else 삭제됨 @endif
                    </td></tr>
                @empty <tr><td colspan="4">등록 내역이 없습니다.</td></tr> @endforelse
            </tbody></table></div>
        </section>
    @endunless
</div>
@endsection
