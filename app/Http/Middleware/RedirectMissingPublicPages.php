<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class RedirectMissingPublicPages
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $response = $next($request);
        } catch (NotFoundHttpException $exception) {
            return $this->redirect($request) ?? throw $exception;
        }

        return $response->getStatusCode() === 404
            ? ($this->redirect($request) ?? $response)
            : $response;
    }

    private function redirect(Request $request): ?Response
    {
        if (!config('features.quizzes') && $request->is('quizzes', 'quizzes/*')) {
            return null;
        }

        if (! $this->isPublicPageRequest($request)) {
            return null;
        }

        $path = trim($request->path(), '/');
        // 언어처럼 보이는 잘못된 경로는 일반 공개 404의 홈 이동 대상에서 제외한다.
        if (config('locales.prefixed_public_urls') && preg_match('~^[a-z]{2}(?:-[a-z]{2})?(?:/|$)~i', $path)) {
            return null;
        }
        $destination = match ($path) {
            'index.php', 'shop' => route('home'),
            'bbs/register.php' => route('register'),
            'bbs/password_lost.php' => route('password.forgot'),
            'bbs/search.php' => $this->legacySearchDestination($request),
            'bbs/page.php' => $request->query('hid') === 'privacy' ? route('privacy') : null,
            'bbs/board.php' => $this->legacyBoardDestination($request),
            default => null,
        };

        return $destination !== null
            ? redirect()->to($destination, 301)
            : redirect()->route('home', [], 302);
    }

    private function legacyBoardDestination(Request $request): ?string
    {
        // Legacy post IDs do not identify records in the new database.
        if ($request->query->has('wr_id')) {
            return null;
        }

        return match ($request->query('bo_table')) {
            'idol_boy' => route('ranking.idol', ['gender' => 'boy']),
            'idol_girl' => route('ranking.idol', ['gender' => 'girl']),
            'idol_boy_grp' => route('ranking.group', ['gender' => 'boy']),
            'idol_girl_grp' => route('ranking.group', ['gender' => 'girl']),
            'commu' => route('fan-posts.index'),
            default => null,
        };
    }

    private function legacySearchDestination(Request $request): string
    {
        $term = $request->query('stx');

        return route('search', ['q' => is_string($term) ? mb_substr($term, 0, 100) : '']);
    }

    private function isPublicPageRequest(Request $request): bool
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true)
            || $request->ajax() || $request->expectsJson()
            || $request->header('Sec-Fetch-Mode') === 'cors'
            || $request->header('Sec-Fetch-Dest') === 'empty') {
            return false;
        }

        $path = trim($request->path(), '/');
        if ($path === '' || $request->is('api', 'api/*', 'admin', 'admin/*', 'auth/*', 'up',
            'build/*', 'images/*', 'storage/*', 'data/*', 'assets/*', 'fan-garden/*')
            || preg_match('/\.(?:css|js|mjs|map|png|jpe?g|webp|gif|svg|ico|avif|woff2?|ttf|otf|eot|pdf|txt|xml|json|webmanifest|mp4|webm|mp3|wav|zip)$/i', $path)) {
            return false;
        }

        $route = $request->route();

        return $route === null || in_array($route->getName(), [
            'idol.show', 'group.show', 'fan-post.show', 'idol.legacy', 'fan-post.legacy', 'member.fan-posts', 'quizzes.show',
            'ranking.idol', 'ranking.group',
        ], true);
    }
}
