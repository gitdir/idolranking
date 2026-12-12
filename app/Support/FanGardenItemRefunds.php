<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FanGardenItemRefunds
{
    public function refund(int $purchaseIdx, int $administratorIdx, string $reason): void
    {
        DB::transaction(function () use ($purchaseIdx, $administratorIdx, $reason): void {
            $purchase = FanGarden::realPurchases()->where('fan_garden_item_transactions.idx', $purchaseIdx)->first();
            if (!$purchase) {
                $this->reject('실제 구매 내역을 찾을 수 없습니다.');
            }

            // 구매·편집·만료와 같은 회원 잠금 순서를 사용한다.
            $member = DB::table('members')->where('idx', $purchase->member_idx)->lockForUpdate()->first();
            $item = DB::table('fan_garden_items')->where('idx', $purchase->item_idx)->lockForUpdate()->first();
            $garden = DB::table('fan_gardens')->where('member_idx', $purchase->member_idx)->lockForUpdate()->first();
            $purchase = FanGarden::realPurchases()->where('fan_garden_item_transactions.idx', $purchaseIdx)
                ->lockForUpdate()->first();
            if (!$member || $member->status !== 'active' || $member->deleted_at !== null
                || !$item || !$purchase || DB::table('fan_garden_item_refunds')
                ->where('purchase_transaction_idx', $purchaseIdx)->lockForUpdate()->first(['idx'])) {
                $this->reject('이미 환불했거나 구매 내역이 변경되었습니다.');
            }
            if (!$purchase->inventory_idx) {
                $this->reject('구매 내역에 개별 소유품 연결이 없어 환불할 수 없습니다.');
            }
            $amount = filter_var((string) $purchase->heart_amount, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($amount === false) {
                $this->reject('원본 결제 금액을 확인할 수 없어 환불할 수 없습니다.');
            }
            $inventory = DB::table('fan_garden_inventory')->where('idx', $purchase->inventory_idx)->lockForUpdate()->first();
            if (!$inventory || $inventory->deleted_at !== null || (int) $inventory->member_idx !== (int) $purchase->member_idx
                || (int) $inventory->item_idx !== (int) $purchase->item_idx || $inventory->acquisition_type !== 'purchase'
                || DB::table('fan_garden_item_transactions')->where('inventory_idx', $inventory->idx)
                    ->where('transaction_type', 'acquire')->count() !== 1) {
                $this->reject('구매와 소유품의 연결이 일치하지 않아 환불할 수 없습니다.');
            }
            if ($amount > 0) {
                $original = $purchase->heart_history_idx
                    ? DB::table('heart_histories')->where('idx', $purchase->heart_history_idx)->first() : null;
                if (!$original || (int) $original->member_idx !== (int) $member->idx
                    || (int) $original->amount !== -$amount
                    || $original->reason !== 'fan_garden_purchase'
                    || $original->operation_key !== $purchase->operation_key) {
                    $this->reject('원본 Heart 결제 이력을 확인할 수 없어 환불할 수 없습니다.');
                }
            } elseif ($purchase->heart_history_idx !== null) {
                $this->reject('원본 Heart 결제 이력이 구매 금액과 일치하지 않아 환불할 수 없습니다.');
            }
            $placement = DB::table('fan_garden_placements')->where('inventory_idx', $inventory->idx)->lockForUpdate()->first();
            if ($placement && (!$garden || (int) $placement->garden_idx !== (int) $garden->idx)) {
                $this->reject('소유품 배치의 정원 연결이 일치하지 않아 환불할 수 없습니다.');
            }

            $now = now('UTC');
            $background = $garden && (int) $garden->background_inventory_idx === (int) $inventory->idx;
            if ($placement) {
                DB::table('fan_garden_placements')->where('idx', $placement->idx)->delete();
            }
            if ($background) {
                DB::table('fan_gardens')->where('idx', $garden->idx)->update(['background_inventory_idx' => null]);
            }
            if ($garden && ($placement || $background)) {
                DB::table('fan_gardens')->where('idx', $garden->idx)
                    ->increment('revision', 1, ['updated_at' => $now]);
            }
            DB::table('fan_garden_inventory')->where('idx', $inventory->idx)
                ->update(['deleted_at' => $inventory->deleted_at ?? $now]);

            $historyIdx = null;
            if ($amount > 0) {
                if ((int) $member->heart_balance > PHP_INT_MAX - $amount) {
                    $this->reject('Heart 잔액 한도를 초과하여 환불할 수 없습니다.');
                }
                $balance = (int) $member->heart_balance + $amount;
                DB::table('members')->where('idx', $member->idx)->update(['heart_balance' => $balance, 'updated_at' => $now]);
                $historyIdx = DB::table('heart_histories')->insertGetId([
                    'member_idx' => $member->idx, 'amount' => $amount, 'balance_after' => $balance,
                    'reason' => 'fan_garden_refund', 'operation_key' => 'fan_garden:refund:'.$purchaseIdx,
                    'actor_member_idx' => $administratorIdx, 'memo' => $reason, 'created_at' => $now,
                ]);
            }
            DB::table('fan_garden_item_refunds')->insert([
                'purchase_transaction_idx' => $purchaseIdx, 'inventory_idx' => $inventory->idx,
                'member_idx' => $member->idx, 'administrator_idx' => $administratorIdx,
                'heart_amount' => $amount, 'heart_history_idx' => $historyIdx,
                'reason' => $reason, 'created_at' => $now,
            ]);
        }, 3);
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['refund' => $message]);
    }
}
