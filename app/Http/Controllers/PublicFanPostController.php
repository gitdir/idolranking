<?php

namespace App\Http\Controllers;

use App\Support\PublicFanPostList;
use Illuminate\Http\Request;

class PublicFanPostController extends Controller
{
    public function __invoke(Request $request, PublicFanPostList $fanPostList)
    {
        $sort = $request->string('sort')->toString();
        if (!in_array($sort, ['latest', 'monthly_liked', 'liked', 'commented'], true)) {
            $sort = 'latest';
        }

        $category = $request->query('category');
        if (!in_array($category, ['boy', 'boy_group', 'girl', 'girl_group', 'other'], true)) {
            $category = null;
        }
        $fanPosts = $fanPostList->paginate($sort, PublicFanPostList::LISTING_PER_PAGE, $category);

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
