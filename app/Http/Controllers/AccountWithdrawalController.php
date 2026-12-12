<?php

namespace App\Http\Controllers;

use App\Support\ManagedImageStorage;
use App\Support\PublicNavigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountWithdrawalController extends Controller
{
    public const GOOGLE_VERIFIED_SESSION_KEY = 'withdrawal.google_verified';

    public function store(Request $request)
    {
        $request->validate(['confirm_withdrawal' => ['accepted']]);
        $member = $request->attributes->get('currentMember');
        abort_if((int) $member->member_level >= 10 || $request->session()->has('impersonator_member_idx'), 403);

        try {
            $imagePath = DB::transaction(function () use ($request, $member): ?string {
            $account = DB::table('members')->where('idx', $member->idx)->lockForUpdate()->first();
            abort_if($account === null, 409);
            if ($account->deleted_at !== null) {
                return null;
            }
            abort_if($account->status !== 'active' || (int) $account->member_level <= 0, 409);
            abort_if((int) $account->member_level >= 10, 403);

            if ($account->password_hash !== null) {
                if (! is_string($request->input('password'))
                    || ! Hash::check($request->input('password'), $account->password_hash)) {
                    throw ValidationException::withMessages(['password' => __('withdrawal.invalid_password')]);
                }
            } else {
                $verified = $request->session()->get(self::GOOGLE_VERIFIED_SESSION_KEY);
                if (! is_array($verified) || (int) ($verified['member_idx'] ?? 0) !== (int) $account->idx
                    || (int) ($verified['at'] ?? 0) < now()->subMinutes(5)->timestamp) {
                    throw ValidationException::withMessages(['google' => __('withdrawal.google_required')]);
                }
            }

            $now = now('UTC');
            $balance = (int) $account->heart_balance;
            if ($balance !== 0) {
                DB::table('heart_histories')->insert([
                    'member_idx' => $account->idx, 'actor_member_idx' => $account->idx,
                    'amount' => -$balance, 'balance_after' => 0, 'reason' => 'account_withdrawal',
                    'operation_key' => 'account_withdrawal:'.$account->idx.':'.Str::uuid(),
                    'created_at' => $now,
                ]);
            }

            // Keep inventory and its purchase/refund/gift links for the historical ledger.
            DB::table('fan_garden_inventory')->where('member_idx', $account->idx)
                ->whereNull('deleted_at')->update(['deleted_at' => $now]);
            DB::table('fan_garden_guestbook_entries')->where(function ($query) use ($account) {
                $query->where('owner_member_idx', $account->idx)->orWhere('author_member_idx', $account->idx);
            })->whereNull('deleted_at')->update(['deleted_at' => $now]);
            DB::table('member_social_accounts')->where('member_idx', $account->idx)->delete();
            DB::table('password_reset_tokens')->where('member_idx', $account->idx)
                ->whereNull('used_at')->update(['used_at' => $now]);
            DB::table('members')->where('idx', $account->idx)->update([
                'password_hash' => null, 'nickname' => null, 'country_code' => null,
                'profile_image_path' => null, 'email_verified_at' => null,
                'last_login_at' => null, 'password_changed_at' => null,
                'favorite_idol_1_idx' => null, 'favorite_idol_2_idx' => null, 'favorite_idol_3_idx' => null,
                'heart_balance' => 0, 'member_level' => 0, 'status' => 'inactive',
                'deleted_at' => $now, 'updated_at' => $now,
            ]);

            return $account->profile_image_path;
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('withdrawal_error', __('withdrawal.failed'));
        }

        try {
            ManagedImageStorage::deleteIfUnreferenced($imagePath);
        } catch (\Throwable $exception) {
            report($exception);
        }
        $locale = $request->session()->get('locale', 'en');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to(PublicNavigation::url('home', locale: $locale, absolute: false))
            ->with('withdrawal_complete', __('withdrawal.complete'));
    }
}
