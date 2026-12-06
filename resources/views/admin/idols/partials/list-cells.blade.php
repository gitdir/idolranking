<td>
    @php($socialPlatforms = array_column(\App\Support\SocialLinks::entries($item->sns_links, $item->sns), 'platform'))
    <strong class="admin-idol-name"><a class="admin-record-link" data-idol-edit-link href="{{ route('admin.idols.edit',$item->idx) }}">{{ $item->name }}</a>
        @if(in_array('instagram', $socialPlatforms, true))
            <svg class="admin-idol-sns-icon admin-idol-sns-icon--instagram" viewBox="0 0 24 24" role="img" aria-label="인스타그램 등록"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8" class="social-link-icon-dot"/></svg>
        @endif
        @if(in_array('youtube', $socialPlatforms, true))
            <svg class="admin-idol-sns-icon admin-idol-sns-icon--youtube" viewBox="0 0 24 24" role="img" aria-label="유튜브 등록"><rect x="2.5" y="5" width="19" height="14" rx="4"/><path class="social-link-icon-fill" d="m10 9 6 3-6 3z"/></svg>
        @endif
    </strong>
</td>
<td>{{ $item->gender === 'male' ? '남자' : '여자' }} {{ $item->type === 'group' ? '그룹' : '아이돌' }}</td>
<td>{{ $item->created_at }}</td>
<td><select class="admin-auto-vote-weight-select" aria-label="{{ $item->name }} 자동투표 가중치" data-auto-vote-weight data-save-url="{{ route('admin.idols.auto-vote-weight', $item->idx) }}" data-saved-value="{{ $item->auto_vote_weight }}">
    @for ($weight = 0; $weight <= 5; $weight++)
        <option value="{{ $weight }}" @selected((int) $item->auto_vote_weight === $weight)>{{ $weight }}</option>
    @endfor
</select></td>
<td><span class="admin-status-badge admin-status-{{ $item->status }}">{{ $item->status === 'active' ? '공개' : '비공개' }}</span></td>
<td>
    <form class="admin-inline-action" method="post" action="{{ route('admin.idols.visibility', $item->idx) }}">
        @csrf
        @method('patch')
        <input type="hidden" name="status" value="{{ $item->status === 'active' ? 'inactive' : 'active' }}">
        <input name="reason" required maxlength="1000" placeholder="조치 사유">
        <button>{{ $item->status === 'active' ? '비공개' : '공개 복원' }}</button>
    </form>
</td>
