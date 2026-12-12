<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @php
        $publicSettings = \App\Support\SiteSettings::all();
        $pageSeo = $seo ?? [];
        $logicalRoute = \App\Support\PublicNavigation::logicalName(request());
        $isHomepage = $logicalRoute === 'home';
        $alternateUrls = $pageSeo['alternates'] ?? \App\Support\PublicNavigation::alternateUrls($logicalRoute ?? '', $pageSeo['canonical_query'] ?? []);
        $urlLocale = \App\Support\PublicNavigation::pageLocale(request());
        $usesLocalizedSeo = $urlLocale !== null || app()->getLocale() !== 'en';
        $localized = static fn (string $field) => $publicSettings[\App\Support\SiteSettings::localizedSeoKey(app()->getLocale(), $field)] ?? null;
        $firstText = static fn (array $values) => collect($values)->first(fn ($value) => is_string($value) && trim($value) !== '');
        $seoTitle = $firstText([$pageSeo['title'] ?? null, $usesLocalizedSeo ? $localized('site_title') : ($publicSettings['site_title'] ?? null), $usesLocalizedSeo ? null : ($publicSettings['social_title'] ?? null)]) ?? __('seo.title');
        // 상세 제목은 번역 원문을 사용하고 각 메타 태그에서 한 번만 이스케이프한다.
        // Inline Blade sections are escaped by startSection(); metadata uses raw text until output.
        $sectionTitle = $__env->hasSection('title')
            ? html_entity_decode($__env->yieldContent('title'), ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : $seoTitle;
        $seoTitle = isset(\App\Support\PublicNavigation::DETAIL_PATHS[$logicalRoute])
            ? trim($seoTitle)
            : trim($sectionTitle);
        // 일반 메타 설명은 사이트 설명을 우선하고, 기존 공통 SNS 설명은 빈 값의 호환 기본값으로만 사용한다.
        $configuredDescription = collect([$pageSeo['description'] ?? null, $usesLocalizedSeo ? $localized('site_description') : ($publicSettings['site_description'] ?? null), $usesLocalizedSeo ? null : ($publicSettings['social_description'] ?? null)])
            ->first(fn ($value) => is_string($value) && trim($value) !== '');
        $seoDescription = $configuredDescription ?? __('seo.description');
        $metaDescription = $seoDescription;
        $ogTitle = $seoTitle;
        $ogDescription = $seoDescription;
        if ($isHomepage) {
            $seoTitle = collect([$pageSeo['title'] ?? null, $usesLocalizedSeo ? $localized('site_title') : ($publicSettings['site_title'] ?? null), __('seo.title')])
                ->first(fn ($value) => is_string($value) && trim($value) !== '') ?? __('seo.title');
            $metaDescription = collect([$pageSeo['description'] ?? null, $usesLocalizedSeo ? $localized('site_description') : ($publicSettings['site_description'] ?? null), __('seo.homepage_description')])
                ->first(fn ($value) => is_string($value) && trim($value) !== '') ?? __('seo.homepage_description');
            // 공유 문구는 사이트 문구와 독립적으로 선택하며, 페이지 지정값은 OG에서도 항상 우선한다.
            $ogTitle = collect([$pageSeo['title'] ?? null, $usesLocalizedSeo ? $localized('social_title') : ($publicSettings['social_title'] ?? null), __('seo.title')])
                ->first(fn ($value) => is_string($value) && trim($value) !== '') ?? __('seo.title');
            $ogDescription = collect([$pageSeo['description'] ?? null, $usesLocalizedSeo ? $localized('social_description') : ($publicSettings['social_description'] ?? null), $usesLocalizedSeo ? __('seo.homepage_description') : __('seo.description')])
                ->first(fn ($value) => is_string($value) && trim($value) !== '') ?? __('seo.description');
        } else {
            $ogTitle = $firstText([$pageSeo['title'] ?? null, $usesLocalizedSeo ? $localized('social_title') : ($publicSettings['social_title'] ?? null), $seoTitle]) ?? $seoTitle;
            $ogDescription = $firstText([$pageSeo['description'] ?? null, $usesLocalizedSeo ? $localized('social_description') : ($publicSettings['social_description'] ?? null), $seoDescription]) ?? $seoDescription;
        }
        $keywords = $firstText([$pageSeo['keywords'] ?? null, $usesLocalizedSeo ? $localized('site_keywords') : null, $publicSettings['site_keywords'] ?? null]);
        $seoImage = $pageSeo['image'] ?? ($publicSettings['social_image_path'] ?? null);
        $seoImageUrl = \App\Support\ManagedImageStorage::publicUrl($seoImage);
        if (app()->isProduction()) {
            $seoImageUrl = preg_replace('/^http:/i', 'https:', $seoImageUrl);
        }
        $canonicalUrl = $alternateUrls[app()->getLocale()] ?? $pageSeo['url'] ?? request()->url();
        // Open Graph 언어 코드는 URL 언어와 일치시키고, x-default는 언어 대체 목록에서 제외한다.
        $ogLocale = \App\Support\PublicNavigation::OG_LOCALES[app()->getLocale()] ?? 'en_US';
        $authenticatedMember = request()->attributes->get('currentMember');
        $activityMember = request()->attributes->get('activityMember');
        $activityMemberIsAuthenticated = $authenticatedMember !== null && $activityMember !== null
            && (int) $authenticatedMember->idx === (int) $activityMember->idx
            && ! (bool) request()->attributes->get('randomDummyMode', false);
    @endphp
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="#ffffff">
    <meta name="default-image" content="{{ \App\Support\ManagedImageStorage::defaultUrl() }}">
    <title>{{ $seoTitle }}</title>
    @if($metaDescription)<meta name="description" content="{{ $metaDescription }}">@endif
    @if($keywords)<meta name="keywords" content="{{ $keywords }}">@endif
    @if($pageSeo['robots'] ?? null)<meta name="robots" content="{{ $pageSeo['robots'] }}">@endif
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <link rel="alternate" type="application/rss+xml" title="IdolRanking RSS" href="{{ rtrim(config('app.url'), '/').route('rss', absolute: false) }}">
    @foreach ($alternateUrls as $language => $alternateUrl)
        <link rel="alternate" hreflang="{{ $language }}" href="{{ $alternateUrl }}">
    @endforeach
    <meta property="og:type" content="{{ $pageSeo['type'] ?? 'website' }}">
    <meta property="og:locale" content="{{ $ogLocale }}">
    @foreach (array_keys($alternateUrls) as $alternateLocale)
        @if ($alternateLocale !== 'x-default' && $alternateLocale !== app()->getLocale())
            <meta property="og:locale:alternate" content="{{ \App\Support\PublicNavigation::OG_LOCALES[$alternateLocale] }}">
        @endif
    @endforeach
    <meta property="og:title" content="{{ $ogTitle }}">
    @if($ogDescription)<meta property="og:description" content="{{ $ogDescription }}">@endif
    <meta property="og:image" content="{{ $seoImageUrl }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $ogTitle }}">
    @if($ogDescription)<meta name="twitter:description" content="{{ $ogDescription }}">@endif
    <meta name="twitter:image" content="{{ $seoImageUrl }}">
    @if(!str_contains(strtolower($pageSeo['robots'] ?? ''), 'noindex'))
        <x-structured-data :data="$structuredData ?? match (true) {
            $isHomepage => \App\Support\StructuredData::homepage($seoTitle, $metaDescription, $canonicalUrl),
            request()->routeIs('fan-posts.index') => \App\Support\StructuredData::fanPostCollection($seoTitle, $metaDescription, $canonicalUrl),
            default => null,
        }" />
    @endif
    <link rel="icon" href="{{ \App\Support\SiteIcons::url(($publicSettings['favicon_path'] ?? null) ?: 'favicon.ico') }}">
    @if ($publicSettings['apple_touch_icon_path'] ?? null)
        <link rel="apple-touch-icon" sizes="180x180" href="{{ \App\Support\SiteIcons::url($publicSettings['apple_touch_icon_path']) }}">
    @endif
    @if (\App\Support\SiteIcons::manifestIcons($publicSettings))
        <link rel="manifest" href="{{ route('site.manifest', absolute: false) }}">
    @endif
    {!! $publicSettings['head_code'] ?? '' !!}
    @if($publicSettings['custom_css'] ?? null)<style>{!! $publicSettings['custom_css'] !!}</style>@endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        window.idolRankingT = (key, values = {}) => {
            let message = window.idolRankingMessages?.[key] ?? key;
            Object.entries(values).forEach(([name, value]) => { message = message.replaceAll(`:${name}`, String(value)); });
            return message;
        };
        window.idolRankingMessages = @json(__('js'));
    </script>
</head>
<body data-activity-member-is-authenticated="{{ $activityMemberIsAuthenticated ? 'true' : 'false' }}">
    @if (request()->hasSession() && request()->session()->has('impersonator_member_idx') && $authenticatedMember)
        <div role="status" style="padding:12px;text-align:center;background:#fff3cd;color:#332701">
            현재 {{ $authenticatedMember->nickname }} 회원으로 로그인 중입니다.
            <form method="post" action="{{ route('impersonation.end') }}" style="display:inline">@csrf<button type="submit">관리자로 돌아가기</button></form>
        </div>
    @endif
    <svg class="icon-definitions" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <defs>
            <symbol id="icon-heart" viewBox="0 0 24 24">
                <path fill="currentColor" d="M12 21s-9-5.7-9-12a5 5 0 0 1 9-3 5 5 0 0 1 9 3c0 6.3-9 12-9 12Z"/>
            </symbol>
            <symbol id="icon-eye" viewBox="0 0 24 24">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" fill="none" stroke="currentColor" stroke-width="2"/>
                <circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="2"/>
            </symbol>
            <symbol id="icon-recommend" viewBox="0 0 24 24">
                <path fill="currentColor" d="M2 10h4v12H2zm6 0 5-8c2 0 3 1 2.5 3L14 9h5a3 3 0 0 1 3 3l-2 8a2 2 0 0 1-2 2H8Z"/>
            </symbol>
            <symbol id="icon-comment" viewBox="0 0 24 24">
                <path fill="currentColor" d="M12 2C6 2 2 5.7 2 10.5c0 2.8 1.4 5.1 4 6.7L4 22l6-3h2c6 0 10-3.7 10-8.5S18 2 12 2Z"/>
                <circle cx="7" cy="10" r="1" fill="white"/><circle cx="12" cy="10" r="1" fill="white"/><circle cx="17" cy="10" r="1" fill="white"/>
            </symbol>
            <symbol id="icon-calendar-check" viewBox="0 0 24 24">
                <path d="M8 2v4M16 2v4M3 10h18"/><rect x="3" y="4" width="18" height="18" rx="2"/><path d="m9 16 2 2 4-4"/>
            </symbol>
            <symbol id="icon-play-circle" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10"/><path d="m10 8 6 4-6 4z"/>
            </symbol>
            <symbol id="icon-image-plus" viewBox="0 0 24 24">
                <path d="M16 5h6M19 2v6"/><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3-3L5 21"/>
            </symbol>
            <symbol id="icon-message-circle" viewBox="0 0 24 24">
                <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>
            </symbol>
            <symbol id="icon-thumbs-up" viewBox="0 0 24 24">
                <path d="M7 10v12M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h3l3.5-6.5a2 2 0 0 1 4 0v.5Z"/>
            </symbol>
            <symbol id="icon-user-plus" viewBox="0 0 24 24">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>
            </symbol>
            <symbol id="icon-users" viewBox="0 0 24 24">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
            </symbol>
        </defs>
    </svg>
    <a class="skip-link" href="#main-content">{{ __('ui.skip_to_content') }}</a>
    @include('partials.header')
    <main id="main-content" class="page-width main-content">
        @yield('content')
    </main>
    @production
        @unless(request()->routeIs('register', 'password.*', 'auth.*') || View::hasSection('omit-public-ads'))
            <div class="page-width public-footer-ad">
                <x-idol-detail-horizontal-ad />
            </div>
            @push('public-ads')
                @include('partials.adsense')
            @endpush
        @endunless
    @endproduction
    @include('partials.footer')
    <button class="back-to-top" type="button" aria-label="{{ __('ui.back_to_top') }}" data-back-to-top hidden>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 14 7-7 7 7"/></svg>
    </button>
    @php
        $voteMember = request()->attributes->get('activityMember') ?? request()->attributes->get('currentMember');
        $voteActor = request()->attributes->get('currentMember');
        $voteSignedIn = request()->attributes->get('currentMember') !== null || session()->has('member_idx');
        $randomDummyMode = (bool) request()->attributes->get('randomDummyMode', false);
        $randomDummyVoteMode = ($voteActor !== null && (int) $voteActor->member_level === 10
            && (int) $voteActor->is_dummy === 0)
            && ($randomDummyMode || (bool) request()->attributes->get('activityDummyMode', false));
    @endphp
    <x-heart-vote-modal :my-hearts="$randomDummyVoteMode ? 0 : ($voteMember?->heart_balance ?? 12540)" :signed-in="$voteSignedIn" :random-dummy-mode="$randomDummyVoteMode" />
    <x-sign-in-modal />
    <x-idol-image-report-modal />
    <x-global-notification />
    @if (session('withdrawal_complete'))
        <x-confirmation-dialog id="withdrawal-complete-dialog" title-id="withdrawal-complete-title" description-id="withdrawal-complete-message">
            <h2 id="withdrawal-complete-title">{{ __('fan_garden.alert_title') }}</h2>
            <p id="withdrawal-complete-message">{{ session('withdrawal_complete') }}</p>
            <form method="dialog" class="drawer-logout-actions">
                <button type="submit">{{ __('quiz.confirm_answer') }}</button>
            </form>
        </x-confirmation-dialog>
        <script>document.getElementById('withdrawal-complete-dialog').showModal();</script>
    @endif
    {!! $publicSettings['body_end_code'] ?? '' !!}
    @stack('public-ads')
</body>
</html>
