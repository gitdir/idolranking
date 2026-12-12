@extends('layouts.admin')
@section('title','회원 관리')
@section('content')
<header class="admin-page-heading"><div><h1>회원 관리</h1><p>회원 상태와 주요 활동 정보를 확인합니다.</p></div><a class="admin-primary-button" href="{{ route('admin.members.dummy.create') }}">더미 계정 생성</a></header>
@if(session('admin_success'))<div class="admin-alert-success">{{ session('admin_success') }}</div>@endif
<form class="admin-compact-filter"><input name="q" value="{{ $search }}" placeholder="닉네임, 이메일 또는 회원 코드 검색"><select name="dummy" aria-label="계정 종류"><option value="">모든 계정</option><option value="1" @selected($dummyFilter === 1)>더미 계정만</option><option value="0" @selected($dummyFilter === 0)>더미 계정 제외</option></select><select name="status" aria-label="회원 상태"><option value="">모든 상태</option><option value="active" @selected($statusFilter === 'active')>정상</option><option value="suspended" @selected($statusFilter === 'suspended')>접속 제한</option><option value="withdrawn" @selected($statusFilter === 'withdrawn')>탈퇴</option></select><button>검색</button></form>
<section class="admin-request-table-card admin-members-list"><div class="admin-table-scroll"><table class="admin-management-table admin-members-table"><thead><tr><th>NO</th><th><x-admin-sort-link column="nickname" label="회원" :$sort :$direction/></th><th>국가</th><th>계정 구분</th><th><x-admin-sort-link column="hearts" label="현재 하트" :$sort :$direction/></th><th>팬포스트</th><th><x-admin-sort-link column="created_at" label="가입일" :$sort :$direction/></th><th><x-admin-sort-link column="last_login" label="최근 로그인" :$sort :$direction/></th><th><x-admin-sort-link column="status" label="상태" :$sort :$direction/></th><th>관리</th></tr></thead><tbody>@forelse($members as $member)<tr><td><x-admin-row-number :paginator="$members" :index="$loop->index" /></td><td><strong @class(['admin-member-name--google' => $member->google_connected])>@if($member->deleted_at)<span>탈퇴 회원</span>@else <a class="admin-record-link" href="{{ route('admin.members.show',$member->idx) }}"><x-admin-dummy-name :nickname="$member->nickname" /></a>@endif
    @if ($member->google_connected)
        <svg class="admin-member-google-icon" viewBox="0 0 24 24" width="14" height="14" role="img" aria-label="Google 계정 연결">
            <title>Google 계정 연결</title>
            <path fill="#4285f4" d="M21.6 12.2c0-.7-.1-1.5-.2-2.2H12v4.2h5.4a4.6 4.6 0 0 1-2 3v2.5h3.2c1.9-1.8 3-4.3 3-7.5Z"/><path fill="#34a853" d="M12 22c2.7 0 5-.9 6.6-2.3l-3.2-2.5c-.9.6-2 1-3.4 1-2.6 0-4.9-1.8-5.7-4.2H3v2.6A10 10 0 0 0 12 22Z"/><path fill="#fbbc05" d="M6.3 14a6 6 0 0 1 0-4V7.4H3a10 10 0 0 0 0 9.2Z"/><path fill="#ea4335" d="M12 5.8c1.5 0 2.8.5 3.8 1.5l2.9-2.9A9.6 9.6 0 0 0 12 2a10 10 0 0 0-9 5.4L6.3 10c.8-2.4 3.1-4.2 5.7-4.2Z"/>
        </svg>
    @endif
</strong><small class="admin-member-secondary"><span class="admin-member-email" title="{{ $member->email }}">{{ $member->email }}</span><span class="admin-member-list-code">{{ $member->member_code }}</span></small></td><td>{{ $member->country_code ?: '-' }}</td><td>{{ (int)$member->is_dummy===1?'더미 계정':((int)$member->member_level===10?'관리자':'일반 회원') }}</td><td><span data-heart-balance="{{ $member->idx }}">{{ number_format($member->heart_balance) }}</span></td><td>{{ number_format($member->fan_post_count) }}</td><td class="admin-member-date">{{ $member->created_at ? \Illuminate\Support\Carbon::parse($member->created_at, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->format('Y-m-d H:i') : '-' }}</td><td class="admin-member-date">{{ $member->last_login_at ? \Illuminate\Support\Carbon::parse($member->last_login_at, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->format('Y-m-d H:i') : '-' }}</td><td><span class="admin-status-badge {{ $member->deleted_at ? 'admin-status-withdrawn' : 'admin-status-'.$member->status }}">{{ $member->deleted_at ? '탈퇴' : ($member->status === 'active' ? '정상' : ($member->status === 'suspended' ? '접속 제한' : '비활성')) }}</span></td><td class="admin-member-management">@if($member->deleted_at)<span class="admin-member-date">탈퇴일 {{ \Illuminate\Support\Carbon::parse($member->deleted_at, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->format('Y-m-d H:i') }}</span>@else<div class="admin-member-actions"><div class="admin-member-actions-primary"><button type="button" class="admin-action-button" data-heart-member="{{ $member->idx }}" data-heart-nickname="{{ $member->nickname }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-9-5.7-9-12a5 5 0 0 1 9-3 5 5 0 0 1 9 3c0 6.3-9 12-9 12Z"/></svg> 하트 관리</button>@if((int)$member->member_level!==10 && $member->status==='active')<button type="button" class="admin-action-button" data-impersonate-member="{{ $member->idx }}" data-impersonate-nickname="{{ $member->nickname }}"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="7" r="4"/><path d="M2 21v-2a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v2M17 8h5m-2.5-2.5L22 8l-2.5 2.5"/></svg> 회원 로그인</button>@endif</div>@if((int)$member->member_level!==10)<form class="admin-inline-action" method="post" action="{{ route('admin.members.status',$member->idx) }}">@csrf @method('patch')<input type="hidden" name="status" value="{{ $member->status==='suspended'?'active':'suspended' }}"><input name="reason" required maxlength="1000" placeholder="조치 사유"><button>{{ $member->status==='suspended'?'접근 복원':'접속 제한' }}</button></form>@endif</div>@endif</td></tr>@empty<tr><td colspan="10" class="admin-table-empty">조회된 회원이 없습니다.</td></tr>@endforelse</tbody></table></div><x-admin-pagination :paginator="$members" /></section>
<dialog class="admin-dialog" id="member-heart-dialog"><form id="member-heart-form">@csrf
    <div class="member-heart-dialog-header"><h2>하트 관리</h2><button type="button" class="member-heart-dialog-close" data-close-member-dialog aria-label="닫기">&times;</button></div>
    <div class="member-heart-summary"><span data-heart-member-name></span><span>현재 잔액 <strong data-heart-current></strong></span></div>
    <fieldset class="member-heart-direction"><legend>처리</legend><div class="member-heart-segments">
        <label><input type="radio" name="direction" value="grant" checked><span>지급</span></label>
        <label><input type="radio" name="direction" value="revoke"><span>회수</span></label>
    </div></fieldset>
    <label>수량 <input name="amount" type="number" min="1" max="1000000000" required></label>
    <label>사유 <textarea name="reason" rows="3" maxlength="1000" required></textarea></label>
    <p class="member-heart-helper">입력한 사유는 회원의 하트 내역에 표시됩니다.</p>
    <input type="hidden" name="operation_key"><div class="admin-dialog-actions"><button type="button" data-close-member-dialog>취소</button><button type="submit" data-heart-submit>하트 지급</button></div><p data-heart-error role="alert"></p>
</form></dialog>
<dialog class="admin-dialog" id="member-impersonate-dialog"><form method="post" data-impersonate-form>@csrf<input type="hidden" name="confirmed" value="1">
    <div class="member-heart-dialog-header"><h2>회원으로 로그인</h2><button type="button" class="member-heart-dialog-close" data-close-member-dialog aria-label="닫기">&times;</button></div>
    <div class="member-heart-summary"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg><strong data-impersonate-member-name></strong></div>
    <p class="member-impersonate-message">위 회원의 계정으로 전환하시겠습니까?</p>
    <div class="admin-dialog-actions"><button type="button" data-close-member-dialog>취소</button><button type="submit">로그인</button></div>
</form></dialog>
<script>
(() => {
 const heartDialog=document.getElementById('member-heart-dialog'), form=document.getElementById('member-heart-form');
 const impersonateDialog=document.getElementById('member-impersonate-dialog');
 const updateHeartAction=()=>{const revoke=form.elements.direction.value==='revoke'; heartDialog.classList.toggle('member-heart-revoke',revoke); form.querySelector('[data-heart-submit]').textContent=revoke?'하트 회수':'하트 지급';};
 form.querySelectorAll('[name="direction"]').forEach(input=>input.addEventListener('change',updateHeartAction));
 document.querySelectorAll('[data-close-member-dialog]').forEach(button=>button.addEventListener('click',()=>button.closest('dialog').close()));
 document.querySelectorAll('[data-heart-member]').forEach(button=>button.addEventListener('click',()=>{
  form.dataset.member=button.dataset.heartMember;
  form.reset();
  updateHeartAction();
  // getRandomValues also works on local HTTP, where randomUUID may be unavailable.
  const bytes=crypto.getRandomValues(new Uint8Array(16));
  bytes[6]=(bytes[6]&0x0f)|0x40; bytes[8]=(bytes[8]&0x3f)|0x80;
  const hex=[...bytes].map(byte=>byte.toString(16).padStart(2,'0')).join('');
  form.elements.operation_key.value=`${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
  heartDialog.querySelector('[data-heart-member-name]').textContent=button.dataset.heartNickname;
  heartDialog.querySelector('[data-heart-current]').textContent=document.querySelector(`[data-heart-balance="${button.dataset.heartMember}"]`).textContent;
  heartDialog.querySelector('[data-heart-error]').textContent=''; heartDialog.showModal();
 }));
 form.addEventListener('submit',async event=>{
  event.preventDefault(); if(!confirm('Heart 변경을 확정하시겠습니까?')) return;
  const submit=form.querySelector('[type="submit"]'); submit.disabled=true;
  try {
   const response=await fetch(@json(route('admin.members.index'))+'/'+form.dataset.member+'/hearts',{method:'POST',body:new FormData(form),headers:{'Accept':'application/json'}});
   const data=await response.json(); if(!response.ok || !data.success) throw new Error(data.message||'처리하지 못했습니다.');
   const display=Number(data.balance).toLocaleString();
   document.querySelector(`[data-heart-balance="${form.dataset.member}"]`).textContent=display;
   heartDialog.close();
  } catch(error) { heartDialog.querySelector('[data-heart-error]').textContent=error.message; }
  finally {submit.disabled=false;}
 });
 document.querySelectorAll('[data-impersonate-member]').forEach(button=>button.addEventListener('click',()=>{
  impersonateDialog.querySelector('[data-impersonate-member-name]').textContent=button.dataset.impersonateNickname;
  impersonateDialog.querySelector('form').action=@json(route('admin.members.index'))+'/'+button.dataset.impersonateMember+'/impersonate';
  impersonateDialog.showModal();
 }));
})();
</script>
@endsection
