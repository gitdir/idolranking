<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminActivityLogger;
use App\Support\HeartRewardManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MemberSessionController extends Controller
{
    public function hearts(Request $request, int $idx, HeartRewardManager $rewards)
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(['grant', 'revoke'])],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'reason' => ['required', 'string', 'max:1000'],
            'operation_key' => ['required', 'uuid'],
        ]);
        $reason = trim($data['reason']);
        abort_if($reason === '', 422);
        $adminIdx = (int) $request->attributes->get('currentMember')->idx;
        $amount = (int) $data['amount'] * ($data['direction'] === 'grant' ? 1 : -1);
        $key = 'admin_adjust:'.$adminIdx.':'.$idx.':'.strtolower($data['operation_key']);
        $result = $rewards->adjustManually($idx, $amount, $reason, $adminIdx, $key);

        return response()->json(['success' => true, 'balance' => $result['balance'], 'created' => $result['created']]);
    }

    public function start(Request $request, int $idx)
    {
        $request->validate(['confirmed' => ['required', 'accepted']]);
        abort_if($request->session()->has('impersonator_member_idx'), 403);
        $admin = $request->attributes->get('currentMember');
        $target = DB::table('members')->where('idx', $idx)->where('member_level', 1)
            ->where('status', 'active')->whereNull('deleted_at')->first(['idx']);
        abort_if($target === null || (int) $target->idx === (int) $admin->idx, 404);
        AdminActivityLogger::record((int) $admin->idx, 'member_impersonation_started', 'member', $idx);
        // 관리자 식별자는 서버 세션에만 보관하고, 실제 로그인 주체를 바꾼 뒤 세션 ID를 재생성한다.
        $request->session()->put('impersonator_member_idx', (int) $admin->idx);
        $request->session()->put('impersonated_member_idx', $idx);
        $request->session()->put('member_idx', $idx);
        $request->session()->forget(['acting_dummy_member_idx', 'acting_dummy_member_enabled', 'acting_dummy_member_actor_idx', \App\Support\RandomDummyActivity::SESSION_KEY]);
        $request->session()->regenerate();

        return redirect()->route('home');
    }

    public function end(Request $request)
    {
        $adminIdx = $request->session()->get('impersonator_member_idx');
        abort_unless(is_scalar($adminIdx) && ctype_digit((string) $adminIdx), 403);
        abort_unless((int) $request->session()->get('impersonated_member_idx', 0) === (int) $request->attributes->get('currentMember')->idx, 403);
        $admin = DB::table('members')->where('idx', (int) $adminIdx)->where('member_level', 10)
            ->where('is_dummy', 0)->where('status', 'active')->whereNull('deleted_at')->first(['idx']);
        // 원 관리자가 정지·삭제되었다면 권한을 복원하지 않고 세션을 종료한다.
        if ($admin === null) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403);
        }
        $targetIdx = (int) $request->attributes->get('currentMember')->idx;
        AdminActivityLogger::record((int) $admin->idx, 'member_impersonation_ended', 'member', $targetIdx);
        $request->session()->put('member_idx', (int) $admin->idx);
        $request->session()->forget(['impersonator_member_idx', 'impersonated_member_idx']);
        $request->session()->regenerate();

        return redirect()->route('admin.members.index');
    }
}
