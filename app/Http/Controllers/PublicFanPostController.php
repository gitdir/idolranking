<?php

namespace App\Http\Controllers;

use App\Support\PublicFanPostList;
use Illuminate\Http\Request;

class PublicFanPostController extends Controller
{
    public function __invoke(Request $request, PublicFanPostList $fanPostList)
    {
        $sort = $request->string('sort')->toString();
        if (!in_array($sort, PublicFanPostList::SORTS, true)) {
            $sort = 'latest';
        }

        $category = $request->query('category');
        if (!in_array($category, PublicFanPostList::CATEGORIES, true)) {
            $category = null;
        }
        $fanPosts = $fanPostList->paginate($sort, category: $category)->withQueryString();

        $canonicalParameters = [];
        if ($category !== null) {
            $canonicalParameters['category'] = $category;
        }
        if ($sort !== 'latest') {
            $canonicalParameters['sort'] = $sort;
        }
        if ($fanPosts->currentPage() > 1) {
            $canonicalParameters['page'] = $fanPosts->currentPage();
        }
        $canonicalUrl = route('fan-posts.index', $canonicalParameters);

        return view('fan-posts.index', [
            'fanPosts' => $fanPosts,
            'sort' => $sort,
            'category' => $category,
            'seo' => [
                'description' => __('ui.fan_posts').' — '.__('seo.description'),
                'url' => $canonicalUrl,
            ],
        ]);
    }
}
