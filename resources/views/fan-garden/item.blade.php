<div data-garden-plot @if ($canEdit) data-item-key="{{ $item['key'] }}" @endif @if ($item['flip_x']) data-garden-flipped @endif
    @unless (array_key_exists('pot', $item)) data-garden-ordinary @endunless
    @if ($item['rotation_angle'] % 180 === 90) data-garden-quarter-turn @endif
    style="left: {{ $item['position_x'] }}px; top: {{ $item['position_y'] }}px; --garden-item-width: {{ $item['width'] }}px; --garden-item-height: {{ $item['height'] }}px; --garden-item-angle: {{ $item['rotation_angle'] }}deg; z-index: {{ $item['z_index'] }}"
    aria-label="{{ $item['name'] }}">
    @if (array_key_exists('pot', $item))
        <div class="fan-garden-item-art">
            <img class="fan-garden-flower-art" src="{{ $item['image'] }}" alt="">
            @if ($item['pot'])
                <img class="fan-garden-item-pot" src="{{ $item['pot'] }}" alt="">
            @else
                <span class="fan-garden-pot"></span>
            @endif
        </div>
        <span class="fan-garden-placed-name">{{ $item['name'] }}</span>
    @elseif ($item['image'])
        <img class="fan-garden-item-art" src="{{ $item['image'] }}" alt="">
    @else
        <span class="fan-garden-item-art fan-garden-pot"></span>
    @endif
</div>
