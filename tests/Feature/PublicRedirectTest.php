<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublicRedirectTest extends TestCase
{
    public function test_known_legacy_pages_redirect_permanently_to_real_replacements(): void
    {
        foreach ([
            '/shop/' => route('home'),
            '/bbs/board.php?bo_table=idol_boy' => route('ranking.idol', ['gender' => 'boy']),
            '/bbs/board.php?bo_table=idol_girl' => route('ranking.idol', ['gender' => 'girl']),
            '/bbs/board.php?bo_table=idol_boy_grp' => route('ranking.group', ['gender' => 'boy']),
            '/bbs/board.php?bo_table=idol_girl_grp' => route('ranking.group', ['gender' => 'girl']),
            '/bbs/board.php?bo_table=commu&page=2' => route('fan-posts.index'),
            '/bbs/page.php?hid=privacy' => route('privacy'),
            '/bbs/register.php' => route('register'),
            '/bbs/password_lost.php' => route('password.forgot'),
            '/bbs/search.php?stx=BLACKPINK' => route('search', ['q' => 'BLACKPINK']),
        ] as $legacy => $destination) {
            $this->get($legacy)->assertStatus(301)->assertRedirect($destination);
        }
    }

    public function test_unknown_public_pages_and_unmapped_legacy_details_redirect_temporarily(): void
    {
        foreach (['/missing-page', '/fan-post/not-a-number', '/bbs/board.php?bo_table=commu&wr_id=123'] as $path) {
            $this->get($path)->assertStatus(302)->assertRedirect(route('home'));
        }

        $this->call('HEAD', '/missing-page')->assertStatus(302)->assertRedirect(route('home'));
    }

    public function test_non_page_requests_keep_their_original_not_found_status(): void
    {
        $this->getJson('/missing-page')->assertNotFound();
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/missing-page')->assertNotFound();
        $this->get('/api/missing')->assertNotFound();
        $this->get('/admin/missing')->assertNotFound();
        $this->get('/auth/google/missing')->assertNotFound();
        $this->get('/images/missing.png')->assertNotFound();
        $this->get('/build/assets/missing.css')->assertNotFound();
        $this->post('/missing-page')->assertNotFound();
    }

    public function test_existing_public_route_still_loads(): void
    {
        $this->get('/privacy')->assertOk();
    }
}
