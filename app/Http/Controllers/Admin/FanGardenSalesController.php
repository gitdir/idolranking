<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BusinessTime;
use App\Support\FanGarden;
use App\Support\FanGardenProductNames;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

final class FanGardenSalesController extends Controller
{
    public function __invoke(Request $request)
    {
        $filters = $request->validate([
            'period' => ['sometimes', 'in:today,last7,month,previous,all,custom'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:200'],
            'sort' => ['sometimes', 'in:date,price'],
            'direction' => ['sometimes', 'in:asc,desc'],
        ]);

        $now = BusinessTime::now();
        $period = $filters['period'] ?? (isset($filters['from']) || isset($filters['to']) ? 'custom' : 'month');
        [$from, $to] = match ($period) {
            'today' => [$now->toDateString(), $now->toDateString()],
            'last7' => [$now->subDays(6)->toDateString(), $now->toDateString()],
            'month' => [$now->startOfMonth()->toDateString(), $now->toDateString()],
            'previous' => [$now->subMonthNoOverflow()->startOfMonth()->toDateString(), $now->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'all' => [null, null],
            default => [$filters['from'] ?? null, $filters['to'] ?? null],
        };
        if ($from !== null && $to !== null && $from > $to) {
            throw \Illuminate\Validation\ValidationException::withMessages(['to' => '종료일은 시작일보다 빠를 수 없습니다.']);
        }

        $search = trim($filters['search'] ?? '');
        $sort = $filters['sort'] ?? 'date';
        $direction = $filters['direction'] ?? 'desc';
        $query = FanGarden::successfulSales()->from('fan_garden_item_transactions as tx')
            ->join('fan_garden_items as item', 'item.idx', '=', 'tx.item_idx')
            ->join('members as buyer', 'buyer.idx', '=', 'tx.member_idx');
        if ($from !== null) {
            $query->where('tx.created_at', '>=', CarbonImmutable::parse($from, BusinessTime::ZONE)->startOfDay()->utc()->format('Y-m-d H:i:s'));
        }
        if ($to !== null) {
            $query->where('tx.created_at', '<', CarbonImmutable::parse($to, BusinessTime::ZONE)->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s'));
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('item.product_name', 'like', '%'.$search.'%')
                    ->orWhere('buyer.nickname', 'like', '%'.$search.'%')
                    ->orWhereExists(function ($sub) use ($search) {
                        $sub->selectRaw('1')->from('fan_garden_item_translations as name')
                            ->whereColumn('name.item_idx', 'item.idx')->where('name.name', 'like', '%'.$search.'%');
                    });
            });
        }

        $summary = (clone $query)->selectRaw('COALESCE(SUM(tx.heart_amount), 0) as hearts, COUNT(*) as items, COUNT(DISTINCT tx.member_idx) as buyers')->first();
        $sales = $query->select('tx.idx', 'tx.heart_amount', 'tx.created_at', 'item.product_name', 'item.item_code', 'item.image_path', 'buyer.nickname', 'buyer.member_code')
            ->addSelect('item.idx as item_idx')
            ->orderBy($sort === 'price' ? 'tx.heart_amount' : 'tx.created_at', $direction)
            ->orderBy('tx.idx', $direction)->paginate(30)->withQueryString();
        $names = FanGardenProductNames::forItems($sales->getCollection()->pluck('item_idx'))->map(fn ($translations) => $translations['ko'] ?? '');

        return view('admin.fan-garden-sales.index', compact('sales', 'summary', 'names', 'period', 'from', 'to', 'search', 'sort', 'direction'));
    }
}
