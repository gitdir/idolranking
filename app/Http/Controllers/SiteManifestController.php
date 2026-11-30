<?php

namespace App\Http\Controllers;

use App\Support\SiteIcons;
use App\Support\SiteSettings;
use Illuminate\Http\JsonResponse;

class SiteManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'name' => 'Idol Ranking',
            'short_name' => 'Idol Ranking',
            'start_url' => '/',
            'icons' => SiteIcons::manifestIcons(SiteSettings::all()),
        ], headers: [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'no-cache, private',
        ]);
    }
}
