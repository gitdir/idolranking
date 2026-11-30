@props(['rank'])

<span class="voter-rank {{ $rank <= 3 ? 'idol-ranking-badge--'.$rank : '' }}" aria-label="{{ __('ui.rank_aria', ['rank' => $rank]) }}">{{ $rank }}</span>
