@extends('layouts.admin')

@section('title', '유튜브 수집 설정')

@section('content')
<div class="admin-instagram">
    <header class="admin-page-heading"><div><h1>유튜브</h1><p>공식 YouTube Data API v3로 아이돌과 그룹의 최신 영상을 수집합니다.</p></div></header>
    <nav class="admin-settings-tabs" aria-label="관리 설정">
        <a href="{{ route('admin.settings.edit', 'images') }}">이미지 설정</a>
        <a href="{{ route('admin.settings.edit', 'seo') }}">SEO 설정</a>
        <a href="{{ route('admin.settings.edit', 'management') }}">기능 관리</a>
        <a href="{{ route('admin.scraping.index') }}">스크래핑</a>
        <a href="{{ route('admin.settings.edit', 'custom-code') }}">추가 코드 설정</a>
        <a href="{{ route('admin.instagram.index') }}">인스타그램</a>
        <a href="{{ route('admin.youtube.index') }}" aria-current="page">유튜브</a>
        <a href="{{ route('admin.legal.edit', 'privacy') }}">개인정보 처리방침</a>
        <a href="{{ route('admin.legal.edit', 'terms') }}">이용약관</a>
    </nav>

    @if (session('admin_success')) <div class="admin-alert-success">{{ session('admin_success') }}</div> @endif
    @if (session('admin_error')) <div class="admin-alert-error" role="alert">{{ session('admin_error') }}</div> @endif
    @unless ($ready)
        <div class="admin-alert-error">YouTube SQL 패치를 적용한 뒤 설정할 수 있습니다.</div>
    @else
        <div class="admin-instagram-summary" aria-label="유튜브 수집 현황">
            <div><span>자동 수집</span><strong class="{{ $settings?->is_enabled ? 'is-active' : '' }}">{{ $settings?->is_enabled ? '사용 중' : '중지' }}</strong></div>
            <div><span>다음 조회</span><strong>{{ $settings?->next_run_at ? \Illuminate\Support\Carbon::parse($settings->next_run_at, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->format('m.d H:i') : '미정' }}</strong></div>
            <div><span>마지막 조회 성공</span><strong>{{ $settings?->last_success_at ? \Illuminate\Support\Carbon::parse($settings->last_success_at, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->format('m.d H:i') : '없음' }}</strong></div>
        </div>

        <form class="admin-instagram-card admin-instagram-form" method="post" action="{{ route('admin.youtube.update') }}">
            @csrf @method('put')
            <div class="admin-instagram-heading"><div><h2>수집 설정</h2><p>설정한 간격마다 채널 주소가 있는 아이돌 또는 그룹 한 명을 순서대로 조회합니다.</p></div></div>
            <div class="admin-instagram-fields">
                <label class="admin-instagram-wide">YouTube Data API 키
                    <input type="password" name="api_key" maxlength="4096" autocomplete="new-password" placeholder="{{ $settings?->api_key_encrypted ? '저장된 키가 있습니다. 변경할 때만 입력하세요.' : 'API 키 입력' }}">
                    @error('api_key') <small class="admin-instagram-error">{{ $message }}</small> @enderror
                </label>
                <label>수집 간격 (분)
                    <input type="number" name="interval_minutes" required min="1" max="1440" value="{{ old('interval_minutes', $settings->interval_minutes ?? 5) }}">
                    @error('interval_minutes') <small class="admin-instagram-error">{{ $message }}</small> @enderror
                </label>
            </div>
            <div class="admin-instagram-footer">
                <input type="hidden" name="is_enabled" value="0">
                <label class="admin-instagram-check"><input type="checkbox" name="is_enabled" value="1" @checked((int) old('is_enabled', $settings->is_enabled ?? 0) === 1)> 자동 수집 사용</label>
                <button class="admin-settings-save" type="submit">설정 저장</button>
            </div>
        </form>

        <form class="admin-instagram-collect" method="post" action="{{ route('admin.youtube.collect') }}" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = '수집 중...';">
            @csrf
            <div><strong>바로 수집</strong><p>다음 채널 한 곳에서 새 영상 최대 1건을 조회합니다. 자동 수집이 꺼져 있어도 실행할 수 있습니다.</p></div>
            <button class="admin-settings-save" type="submit">바로 수집</button>
        </form>

        @if ($settings?->last_error) <div class="admin-alert-error admin-instagram-alert" role="alert">{{ $settings->last_error }}</div> @endif
        <section class="admin-instagram-card admin-instagram-history">
            <div class="admin-instagram-heading"><div><h2>최근 수집 내역</h2><p>성공, 건너뜀, 실패 내역을 표시합니다.</p></div></div>
            <div class="admin-table-scroll"><table><thead><tr><th>아이돌·그룹</th><th>상태</th><th>결과</th><th>실행 시각</th><th>팬포스트</th></tr></thead><tbody>
                @forelse ($recent as $item)
                    <tr><td>{{ $item->idol_name ?? '삭제됨' }}</td><td>{{ ['success' => '성공', 'skipped' => '건너뜀', 'failed' => '실패'][$item->status] ?? $item->status }}</td>
                        <td>{{ $item->message }}</td><td>{{ \Illuminate\Support\Carbon::parse($item->created_at, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->format('Y-m-d H:i') }}</td>
                        <td>@if ($item->fan_post_idx) <a href="{{ \App\Support\PublicUrl::fanPost((int) $item->fan_post_idx) }}" target="_blank" rel="noopener noreferrer">팬포스트 보기</a> @else - @endif</td></tr>
                @empty <tr><td colspan="5">수집 내역이 없습니다.</td></tr> @endforelse
            </tbody></table></div>
        </section>
    @endunless
</div>
@endsection
