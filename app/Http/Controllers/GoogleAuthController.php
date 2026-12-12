<?php

namespace App\Http\Controllers;

use App\Support\PublicNavigation;
use App\Rules\AllowedNickname;

use App\Support\MemberCreator;
use App\Support\HeartRewardManager;
use App\Support\Countries;
use App\Http\Controllers\Concerns\ValidatesReturnUrls;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class GoogleAuthController extends Controller
{
    use ValidatesReturnUrls;

    private const SIGNUP_SESSION_KEY = 'google_signup';
    private const RETURN_URL_SESSION_KEY = 'auth.return_url';
    private const SIGNUP_LIFETIME_SECONDS = 600;
    private const WITHDRAWAL_PENDING_SESSION_KEY = 'withdrawal.google_pending';

    public function withdrawalRedirect(Request $request)
    {
        $member = $request->attributes->get('currentMember');
        abort_if((int) $member->member_level >= 10 || $request->session()->has('impersonator_member_idx'), 403);
        abort_if(DB::table('members')->where('idx', $member->idx)->whereNotNull('password_hash')->exists(), 403);

        $request->session()->put(self::WITHDRAWAL_PENDING_SESSION_KEY, ['member_idx' => (int) $member->idx, 'at' => now()->timestamp]);
        $request->session()->forget(AccountWithdrawalController::GOOGLE_VERIFIED_SESSION_KEY);

        return Socialite::driver('google')->scopes(['openid', 'email', 'profile'])->redirect();
    }
    public function redirect(Request $request)
    {
        if ($request->attributes->get('currentMember') !== null) {
            return redirect()->route('my-page');
        }

        $returnUrl = $this->safeReturnUrl($request, $request->query('return_url'))
            ?? $this->safeReturnUrl($request, $request->session()->get('url.intended'));
        if ($returnUrl !== null) {
            $request->session()->put(self::RETURN_URL_SESSION_KEY, $returnUrl);
        } else {
            $request->session()->forget(self::RETURN_URL_SESSION_KEY);
        }

        return Socialite::driver('google')->scopes(['openid', 'email', 'profile'])->redirect();
    }

    public function callback(Request $request)
    {
        if ($request->filled('error')) {
            $request->session()->forget(self::WITHDRAWAL_PENDING_SESSION_KEY);
            return $this->authenticationError($request, __('messages.google_cancelled'));
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException $exception) {
            $request->session()->forget(self::WITHDRAWAL_PENDING_SESSION_KEY);
            return $this->authenticationError($request, __('messages.google_signin_expired'));
        } catch (\Throwable $exception) {
            $request->session()->forget(self::WITHDRAWAL_PENDING_SESSION_KEY);
            Log::warning('Google OAuth callback failed.', ['exception' => $exception::class]);

            return $this->authenticationError($request, __('messages.google_signin_failed'));
        }

        $providerId = trim((string) $googleUser->getId());
        $email = mb_strtolower(trim((string) $googleUser->getEmail()));
        $rawUser = is_array($googleUser->user ?? null) ? $googleUser->user : [];
        $emailVerified = ($rawUser['verified_email'] ?? $rawUser['email_verified'] ?? false) === true;

        if ($providerId === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->authenticationError($request, __('messages.google_invalid_email'));
        }
        if (!$emailVerified) {
            return $this->authenticationError($request, __('messages.google_unverified_email'));
        }

        $withdrawal = $request->session()->pull(self::WITHDRAWAL_PENDING_SESSION_KEY);
        if (is_array($withdrawal)) {
            $member = $request->attributes->get('currentMember');
            $verified = $member !== null && ! $request->session()->has('impersonator_member_idx')
                && (int) $member->member_level < 10
                && (int) ($withdrawal['member_idx'] ?? 0) === (int) $member->idx
                && (int) ($withdrawal['at'] ?? 0) >= now()->subMinutes(5)->timestamp
                && DB::table('members')->where('idx', $member->idx)->where('email', $email)
                    ->where('status', 'active')->whereNull('deleted_at')->whereNull('password_hash')->exists()
                && DB::table('member_social_accounts')->where('member_idx', $member->idx)
                    ->where('provider', 'google')->where('provider_user_id', $providerId)->exists();
            if (! $verified) {
                return redirect()->route('my-page')->with('withdrawal_error', __('withdrawal.google_required'));
            }
            $request->session()->put(AccountWithdrawalController::GOOGLE_VERIFIED_SESSION_KEY,
                ['member_idx' => (int) $member->idx, 'at' => now()->timestamp]);

            return redirect()->route('my-page', ['withdrawal' => 'verified']);
        }

        $linkedMember = DB::table('member_social_accounts as social')
            ->join('members as member', 'member.idx', '=', 'social.member_idx')
            ->where('social.provider', 'google')->where('social.provider_user_id', $providerId)
            ->first(['member.idx', 'member.email', 'member.member_level', 'member.status', 'member.deleted_at']);

        if ($linkedMember !== null) {
            if (mb_strtolower((string) $linkedMember->email) !== $email) {
                $this->recordLogin($request, $linkedMember->idx, 'failed', 'google_email_mismatch');

                return $this->authenticationError($request, __('messages.google_email_mismatch'));
            }
            if ($linkedMember->member_level <= 0 || $linkedMember->status !== 'active' || $linkedMember->deleted_at !== null) {
                $this->recordLogin($request, $linkedMember->idx, 'failed', 'member_unavailable');

                return $this->authenticationError($request, __('messages.google_account_unavailable'));
            }

            return $this->login($request, $linkedMember->idx);
        }

        $existingMember = DB::table('members')->where('email', $email)->first([
            'idx', 'member_level', 'is_dummy', 'status', 'deleted_at', 'email_verified_at',
        ]);
        if ($existingMember !== null) {
            if ($existingMember->deleted_at !== null) {
                return $this->authenticationError($request, __('withdrawal.email_blocked'));
            }
            // Only a previously verified, ordinary account can be linked by email ownership.
            // Administrator and operator-managed accounts require their existing login method.
            if ($existingMember->member_level <= 0 || $existingMember->status !== 'active'
                || $existingMember->deleted_at !== null || $existingMember->email_verified_at === null
                || $existingMember->member_level >= 10 || $existingMember->is_dummy) {
                $this->recordLogin($request, $existingMember->idx, 'failed', 'google_link_not_allowed');

                return $this->authenticationError($request, __('messages.google_link_not_allowed'));
            }

            try {
                $memberIdx = DB::transaction(function () use ($email, $providerId) {
                    $member = DB::table('members')->where('email', $email)->lockForUpdate()->first([
                        'idx', 'member_level', 'is_dummy', 'status', 'deleted_at', 'email_verified_at',
                    ]);
                    if ($member === null || $member->member_level <= 0 || $member->member_level >= 10
                        || $member->is_dummy || $member->status !== 'active' || $member->deleted_at !== null
                        || $member->email_verified_at === null) {
                        return null;
                    }

                    DB::table('member_social_accounts')->insert([
                        'member_idx' => $member->idx,
                        'provider' => 'google',
                        'provider_user_id' => $providerId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return (int) $member->idx;
                });
            } catch (QueryException $exception) {
                if ((string) $exception->getCode() !== '23000') {
                    throw $exception;
                }
                $memberIdx = null;
            }

            if ($memberIdx === null) {
                $this->recordLogin($request, $existingMember->idx, 'failed', 'google_link_conflict');

                return $this->authenticationError($request, __('messages.google_already_linked'));
            }

            return $this->login($request, $memberIdx);
        }

        $request->session()->put(self::SIGNUP_SESSION_KEY, [
            'provider_id' => $providerId,
            'email' => $email,
            'name' => trim((string) $googleUser->getName()),
            'expires_at' => now()->addSeconds(self::SIGNUP_LIFETIME_SECONDS)->timestamp,
        ]);

        return redirect()->route('auth.google.complete');
    }

    public function showCompletion(Request $request)
    {
        $signup = $this->signupState($request);
        if ($signup === null) {
            return $this->authenticationError($request, __('messages.google_signup_expired'));
        }

        $suggestedNickname = trim((string) ($signup['name'] ?? ''));
        if (mb_strlen($suggestedNickname) < 2 || mb_strlen($suggestedNickname) > 20) {
            $suggestedNickname = '';
        }

        return view('auth.google-complete', compact('signup', 'suggestedNickname'));
    }

    public function complete(Request $request)
    {
        $signup = $this->signupState($request);
        if ($signup === null) {
            return $this->authenticationError($request, __('messages.google_signup_expired'));
        }
        if (DB::table('members')->where('email', $signup['email'])->whereNotNull('deleted_at')->exists()) {
            return $this->authenticationError($request, __('withdrawal.email_blocked'));
        }

        $request->merge([
            'nickname' => trim((string) $request->input('nickname')),
            'country_code' => strtoupper(trim((string) $request->input('country_code'))),
        ]);
        $validator = Validator::make($request->all(), [
            'nickname' => ['bail', 'required', 'string', 'min:2', 'max:20', new AllowedNickname, Rule::unique('members', 'nickname')],
            'country_code' => ['required', 'string', Rule::in(Countries::codes())],
        ], [
            'nickname.min' => __('messages.google_nickname_length'),
            'nickname.max' => __('messages.google_nickname_length'),
        ]);
        try {
            $invalid = $validator->fails();
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['registration' => __('messages.registration_failed')])->withInput();
        }
        if ($invalid) {
            return back()->withErrors($validator)->withInput();
        }

        $heartRewards = app(HeartRewardManager::class);
        $inviterIdx = $heartRewards->eligibleInviterIdx($request->session()->get(HeartRewardManager::REFERRAL_SESSION_KEY));

        try {
            $memberIdx = DB::transaction(function () use ($request, $signup, $inviterIdx, $heartRewards) {
                if (DB::table('member_social_accounts')->where('provider', 'google')
                    ->where('provider_user_id', $signup['provider_id'])->lockForUpdate()->exists()
                    || DB::table('members')->where('email', $signup['email'])->lockForUpdate()->exists()) {
                    throw new \RuntimeException('google_account_conflict');
                }

                $memberIdx = app(MemberCreator::class)->create([
                    'email' => $signup['email'],
                    'password_hash' => null,
                    'nickname' => $request->string('nickname')->toString(),
                    'member_level' => 1,
                    'is_dummy' => 0,
                    'status' => 'active',
                    'country_code' => $request->string('country_code')->toString(),
                    'referred_by_member_idx' => $inviterIdx,
                    'email_verified_at' => now(),
                    'last_login_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('member_social_accounts')->insert([
                    'member_idx' => $memberIdx,
                    'provider' => 'google',
                    'provider_user_id' => $signup['provider_id'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                app(HeartRewardManager::class)->award($memberIdx, 'signup', 'signup:'.$memberIdx);
                $heartRewards->awardReferral($memberIdx);
                $this->recordLogin($request, $memberIdx, 'success');

                return $memberIdx;
            });
        } catch (QueryException $exception) {
            $isDuplicateAccount = (string) $exception->getCode() === '23000'
                && (DB::table('member_social_accounts')->where('provider', 'google')
                        ->where('provider_user_id', $signup['provider_id'])->exists()
                    || DB::table('members')->where('email', $signup['email'])->exists()
                    || DB::table('members')->where('nickname', $request->string('nickname')->toString())->exists());

            if ($isDuplicateAccount) {
                return $this->authenticationError($request, __('messages.google_signup_conflict'));
            }

            report($exception);

            return back()->withErrors([
                'registration' => __('messages.registration_failed'),
            ])->withInput();
        } catch (\RuntimeException $exception) {
            return $this->authenticationError($request, __('messages.google_signup_conflict'));
        }

        $request->session()->regenerate();
        $request->session()->put('member_idx', $memberIdx);
        $request->session()->forget([self::SIGNUP_SESSION_KEY, HeartRewardManager::REFERRAL_SESSION_KEY]);

        return redirect()->to($this->pullReturnUrl($request));
    }

    private function signupState(Request $request): ?array
    {
        $signup = $request->session()->get(self::SIGNUP_SESSION_KEY);
        if (!is_array($signup) || empty($signup['provider_id']) || empty($signup['email'])
            || (int) ($signup['expires_at'] ?? 0) <= now()->timestamp) {
            $request->session()->forget(self::SIGNUP_SESSION_KEY);

            return null;
        }

        return $signup;
    }

    private function login(Request $request, int $memberIdx)
    {
        DB::transaction(function () use ($request, $memberIdx) {
            DB::table('members')->where('idx', $memberIdx)->update(['last_login_at' => now()]);
            $this->recordLogin($request, $memberIdx, 'success');
        });

        $redirect = $this->pullReturnUrl($request);
        $request->session()->regenerate();
        $request->session()->put('member_idx', $memberIdx);
        $request->session()->forget(HeartRewardManager::REFERRAL_SESSION_KEY);

        return redirect()->to($redirect);
    }

    private function authenticationError(Request $request, string $message)
    {
        $request->session()->forget(self::SIGNUP_SESSION_KEY);

        $redirect = $this->safeReturnUrl($request, $request->session()->get(self::RETURN_URL_SESSION_KEY)) ?? PublicNavigation::url('home', absolute: false);

        return redirect()->to($redirect)->with(['open_sign_in' => true, 'auth_error' => $message]);
    }

    private function pullReturnUrl(Request $request): string
    {
        return $this->safeReturnUrl($request, $request->session()->pull(self::RETURN_URL_SESSION_KEY))
            ?? $this->safeReturnUrl($request, $request->session()->pull('url.intended'))
            ?? PublicNavigation::url('home', absolute: false);
    }

    private function recordLogin(Request $request, ?int $memberIdx, string $result, ?string $failureReason = null): void
    {
        DB::table('member_login_histories')->insert([
            'member_idx' => $memberIdx,
            'login_type' => 'google',
            'result' => $result,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 1024),
            'failure_reason' => $failureReason,
            'created_at' => now(),
        ]);
    }
}
