@props(['posts', 'currentFanPostIdx' => null, 'detailQuery' => [], 'detailOffset' => null])
@foreach ($posts as $post)
    @php($cardQuery = $detailOffset === null ? $detailQuery : $detailQuery + ['posts_page' => intdiv($detailOffset + $loop->index, \App\Support\PublicFanPostList::LISTING_PER_PAGE) + 1])
    <x-fan-post-card :post="$post" :detail-query="$cardQuery"
        :is-current="$currentFanPostIdx !== null && ($post['fan_post_idx'] ?? null) === $currentFanPostIdx" />
@endforeach
