<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\LegalDocumentController;
use App\Http\Middleware\SetPublicLocale;
use App\Mail\EmailVerificationCode;
use App\Support\LegalDocuments;
use App\Support\LegalHtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicLocaleTest extends TestCase
{
    public function test_language_selection_is_saved_in_the_session_and_returns_to_the_current_page(): void
    {
        foreach (['en', 'ko', 'ja', 'es', 'id', 'pt-BR', 'zh-CN', 'zh-TW', 'th', 'vi'] as $locale) {
            $response = $this->post('/language', [
                'locale' => $locale,
                'return_to' => '/ranking/idol?gender=girl',
            ]);

            $response->assertRedirect('/ranking/idol?gender=girl');
            $this->assertSame($locale, session('locale'));
        }
    }

    public function test_language_selection_rejects_unsupported_locales(): void
    {
        $this->post('/language', ['locale' => 'fr'])->assertNotFound();
    }

    public function test_each_supported_locale_loads_its_public_translation_files(): void
    {
        $keyPaths = function (array $messages, string $prefix = '') use (&$keyPaths): array {
            $paths = [];
            foreach ($messages as $key => $value) {
                $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
                if (is_array($value)) {
                    $paths = array_merge($paths, $keyPaths($value, $path));
                } else {
                    $paths[] = $path;
                }
            }

            sort($paths);
            return $paths;
        };

        foreach (array_keys(config('locales.public')) as $locale) {
            foreach (config('fan_garden.product_categories') as $code) {
                $this->assertTrue(app('translator')->hasForLocale('fan_garden.category_'.$code, $locale), "$locale/$code");
            }
            $this->assertNotSame('quiz.list_title', __('quiz.list_title', [], $locale), $locale);
            $this->assertNotSame('messages.login_success', __('messages.login_success', [], $locale), $locale);
            $this->assertNotSame('js.report_failed', __('js.report_failed', [], $locale), $locale);
            $this->assertNotSame('legal.footer_navigation', __('legal.footer_navigation', [], $locale), $locale);

            foreach (['ui', 'quiz', 'messages', 'js', 'legal', 'fan_garden', 'validation', 'seo', 'share', 'fan_post_list', 'rewarded_ad'] as $group) {
                if ($group === 'validation' && in_array($locale, ['en', 'ko'], true)) {
                    continue;
                }
                // 태국어와 베트남어의 법률 문서는 한국어 원문의 문단 수와 순서를 따른다.
                $source = $group === 'legal' && in_array($locale, ['ko', 'th', 'vi'], true) ? 'ko' : 'en';
                $this->assertSame($keyPaths(trans($group, [], $source)), $keyPaths(trans($group, [], $locale)), $locale.'/'.$group.' translation keys');
            }
        }
    }

    public function test_new_catalogs_preserve_placeholders_and_render_email_validation_and_plural_forms(): void
    {
        $placeholders = static function (mixed $line): array {
            preg_match_all('/(?<![\pL\pN]):[a-z_][a-z_0-9]*/iu', is_string($line) ? $line : '', $matches);
            $tokens = $matches[0];
            sort($tokens);

            return $tokens;
        };

        foreach (['zh-TW', 'th', 'vi'] as $locale) {
            foreach (['ui', 'quiz', 'messages', 'js', 'legal', 'fan_garden', 'validation', 'seo', 'share', 'fan_post_list', 'rewarded_ad'] as $group) {
                $source = Arr::dot(trans($group, [], $group === 'legal' && $locale !== 'zh-TW' ? 'ko' : 'en'));
                $translation = Arr::dot(trans($group, [], $locale));
                foreach ($source as $key => $line) {
                    $this->assertSame($placeholders($line), $placeholders($translation[$key]), "$locale/$group.$key");
                }
            }
            app()->setLocale($locale);
            foreach ([0, 1, 3] as $days) {
                $line = trans_choice('fan_garden.flower_duration', $days, ['days' => $days]);
                $this->assertStringNotContainsString('|', $line);
                $this->assertStringNotContainsString(':days', $line);
            }
            $error = validator(['nickname' => 'x'], ['nickname' => 'min:2'])->errors()->first('nickname');
            $this->assertStringContainsString('2', $error);
            $this->assertStringNotContainsString(':min', $error);
            $mail = (new EmailVerificationCode('123456'))->locale($locale);
            $this->assertSame(__('messages.verification_email_subject'), $mail->envelope()->subject);
            $this->assertStringContainsString('lang="'.$locale.'"', $mail->render());
            $this->assertStringContainsString('123456', $mail->render());
            $this->withSession(['locale' => $locale])->get('/auth/google/callback?error=access_denied')
                ->assertRedirect()->assertSessionHas('auth_error', __('messages.google_cancelled', [], $locale));
        }
    }

    public function test_korean_source_legal_translations_preserve_public_facts_and_structure(): void
    {
        $source = trans('legal', [], 'ko');
        foreach (['th', 'vi'] as $locale) {
            $translation = trans('legal', [], $locale);
            $this->assertSame($source['effective_date_placeholder'], $translation['effective_date_placeholder']);
            $this->assertSame(array_keys(Arr::dot($source)), array_keys(Arr::dot($translation)));
            $privacy = LegalDocuments::content('privacy', $locale);
            $terms = LegalDocuments::content('terms', $locale);
            $this->assertSame(10, substr_count($privacy, '<section>'));
            $this->assertSame(10, substr_count($terms, '<section>'));
            $this->assertStringContainsString('NBRID', $privacy);
            $this->assertStringContainsString('help@idolranking.com', $privacy);
            $this->assertStringContainsString('help@idolranking.com', $terms);
            foreach (['IP', 'User-Agent', '90', 'Hostinger', 'Asia/Seoul'] as $fact) {
                $this->assertStringContainsString($fact, $privacy);
            }
            $this->assertDoesNotMatchRegularExpression('/\p{Hangul}/u', $privacy.$terms);
        }
        $this->assertStringContainsString('quyền của người tiêu dùng', LegalDocuments::content('terms', 'vi'));
    }

    public function test_saved_legal_documents_replace_previous_html_and_render_without_a_second_header(): void
    {
        DB::statement('CREATE TABLE legal_documents (
            document_type TEXT, locale TEXT, content_html TEXT, updated_by_member_idx INTEGER,
            updated_at TEXT, PRIMARY KEY (document_type, locale)
        )');

        $controller = app(LegalDocumentController::class);
        $sanitizer = app(LegalHtmlSanitizer::class);
        foreach (LegalDocuments::LOCALES as $locale) {
            foreach (['privacy', 'terms'] as $type) {
                $title = __('legal.'.$type.'_title', [], $locale);
                $intro = __('legal.'.$type.'_intro', [], $locale);
                $fallback = $this->withSession(['locale' => $locale])->get('/'.$type);
                $fallback->assertOk()->assertSee('<h1>'.e($title).'</h1>', false);
                $editView = $controller->edit(Request::create('/', 'GET', ['locale' => $locale]), $type);
                $this->assertStringContainsString('<h1>'.e($title).'</h1>', $editView->getData()['html']);
                $this->assertStringContainsString('<p>'.e($intro).'</p>', $editView->getData()['html']);

                $html = '<h1>'.e($title).'</h1><p>'.e($intro).'</p>'
                    .'<h2>Section</h2><ul><li>Website: <a href="https://example.com" onclick="evil()">Link</a></li></ul>'
                    .'<ol><li><strong>First</strong></li><li>Second</li></ol>'
                    .'<p>Contact: <a href="mailto:help@example.com">Email</a></p>'
                    .'<a href="javascript:evil()">Unsafe link</a><script>evil()</script>';
                foreach (['<p>Old content sentinel</p>', $html] as $content) {
                    $request = Request::create('/', 'PUT', ['locale' => $locale, 'content_html' => $content]);
                    $request->attributes->set('currentMember', (object) ['idx' => 1]);
                    $controller->update($request, $type, $sanitizer);
                }

                $response = $this->withSession(['locale' => $locale])->get('/'.$type);
                $response->assertOk()->assertDontSee('Old content sentinel')->assertDontSee('evil()')
                    ->assertSee('<h2>Section</h2><ul><li>Website: <a href="https://example.com" rel="noopener noreferrer">Link</a></li></ul>', false)
                    ->assertSee('<ol><li><strong>First</strong></li><li>Second</li></ol>', false)
                    ->assertSee('<a href="mailto:help@example.com" rel="noopener noreferrer">Email</a>', false);
                $this->assertSame(1, substr_count($response->getContent(), '<h1>'.e($title).'</h1>'));
                $this->assertSame(1, substr_count($response->getContent(), '<p>'.e($intro).'</p>'));
            }
        }
        $this->assertDatabaseCount('legal_documents', 20);
    }

    public function test_attendance_and_quiz_daily_copy_uses_korea_standard_time_in_every_locale(): void
    {
        foreach (array_keys(config('locales.public')) as $locale) {
            foreach (['ui.attendance_once_utc_day', 'ui.once_per_utc_day', 'quiz.daily_rule', 'ui.quiz_perfect_daily_rule'] as $key) {
                $copy = __($key, [], $locale);
                $this->assertStringContainsString('KST', $copy, "$locale/$key");
                $this->assertStringNotContainsString('UTC', $copy, "$locale/$key");
            }
            $this->assertStringContainsString('2026-12-07', __('quiz.weekly_ranking_period', ['start' => '2026-12-07'], $locale));
        }
    }

    public function test_public_locale_applies_to_rendered_copy_and_javascript_messages(): void
    {
        foreach (array_keys(config('locales.public')) as $locale) {
            $request = Request::create('/fan-posts/1');
            $request->setLaravelSession(app('session')->driver());
            $request->session()->put('locale', $locale);

            $response = app(SetPublicLocale::class)->handle($request, fn () => response(
                '<html lang="'.app()->getLocale().'">'.__('quiz.list_title').'|'.__('js.report_failed').'</html>'
            ));

            $this->assertStringContainsString('lang="'.$locale.'"', $response->getContent());
            $this->assertStringContainsString(__('quiz.list_title', [], $locale), $response->getContent());
            $this->assertStringContainsString(__('js.report_failed', [], $locale), $response->getContent());
        }
    }

    public function test_public_locale_defaults_to_english_without_a_saved_preference(): void
    {
        $request = Request::create('/');
        $request->setLaravelSession(app('session')->driver());

        app(SetPublicLocale::class)->handle($request, fn () => response('ok'));

        $this->assertSame('en', app()->getLocale());
    }

    public function test_active_get_hearts_and_accessibility_copy_has_korean_translations(): void
    {
        foreach ([
            'get_hearts_title', 'hearts_earned_not_bought', 'get_hearts_intro',
            'invite_reward_description', 'activity_unavailable', 'watch_ad', 'watch_ads',
            'watch_ad_intro', 'heart_reward_settings', 'status', 'partner_banner',
            'banner_reward_confirm', 'claim_reward', 'skip_to_content',
            'member_not_found_title', 'member_not_found_description',
        ] as $key) {
            $this->assertNotSame(__('ui.'.$key, [], 'en'), __('ui.'.$key, [], 'ko'), $key);
        }
    }

    public function test_public_translation_routes_use_the_shared_rate_limit(): void
    {
        foreach ([
            'attendance.translation', 'fan-post.translation', 'fan-post.comments.translation',
        ] as $routeName) {
            $route = app('router')->getRoutes()->getByName($routeName);
            $this->assertNotNull($route, $routeName);
            $this->assertContains('throttle:public-translations', $route->gatherMiddleware(), $routeName);
        }
    }
}
