@props(['id', 'titleId', 'descriptionId' => null])

<dialog id="{{ $id }}" class="drawer-logout-dialog" aria-labelledby="{{ $titleId }}" @if ($descriptionId) aria-describedby="{{ $descriptionId }}" @endif>
    {{ $slot }}
</dialog>
