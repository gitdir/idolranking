<x-confirmation-dialog :$id :title-id="$id.'-label'">
    <h2 id="{{ $id }}-label">{{ $label }}</h2>
    <form class="fan-garden-nickname-form" data-url="{{ $url }}" data-csrf="{{ csrf_token() }}" data-error="{{ $error }}">
        @if ($multiline ?? false)
            <textarea name="{{ $field }}" rows="5" aria-labelledby="{{ $id }}-label" aria-describedby="{{ $id }}-count" autofocus>{{ $value ?? '' }}</textarea>
        @else
            <input type="text" name="{{ $field }}" value="{{ $value ?? '' }}" aria-labelledby="{{ $id }}-label"
                aria-describedby="{{ $id }}-count" autofocus>
        @endif
        <output id="{{ $id }}-count" data-limit="{{ $limit }}">0 / {{ $limit }}</output>
        <p role="alert" hidden></p>
        <div class="drawer-logout-actions">
            <button type="button" data-garden-text-cancel>{{ __('fan_garden.edit_cancel') }}</button>
            <button type="submit">{{ __('fan_garden.edit_save') }}</button>
        </div>
    </form>
</x-confirmation-dialog>
