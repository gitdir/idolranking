<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\BusinessTime;
use App\Support\FanGarden;
use App\Support\FanGardenProductNames;
use App\Support\FanGardenItemRefunds;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
            'status' => ['sometimes', 'in:all,normal,refunded'],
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
        $status = $filters['status'] ?? 'all';
        $query = FanGarden::realPurchases('tx')
            ->join('fan_garden_items as item', 'item.idx', '=', 'tx.item_idx')
            ->join('members as buyer', 'buyer.idx', '=', 'tx.member_idx')
            ->leftJoin('fan_garden_item_refunds as refund', 'refund.purchase_transaction_idx', '=', 'tx.idx')
            ->leftJoin('fan_garden_inventory as inv', 'inv.idx', '=', 'tx.inventory_idx')
            ->leftJoin('fan_gardens as garden', 'garden.member_idx', '=', 'tx.member_idx')
            ->leftJoin('fan_garden_placements as placement', 'placement.inventory_idx', '=', 'inv.idx');
        if ($status === 'normal') {
            $query->whereNull('refund.idx');
        } elseif ($status === 'refunded') {
            $query->whereNotNull('refund.idx');
        }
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

        $summary = (clone $query)->selectRaw('COALESCE(SUM(CASE WHEN refund.idx IS NULL THEN tx.heart_amount ELSE 0 END), 0) as hearts, '
            .'COALESCE(SUM(CASE WHEN refund.idx IS NULL THEN 1 ELSE 0 END), 0) as items, '
            .'COUNT(DISTINCT CASE WHEN refund.idx IS NULL THEN tx.member_idx END) as buyers, '
            .'COALESCE(SUM(CASE WHEN refund.idx IS NOT NULL THEN refund.heart_amount ELSE 0 END), 0) as refunded_hearts, '
            .'COALESCE(SUM(CASE WHEN refund.idx IS NOT NULL THEN 1 ELSE 0 END), 0) as refund_count')->first();
        $sales = $query->select('tx.idx', 'tx.member_idx', 'tx.heart_amount', 'tx.created_at', 'tx.inventory_idx',
            'item.product_name', 'item.item_code', 'item.image_path', 'buyer.nickname', 'buyer.member_code', 'buyer.status as buyer_status',
            'inv.member_idx as inventory_member_idx', 'inv.item_idx as inventory_item_idx',
            'inv.acquisition_type', 'inv.duration_days', 'inv.expires_at', 'inv.expired_at', 'inv.deleted_at',
            'garden.background_inventory_idx', 'placement.idx as placement_idx', 'refund.idx as refund_idx')
            ->addSelect('item.idx as item_idx')
            ->selectSub(DB::table('fan_garden_item_transactions as other')->selectRaw('COUNT(*)')
                ->where('other.transaction_type', 'acquire')->whereColumn('other.inventory_idx', 'tx.inventory_idx'), 'inventory_purchase_count')
            ->orderBy($sort === 'price' ? 'tx.heart_amount' : 'tx.created_at', $direction)
            ->orderBy('tx.idx', $direction)->paginate(30)->withQueryString();
        $names = FanGardenProductNames::forItems($sales->getCollection()->pluck('item_idx'))->map(fn ($translations) => $translations['ko'] ?? '');

        return view('admin.fan-garden-sales.index', compact('sales', 'summary', 'names', 'period', 'from', 'to', 'search', 'sort', 'direction', 'status'));
    }

    public function refund(Request $request, int $idx, FanGardenItemRefunds $refunds)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => '환불 사유를 입력해 주세요.',
            'reason.max' => '환불 사유는 1,000자 이하여야 합니다.',
        ]);
        $reason = trim($data['reason']);
        if ($reason === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['reason' => '환불 사유를 입력해 주세요.']);
        }
        $admin = $request->attributes->get('currentMember');
        abort_unless($admin && (int) $admin->member_level === 10 && (int) $admin->is_dummy === 0, 403);
        $refunds->refund($idx, (int) $admin->idx, $reason);

        return redirect()->back()->with('admin_success', '환불이 완료되었습니다.');
    }
}
