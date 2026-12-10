<nav class="admin-garden-catalog-nav" aria-label="팬가든 관리">
    @foreach ([
        'admin.seed-products.index' => '씨앗 상품',
        'admin.flower-products.index' => '꽃 상품',
        'admin.growth-settings.edit' => '성장단계',
        'admin.products.index' => '일반 상품',
        'admin.welcome-items.index' => '웰컴 아이템 관리',
        'admin.fan-garden-sales.index' => '판매 내역',
        'admin.fan-garden-settings.edit' => '팬가든 설정',
    ] as $route => $label)
        <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
