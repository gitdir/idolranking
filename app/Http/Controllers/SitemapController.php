<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SitemapController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        return response()->stream(function (): void {
            $base = rtrim(config('app.url'), '/');
            echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

            foreach (['/', '/ranking/idol', '/ranking/group', '/fan-posts', '/privacy', '/terms'] as $path) {
                $this->writeUrl($base.$path);
            }

            DB::table('idols')->where('status', 'active')->orderBy('idx')
                ->chunkById(500, function ($idols) use ($base): void {
                    foreach ($idols as $idol) {
                        $this->writeUrl($base.'/idol/'.$idol->idx);
                    }
                }, 'idx');

            DB::table('fan_posts as p')
                ->join('members as m', 'm.idx', '=', 'p.member_idx')
                ->leftJoin('idols as i', 'i.idx', '=', 'p.idol_idx')
                ->where('p.status', 'published')->whereNull('p.deleted_at')
                ->where('m.member_level', '>', 0)->where('m.status', 'active')->whereNull('m.deleted_at')
                ->where(fn ($query) => $query->whereNull('p.idol_idx')->orWhere('i.status', 'active'))
                ->select('p.idx')->orderBy('p.idx')
                ->chunkById(500, function ($posts) use ($base): void {
                    foreach ($posts as $post) {
                        $this->writeUrl($base.'/fan-post/'.$post->idx);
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
