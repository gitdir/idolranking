<?php

namespace App\Http\Controllers;

use App\Support\PublicNavigation;
use App\Support\PublicUrl;
use App\Support\IdolLocalizationResolver;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SitemapController extends Controller
{
    public function __invoke(IdolLocalizationResolver $localizations): StreamedResponse
    {
        return response()->stream(function () use ($localizations): void {
            $base = rtrim(config('app.url'), '/');
            echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

            foreach (['/', '/ranking/idol', '/ranking/group', '/fan-posts', '/privacy', '/terms'] as $path) {
                $this->writeUrl($base.$path);
            }

            foreach (array_keys(PublicNavigation::PATHS) as $name) {
                foreach (PublicNavigation::alternateUrls($name) as $locale => $url) {
                    if ($locale !== PublicNavigation::DEFAULT_LOCALE && $locale !== 'x-default') {
                        $this->writeUrl($url);
                    }
                }
            }

            DB::table('fan_gardens as garden')->join('members as member', 'member.idx', '=', 'garden.member_idx')
                ->where('member.member_level', '>', 0)->where('member.member_level', '<>', 10)
                ->where('member.status', 'active')->whereNull('member.deleted_at')
                ->select('garden.idx', 'member.member_code')->orderBy('garden.idx')
                ->chunkById(500, function ($gardens): void {
                    foreach ($gardens as $garden) {
                        $this->writeUrl(route('fan-garden.show', ['member_code' => $garden->member_code]));
                    }
                }, 'garden.idx', 'idx');

            $localized = config('locales.prefixed_public_urls');
            DB::table('idols')->where('status', 'active')->select(['idx', 'slug', 'type'])
                ->when($localized, fn ($query) => $query->addSelect(['name', 'english_name', 'content']))
                ->orderBy('idx')->chunkById(500, function ($idols) use ($localized, $localizations): void {
                    $profiles = $localized ? $localizations->profiles($idols->pluck('idx')->all()) : null;
                    foreach ($idols as $idol) {
                        if ($profiles === null) {
                            $this->writeUrl(PublicUrl::idol($idol));
                            continue;
                        }
                        $name = $idol->type === 'group' ? 'group.show' : 'idol.show';
                        $eligible = $localizations->indexableLocales($idol, $profiles->get($idol->idx));
                        foreach ($eligible as $locale) {
                            $this->writeUrl(PublicNavigation::url($name, ['slug' => $idol->slug], $locale));
                        }
                    }
                }, 'idx');

            DB::table('fan_posts as p')
                ->join('members as m', 'm.idx', '=', 'p.member_idx')
                ->leftJoin('idols as i', 'i.idx', '=', 'p.idol_idx')
                ->where('p.status', 'published')->whereNull('p.deleted_at')
                ->where('m.member_level', '>', 0)->where('m.status', 'active')->whereNull('m.deleted_at')
                ->where(fn ($query) => $query->whereNull('p.idol_idx')->orWhere('i.status', 'active'))
                ->select('p.idx', 'p.fan_post_code')->orderBy('p.idx')
                ->chunkById(500, function ($posts): void {
                    foreach ($posts as $post) {
                        $this->writeUrl(\App\Support\PublicUrl::fanPost($post));
                    }
                }, 'p.idx', 'idx');

            echo '</urlset>';
        }, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private function writeUrl(string $url): void
    {
        echo '<url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>' . "\n";
    }
}
