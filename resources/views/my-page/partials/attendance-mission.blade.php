@php
    $days = \App\Support\AttendanceMission::DAYS;
@endphp
<div class="attendance-mission-progress">
    <progress value="{{ $mission['progress'] }}" max="{{ $days }}" aria-labelledby="attendance-mission-title"></progress>
    <strong>{{ $mission['progress'] }} / {{ $days }}</strong>
</div>
<p class="attendance-mission-streak">{{ __('attendance_mission.streak', ['count' => number_format($mission['streak'])]) }}</p>
<ol class="attendance-mission-days" role="list">
    @for ($day = 1; $day <= $days; $day++)
        @php
            $isMilestone = $day === 10 || $day === $days;
            $range = $mission['reward_ranges'][\App\Support\AttendanceMission::rewardAction($day)];
            $amount = $mission['awarded'][$day - 1] ?? null;
        @endphp
        <li @class(['is-complete' => $day <= $mission['progress'], 'is-final' => $isMilestone, 'is-late' => $day > 10 && !$isMilestone])>
            <span>{{ __('attendance_mission.day', ['day' => $day]) }}</span>
            @if ($amount !== null)
                @php($rewardText = number_format($amount))
                <div class="attendance-mission-awarded">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><use href="#icon-heart"/></svg>
                    <strong style="--reward-characters: {{ strlen($rewardText) + 1 }}">+{{ $rewardText }}</strong>
                </div>
            @elseif ($isMilestone)
                <svg class="attendance-mission-gift" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10h16v11H4zM3 7h18v4H3zM12 7v14m0-14C5 7 5 1 9 3c2 1 3 4 3 4Zm0 0c7 0 7-6 3-4-2 1-3 4-3 4Z"/></svg>
            @else
                <svg viewBox="0 0 24 24" aria-hidden="true"><use href="#icon-heart"/></svg>
            @endif
            @if ($amount === null)
                <strong>@if($range === null)&#8212;@elseif($range[0] === $range[1])+{{ number_format($range[0]) }}@else+{{ number_format($range[0]) }}~{{ number_format($range[1]) }}@endif</strong>
            @endif
            <span class="sr-only">{{ __('attendance_mission.hearts') }} · {{ __($day <= $mission['progress'] ? 'attendance_mission.completed' : 'attendance_mission.pending') }}</span>
        </li>
    @endfor
</ol>
@if ($mission['progress'] === $days && $mission['checked_in'])
    <p class="attendance-mission-complete">{{ __('attendance_mission.complete_message') }}</p>
@endif
<form method="post" action="{{ route('get-hearts.daily-check-in') }}" data-attendance-mission-form>
    @csrf
    <input type="hidden" name="return_to_mission" value="1">
    <input type="hidden" name="content" value="{{ __('attendance_mission.check_in_message') }}">
    <input type="hidden" name="language_code" value="{{ \App\Support\FanPostLanguages::canonicalCode(app()->getLocale()) ?? 'en' }}">
    <button type="submit" @disabled($mission['blocked_today'] || !$mission['enabled'])>
        {{ __($mission['checked_in'] ? 'attendance_mission.completed' : ($mission['blocked_today'] ? 'messages.daily_claimed' : ($mission['enabled'] ? 'attendance_mission.check_in' : 'ui.unavailable'))) }}
    </button>
</form>
