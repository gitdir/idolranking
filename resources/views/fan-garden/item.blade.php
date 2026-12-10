@php($flowerInfo = $item['grounded'] ? ($flowerInformation[substr($item['key'], 7)] ?? null) : null)
<div data-garden-plot @if ($canEdit) data-item-key="{{ $item['key'] }}" @endif @if ($item['flip_x']) data-garden-flipped @endif
    @if ($flowerInfo) data-garden-flower="{{ substr($item['key'], 7) }}" role="button" tabindex="0" aria-expanded="false" aria-controls="garden-flower-info" @endif
    @if ($item['rotation_angle'] % 180 === 90) data-garden-quarter-turn @endif
    style="left: {{ $item['position_x'] }}px; top: {{ $item['position_y'] }}px; --garden-item-width: {{ $item['width'] * $item['scale'] }}px; --garden-item-height: {{ $item['height'] * $item['scale'] }}px; --garden-item-angle: {{ $item['rotation_angle'] }}deg; z-index: {{ $item['z_index'] }}"
    aria-label="{{ $flowerInfo ? ($flowerInfo['nickname'] ?: $flowerInfo['idol']) : $item['name'] }}">
    @if ($canEdit || $flowerInfo)
        <span class="fan-garden-item-hitbox" aria-hidden="true"
            style="left: {{ $item['hitbox'][0] }}px; top: {{ $item['hitbox'][1] }}px; width: {{ $item['hitbox'][2] - $item['hitbox'][0] }}px; height: {{ $item['hitbox'][3] - $item['hitbox'][1] }}px"></span>
    @endif
    @if ($item['image'])
        <img @class(['fan-garden-item-art', 'fan-garden-item-art--grounded' => $item['grounded']]) src="{{ $item['image'] }}" @if($item['grounded'] && $item['fallback_image']) data-garden-fallback="{{ $item['fallback_image'] }}" @endif alt="" draggable="false">
    @endif
    @if ($canEdit)<span class="fan-garden-resize-handle" data-garden-resize aria-hidden="true" hidden></span>@endif
</div>
