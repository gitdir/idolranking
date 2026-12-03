@foreach ($rankedRows as $idol)
    <li data-ranking-id="{{ $idol['idx'] }}">
        <x-idol-ranking-card :$idol :rank="$firstRank + $loop->index" :vote-month="$monthValue" :$leaderHearts />
    </li>
@endforeach
