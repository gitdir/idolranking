<section class="weekly-missions" aria-labelledby="weekly-missions-title">
    <header>
        <h2 id="weekly-missions-title">{{ __('weekly_mission.title') }}</h2>
        <p>{{ __('weekly_mission.reset') }}</p>
    </header>
    @if ($weekly['rows'] !== [])
        <ul class="weekly-mission-list" role="list">
            @foreach ($weekly['rows'] as $code => $mission)
                <li class="weekly-mission-row">
                    <span class="weekly-mission-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="#icon-{{ $mission['icon'] }}"/></svg>
                    </span>
                    <div class="weekly-mission-main">
                        <strong id="mission-{{ $code }}">{{ __('weekly_mission.missions.'.$code) }}</strong>
                        <progress value="{{ min($mission['progress'], $mission['target']) }}" max="{{ $mission['target'] }}" aria-labelledby="mission-{{ $code }}"></progress>
                        <span>{{ number_format(min($mission['progress'], $mission['target'])) }} / {{ number_format($mission['target']) }}</span>
                    </div>
                    <div class="weekly-mission-reward">
                        <strong aria-label="{{ __('ui.reward_hearts', ['amount' => number_format($mission['amount'])]) }}"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#icon-heart"/></svg>+{{ number_format($mission['amount']) }}</strong>
                        <small @class(['is-earned' => $mission['paid']])>{{ __($mission['paid'] ? 'weekly_mission.completed' : 'weekly_mission.in_progress') }}</small>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="weekly-mission-bonus">
            <span class="weekly-mission-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="M4 10h16v11H4zM3 7h18v4H3zM12 7v14m0-14C5 7 5 1 9 3c2 1 3 4 3 4Zm0 0c7 0 7-6 3-4-2 1-3 4-3 4Z"/></svg></span>
            <div><strong>{{ __('weekly_mission.bonus') }}</strong><p>{{ __('weekly_mission.bonus_rule') }}</p></div>
            <div class="weekly-mission-reward">
                <strong aria-label="{{ __('ui.reward_hearts', ['amount' => number_format($weekly['bonus_amount'])]) }}"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#icon-heart"/></svg>+{{ number_format($weekly['bonus_amount']) }}</strong>
                <small>{{ __($weekly['bonus_paid'] ? 'weekly_mission.completed' : 'weekly_mission.in_progress') }}</small>
            </div>
        </div>
    @else
        <p>{{ __('weekly_mission.empty') }}</p>
    @endif
</section>
