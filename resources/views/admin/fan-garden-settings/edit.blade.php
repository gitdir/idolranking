@extends('layouts.admin')

@section('title', '팬가든 설정')

@section('content')
<section class="admin-garden-catalog admin-growth-page">
    <header class="admin-page-heading"><h1>팬가든 설정</h1></header>
    @include('admin.partials.garden-catalog-nav')
    <form class="admin-growth-settings" action="{{ route('admin.fan-garden-settings.update') }}" method="post">
        @csrf
        @method('PUT')
        @if (session('admin_success'))<p class="admin-alert-success" role="status">{{ session('admin_success') }}</p>@endif
        <section class="admin-garden-catalog-card admin-growth-card">
            <h2>수용량 설정</h2>
            <div class="admin-growth-fields">
                <div>
                    <label for="placed-limit">회원당 최대 가든 배치 아이템 수</label>
                    <div class="admin-growth-input"><input id="placed-limit" name="placed_limit" type="number" min="1" max="1000000" step="1" required value="{{ old('placed_limit', $placedLimit) }}"><span>개</span></div>
                    @error('placed_limit')<p role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="inventory-limit">회원당 최대 보관함 아이템 수</label>
                    <div class="admin-growth-input"><input id="inventory-limit" name="inventory_limit" type="number" min="1" max="1000000" step="1" required value="{{ old('inventory_limit', $inventoryLimit) }}"><span>개</span></div>
                    @error('inventory_limit')<p role="alert">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="admin-growth-actions"><button class="admin-primary-button" type="submit">설정 저장</button></div>
        </section>
    </form>
</section>
@endsection
