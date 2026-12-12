<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminFanGardenFlowerProductController;
use App\Http\Controllers\AdminFanGardenSeedProductController;
use App\Http\Controllers\Admin\ScrapingController as AdminScrapingController;
use App\Http\Controllers\Admin\InstagramSettingsController as AdminInstagramSettingsController;
use App\Http\Controllers\Admin\YoutubeSettingsController as AdminYoutubeSettingsController;
use Illuminate\Http\Request;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\IdolController;
use App\Http\Controllers\FanPostController;
use App\Http\Controllers\MyPageController;
use App\Http\Controllers\AccountWithdrawalController;
use App\Http\Controllers\MemberFanPostController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\IdolRegistrationRequestController;
use App\Http\Controllers\HeartVoteController;
use App\Http\Controllers\PublicFanPostController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\RssController;
use App\Http\Controllers\SiteManifestController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\GetHeartsController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\QuizController;
use App\Http\Middleware\EnsureQuizzesEnabled;
use App\Http\Controllers\IdolProfileImageReportController;
use App\Http\Middleware\RequireMember;
use App\Http\Middleware\RequireAdmin;
use App\Http\Controllers\Admin\IdolRegistrationRequestController as AdminIdolRegistrationRequestController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FanPostReportController as AdminFanPostReportController;
use App\Http\Controllers\Admin\FanPostCommentReportController as AdminFanPostCommentReportController;
use App\Http\Controllers\Admin\IdolProfileImageReportController as AdminIdolProfileImageReportController;
use App\Http\Controllers\Admin\IdolController as AdminIdolController;
use App\Http\Controllers\Admin\MemberController as AdminMemberController;
use App\Http\Controllers\Admin\ActivityLogController as AdminActivityLogController;
use App\Http\Controllers\Admin\HeartController as AdminHeartController;
use App\Http\Controllers\Admin\RestrictedNicknameController as AdminRestrictedNicknameController;
use App\Http\Controllers\Admin\IpAccessController as AdminIpAccessController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\LegalDocumentController as AdminLegalDocumentController;
use App\Http\Controllers\Admin\FanPostController as AdminFanPostController;
use App\Http\Controllers\Admin\FanPostDistributionController as AdminFanPostDistributionController;
use App\Http\Controllers\Admin\MemberAccessLogController as AdminMemberAccessLogController;
use App\Http\Controllers\Admin\PartnerBannerController as AdminPartnerBannerController;
use App\Http\Controllers\Admin\ActingDummyMemberController;
use App\Support\PublicRanking;
use App\Support\PublicFanPostList;
use App\Support\PublicNavigation;

Route::post('/language', [LocaleController::class, 'update'])->name('language.update');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/rss.xml', RssController::class)->name('rss');
Route::get('/site.webmanifest', SiteManifestController::class)->name('site.manifest');

$home = function (Request $request, PublicFanPostList $fanPosts) {
    $fanPostSort = $request->query('sort');
    if (!in_array($fanPostSort, PublicFanPostList::SORTS, true)) {
        $fanPostSort = 'latest';
    }
    $pageNumber = 1;
    $offset = 0;
    $remaining = null;
    if ($request->query('fan_posts_page') !== null) {
        $pageNumber = filter_var($request->query('fan_posts_page'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 2, 'max_range' => 1 + PublicFanPostList::HOME_ADDITIONAL_LIMIT],
        ]);
        $token = $request->query('fan_posts_window');
        abort_unless($pageNumber !== false && is_string($token) && strlen($token) <= 4096, 422);
        try {
            $window = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Illuminate\Contracts\Encryption\DecryptException | \JsonException) {
            abort(422);
        }
        abort_unless(($window['sort'] ?? null) === $fanPostSort && ($window['page'] ?? null) === $pageNumber, 422);
        $offset = $window['loaded'];
        $remaining = $window['remaining'];
    }
    [$posts, $remaining] = $fanPosts->homepageBatch($fanPostSort, $remaining);
    $loaded = $offset + count($posts);
    $nextFanPostPage = $remaining !== [] && $pageNumber <= PublicFanPostList::HOME_ADDITIONAL_LIMIT ? $pageNumber + 1 : null;
    $fanPostWindow = $nextFanPostPage === null ? null : \Illuminate\Support\Facades\Crypt::encryptString(json_encode([
        'sort' => $fanPostSort, 'page' => $nextFanPostPage, 'loaded' => $loaded, 'remaining' => $remaining,
    ], JSON_THROW_ON_ERROR));
    $moreFanPostsUrl = $remaining === [] ? null : route('fan-posts.index', [
        'sort' => $fanPostSort,
        'page' => intdiv($loaded, PublicFanPostList::LISTING_PER_PAGE) + 1,
    ]);
    if ($request->query('fan_posts_page') !== null) {
        return response()->json([
            'html' => view('components.fan-post-cards', [
                'posts' => $posts,
                'detailQuery' => ['list' => 'all', 'sort' => $fanPostSort],
                'detailOffset' => $offset,
            ])->render(),
            'next' => $nextFanPostPage,
            'window' => $fanPostWindow,
            'moreUrl' => $moreFanPostsUrl,
        ]);
    }
    $rankings = app(PublicRanking::class);
    $publicRankings = collect(['boy', 'girl', 'boy-group', 'girl-group'])
        ->mapWithKeys(fn ($category) => [$category => $rankings->category($category)])->all();
    return view('home', [
        'publicRankings' => $publicRankings,
        'posts' => $posts,
        'nextFanPostPage' => $nextFanPostPage,
        'fanPostWindow' => $fanPostWindow,
        'moreFanPostsUrl' => $moreFanPostsUrl,
        'fanPostSort' => $fanPostSort,
    ]);
};

Route::get('/', $home)->name('home');

Route::get('/privacy', fn () => view('legal.privacy', [
    ...\App\Support\LegalDocuments::document('privacy', app()->getLocale()),
    'seo' => [
        'title' => __('legal.privacy_seo_title'),
        'description' => __('legal.privacy_seo_description'),
        'url' => route('privacy'),
    ],
]))->name('privacy');

Route::get('/terms', fn () => view('legal.terms', [
    ...\App\Support\LegalDocuments::document('terms', app()->getLocale()),
    'seo' => [
        'title' => __('legal.terms_seo_title'),
        'description' => __('legal.terms_seo_description'),
        'url' => route('terms'),
    ],
]))->name('terms');

Route::get('/idol/{idx}', [IdolController::class, 'legacy'])->whereNumber('idx')->name('idol.legacy');
foreach (PublicNavigation::DETAIL_PATHS as $name => $path) {
    Route::get('/'.$path.'/{slug}', [IdolController::class, 'show'])
        ->where('slug', PublicNavigation::SLUG_PATTERN)->name($name);
}
Route::post('/idol/{idx}/profile-image/report', [IdolProfileImageReportController::class, 'store'])
    ->middleware(RequireMember::class)->whereNumber('idx')->name('idol.profile-image.report');
Route::patch('/idol/{idx}/representative-image', [AdminFanPostController::class, 'excludeCurrentCover'])
    ->whereNumber('idx')->name('idol.representative-image.exclude');
Route::get('/fan-posts', PublicFanPostController::class)->name('fan-posts.index');
Route::get('/search', SearchController::class)->name('search');
Route::get('/get-hearts', GetHeartsController::class)->name('get-hearts');
Route::post('/ads/rewarded/participations', [GetHeartsController::class, 'startRewardedAd'])->middleware(RequireMember::class)->name('ads.rewarded.start');
Route::post('/ads/rewarded/rewards', [GetHeartsController::class, 'finishRewardedAd'])->middleware(RequireMember::class)->name('ads.rewarded.reward');
Route::post('/ads/rewarded/releases', [GetHeartsController::class, 'releaseRewardedAd'])->middleware(RequireMember::class)->name('ads.rewarded.release');
Route::get('/fan-garden', \App\Http\Controllers\FanGardenController::class)->name('fan-garden.index');
Route::get('/fan-garden/discover/random', [\App\Http\Controllers\FanGardenController::class, 'random'])->name('fan-garden.random');
Route::post('/fan-garden/shop/purchase', [\App\Http\Controllers\FanGardenController::class, 'purchase'])->name('fan-garden.purchase');
Route::get('/fan-garden/shop/stock', [\App\Http\Controllers\FanGardenController::class, 'shopStock'])->name('fan-garden.shop.stock');
Route::get('/fan-garden/{member_code}', [\App\Http\Controllers\FanGardenController::class, 'show'])->whereAlphaNumeric('member_code')->name('fan-garden.show');
Route::delete('/fan-garden/{member_code}/visitors/{visit}', [\App\Http\Controllers\FanGardenController::class, 'deleteVisitor'])->whereAlphaNumeric('member_code')->whereNumber('visit')->name('fan-garden.visitors.destroy');
Route::put('/fan-garden/{member_code}', [\App\Http\Controllers\FanGardenController::class, 'save'])->whereAlphaNumeric('member_code')->name('fan-garden.save');
Route::post('/fan-garden/{member_code}/plant', [\App\Http\Controllers\FanGardenController::class, 'plant'])->whereAlphaNumeric('member_code')->name('fan-garden.plant');
Route::put('/fan-garden/{member_code}/flower-nickname', [\App\Http\Controllers\FanGardenController::class, 'nickname'])->whereAlphaNumeric('member_code')->name('fan-garden.nickname');
Route::put('/fan-garden/{member_code}/title', [\App\Http\Controllers\FanGardenController::class, 'title'])->whereAlphaNumeric('member_code')->name('fan-garden.title');
Route::put('/fan-garden/{member_code}/description', [\App\Http\Controllers\FanGardenController::class, 'description'])->whereAlphaNumeric('member_code')->name('fan-garden.description');
Route::post('/fan-garden/{member_code}/guestbook', [\App\Http\Controllers\FanGardenController::class, 'writeGuestbook'])->whereAlphaNumeric('member_code')->name('fan-garden.guestbook.store');
Route::delete('/fan-garden/{member_code}/guestbook/{entry}', [\App\Http\Controllers\FanGardenController::class, 'deleteGuestbook'])->whereAlphaNumeric('member_code')->whereNumber('entry')->name('fan-garden.guestbook.destroy');
Route::delete('/fan-garden/{member_code}/guestbook/{entry}/suspend', [\App\Http\Controllers\FanGardenController::class, 'suspendGuestbookAuthor'])->middleware(RequireAdmin::class)->whereAlphaNumeric('member_code')->whereNumber('entry')->name('fan-garden.guestbook.suspend');
Route::post('/fan-garden/{member_code}/guestbook/{entry}/report', [\App\Http\Controllers\FanGardenController::class, 'reportGuestbook'])->whereAlphaNumeric('member_code')->whereNumber('entry')->name('fan-garden.guestbook.report');
Route::get('/attendance', fn () => redirect()->to(route('my-page', ['tab' => 'attendance']).'#my-page-lower-tabs'))->name('attendance');
Route::middleware(EnsureQuizzesEnabled::class)->group(function (): void {
    Route::get('/quizzes', [QuizController::class, 'index'])->name('quizzes.index');
    Route::get('/quizzes/create', [QuizController::class, 'create'])->middleware(RequireMember::class)->name('quizzes.create');
    Route::post('/quizzes', [QuizController::class, 'store'])->middleware(RequireMember::class)->name('quizzes.store');
    Route::get('/quizzes/{idx}/edit', [QuizController::class, 'edit'])->middleware(RequireMember::class)->whereNumber('idx')->name('quizzes.edit');
    Route::put('/quizzes/{idx}', [QuizController::class, 'update'])->middleware(RequireMember::class)->whereNumber('idx')->name('quizzes.update');
    Route::delete('/quizzes/{idx}', [QuizController::class, 'destroy'])->middleware(RequireMember::class)->whereNumber('idx')->name('quizzes.destroy');
    Route::post('/quizzes/{idx}/like', [QuizController::class, 'toggleLike'])->middleware(RequireMember::class)->whereNumber('idx')->name('quizzes.like');
    Route::get('/quizzes/{idx}', [QuizController::class, 'show'])->whereNumber('idx')->name('quizzes.show');
    Route::post('/quizzes/{idx}/translation', [QuizController::class, 'translation'])
        ->middleware('throttle:public-translations')->whereNumber('idx')->name('quizzes.translation');
    Route::post('/quizzes/{idx}/answer', [QuizController::class, 'answer'])->middleware(RequireMember::class)
        ->whereNumber('idx')->name('quizzes.answer');
});
Route::get('/attendance/{idx}/translation', [AttendanceController::class, 'translation'])
    ->whereNumber('idx')->middleware('throttle:public-translations')->name('attendance.translation');
Route::get('/partner-banners/{idx}/click', [GetHeartsController::class, 'clickPartnerBanner'])
    ->whereNumber('idx')->name('partner-banners.click');
Route::post('/get-hearts/daily-check-in', [GetHeartsController::class, 'claimDailyCheckIn'])
    ->middleware(RequireMember::class)->name('get-hearts.daily-check-in');
Route::post('/get-hearts/partner-banners/{idx}/claim', [GetHeartsController::class, 'claimPartnerBanner'])
    ->whereNumber('idx')->middleware(RequireMember::class)->name('get-hearts.partner-banners.claim');
Route::get('/fan-post/{idx}', [FanPostController::class, 'legacyShow'])->whereNumber('idx')->name('fan-post.legacy');
Route::get('/fan-post/{code}', [FanPostController::class, 'show'])->where('code', '[A-Za-z0-9]{12}')->name('fan-post.show');
Route::get('/fan-post/{idx}/translation', [FanPostController::class, 'translation'])
    ->whereNumber('idx')->middleware('throttle:public-translations')->name('fan-post.translation');
Route::get('/fan-post/{idx}/comments/{commentIdx}/translation', [FanPostController::class, 'commentTranslation'])
    ->whereNumber('idx')->whereNumber('commentIdx')->middleware('throttle:public-translations')->name('fan-post.comments.translation');
Route::get('/fan-post/create', [FanPostController::class, 'create'])
    ->middleware(RequireMember::class)->name('fan-post.create');
Route::get('/fan-post/create/idols', [FanPostController::class, 'idolsForCategory'])
    ->middleware(RequireMember::class)->name('fan-post.create.idols');
Route::get('/fan-post', fn () => redirect()->route('fan-posts.index'));
Route::post('/fan-post', [FanPostController::class, 'store'])
    ->middleware(RequireMember::class)->name('fan-post.store');
Route::get('/idol-registration/request', [IdolRegistrationRequestController::class, 'create'])
    ->middleware(RequireMember::class)->name('idol-registration.create');
Route::get('/idol-registration/duplicates', [IdolRegistrationRequestController::class, 'duplicateSearch'])
    ->middleware(RequireMember::class)->name('idol-registration.duplicates');
Route::get('/idol-registration/groups', [IdolRegistrationRequestController::class, 'groupSearch'])
    ->middleware(RequireMember::class)->name('idol-registration.groups');
Route::post('/idol-registration/request', [IdolRegistrationRequestController::class, 'store'])
    ->middleware(RequireMember::class)->name('idol-registration.store');
Route::get('/fan-post/{idx}/edit', [FanPostController::class, 'edit'])
    ->middleware(RequireMember::class)->whereNumber('idx')->name('fan-post.edit');
Route::put('/fan-post/{idx}', [FanPostController::class, 'update'])
    ->middleware(RequireMember::class)->whereNumber('idx')->name('fan-post.update');
Route::delete('/fan-post/{idx}', [FanPostController::class, 'destroy'])
    ->middleware(RequireMember::class)->whereNumber('idx')->name('fan-post.destroy');
Route::get('/fan-post/{idx}/edit', [FanPostController::class, 'edit'])
    ->middleware(RequireMember::class)->whereNumber('idx')->name('fan-post.edit');
Route::put('/fan-post/{idx}', [FanPostController::class, 'update'])
    ->middleware(RequireMember::class)->whereNumber('idx')->name('fan-post.update');
Route::post('/fan-post/{idx}/recommendation', [FanPostController::class, 'toggleRecommendation'])
    ->middleware(RequireMember::class)->whereNumber('idx')->name('fan-post.recommendation');
Route::post('/fan-post/{idx}/report', [FanPostController::class, 'report'])
    ->middleware(RequireMember::class)->whereNumber('idx')->name('fan-post.report');
Route::post('/fan-post/{idx}/comments/{commentIdx}/report', [FanPostController::class, 'reportComment'])
    ->middleware(RequireMember::class)->whereNumber('idx')->whereNumber('commentIdx')->name('fan-post.comments.report');
Route::post('/fan-post/{idx}/comments', [FanPostController::class, 'storeComment'])
    ->middleware(RequireMember::class)->whereNumber('idx')->name('fan-post.comments.store');
Route::delete('/fan-post/{idx}/comments/{commentIdx}', [FanPostController::class, 'destroyComment'])
    ->middleware(RequireMember::class)->whereNumber('idx')->whereNumber('commentIdx')->name('fan-post.comments.destroy');
Route::delete('/fan-post/{idx}/comments/{commentIdx}/suspend', [FanPostController::class, 'suspendCommentAuthor'])
    ->middleware(RequireAdmin::class)->whereNumber('idx')->whereNumber('commentIdx')->name('fan-post.comments.suspend');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register/email-verification/send', [AuthController::class, 'sendVerificationCode'])
    ->name('register.verification.send');
Route::post('/register/email-verification/verify', [AuthController::class, 'verifyEmailCode'])
    ->name('register.verification.verify');
Route::post('/register/email-verification/reset', [AuthController::class, 'resetEmailVerification'])
    ->name('register.verification.reset');
Route::post('/register', [AuthController::class, 'register'])->name('register.store');
Route::post('/login', [AuthController::class, 'login'])->name('login');
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
Route::get('/auth/google/complete', [GoogleAuthController::class, 'showCompletion'])->name('auth.google.complete');
Route::post('/auth/google/complete', [GoogleAuthController::class, 'complete'])->name('auth.google.complete.store');
Route::post('/logout', [AuthController::class, 'logout'])->middleware(RequireMember::class)->name('logout');
Route::post('/impersonation/end', [\App\Http\Controllers\Admin\MemberSessionController::class, 'end'])
    ->middleware(RequireMember::class)->name('impersonation.end');
Route::post('/votes', [HeartVoteController::class, 'store'])
    ->middleware(RequireMember::class)->name('votes.store');
Route::view('/forgot-password', 'auth.forgot-password')->name('password.forgot');
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->name('password.email');
Route::get('/reset-password', [PasswordResetController::class, 'show'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
Route::get('/my-page', [MyPageController::class, 'show'])->middleware(RequireMember::class)->name('my-page');
Route::post('/my-page/withdraw', [AccountWithdrawalController::class, 'store'])
    ->middleware([RequireMember::class, 'throttle:change-password'])->name('my-page.withdraw');
Route::get('/my-page/withdraw/google', [GoogleAuthController::class, 'withdrawalRedirect'])
    ->middleware(RequireMember::class)->name('my-page.withdraw.google');
Route::get('/my-page/favorite-idols/search', [MyPageController::class, 'favoriteIdolSearch'])
    ->middleware(RequireMember::class)->name('my-page.favorite-idols.search');
Route::get('/my-page/favorite-idols', [MyPageController::class, 'favoriteIdolSlots'])
    ->middleware(RequireMember::class)->name('my-page.favorite-idols.slots');
Route::put('/my-page/favorite-idols', [MyPageController::class, 'updateFavorites'])
    ->middleware(RequireMember::class)->name('my-page.favorite-idols.update');
Route::get('/my-page/heart-history', [MyPageController::class, 'heartHistory'])
    ->middleware(RequireMember::class)->name('my-page.heart-history');
Route::get('/my-page/fan-posts', [MemberFanPostController::class, 'mine'])
    ->middleware(RequireMember::class)->name('my-page.fan-posts');
Route::get('/member/{member_code}/fan-posts', [MemberFanPostController::class, 'show'])
    ->name('member.fan-posts');
Route::post('/my-page/password', [MyPageController::class, 'changePassword'])
    ->middleware([RequireMember::class, 'throttle:change-password'])->name('my-page.password');
Route::put('/my-page/profile', [MyPageController::class, 'updateProfile'])
    ->middleware(RequireMember::class)->name('my-page.profile');
Route::post('/my-page/nickname/check', [MyPageController::class, 'checkNickname'])
    ->middleware(RequireMember::class)->name('my-page.nickname.check');

foreach (['idol', 'group'] as $type) {
    Route::get('/'.PublicNavigation::PATHS['ranking.'.$type], RankingController::class)
        ->defaults('type', $type)->name('ranking.'.$type);
}

if (config('locales.prefixed_public_urls')) {
    foreach (PublicNavigation::PATHS + PublicNavigation::DETAIL_PATHS as $name => $path) {
        $detail = isset(PublicNavigation::DETAIL_PATHS[$name]);
        $alias = Route::get('/ko'.($path === '' ? '' : '/'.$path).($detail ? '/{slug}' : ''),
            function (Request $request, ?string $slug = null) use ($name) {
                if ($slug !== null) {
                    $type = $name === 'group.show' ? 'group' : 'individual';
                    abort_if($type === 'individual' && ctype_digit($slug), 404);
                    abort_unless(DB::table('idols')->where('slug', $slug)
                        ->where('type', $type)->where('status', 'active')->exists(), 404);
                }

                $target = PublicNavigation::url($name, $slug === null ? [] : ['slug' => $slug], PublicNavigation::DEFAULT_LOCALE);
                $query = (string) $request->server('QUERY_STRING');

                return redirect()->to($target.($query === '' ? '' : '?'.$query), 301);
            })->name('legacy.ko.'.$name);
        if ($detail) {
            $alias->where('slug', PublicNavigation::SLUG_PATTERN);
        }
    }

    foreach (PublicNavigation::PREFIXES as $locale => $prefix) {
        if ($prefix === '') {
            continue;
        }

        Route::get('/'.$prefix, $home)->name(PublicNavigation::routeName('home', $locale));
        foreach (PublicNavigation::DETAIL_PATHS as $name => $path) {
            Route::get('/'.$prefix.'/'.$path.'/{slug}', [IdolController::class, 'show'])
                ->where('slug', PublicNavigation::SLUG_PATTERN)->name(PublicNavigation::routeName($name, $locale));
        }
        foreach (['idol', 'group'] as $type) {
            $name = 'ranking.'.$type;
            Route::get('/'.$prefix.'/'.PublicNavigation::PATHS[$name], RankingController::class)
                ->defaults('type', $type)->name(PublicNavigation::routeName($name, $locale));
        }
    }
}

foreach ([
    'boy' => ['ranking.idol', 'boy'],
    'girl' => ['ranking.idol', 'girl'],
    'boy-group' => ['ranking.group', 'boy'],
    'girl-group' => ['ranking.group', 'girl'],
] as $oldCategory => [$routeName, $gender]) {
    Route::get('/ranking/'.$oldCategory, function (Request $request) use ($routeName, $gender) {
        $parameters = ['gender' => $gender];
        if (is_string($request->query('month'))) $parameters['month'] = $request->query('month');
        return redirect()->route($routeName, $parameters, 301);
    })->name('ranking.'.$oldCategory);
}

Route::prefix('admin')->name('admin.')->middleware(RequireAdmin::class)->group(function () {
    Route::post('/members/{idx}/hearts', [\App\Http\Controllers\Admin\MemberSessionController::class, 'hearts'])->whereNumber('idx')->name('members.hearts');
    Route::post('/members/{idx}/impersonate', [\App\Http\Controllers\Admin\MemberSessionController::class, 'start'])->whereNumber('idx')->name('members.impersonate');
    Route::get('/fan-garden-sales', \App\Http\Controllers\Admin\FanGardenSalesController::class)->name('fan-garden-sales.index');
    Route::get('/fan-garden-settings', [\App\Http\Controllers\AdminFanGardenSettingsController::class, 'edit'])->name('fan-garden-settings.edit');
    Route::put('/fan-garden-settings', [\App\Http\Controllers\AdminFanGardenSettingsController::class, 'update'])->name('fan-garden-settings.update');
    Route::post('/fan-garden-sales/{idx}/refund', [\App\Http\Controllers\Admin\FanGardenSalesController::class, 'refund'])->whereNumber('idx')->name('fan-garden-sales.refund');
    Route::post('/garden-product-translations', \App\Http\Controllers\AdminFanGardenProductTranslationController::class)
        ->middleware('throttle:garden-product-translations')->name('garden-product-translations.generate');
    Route::post('/idol-profile-translations', \App\Http\Controllers\Admin\IdolProfileTranslationController::class)
        ->middleware('throttle:idol-profile-translations')->name('idol-profile-translations.generate');
    Route::prefix('welcome-items')->name('welcome-items.')->controller(\App\Http\Controllers\AdminFanGardenProductController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::patch('/{idx}', 'update')->whereNumber('idx')->name('update');
        Route::post('/{idx}/image', 'updateImage')->whereNumber('idx')->name('image.update');
        Route::patch('/{idx}/grant', 'updateWelcomeGrant')->whereNumber('idx')->name('grant.update');
        Route::post('/{idx}/test-grant', 'testWelcomeGrant')->whereNumber('idx')->name('grant.test');
    });
    Route::prefix('products')->name('products.')->controller(\App\Http\Controllers\AdminFanGardenProductController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/{idx}/copy', 'copy')->whereNumber('idx')->name('copy');
        Route::patch('/{idx}', 'update')->whereNumber('idx')->name('update');
        Route::post('/{idx}/image', 'updateImage')->whereNumber('idx')->name('image.update');
        Route::delete('/{idx}', 'destroy')->whereNumber('idx')->name('destroy');
    });
    Route::get('/growth-settings', [\App\Http\Controllers\AdminFanGardenGrowthSettingsController::class, 'edit'])->name('growth-settings.edit');
    Route::put('/growth-settings', [\App\Http\Controllers\AdminFanGardenGrowthSettingsController::class, 'update'])->name('growth-settings.update');
    Route::prefix('seed-products')->name('seed-products.')->controller(AdminFanGardenSeedProductController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::patch('/{idx}', 'update')->whereNumber('idx')->name('update');
        Route::post('/{idx}/image', 'updateImage')->whereNumber('idx')->name('image.update');
        Route::put('/{idx}/flower-weights', 'updateWeights')->whereNumber('idx')->name('flower-weights.update');
    });
    Route::prefix('flower-products')->name('flower-products.')->controller(AdminFanGardenFlowerProductController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/{idx}/copy', 'copy')->whereNumber('idx')->name('copy');
        Route::patch('/{idx}', 'update')->whereNumber('idx')->name('update');
        Route::post('/{idx}/images/{stage}', 'updateImage')->whereNumber(['idx', 'stage'])->name('images.update');
        Route::delete('/{idx}/images/{stage}', 'deleteImage')->whereNumber(['idx', 'stage'])->name('images.destroy');
    });
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::delete('/attendance/{idx}', [AttendanceController::class, 'destroy'])->whereNumber('idx')->name('attendance.destroy');
    Route::delete('/attendance/{idx}/suspend', [AttendanceController::class, 'destroy'])->whereNumber('idx')->name('attendance.suspend');
    Route::get('/', AdminDashboardController::class)->name('index');
    Route::post('/acting-dummy-member', [ActingDummyMemberController::class, 'update'])->name('acting-dummy-member');
    Route::post('/acting-dummy-mode', [ActingDummyMemberController::class, 'toggleActivityMode'])->name('acting-dummy-mode');
    Route::post('/random-dummy-mode', [ActingDummyMemberController::class, 'toggleRandom'])->name('random-dummy-mode');
    Route::get('/idol-requests', AdminIdolRegistrationRequestController::class)->name('idol-requests.index');
    Route::get('/idol-requests/{idx}', [AdminIdolRegistrationRequestController::class, 'show'])->whereNumber('idx')->name('idol-requests.show');
    Route::post('/idol-requests/{idx}/save', [AdminIdolRegistrationRequestController::class, 'save'])->whereNumber('idx')->name('idol-requests.save');
    Route::post('/idol-requests/{idx}/approve', [AdminIdolRegistrationRequestController::class, 'approve'])->whereNumber('idx')->name('idol-requests.approve');
    Route::post('/idol-requests/{idx}/reject', [AdminIdolRegistrationRequestController::class, 'reject'])->whereNumber('idx')->name('idol-requests.reject');
    Route::get('/fan-post-reports', [AdminFanPostReportController::class, 'index'])->name('fan-post-reports.index');
    Route::patch('/fan-post-reports/{idx}/status', [AdminFanPostReportController::class, 'updateStatus'])->whereNumber('idx')->name('fan-post-reports.status');
    Route::get('/fan-post-comment-reports', [AdminFanPostCommentReportController::class, 'index'])->name('fan-post-comment-reports.index');
    Route::patch('/fan-post-comment-reports/{idx}/status', [AdminFanPostCommentReportController::class, 'updateStatus'])->whereNumber('idx')->name('fan-post-comment-reports.status');
    Route::patch('/fan-post-comments/{idx}/visibility', [AdminFanPostCommentReportController::class, 'hideComment'])->whereNumber('idx')->name('fan-post-comments.visibility');
    Route::patch('/fan-post-comments/{idx}/restore', [AdminFanPostCommentReportController::class, 'restoreComment'])->whereNumber('idx')->name('fan-post-comments.restore');
    Route::get('/idol-profile-image-reports', [AdminIdolProfileImageReportController::class, 'index'])->name('idol-profile-image-reports.index');
    Route::get('/idol-profile-image-reports/{idx}', [AdminIdolProfileImageReportController::class, 'show'])->whereNumber('idx')->name('idol-profile-image-reports.show');
    Route::get('/idol-profile-image-reports/{idx}/evidence', [AdminIdolProfileImageReportController::class, 'evidence'])->whereNumber('idx')->name('idol-profile-image-reports.evidence');
    Route::patch('/idol-profile-image-reports/{idx}/status', [AdminIdolProfileImageReportController::class, 'updateStatus'])->whereNumber('idx')->name('idol-profile-image-reports.status');
    Route::patch('/idol-profile-image-reports/{idx}/hide-image', [AdminIdolProfileImageReportController::class, 'hideImage'])->whereNumber('idx')->name('idol-profile-image-reports.hide-image');
    Route::get('/fan-posts/{idx}', [AdminFanPostReportController::class, 'showPost'])->whereNumber('idx')->name('fan-posts.show');
    Route::patch('/fan-posts/{idx}/visibility', [AdminFanPostReportController::class, 'updateVisibility'])->whereNumber('idx')->name('fan-posts.visibility');
    Route::get('/idols', fn (Request $request) => app(AdminIdolController::class)->index($request, 'individual'))->name('idols.index');
    Route::get('/groups', fn (Request $request) => app(AdminIdolController::class)->index($request, 'group'))->name('groups.index');
    Route::get('/idols/{idx}/edit', [AdminIdolController::class, 'edit'])->whereNumber('idx')->name('idols.edit');
    Route::put('/idols/{idx}', [AdminIdolController::class, 'update'])->whereNumber('idx')->name('idols.update');
    Route::patch('/idols/{idx}/sns', [AdminIdolController::class, 'updateSns'])->whereNumber('idx')->name('idols.sns.update');
    Route::patch('/idols/{idx}/visibility', [AdminIdolController::class, 'updateVisibility'])->whereNumber('idx')->name('idols.visibility');
    Route::patch('/idols/{idx}/auto-vote-weight', [AdminIdolController::class, 'updateAutoVoteWeight'])->whereNumber('idx')->name('idols.auto-vote-weight');
    Route::get('/members', [AdminMemberController::class, 'index'])->name('members.index');
    Route::get('/member-access-logs', AdminMemberAccessLogController::class)->name('member-access-logs.index');
    Route::get('/members/dummy/create', [AdminMemberController::class, 'createDummy'])->name('members.dummy.create');
    Route::post('/members/dummy', [AdminMemberController::class, 'storeDummy'])->name('members.dummy.store');
    Route::get('/members/{idx}', [AdminMemberController::class, 'show'])->whereNumber('idx')->name('members.show');
    Route::patch('/members/{idx}/nickname', [AdminMemberController::class, 'updateNickname'])->whereNumber('idx')->name('members.nickname');
    Route::put('/members/{idx}/favorites', [AdminMemberController::class, 'updateFavorites'])->whereNumber('idx')->name('members.favorites');
    Route::patch('/members/{idx}/status', [AdminMemberController::class, 'updateStatus'])->whereNumber('idx')->name('members.status');
    Route::get('/activity-logs', AdminActivityLogController::class)->name('activity-logs.index');
    Route::get('/fan-posts', AdminFanPostController::class)->name('fan-posts.index');
    Route::delete('/fan-posts/{idx}', [AdminFanPostController::class, 'destroy'])->whereNumber('idx')->name('fan-posts.destroy');
    Route::patch('/fan-posts/{idx}/cover-eligibility', [AdminFanPostController::class, 'updateCoverEligibility'])
        ->whereNumber('idx')->name('fan-posts.cover-eligibility');
    Route::get('/fan-post-distribution', [AdminFanPostDistributionController::class, 'index'])->name('fan-post-distribution.index');
    Route::put('/fan-post-distribution/settings', [AdminFanPostDistributionController::class, 'updateSettings'])->name('fan-post-distribution.settings');
    Route::get('/fan-post-distribution/{idx}/preview', [AdminFanPostDistributionController::class, 'preview'])->whereNumber('idx')->name('fan-post-distribution.preview');
    Route::patch('/fan-post-distribution/{idx}/publish', [AdminFanPostDistributionController::class, 'publishNow'])->whereNumber('idx')->name('fan-post-distribution.publish');
    Route::patch('/fan-post-distribution/{idx}/cancel', [AdminFanPostDistributionController::class, 'cancel'])->whereNumber('idx')->name('fan-post-distribution.cancel');
    Route::get('/partner-banners', [AdminPartnerBannerController::class, 'index'])->name('partner-banners.index');
    Route::get('/partner-banners/create', [AdminPartnerBannerController::class, 'create'])->name('partner-banners.create');
    Route::post('/partner-banners', [AdminPartnerBannerController::class, 'store'])->name('partner-banners.store');
    Route::get('/partner-banners/{idx}/edit', [AdminPartnerBannerController::class, 'edit'])->whereNumber('idx')->name('partner-banners.edit');
    Route::put('/partner-banners/{idx}', [AdminPartnerBannerController::class, 'update'])->whereNumber('idx')->name('partner-banners.update');
    Route::delete('/partner-banners/{idx}', [AdminPartnerBannerController::class, 'destroy'])->whereNumber('idx')->name('partner-banners.destroy');
    Route::get('/hearts', [AdminHeartController::class, 'index'])->name('hearts.index');
    Route::get('/hearts/settings', [AdminHeartController::class, 'settings'])->name('hearts.settings');
    Route::put('/hearts/settings/weekly-missions', [AdminHeartController::class, 'updateWeeklyMissions'])->name('hearts.settings.weekly-missions');
    Route::put('/hearts/settings/{actionCode}', [AdminHeartController::class, 'updateSetting'])->name('hearts.settings.update');
    Route::post('/hearts/{idx}/credit', [AdminHeartController::class, 'credit'])->whereNumber('idx')->name('hearts.credit');
    Route::get('/hearts/{idx}', [AdminHeartController::class, 'show'])->whereNumber('idx')->name('hearts.show');
    Route::get('/restricted-nicknames', [AdminRestrictedNicknameController::class, 'index'])->name('restricted-nicknames.index');
    Route::post('/restricted-nicknames', [AdminRestrictedNicknameController::class, 'store'])->name('restricted-nicknames.store');
    Route::put('/restricted-nicknames/{idx}', [AdminRestrictedNicknameController::class, 'update'])->whereNumber('idx')->name('restricted-nicknames.update');
    Route::delete('/restricted-nicknames/{idx}', [AdminRestrictedNicknameController::class, 'destroy'])->whereNumber('idx')->name('restricted-nicknames.destroy');
    Route::get('/ip-access', [AdminIpAccessController::class, 'index'])->name('ip-access.index');
    Route::post('/ip-access', [AdminIpAccessController::class, 'store'])->name('ip-access.store');
    Route::patch('/ip-access/{idx}', [AdminIpAccessController::class, 'toggle'])->whereNumber('idx')->name('ip-access.toggle');
    Route::get('/settings/{section?}', [AdminSettingsController::class, 'edit'])->where('section', 'images|seo|management|custom-code')->name('settings.edit');
    Route::get('/settings/legal/{type}', [AdminLegalDocumentController::class, 'edit'])->where('type', 'privacy|terms')->name('legal.edit');
    Route::put('/settings/legal/{type}', [AdminLegalDocumentController::class, 'update'])->where('type', 'privacy|terms')->name('legal.update');
    Route::get('/settings/scraping', [AdminScrapingController::class, 'index'])->name('scraping.index');
    Route::get('/settings/instagram', [AdminInstagramSettingsController::class, 'index'])->name('instagram.index');
    Route::put('/settings/instagram', [AdminInstagramSettingsController::class, 'update'])->name('instagram.update');
    Route::post('/settings/instagram/collect', [AdminInstagramSettingsController::class, 'collectNow'])->name('instagram.collect');
    Route::get('/settings/youtube', [AdminYoutubeSettingsController::class, 'index'])->name('youtube.index');
    Route::put('/settings/youtube', [AdminYoutubeSettingsController::class, 'update'])->name('youtube.update');
    Route::post('/settings/youtube/collect', [AdminYoutubeSettingsController::class, 'collectNow'])->name('youtube.collect');
    Route::put('/settings/scraping/global', [AdminScrapingController::class, 'global'])->name('scraping.global');
    Route::post('/settings/scraping/sources', [AdminScrapingController::class, 'save'])->name('scraping.sources.store');
    Route::put('/settings/scraping/sources/{idx}', [AdminScrapingController::class, 'save'])->whereNumber('idx')->name('scraping.sources.update');
    Route::delete('/settings/scraping/sources/{idx}', [AdminScrapingController::class, 'delete'])->whereNumber('idx')->name('scraping.sources.delete');
    Route::post('/settings/scraping/sources/{idx}/test', [AdminScrapingController::class, 'test'])->whereNumber('idx')->name('scraping.sources.test');
    Route::post('/settings/scraping/sources/{idx}/collect', [AdminScrapingController::class, 'collectNow'])->whereNumber('idx')->name('scraping.sources.collect');
    Route::post('/settings/scraping/sources/{idx}/import-html', [AdminScrapingController::class, 'importHtml'])->whereNumber('idx')->name('scraping.sources.import-html');
    Route::put('/settings/{section}', [AdminSettingsController::class, 'update'])->where('section', 'images|seo|management|custom-code')->name('settings.update');
});
