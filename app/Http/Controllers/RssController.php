<?php

namespace App\Http\Controllers;

use App\Support\PublicRssFeed;
use Illuminate\Http\Response;

class RssController extends Controller
{
    public function __invoke(PublicRssFeed $feed): Response
    {
        return response($feed->xml(), 200, [
            'Content-Type' => 'application/rss+xml; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
