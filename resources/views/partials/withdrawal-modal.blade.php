<dialog id="withdrawal-modal" class="profile-image-modal change-password-modal" aria-labelledby="withdrawal-title" data-open-on-load="{{ request()->query('withdrawal') === 'verified' || $errors->has('confirm_withdrawal') || $errors->has('password') || $errors->has('google') || session('withdrawal_error') ? 'true' : 'false' }}">
    <div class="change-password-panel withdrawal-panel">
        <button type="button" class="profile-image-close" data-withdrawal-close aria-label="{{ __('ui.cancel') }}">&#215;</button>
        <h2 id="withdrawal-title">{{ __('withdrawal.title') }}</h2>
        <p class="withdrawal-warning">{{ __('withdrawal.warning') }}</p>
        <form action="{{ route('my-page.withdraw') }}" method="post" id="withdrawal-form">
            @csrf
            @if ($canChangePassword)
                <div class="my-profile-field">
                    <label for="withdrawal-password">{{ __('withdrawal.password') }}</label>
                    <input id="withdrawal-password" name="password" type="password" autocomplete="current-password" required>
                </div>
            @else
                @php($googleVerified = is_array(session(\App\Http\Controllers\AccountWithdrawalController::GOOGLE_VERIFIED_SESSION_KEY)) && (int) (session(\App\Http\Controllers\AccountWithdrawalController::GOOGLE_VERIFIED_SESSION_KEY)['member_idx'] ?? 0) === (int) $currentMember->idx && (int) (session(\App\Http\Controllers\AccountWithdrawalController::GOOGLE_VERIFIED_SESSION_KEY)['at'] ?? 0) >= now()->subMinutes(5)->timestamp)
                @if ($googleVerified)
                    <p class="withdrawal-google-status">{{ __('withdrawal.google_verified') }}</p>
                @else
                    <a class="withdrawal-google-link" href="{{ route('my-page.withdraw.google') }}">{{ __('withdrawal.google') }}</a>
                @endif
            @endif
            <label class="withdrawal-consent"><input type="checkbox" name="confirm_withdrawal" value="1" required> <span>{{ __('withdrawal.consent') }}</span></label>
            @if ($errors->has('confirm_withdrawal') || $errors->has('password') || $errors->has('google') || session('withdrawal_error'))
                <p class="my-password-error" role="alert">{{ $errors->first('confirm_withdrawal') ?: $errors->first('password') ?: $errors->first('google') ?: session('withdrawal_error') }}</p>
            @endif
            <div class="my-password-actions">
                <button type="button" data-withdrawal-close>{{ __('ui.cancel') }}</button>
                <button type="submit" data-withdrawal-submit disabled>{{ __('ui.delete_account') }}</button>
            </div>
        </form>
    </div>
</dialog>
