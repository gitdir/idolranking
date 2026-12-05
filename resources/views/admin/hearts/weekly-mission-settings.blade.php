@php($weeklyBonus = $weeklySettings->get(\App\Support\WeeklyMission::BONUS))
<section id="weekly-mission-settings" class="admin-request-table-card" aria-labelledby="weekly-mission-settings-title">
    <form class="admin-settings-form" method="post" action="{{ route('admin.hearts.settings.weekly-missions') }}">
        @csrf
        @method('PUT')
        <header>
            <h2 id="weekly-mission-settings-title">주간 미션 설정</h2>
            <p>한국시간 월요일 자정에 새 주가 시작됩니다. 사용 중인 미션을 모두 완료하면 보너스가 지급됩니다.</p>
        </header>
        <div>
            <input type="hidden" name="weekly_enabled" value="0">
            <label class="admin-inline-check"><input type="checkbox" name="weekly_enabled" value="1" @checked(old('weekly_enabled', $weeklyBonus?->is_enabled ?? true))> 주간 미션 사용 여부</label>
        </div>
        <div class="admin-table-scroll">
            <table class="admin-management-table">
                <thead><tr><th>미션</th><th>사용 여부</th><th>목표</th><th>지급 하트</th></tr></thead>
                <tbody>
                    @foreach (\App\Support\WeeklyMission::MISSIONS as $code => $definition)
                        @php($setting = $weeklySettings->get($code))
                        @php($label = __('weekly_mission.missions.'.$code, [], 'ko'))
                        <tr>
                            <th scope="row">{{ $label }}</th>
                            <td>
                                <input type="hidden" name="missions[{{ $code }}][enabled]" value="0">
                                <label class="admin-inline-check"><input type="checkbox" name="missions[{{ $code }}][enabled]" value="1" aria-label="{{ $label }} 사용" @checked(old("missions.$code.enabled", $setting?->is_enabled ?? true))> 사용</label>
                            </td>
                            <td><input class="admin-compact-input" type="number" name="missions[{{ $code }}][count]" aria-label="{{ $code === 'weekly_vote_days' ? '투표 참여 목표 일수' : '팬포스트 추천 목표 수' }}" min="1" max="{{ $code === 'weekly_vote_days' ? 7 : 2147483647 }}" required value="{{ old("missions.$code.count", $setting?->daily_limit ?? $definition['count']) }}"> {{ $code === 'weekly_vote_days' ? '일' : '개' }}</td>
                            <td><input class="admin-compact-input" type="number" name="missions[{{ $code }}][amount]" aria-label="{{ $label }} 지급 하트" min="0" max="2147483647" required value="{{ old("missions.$code.amount", $setting?->heart_amount ?? $definition['amount']) }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <label>전체 미션 달성 보너스
            <input class="admin-compact-input" type="number" name="bonus_amount" min="0" max="2147483647" required value="{{ old('bonus_amount', $weeklyBonus?->heart_amount ?? \App\Support\WeeklyMission::BONUS_AMOUNT) }}">
        </label>
        <div class="admin-settings-actions"><button class="admin-primary-button" type="submit">주간 미션 설정 저장</button></div>
    </form>
</section>
