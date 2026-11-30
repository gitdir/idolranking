<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class AdminDisplayTest extends TestCase
{
    public function test_admin_pagination_keeps_filters_and_disables_the_boundary_arrows(): void
    {
        $paginator = new LengthAwarePaginator(range(1, 20), 90, 20, 1, ['path' => '/admin/fan-posts']);
        $paginator->appends(['status' => 'published', 'sort' => 'views']);
        $this->blade('<x-admin-pagination :paginator="$paginator" />', compact('paginator'))
            ->assertSee('aria-disabled="true" aria-label="이전 페이지"', false)
            ->assertSee('aria-current="page">1', false)
            ->assertSee('status=published&amp;sort=views&amp;page=2', false)
            ->assertSee('rel="next"', false)
            ->assertDontSee('<svg', false);

        $paginator = new LengthAwarePaginator(range(81, 90), 90, 20, 5, ['path' => '/admin/fan-posts']);
        $this->blade('<x-admin-pagination :paginator="$paginator" />', compact('paginator'))
            ->assertSee('aria-disabled="true" aria-label="다음 페이지"', false)
            ->assertSee('rel="prev"', false)->assertDontSee('rel="next"', false);
    }

    public function test_dashboard_number_keeps_all_integer_digits(): void
    {
        $this->blade('<x-admin-stat-value :value="$value" />', ['value' => PHP_INT_MIN])
            ->assertSee('-9,223,372,036,854,775,808');
    }
}
