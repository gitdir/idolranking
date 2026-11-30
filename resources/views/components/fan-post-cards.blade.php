@foreach ($posts as $post)
    <x-fan-post-card :post="$post" />
@endforeach
