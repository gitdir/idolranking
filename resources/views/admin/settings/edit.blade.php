@extends('layouts.admin')

@section('title', '관리 설정')

@section('content')
    <header class="admin-page-heading">
        <div>
            <h1>관리 설정</h1>
            <p>공개 사이트의 기본 정보와 메타데이터, 추가 코드를 관리합니다.</p>
        </div>
    </header>

    <nav class="admin-settings-tabs">
        <a href="{{ route('admin.settings.edit', 'images') }}" @if ($section === 'images') aria-current="page" @endif>이미지 설정</a>
        <a href="{{ route('admin.settings.edit', 'seo') }}" @if ($section === 'seo') aria-current="page" @endif>SEO 설정</a>
        <a href="{{ route('admin.settings.edit', 'management') }}" @if ($section === 'management') aria-current="page" @endif>기능 관리</a>
        <a href="{{ route('admin.scraping.index') }}">스크래핑</a>
        <a href="{{ route('admin.settings.edit', 'custom-code') }}" @if ($section === 'custom-code') aria-current="page" @endif>추가 코드 설정</a>
        <a href="{{ route('admin.instagram.index') }}">인스타그램</a>
        <a href="{{ route('admin.youtube.index') }}">유튜브</a>
        <a href="{{ route('admin.legal.edit', 'privacy') }}">개인정보 처리방침</a>
        <a href="{{ route('admin.legal.edit', 'terms') }}">이용약관</a>
    </nav>

    @if (session('admin_success'))
        <div class="admin-alert-success">{{ session('admin_success') }}</div>
    @endif
    @if ($errors->any())
        <div class="admin-alert-error" role="alert">{{ $errors->first() }}</div>
    @endif

    @if ($section === 'seo')
    <form class="admin-settings-form admin-settings-form--seo" method="post" action="{{ route('admin.settings.update', $section) }}">
        @csrf
        @method('put')
            <nav class="admin-settings-tabs" aria-label="SEO 언어 선택">
                @foreach (config('locales.public') as $locale => $language)
                    <a href="{{ route('admin.settings.edit', ['section' => 'seo', 'locale' => $locale]) }}"
                       @if ($seoLocale === $locale) aria-current="page" @endif>{{ $language }}</a>
                @endforeach
            </nav>
            <input type="hidden" name="seo_locale" value="{{ $seoLocale }}">
            <p>비워 둔 언어별 항목에는 표시된 기존 번역 문구가 사용됩니다.</p>
            <h2>{{ config('locales.public')[$seoLocale] }} SEO 설정</h2>
            <label>
                사이트 제목
                <input name="localized_site_title" maxlength="100"
                       value="{{ old('localized_site_title', $settings[\App\Support\SiteSettings::localizedSeoKey($seoLocale, 'site_title')] ?? '') }}"
                       placeholder="{{ __('seo.title', [], $seoLocale) }}">
            </label>
            <label>
                사이트 설명
                <textarea name="localized_site_description" maxlength="500"
                          placeholder="{{ __('seo.homepage_description', [], $seoLocale) }}">{{ old('localized_site_description', $settings[\App\Support\SiteSettings::localizedSeoKey($seoLocale, 'site_description')] ?? '') }}</textarea>
            </label>
            <label>
                SNS 공유 제목
                <input name="localized_social_title" maxlength="100"
                       value="{{ old('localized_social_title', $settings[\App\Support\SiteSettings::localizedSeoKey($seoLocale, 'social_title')] ?? '') }}"
                       placeholder="{{ __('seo.title', [], $seoLocale) }}">
            </label>
            <label>
                SNS 공유 설명
                <textarea name="localized_social_description" maxlength="500"
                          placeholder="{{ __('seo.homepage_description', [], $seoLocale) }}">{{ old('localized_social_description', $settings[\App\Support\SiteSettings::localizedSeoKey($seoLocale, 'social_description')] ?? '') }}</textarea>
            </label>
            <label>
                키워드
                <textarea name="localized_site_keywords" maxlength="5000" rows="5" style="resize: vertical;">{{ old('localized_site_keywords', $settings[\App\Support\SiteSettings::localizedSeoKey($seoLocale, 'site_keywords')] ?? '') }}</textarea>
            </label>
            <button class="admin-settings-save">언어별 SEO 설정 저장</button>
    </form>
    @elseif ($section === 'images')
    <form class="admin-settings-form admin-settings-form--seo" method="post" enctype="multipart/form-data" action="{{ route('admin.settings.update', $section) }}">
        @csrf
        @method('put')
            <h2>이미지 설정</h2>
            <label>
                SNS 공유 기본 이미지
                <input type="file" name="social_image" accept="image/jpeg,image/png,image/webp">
            </label>
            @if ($settings['social_image_path'] ?? null)
                <img class="admin-setting-preview" src="{{ \App\Support\ManagedImageStorage::publicUrl($settings['social_image_path']) }}" alt="현재 SNS 공유 기본 이미지">
                <label class="admin-check"><input type="checkbox" name="remove_social_image" value="1"> 이미지 제거</label>
            @endif

            <h2>사이트 아이콘</h2>
            <div class="admin-site-icon-grid">
            @foreach (\App\Support\SiteIcons::FORMATS as $field => $format)
                @php($iconPath = $settings[$field.'_path'] ?? null)
                <section class="admin-site-icon" data-site-icon aria-labelledby="icon-label-{{ $field }}">
                    <h3 id="icon-label-{{ $field }}">{{ $format['label'] }}</h3>
                    <small>{{ $format['size'] }}×{{ $format['size'] }}px{{ $field === 'favicon' ? ' 권장 · 정사각형 PNG 또는 ICO · 최대 1MB' : ' · PNG · 최대 2MB' }}</small>
                    <div class="admin-site-icon-controls">
                        <div class="admin-site-icon-preview">
                            <img data-site-icon-preview @if ($iconPath) src="{{ \App\Support\SiteIcons::url($iconPath) }}" @else hidden @endif
                                 alt="{{ $format['label'] }} 미리보기">
                            <span>미등록</span>
                        </div>
                        <label class="admin-site-icon-button">
                            <input class="admin-sr-only" type="file" name="{{ $field }}" accept="{{ $field === 'favicon' ? '.png,.ico' : '.png' }}" aria-label="{{ $format['label'] }} 파일 선택">
                            <span>파일 선택</span>
                        </label>
                        @if ($iconPath)
                            <label class="admin-site-icon-button admin-site-icon-remove">
                                <input class="admin-sr-only" type="checkbox" name="remove_{{ $field }}" value="1" @checked(old('remove_'.$field)) aria-label="{{ $format['label'] }} 삭제">
                                <span>삭제</span><span class="admin-site-icon-remove-pending">삭제 취소</span>
                            </label>
                        @endif
                    </div>
                    <small data-site-icon-filename aria-live="polite" hidden></small>
                </section>
            @endforeach
            </div>
            <button class="admin-settings-save">이미지 설정 저장</button>
    </form>
    @else
    <form class="admin-settings-form" method="post" action="{{ route('admin.settings.update', $section) }}">
        @csrf
        @method('put')
        @if ($section === 'management')
            <?php
                $features = [
                    'fan_post_view_boost_enabled' => ['팬포스트 조회수 자동 증가', '켜면 매분 공개된 팬포스트 중 하나의 조회수를 1~5 사이의 무작위 값만큼 올립니다. 대상 글이 없으면 아무 작업도 하지 않습니다.'],
                    'fan_post_auto_like_enabled' => ['팬포스트 자동 좋아요', '활성 더미 회원의 좋아요를 공개 팬포스트 추천 집계에 반영합니다. 하트 보상은 지급하지 않습니다.'],
                    'dummy_auto_vote_enabled' => ['더미 계정 자동투표', '활성 더미 계정 한 명과 활성 아이돌 또는 그룹 한 명을 각각 무작위로 골라 투표합니다. 하트가 부족하면 부족분만 지급하고 이력에 남깁니다.'],
                    'dummy_auto_create_enabled' => ['더미 회원 자동 생성', '매주 월요일 오전 4시(한국 시간)에 운영 관리용 더미 회원을 한 명 생성합니다. 일반 회원 통계에는 포함되지 않습니다.'],
                ];
            ?>
            @foreach ($features as $key => [$title, $description])
                <section class="admin-feature-card" aria-labelledby="{{ $key }}-title">
                    <div class="admin-feature-heading">
                        <div>
                            <h2 id="{{ $key }}-title">{{ $title }}</h2>
                            <p id="{{ $key }}-description">{{ $description }}</p>
                        </div>
                        <input type="hidden" name="{{ $key }}" value="0">
                        <input class="admin-feature-switch" type="checkbox" role="switch" name="{{ $key }}" value="1"
                               aria-labelledby="{{ $key }}-title" aria-describedby="{{ $key }}-description"
                               @checked((string) old($key, $settings[$key] ?? '0') === '1')>
                    </div>
                    @if ($key === 'fan_post_auto_like_enabled')
                        <div class="admin-feature-fields">
                            <label>실행 간격 (분)
                                <input type="number" name="fan_post_auto_like_interval_minutes" min="1" max="1440" required
                                       value="{{ old('fan_post_auto_like_interval_minutes', $settings['fan_post_auto_like_interval_minutes'] ?? '5') }}">
                            </label>
                        </div>
                    @elseif ($key === 'dummy_auto_vote_enabled')
                        <div class="admin-feature-fields">
                            <label>투표 간격 (분)
                                <input type="number" name="dummy_auto_vote_interval_minutes" min="1" max="1440" required
                                       value="{{ old('dummy_auto_vote_interval_minutes', $settings['dummy_auto_vote_interval_minutes'] ?? '5') }}">
                            </label>
                            <label>최소 투표 하트
                                <input type="number" name="dummy_auto_vote_min_hearts" min="1" max="100000" required
                                       value="{{ old('dummy_auto_vote_min_hearts', $settings['dummy_auto_vote_min_hearts'] ?? '10') }}">
                            </label>
                            <label>최대 투표 하트
                                <input type="number" name="dummy_auto_vote_max_hearts" min="1" max="100000" required
                                       value="{{ old('dummy_auto_vote_max_hearts', $settings['dummy_auto_vote_max_hearts'] ?? '50') }}">
                            </label>
                        </div>
                    @elseif ($key === 'dummy_auto_create_enabled' && $weeklyDummyCreations->isNotEmpty())
                        <h3>최근 자동 생성 내역</h3>
                        <ul>
                            @foreach ($weeklyDummyCreations as $creation)
                                <li>{{ $creation->week_start_date }} · {{ $creation->nickname }} ({{ $creation->member_code }}) · {{ $creation->created_at }}</li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
        @else
            <div class="admin-code-warning">추가한 코드는 사이트 전체 화면에 영향을 줄 수 있습니다.</div>
            <label>
                HEAD 추가 코드
                <textarea class="admin-code-input" name="head_code" rows="10">{{ old('head_code', $settings['head_code'] ?? '') }}</textarea>
            </label>
            <label>
                추가 CSS
                <textarea class="admin-code-input" name="custom_css" rows="12">{{ old('custom_css', $settings['custom_css'] ?? '') }}</textarea>
            </label>
            <label>
                BODY 종료 전 추가 스크립트
                <textarea class="admin-code-input" name="body_end_code" rows="10">{{ old('body_end_code', $settings['body_end_code'] ?? '') }}</textarea>
            </label>
        @endif

        <button class="admin-settings-save">설정 저장</button>
    </form>
    @endif
@endsection
